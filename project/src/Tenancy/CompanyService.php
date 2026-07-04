<?php

declare(strict_types=1);

namespace QuantumAI\Tenancy;

use QuantumAI\Tenancy\Exceptions\CompanyNotFoundException;

/**
 * Super Admin–only operations on tenants themselves (create, suspend,
 * activate). Deliberately thin — slug generation/uniqueness and status
 * transitions are the only real logic here; everything else is a pass
 * through to CompanyRepository. This is the seam where billing-system
 * integration and license-system checks will hook in later (SRS §12
 * Phase 8) without this class's public API needing to change.
 */
final class CompanyService
{
    public function __construct(
        private readonly CompanyRepository $companies,
    ) {
    }

    public function createCompany(string $name): Company
    {
        $slug = $this->generateUniqueSlug($name);

        return $this->companies->create($name, $slug);
    }

    public function activate(int $companyId): void
    {
        $this->requireExists($companyId);
        $this->companies->setStatus($companyId, CompanyStatus::Active);
    }

    public function suspend(int $companyId): void
    {
        $this->requireExists($companyId);
        $this->companies->setStatus($companyId, CompanyStatus::Suspended);
    }

    private function requireExists(int $companyId): Company
    {
        return $this->companies->findById($companyId) ?? throw CompanyNotFoundException::withId($companyId);
    }

    private function generateUniqueSlug(string $name): string
    {
        $base = strtolower(trim((string) preg_replace('/[^a-zA-Z0-9]+/', '-', $name), '-'));
        if ($base === '') {
            $base = 'company';
        }

        $slug = $base;
        $suffix = 1;
        while ($this->companies->findBySlug($slug) !== null) {
            $slug = $base . '-' . (++$suffix);
        }

        return $slug;
    }
}
