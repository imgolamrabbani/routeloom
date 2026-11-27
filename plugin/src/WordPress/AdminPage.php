<?php
declare(strict_types=1);

namespace RouteLoom\WordPress;

if (!defined('ABSPATH') && PHP_SAPI !== 'cli') {
    exit;
}

final class AdminPage
{
    public const MENU_SLUG = 'routeloom';

    public function __construct(
        private readonly string $pluginFileUrl,
        private readonly string $version
    ) {}

    public function register(): void
    {
        add_action('admin_menu', [$this, 'addMenu']);
        add_action('admin_enqueue_scripts', [$this, 'enqueueAssets']);
    }

    public function addMenu(): void
    {
        add_management_page(
            esc_html__('RouteLoom Redirects', 'routeloom'),
            esc_html__('RouteLoom', 'routeloom'),
            'manage_options',
            self::MENU_SLUG,
            [$this, 'renderPage']
        );
    }

    public function enqueueAssets(string $hook): void
    {
        if ($hook !== 'tools_page_' . self::MENU_SLUG) {
            return;
        }

        wp_enqueue_style(
            'routeloom-admin',
            $this->pluginFileUrl . 'assets/admin.css',
            [],
            $this->version
        );

        wp_enqueue_script(
            'routeloom-admin',
            $this->pluginFileUrl . 'assets/admin.js',
            [],
            $this->version,
            true
        );

        wp_localize_script('routeloom-admin', 'RouteLoomConfig', [
            'restUrl' => esc_url_raw(rest_url('routeloom/v1/')),
            'nonce' => wp_create_nonce('wp_rest'),
            'checkoutUrl' => esc_url_raw('https://imgolamrabbani.github.io/routeloom/#pricing'),
        ]);
    }

    public function renderPage(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to access RouteLoom.', 'routeloom'));
        }
        ?>
        <div class="wrap routeloom-wrap">
            <h1><?php echo esc_html__('RouteLoom — Zero-Bloat 301/404 Redirect Manager', 'routeloom'); ?></h1>
            <div id="routeloom-app" class="routeloom-app">
                <p><?php echo esc_html__('Loading RouteLoom...', 'routeloom'); ?></p>
            </div>
        </div>
        <?php
    }
}
