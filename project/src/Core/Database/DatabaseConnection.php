<?php

declare(strict_types=1);

namespace QuantumAI\Core\Database;

/**
 * Thin wrapper around PDO. Not an ORM, not a query builder — the
 * platform deliberately avoids a heavy framework (per the tech stack
 * requirement), so this just centralizes connection setup (charset,
 * error mode, persistent-connection option) in one place rather than
 * scattering `new PDO(...)` calls through the codebase.
 */
final class DatabaseConnection
{
    private static ?\PDO $instance = null;

    public static function set(\PDO $pdo): void
    {
        self::$instance = $pdo;
    }

    public static function get(): \PDO
    {
        if (self::$instance === null) {
            throw new \RuntimeException(
                'No database connection configured. Call DatabaseConnection::set() during bootstrap '
                . '(this happens in the install wizard / app entry point, not inside business logic).',
            );
        }

        return self::$instance;
    }

    public static function make(string $dsn, string $username, string $password): \PDO
    {
        return new \PDO($dsn, $username, $password, [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
            \PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
}
