<?php
declare(strict_types=1);

namespace RouteLoom\Licensing;

if (!defined('ABSPATH') && PHP_SAPI !== 'cli') {
    exit;
}

/**
 * Injectable persistence adapter (wp_options in WordPress, array store in CLI tests).
 */
interface LicenseStoreInterface
{
    public function get(string $key, mixed $default = null): mixed;

    public function set(string $key, mixed $value): bool;

    public function delete(string $key): bool;
}
