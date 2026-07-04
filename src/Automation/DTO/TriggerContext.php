<?php

declare(strict_types=1);

namespace QuantumAI\Automation\DTO;

/**
 * Everything the automation engine knows about the event that fired a
 * trigger. Actions read from this context to fill in their parameters —
 * e.g. a SendWhatsAppMessage action reads $context->customerPhone,
 * a CreateLead action reads $context->customerName.
 *
 * Using a single context object (rather than typed per-event objects)
 * keeps the action implementations simple: they access only what they
 * need and ignore the rest, rather than needing to know which event
 * variant they're operating on.
 */
final class TriggerContext
{
    /**
     * @param array<string, mixed> $data Free-form event-specific data.
     */
    public function __construct(
        public readonly int $tenantId,
        public readonly TriggerType $triggerType,
        public readonly array $data = [],

        // Commonly populated fields (null when not applicable)
        public readonly ?int $conversationId = null,
        public readonly ?int $customerId = null,
        public readonly ?int $leadId = null,
        public readonly ?int $ticketId = null,
        public readonly ?int $appointmentId = null,
        public readonly ?string $customerPhone = null,
        public readonly ?string $customerName = null,
        public readonly ?string $messageText = null,
        public readonly ?int $whatsappNumberId = null,
    ) {
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->data[$key] ?? $default;
    }

    /** @param array<string, mixed> $data */
    public static function forMessageReceived(
        int $tenantId,
        int $conversationId,
        string $customerPhone,
        ?string $customerName,
        string $messageText,
        int $whatsappNumberId,
        ?int $customerId = null,
        array $data = [],
    ): self {
        return new self(
            tenantId: $tenantId,
            triggerType: TriggerType::MessageReceived,
            data: $data,
            conversationId: $conversationId,
            customerId: $customerId,
            customerPhone: $customerPhone,
            customerName: $customerName,
            messageText: $messageText,
            whatsappNumberId: $whatsappNumberId,
        );
    }

    public static function forLeadCreated(int $tenantId, int $leadId, ?int $customerId = null, array $data = []): self
    {
        return new self(
            tenantId: $tenantId,
            triggerType: TriggerType::LeadCreated,
            data: $data,
            leadId: $leadId,
            customerId: $customerId,
        );
    }

    public static function forTicketCreated(int $tenantId, int $ticketId, ?int $customerId = null, array $data = []): self
    {
        return new self(
            tenantId: $tenantId,
            triggerType: TriggerType::TicketCreated,
            data: $data,
            ticketId: $ticketId,
            customerId: $customerId,
        );
    }

    public static function forAppointmentReminder(int $tenantId, int $appointmentId, string $customerPhone, array $data = []): self
    {
        return new self(
            tenantId: $tenantId,
            triggerType: TriggerType::AppointmentReminder,
            data: $data,
            appointmentId: $appointmentId,
            customerPhone: $customerPhone,
        );
    }
}
