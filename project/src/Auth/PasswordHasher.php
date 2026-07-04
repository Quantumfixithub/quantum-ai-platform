<?php

declare(strict_types=1);

namespace QuantumAI\Auth;

/**
 * Thin wrapper around PHP's native password_hash/verify (bcrypt by
 * default; PASSWORD_DEFAULT tracks PHP's recommended algorithm over
 * time without this class needing to change). Exists as its own class
 * rather than calling password_hash() inline everywhere so there is
 * exactly one place to upgrade the algorithm/cost, and one place
 * needsRehash() is checked on login (rehashing transparently when PHP's
 * default cost factor increases in a future version).
 */
final class PasswordHasher
{
    public function hash(string $plainPassword): string
    {
        return password_hash($plainPassword, PASSWORD_DEFAULT);
    }

    public function verify(string $plainPassword, string $hash): bool
    {
        return password_verify($plainPassword, $hash);
    }

    public function needsRehash(string $hash): bool
    {
        return password_needs_rehash($hash, PASSWORD_DEFAULT);
    }
}
