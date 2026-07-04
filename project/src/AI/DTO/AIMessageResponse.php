<?php

declare(strict_types=1);

namespace QuantumAI\AI\DTO;

/**
 * Provider-agnostic response from a chat/generation call.
 * Every provider's sendMessage()/generateResponse()/summarize() must
 * return this exact shape, regardless of how the provider itself
 * structures its API response.
 */
final class AIMessageResponse
{
    public function __construct(
        public readonly string $content,
        public readonly string $providerName,
        public readonly string $model,
        public readonly int $promptTokens,
        public readonly int $completionTokens,
        public readonly float $estimatedCostUsd,
        public readonly int $latencyMs,
        public readonly string $finishReason = 'stop',
        public readonly array $raw = [],
    ) {
    }

    public function totalTokens(): int
    {
        return $this->promptTokens + $this->completionTokens;
    }

    public function toArray(): array
    {
        return [
            'content' => $this->content,
            'provider' => $this->providerName,
            'model' => $this->model,
            'prompt_tokens' => $this->promptTokens,
            'completion_tokens' => $this->completionTokens,
            'total_tokens' => $this->totalTokens(),
            'estimated_cost_usd' => $this->estimatedCostUsd,
            'latency_ms' => $this->latencyMs,
            'finish_reason' => $this->finishReason,
        ];
    }
}
