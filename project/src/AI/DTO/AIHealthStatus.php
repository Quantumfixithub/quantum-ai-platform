<?php

declare(strict_types=1);

namespace QuantumAI\AI\DTO;

final class AIHealthStatus
{
    public function __construct(
        public readonly string $providerName,
        public readonly bool $healthy,
        public readonly int $latencyMs,
        public readonly ?string $errorMessage = null,
        public readonly \DateTimeImmutable $checkedAt = new \DateTimeImmutable(),
    ) {
    }

    public function toArray(): array
    {
        return [
            'provider' => $this->providerName,
            'healthy' => $this->healthy,
            'latency_ms' => $this->latencyMs,
            'error' => $this->errorMessage,
            'checked_at' => $this->checkedAt->format(DATE_ATOM),
        ];
    }
}
