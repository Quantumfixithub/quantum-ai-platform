<?php

declare(strict_types=1);

namespace QuantumAI\Auth\Exceptions;

/**
 * Thrown by AuthService::login() when credentials are correct but the
 * account has 2FA enabled and no valid TOTP code was supplied yet. The
 * caller (controller) catches this specifically to render the "enter
 * your 2FA code" screen rather than treating it as a failed login.
 */
final class TwoFactorRequiredException extends \RuntimeException
{
    public function __construct(public readonly int $userId)
    {
        parent::__construct('Two-factor authentication code required.');
    }
}
