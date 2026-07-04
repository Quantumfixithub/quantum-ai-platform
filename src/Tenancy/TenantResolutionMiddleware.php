<?php

declare(strict_types=1);

namespace QuantumAI\Tenancy;

use QuantumAI\Tenancy\Exceptions\CompanyNotFoundException;
use QuantumAI\Tenancy\Exceptions\CompanySuspendedException;

/**
 * Resolves the active TenantContext for a request. This is the one
 * place allowed to turn "whoever is making this request" into a
 * tenant_id — everything downstream (controllers, services,
 * repositories) receives the already-resolved TenantContext and is not
 * allowed to re-derive it from request input.
 *
 * Two resolution paths, matching the two API surfaces in SRS §6:
 *  - resolveFromSession(): dashboard requests, tenant comes from the
 *    logged-in user's company_id.
 *  - resolveFromApiKey(): public API requests, tenant comes from
 *    whichever company the presented API key belongs to.
 *
 * Both throw rather than return a "do what you want" wildcard context
 * if the company is suspended — this is the enforcement point for the
 * Super Admin "Suspend company" action actually locking everyone out.
 */
final class TenantResolutionMiddleware
{
    public function __construct(
        private readonly CompanyRepository $companies,
    ) {
    }

    /**
     * @throws CompanyNotFoundException
     * @throws CompanySuspendedException
     */
    public function resolveFromCompanyId(int $companyId): TenantContext
    {
        $company = $this->companies->findById($companyId) ?? throw CompanyNotFoundException::withId($companyId);

        if ($company->status === CompanyStatus::Suspended) {
            throw new CompanySuspendedException($companyId);
        }

        return $company->toTenantContext();
    }

    /**
     * @param array<string, mixed> $session e.g. $_SESSION
     * @throws CompanyNotFoundException
     * @throws CompanySuspendedException
     */
    public function resolveFromSession(array $session): TenantContext
    {
        if (!isset($session['company_id'])) {
            throw new \RuntimeException('No active session / company_id present; user is not authenticated.');
        }

        return $this->resolveFromCompanyId((int) $session['company_id']);
    }

    /**
     * @param callable(string): ?int $apiKeyToCompanyIdResolver
     *   Looks up which company a hashed API key belongs to. Kept as an
     *   injected callable rather than a hard dependency on an
     *   ApiKeyRepository here, since the API-key module is built in a
     *   later phase (SRS §6) — this middleware's contract doesn't need
     *   to change when that arrives.
     * @throws CompanyNotFoundException
     * @throws CompanySuspendedException
     */
    public function resolveFromApiKey(string $apiKey, callable $apiKeyToCompanyIdResolver): TenantContext
    {
        $companyId = $apiKeyToCompanyIdResolver($apiKey);
        if ($companyId === null) {
            throw new \RuntimeException('Invalid or unknown API key.');
        }

        return $this->resolveFromCompanyId($companyId);
    }
}
