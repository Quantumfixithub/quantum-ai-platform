<?php

declare(strict_types=1);

namespace QuantumAI\Auth;

use QuantumAI\Core\Database\PlatformRepository;

/**
 * Super Admin accounts live in their own table, separate from tenant
 * users — this ensures a misconfigured tenant context can never
 * accidentally grant or restrict super admin access.
 */
final class SuperAdminRepository extends PlatformRepository
{
    protected function table(): string
    {
        return 'super_admins';
    }

    public function findByEmail(string $email): ?array
    {
        return $this->findOneBy('email', $email);
    }

    public function create(string $email, string $passwordHash): int
    {
        return (int) $this->insert([
            'email' => $email,
            'password_hash' => $passwordHash,
            'two_factor_enabled' => 0,
            'two_factor_secret' => null,
            'created_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
        ]);
    }

    public function updatePasswordHash(int $id, string $newHash): void
    {
        $this->update($id, ['password_hash' => $newHash]);
    }

    public function enableTwoFactor(int $id, string $encryptedSecret): void
    {
        $this->update($id, ['two_factor_enabled' => 1, 'two_factor_secret' => $encryptedSecret]);
    }
}
