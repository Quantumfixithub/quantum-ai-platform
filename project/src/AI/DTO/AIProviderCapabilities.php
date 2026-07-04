<?php

declare(strict_types=1);

namespace QuantumAI\AI\DTO;

final class AIProviderCapabilities
{
    /**
     * @param array<int, string> $supportedModels
     */
    public function __construct(
        public readonly string $providerName,
        public readonly array $supportedModels,
        public readonly bool $supportsChat,
        public readonly bool $supportsEmbeddings,
        public readonly bool $supportsStreaming,
        public readonly int $maxContextTokens,
        public readonly bool $requiresApiKey,
    ) {
    }
}
