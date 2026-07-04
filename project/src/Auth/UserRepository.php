<?php

declare(strict_types=1);

namespace QuantumAI\Auth;

use QuantumAI\Core\Database\AbstractRepository;

/**
 * Tenant-scoped repository for company users (company_admin + staff).
 * Extends AbstractRepository, so every query is automatically scoped to
 * the injected TenantContext — there is no code path here that can
 * return another tenant's users. Super Admin accounts live in a
 * separate table (super_admins) accessed by SuperAdminRepository, which
 * extends PlatformRepository.
 */
final class UserRepository extends AbstractRepository
{
    protected function table(): string
    {
        return 'users';
    }

    protected function tenantColumn(): string
    {
        return 'company_id';
    }

    public function findByEmail(string $email): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM users WHERE email = :email AND company_id = :company_id AND deleted_at IS NULL LIMIT 1',
        );
        $stmt->execute(['email' => $email, 'company_id' => $this->tenant->companyId]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    public function findActiveById(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM users WHERE id = :id AND company_id = :company_id AND deleted_at IS NULL LIMIT 1',
        );
        $stmt->execute(['id' => $id, 'company_id' => $this->tenant->companyId]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    public function createUser(
        string $email,
        string $passwordHash,
        Role $role,
        array $permissions = [],
    ): int {
        return (int) $this->insert([
            'email' => $email,
            'password_hash' => $passwordHash,
            'role' => $role->value,
            'permissions' => json_encode($permissions, JSON_THROW_ON_ERROR),
            'two_factor_enabled' => 0,
            'two_factor_secret' => null,
            'is_active' => 1,
            'created_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
        ]);
    }

    public function updatePasswordHash(int $userId, string $newHash): void
    {
        $this->update($userId, ['password_hash' => $newHash]);
    }

    public function enableTwoFactor(int $userId, string $encryptedSecret): void
    {
        $this->update($userId, [
            'two_factor_enabled' => 1,
            'two_factor_secret' => $encryptedSecret,
        ]);
    }

    public function disableTwoFactor(int $userId): void
    {
        $this->update($userId, [
            'two_factor_enabled' => 0,
            'two_factor_secret' => null,
        ]);
    }

    public function softDelete(int $userId): void
    {
        $this->update($userId, ['deleted_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s')]);
    }
}
