<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require_once __DIR__ . '/../routeloom.php';

use RouteLoom\Core\ChainAuditor;
use RouteLoom\Core\CsvMigrator;
use RouteLoom\Core\LoopDetector;
use RouteLoom\Core\RedirectRule;
use RouteLoom\Core\RingBuffer404;
use RouteLoom\Core\RuleMatcher;
use RouteLoom\Core\ServerConfigExporter;

$passed = 0;
$failed = 0;

$assert = static function (bool $cond, string $label) use (&$passed, &$failed): void {
    if ($cond) {
        $passed++;
    } else {
        $failed++;
        fwrite(STDERR, "FAIL: {$label}\n");
    }
};

// 1. RuleMatcher: exact, wildcard, query preservation, 410, and Pro regex gating
$rules = [
    RedirectRule::fromArray(['id' => 'r1', 'source' => '/old-page', 'target' => '/new-page', 'statusCode' => 301, 'matchType' => 'exact']),
    RedirectRule::fromArray(['id' => 'r2', 'source' => '/blog/*', 'target' => '/articles/$1', 'statusCode' => 301, 'matchType' => 'wildcard']),
    RedirectRule::fromArray(['id' => 'r3', 'source' => '/gone', 'target' => '', 'statusCode' => 410, 'matchType' => 'exact']),
    RedirectRule::fromArray(['id' => 'r4', 'source' => '^/p/([0-9]+)$', 'target' => '/posts/$1', 'statusCode' => 302, 'matchType' => 'regex']),
];

$m1 = RuleMatcher::match('/old-page?utm_source=test', $rules, false);
$assert($m1 !== null && $m1['resolvedTarget'] === '/new-page?utm_source=test' && $m1['statusCode'] === 301, 'Exact match preserves query string');

$m2 = RuleMatcher::match('/blog/hello-world', $rules, false);
$assert($m2 !== null && $m2['resolvedTarget'] === '/articles/hello-world', 'Wildcard * substitutes $1');

$m3 = RuleMatcher::match('/gone', $rules, false);
$assert($m3 !== null && $m3['statusCode'] === 410 && $m3['resolvedTarget'] === '', '410 Gone returns empty target');

$m4Free = RuleMatcher::match('/p/42', $rules, false);
$assert($m4Free === null, 'Regex rule is ignored when allowRegex=false (Free)');

$m4Pro = RuleMatcher::match('/p/42', $rules, true);
$assert($m4Pro !== null && $m4Pro['resolvedTarget'] === '/posts/42' && $m4Pro['statusCode'] === 302, 'Regex rule matches & captures $1 when allowRegex=true (Pro)');

// 2. LoopDetector: self-redirect + transitive cycle + invalid regex
$selfLoop = RedirectRule::fromArray(['id' => 's1', 'source' => '/a', 'target' => '/a']);
$assert(LoopDetector::validateRule($selfLoop, [])['valid'] === false, 'LoopDetector blocks self-redirect /a -> /a');

$existingChain = [
    RedirectRule::fromArray(['id' => 'c1', 'source' => '/a', 'target' => '/b']),
    RedirectRule::fromArray(['id' => 'c2', 'source' => '/b', 'target' => '/c']),
];
$closingLoop = RedirectRule::fromArray(['id' => 'c3', 'source' => '/c', 'target' => '/a']);
$assert(LoopDetector::validateRule($closingLoop, $existingChain)['valid'] === false, 'LoopDetector blocks 3-hop cycle /a -> /b -> /c -> /a');

$safeRule = RedirectRule::fromArray(['id' => 'c4', 'source' => '/c', 'target' => '/final']);
$assert(LoopDetector::validateRule($safeRule, $existingChain)['valid'] === true, 'LoopDetector allows acyclic rule');

$badRegex = RedirectRule::fromArray(['id' => 'br1', 'source' => '^/unclosed([0-9+', 'target' => '/x', 'matchType' => 'regex']);
$assert(LoopDetector::validateRule($badRegex, [])['valid'] === false, 'LoopDetector rejects invalid PCRE regex');

// 3. RingBuffer404: deduplication, hit count increment, and strict maxEntries cap
$ring = [];
$ring = RingBuffer404::record($ring, '/missing-1', 'https://google.com', '2026-11-27T01:00:00Z', 3);
$ring = RingBuffer404::record($ring, '/missing-2', '', '2026-11-27T01:01:00Z', 3);
$ring = RingBuffer404::record($ring, '/missing-1', '', '2026-11-27T01:02:00Z', 3);
$ring = RingBuffer404::record($ring, '/missing-3', '', '2026-11-27T01:03:00Z', 3);
$ring = RingBuffer404::record($ring, '/missing-4', '', '2026-11-27T01:04:00Z', 3);

$assert(count($ring) === 3, 'RingBuffer404 enforces strict maxEntries cap');
$assert($ring[0]['path'] === '/missing-4', 'RingBuffer404 keeps most recent entry at index 0');
$foundMissing1 = array_values(array_filter($ring, static fn(array $e): bool => $e['path'] === '/missing-1'));
$assert(count($foundMissing1) === 1 && $foundMissing1[0]['hits'] === 2, 'RingBuffer404 increments hit count on repeat 404');

// 4. CsvMigrator: round-trip export/import + Simple 301 Redirects option converter
$csv = CsvMigrator::exportCsv($rules);
$imported = CsvMigrator::importCsv($csv);
$assert(count($imported['rules']) === 4 && count($imported['errors']) === 0, 'CsvMigrator round-trips 4 rules cleanly');

$legacyImported = CsvMigrator::fromSimple301Option([
    '/legacy-about' => '/about',
    '/old-docs/*' => '/docs/$1',
]);
$assert(count($legacyImported) === 2 && $legacyImported[1]->matchType === 'wildcard', 'CsvMigrator converts Simple 301 Redirects map');

// 4b. Auto-detecting multi-plugin CSV migrator (Redirection, Yoast/RankMath, Simple 301, malformed + loop guard)
$redirectionCsv = "source,target,regex,code,hits\n/old-red,/new-red,0,301,12\n^/cat/([0-9]+)$,/category/$1,1,302,4\n/self,/self,0,301,0\n";
$assert(CsvMigrator::detectFormat($redirectionCsv) === 'redirection', 'detectFormat identifies Redirection CSV');
$redRes = CsvMigrator::importAuto($redirectionCsv);
$assert($redRes['format'] === 'redirection' && count($redRes['rules']) === 2 && $redRes['skipped'] === 1, 'importAuto imports Redirection CSV and blocks self-loop');
$assert($redRes['rules'][1]->matchType === 'regex' && $redRes['rules'][1]->statusCode === 302, 'importAuto preserves Redirection regex + status code');

$yoastCsv = "Origin,Target,Type,Format\n/yoast-old,/yoast-new,301,plain\n/gone-url,,410,plain\n,missing-source,301,plain\n";
$assert(CsvMigrator::detectFormat($yoastCsv) === 'yoast_rankmath', 'detectFormat identifies Yoast/RankMath CSV');
$yoastRes = CsvMigrator::importAuto($yoastCsv);
$assert($yoastRes['format'] === 'yoast_rankmath' && count($yoastRes['rules']) === 2 && $yoastRes['skipped'] === 1, 'importAuto imports Yoast/RankMath CSV and skips malformed rows');
$assert($yoastRes['rules'][1]->statusCode === 410, 'importAuto supports 410 Gone in Yoast/RankMath CSV');

$simpleCsv = "/simple-a,/simple-b\n/simple-wild/*,/dest/$1\n/bad-no-target,\n";
$assert(CsvMigrator::detectFormat($simpleCsv) === 'simple_301', 'detectFormat falls back to simple_301');
$simpleRes = CsvMigrator::importAuto($simpleCsv);
$assert($simpleRes['format'] === 'simple_301' && count($simpleRes['rules']) === 2 && $simpleRes['skipped'] === 1, 'importAuto imports Simple 301 CSV and skips missing targets');

// 5. ServerConfigExporter: Apache .htaccess & Nginx
$htaccess = ServerConfigExporter::exportHtaccess($rules);
$assert(str_contains($htaccess, 'RewriteEngine On') && str_contains($htaccess, '[R=301,L,QSA]') && str_contains($htaccess, '[G,L]'), 'ServerConfigExporter generates Apache .htaccess');

$nginx = ServerConfigExporter::exportNginx($rules);
$assert(str_contains($nginx, 'location = /old-page { return 301 /new-page; }') && str_contains($nginx, 'return 410;'), 'ServerConfigExporter generates Nginx config');

// 6. ChainAuditor: detects multi-hop chains, loops, and duplicates
$auditInput = [
    RedirectRule::fromArray(['id' => 'a1', 'source' => '/step1', 'target' => '/step2']),
    RedirectRule::fromArray(['id' => 'a2', 'source' => '/step2', 'target' => '/step3']),
    RedirectRule::fromArray(['id' => 'a3', 'source' => '/dup', 'target' => '/x']),
    RedirectRule::fromArray(['id' => 'a4', 'source' => '/dup', 'target' => '/y']),
];
$audit = ChainAuditor::audit($auditInput);
$assert($audit['summary']['chainCount'] === 1 && $audit['summary']['duplicateCount'] === 1, 'ChainAuditor detects 2-hop chain and duplicate source');

echo "Core & Pro Suite: {$passed} passed, {$failed} failed\n";

// 7. Run @billing-ops LicensingTest
$licensingTestFile = __DIR__ . '/LicensingTest.php';
$licensingFailed = 0;
if (is_file($licensingTestFile)) {
    require_once $licensingTestFile;
    if (class_exists('\\RouteLoom\\Tests\\LicensingTest')) {
        $licRes = \RouteLoom\Tests\LicensingTest::run();
        $licensingFailed = (int) ($licRes['failed'] ?? 0);
        echo sprintf("Licensing Suite: %d passed, %d failed\n", (int) ($licRes['passed'] ?? 0), $licensingFailed);
    }
}

exit(($failed + $licensingFailed) === 0 ? 0 : 1);
