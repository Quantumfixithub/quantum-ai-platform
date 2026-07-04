<?php

declare(strict_types=1);

namespace QuantumAI\Sales\DTO;

final class Service
{
    public function __construct(
        public readonly int $id,
        public readonly int $tenantId,
        public readonly string $name,
        public readonly ?string $description,
        public readonly float $unitPrice,
        public readonly string $currency,
        public readonly ?string $unit,      // e.g. 'hour', 'job', 'item'
        public readonly bool $isActive,
        public readonly \DateTimeImmutable $createdAt,
    ) {
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self(
            id: (int) $row['id'],
            tenantId: (int) $row['company_id'],
            name: (string) $row['name'],
            description: $row['description'] ?? null,
            unitPrice: (float) $row['unit_price'],
            currency: (string) ($row['currency'] ?? 'NGN'),
            unit: $row['unit'] ?? null,
            isActive: (bool) $row['is_active'],
            createdAt: new \DateTimeImmutable((string) $row['created_at']),
        );
    }
}
