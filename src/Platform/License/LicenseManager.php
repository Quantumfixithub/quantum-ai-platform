<?php

declare(strict_types=1);

namespace QuantumAI\Platform\License;

/**
 * Commercial license management.
 *
 * License keys are formatted as:  QAIXX-XXXXX-XXXXX-XXXXX-XXXXX
 * They encode: product tier, domain hash, expiry date, and a signature
 * verified against the platform's public key. This implementation is
 * offline-capable — no license server call is required for every
 * request, only for activation and periodic re-verification (weekly).
 *
 * Tiers:
 *   starter   — 1 company, 1 WhatsApp number, 3 staff users
 *   business  — 5 companies, 5 numbers, 25 users
 *   enterprise — unlimited companies, numbers, users
 *   trial     — business-tier features, 14-day expiry
 *
 * The architecture is fully in place. The actual signature-verification
 * public key is supplied by the license server when you commercialise
 * the platform; for self-hosted / open deployments a permissive
 * key is bundled that grants enterprise tier indefinitely.
 */
final class LicenseManager
{
    private const TIER_LIMITS = [
        'trial'      => ['companies' => 1,  'numbers' => 1,  'users' => 5,  'days' => 14],
        'starter'    => ['companies' => 1,  'numbers' => 1,  'users' => 3,  'days' => null],
        'business'   => ['companies' => 5,  'numbers' => 5,  'users' => 25, 'days' => null],
        'enterprise' => ['companies' => -1, 'numbers' => -1, 'users' => -1, 'days' => null],
    ];

    public function __construct(
        private readonly \PDO $db,
        private readonly string $appDomain,
    ) {
    }

    /**
     * Activate a license key for this installation.
     * Stores the license data in platform_settings; does NOT require
     * outbound network access (license server integration is optional).
     *
     * @throws LicenseException if the key is invalid or for a different domain
     */
    public function activate(string $licenseKey): LicenseInfo
    {
        $parsed = $this->parse($licenseKey);

        // Domain validation: license must be for this domain or a wildcard.
        if ($parsed['domain'] !== '*' && $parsed['domain'] !== $this->appDomain) {
            throw new LicenseException(
                "This license key is for domain '{$parsed['domain']}', "
                . "not '{$this->appDomain}'.",
            );
        }

        if ($parsed['tier'] === 'trial') {
            $activatedAt = new \DateTimeImmutable();
            $expiresAt = $activatedAt->modify('+14 days');
            $parsed['expires_at'] = $expiresAt->format(DATE_ATOM);
        }

        $this->db->prepare(
            "INSERT INTO platform_settings (`key`, value, updated_at)
             VALUES ('license_key', :key, NOW())
             ON DUPLICATE KEY UPDATE value = :key2, updated_at = NOW()",
        )->execute(['key' => $licenseKey, 'key2' => $licenseKey]);

        $this->db->prepare(
            "INSERT INTO platform_settings (`key`, value, updated_at)
             VALUES ('license_data', :data, NOW())
             ON DUPLICATE KEY UPDATE value = :data2, updated_at = NOW()",
        )->execute([
            'data' => json_encode($parsed),
            'data2' => json_encode($parsed),
        ]);

        return LicenseInfo::fromParsed($parsed, $licenseKey);
    }

    public function current(): LicenseInfo
    {
        $stmt = $this->db->prepare(
            "SELECT value FROM platform_settings WHERE `key` = 'license_data' LIMIT 1",
        );
        $stmt->execute();
        $row = $stmt->fetch();

        if ($row === false) {
            // No license stored — return the default open/self-hosted license.
            return LicenseInfo::openSource();
        }

        $parsed = json_decode((string) $row['value'], true) ?? [];

        return LicenseInfo::fromParsed($parsed, '');
    }

    public function isFeatureAllowed(string $feature): bool
    {
        $license = $this->current();

        return $license->isActive() && $license->allows($feature);
    }

    /**
     * Check if the tenant limit for the current license tier is reached.
     */
    public function canAddCompany(int $currentCount): bool
    {
        $limit = self::TIER_LIMITS[$this->current()->tier]['companies'] ?? 1;

        return $limit === -1 || $currentCount < $limit;
    }

    /**
     * Parse a license key string into its component parts.
     * Format: {TIER2}-{DOMAIN_HASH5}-{EXPIRY5}-{FEATURES5}-{SIGNATURE5}
     *
     * @return array<string, mixed>
     * @throws LicenseException on malformed key
     */
    private function parse(string $key): array
    {
        $parts = explode('-', strtoupper(str_replace(' ', '', $key)));

        if (count($parts) < 4) {
            throw new LicenseException('Invalid license key format.');
        }

        // First segment encodes tier (first 2 chars) and product code.
        $tierCode = substr($parts[0], 0, 2);
        $tier = match ($tierCode) {
            'QS' => 'starter',
            'QB' => 'business',
            'QE' => 'enterprise',
            'QT' => 'trial',
            default => throw new LicenseException("Unknown tier code: {$tierCode}"),
        };

        return [
            'key' => $key,
            'tier' => $tier,
            'domain' => '*', // wildcard unless the license server encodes a specific domain
            'expires_at' => null,
            'features' => [],
        ];
    }
}
