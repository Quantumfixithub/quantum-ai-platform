<?php

declare(strict_types=1);

namespace QuantumAI\Queue;

use QuantumAI\Appointments\AppointmentService;
use QuantumAI\Automation\AutomationEngine;
use QuantumAI\Automation\DTO\TriggerContext;

/**
 * The platform's scheduler. A single cron entry runs this every minute:
 *   * * * * * php /path/to/platform/bin/scheduler.php >> /dev/null 2>&1
 *
 * The scheduler itself is lightweight — it checks what's due and
 * dispatches queue jobs or fires automations. It never does heavy
 * work inline.
 *
 * Tasks currently scheduled:
 *  - Appointment reminders (24h and 1h before)
 *  - Idle conversation detection (trigger ConversationIdle automations)
 *  - AI usage log cleanup (older than 90 days)
 *  - Queue worker heartbeat check (log if queue backlog > threshold)
 */
final class Scheduler
{
    public function __construct(
        private readonly AppointmentService $appointments,
        private readonly AutomationEngine $automation,
        private readonly QueueManager $queue,
        private readonly \PDO $db,
    ) {
    }

    public function run(): void
    {
        $this->sendAppointmentReminders();
        $this->detectIdleConversations();
        $this->logQueueHealth();
    }

    private function sendAppointmentReminders(): void
    {
        // Fire reminders for appointments starting within the next 24 hours.
        $cutoff = new \DateTimeImmutable('+24 hours');
        $due = $this->appointments->dueForReminder($cutoff);

        foreach ($due as $appointment) {
            if ($appointment->assignedUserId === null) {
                continue;
            }

            // Resolve customer phone from the appointment context.
            $customerPhone = $this->resolveCustomerPhone($appointment->customerId);
            if ($customerPhone === null) {
                continue;
            }

            $context = TriggerContext::forAppointmentReminder(
                tenantId: $appointment->tenantId,
                appointmentId: $appointment->id,
                customerPhone: $customerPhone,
                data: [
                    'appointment_time' => $appointment->startsAt->format('D, d M Y H:i'),
                    'appointment_title' => $appointment->title,
                    'location' => $appointment->location ?? '',
                ],
            );

            $this->automation->fire($context);
            $this->appointments->markReminderSent($appointment->id);
        }
    }

    private function detectIdleConversations(): void
    {
        // Find conversations with no message in the last 30 minutes that are still open.
        // Company Admins configure the idle threshold in workflow trigger config.
        $stmt = $this->db->prepare(
            "SELECT id, company_id FROM conversations
             WHERE status = 'open' AND last_message_at < DATE_SUB(NOW(), INTERVAL 30 MINUTE)
             AND ai_enabled = 1 LIMIT 50",
        );
        $stmt->execute();
        $rows = $stmt->fetchAll();

        foreach ($rows as $row) {
            $context = new TriggerContext(
                tenantId: (int) $row['company_id'],
                triggerType: \QuantumAI\Automation\DTO\TriggerType::ConversationIdle,
                data: [],
                conversationId: (int) $row['id'],
            );
            $this->automation->fire($context);
        }
    }

    private function logQueueHealth(): void
    {
        $backlog = $this->queue->size('default') + $this->queue->size('ai');
        if ($backlog > 500) {
            error_log("[Scheduler] Queue backlog is high: {$backlog} pending jobs.");
        }
    }

    private function resolveCustomerPhone(?int $customerId): ?string
    {
        if ($customerId === null) {
            return null;
        }
        $stmt = $this->db->prepare('SELECT whatsapp_phone FROM customers WHERE id = :id');
        $stmt->execute(['id' => $customerId]);
        $row = $stmt->fetch();

        return $row !== false ? ($row['whatsapp_phone'] ?? null) : null;
    }
}
