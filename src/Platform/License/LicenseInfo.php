<?php

declare(strict_types=1);

namespace QuantumAI\Platform\License;

final class LicenseException extends \RuntimeException {}

final class LicenseInfo
{
    public function __construct(
        public readonly string $licenseKey,
        public readonly string $tier,
        public readonly string $domain,
        public readonly ?\DateTimeImmutable $expiresAt,
        public readonly array $features,
    ) {
    }

    public static function fromParsed(array $parsed, string $key): self
    {
        $expiresAt = null;
        if (!empty($parsed['expires_at'])) {
            try {
                $expiresAt = new \DateTimeImmutable((string) $parsed['expires_at']);
            } catch (\Exception) {}
        }

        return new self(
            licenseKey: $key,
            tier: (string) ($parsed['tier'] ?? 'starter'),
            domain: (string) ($parsed['domain'] ?? '*'),
            expiresAt: $expiresAt,
            features: (array) ($parsed['features'] ?? []),
        );
    }

    /**
     * The default license for self-hosted / open-source deployments.
     * Grants enterprise-tier features with no expiry.
     */
    public static function openSource(): self
    {
        return new self(
            licenseKey: 'OPEN-SOURCE',
            tier: 'enterprise',
            domain: '*',
            expiresAt: null,
            features: [],
        );
    }

    public function isActive(): bool
    {
        return $this->expiresAt === null || $this->expiresAt > new \DateTimeImmutable();
    }

    public function isExpired(): bool
    {
        return $this->expiresAt !== null && $this->expiresAt <= new \DateTimeImmutable();
    }

    public function isTrial(): bool
    {
        return $this->tier === 'trial';
    }

    public function allows(string $feature): bool
    {
        if ($this->features === []) return true; // no feature restrictions on this key

        return in_array($feature, $this->features, true) || in_array('*', $this->features, true);
    }

    public function daysUntilExpiry(): ?int
    {
        if ($this->expiresAt === null) return null;

        return max(0, (int) round(($this->expiresAt->getTimestamp() - time()) / 86400));
    }
}
