<?php

declare(strict_types=1);

namespace QuantumAI\AI\DTO;

/**
 * Provider-agnostic request to send/generate a chat-style AI message.
 *
 * This is the ONLY shape business logic is allowed to build when asking
 * the AI layer for a response. Provider implementations translate this
 * into whatever their own SDK/HTTP API expects, and translate the result
 * back into an AIMessageResponse. Nothing provider-specific may leak
 * past this boundary in either direction.
 */
final class AIMessageRequest
{
    /**
     * @param array<int, array{role: string, content: string}> $messages
     *   Ordered conversation history, oldest first. role is one of
     *   'system' | 'user' | 'assistant'.
     * @param string|null $model
     *   Optional override of the model configured for the provider.
     * @param float $temperature
     * @param int|null $maxTokens
     * @param array<string, mixed> $metadata
     *   Free-form context (tenant_id, conversation_id, etc.) used for
     *   logging/cost attribution. Never sent to the provider verbatim.
     */
    public function __construct(
        public readonly array $messages,
        public readonly ?string $model = null,
        public readonly float $temperature = 0.7,
        public readonly ?int $maxTokens = null,
        public readonly array $metadata = [],
    ) {
        if ($this->messages === []) {
            throw new \InvalidArgumentException('AIMessageRequest requires at least one message.');
        }

        foreach ($this->messages as $message) {
            if (!isset($message['role'], $message['content'])) {
                throw new \InvalidArgumentException('Each message must have a role and content key.');
            }
            if (!in_array($message['role'], ['system', 'user', 'assistant'], true)) {
                throw new \InvalidArgumentException("Invalid message role: {$message['role']}");
            }
        }
    }

    public static function fromUserText(string $text, array $history = [], array $metadata = []): self
    {
        return new self(
            messages: [...$history, ['role' => 'user', 'content' => $text]],
            metadata: $metadata,
        );
    }
}
