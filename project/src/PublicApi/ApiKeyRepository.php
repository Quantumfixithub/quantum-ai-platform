<?php

declare(strict_types=1);

namespace QuantumAI\PublicApi;

use QuantumAI\Core\Database\AbstractRepository;
use QuantumAI\PublicApi\DTO\ApiKey;

/**
 * Tenant-scoped repository for API keys. The raw key is NEVER stored —
 * only its SHA-256 hash and the first 8 characters (prefix) used for
 * identification in the dashboard. Lookup is by hash comparison.
 */
final class ApiKeyRepository extends AbstractRepository
{
    protected function table(): string { return 'api_keys'; }
    protected function tenantColumn(): string { return 'company_id'; }

    /**
     * Find an API key by its full raw value. Computes SHA-256 and
     * queries the hash column — the raw key is never persisted.
     */
    public function findByRawKey(string $rawKey): ?ApiKey
    {
        $hash = hash('sha256', $rawKey);
        $stmt = $this->db->prepare(
            'SELECT * FROM api_keys WHERE key_hash = :hash AND company_id = :cid AND is_active = 1 LIMIT 1',
        );
        $stmt->execute(['hash' => $hash, 'cid' => $this->tenant->companyId]);
        $row = $stmt->fetch();

        return $row === false ? null : ApiKey::fromRow($row);
    }

    /**
     * Platform-level lookup (no tenant scope) — used by the auth
     * middleware BEFORE the tenant is known. Returns the key row
     * including company_id so the middleware can set the tenant context.
     *
     * @return array<string, mixed>|null
     */
    public function findRawByHash(string $hash): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM api_keys WHERE key_hash = :hash AND is_active = 1 LIMIT 1',
        );
        $stmt->execute(['hash' => $hash]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    public function touchLastUsed(int $keyId): void
    {
        $this->db->prepare(
            'UPDATE api_keys SET last_used_at = NOW(), request_count = request_count + 1 WHERE id = :id',
        )->execute(['id' => $keyId]);
    }

    /**
     * Create a new API key. Returns [keyId, rawKey] — the raw key is
     * returned ONCE here and never stored or retrievable again.
     *
     * @param array<int, string> $scopes
     * @return array{int, string}  [keyId, rawKey]
     */
    public function create(string $name, array $scopes = ['*'], ?int $requestsPerMinute = 60): array
    {
        $rawKey = 'qai_' . bin2hex(random_bytes(24)); // 52-char key: prefix + 48 hex chars
        $prefix = substr($rawKey, 0, 8);
        $hash = hash('sha256', $rawKey);

        $id = (int) $this->insert([
            'name' => $name,
            'key_prefix' => $prefix,
            'key_hash' => $hash,
            'scopes_json' => json_encode($scopes, JSON_THROW_ON_ERROR),
            'requests_per_minute' => $requestsPerMinute,
            'request_count' => 0,
            'is_active' => 1,
            'created_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
        ]);

        return [$id, $rawKey];
    }

    public function revoke(int $keyId): void
    {
        parent::update($keyId, ['is_active' => 0]);
    }
}
