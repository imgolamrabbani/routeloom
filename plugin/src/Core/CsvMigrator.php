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

    /**
     * Auto-detects CSV dialect from the header row.
     * Supports: 'redirection', 'yoast_rankmath', 'routeloom', 'simple_301'.
     */
    public static function detectFormat(string $csvContent): string
    {
        $clean = ltrim($csvContent, "\xEF\xBB\xBF\r\n\t ");
        if ($clean === '') {
            return 'simple_301';
        }
        $firstLine = strtok($clean, "\r\n");
        if (!is_string($firstLine)) {
            return 'simple_301';
        }
        $headers = array_map(
            static fn(string $h): string => strtolower(trim($h, " \t\"'")),
            str_getcsv($firstLine, ',', '"', '')
        );

        if (in_array('origin', $headers, true) && in_array('target', $headers, true)) {
            return 'yoast_rankmath';
        }
        if (in_array('source', $headers, true) && in_array('target', $headers, true) && in_array('regex', $headers, true)) {
            return 'redirection';
        }
        if (in_array('source', $headers, true) && in_array('status_code', $headers, true)) {
            return 'routeloom';
        }
        return 'simple_301';
    }

    /**
     * Auto-detects CSV dialect (Redirection, Yoast SEO / RankMath, Simple 301 Redirects, or RouteLoom)
     * and imports sanitized, loop-checked RedirectRule objects.
     *
     * @param RedirectRule[] $existingRules
     * @return array{format: string, rules: RedirectRule[], skipped: int}
     */
    public static function importAuto(string $csvContent, array $existingRules = []): array
    {
        $format = self::detectFormat($csvContent);
        $rules = [];
        $skipped = 0;

        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            return ['format' => $format, 'rules' => [], 'skipped' => 0];
        }
        fwrite($stream, ltrim($csvContent, "\xEF\xBB\xBF"));
        rewind($stream);

        $lineNo = 0;
        $headerMap = [];
        $accumulated = $existingRules;

        while (($row = fgetcsv($stream, 0, ',', '"', '')) !== false) {
            $lineNo++;
            if ($row === [null] || count($row) === 0 || (count($row) === 1 && trim((string) $row[0]) === '')) {
                continue;
            }

            if ($lineNo === 1) {
                $lower = array_map(static fn(?string $v): string => strtolower(trim((string) $v)), $row);
                if (
                    in_array('source', $lower, true) ||
                    in_array('origin', $lower, true) ||
                    in_array('request', $lower, true)
                ) {
                    foreach ($lower as $idx => $name) {
                        $headerMap[$name] = $idx;
                    }
                    continue;
                }
            }

            $source = '';
            $target = '';
            $status = 301;
            $matchType = 'exact';
            $preserveQuery = true;
            $enabled = true;

            if ($format === 'redirection') {
                $source = trim((string) ($row[$headerMap['source'] ?? 0] ?? ''));
                $target = trim((string) ($row[$headerMap['target'] ?? 1] ?? ''));
                $isRegex = in_array(strtolower(trim((string) ($row[$headerMap['regex'] ?? 2] ?? '0'))), ['1', 'true', 'yes'], true);
                $status = (int) ($row[$headerMap['code'] ?? 3] ?? 301);
                $matchType = $isRegex ? 'regex' : (str_contains($source, '*') ? 'wildcard' : 'exact');
            } elseif ($format === 'yoast_rankmath') {
                $source = trim((string) ($row[$headerMap['origin'] ?? 0] ?? ''));
                $target = trim((string) ($row[$headerMap['target'] ?? 1] ?? ''));
                $status = (int) ($row[$headerMap['type'] ?? 2] ?? 301);
                $fmtCol = strtolower(trim((string) ($row[$headerMap['format'] ?? 3] ?? 'plain')));
                $matchType = $fmtCol === 'regex' ? 'regex' : (str_contains($source, '*') ? 'wildcard' : 'exact');
            } elseif ($format === 'routeloom') {
                $source = trim((string) ($row[$headerMap['source'] ?? 0] ?? ''));
                $target = trim((string) ($row[$headerMap['target'] ?? 1] ?? ''));
                $status = (int) ($row[$headerMap['status_code'] ?? 2] ?? 301);
                $matchType = trim((string) ($row[$headerMap['match_type'] ?? 3] ?? 'exact'));
                $preserveQuery = trim((string) ($row[$headerMap['preserve_query'] ?? 4] ?? '1')) !== '0';
                $enabled = trim((string) ($row[$headerMap['enabled'] ?? 5] ?? '1')) !== '0';
            } else {
                // simple_301 (2-column source,target)
                $source = trim((string) ($row[0] ?? ''));
                $target = trim((string) ($row[1] ?? ''));
                $status = isset($row[2]) && trim((string) $row[2]) !== '' ? (int) $row[2] : 301;
                $matchType = str_contains($source, '*') ? 'wildcard' : 'exact';
            }

            if ($source === '' || ($status !== 410 && $target === '')) {
                $skipped++;
                continue;
            }
            if (!in_array($status, RedirectRule::VALID_STATUS_CODES, true)) {
                $status = 301;
            }

            $candidate = RedirectRule::fromArray([
                'source' => $source,
                'target' => $target,
                'statusCode' => $status,
                'matchType' => $matchType,
                'preserveQuery' => $preserveQuery,
                'enabled' => $enabled,
            ]);

            $check = LoopDetector::validateRule($candidate, $accumulated);
            if (!$check['valid']) {
                $skipped++;
                continue;
            }

            $rules[] = $candidate;
            $accumulated[] = $candidate;
        }

        fclose($stream);
        return [
            'format' => $format,
            'rules' => $rules,
            'skipped' => $skipped,
        ];
    }

    private static function escapeCsv(string $value): string
    {
        if (preg_match('/[",\r\n]/', $value) === 1) {
            return '"' . str_replace('"', '""', $value) . '"';
        }
        return $value;
    }
}
