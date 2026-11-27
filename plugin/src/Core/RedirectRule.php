<?php
declare(strict_types=1);

namespace RouteLoom\Core;

if (!defined('ABSPATH') && PHP_SAPI !== 'cli') {
    exit;
}

final class RedirectRule
{
    public const VALID_STATUS_CODES = [301, 302, 307, 410];
    public const VALID_MATCH_TYPES = ['exact', 'wildcard', 'regex'];

    public function __construct(
        public readonly string $id,
        public readonly string $source,
        public readonly string $target,
        public readonly int $statusCode = 301,
        public readonly string $matchType = 'exact',
        public readonly bool $preserveQuery = true,
        public readonly bool $enabled = true,
        public readonly int $hits = 0,
        public readonly string $createdAtIso = ''
    ) {}

    public static function normalizePath(string $rawPath): string
    {
        $trimmed = trim($rawPath);
        if ($trimmed === '') {
            return '/';
        }
        if (str_starts_with($trimmed, 'http://') || str_starts_with($trimmed, 'https://')) {
            return $trimmed;
        }
        $normalized = '/' . ltrim($trimmed, '/');
        if (strlen($normalized) > 1 && str_ends_with($normalized, '/') && !str_contains($normalized, '?')) {
            $normalized = rtrim($normalized, '/');
        }
        return $normalized;
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $status = (int) ($data['statusCode'] ?? $data['status_code'] ?? 301);
        if (!in_array($status, self::VALID_STATUS_CODES, true)) {
            $status = 301;
        }

        $matchType = (string) ($data['matchType'] ?? $data['match_type'] ?? 'exact');
        if (!in_array($matchType, self::VALID_MATCH_TYPES, true)) {
            $matchType = 'exact';
        }

        $rawSource = (string) ($data['source'] ?? '/');
        $source = $matchType === 'regex' ? trim($rawSource) : self::normalizePath($rawSource);
        $target = trim((string) ($data['target'] ?? ''));

        $id = trim((string) ($data['id'] ?? ''));
        if ($id === '') {
            $id = 'rl_' . substr(hash('sha256', $source . '|' . $target . '|' . microtime(true)), 0, 12);
        }

        $created = trim((string) ($data['createdAtIso'] ?? $data['created_at_iso'] ?? ''));
        if ($created === '') {
            $created = gmdate('c');
        }

        return new self(
            id: $id,
            source: $source,
            target: $status === 410 ? '' : $target,
            statusCode: $status,
            matchType: $matchType,
            preserveQuery: (bool) ($data['preserveQuery'] ?? $data['preserve_query'] ?? true),
            enabled: (bool) ($data['enabled'] ?? true),
            hits: max(0, (int) ($data['hits'] ?? 0)),
            createdAtIso: $created
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'source' => $this->source,
            'target' => $this->target,
            'statusCode' => $this->statusCode,
            'matchType' => $this->matchType,
            'preserveQuery' => $this->preserveQuery,
            'enabled' => $this->enabled,
            'hits' => $this->hits,
            'createdAtIso' => $this->createdAtIso,
        ];
    }

    public function withIncrementedHits(): self
    {
        return new self(
            id: $this->id,
            source: $this->source,
            target: $this->target,
            statusCode: $this->statusCode,
            matchType: $this->matchType,
            preserveQuery: $this->preserveQuery,
            enabled: $this->enabled,
            hits: $this->hits + 1,
            createdAtIso: $this->createdAtIso
        );
    }
}
