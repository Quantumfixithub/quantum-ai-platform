<?php

declare(strict_types=1);

namespace QuantumAI\WhatsApp\DTO;

final class WebhookVerificationRequest
{
    public function __construct(
        public readonly string $mode,
        public readonly string $challenge,
        public readonly string $verifyToken,
        public readonly string $configuredVerifyToken, // from tenant config, never from request
    ) {
    }
}
