<?php

declare(strict_types=1);

namespace QuantumAI\PublicApi\DTO;

final class ApiKey
{
    public function __construct(
        public readonly int $id,
        public readonly int $tenantId,
        public readonly string $keyPrefix,        // first 8 chars of raw key (shown in dashboard)
        public readonly string $keyHash,          // SHA-256 of the full raw key (stored)
        public readonly string $name,             // human label e.g. "Website integration"
        public readonly array $scopes,            // ['leads:write','tickets:read', ...]
        public readonly bool $isActive,
        public readonly ?int $requestsPerMinute,
        public readonly ?\DateTimeImmutable $lastUsedAt,
        public readonly \DateTimeImmutable $createdAt,
    ) {
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self(
            id: (int) $row['id'],
            tenantId: (int) $row['company_id'],
            keyPrefix: (string) $row['key_prefix'],
            keyHash: (string) $row['key_hash'],
            name: (string) $row['name'],
            scopes: json_decode((string) ($row['scopes_json'] ?? '[]'), true) ?? [],
            isActive: (bool) $row['is_active'],
            requestsPerMinute: isset($row['requests_per_minute']) ? (int) $row['requests_per_minute'] : null,
            lastUsedAt: isset($row['last_used_at']) ? new \DateTimeImmutable((string) $row['last_used_at']) : null,
            createdAt: new \DateTimeImmutable((string) $row['created_at']),
        );
    }

    public function hasScope(string $scope): bool
    {
        return in_array($scope, $this->scopes, true) || in_array('*', $this->scopes, true);
    }
}
