<?php

declare(strict_types=1);

namespace QuantumAI\AI\Support;

/**
 * Per-tenant configuration injected into a provider implementation at
 * construction time. Comes from the `tenant_ai_providers` table — the
 * provider class never reads config/env/DB directly, it only ever sees
 * this object. That keeps providers testable and keeps tenant isolation
 * intact (a provider instance is always built for exactly one tenant's
 * settings).
 */
final class ProviderConfig
{
    public function __construct(
        public readonly ?string $apiKey,
        public readonly ?string $baseUrl,
        public readonly string $defaultModel,
        public readonly ?string $embeddingModel = null,
        public readonly int $timeoutSeconds = 30,
        public readonly array $extra = [],
    ) {
    }
}
