<?php

declare(strict_types=1);

namespace QuantumAI\Core;

/**
 * Append-only audit log (SRS §8 / Enterprise requirements §AUDIT SYSTEM).
 * Only INSERT is exposed — no update/delete methods exist on this class.
 * The audit_logs table has no UPDATE or DELETE grants for the application
 * DB user in production (enforced at the MySQL permission level, not just
 * here in PHP). This class is intentionally database-direct rather than
 * going through a repository, because the audit log must not be gated
 * behind tenant isolation — Super Admin views logs across all tenants,
 * and security events must be recorded even when tenant resolution fails.
 */
final class AuditLogger
{
    public function __construct(
        private readonly \PDO $db,
    ) {
    }

    /**
     * @param array<string, mixed> $context Any structured data relevant to the event.
     */
    public function log(
        string $event,
        ?int $userId = null,
        ?int $companyId = null,
        array $context = [],
        ?string $ipAddress = null,
    ): void {
        $stmt = $this->db->prepare(
            'INSERT INTO audit_logs (event, user_id, company_id, context_json, ip_address, created_at)
             VALUES (:event, :user_id, :company_id, :context_json, :ip_address, :created_at)',
        );

        $stmt->execute([
            'event' => $event,
            'user_id' => $userId,
            'company_id' => $companyId,
            'context_json' => json_encode($context, JSON_THROW_ON_ERROR),
            'ip_address' => $ipAddress,
            'created_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
        ]);
    }

    public function loginSuccess(int $userId, ?int $companyId, string $ip): void
    {
        $this->log('auth.login_success', $userId, $companyId, [], $ip);
    }

    public function loginFailure(string $email, ?int $companyId, string $ip): void
    {
        $this->log('auth.login_failure', null, $companyId, ['email_attempted' => $email], $ip);
    }

    public function logout(int $userId, ?int $companyId, string $ip): void
    {
        $this->log('auth.logout', $userId, $companyId, [], $ip);
    }

    public function twoFactorEnabled(int $userId, ?int $companyId): void
    {
        $this->log('auth.2fa_enabled', $userId, $companyId);
    }

    public function passwordReset(int $userId, ?int $companyId, string $ip): void
    {
        $this->log('auth.password_reset', $userId, $companyId, [], $ip);
    }

    public function companyCreated(int $companyId, int $superAdminId): void
    {
        $this->log('company.created', $superAdminId, $companyId);
    }

    public function companySuspended(int $companyId, int $superAdminId): void
    {
        $this->log('company.suspended', $superAdminId, $companyId);
    }

    public function companyActivated(int $companyId, int $superAdminId): void
    {
        $this->log('company.activated', $superAdminId, $companyId);
    }

    public function settingsChanged(int $userId, int $companyId, string $settingGroup, array $changes): void
    {
        $this->log('settings.changed', $userId, $companyId, [
            'group' => $settingGroup,
            'fields' => array_keys($changes),
        ]);
    }
}
