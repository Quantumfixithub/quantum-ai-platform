<?php

declare(strict_types=1);

namespace QuantumAI\Support\DTO;

final class Ticket
{
    public function __construct(
        public readonly int $id,
        public readonly int $tenantId,
        public readonly string $ticketNumber, // e.g. TKT-20260701-0042
        public readonly string $subject,
        public readonly ?int $customerId,
        public readonly ?int $conversationId,
        public readonly TicketStatus $status,
        public readonly TicketPriority $priority,
        public readonly ?int $assignedUserId,
        public readonly ?string $channel,    // 'whatsapp' | 'website' | 'email' | 'manual'
        public readonly ?\DateTimeImmutable $dueAt,
        public readonly ?\DateTimeImmutable $resolvedAt,
        public readonly \DateTimeImmutable $createdAt,
    ) {
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self(
            id: (int) $row['id'],
            tenantId: (int) $row['company_id'],
            ticketNumber: (string) $row['ticket_number'],
            subject: (string) $row['subject'],
            customerId: isset($row['customer_id']) ? (int) $row['customer_id'] : null,
            conversationId: isset($row['conversation_id']) ? (int) $row['conversation_id'] : null,
            status: TicketStatus::from((string) ($row['status'] ?? 'open')),
            priority: TicketPriority::from((string) ($row['priority'] ?? 'medium')),
            assignedUserId: isset($row['assigned_user_id']) ? (int) $row['assigned_user_id'] : null,
            channel: $row['channel'] ?? null,
            dueAt: isset($row['due_at']) ? new \DateTimeImmutable((string) $row['due_at']) : null,
            resolvedAt: isset($row['resolved_at']) ? new \DateTimeImmutable((string) $row['resolved_at']) : null,
            createdAt: new \DateTimeImmutable((string) $row['created_at']),
        );
    }

    public function isOverdue(): bool
    {
        return $this->dueAt !== null
            && !$this->status->isTerminal()
            && $this->dueAt < new \DateTimeImmutable();
    }
}
