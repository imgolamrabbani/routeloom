<?php
declare(strict_types=1);

namespace RouteLoom\WordPress;

if (!defined('ABSPATH') && PHP_SAPI !== 'cli') {
    exit;
}

use RouteLoom\Core\LoopDetector;
use RouteLoom\Core\RedirectRule;

final class SlugWatcher
{
    public function register(): void
    {
        add_action('post_updated', [$this, 'onPostUpdated'], 10, 3);
    }

    /**
     * Automatically creates a 301 redirect whenever a published post/page/product slug changes.
     */
    public function onPostUpdated(int $postId, \WP_Post $postAfter, \WP_Post $postBefore): void
    {
        if (wp_is_post_revision($postId) || wp_is_post_autosave($postId)) {
            return;
        }
        if ($postBefore->post_status !== 'publish' || $postAfter->post_status !== 'publish') {
            return;
        }
        if ($postBefore->post_name === $postAfter->post_name || $postBefore->post_name === '' || $postAfter->post_name === '') {
            return;
        }

        $oldPath = '/' . ltrim($postBefore->post_name, '/');
        $newPermalink = get_permalink($postId);
        if (!is_string($newPermalink) || $newPermalink === '') {
            return;
        }
        $parsedNew = parse_url($newPermalink, PHP_URL_PATH);
        $newPath = is_string($parsedNew) && $parsedNew !== '' ? $parsedNew : '/' . ltrim($postAfter->post_name, '/');

        $rules = RedirectHandler::loadRules();
        $candidate = RedirectRule::fromArray([
            'source' => $oldPath,
            'target' => $newPath,
            'statusCode' => 301,
            'matchType' => 'exact',
            'preserveQuery' => true,
            'enabled' => true,
        ]);

        $check = LoopDetector::validateRule($candidate, $rules);
        if (!$check['valid']) {
            return;
        }

        array_unshift($rules, $candidate);
        RedirectHandler::saveRules($rules);
    }
}
