<?php
declare(strict_types=1);

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

$options = [
    'routeloom_rules',
    'routeloom_404_ring',
    'routeloom_license_key',
    'routeloom_license_state',
];

foreach ($options as $option) {
    delete_option($option);
}
