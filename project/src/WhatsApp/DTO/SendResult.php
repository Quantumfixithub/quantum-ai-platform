<?php

declare(strict_types=1);

namespace QuantumAI\WhatsApp\DTO;

final class SendResult
{
    public function __construct(
        public readonly string $providerMessageId,
        public readonly string $providerName,
        public readonly \DateTimeImmutable $sentAt = new \DateTimeImmutable(),
    ) {
    }
}
