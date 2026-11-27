<?php
declare(strict_types=1);

namespace RouteLoom\Core;

if (!defined('ABSPATH') && PHP_SAPI !== 'cli') {
    exit;
}

final class RuleMatcher
{
    public static function validateRegexPattern(string $pattern): bool
    {
        $delimited = self::toDelimitedRegex($pattern);
        return @preg_match($delimited, '') !== false;
    }

    private static function toDelimitedRegex(string $pattern): string
    {
        $trimmed = trim($pattern);
        if (strlen($trimmed) >= 2 && $trimmed[0] === '#' && strrpos($trimmed, '#') > 0) {
            return $trimmed;
        }
        $escaped = str_replace('#', '\\#', $trimmed);
        return '#' . $escaped . '#';
    }

    /**
     * Matches an incoming request URI against an ordered list of RedirectRule objects.
     *
     * @param RedirectRule[] $rules
     * @return array{rule: RedirectRule, resolvedTarget: string, statusCode: int}|null
     */
    public static function match(string $requestUri, array $rules, bool $allowRegex = false): ?array
    {
        $parts = parse_url($requestUri);
        $rawPath = is_array($parts) && isset($parts['path']) ? (string) $parts['path'] : $requestUri;
        $query = is_array($parts) && isset($parts['query']) ? (string) $parts['query'] : '';
        $normalizedPath = RedirectRule::normalizePath($rawPath);
        $fullPathWithQuery = $query !== '' ? $normalizedPath . '?' . $query : $normalizedPath;

        foreach ($rules as $rule) {
            if (!$rule->enabled) {
                continue;
            }

            if ($rule->matchType === 'exact') {
                $ruleHasQuery = str_contains($rule->source, '?');
                $candidate = $ruleHasQuery ? $fullPathWithQuery : $normalizedPath;
                if ($candidate === $rule->source) {
                    $resolved = $rule->statusCode === 410
                        ? ''
                        : self::appendQueryIfNeeded($rule->target, $ruleHasQuery ? '' : $query, $rule->preserveQuery);
                    return [
                        'rule' => $rule,
                        'resolvedTarget' => $resolved,
                        'statusCode' => $rule->statusCode,
                    ];
                }
                continue;
            }

            if ($rule->matchType === 'wildcard') {
                $wildcardRegex = '#^' . str_replace('\\*', '(.*)', preg_quote($rule->source, '#')) . '$#';
                if (@preg_match($wildcardRegex, $normalizedPath, $matches) === 1) {
                    $resolvedTarget = $rule->target;
                    for ($i = 1; $i < count($matches); $i++) {
                        $resolvedTarget = str_replace('$' . $i, $matches[$i], $resolvedTarget);
                    }
                    $resolved = $rule->statusCode === 410
                        ? ''
                        : self::appendQueryIfNeeded($resolvedTarget, $query, $rule->preserveQuery);
                    return [
                        'rule' => $rule,
                        'resolvedTarget' => $resolved,
                        'statusCode' => $rule->statusCode,
                    ];
                }
                continue;
            }

            if ($rule->matchType === 'regex' && $allowRegex) {
                $regex = self::toDelimitedRegex($rule->source);
                $subject = str_contains($rule->source, '?') || str_contains($rule->source, '\\?')
                    ? $fullPathWithQuery
                    : $normalizedPath;

                $prevLimit = ini_get('pcre.backtrack_limit');
                @ini_set('pcre.backtrack_limit', '100000');
                $matched = @preg_match($regex, $subject, $matches);
                if ($prevLimit !== false) {
                    @ini_set('pcre.backtrack_limit', (string) $prevLimit);
                }

                if ($matched === 1) {
                    $resolvedTarget = $rule->target;
                    for ($i = 1; $i < count($matches); $i++) {
                        $resolvedTarget = str_replace('$' . $i, $matches[$i], $resolvedTarget);
                    }
                    $resolved = $rule->statusCode === 410
                        ? ''
                        : self::appendQueryIfNeeded($resolvedTarget, $query, $rule->preserveQuery);
                    return [
                        'rule' => $rule,
                        'resolvedTarget' => $resolved,
                        'statusCode' => $rule->statusCode,
                    ];
                }
            }
        }

        return null;
    }

    private static function appendQueryIfNeeded(string $target, string $query, bool $preserveQuery): string
    {
        if (!$preserveQuery || $query === '' || $target === '') {
            return $target;
        }
        $sep = str_contains($target, '?') ? '&' : '?';
        return $target . $sep . $query;
    }
}
