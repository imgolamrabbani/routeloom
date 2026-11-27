<?php
declare(strict_types=1);

namespace RouteLoom\WordPress;

if (!defined('ABSPATH') && PHP_SAPI !== 'cli') {
    exit;
}

use RouteLoom\Core\RedirectRule;
use RouteLoom\Core\RingBuffer404;
use RouteLoom\Core\RuleMatcher;
use RouteLoom\Licensing\FeatureGate;

final class RedirectHandler
{
    public const OPTION_RULES = 'routeloom_rules';
    public const OPTION_404_RING = 'routeloom_404_ring';

    public function __construct(
        private readonly FeatureGate $featureGate
    ) {}

    public function register(): void
    {
        add_action('template_redirect', [$this, 'handleRequest'], 1);
    }

    /**
     * @return RedirectRule[]
     */
    public static function loadRules(): array
    {
        $raw = get_option(self::OPTION_RULES, []);
        if (!is_array($raw)) {
            return [];
        }
        $rules = [];
        foreach ($raw as $item) {
            if (is_array($item)) {
                $rules[] = RedirectRule::fromArray($item);
            }
        }
        return $rules;
    }

    /**
     * @param RedirectRule[] $rules
     */
    public static function saveRules(array $rules): void
    {
        $serialized = array_map(
            static fn(RedirectRule $r): array => $r->toArray(),
            $rules
        );
        update_option(self::OPTION_RULES, $serialized, false);
    }

    public function handleRequest(): void
    {
        if (is_admin() || (defined('REST_REQUEST') && REST_REQUEST)) {
            return;
        }

        $requestUri = isset($_SERVER['REQUEST_URI'])
            ? sanitize_text_field(wp_unslash((string) $_SERVER['REQUEST_URI']))
            : '/';

        $rules = self::loadRules();
        $allowRegex = $this->featureGate->isAllowed('regex_rules');
        $match = RuleMatcher::match($requestUri, $rules, $allowRegex);

        if ($match !== null) {
            /** @var RedirectRule $matchedRule */
            $matchedRule = $match['rule'];
            $updated = array_map(
                static fn(RedirectRule $r): RedirectRule => $r->id === $matchedRule->id ? $r->withIncrementedHits() : $r,
                $rules
            );
            self::saveRules($updated);

            if ($match['statusCode'] === 410) {
                status_header(410);
                nocache_headers();
                exit;
            }

            $target = $match['resolvedTarget'];
            if (!str_starts_with($target, 'http://') && !str_starts_with($target, 'https://')) {
                $target = home_url($target);
            }
            wp_redirect(esc_url_raw($target), $match['statusCode'], 'RouteLoom');
            exit;
        }

        if (is_404() && $this->featureGate->isAllowed('monitor_404')) {
            $ring = get_option(self::OPTION_404_RING, []);
            if (!is_array($ring)) {
                $ring = [];
            }
            $referrer = isset($_SERVER['HTTP_REFERER'])
                ? esc_url_raw(wp_unslash((string) $_SERVER['HTTP_REFERER']))
                : '';
            $next = RingBuffer404::record($ring, $requestUri, $referrer, gmdate('c'), 500);
            update_option(self::OPTION_404_RING, $next, false);
        }
    }
}
