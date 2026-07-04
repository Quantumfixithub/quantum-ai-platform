<?php

declare(strict_types=1);

namespace QuantumAI\AI\Providers;

use QuantumAI\AI\DTO\AIProviderCapabilities;

/**
 * LM Studio runs locally and exposes an OpenAI-compatible API with no
 * authentication. Cost is always zero (it's the tenant's own hardware),
 * which is exactly why it's commonly placed last in a failover chain —
 * free and private, but only reachable if the admin's machine is on and
 * the base_url_override in tenant_ai_providers points at it (typically
 * http://localhost:1234/v1, but only reachable from wherever the
 * platform itself runs — for a cloud deployment this means a tunnel/VPN
 * to the admin's machine, which is a deployment detail, not a code one).
 */
final class LMStudioProvider extends OpenAICompatibleProvider
{
    private const DEFAULT_BASE_URL = 'http://localhost:1234/v1';

    public function getName(): string
    {
        return 'lmstudio';
    }

    protected function chatCompletionsUrl(): string
    {
        return ($this->config->baseUrl ?? self::DEFAULT_BASE_URL) . '/chat/completions';
    }

    protected function embeddingsUrl(): ?string
    {
        return ($this->config->baseUrl ?? self::DEFAULT_BASE_URL) . '/embeddings';
    }

    protected function healthCheckUrl(): string
    {
        return ($this->config->baseUrl ?? self::DEFAULT_BASE_URL) . '/models';
    }

    protected function authHeaders(): array
    {
        return ['Content-Type' => 'application/json'];
    }

    protected function pricingFor(string $model): array
    {
        return ['prompt' => 0.0, 'completion' => 0.0];
    }

    protected function requiresApiKey(): bool
    {
        return false;
    }

    public function getCapabilities(): AIProviderCapabilities
    {
        return new AIProviderCapabilities(
            providerName: $this->getName(),
            // Whatever model is currently loaded in LM Studio; model name
            // is free-text in the dashboard for this provider.
            supportedModels: [],
            supportsChat: true,
            supportsEmbeddings: true,
            supportsStreaming: true,
            maxContextTokens: 32768,
            requiresApiKey: false,
        );
    }
}
