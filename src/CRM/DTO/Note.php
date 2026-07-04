<?php

declare(strict_types=1);

namespace QuantumAI\CRM\DTO;

final class Note
{
    public function __construct(
        public readonly int $id,
        public readonly int $tenantId,
        public readonly string $entityType, // 'customer' | 'lead' | 'ticket' | 'appointment'
        public readonly int $entityId,
        public readonly string $content,
        public readonly bool $isInternal,   // internal notes hidden from customer-facing views
        public readonly int $createdByUserId,
        public readonly \DateTimeImmutable $createdAt,
    ) {
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self(
            id: (int) $row['id'],
            tenantId: (int) $row['company_id'],
            entityType: (string) $row['entity_type'],
            entityId: (int) $row['entity_id'],
            content: (string) $row['content'],
            isInternal: (bool) ($row['is_internal'] ?? false),
            createdByUserId: (int) $row['created_by_user_id'],
            createdAt: new \DateTimeImmutable((string) $row['created_at']),
        );
    }
}
