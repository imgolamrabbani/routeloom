<?php
declare(strict_types=1);

namespace RouteLoom\Core;

if (!defined('ABSPATH') && PHP_SAPI !== 'cli') {
    exit;
}

final class ChainAuditor
{
    /**
     * Audits redirect rules locally for multi-hop chains (length >= 2), cycles/loops, and duplicate sources.
     *
     * @param RedirectRule[] $rules
     * @return array{
     *   chains: array<int, array{start: string, hops: string[], length: int}>,
     *   loops: array<int, string[]>,
     *   duplicates: array<int, string>,
     *   summary: array{totalRules: int, chainCount: int, loopCount: int, duplicateCount: int}
     * }
     */
    public static function audit(array $rules): array
    {
        /** @var array<string, int> $sourceCounts */
        $sourceCounts = [];
        /** @var array<string, string> $edges */
        $edges = [];

        foreach ($rules as $rule) {
            if (!$rule->enabled) {
                continue;
            }
            $src = $rule->matchType === 'regex' ? $rule->source : RedirectRule::normalizePath($rule->source);
            $sourceCounts[$src] = ($sourceCounts[$src] ?? 0) + 1;

            if ($rule->matchType === 'exact' && $rule->statusCode !== 410) {
                $tgt = trim($rule->target);
                if ($tgt !== '' && !str_starts_with($tgt, 'http://') && !str_starts_with($tgt, 'https://')) {
                    $edges[$src] = RedirectRule::normalizePath($tgt);
                }
            }
        }

        $duplicates = [];
        foreach ($sourceCounts as $src => $count) {
            if ($count > 1) {
                $duplicates[] = $src;
            }
        }

        $chains = [];
        $loops = [];

        foreach (array_keys($edges) as $start) {
            $visited = [$start => true];
            $hops = [$start];
            $cursor = $edges[$start] ?? null;
            $isLoop = false;
            $guard = 50;

            while ($cursor !== null && $guard-- > 0) {
                $hops[] = $cursor;
                if (isset($visited[$cursor])) {
                    $isLoop = true;
                    break;
                }
                $visited[$cursor] = true;
                $cursor = $edges[$cursor] ?? null;
            }

            if ($isLoop) {
                $loops[] = $hops;
            } elseif (count($hops) >= 3) {
                // At least 2 redirects: A -> B -> C
                $chains[] = [
                    'start' => $start,
                    'hops' => $hops,
                    'length' => count($hops) - 1,
                ];
            }
        }

        return [
            'chains' => $chains,
            'loops' => $loops,
            'duplicates' => $duplicates,
            'summary' => [
                'totalRules' => count($rules),
                'chainCount' => count($chains),
                'loopCount' => count($loops),
                'duplicateCount' => count($duplicates),
            ],
        ];
    }
}
