<?php
declare(strict_types=1);

namespace RouteLoom\Licensing;

if (!defined('ABSPATH') && PHP_SAPI !== 'cli') {
    exit;
}

/**
 * Polar.sh License Manager for RouteLoom (72h cache + 14-day offline grace).
 * Decoupled from WordPress globals so CLI unit tests run with zero WP runtime.
 */
final class PolarLicenseManager
{
    public const DEFAULT_ORGANIZATION_ID = 'c9b3a57f-c07f-4f81-b9b8-aa9f5b497a1e';
    public const DEFAULT_API_BASE_URL = 'https://api.polar.sh';
    public const OPTION_KEY = 'routeloom_license_key';
    public const OPTION_STATE = 'routeloom_license_state';
    public const REVALIDATE_INTERVAL_SECONDS = 259200; // 72 hours
    public const OFFLINE_GRACE_SECONDS = 1209600;      // 14 days

    private readonly string $apiBaseUrl;

    /** @var callable(): int */
    private $nowFn;

    /**
     * @param LicenseStoreInterface    $store
     * @param PolarHttpClientInterface $http
     * @param string                   $organizationId
     * @param string                   $apiBaseUrl
     * @param (callable(): int)|null   $nowFn
     */
    public function __construct(
        private readonly LicenseStoreInterface $store,
        private readonly PolarHttpClientInterface $http,
        private readonly string $organizationId = self::DEFAULT_ORGANIZATION_ID,
        string $apiBaseUrl = self::DEFAULT_API_BASE_URL,
        ?callable $nowFn = null
    ) {
        $this->apiBaseUrl = rtrim($apiBaseUrl, '/');
        $this->nowFn = $nowFn ?? static fn(): int => time();
    }

    public static function maskLicenseKey(string $rawKey): string
    {
        $trimmed = trim($rawKey);
        if ($trimmed === '') {
            return '****';
        }

        $parts = array_values(array_filter(explode('-', $trimmed), static fn(string $p): bool => $p !== ''));
        if (count($parts) >= 2) {
            $prefix = $parts[0];
            $last = $parts[count($parts) - 1];
            $suffix = strlen($last) >= 4 ? substr($last, -4) : $last;
            return sprintf('%s-****-%s', $prefix, $suffix);
        }

        if (strlen($trimmed) > 8) {
            return sprintf('%s-****-%s', substr($trimmed, 0, 4), substr($trimmed, -4));
        }

        return sprintf('****-%s', substr($trimmed, -4));
    }

    /**
     * @return array{
     *   tier: string,
     *   keyMask: ?string,
     *   activationId: ?string,
     *   validatedAtIso: ?string,
     *   graceUntilIso: ?string,
     *   offlineGraceActive: bool
     * }
     */
    public function getState(): array
    {
        $stored = $this->store->get(self::OPTION_STATE, null);
        if (!is_array($stored) || ($stored['tier'] ?? 'free') !== 'pro') {
            return self::freeState();
        }

        return [
            'tier'               => 'pro',
            'keyMask'            => isset($stored['keyMask']) && is_string($stored['keyMask']) ? $stored['keyMask'] : null,
            'activationId'       => isset($stored['activationId']) && is_string($stored['activationId']) ? $stored['activationId'] : null,
            'validatedAtIso'     => isset($stored['validatedAtIso']) && is_string($stored['validatedAtIso']) ? $stored['validatedAtIso'] : null,
            'graceUntilIso'      => isset($stored['graceUntilIso']) && is_string($stored['graceUntilIso']) ? $stored['graceUntilIso'] : null,
            'offlineGraceActive' => (bool) ($stored['offlineGraceActive'] ?? false),
        ];
    }

    public function isPro(): bool
    {
        return $this->getState()['tier'] === 'pro';
    }

    /**
     * Activate a Polar.sh license key for this WordPress site.
     *
     * @return array{ok: bool, state: array<string, mixed>, error: ?string}
     */
    public function activate(string $rawKey, string $label = 'wordpress-site'): array
    {
        $trimmedKey = trim($rawKey);
        if ($trimmedKey === '') {
            return [
                'ok'    => false,
                'state' => $this->getState(),
                'error' => 'License key cannot be empty.',
            ];
        }

        $siteLabel = trim($label) !== '' ? trim($label) : 'wordpress-site';
        $response = $this->http->postJson(
            $this->apiBaseUrl . '/v1/customer-portal/license-keys/activate',
            [
                'key'             => $trimmedKey,
                'organization_id' => $this->organizationId,
                'label'           => $siteLabel,
            ]
        );

        if ($response['error'] !== null || $response['status'] === 0) {
            return [
                'ok'    => false,
                'state' => $this->getState(),
                'error' => 'Network error contacting Polar.sh: ' . ($response['error'] ?? 'connection failed'),
            ];
        }

        if ($response['status'] < 200 || $response['status'] >= 300) {
            return [
                'ok'    => false,
                'state' => $this->getState(),
                'error' => sprintf('License activation rejected (HTTP %d).', $response['status']),
            ];
        }

        $body = is_array($response['body']) ? $response['body'] : [];
        $licenseObj = isset($body['license_key']) && is_array($body['license_key']) ? $body['license_key'] : [];
        $status = (string) ($licenseObj['status'] ?? $body['status'] ?? '');

        if ($status !== 'granted') {
            return [
                'ok'    => false,
                'state' => $this->getState(),
                'error' => sprintf('License key is not active (status: %s).', $status !== '' ? $status : 'unknown'),
            ];
        }

        $effectiveKey = trim((string) ($licenseObj['key'] ?? $body['key'] ?? $trimmedKey));
        $activationId = isset($body['id']) && is_string($body['id']) && $body['id'] !== '' ? $body['id'] : null;
        $now = ($this->nowFn)();

        $nextState = [
            'tier'               => 'pro',
            'keyMask'            => self::maskLicenseKey($effectiveKey),
            'activationId'       => $activationId,
            'validatedAtIso'     => gmdate('c', $now),
            'graceUntilIso'      => gmdate('c', $now + self::OFFLINE_GRACE_SECONDS),
            'offlineGraceActive' => false,
        ];

        $this->store->set(self::OPTION_KEY, $effectiveKey);
        $this->store->set(self::OPTION_STATE, $nextState);

        return [
            'ok'    => true,
            'state' => $nextState,
            'error' => null,
        ];
    }

    /**
     * Trust cached state under 72h; refresh silently >= 72h; honor 14-day offline grace on transient failures.
     *
     * @return array{
     *   tier: string,
     *   keyMask: ?string,
     *   activationId: ?string,
     *   validatedAtIso: ?string,
     *   graceUntilIso: ?string,
     *   offlineGraceActive: bool
     * }
     */
    public function refreshIfNeeded(bool $force = false): array
    {
        $current = $this->getState();
        if ($current['tier'] !== 'pro') {
            return self::freeState();
        }

        $now = ($this->nowFn)();
        $validatedAt = $current['validatedAtIso'] !== null ? strtotime($current['validatedAtIso']) : false;
        $graceUntil = $current['graceUntilIso'] !== null ? strtotime($current['graceUntilIso']) : false;

        if (!$force && is_int($validatedAt) && ($now - $validatedAt) < self::REVALIDATE_INTERVAL_SECONDS) {
            return $current;
        }

        $storedKey = $this->store->get(self::OPTION_KEY, null);
        if (!is_string($storedKey) || trim($storedKey) === '') {
            return $this->downgradeToFree(true);
        }

        $payload = [
            'key'             => trim($storedKey),
            'organization_id' => $this->organizationId,
        ];
        if ($current['activationId'] !== null && $current['activationId'] !== '') {
            $payload['activation_id'] = $current['activationId'];
        }

        $response = $this->http->postJson(
            $this->apiBaseUrl . '/v1/customer-portal/license-keys/validate',
            $payload
        );

        // Explicit revocation on 400/404/422
        if (in_array($response['status'], [400, 404, 422], true)) {
            return $this->downgradeToFree(true);
        }

        // Transient network / 5xx / 429 error -> honor 14-day offline grace
        if ($response['error'] !== null || $response['status'] < 200 || $response['status'] >= 300) {
            if (is_int($graceUntil) && $now <= $graceUntil) {
                $graceState = $current;
                $graceState['offlineGraceActive'] = true;
                $this->store->set(self::OPTION_STATE, $graceState);
                return $graceState;
            }
            return $this->downgradeToFree(false);
        }

        $body = is_array($response['body']) ? $response['body'] : [];
        $licenseObj = isset($body['license_key']) && is_array($body['license_key']) ? $body['license_key'] : [];
        $status = (string) ($body['status'] ?? $licenseObj['status'] ?? '');

        if ($status !== 'granted') {
            return $this->downgradeToFree(true);
        }

        $refreshed = [
            'tier'               => 'pro',
            'keyMask'            => $current['keyMask'] ?? self::maskLicenseKey($storedKey),
            'activationId'       => $current['activationId'],
            'validatedAtIso'     => gmdate('c', $now),
            'graceUntilIso'      => gmdate('c', $now + self::OFFLINE_GRACE_SECONDS),
            'offlineGraceActive' => false,
        ];
        $this->store->set(self::OPTION_STATE, $refreshed);

        return $refreshed;
    }

    /**
     * Best-effort remote deactivation + guaranteed local cleanup.
     *
     * @return array{
     *   tier: string,
     *   keyMask: ?string,
     *   activationId: ?string,
     *   validatedAtIso: ?string,
     *   graceUntilIso: ?string,
     *   offlineGraceActive: bool
     * }
     */
    public function deactivate(): array
    {
        $current = $this->getState();
        $storedKey = $this->store->get(self::OPTION_KEY, null);

        if (is_string($storedKey) && trim($storedKey) !== '' && $current['activationId'] !== null) {
            $this->http->postJson(
                $this->apiBaseUrl . '/v1/customer-portal/license-keys/deactivate',
                [
                    'key'             => trim($storedKey),
                    'organization_id' => $this->organizationId,
                    'activation_id'   => $current['activationId'],
                ]
            );
        }

        return $this->downgradeToFree(true);
    }

    /**
     * @return array{
     *   tier: string,
     *   keyMask: ?string,
     *   activationId: ?string,
     *   validatedAtIso: ?string,
     *   graceUntilIso: ?string,
     *   offlineGraceActive: bool
     * }
     */
    private function downgradeToFree(bool $clearKey): array
    {
        if ($clearKey) {
            $this->store->delete(self::OPTION_KEY);
        }
        $free = self::freeState();
        $this->store->set(self::OPTION_STATE, $free);
        return $free;
    }

    /**
     * @return array{
     *   tier: string,
     *   keyMask: ?string,
     *   activationId: ?string,
     *   validatedAtIso: ?string,
     *   graceUntilIso: ?string,
     *   offlineGraceActive: bool
     * }
     */
    private static function freeState(): array
    {
        return [
            'tier'               => 'free',
            'keyMask'            => null,
            'activationId'       => null,
            'validatedAtIso'     => null,
            'graceUntilIso'      => null,
            'offlineGraceActive' => false,
        ];
    }
}
