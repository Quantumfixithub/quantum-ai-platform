<?php

declare(strict_types=1);

namespace QuantumAI\Auth;

/**
 * Route guard. The application's front controller calls the appropriate
 * static factory method for the route being accessed:
 *   - requireSuperAdmin()  for the /super-admin/* routes
 *   - requireCompanyAdmin() for company /admin/* routes that only
 *     company_admin may access (e.g. settings, billing, user management)
 *   - requireAuthenticated() for any logged-in user of a company
 *   - requirePermission()   for staff-restricted actions within a company
 *
 * On failure, redirects to the appropriate login page rather than
 * throwing, so the controller never has to catch auth failures for
 * web routes. (Public API routes use a separate ApiAuthMiddleware that
 * returns 401 JSON, built in the Public API phase.)
 */
final class AuthMiddleware
{
    /**
     * @param array<string, mixed> $session
     * @throws \RuntimeException if the session structure is unexpected
     */
    public static function requireSuperAdmin(array $session): AuthenticatedUser
    {
        $user = self::userFromSession($session);

        if ($user === null || $user->role !== Role::SuperAdmin) {
            self::redirectToLogin('/super-admin/login');
        }

        return $user;
    }

    /**
     * @param array<string, mixed> $session
     */
    public static function requireCompanyAdmin(array $session): AuthenticatedUser
    {
        $user = self::userFromSession($session);

        if ($user === null || $user->role !== Role::CompanyAdmin) {
            self::redirectToLogin('/login');
        }

        return $user;
    }

    /**
     * @param array<string, mixed> $session
     */
    public static function requireAuthenticated(array $session): AuthenticatedUser
    {
        $user = self::userFromSession($session);

        if ($user === null) {
            self::redirectToLogin('/login');
        }

        return $user;
    }

    /**
     * @param array<string, mixed> $session
     */
    public static function requirePermission(array $session, string $permission): AuthenticatedUser
    {
        $user = self::requireAuthenticated($session);

        if (!$user->hasPermission($permission)) {
            http_response_code(403);
            // In the full MVC phase, this renders a "403 Forbidden" view instead.
            exit('403 Forbidden: you do not have the required permission.');
        }

        return $user;
    }

    /**
     * Writes the authenticated user into the session after a successful
     * login. Called by the login controller after AuthService returns.
     *
     * @param array<string, mixed> $session
     */
    public static function writeSession(array &$session, AuthenticatedUser $user): void
    {
        $session['auth_user_id'] = $user->id;
        $session['auth_user_role'] = $user->role->value;
        $session['auth_user_company_id'] = $user->companyId;
        $session['auth_user_email'] = $user->email;
        $session['auth_user_permissions'] = $user->permissions;
        $session['auth_user_2fa_enabled'] = $user->twoFactorEnabled;
    }

    public static function clearSession(array &$session): void
    {
        unset(
            $session['auth_user_id'],
            $session['auth_user_role'],
            $session['auth_user_company_id'],
            $session['auth_user_email'],
            $session['auth_user_permissions'],
            $session['auth_user_2fa_enabled'],
        );
    }

    /**
     * @param array<string, mixed> $session
     */
    private static function userFromSession(array $session): ?AuthenticatedUser
    {
        if (!isset($session['auth_user_id'], $session['auth_user_role'])) {
            return null;
        }

        try {
            $role = Role::from((string) $session['auth_user_role']);
        } catch (\ValueError) {
            return null;
        }

        $permissions = $session['auth_user_permissions'] ?? [];

        return new AuthenticatedUser(
            id: (int) $session['auth_user_id'],
            companyId: isset($session['auth_user_company_id']) ? (int) $session['auth_user_company_id'] : null,
            email: (string) ($session['auth_user_email'] ?? ''),
            role: $role,
            permissions: is_array($permissions) ? $permissions : [],
            twoFactorEnabled: (bool) ($session['auth_user_2fa_enabled'] ?? false),
        );
    }

    private static function redirectToLogin(string $path): never
    {
        header('Location: ' . $path);
        exit;
    }
}
