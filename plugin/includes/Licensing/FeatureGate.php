<?php
declare(strict_types=1);

namespace RouteLoom\Licensing;

if (!defined('ABSPATH') && PHP_SAPI !== 'cli') {
    exit;
}

/**
 * Centralized Pro feature guard for RouteLoom.
 */
final class FeatureGate
{
    public const FEATURE_REGEX_RULES = 'regex_rules';
    public const FEATURE_MONITOR_404 = 'monitor_404';
    public const FEATURE_SERVER_EXPORT = 'server_export';
    public const FEATURE_CHAIN_AUDIT = 'chain_audit';

    /** @var array<string, array{title: string, summary: string}> */
    public const FEATURES = [
        self::FEATURE_REGEX_RULES => [
            'title'   => 'Regex & Query-Parameter Redirect Rules',
            'summary' => 'Create safe PCRE regex redirects with $1/$2 capture substitution, query-string rules, and a live URL tester.',
        ],
        self::FEATURE_MONITOR_404 => [
            'title'   => 'Zero-Bloat Ring-Buffer 404 Monitor',
            'summary' => 'Track top 404 URLs in a bounded 500-entry IP-less ring buffer with 1-click Convert to 301 and zero MySQL table bloat.',
        ],
        self::FEATURE_SERVER_EXPORT => [
            'title'   => 'Apache .htaccess & Nginx Static Rule Exporter',
            'summary' => 'Export active redirect rules to zero-PHP Apache .htaccess or Nginx return/rewrite blocks for edge speed.',
        ],
        self::FEATURE_CHAIN_AUDIT => [
            'title'   => 'Local Redirect-Chain & Loop Auditor',
            'summary' => 'Audit multi-hop redirect chains, circular loops, and duplicate sources across your entire rule set locally.',
        ],
    ];

    public function __construct(
        private readonly PolarLicenseManager $licenseManager,
        private readonly string $checkoutUrl = ''
    ) {
    }

    public function isAllowed(string $feature): bool
    {
        if (!array_key_exists($feature, self::FEATURES)) {
            return false;
        }
        return $this->licenseManager->isPro();
    }

    /**
     * @param (callable(string, string): void)|null $onBlocked
     */
    public function requirePro(string $feature, ?callable $onBlocked = null): bool
    {
        if ($this->isAllowed($feature)) {
            return true;
        }
        if ($onBlocked !== null) {
            $onBlocked($feature, $this->checkoutUrl);
        }
        return false;
    }

    public function getCheckoutUrl(): string
    {
        return $this->checkoutUrl;
    }

    /**
     * @return array{title: string, summary: string}|null
     */
    public function getFeatureInfo(string $feature): ?array
    {
        return self::FEATURES[$feature] ?? null;
    }

    /**
     * @return array<string, array{title: string, summary: string}>
     */
    public function getAllFeatures(): array
    {
        return self::FEATURES;
    }
}
