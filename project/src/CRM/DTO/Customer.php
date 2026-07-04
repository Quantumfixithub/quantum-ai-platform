<?php

declare(strict_types=1);

namespace QuantumAI\CRM\DTO;

final class Customer
{
    /**
     * @param array<int, string> $tags
     * @param array<string, mixed> $customFields
     */
    public function __construct(
        public readonly int $id,
        public readonly int $tenantId,
        public readonly string $name,
        public readonly ?string $phone,
        public readonly ?string $email,
        public readonly ?string $whatsappPhone,
        public readonly ?string $address,
        public readonly ?string $notes,
        public readonly array $tags,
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
            whatsappPhone: $row['whatsapp_phone'] ?? null,
            address: $row['address'] ?? null,
            notes: $row['notes'] ?? null,
            tags: json_decode((string) ($row['tags'] ?? '[]'), true) ?? [],
            customFields: json_decode((string) ($row['custom_fields'] ?? '{}'), true) ?? [],
            createdAt: new \DateTimeImmutable((string) $row['created_at']),
        );
    }
}
