<?php

declare(strict_types=1);

namespace QuantumAI\WhatsApp;

use QuantumAI\Core\AuditLogger;
use QuantumAI\Core\EncryptionService;
use QuantumAI\WhatsApp\DTO\InboundMessage;
use QuantumAI\WhatsApp\DTO\MessageStatusUpdate;
use QuantumAI\WhatsApp\DTO\MessageType;
use QuantumAI\WhatsApp\DTO\OutboundMessage;
use QuantumAI\WhatsApp\Providers\WhatsAppCloudProvider;
use QuantumAI\WhatsApp\Providers\WhatsAppConfig;
use QuantumAI\WhatsApp\Repositories\ConversationRepository;
use QuantumAI\WhatsApp\Repositories\MessageRepository;
use QuantumAI\WhatsApp\Repositories\WhatsAppNumberRepository;

/**
 * Orchestrates all WhatsApp business logic:
 *
 *  handleInbound()   - called by the webhook controller after signature
 *                      verification; finds/creates conversation, stores
 *                      the message, triggers the AI response pipeline
 *                      (or queues it — controlled by $queueAiResponse).
 *
 *  send()            - sends an outbound message on behalf of a specific
 *                      phone number, records it, returns the platform
 *                      message id.
 *
 *  handleStatusUpdate() - updates delivery/read status on a stored message.
 *
 * Note: this service does NOT call the AI provider directly. It returns
 * the conversation history and context needed for the AI layer (Phase 4)
 * to generate a response. The coupling point is:
 *   handleInbound() → returns InboundHandleResult
 *   caller (webhook controller / queue job) → calls AIProviderManager
 *   → calls send() with the AI's reply
 * This keeps the WhatsApp module and the AI module independently testable.
 */
final class WhatsAppService
{
    public function __construct(
        private readonly WhatsAppNumberRepository $numbers,
        private readonly ConversationRepository $conversations,
        private readonly MessageRepository $messages,
        private readonly EncryptionService $encryption,
        private readonly AuditLogger $audit,
    ) {
    }

    /**
     * Full inbound message handling pipeline. Returns a result struct
     * the caller uses to decide whether/how to generate an AI response.
     *
     * @throws \RuntimeException if the phone number is not configured for this tenant
     */
    public function handleInbound(InboundMessage $msg): InboundHandleResult
    {
        // Resolve the whatsapp_numbers row from the number this message arrived on.
        $numberRow = $this->numbers->findByDisplayNumber($msg->to)
            ?? throw new \RuntimeException(
                "WhatsApp number '{$msg->to}' is not configured for this tenant. "
                . 'Add it from the dashboard (WhatsApp Numbers section).',
            );

        $numberId = (int) $numberRow['id'];

        // Find or create the conversation.
        $conversation = $this->conversations->findOpenByPhoneAndNumber($msg->from, $numberId);
        $isNew = $conversation === null;

        if ($isNew) {
            $convId = $this->conversations->createConversation($msg->from, $msg->customerName, $numberId);
            $conversation = ['id' => $convId, 'ai_enabled' => 1, 'status' => 'open'];
        } else {
            $convId = (int) $conversation['id'];
            if ($msg->customerName !== null && ($conversation['customer_name'] ?? '') === '') {
                $this->conversations->updateCustomerName($convId, $msg->customerName);
            }
        }

        $this->conversations->touchLastMessage($convId);

        // Store the message.
        $messageId = $this->messages->recordInbound($convId, $msg);

        // Retrieve history for the AI context window (Phase 4 uses this).
        $history = $this->messages->getConversationHistory($convId, limit: 20);

        return new InboundHandleResult(
            conversationId: $convId,
            messageId: $messageId,
            isNewConversation: $isNew,
            aiEnabled: (bool) ($conversation['ai_enabled'] ?? true),
            conversationHistory: $history,
            inboundMessage: $msg,
            whatsappNumberId: $numberId,
            phoneNumberId: (string) $numberRow['phone_number_id'],
            accessTokenEncrypted: (string) $numberRow['access_token_encrypted'],
            appSecret: (string) $numberRow['app_secret'],
        );
    }

    /**
     * Send an outbound message and record it.
     */
    public function send(
        OutboundMessage $message,
        int $conversationId,
        string $encryptedAccessToken,
        string $appSecret,
        string $verifyToken,
        ?int $sentByUserId = null,
        bool $isAiGenerated = false,
    ): int {
        $provider = $this->buildProvider($message->fromPhoneNumberId, $encryptedAccessToken, $appSecret, $verifyToken, $message->to);

        $result = $provider->send($message);

        $platformMessageId = $this->messages->recordOutbound(
            conversationId: $conversationId,
            providerMessageId: $result->providerMessageId,
            type: $message->type,
            body: $message->text,
            sentByUserId: $sentByUserId,
            isAiGenerated: $isAiGenerated,
        );

        $this->conversations->touchLastMessage($conversationId);

        return $platformMessageId;
    }

    public function handleStatusUpdate(MessageStatusUpdate $update): void
    {
        $this->messages->updateStatus(
            providerMessageId: $update->providerMessageId,
            status: $update->status->value,
            errorMessage: $update->errorMessage,
        );
    }

    public function buildProviderForNumber(int $whatsappNumberId): WhatsAppCloudProvider
    {
        $row = $this->numbers->find($whatsappNumberId);
        if ($row === null) {
            throw new \RuntimeException("WhatsApp number id {$whatsappNumberId} not found.");
        }

        return $this->buildProvider(
            phoneNumberId: (string) $row['phone_number_id'],
            encryptedAccessToken: (string) $row['access_token_encrypted'],
            appSecret: (string) $row['app_secret'],
            verifyToken: (string) $row['verify_token'],
            displayNumber: (string) $row['display_number'],
        );
    }

    private function buildProvider(
        string $phoneNumberId,
        string $encryptedAccessToken,
        string $appSecret,
        string $verifyToken,
        string $displayNumber,
    ): WhatsAppCloudProvider {
        return new WhatsAppCloudProvider(new WhatsAppConfig(
            phoneNumberId: $phoneNumberId,
            accessToken: $this->encryption->decrypt($encryptedAccessToken),
            appSecret: $appSecret,
            verifyToken: $verifyToken,
            displayNumber: $displayNumber,
        ));
    }
}
