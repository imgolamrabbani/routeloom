<?php
declare(strict_types=1);

namespace RouteLoom\WordPress;

if (!defined('ABSPATH') && PHP_SAPI !== 'cli') {
    exit;
}

use RouteLoom\Licensing\LicenseStoreInterface;

final class WpOptionLicenseStore implements LicenseStoreInterface
{
    public function get(string $key, mixed $default = null): mixed
    {
        return get_option($key, $default);
    }

    public function set(string $key, mixed $value): bool
    {
        return (bool) update_option($key, $value, false);
    }

    public function delete(string $key): bool
    {
        return (bool) delete_option($key);
    }
}
