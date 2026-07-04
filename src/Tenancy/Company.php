<?php

declare(strict_types=1);

namespace QuantumAI\Tenancy;

final class Company
{
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly string $slug,
        public readonly CompanyStatus $status,
        public readonly \DateTimeImmutable $createdAt,
    ) {
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        return new self(
            id: (int) $row['id'],
            name: (string) $row['name'],
            slug: (string) $row['slug'],
            status: CompanyStatus::from((string) $row['status']),
            createdAt: new \DateTimeImmutable((string) $row['created_at']),
        );
    }

    public function toTenantContext(): TenantContext
    {
        return TenantContext::forCompany($this->id, $this->slug, $this->status);
    }
}
