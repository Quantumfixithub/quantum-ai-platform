<?php

declare(strict_types=1);

namespace QuantumAI\AI\Providers;

use QuantumAI\AI\Contracts\AIProviderInterface;
use QuantumAI\AI\DTO\AIMessageResponse;
use QuantumAI\AI\DTO\AIPromptContext;
use QuantumAI\AI\Support\HttpClient;
use QuantumAI\AI\Support\ProviderConfig;

/**
 * Shared scaffolding for provider implementations. Concrete providers
 * (OpenAIProvider, GeminiProvider, ...) extend this and implement only
 * the pieces that genuinely differ between APIs. generateResponse() is
 * implemented once here, in terms of sendMessage(), so every provider
 * gets RAG/system-prompt support for free and consistently.
 */
abstract class AbstractProvider implements AIProviderInterface
{
    public function __construct(
        protected readonly ProviderConfig $config,
        protected readonly HttpClient $http = new HttpClient(),
    ) {
    }

    public function generateResponse(AIPromptContext $context): AIMessageResponse
    {
        return $this->sendMessage($context->toMessageRequest());
    }

    protected function nowMs(): float
    {
        return microtime(true) * 1000;
    }
}
