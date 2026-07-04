<?php

declare(strict_types=1);

namespace QuantumAI\CRM\DTO;

final class Lead
{
    /** @param array<string, mixed> $customFields */
    public function __construct(
        public readonly int $id,
        public readonly int $tenantId,
        public readonly string $name,
        public readonly ?string $phone,
        public readonly ?string $email,
        public readonly LeadStatus $status,
        public readonly LeadSource $source,
        public readonly ?float $value,
        public readonly ?int $assignedUserId,
        public readonly ?int $customerId,
        public readonly array $customFields,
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
            phone: $row['phone'] ?? null,
            email: $row['email'] ?? null,
            status: LeadStatus::from((string) ($row['status'] ?? 'new')),
            source: LeadSource::from((string) ($row['source'] ?? 'manual')),
            value: isset($row['value']) ? (float) $row['value'] : null,
            assignedUserId: isset($row['assigned_user_id']) ? (int) $row['assigned_user_id'] : null,
            customerId: isset($row['customer_id']) ? (int) $row['customer_id'] : null,
            customFields: json_decode((string) ($row['custom_fields'] ?? '{}'), true) ?? [],
            createdAt: new \DateTimeImmutable((string) $row['created_at']),
        );
    }

    public function isConverted(): bool
    {
        return $this->customerId !== null;
    }
}
