<?php

declare(strict_types=1);

namespace QuantumAI\Automation\DTO;

enum ActionType: string
{
    case SendWhatsAppMessage = 'send_whatsapp_message';
    case SendWhatsAppTemplate = 'send_whatsapp_template';
    case CreateLead = 'create_lead';
    case UpdateLeadStatus = 'update_lead_status';
    case CreateTicket = 'create_ticket';
    case AssignConversation = 'assign_conversation';
    case AddTag = 'add_tag';
    case AddNote = 'add_note';
    case DisableAi = 'disable_ai';      // hand off conversation to human
    case EnableAi = 'enable_ai';
    case WebhookCall = 'webhook_call';   // call an external URL
    case Wait = 'wait';                  // delay before next action (seconds)
}
