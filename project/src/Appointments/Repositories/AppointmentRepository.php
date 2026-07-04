<?php

declare(strict_types=1);

namespace QuantumAI\Appointments\Repositories;

use QuantumAI\Appointments\DTO\Appointment;
use QuantumAI\Appointments\DTO\AppointmentStatus;
use QuantumAI\Core\Database\AbstractRepository;

final class AppointmentRepository extends AbstractRepository
{
    protected function table(): string { return 'appointments'; }
    protected function tenantColumn(): string { return 'company_id'; }

    public function create(
        string $title,
        \DateTimeImmutable $startsAt,
        \DateTimeImmutable $endsAt,
        ?int $customerId = null,
        ?int $assignedUserId = null,
        ?string $location = null,
        ?string $notes = null,
    ): int {
        return (int) $this->insert([
            'title' => $title,
            'customer_id' => $customerId,
            'assigned_user_id' => $assignedUserId,
            'starts_at' => $startsAt->format('Y-m-d H:i:s'),
            'ends_at' => $endsAt->format('Y-m-d H:i:s'),
            'status' => AppointmentStatus::Scheduled->value,
            'location' => $location,
            'notes' => $notes,
            'created_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
        ]);
    }

    public function findById(int $id): ?Appointment
    {
        $row = $this->find($id);

        return $row === null ? null : Appointment::fromRow($row);
    }

    /** @return array<int, Appointment> */
    public function upcoming(int $limit = 20): array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM appointments
             WHERE company_id = :cid AND starts_at > NOW()
             AND status NOT IN ('cancelled') ORDER BY starts_at ASC LIMIT :lim",
        );
        $stmt->bindValue('cid', $this->tenant->companyId);
        $stmt->bindValue('lim', $limit, \PDO::PARAM_INT);
        $stmt->execute();

        return array_map(Appointment::fromRow(...), $stmt->fetchAll());
    }

    /** @return array<int, Appointment> */
    public function dueForReminder(\DateTimeImmutable $before): array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM appointments
             WHERE company_id = :cid AND starts_at BETWEEN NOW() AND :before
             AND status NOT IN ('cancelled','completed') AND reminder_sent_at IS NULL",
        );
        $stmt->execute([
            'cid' => $this->tenant->companyId,
            'before' => $before->format('Y-m-d H:i:s'),
        ]);

        return array_map(Appointment::fromRow(...), $stmt->fetchAll());
    }

    /**
     * Check if a staff member has a conflicting appointment in a time window.
     */
    public function hasConflict(int $userId, \DateTimeImmutable $start, \DateTimeImmutable $end, ?int $excludeId = null): bool
    {
        $sql = "SELECT COUNT(*) AS c FROM appointments
                WHERE company_id = :cid AND assigned_user_id = :uid
                AND status NOT IN ('cancelled')
                AND starts_at < :end AND ends_at > :start";
        $params = [
            'cid' => $this->tenant->companyId,
            'uid' => $userId,
            'start' => $start->format('Y-m-d H:i:s'),
            'end' => $end->format('Y-m-d H:i:s'),
        ];
        if ($excludeId !== null) {
            $sql .= ' AND id != :exclude';
            $params['exclude'] = $excludeId;
        }
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        return (int) $stmt->fetch()['c'] > 0;
    }

    public function setStatus(int $id, AppointmentStatus $status): void
    {
        parent::update($id, ['status' => $status->value]);
    }

    public function markReminderSent(int $id): void
    {
        parent::update($id, ['reminder_sent_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s')]);
    }

    public function reschedule(int $id, \DateTimeImmutable $newStart, \DateTimeImmutable $newEnd): void
    {
        parent::update($id, [
            'starts_at' => $newStart->format('Y-m-d H:i:s'),
            'ends_at' => $newEnd->format('Y-m-d H:i:s'),
            'status' => AppointmentStatus::Rescheduled->value,
            'reminder_sent_at' => null, // reset reminder so it fires again
        ]);
    }
}
