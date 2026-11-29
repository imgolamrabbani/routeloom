<?php
/**
 * Plugin Name:       RouteLoom — Zero-Bloat 301/404 Redirect & Migration Manager
 * Plugin URI:        https://imgolamrabbani.github.io/routeloom/
 * Description:       Zero-bloat 301/302/307/410 redirect manager for WordPress. Strict PHP 8.4, pre-save loop guard, slug-change watcher, bounded 500-entry 404 ring buffer, and .htaccess/Nginx exporter.
 * Version:           1.1.0
 * Requires at least: 6.2
 * Requires PHP:      8.1
 * Author:            CaliberHTTP Studio
 * Author URI:        https://imgolamrabbani.github.io/routeloom/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       routeloom
 */

declare(strict_types=1);

if (!defined('ABSPATH') && PHP_SAPI !== 'cli') {
    exit;
}

define('ROUTELOOM_VERSION', '1.1.0');
define('ROUTELOOM_PLUGIN_DIR', __DIR__);

spl_autoload_register(static function (string $class): void {
    $prefixes = [
        'RouteLoom\\Core\\'      => ROUTELOOM_PLUGIN_DIR . '/src/Core/',
        'RouteLoom\\WordPress\\' => ROUTELOOM_PLUGIN_DIR . '/src/WordPress/',
        'RouteLoom\\Licensing\\' => ROUTELOOM_PLUGIN_DIR . '/includes/Licensing/',
    ];

    foreach ($prefixes as $prefix => $baseDir) {
        if (str_starts_with($class, $prefix)) {
            $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
            $file = $baseDir . $relative . '.php';
            if (is_file($file)) {
                require_once $file;
            }
            return;
        }
    }
});

if (function_exists('add_action')) {
    add_action('plugins_loaded', static function (): void {
        $store = new \RouteLoom\WordPress\WpOptionLicenseStore();
        $http = new \RouteLoom\Licensing\WpPolarHttpClient();
        $licenseManager = new \RouteLoom\Licensing\PolarLicenseManager(
            $store,
            $http,
            \RouteLoom\Licensing\PolarLicenseManager::DEFAULT_ORGANIZATION_ID
        );
        $licenseManager->refreshIfNeeded(false);

        $featureGate = new \RouteLoom\Licensing\FeatureGate(
            $licenseManager,
            'https://imgolamrabbani.github.io/routeloom/#pricing'
        );

        (new \RouteLoom\WordPress\RedirectHandler($featureGate))->register();
        (new \RouteLoom\WordPress\SlugWatcher())->register();
        (new \RouteLoom\WordPress\RestController($licenseManager, $featureGate))->register();
        (new \RouteLoom\WordPress\AdminPage(plugin_dir_url(__FILE__), ROUTELOOM_VERSION))->register();
    });
}
