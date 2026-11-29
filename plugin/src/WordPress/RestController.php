<?php
declare(strict_types=1);

namespace RouteLoom\WordPress;

if (!defined('ABSPATH') && PHP_SAPI !== 'cli') {
    exit;
}

use RouteLoom\Core\ChainAuditor;
use RouteLoom\Core\CsvMigrator;
use RouteLoom\Core\LoopDetector;
use RouteLoom\Core\RedirectRule;
use RouteLoom\Core\RuleMatcher;
use RouteLoom\Core\ServerConfigExporter;
use RouteLoom\Licensing\FeatureGate;
use RouteLoom\Licensing\PolarLicenseManager;

final class RestController
{
    public const REST_NAMESPACE = 'routeloom/v1';

    public function __construct(
        private readonly PolarLicenseManager $licenseManager,
        private readonly FeatureGate $featureGate
    ) {}

    public function register(): void
    {
        add_action('rest_api_init', [$this, 'registerRoutes']);
    }

    public function registerRoutes(): void
    {
        $perm = static fn(): bool => current_user_can('manage_options');

        register_rest_route(self::REST_NAMESPACE, '/state', [
            'methods' => 'GET',
            'callback' => [$this, 'getState'],
            'permission_callback' => $perm,
        ]);

        register_rest_route(self::REST_NAMESPACE, '/rules', [
            'methods' => 'POST',
            'callback' => [$this, 'addRule'],
            'permission_callback' => $perm,
        ]);

        register_rest_route(self::REST_NAMESPACE, '/rules/(?P<id>[a-zA-Z0-9_-]+)', [
            'methods' => 'DELETE',
            'callback' => [$this, 'deleteRule'],
            'permission_callback' => $perm,
        ]);

        register_rest_route(self::REST_NAMESPACE, '/test-url', [
            'methods' => 'POST',
            'callback' => [$this, 'testUrl'],
            'permission_callback' => $perm,
        ]);

        register_rest_route(self::REST_NAMESPACE, '/migrate/simple-301', [
            'methods' => 'POST',
            'callback' => [$this, 'migrateSimple301'],
            'permission_callback' => $perm,
        ]);

        register_rest_route(self::REST_NAMESPACE, '/export/csv', [
            'methods' => 'GET',
            'callback' => [$this, 'exportCsv'],
            'permission_callback' => $perm,
        ]);

        register_rest_route(self::REST_NAMESPACE, '/import/csv', [
            'methods' => 'POST',
            'callback' => [$this, 'importCsv'],
            'permission_callback' => $perm,
        ]);

        register_rest_route(self::REST_NAMESPACE, '/import/auto', [
            'methods' => 'POST',
            'callback' => [$this, 'importAutoCsv'],
            'permission_callback' => $perm,
        ]);

        register_rest_route(self::REST_NAMESPACE, '/export/server', [
            'methods' => 'GET',
            'callback' => [$this, 'exportServerConfig'],
            'permission_callback' => $perm,
        ]);

        register_rest_route(self::REST_NAMESPACE, '/audit', [
            'methods' => 'GET',
            'callback' => [$this, 'auditRules'],
            'permission_callback' => $perm,
        ]);

        register_rest_route(self::REST_NAMESPACE, '/license/activate', [
            'methods' => 'POST',
            'callback' => [$this, 'activateLicense'],
            'permission_callback' => $perm,
        ]);

        register_rest_route(self::REST_NAMESPACE, '/license/deactivate', [
            'methods' => 'POST',
            'callback' => [$this, 'deactivateLicense'],
            'permission_callback' => $perm,
        ]);
    }

    /** @return \WP_REST_Response */
    public function getState(): \WP_REST_Response
    {
        $rules = array_map(
            static fn(RedirectRule $r): array => $r->toArray(),
            RedirectHandler::loadRules()
        );
        $ring = get_option(RedirectHandler::OPTION_404_RING, []);

        return new \WP_REST_Response([
            'rules' => $rules,
            'ring404' => is_array($ring) ? $ring : [],
            'license' => $this->licenseManager->getState(),
        ], 200);
    }

    /** @return \WP_REST_Response|\WP_Error */
    public function addRule(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $body = $request->get_json_params();
        if (!is_array($body)) {
            return new \WP_Error('routeloom_bad_request', 'Invalid JSON body.', ['status' => 400]);
        }

        $matchType = sanitize_text_field((string) ($body['matchType'] ?? 'exact'));
        if ($matchType === 'regex' && !$this->featureGate->requirePro(FeatureGate::FEATURE_REGEX_RULES)) {
            return new \WP_Error('routeloom_pro_required', 'Regex rules require RouteLoom Pro.', ['status' => 403]);
        }

        $source = sanitize_text_field((string) ($body['source'] ?? ''));
        $target = esc_url_raw((string) ($body['target'] ?? ''));
        $statusCode = absint((int) ($body['statusCode'] ?? 301));

        $candidate = RedirectRule::fromArray([
            'source' => $source,
            'target' => $target,
            'statusCode' => $statusCode,
            'matchType' => $matchType,
            'preserveQuery' => (bool) ($body['preserveQuery'] ?? true),
            'enabled' => (bool) ($body['enabled'] ?? true),
        ]);

        $existing = RedirectHandler::loadRules();
        $check = LoopDetector::validateRule($candidate, $existing);
        if (!$check['valid']) {
            return new \WP_Error(
                'routeloom_loop_detected',
                $check['reason'] ?? 'Invalid redirect rule.',
                ['status' => 422, 'chain' => $check['chain']]
            );
        }

        array_unshift($existing, $candidate);
        RedirectHandler::saveRules($existing);

        return new \WP_REST_Response(['rule' => $candidate->toArray()], 201);
    }

    /** @return \WP_REST_Response */
    public function deleteRule(\WP_REST_Request $request): \WP_REST_Response
    {
        $id = sanitize_text_field((string) $request->get_param('id'));
        $remaining = array_values(array_filter(
            RedirectHandler::loadRules(),
            static fn(RedirectRule $r): bool => $r->id !== $id
        ));
        RedirectHandler::saveRules($remaining);
        return new \WP_REST_Response(['deleted' => true], 200);
    }

    /** @return \WP_REST_Response */
    public function testUrl(\WP_REST_Request $request): \WP_REST_Response
    {
        $body = $request->get_json_params();
        $url = sanitize_text_field((string) ($body['url'] ?? '/'));
        $allowRegex = $this->featureGate->isAllowed(FeatureGate::FEATURE_REGEX_RULES);
        $match = RuleMatcher::match($url, RedirectHandler::loadRules(), $allowRegex);

        return new \WP_REST_Response([
            'matched' => $match !== null,
            'resolvedTarget' => $match['resolvedTarget'] ?? null,
            'statusCode' => $match['statusCode'] ?? null,
            'rule' => $match !== null ? $match['rule']->toArray() : null,
        ], 200);
    }

    /** @return \WP_REST_Response */
    public function migrateSimple301(): \WP_REST_Response
    {
        $legacy = get_option('301_redirects', []);
        if (!is_array($legacy) || count($legacy) === 0) {
            return new \WP_REST_Response(['imported' => 0], 200);
        }
        $imported = CsvMigrator::fromSimple301Option($legacy);
        $existing = RedirectHandler::loadRules();
        $added = 0;

        foreach ($imported as $rule) {
            $check = LoopDetector::validateRule($rule, $existing);
            if ($check['valid']) {
                $existing[] = $rule;
                $added++;
            }
        }
        RedirectHandler::saveRules($existing);
        return new \WP_REST_Response(['imported' => $added], 200);
    }

    /** @return \WP_REST_Response */
    public function exportCsv(): \WP_REST_Response
    {
        return new \WP_REST_Response([
            'csv' => CsvMigrator::exportCsv(RedirectHandler::loadRules()),
        ], 200);
    }

    /** @return \WP_REST_Response|\WP_Error */
    public function importCsv(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $body = $request->get_json_params();
        $csv = (string) ($body['csv'] ?? '');
        if (trim($csv) === '') {
            return new \WP_Error('routeloom_empty_csv', 'CSV content is empty.', ['status' => 400]);
        }
        $parsed = CsvMigrator::importCsv($csv);
        $existing = RedirectHandler::loadRules();
        $added = 0;

        foreach ($parsed['rules'] as $rule) {
            if ($rule->matchType === 'regex' && !$this->featureGate->isAllowed(FeatureGate::FEATURE_REGEX_RULES)) {
                continue;
            }
            if (LoopDetector::validateRule($rule, $existing)['valid']) {
                $existing[] = $rule;
                $added++;
            }
        }
        RedirectHandler::saveRules($existing);
        return new \WP_REST_Response(['imported' => $added, 'errors' => $parsed['errors']], 200);
    }

    /** @return \WP_REST_Response|\WP_Error */
    public function importAutoCsv(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $body = $request->get_json_params();
        $csv = (string) ($body['csv'] ?? '');
        if (trim($csv) === '') {
            return new \WP_Error('routeloom_empty_csv', 'CSV content is empty.', ['status' => 400]);
        }

        $existing = RedirectHandler::loadRules();
        $parsed = CsvMigrator::importAuto($csv, $existing);
        $allowRegex = $this->featureGate->isAllowed(FeatureGate::FEATURE_REGEX_RULES);

        $added = 0;
        $skipped = $parsed['skipped'];
        foreach ($parsed['rules'] as $rule) {
            if ($rule->matchType === 'regex' && !$allowRegex) {
                $skipped++;
                continue;
            }
            $existing[] = $rule;
            $added++;
        }

        RedirectHandler::saveRules($existing);
        return new \WP_REST_Response([
            'format' => $parsed['format'],
            'imported' => $added,
            'skipped' => $skipped,
        ], 200);
    }

    /** @return \WP_REST_Response|\WP_Error */
    public function exportServerConfig(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        if (!$this->featureGate->requirePro(FeatureGate::FEATURE_SERVER_EXPORT)) {
            return new \WP_Error('routeloom_pro_required', '.htaccess / Nginx export requires RouteLoom Pro.', ['status' => 403]);
        }
        $format = sanitize_text_field((string) ($request->get_param('format') ?? 'htaccess'));
        $rules = RedirectHandler::loadRules();
        $config = $format === 'nginx'
            ? ServerConfigExporter::exportNginx($rules)
            : ServerConfigExporter::exportHtaccess($rules);

        return new \WP_REST_Response(['format' => $format, 'config' => $config], 200);
    }

    /** @return \WP_REST_Response|\WP_Error */
    public function auditRules(): \WP_REST_Response|\WP_Error
    {
        if (!$this->featureGate->requirePro(FeatureGate::FEATURE_CHAIN_AUDIT)) {
            return new \WP_Error('routeloom_pro_required', 'Local Chain & Loop Audit requires RouteLoom Pro.', ['status' => 403]);
        }
        return new \WP_REST_Response(ChainAuditor::audit(RedirectHandler::loadRules()), 200);
    }

    /** @return \WP_REST_Response|\WP_Error */
    public function activateLicense(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $body = $request->get_json_params();
        $key = sanitize_text_field((string) ($body['key'] ?? ''));
        $host = (string) parse_url(home_url(), PHP_URL_HOST);
        $result = $this->licenseManager->activate($key, $host !== '' ? $host : 'wordpress-site');
        if (!$result['ok']) {
            return new \WP_Error('routeloom_license_error', (string) ($result['error'] ?? 'Activation failed.'), ['status' => 422]);
        }
        return new \WP_REST_Response(['license' => $result['state']], 200);
    }

    /** @return \WP_REST_Response */
    public function deactivateLicense(): \WP_REST_Response
    {
        $state = $this->licenseManager->deactivate();
        return new \WP_REST_Response(['license' => $state], 200);
    }
}
