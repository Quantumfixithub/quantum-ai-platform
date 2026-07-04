<?php

declare(strict_types=1);

namespace QuantumAI\Tenancy;

/**
 * The ONLY object that may supply a tenant_id to a repository or
 * service. Per SRS §4: controllers never accept tenant_id from request
 * input (query params, body, headers) directly — a TenantContext is
 * resolved once per request (from the authenticated session or API
 * key, see TenantResolutionMiddleware) and threaded through from there.
 *
 * Immutable on purpose — nothing downstream can mutate which tenant
 * it's scoped to mid-request.
 */
final class TenantContext
{
    private function __construct(
        public readonly int $companyId,
        public readonly string $companySlug,
        public readonly CompanyStatus $status,
    ) {
    }

    public static function forCompany(int $companyId, string $companySlug, CompanyStatus $status): self
    {
        return new self($companyId, $companySlug, $status);
    }

    /**
     * Used only by Super Admin–scoped operations that explicitly need to
     * act without a single-tenant boundary (e.g. platform-wide reports).
     * Any AbstractRepository-based repository constructed with this
     * will simply never match any row (companyId = 0 is not a valid id),
     * which is the deliberately safe failure mode — better to return
     * nothing than to accidentally return everything.
     */
    public static function none(): self
    {
        return new self(0, '', CompanyStatus::Suspended);
    }

    public function isActive(): bool
    {
        return $this->status === CompanyStatus::Active;
    }
}
