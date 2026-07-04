<?php

declare(strict_types=1);

namespace QuantumAI\Automation\DTO;

enum TriggerType: string
{
    // Conversation triggers
    case MessageReceived = 'message_received';
    case KeywordMatched = 'keyword_matched';
    case ConversationStarted = 'conversation_started';
    case ConversationIdle = 'conversation_idle';      // no message for N minutes

    // CRM triggers
    case LeadCreated = 'lead_created';
    case LeadStatusChanged = 'lead_status_changed';
    case CustomerCreated = 'customer_created';

    // Ticket triggers
    case TicketCreated = 'ticket_created';
    case TicketOverdue = 'ticket_overdue';

    // Appointment triggers
    case AppointmentBooked = 'appointment_booked';
    case AppointmentReminder = 'appointment_reminder'; // scheduled

    // Schedule triggers
    case Schedule = 'schedule';                        // cron-like, daily/weekly/monthly
}
