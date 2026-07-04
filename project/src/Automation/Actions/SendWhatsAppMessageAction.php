<?php

declare(strict_types=1);

namespace QuantumAI\Automation\Actions;

use QuantumAI\Automation\Contracts\ActionHandlerInterface;
use QuantumAI\Automation\DTO\ActionType;
use QuantumAI\Automation\DTO\TriggerContext;
use QuantumAI\Automation\DTO\WorkflowAction;
use QuantumAI\WhatsApp\DTO\OutboundMessage;
use QuantumAI\WhatsApp\WhatsAppService;

/**
 * Sends a WhatsApp text message. The message body is a template string
 * with {variable} placeholders resolved from TriggerContext:
 *   {customer_name}   → context->customerName
 *   {ticket_number}   → context->data['ticket_number']
 *   {appointment_time}→ context->data['appointment_time']
 *
 * Config keys (from WorkflowAction::$config):
 *   message_template: string  - e.g. "Hi {customer_name}, your ticket {ticket_number} was created."
 *   whatsapp_number_id: int   - which number to send from
 */
final class SendWhatsAppMessageAction implements ActionHandlerInterface
{
    public function __construct(
        private readonly WhatsAppService $whatsApp,
    ) {
    }

    public function supports(string $actionType): bool
    {
        return $actionType === ActionType::SendWhatsAppMessage->value;
    }

    public function execute(WorkflowAction $action, TriggerContext $context): bool
    {
        $to = $context->customerPhone;
        $template = (string) ($action->config['message_template'] ?? '');
        $numberId = (int) ($action->config['whatsapp_number_id'] ?? 0);

        if ($to === null || $template === '' || $numberId === 0) {
            error_log('[SendWhatsAppMessageAction] Missing required config: to, message_template, or whatsapp_number_id');

            return false;
        }

        $body = $this->resolveTemplate($template, $context);

        try {
            $provider = $this->whatsApp->buildProviderForNumber($numberId);
            $numberRow = $this->whatsApp->getNumberRow($numberId);

            $outbound = OutboundMessage::text(
                to: $to,
                phoneNumberId: $numberRow['phone_number_id'],
                body: $body,
            );

            $this->whatsApp->send(
                message: $outbound,
                conversationId: $context->conversationId ?? 0,
                encryptedAccessToken: $numberRow['access_token_encrypted'],
                appSecret: $numberRow['app_secret'],
                verifyToken: $numberRow['verify_token'],
            );

            return true;
        } catch (\Throwable $e) {
            error_log('[SendWhatsAppMessageAction] Send failed: ' . $e->getMessage());

            return false;
        }
    }

    private function resolveTemplate(string $template, TriggerContext $context): string
    {
        $replacements = [
            '{customer_name}' => $context->customerName ?? 'Customer',
            '{customer_phone}' => $context->customerPhone ?? '',
        ];

        // Also resolve any keys from context->data
        foreach ($context->data as $key => $value) {
            if (is_scalar($value)) {
                $replacements['{' . $key . '}'] = (string) $value;
            }
        }

        return str_replace(array_keys($replacements), array_values($replacements), $template);
    }
}
