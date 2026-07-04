<?php

declare(strict_types=1);

namespace QuantumAI\PublicApi\Middleware;

use QuantumAI\Core\AuditLogger;
use QuantumAI\PublicApi\ApiKeyRepository;
use QuantumAI\PublicApi\DTO\ApiKey;
use QuantumAI\PublicApi\DTO\ApiResponse;
use QuantumAI\PublicApi\RateLimit\RateLimiter;

/**
 * API authentication and rate-limit middleware.
 *
 * Expected header:  Authorization: Bearer qai_<48-hex-chars>
 *
 * On success returns an array suitable for passing to ApiRequest::fromGlobals():
 *   ['tenant_id' => int, 'api_key_id' => string, 'api_key' => ApiKey]
 *
 * On failure calls ApiResponse::unauthorized()->send() and exits — the
 * controller never receives control.
 *
 * This middleware is platform-level (not tenant-scoped) because it runs
 * BEFORE the tenant is known. It performs the cross-tenant hash lookup
 * (ApiKeyRepository::findRawByHash), then sets the tenant context.
 */
final class ApiAuthMiddleware
{
    public function __construct(
        private readonly ApiKeyRepository $apiKeys,
        private readonly RateLimiter $rateLimiter,
        private readonly AuditLogger $audit,
        private readonly \PDO $db, // for platform-level cross-tenant hash lookup
    ) {
    }

    /**
     * @return array{tenant_id: int, api_key_id: string, api_key: ApiKey}
     */
    public function authenticate(string $authorizationHeader, string $clientIp, ?string $requiredScope = null): array
    {
        // 1. Extract Bearer token.
        if (!str_starts_with($authorizationHeader, 'Bearer ')) {
            ApiResponse::unauthorized('Authorization header must use the Bearer scheme.')->send();
        }

        $rawKey = substr($authorizationHeader, 7);
        if (strlen($rawKey) < 10) {
            ApiResponse::unauthorized()->send();
        }

        // 2. Hash lookup (cross-tenant — before we know which tenant this is).
        $hash = hash('sha256', $rawKey);
        $stmt = $this->db->prepare(
            'SELECT * FROM api_keys WHERE key_hash = :hash AND is_active = 1 LIMIT 1',
        );
        $stmt->execute(['hash' => $hash]);
        $row = $stmt->fetch();

        if ($row === false) {
            $this->audit->log('api.auth_failure', null, null, ['ip' => $clientIp, 'reason' => 'unknown_key']);
            ApiResponse::unauthorized()->send();
        }

        $apiKey = ApiKey::fromRow($row);

        // 3. Scope check.
        if ($requiredScope !== null && !$apiKey->hasScope($requiredScope)) {
            ApiResponse::error(
                'insufficient_scope',
                "This API key does not have the required scope: {$requiredScope}.",
                403,
            )->send();
        }

        // 4. Rate limiting.
        $limit = $apiKey->requestsPerMinute ?? 60;
        $rateLimitKey = "api_key:{$apiKey->id}";
        $result = $this->rateLimiter->check($rateLimitKey, $limit);

        if (!$result->allowed) {
            header('Retry-After: ' . $result->retryAfterSeconds);
            ApiResponse::tooManyRequests($result->retryAfterSeconds)->send();
        }

        // Set rate-limit headers for the consumer's benefit.
        header('X-RateLimit-Limit: ' . $result->limit);
        header('X-RateLimit-Remaining: ' . $result->remaining);

        // 5. Touch last-used timestamp (fire and forget, don't fail request if this fails).
        try {
            $this->db->prepare(
                'UPDATE api_keys SET last_used_at = NOW(), request_count = request_count + 1 WHERE id = :id',
            )->execute(['id' => $apiKey->id]);
        } catch (\Throwable) {
            // Non-critical — don't fail the request over a stats update.
        }

        return [
            'tenant_id' => $apiKey->tenantId,
            'api_key_id' => (string) $apiKey->id,
            'api_key' => $apiKey,
        ];
    }
}
