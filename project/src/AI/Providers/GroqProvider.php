<?php

declare(strict_types=1);

namespace QuantumAI\AI\Providers;

use QuantumAI\AI\DTO\AIProviderCapabilities;

/**
 * Groq exposes an OpenAI-compatible /chat/completions endpoint and is
 * known for very low latency inference. It does not offer an embeddings
 * endpoint, hence embeddingsUrl() => null.
 */
final class GroqProvider extends OpenAICompatibleProvider
{
    private const DEFAULT_BASE_URL = 'https://api.groq.com/openai/v1';

    // USD per 1K tokens, approximate — confirm against current Groq pricing before relying on this for billing.
    private const PRICING = [
        'llama-3.3-70b-versatile' => ['prompt' => 0.00059, 'completion' => 0.00079],
        'llama-3.1-8b-instant' => ['prompt' => 0.00005, 'completion' => 0.00008],
        'mixtral-8x7b-32768' => ['prompt' => 0.00024, 'completion' => 0.00024],
    ];

    public function getName(): string
    {
        return 'groq';
    }

    protected function chatCompletionsUrl(): string
    {
        return ($this->config->baseUrl ?? self::DEFAULT_BASE_URL) . '/chat/completions';
    }

    protected function embeddingsUrl(): ?string
    {
        return null;
    }

    protected function healthCheckUrl(): string
    {
        return ($this->config->baseUrl ?? self::DEFAULT_BASE_URL) . '/models';
    }

    protected function authHeaders(): array
    {
        return [
            'Authorization' => 'Bearer ' . $this->config->apiKey,
            'Content-Type' => 'application/json',
        ];
    }

    protected function pricingFor(string $model): array
    {
        return self::PRICING[$model] ?? ['prompt' => 0.0002, 'completion' => 0.0002];
    }

    protected function requiresApiKey(): bool
    {
        return true;
    }

    public function getCapabilities(): AIProviderCapabilities
    {
        return new AIProviderCapabilities(
            providerName: $this->getName(),
            supportedModels: array_keys(self::PRICING),
            supportsChat: true,
            supportsEmbeddings: false,
            supportsStreaming: true,
            maxContextTokens: 131072,
            requiresApiKey: true,
        );
    }
}
