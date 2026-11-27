<?php
declare(strict_types=1);

namespace RouteLoom\Licensing;

if (!defined('ABSPATH') && PHP_SAPI !== 'cli') {
    exit;
}

/**
 * WordPress wp_remote_post() transport for Polar.sh public license endpoints.
 * Ships zero secret API keys.
 */
final class WpPolarHttpClient implements PolarHttpClientInterface
{
    public function __construct(
        private readonly int $timeoutSeconds = 10
    ) {
    }

    /**
     * @param string               $url
     * @param array<string, mixed> $payload
     * @return array{status: int, body: array<string, mixed>|null, error: ?string}
     */
    public function postJson(string $url, array $payload): array
    {
        if (!function_exists('wp_remote_post')) {
            return [
                'status' => 0,
                'body'   => null,
                'error'  => 'WordPress HTTP API is unavailable in this environment.',
            ];
        }

        $encoded = function_exists('wp_json_encode')
            ? wp_json_encode($payload)
            : json_encode($payload);

        if (!is_string($encoded)) {
            return [
                'status' => 0,
                'body'   => null,
                'error'  => 'Failed to encode JSON payload.',
            ];
        }

        $response = wp_remote_post(
            $url,
            [
                'timeout'     => $this->timeoutSeconds,
                'redirection' => 2,
                'headers'     => [
                    'Content-Type' => 'application/json',
                    'Accept'       => 'application/json',
                ],
                'body'        => $encoded,
            ]
        );

        if (function_exists('is_wp_error') && is_wp_error($response)) {
            return [
                'status' => 0,
                'body'   => null,
                'error'  => $response->get_error_message(),
            ];
        }

        $statusCode = function_exists('wp_remote_retrieve_response_code')
            ? (int) wp_remote_retrieve_response_code($response)
            : 0;
        $rawBody = function_exists('wp_remote_retrieve_body')
            ? (string) wp_remote_retrieve_body($response)
            : '';

        $decoded = null;
        if (trim($rawBody) !== '') {
            $parsed = json_decode($rawBody, true);
            if (is_array($parsed)) {
                $decoded = $parsed;
            }
        }

        return [
            'status' => $statusCode,
            'body'   => $decoded,
            'error'  => null,
        ];
    }
}
