<?php

declare(strict_types=1);

namespace QuantumAI\Auth;

/**
 * SRS distinguishes Super Admin / Company Admin / Staff. Permissions
 * within "Staff" are intentionally NOT modeled as a fixed enum — that's
 * the `permissions` JSON column on `users`, configurable per-staff-member
 * from the dashboard (SRS: "Company Admin can edit ... Users"), so
 * adding a new permission later never requires a code change or a
 * migration to alter an enum.
 */
enum Role: string
{
    case SuperAdmin = 'super_admin';
    case CompanyAdmin = 'company_admin';
    case Staff = 'staff';

    public function isPlatformLevel(): bool
    {
        return $this === self::SuperAdmin;
    }
}
