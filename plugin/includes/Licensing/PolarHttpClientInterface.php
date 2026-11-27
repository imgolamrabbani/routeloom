<?php
declare(strict_types=1);

namespace RouteLoom\Licensing;

if (!defined('ABSPATH') && PHP_SAPI !== 'cli') {
    exit;
}

/**
 * Injectable HTTP client for Polar.sh public Customer Portal License Keys API.
 */
interface PolarHttpClientInterface
{
    /**
     * Send an HTTP POST JSON request with zero secret auth headers.
     *
     * @param string               $url     Full HTTPS endpoint URL.
     * @param array<string, mixed> $payload JSON-serializable request body.
     * @return array{status: int, body: array<string, mixed>|null, error: ?string}
     */
    public function postJson(string $url, array $payload): array;
}
