<?php

declare(strict_types=1);

namespace QuantumAI\AI\DTO;

final class AIEmbeddingResponse
{
    /**
     * @param array<int, float> $vector
     */
    public function __construct(
        public readonly array $vector,
        public readonly string $providerName,
        public readonly string $model,
        public readonly int $promptTokens,
        public readonly float $estimatedCostUsd,
        public readonly int $latencyMs,
    ) {
    }

    public function dimensions(): int
    {
        return count($this->vector);
    }
}
