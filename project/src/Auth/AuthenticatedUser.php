<?php

declare(strict_types=1);

namespace QuantumAI\Auth;

/**
 * What AuthService hands back on successful login / session resolution.
 * Note companyId is nullable — a Super Admin is not a member of any
 * tenant, which is precisely why TenantContext::none() exists for
 * platform-level operations.
 *
 * @param array<int, string> $permissions
 */
final class AuthenticatedUser
{
    public function __construct(
        public readonly int $id,
        public readonly ?int $companyId,
        public readonly string $email,
        public readonly Role $role,
        public readonly array $permissions,
        public readonly bool $twoFactorEnabled,
    ) {
    }

    public function hasPermission(string $permission): bool
    {
        // Company Admins implicitly have all permissions within their
        // own tenant; only Staff are restricted to their explicit list.
        if ($this->role === Role::CompanyAdmin || $this->role === Role::SuperAdmin) {
            return true;
        }

        return in_array($permission, $this->permissions, true);
    }
}
