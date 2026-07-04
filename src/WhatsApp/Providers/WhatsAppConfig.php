<?php

declare(strict_types=1);

namespace QuantumAI\WhatsApp\Providers;

/**
 * Per-WhatsApp-number configuration. Loaded from whatsapp_numbers table
 * at runtime (with decrypted access token from EncryptionService).
 * The provider class never reads config/env/DB directly.
 */
final class WhatsAppConfig
{
    public function __construct(
        public readonly string $phoneNumberId,    // Meta's phone number ID (not the display number)
        public readonly string $accessToken,      // decrypted System User or Temp Access Token
        public readonly string $appSecret,        // for X-Hub-Signature-256 verification
        public readonly string $verifyToken,      // for webhook GET verification
        public readonly string $displayNumber,    // e.g. '+2348012345678' (human-readable)
    ) {
    }
}
