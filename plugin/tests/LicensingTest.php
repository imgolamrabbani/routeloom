<?php
declare(strict_types=1);

namespace RouteLoom\Tests;

require_once __DIR__ . '/../includes/Licensing/PolarHttpClientInterface.php';
require_once __DIR__ . '/../includes/Licensing/WpPolarHttpClient.php';
require_once __DIR__ . '/../includes/Licensing/LicenseStoreInterface.php';
require_once __DIR__ . '/../includes/Licensing/PolarLicenseManager.php';
require_once __DIR__ . '/../includes/Licensing/FeatureGate.php';

use RouteLoom\Licensing\FeatureGate;
use RouteLoom\Licensing\LicenseStoreInterface;
use RouteLoom\Licensing\PolarHttpClientInterface;
use RouteLoom\Licensing\PolarLicenseManager;

final class InMemoryLicenseStore implements LicenseStoreInterface
{
    /** @var array<string, mixed> */
    public array $data = [];

    public function get(string $key, mixed $default = null): mixed
    {
        return array_key_exists($key, $this->data) ? $this->data[$key] : $default;
    }

    public function set(string $key, mixed $value): bool
    {
        $this->data[$key] = $value;
        return true;
    }

    public function delete(string $key): bool
    {
        unset($this->data[$key]);
        return true;
    }
}

final class StubPolarHttpClient implements PolarHttpClientInterface
{
    /** @var array<int, array{url: string, payload: array<string, mixed>}> */
    public array $calls = [];

    /** @var array<int, array{status: int, body: array<string, mixed>|null, error: ?string}> */
    private array $queue = [];

    /**
     * @param array{status: int, body: array<string, mixed>|null, error: ?string} $response
     */
    public function enqueue(array $response): void
    {
        $this->queue[] = $response;
    }

    public function postJson(string $url, array $payload): array
    {
        $this->calls[] = ['url' => $url, 'payload' => $payload];
        if ($this->queue === []) {
            return ['status' => 500, 'body' => null, 'error' => 'No stubbed response'];
        }
        return array_shift($this->queue);
    }
}

final class LicensingTest
{
    /**
     * @return array{passed: int, failed: int, failures: string[]}
     */
    public static function run(): array
    {
        $passed = 0;
        $failed = 0;
        $failures = [];

        $assert = static function (bool $condition, string $label) use (&$passed, &$failed, &$failures): void {
            if ($condition) {
                $passed++;
            } else {
                $failed++;
                $failures[] = $label;
            }
        };

        // 1. Key masking
        $assert(
            PolarLicenseManager::maskLicenseKey('ROUTELOOM-A1B2-C3D4-9F2A') === 'ROUTELOOM-****-9F2A',
            'maskLicenseKey formats ROUTELOOM hyphenated keys'
        );
        $assert(
            PolarLicenseManager::maskLicenseKey('   ') === '****',
            'maskLicenseKey handles blank input'
        );

        // 2. Fresh free state
        $store = new InMemoryLicenseStore();
        $http = new StubPolarHttpClient();
        $now = 1764200000;
        $mgr = new PolarLicenseManager(
            $store,
            $http,
            PolarLicenseManager::DEFAULT_ORGANIZATION_ID,
            PolarLicenseManager::DEFAULT_API_BASE_URL,
            static function () use (&$now): int {
                return $now;
            }
        );

        $assert(!$mgr->isPro(), 'fresh manager starts free');
        $assert($mgr->getState()['tier'] === 'free', 'fresh state tier is free');

        // 3. Invalid / empty key rejection
        $emptyRes = $mgr->activate('   ', 'example.com');
        $assert(!$emptyRes['ok'] && !$mgr->isPro() && count($http->calls) === 0, 'empty key rejected without HTTP call');

        $http->enqueue(['status' => 404, 'body' => ['detail' => 'Not found'], 'error' => null]);
        $badRes = $mgr->activate('ROUTELOOM-BAD-KEY', 'example.com');
        $assert(!$badRes['ok'] && !$mgr->isPro(), '404 activation rejected');

        // 4. Valid activation + persistence
        $http->enqueue([
            'status' => 200,
            'body'   => [
                'id'          => 'act_rl_001',
                'license_key' => [
                    'status' => 'granted',
                    'key'    => 'ROUTELOOM-1111-2222-9F2A',
                ],
            ],
            'error'  => null,
        ]);
        $okRes = $mgr->activate('  ROUTELOOM-1111-2222-9F2A  ', 'example.com');
        $assert($okRes['ok'] && $mgr->isPro(), 'valid activation grants Pro');
        $assert($okRes['state']['keyMask'] === 'ROUTELOOM-****-9F2A', 'activation stores masked key');
        $assert($okRes['state']['activationId'] === 'act_rl_001', 'activation stores activationId');
        $assert($store->get(PolarLicenseManager::OPTION_KEY) === 'ROUTELOOM-1111-2222-9F2A', 'activation persists raw key');

        // 5. <72h cache hit (0 HTTP calls)
        $callsBefore = count($http->calls);
        $now += PolarLicenseManager::REVALIDATE_INTERVAL_SECONDS - 60;
        $cachedState = $mgr->refreshIfNeeded();
        $assert(count($http->calls) === $callsBefore && $cachedState['tier'] === 'pro', '<72h refresh trusts cache with 0 HTTP calls');

        // 6. >=72h silent refresh extends grace
        $now += 120; // now >= 72h
        $http->enqueue(['status' => 200, 'body' => ['status' => 'granted'], 'error' => null]);
        $refreshed = $mgr->refreshIfNeeded();
        $assert(count($http->calls) === $callsBefore + 1, '>=72h triggers validate HTTP call');
        $assert($refreshed['tier'] === 'pro' && !$refreshed['offlineGraceActive'], 'successful refresh keeps Pro and clears offlineGraceActive');

        // 7. Network / 5xx error within 14-day grace keeps Pro with offlineGraceActive=true
        $now += 5 * 86400; // 5 days (>72h, <=14d)
        $http->enqueue(['status' => 0, 'body' => null, 'error' => 'cURL error 28: Operation timed out']);
        $graceState = $mgr->refreshIfNeeded();
        $assert($mgr->isPro() && $graceState['offlineGraceActive'] === true, 'transient error inside 14-day grace keeps Pro with offlineGraceActive=true');

        // 8. Expired 14-day grace downgrades to free
        $now += PolarLicenseManager::OFFLINE_GRACE_SECONDS + 10;
        $http->enqueue(['status' => 503, 'body' => null, 'error' => null]);
        $expiredState = $mgr->refreshIfNeeded();
        $assert(!$mgr->isPro() && $expiredState['tier'] === 'free', 'expired 14-day grace downgrades to free');

        // 9. Explicit 422 revocation immediately downgrades even within grace
        $http->enqueue([
            'status' => 200,
            'body'   => ['id' => 'act_rl_rev', 'status' => 'granted', 'key' => 'ROUTELOOM-REV1-REV2-ABCD'],
            'error'  => null,
        ]);
        $mgr->activate('ROUTELOOM-REV1-REV2-ABCD', 'example.com');
        $now += 4 * 86400;
        $http->enqueue(['status' => 422, 'body' => ['detail' => 'Revoked'], 'error' => null]);
        $revokedState = $mgr->refreshIfNeeded();
        $assert(!$mgr->isPro() && $revokedState['tier'] === 'free', 'explicit 422 revokes Pro immediately');
        $assert($store->get(PolarLicenseManager::OPTION_KEY) === null, 'revocation clears stored key');

        // 10. Persistence across fresh manager restart + best-effort deactivation
        $http->enqueue([
            'status' => 200,
            'body'   => ['id' => 'act_rl_pers', 'status' => 'granted', 'key' => 'ROUTELOOM-PERS-IST1-5555'],
            'error'  => null,
        ]);
        $mgr->activate('ROUTELOOM-PERS-IST1-5555', 'example.com');

        $restarted = new PolarLicenseManager(
            $store,
            $http,
            PolarLicenseManager::DEFAULT_ORGANIZATION_ID,
            PolarLicenseManager::DEFAULT_API_BASE_URL,
            static function () use (&$now): int {
                return $now;
            }
        );
        $assert($restarted->isPro() && $restarted->getState()['keyMask'] === 'ROUTELOOM-****-5555', 'Pro state persists across fresh manager instance');

        // FeatureGate Pro check across all 4 features
        $checkoutUrl = 'https://buy.polar.sh/polar_cl_routeloom_pro';
        $gate = new FeatureGate($restarted, $checkoutUrl);
        $blockedCalls = [];
        $allFeatures = [
            FeatureGate::FEATURE_REGEX_RULES,
            FeatureGate::FEATURE_MONITOR_404,
            FeatureGate::FEATURE_SERVER_EXPORT,
            FeatureGate::FEATURE_CHAIN_AUDIT,
        ];
        foreach ($allFeatures as $feat) {
            $assert($gate->isAllowed($feat), "FeatureGate allows {$feat} when Pro");
            $assert($gate->getFeatureInfo($feat) !== null, "FeatureGate provides metadata for {$feat}");
        }
        $assert(!$gate->isAllowed('unknown_feature'), 'FeatureGate rejects unknown feature IDs');

        // Deactivate (even with offline error -> best-effort clears local state)
        $http->enqueue(['status' => 0, 'body' => null, 'error' => 'offline']);
        $deactState = $restarted->deactivate();
        $assert(!$restarted->isPro() && $deactState['tier'] === 'free', 'deactivate clears Pro state even when offline');
        $assert($store->get(PolarLicenseManager::OPTION_KEY) === null, 'deactivate deletes stored key');

        // FeatureGate Free check
        foreach ($allFeatures as $feat) {
            $allowed = $gate->requirePro($feat, static function (string $f, string $url) use (&$blockedCalls): void {
                $blockedCalls[] = [$f, $url];
            });
            $assert(!$allowed, "FeatureGate blocks {$feat} when Free");
        }
        $assert(count($blockedCalls) === 4 && $blockedCalls[0][1] === $checkoutUrl, 'FeatureGate invokes onBlocked with checkoutUrl');

        return [
            'passed'   => $passed,
            'failed'   => $failed,
            'failures' => $failures,
        ];
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $result = LicensingTest::run();
    echo sprintf("LicensingTest: %d passed, %d failed\n", $result['passed'], $result['failed']);
    if ($result['failed'] > 0) {
        foreach ($result['failures'] as $failure) {
            fwrite(STDERR, "  FAIL: {$failure}\n");
        }
        exit(1);
    }
    exit(0);
}
