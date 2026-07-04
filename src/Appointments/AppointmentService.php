<?php

declare(strict_types=1);

namespace QuantumAI\Appointments;

use QuantumAI\Appointments\DTO\Appointment;
use QuantumAI\Appointments\DTO\AppointmentStatus;
use QuantumAI\Appointments\Repositories\AppointmentRepository;

final class AppointmentService
{
    public function __construct(
        private readonly AppointmentRepository $appointments,
    ) {
    }

    /**
     * Book an appointment with optional conflict checking.
     *
     * @throws \RuntimeException if the assigned user has a conflicting booking
     */
    public function book(
        string $title,
        \DateTimeImmutable $startsAt,
        int $durationMinutes,
        ?int $customerId = null,
        ?int $assignedUserId = null,
        ?string $location = null,
        ?string $notes = null,
        bool $checkConflicts = true,
    ): Appointment {
        $endsAt = $startsAt->modify("+{$durationMinutes} minutes");

        if ($checkConflicts && $assignedUserId !== null) {
            if ($this->appointments->hasConflict($assignedUserId, $startsAt, $endsAt)) {
                throw new \RuntimeException(
                    "Staff member {$assignedUserId} has a conflicting appointment during the requested time slot.",
                );
            }
        }

        $id = $this->appointments->create(
            title: $title,
            startsAt: $startsAt,
            endsAt: $endsAt,
            customerId: $customerId,
            assignedUserId: $assignedUserId,
            location: $location,
            notes: $notes,
        );

        return $this->appointments->findById($id)
            ?? throw new \RuntimeException("Appointment {$id} not found after creation.");
    }

    public function confirm(int $appointmentId): void
    {
        $this->appointments->setStatus($appointmentId, AppointmentStatus::Confirmed);
    }

    public function reschedule(
        int $appointmentId,
        \DateTimeImmutable $newStart,
        int $durationMinutes,
        bool $checkConflicts = true,
    ): Appointment {
        $newEnd = $newStart->modify("+{$durationMinutes} minutes");
        $appt = $this->appointments->findById($appointmentId);

        if ($appt === null) {
            throw new \RuntimeException("Appointment {$appointmentId} not found.");
        }

        if ($checkConflicts && $appt->assignedUserId !== null) {
            if ($this->appointments->hasConflict($appt->assignedUserId, $newStart, $newEnd, excludeId: $appointmentId)) {
                throw new \RuntimeException('The new time slot conflicts with another appointment.');
            }
        }

        $this->appointments->reschedule($appointmentId, $newStart, $newEnd);

        return $this->appointments->findById($appointmentId)
            ?? throw new \RuntimeException("Appointment {$appointmentId} not found after reschedule.");
    }

    public function cancel(int $appointmentId): void
    {
        $this->appointments->setStatus($appointmentId, AppointmentStatus::Cancelled);
    }

    public function complete(int $appointmentId): void
    {
        $this->appointments->setStatus($appointmentId, AppointmentStatus::Completed);
    }

    public function noShow(int $appointmentId): void
    {
        $this->appointments->setStatus($appointmentId, AppointmentStatus::NoShow);
    }

    /**
     * Returns appointments that need a reminder sent before $cutoff.
     * Called by the scheduler (Phase 6) to trigger WhatsApp reminders.
     *
     * @return array<int, Appointment>
     */
    public function dueForReminder(\DateTimeImmutable $cutoff): array
    {
        return $this->appointments->dueForReminder($cutoff);
    }

    public function markReminderSent(int $appointmentId): void
    {
        $this->appointments->markReminderSent($appointmentId);
    }

    /** @return array<int, Appointment> */
    public function upcoming(int $limit = 20): array
    {
        return $this->appointments->upcoming($limit);
    }
}
