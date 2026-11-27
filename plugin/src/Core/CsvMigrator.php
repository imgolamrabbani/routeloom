<?php
declare(strict_types=1);

namespace RouteLoom\Core;

if (!defined('ABSPATH') && PHP_SAPI !== 'cli') {
    exit;
}

final class CsvMigrator
{
    /**
     * @param RedirectRule[] $rules
     */
    public static function exportCsv(array $rules): string
    {
        $lines = ['source,target,status_code,match_type,preserve_query,enabled'];
        foreach ($rules as $rule) {
            $row = [
                self::escapeCsv($rule->source),
                self::escapeCsv($rule->target),
                (string) $rule->statusCode,
                self::escapeCsv($rule->matchType),
                $rule->preserveQuery ? '1' : '0',
                $rule->enabled ? '1' : '0',
            ];
            $lines[] = implode(',', $row);
        }
        return implode("\r\n", $lines) . "\r\n";
    }

    /**
     * @return array{rules: RedirectRule[], errors: string[]}
     */
    public static function importCsv(string $csvContent): array
    {
        $rules = [];
        $errors = [];
        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            return ['rules' => [], 'errors' => ['Unable to open memory stream for CSV parsing.']];
        }

        fwrite($stream, $csvContent);
        rewind($stream);

        $lineNo = 0;
        while (($row = fgetcsv($stream, 0, ',', '"', '')) !== false) {
            $lineNo++;
            if ($row === [null] || count($row) === 0) {
                continue;
            }
            // Skip header row
            if ($lineNo === 1 && strtolower(trim((string) $row[0])) === 'source') {
                continue;
            }
            $source = trim((string) ($row[0] ?? ''));
            $target = trim((string) ($row[1] ?? ''));
            $status = isset($row[2]) && trim((string) $row[2]) !== '' ? (int) $row[2] : 301;
            $matchType = isset($row[3]) && trim((string) $row[3]) !== '' ? trim((string) $row[3]) : 'exact';
            $preserveQuery = isset($row[4]) ? trim((string) $row[4]) !== '0' : true;
            $enabled = isset($row[5]) ? trim((string) $row[5]) !== '0' : true;

            if ($source === '') {
                $errors[] = "Line {$lineNo}: missing source path.";
                continue;
            }
            if ($status !== 410 && $target === '') {
                $errors[] = "Line {$lineNo}: missing target URL for status {$status}.";
                continue;
            }

            $rules[] = RedirectRule::fromArray([
                'source' => $source,
                'target' => $target,
                'statusCode' => $status,
                'matchType' => $matchType,
                'preserveQuery' => $preserveQuery,
                'enabled' => $enabled,
            ]);
        }

        fclose($stream);
        return ['rules' => $rules, 'errors' => $errors];
    }

    /**
     * Converts legacy `Simple 301 Redirects` `301_redirects` option array (source => target)
     * into clean RouteLoom RedirectRule objects.
     *
     * @param array<string, string> $legacyMap
     * @return RedirectRule[]
     */
    public static function fromSimple301Option(array $legacyMap): array
    {
        $rules = [];
        foreach ($legacyMap as $source => $target) {
            $src = trim((string) $source);
            $tgt = trim((string) $target);
            if ($src === '' || $tgt === '') {
                continue;
            }
            $isWildcard = str_contains($src, '*');
            $rules[] = RedirectRule::fromArray([
                'source' => $src,
                'target' => $tgt,
                'statusCode' => 301,
                'matchType' => $isWildcard ? 'wildcard' : 'exact',
                'preserveQuery' => true,
                'enabled' => true,
            ]);
        }
        return $rules;
    }

    private static function escapeCsv(string $value): string
    {
        if (preg_match('/[",\r\n]/', $value) === 1) {
            return '"' . str_replace('"', '""', $value) . '"';
        }
        return $value;
    }
}
