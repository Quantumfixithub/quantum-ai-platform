<?php

declare(strict_types=1);

namespace QuantumAI\Appointments\DTO;

final class Appointment
{
    public function __construct(
        public readonly int $id,
        public readonly int $tenantId,
        public readonly string $title,
        public readonly ?int $customerId,
        public readonly ?int $assignedUserId,   // staff member assigned to this appointment
        public readonly \DateTimeImmutable $startsAt,
        public readonly \DateTimeImmutable $endsAt,
        public readonly AppointmentStatus $status,
        public readonly ?string $location,
        public readonly ?string $notes,
        public readonly ?string $reminderSentAt,
        public readonly \DateTimeImmutable $createdAt,
    ) {
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self(
            id: (int) $row['id'],
            tenantId: (int) $row['company_id'],
            title: (string) $row['title'],
            customerId: isset($row['customer_id']) ? (int) $row['customer_id'] : null,
            assignedUserId: isset($row['assigned_user_id']) ? (int) $row['assigned_user_id'] : null,
            startsAt: new \DateTimeImmutable((string) $row['starts_at']),
            endsAt: new \DateTimeImmutable((string) $row['ends_at']),
            status: AppointmentStatus::from((string) ($row['status'] ?? 'scheduled')),
            location: $row['location'] ?? null,
            notes: $row['notes'] ?? null,
            reminderSentAt: $row['reminder_sent_at'] ?? null,
            createdAt: new \DateTimeImmutable((string) $row['created_at']),
        );
    }

    public function durationMinutes(): int
    {
        return (int) round(($this->endsAt->getTimestamp() - $this->startsAt->getTimestamp()) / 60);
    }

    public function isPast(): bool
    {
        return $this->endsAt < new \DateTimeImmutable();
    }
}
