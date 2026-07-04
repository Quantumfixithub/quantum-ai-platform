<?php

declare(strict_types=1);

namespace QuantumAI\Auth;

use QuantumAI\Auth\Exceptions\AccountSuspendedException;
use QuantumAI\Auth\Exceptions\InvalidCredentialsException;
use QuantumAI\Auth\Exceptions\TwoFactorRequiredException;
use QuantumAI\Core\EncryptionService;
use QuantumAI\Tenancy\CompanyStatus;

/**
 * Orchestrates all login flows:
 *  - Company Admin / Staff: loginAsCompanyUser()
 *  - Super Admin: loginAsSuperAdmin()
 *  - 2FA second step (shared for both): verifyTwoFactor()
 *  - Password reset token generation and consumption
 *  - 2FA setup and teardown
 *
 * This class never touches $_SESSION directly — it returns an
 * AuthenticatedUser (or throws) and leaves session management to the
 * controller layer so AuthService stays testable without a real HTTP
 * context. The controller pattern is: call loginAs*, catch
 * TwoFactorRequiredException and redirect to the 2FA screen, or on
 * success write the user id + role + company_id into $_SESSION.
 */
final class AuthService
{
    public function __construct(
        private readonly UserRepository $userRepo,
        private readonly SuperAdminRepository $superAdminRepo,
        private readonly PasswordHasher $hasher,
        private readonly TotpService $totp,
        private readonly EncryptionService $encryption,
    ) {
    }

    /**
     * First-step login for company users (company_admin + staff).
     *
     * @throws InvalidCredentialsException
     * @throws AccountSuspendedException
     * @throws TwoFactorRequiredException carries userId so the 2FA
     *   screen can store it in session for the second step
     */
    public function loginAsCompanyUser(string $email, string $password): AuthenticatedUser
    {
        $row = $this->userRepo->findByEmail($email);

        if ($row === null || !$this->hasher->verify($password, (string) $row['password_hash'])) {
            throw new InvalidCredentialsException();
        }

        if (!(bool) $row['is_active']) {
            throw new AccountSuspendedException();
        }

        // Rehash transparently if PHP's recommended cost factor has
        // increased since this password was last set/changed (SRS §8 security).
        if ($this->hasher->needsRehash((string) $row['password_hash'])) {
            $this->userRepo->updatePasswordHash((int) $row['id'], $this->hasher->hash($password));
        }

        if ((bool) $row['two_factor_enabled']) {
            throw new TwoFactorRequiredException((int) $row['id']);
        }

        return $this->buildCompanyUser($row);
    }

    /**
     * First-step login for Super Admin accounts.
     *
     * @throws InvalidCredentialsException
     * @throws TwoFactorRequiredException
     */
    public function loginAsSuperAdmin(string $email, string $password): AuthenticatedUser
    {
        $row = $this->superAdminRepo->findByEmail($email);

        if ($row === null || !$this->hasher->verify($password, (string) $row['password_hash'])) {
            throw new InvalidCredentialsException();
        }

        if ($this->hasher->needsRehash((string) $row['password_hash'])) {
            $this->superAdminRepo->updatePasswordHash((int) $row['id'], $this->hasher->hash($password));
        }

        if ((bool) $row['two_factor_enabled']) {
            throw new TwoFactorRequiredException((int) $row['id']);
        }

        return new AuthenticatedUser(
            id: (int) $row['id'],
            companyId: null,
            email: (string) $row['email'],
            role: Role::SuperAdmin,
            permissions: [],
            twoFactorEnabled: true,
        );
    }

    /**
     * Second-step: verify a TOTP code after TwoFactorRequiredException
     * was caught. The $userId comes from session (set after the first
     * step succeeded at the password level) so it cannot be spoofed by
     * the request body.
     *
     * @throws InvalidCredentialsException if the code is wrong
     */
    public function verifyTwoFactor(int $userId, string $code, Role $role): AuthenticatedUser
    {
        if ($role === Role::SuperAdmin) {
            $row = $this->superAdminRepo->find($userId);
        } else {
            $row = $this->userRepo->findActiveById($userId);
        }

        if ($row === null) {
            throw new InvalidCredentialsException();
        }

        $encryptedSecret = (string) ($row['two_factor_secret'] ?? '');
        if ($encryptedSecret === '') {
            throw new InvalidCredentialsException();
        }

        $secret = $this->encryption->decrypt($encryptedSecret);

        if (!$this->totp->verifyCode($secret, $code)) {
            throw new InvalidCredentialsException();
        }

        if ($role === Role::SuperAdmin) {
            return new AuthenticatedUser(
                id: (int) $row['id'],
                companyId: null,
                email: (string) $row['email'],
                role: Role::SuperAdmin,
                permissions: [],
                twoFactorEnabled: true,
            );
        }

        return $this->buildCompanyUser($row);
    }

    /**
     * Initiates 2FA setup: generates a secret, returns the provisioning
     * URI (for QR code) and the plaintext secret (for manual entry).
     * The secret is NOT stored yet — only stored after the user
     * successfully verifies a code in confirmTwoFactorSetup().
     *
     * @return array{secret: string, otpauth_uri: string}
     */
    public function beginTwoFactorSetup(string $accountEmail): array
    {
        $secret = $this->totp->generateSecret();

        return [
            'secret' => $secret,
            'otpauth_uri' => $this->totp->buildOtpAuthUri($secret, $accountEmail),
        ];
    }

    /**
     * Confirms setup by verifying the first code from the authenticator
     * app, then encrypts and stores the secret.
     *
     * @throws InvalidCredentialsException if the code doesn't match
     */
    public function confirmTwoFactorSetup(int $userId, Role $role, string $secret, string $code): void
    {
        if (!$this->totp->verifyCode($secret, $code)) {
            throw new InvalidCredentialsException();
        }

        $encrypted = $this->encryption->encrypt($secret);

        if ($role === Role::SuperAdmin) {
            $this->superAdminRepo->enableTwoFactor($userId, $encrypted);
        } else {
            $this->userRepo->enableTwoFactor($userId, $encrypted);
        }
    }

    /**
     * Generates a secure time-limited password reset token and stores
     * its hash in the database. Returns the plaintext token to be sent
     * to the user's email (the email-sending itself is the caller's
     * responsibility, since this service doesn't know about mailers).
     */
    public function generatePasswordResetToken(int $userId): string
    {
        $token = bin2hex(random_bytes(32)); // 64-char hex, 256-bit entropy
        $hash = hash('sha256', $token);
        $expiresAt = (new \DateTimeImmutable('+1 hour'))->format('Y-m-d H:i:s');

        // Store hash only (never plaintext) — same philosophy as API keys.
        $this->userRepo->update($userId, [
            'password_reset_token_hash' => $hash,
            'password_reset_expires_at' => $expiresAt,
        ]);

        return $token;
    }

    /**
     * Consumes a password reset token: verifies it, clears it, and
     * sets the new password.
     *
     * @throws InvalidCredentialsException if token is unknown or expired
     */
    public function consumePasswordResetToken(int $userId, string $token, string $newPassword): void
    {
        $row = $this->userRepo->findActiveById($userId);

        if ($row === null
            || ($row['password_reset_token_hash'] ?? '') === ''
            || !hash_equals((string) $row['password_reset_token_hash'], hash('sha256', $token))
            || strtotime((string) ($row['password_reset_expires_at'] ?? '0')) < time()
        ) {
            throw new InvalidCredentialsException();
        }

        $this->userRepo->update($userId, [
            'password_hash' => $this->hasher->hash($newPassword),
            'password_reset_token_hash' => null,
            'password_reset_expires_at' => null,
        ]);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function buildCompanyUser(array $row): AuthenticatedUser
    {
        $permissionsRaw = $row['permissions'] ?? '[]';
        $permissions = json_decode((string) $permissionsRaw, true) ?? [];

        return new AuthenticatedUser(
            id: (int) $row['id'],
            companyId: (int) $row['company_id'],
            email: (string) $row['email'],
            role: Role::from((string) $row['role']),
            permissions: is_array($permissions) ? $permissions : [],
            twoFactorEnabled: (bool) $row['two_factor_enabled'],
        );
    }
}
