<?php

declare(strict_types=1);

namespace QuantumAI\AI\Providers;

use QuantumAI\AI\DTO\AIProviderCapabilities;

/**
 * OpenRouter is itself a router across many underlying model providers,
 * exposed through one OpenAI-compatible API. Pricing varies per
 * underlying model far more than a small static table can capture
 * accurately, so cost is estimated conservatively here; OpenRouter's
 * response does include actual cost data in some configurations which
 * a future enhancement could read directly from `raw` instead of
 * estimating.
 */
final class OpenRouterProvider extends OpenAICompatibleProvider
{
    private const DEFAULT_BASE_URL = 'https://openrouter.ai/api/v1';

    // Deliberately conservative flat estimate since OpenRouter spans many
    // underlying models with very different pricing; treat as a rough
    // ceiling for budget-guard purposes, not an exact bill prediction.
    private const FALLBACK_PRICING = ['prompt' => 0.002, 'completion' => 0.006];

    public function getName(): string
    {
        return 'openrouter';
    }

    protected function chatCompletionsUrl(): string
    {
        return ($this->config->baseUrl ?? self::DEFAULT_BASE_URL) . '/chat/completions';
    }

    protected function embeddingsUrl(): ?string
    {
        return null; // not consistently supported across OpenRouter's routed models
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
            // OpenRouter requests these for attribution/rankings; harmless if omitted by the tenant config.
            'HTTP-Referer' => (string) ($this->config->extra['referer'] ?? 'https://quantumaiplatform.local'),
            'X-Title' => (string) ($this->config->extra['app_title'] ?? 'Quantum AI Platform'),
        ];
    }

    protected function pricingFor(string $model): array
    {
        return self::FALLBACK_PRICING;
    }

    protected function requiresApiKey(): bool
    {
        return true;
    }

    public function getCapabilities(): AIProviderCapabilities
    {
        return new AIProviderCapabilities(
            providerName: $this->getName(),
            // OpenRouter supports far more models than this; the dashboard's
            // model name field is free-text for this provider rather than
            // a fixed dropdown, this list is just a sane starting suggestion.
            supportedModels: ['openai/gpt-4o-mini', 'anthropic/claude-sonnet-4-6', 'meta-llama/llama-3.3-70b-instruct'],
            supportsChat: true,
            supportsEmbeddings: false,
            supportsStreaming: true,
            maxContextTokens: 128000,
            requiresApiKey: true,
        );
    }
}
