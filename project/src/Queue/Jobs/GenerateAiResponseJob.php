<?php

declare(strict_types=1);

namespace QuantumAI\Queue\Jobs;

use QuantumAI\AI\AIProviderManager;
use QuantumAI\AI\DTO\AIPromptContext;
use QuantumAI\KnowledgeBase\Retrieval\RetrievalService;
use QuantumAI\Queue\Contracts\JobInterface;
use QuantumAI\WhatsApp\DTO\MessageType;
use QuantumAI\WhatsApp\DTO\OutboundMessage;
use QuantumAI\WhatsApp\WhatsAppService;

/**
 * The AI response job documented as a hook-point in Phase 3's
 * WebhookController is now fully implemented. This is the job the
 * webhook controller dispatches after recording an inbound message;
 * it runs in a worker process so the WhatsApp webhook endpoint can
 * return 200 to Meta in < 1 second regardless of AI latency.
 *
 * Flow:
 *  1. RetrievalService embeds the user's query and retrieves relevant
 *     knowledge base chunks (Phase 4).
 *  2. AIProviderManager generates a response using the tenant's
 *     configured provider chain with failover (Phase 1).
 *  3. WhatsAppService sends the reply on the correct number (Phase 3).
 *
 * The job is tenant-aware: all services are constructed with the
 * tenant's specific configuration — the worker cannot accidentally
 * mix up tenants because each service instance carries exactly one
 * TenantContext, resolved when the job factory builds this object.
 */
final class GenerateAiResponseJob implements JobInterface
{
    public function __construct(
        private readonly int $tenantId,
        private readonly int $conversationId,
        private readonly string $userMessage,
        private readonly string $phoneNumberId,
        private readonly string $customerPhone,
        private readonly string $encryptedAccessToken,
        private readonly string $appSecret,
        private readonly string $systemPrompt,
        /** @var array<int, array{role: string, content: string}> */
        private readonly array $conversationHistory,
        // Services injected by the job factory (not serialised).
        private readonly ?AIProviderManager $ai = null,
        private readonly ?RetrievalService $retrieval = null,
        private readonly ?WhatsAppService $whatsApp = null,
    ) {
    }

    public function handle(): void
    {
        if ($this->ai === null || $this->retrieval === null || $this->whatsApp === null) {
            throw new \LogicException(
                'GenerateAiResponseJob requires AI, Retrieval, and WhatsApp services injected '
                . 'by the job factory — they cannot be null at handle() time.',
            );
        }

        // 1. Retrieve relevant knowledge base chunks.
        $context = $this->retrieval->buildPromptContext(
            userMessage: $this->userMessage,
            systemPrompt: $this->systemPrompt,
            tenantId: $this->tenantId,
            conversationHistory: $this->conversationHistory,
            metadata: ['tenant_id' => $this->tenantId, 'conversation_id' => $this->conversationId],
        );

        // 2. Generate AI response.
        $response = $this->ai->generateResponse($context);

        // 3. Send the reply.
        $outbound = OutboundMessage::text(
            to: $this->customerPhone,
            phoneNumberId: $this->phoneNumberId,
            body: $response->content,
        );

        $this->whatsApp->send(
            message: $outbound,
            conversationId: $this->conversationId,
            encryptedAccessToken: $this->encryptedAccessToken,
            appSecret: $this->appSecret,
            verifyToken: '',
            isAiGenerated: true,
        );
    }

    public function toPayload(): array
    {
        return [
            'tenant_id' => $this->tenantId,
            'conversation_id' => $this->conversationId,
            'user_message' => $this->userMessage,
            'phone_number_id' => $this->phoneNumberId,
            'customer_phone' => $this->customerPhone,
            'encrypted_access_token' => $this->encryptedAccessToken,
            'app_secret' => $this->appSecret,
            'system_prompt' => $this->systemPrompt,
            'conversation_history' => $this->conversationHistory,
        ];
    }

    public function getQueue(): string { return 'ai'; }
    public function getMaxAttempts(): int { return 3; }
    public function getDelaySeconds(): int { return 0; }
}
