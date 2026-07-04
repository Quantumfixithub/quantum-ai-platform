<?php

declare(strict_types=1);

/**
 * Application Bootstrap
 *
 * This is the single wiring point: loads .env, creates the PDO
 * connection, builds service instances, and makes them available
 * to the front controller and CLI scripts.
 *
 * Not a DI container framework — just plain PHP with explicit wiring.
 * This satisfies the "avoid large frameworks" requirement while still
 * keeping all dependency construction in one auditable place.
 */

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/src/Core/polyfills.php';

// ── Constants ────────────────────────────────────────────────────────────

define('BASE_PATH', __DIR__);
define('PLATFORM_VERSION', '1.0.0');
define('STORAGE_PATH', __DIR__ . '/storage');

// ── Environment ──────────────────────────────────────────────────────────

$envFile = __DIR__ . '/.env';
if (is_file($envFile)) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    foreach ($lines as $line) {
        if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) continue;
        [$k, $v] = explode('=', $line, 2);
        $v = trim($v, " \t\n\r\0\x0B\"'");
        putenv(trim($k) . '=' . $v);
        $_ENV[trim($k)] = $v;
    }
}

// ── Install Guard ────────────────────────────────────────────────────────

$installGuard = new \QuantumAI\Platform\Install\InstallationGuard(__DIR__ . '/storage/install.lock');

// ── Database ─────────────────────────────────────────────────────────────

function createPdo(): \PDO
{
    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        getenv('DB_HOST') ?: '127.0.0.1',
        getenv('DB_PORT') ?: '3306',
        getenv('DB_NAME') ?: 'quantum_ai',
    );

    return \QuantumAI\Core\Database\DatabaseConnection::make(
        $dsn,
        getenv('DB_USER') ?: '',
        getenv('DB_PASS') ?: '',
    );
}

// ── Core Services ────────────────────────────────────────────────────────

function buildServices(\PDO $pdo): array
{
    $encryption = new \QuantumAI\Core\EncryptionService(getenv('APP_ENCRYPTION_KEY') ?: \QuantumAI\Core\EncryptionService::generateKey());
    $audit = new \QuantumAI\Core\AuditLogger($pdo);

    return compact('encryption', 'audit', 'pdo');
}

// ── Return Services ──────────────────────────────────────────────────────

// For entry points that need services: $services = require 'bootstrap.php';
// For the install wizard: only $installGuard is needed before DB exists.
return compact('installGuard');
