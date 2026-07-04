<?php

declare(strict_types=1);

namespace QuantumAI\WhatsApp;

use QuantumAI\WhatsApp\DTO\InboundMessage;

/**
 * What WhatsAppService::handleInbound() returns. The webhook controller
 * (or the AI queue job in Phase 4) uses this to decide what to do next —
 * whether AI is enabled, the conversation history to use as context, and
 * the provider credentials needed to send a reply on the correct number.
 *
 * @param array<int, array{role: string, content: string}> $conversationHistory
 */
final class InboundHandleResult
{
    public function __construct(
        public readonly int $conversationId,
        public readonly int $messageId,
        public readonly bool $isNewConversation,
        public readonly bool $aiEnabled,
        public readonly array $conversationHistory,
        public readonly InboundMessage $inboundMessage,
        public readonly int $whatsappNumberId,
        public readonly string $phoneNumberId,
        public readonly string $accessTokenEncrypted,
        public readonly string $appSecret,
    ) {
    }
}
