<?php

declare(strict_types=1);

namespace QuantumAI\Platform\Update;

use QuantumAI\Platform\Backup\BackupManager;
use QuantumAI\Platform\Install\MigrationRunner;

/**
 * Platform update manager. Handles version tracking, pending migration
 * detection, and the pre-update backup sequence. Designed for the
 * Super Admin "Updates" dashboard panel.
 *
 * Update flow:
 *  1. checkForUpdates()     — read PLATFORM_VERSION vs stored DB version
 *  2. If update available: createPreUpdateBackup() then runUpdate()
 *  3. runUpdate() runs pending migrations + records new version
 *
 * Rollback: restore the pre-update backup. No automatic rollback is
 * provided because reversing data migrations safely is application-
 * specific and cannot be automated reliably.
 */
final class UpdateManager
{
    public function __construct(
        private readonly \PDO $db,
        private readonly MigrationRunner $migrations,
        private readonly BackupManager $backups,
    ) {
    }

    /**
     * @return array{current: string, installed: string, update_available: bool, pending_migrations: array}
     */
    public function checkForUpdates(): array
    {
        $current = PLATFORM_VERSION;
        $installed = $this->installedVersion();
        $pending = $this->migrations->pendingMigrations();

        return [
            'current' => $current,
            'installed' => $installed,
            'update_available' => version_compare($current, $installed, '>') || $pending !== [],
            'pending_migrations' => $pending,
        ];
    }

    /**
     * Run the full update sequence. Takes a pre-update backup first —
     * this is non-optional and the call will fail if the backup fails,
     * preventing an update against a database with no recovery point.
     *
     * @return array{backup: string, migrations_applied: int, version: string}
     */
    public function runUpdate(): array
    {
        // 1. Pre-update backup.
        $backup = $this->backups->createDatabaseOnly('pre_update');

        // 2. Run pending migrations.
        $applied = $this->migrations->runPending();

        // 3. Record the new version.
        $newVersion = PLATFORM_VERSION;
        $this->db->prepare(
            "INSERT INTO platform_settings (`key`, value, updated_at)
             VALUES ('platform_version', :v, NOW())
             ON DUPLICATE KEY UPDATE value = :v2, updated_at = NOW()",
        )->execute(['v' => $newVersion, 'v2' => $newVersion]);

        return [
            'backup' => $backup->fileName,
            'migrations_applied' => $applied,
            'version' => $newVersion,
        ];
    }

    public function installedVersion(): string
    {
        try {
            $stmt = $this->db->prepare(
                "SELECT value FROM platform_settings WHERE `key` = 'platform_version' LIMIT 1",
            );
            $stmt->execute();
            $row = $stmt->fetch();

            return $row !== false ? (string) $row['value'] : '0.0.0';
        } catch (\PDOException) {
            return '0.0.0';
        }
    }

    public function changelog(): array
    {
        $changelogPath = BASE_PATH . '/CHANGELOG.md';
        if (!is_file($changelogPath)) {
            return [];
        }

        $content = file_get_contents($changelogPath) ?: '';
        $entries = [];
        $current = null;

        foreach (explode("\n", $content) as $line) {
            if (preg_match('/^## \[?([0-9]+\.[0-9]+\.[0-9]+)\]?/', $line, $m)) {
                if ($current !== null) {
                    $entries[] = $current;
                }
                $current = ['version' => $m[1], 'notes' => []];
            } elseif ($current !== null && trim($line) !== '') {
                $current['notes'][] = trim($line);
            }
        }

        if ($current !== null) {
            $entries[] = $current;
        }

        return array_slice($entries, 0, 10); // latest 10 versions
    }
}
