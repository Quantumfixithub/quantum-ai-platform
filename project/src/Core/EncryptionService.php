<?php

declare(strict_types=1);

namespace QuantumAI\Core;

/**
 * AES-256-GCM symmetric encryption for secrets stored at rest: AI
 * provider API keys in tenant_ai_providers.api_key_encrypted, 2FA
 * secrets in users.two_factor_secret. The master encryption key is
 * generated once by the install wizard (SRS §9) and stored in .env as
 * APP_ENCRYPTION_KEY (32 random bytes, base64-encoded). Never logs the
 * plaintext, never accepts an empty key.
 */
final class EncryptionService
{
    private const CIPHER = 'aes-256-gcm';
    private const TAG_LENGTH = 16;
    private const NONCE_LENGTH = 12; // 96 bits, GCM standard

    private readonly string $key;

    public function __construct(string $base64Key)
    {
        $key = base64_decode($base64Key, strict: true);
        if ($key === false || strlen($key) !== 32) {
            throw new \InvalidArgumentException(
                'APP_ENCRYPTION_KEY must be a base64-encoded 32-byte (256-bit) key. '
                . 'Generate one with: base64_encode(random_bytes(32))',
            );
        }
        $this->key = $key;
    }

    /**
     * Returns a base64-encoded string: nonce + ciphertext + GCM auth tag.
     * Safe to store in a VARCHAR/TEXT column.
     */
    public function encrypt(string $plaintext): string
    {
        $nonce = random_bytes(self::NONCE_LENGTH);
        $tag = '';

        $ciphertext = openssl_encrypt(
            $plaintext,
            self::CIPHER,
            $this->key,
            OPENSSL_RAW_DATA,
            $nonce,
            $tag,
            '',
            self::TAG_LENGTH,
        );

        if ($ciphertext === false) {
            throw new \RuntimeException('Encryption failed: ' . openssl_error_string());
        }

        return base64_encode($nonce . $ciphertext . $tag);
    }

    public function decrypt(string $encoded): string
    {
        $raw = base64_decode($encoded, strict: true);
        if ($raw === false) {
            throw new \RuntimeException('Decryption failed: invalid base64 payload.');
        }

        $minLength = self::NONCE_LENGTH + self::TAG_LENGTH + 1;
        if (strlen($raw) < $minLength) {
            throw new \RuntimeException('Decryption failed: payload too short.');
        }

        $nonce = substr($raw, 0, self::NONCE_LENGTH);
        $tag = substr($raw, -self::TAG_LENGTH);
        $ciphertext = substr($raw, self::NONCE_LENGTH, -self::TAG_LENGTH);

        $plaintext = openssl_decrypt(
            $ciphertext,
            self::CIPHER,
            $this->key,
            OPENSSL_RAW_DATA,
            $nonce,
            $tag,
        );

        if ($plaintext === false) {
            throw new \RuntimeException(
                'Decryption failed: authentication tag mismatch or corrupted payload. '
                . 'This typically means the encryption key has changed or the stored value was tampered with.',
            );
        }

        return $plaintext;
    }

    public static function generateKey(): string
    {
        return base64_encode(random_bytes(32));
    }
}
