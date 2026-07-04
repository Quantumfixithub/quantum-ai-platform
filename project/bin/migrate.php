#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Database Migration Runner (CLI)
 *
 * Applies any pending .sql files from database/migrations in order.
 * Idempotent — safe to run on every deploy and every container start,
 * since applied migrations are tracked in the `migrations` table and
 * skipped on subsequent runs.
 *
 * Usage:
 *   php bin/migrate.php              Run all pending migrations
 *   php bin/migrate.php --status     List applied / pending migrations, apply nothing
 *
 * On Render this is invoked automatically:
 *   - as the web service's preDeployCommand (paid plans), or
 *   - at container boot via docker/start-web.sh (all plans, including Free)
 * before the web server starts serving traffic.
 */

chdir(dirname(__DIR__));
require dirname(__DIR__) . '/bootstrap.php';

$statusOnly = in_array('--status', $argv, true);

echo '[Migrate] Connecting to database ' . (getenv('DB_HOST') ?: '127.0.0.1') . ':' . (getenv('DB_PORT') ?: '3306') . ' ...' . PHP_EOL;

try {
    $pdo = createPdo();
} catch (\Throwable $e) {
    fwrite(STDERR, '[Migrate] Database connection failed: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}

$migrationsPath = BASE_PATH . '/database/migrations';
$runner = new \QuantumAI\Platform\Install\MigrationRunner($pdo, $migrationsPath);

if ($statusOnly) {
    $applied = $runner->appliedMigrations();
    $pending = $runner->pendingMigrations();

    echo '[Migrate] Applied (' . count($applied) . '):' . PHP_EOL;
    foreach ($applied as $name) {
        echo "  - {$name}" . PHP_EOL;
    }

    echo '[Migrate] Pending (' . count($pending) . '):' . PHP_EOL;
    foreach ($pending as $name) {
        echo "  - {$name}" . PHP_EOL;
    }

    exit(0);
}

try {
    $applied = $runner->runPending();
} catch (\Throwable $e) {
    fwrite(STDERR, '[Migrate] Migration failed: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}

echo "[Migrate] Done — {$applied} migration(s) applied." . PHP_EOL;

// Mark the platform as installed once the schema exists, so the
// application's InstallationGuard never routes production traffic to the
// install wizard. Belt-and-braces alongside the INSTALLED env var.
$lockFile = STORAGE_PATH . '/install.lock';
if (!is_dir(STORAGE_PATH)) {
    @mkdir(STORAGE_PATH, 0775, true);
}
if (!file_exists($lockFile) && is_dir(STORAGE_PATH) && is_writable(STORAGE_PATH)) {
    @file_put_contents($lockFile, 'Installed: ' . date(DATE_ATOM) . PHP_EOL);
}

exit(0);
