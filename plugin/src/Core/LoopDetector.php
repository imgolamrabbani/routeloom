<?php
declare(strict_types=1);

namespace RouteLoom\Core;

if (!defined('ABSPATH') && PHP_SAPI !== 'cli') {
    exit;
}

final class LoopDetector
{
    /**
     * Validates a candidate RedirectRule against existing rules to prevent
     * direct self-redirects (/a -> /a) and transitive cycles (/a -> /b -> /c -> /a).
     *
     * @param RedirectRule[] $existingRules
     * @return array{valid: bool, reason: ?string, chain: string[]}
     */
    public static function validateRule(RedirectRule $candidate, array $existingRules): array
    {
        if ($candidate->statusCode === 410) {
            return ['valid' => true, 'reason' => null, 'chain' => []];
        }

        if ($candidate->matchType === 'regex') {
            if (!RuleMatcher::validateRegexPattern($candidate->source)) {
                return [
                    'valid' => false,
                    'reason' => 'Invalid regular expression pattern.',
                    'chain' => [],
                ];
            }
            return ['valid' => true, 'reason' => null, 'chain' => []];
        }

        $src = RedirectRule::normalizePath($candidate->source);
        $tgt = self::extractRelativePath($candidate->target);

        if ($tgt !== null && $src === $tgt) {
            return [
                'valid' => false,
                'reason' => sprintf('Self-redirect loop detected: %s -> %s', $src, $tgt),
                'chain' => [$src, $tgt],
            ];
        }

        // Build adjacency map of exact enabled rules + candidate
        /** @var array<string, string> $edges */
        $edges = [];
        foreach ($existingRules as $rule) {
            if (!$rule->enabled || $rule->id === $candidate->id || $rule->matchType !== 'exact' || $rule->statusCode === 410) {
                continue;
            }
            $rSrc = RedirectRule::normalizePath($rule->source);
            $rTgt = self::extractRelativePath($rule->target);
            if ($rTgt !== null) {
                $edges[$rSrc] = $rTgt;
            }
        }
        if ($tgt !== null) {
            $edges[$src] = $tgt;
        }

        // Follow directed graph from $src to detect any cycle
        $visited = [$src => true];
        $chain = [$src];
        $cursor = $tgt;
        $maxSteps = 50;

        while ($cursor !== null && $maxSteps-- > 0) {
            $chain[] = $cursor;
            if (isset($visited[$cursor])) {
                return [
                    'valid' => false,
                    'reason' => sprintf('Redirect loop detected: %s', implode(' -> ', $chain)),
                    'chain' => $chain,
                ];
            }
            $visited[$cursor] = true;
            $cursor = $edges[$cursor] ?? null;
        }

        return ['valid' => true, 'reason' => null, 'chain' => $chain];
    }

    private static function extractRelativePath(string $target): ?string
    {
        $trimmed = trim($target);
        if ($trimmed === '') {
            return null;
        }
        if (str_starts_with($trimmed, 'http://') || str_starts_with($trimmed, 'https://')) {
            return null;
        }
        $parts = parse_url($trimmed);
        $path = is_array($parts) && isset($parts['path']) ? (string) $parts['path'] : $trimmed;
        return RedirectRule::normalizePath($path);
    }
}
