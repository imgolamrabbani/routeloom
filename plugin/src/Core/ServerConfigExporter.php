<?php
declare(strict_types=1);

namespace RouteLoom\Core;

if (!defined('ABSPATH') && PHP_SAPI !== 'cli') {
    exit;
}

final class ServerConfigExporter
{
    /**
     * Exports enabled rules to Apache `.htaccess` mod_rewrite directives.
     *
     * @param RedirectRule[] $rules
     */
    public static function exportHtaccess(array $rules): string
    {
        $lines = [
            '# BEGIN RouteLoom Redirects',
            '<IfModule mod_rewrite.c>',
            'RewriteEngine On',
        ];

        foreach ($rules as $rule) {
            if (!$rule->enabled) {
                continue;
            }
            $flags = $rule->statusCode === 410
                ? '[G,L]'
                : sprintf('[R=%d,L%s]', $rule->statusCode, $rule->preserveQuery ? ',QSA' : '');
            $target = $rule->statusCode === 410 ? '-' : $rule->target;

            if ($rule->matchType === 'exact') {
                $pattern = '^' . ltrim(preg_quote($rule->source, '/'), '/') . '/?$';
                $lines[] = sprintf('RewriteRule %s %s %s', $pattern, $target, $flags);
            } elseif ($rule->matchType === 'wildcard') {
                $pattern = '^' . str_replace('\\*', '(.*)', ltrim(preg_quote($rule->source, '/'), '/')) . '$';
                $lines[] = sprintf('RewriteRule %s %s %s', $pattern, $target, $flags);
            } else {
                $clean = trim($rule->source, '#');
                $lines[] = sprintf('RewriteRule %s %s %s', ltrim($clean, '/'), $target, $flags);
            }
        }

        $lines[] = '</IfModule>';
        $lines[] = '# END RouteLoom Redirects';

        return implode("\n", $lines) . "\n";
    }

    /**
     * Exports enabled rules to Nginx `location` / `rewrite` / `return` directives.
     *
     * @param RedirectRule[] $rules
     */
    public static function exportNginx(array $rules): string
    {
        $lines = ['# BEGIN RouteLoom Nginx Redirects'];

        foreach ($rules as $rule) {
            if (!$rule->enabled) {
                continue;
            }
            if ($rule->matchType === 'exact') {
                if ($rule->statusCode === 410) {
                    $lines[] = sprintf('location = %s { return 410; }', $rule->source);
                } else {
                    $lines[] = sprintf('location = %s { return %d %s; }', $rule->source, $rule->statusCode, $rule->target);
                }
            } elseif ($rule->matchType === 'wildcard') {
                $pattern = '^' . str_replace('\\*', '(.*)', preg_quote($rule->source, '/')) . '$';
                if ($rule->statusCode === 410) {
                    $lines[] = sprintf('location ~ %s { return 410; }', $pattern);
                } else {
                    $flag = $rule->statusCode === 301 ? 'permanent' : 'redirect';
                    $lines[] = sprintf('rewrite %s %s %s;', $pattern, $rule->target, $flag);
                }
            } else {
                $clean = trim($rule->source, '#');
                if ($rule->statusCode === 410) {
                    $lines[] = sprintf('location ~ %s { return 410; }', $clean);
                } else {
                    $flag = $rule->statusCode === 301 ? 'permanent' : 'redirect';
                    $lines[] = sprintf('rewrite %s %s %s;', $clean, $rule->target, $flag);
                }
            }
        }

        $lines[] = '# END RouteLoom Nginx Redirects';
        return implode("\n", $lines) . "\n";
    }
}
