<?php
declare(strict_types=1);

namespace RouteLoom\Core;

if (!defined('ABSPATH') && PHP_SAPI !== 'cli') {
    exit;
}

final class RingBuffer404
{
    public const DEFAULT_MAX_ENTRIES = 500;

    /**
     * Records a 404 hit into a bounded IP-less ring buffer (zero MySQL table bloat, GDPR-clean).
     *
     * @param array<int, array{path: string, hits: int, lastSeenIso: string, lastReferrer: string}> $entries
     * @return array<int, array{path: string, hits: int, lastSeenIso: string, lastReferrer: string}>
     */
    public static function record(
        array $entries,
        string $path,
        string $referrer = '',
        string $nowIso = '',
        int $maxEntries = self::DEFAULT_MAX_ENTRIES
    ): array {
        $normalized = RedirectRule::normalizePath($path);
        $timestamp = $nowIso !== '' ? $nowIso : gmdate('c');
        $cleanRef = substr(trim($referrer), 0, 255);
        $cap = max(1, $maxEntries);

        foreach ($entries as $idx => $entry) {
            if (($entry['path'] ?? '') === $normalized) {
                $updated = [
                    'path' => $normalized,
                    'hits' => ((int) ($entry['hits'] ?? 0)) + 1,
                    'lastSeenIso' => $timestamp,
                    'lastReferrer' => $cleanRef !== '' ? $cleanRef : (string) ($entry['lastReferrer'] ?? ''),
                ];
                // Move to front (most recently seen)
                unset($entries[$idx]);
                array_unshift($entries, $updated);
                return array_slice(array_values($entries), 0, $cap);
            }
        }

        array_unshift($entries, [
            'path' => $normalized,
            'hits' => 1,
            'lastSeenIso' => $timestamp,
            'lastReferrer' => $cleanRef,
        ]);

        return array_slice(array_values($entries), 0, $cap);
    }
}
