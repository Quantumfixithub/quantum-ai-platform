<?php

declare(strict_types=1);

namespace QuantumAI\Tenancy;

use QuantumAI\Core\Database\PlatformRepository;

/**
 * Companies (tenants) themselves are, deliberately, the one table a
 * Super Admin needs to query across all tenants — so this extends
 * PlatformRepository, not AbstractRepository. Every other repository in
 * the platform extends AbstractRepository and is tenant-scoped.
 */
final class CompanyRepository extends PlatformRepository
{
    protected function table(): string
    {
        return 'companies';
    }

    public function findBySlug(string $slug): ?Company
    {
        $row = $this->findOneBy('slug', $slug);

        return $row === null ? null : Company::fromRow($row);
    }

    public function findById(int $id): ?Company
    {
        $row = $this->find($id);

        return $row === null ? null : Company::fromRow($row);
    }

    /**
     * @return array<int, Company>
     */
    public function allCompanies(): array
    {
        return array_map(Company::fromRow(...), $this->all());
    }

    public function create(string $name, string $slug): Company
    {
        $id = $this->insert([
            'name' => $name,
            'slug' => $slug,
            'status' => CompanyStatus::PendingSetup->value,
            'created_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
        ]);

        return $this->findById((int) $id) ?? throw new \RuntimeException('Failed to load company immediately after insert.');
    }

    public function setStatus(int $companyId, CompanyStatus $status): void
    {
        $this->update($companyId, ['status' => $status->value]);
    }
}
