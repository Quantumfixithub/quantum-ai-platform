<?php

declare(strict_types=1);

namespace QuantumAI\Auth;

/**
 * RFC 6238 TOTP (the algorithm behind Google Authenticator / Authy /
 * 1Password's TOTP support), implemented directly against PHP's
 * hash_hmac() rather than pulling in a 2FA library — it's about 40
 * lines of well-specified math, not worth a dependency for. Secrets are
 * Base32-encoded per the standard so they're compatible with every
 * existing authenticator app; this class does not invent its own format.
 */
final class TotpService
{
    private const SECRET_BYTE_LENGTH = 20; // 160 bits, standard for TOTP
    private const DIGITS = 6;
    private const PERIOD_SECONDS = 30;
    private const BASE32_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public function generateSecret(): string
    {
        return $this->base32Encode(random_bytes(self::SECRET_BYTE_LENGTH));
    }

    public function generateCode(string $base32Secret, ?int $timestamp = null): string
    {
        $timestamp ??= time();
        $counter = intdiv($timestamp, self::PERIOD_SECONDS);

        return $this->hotp($base32Secret, $counter);
    }

    /**
     * Verifies a code allowing a small window of clock drift (one step
     * before/after) — this is standard practice for TOTP and avoids
     * spurious failures from a few seconds of clock skew between the
     * server and the user's phone.
     */
    public function verifyCode(string $base32Secret, string $code, ?int $timestamp = null): bool
    {
        $timestamp ??= time();
        $currentCounter = intdiv($timestamp, self::PERIOD_SECONDS);

        foreach ([-1, 0, 1] as $drift) {
            if (hash_equals($this->hotp($base32Secret, $currentCounter + $drift), $code)) {
                return true;
            }
        }

        return false;
    }

    public function buildOtpAuthUri(string $base32Secret, string $accountLabel, string $issuer = 'Quantum AI Platform'): string
    {
        $label = rawurlencode($issuer) . ':' . rawurlencode($accountLabel);

        return sprintf(
            'otpauth://totp/%s?secret=%s&issuer=%s&digits=%d&period=%d',
            $label,
            $base32Secret,
            rawurlencode($issuer),
            self::DIGITS,
            self::PERIOD_SECONDS,
        );
    }

    private function hotp(string $base32Secret, int $counter): string
    {
        $key = $this->base32Decode($base32Secret);
        $counterBytes = pack('N*', 0, $counter); // 8-byte big-endian counter

        $hash = hash_hmac('sha1', $counterBytes, $key, true);

        $offset = ord($hash[19]) & 0x0F;
        $binary = ((ord($hash[$offset]) & 0x7F) << 24)
            | ((ord($hash[$offset + 1]) & 0xFF) << 16)
            | ((ord($hash[$offset + 2]) & 0xFF) << 8)
            | (ord($hash[$offset + 3]) & 0xFF);

        $otp = $binary % (10 ** self::DIGITS);

        return str_pad((string) $otp, self::DIGITS, '0', STR_PAD_LEFT);
    }

    private function base32Encode(string $binary): string
    {
        $bits = '';
        foreach (str_split($binary) as $byte) {
            $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        }

        $output = '';
        foreach (str_split($bits, 5) as $chunk) {
            $chunk = str_pad($chunk, 5, '0', STR_PAD_RIGHT);
            $output .= self::BASE32_ALPHABET[bindec($chunk)];
        }

        return $output;
    }

    private function base32Decode(string $base32): string
    {
        $base32 = strtoupper((string) preg_replace('/[^A-Z2-7]/', '', $base32));

        $bits = '';
        foreach (str_split($base32) as $char) {
            $val = strpos(self::BASE32_ALPHABET, $char);
            if ($val === false) {
                continue;
            }
            $bits .= str_pad(decbin($val), 5, '0', STR_PAD_LEFT);
        }

        $binary = '';
        foreach (str_split($bits, 8) as $byteBits) {
            if (strlen($byteBits) < 8) {
                continue; // drop incomplete trailing bits, per spec padding rules
            }
            $binary .= chr((int) bindec($byteBits));
        }

        return $binary;
    }
}
