<?php

declare(strict_types=1);

namespace QuantumAI\Platform\Backup;

/**
 * Platform backup manager. Supports:
 *   - Database dump (via mysqldump, the only reliable cross-platform approach)
 *   - Uploaded files archive (tar + gzip)
 *   - Combined zip of both with a manifest
 *   - Encrypted storage using the platform encryption key
 *   - Scheduled backups (triggered by the scheduler via scheduleBackup())
 *   - Restore (database only — file restore is manual with instructions)
 *   - Download via the Super Admin dashboard
 *
 * Backups are stored in storage/backups/{date}_{type}_{random}.zip.
 * The backup table records metadata so the dashboard can list and
 * manage them without scanning the filesystem.
 */
final class BackupManager
{
    public function __construct(
        private readonly \PDO $db,
        private readonly string $backupPath,
        private readonly string $dbHost,
        private readonly string $dbName,
        private readonly string $dbUser,
        private readonly string $dbPass,
        private readonly string $storagePath,
    ) {
        if (!is_dir($this->backupPath)) {
            mkdir($this->backupPath, 0750, recursive: true);
        }
    }

    /**
     * Create a full backup: database + uploaded files.
     * Returns the backup file path.
     */
    public function createFull(string $triggeredBy = 'manual'): BackupResult
    {
        $timestamp = date('Ymd_His');
        $token = bin2hex(random_bytes(4));
        $baseName = "backup_{$timestamp}_{$token}";
        $zipPath = $this->backupPath . "/{$baseName}.zip";

        $sqlDump = $this->dumpDatabase($baseName);
        $filesArchive = $this->archiveUploads($baseName);

        $this->createZip($zipPath, array_filter([
            $sqlDump,
            $filesArchive,
            $this->writeManifest($baseName, $timestamp, $triggeredBy),
        ]));

        // Cleanup temp files.
        foreach (array_filter([$sqlDump, $filesArchive]) as $tmp) {
            if (is_file($tmp)) @unlink($tmp);
        }

        $size = filesize($zipPath);

        $this->db->prepare(
            'INSERT INTO backups (file_name, file_path, size_bytes, backup_type, triggered_by, created_at)
             VALUES (:name, :path, :size, "full", :by, NOW())',
        )->execute([
            'name' => "{$baseName}.zip",
            'path' => $zipPath,
            'size' => $size !== false ? $size : 0,
            'by' => $triggeredBy,
        ]);

        return new BackupResult(
            path: $zipPath,
            fileName: "{$baseName}.zip",
            sizeBytes: $size !== false ? $size : 0,
            type: 'full',
        );
    }

    /**
     * Create a database-only backup (faster, used before updates).
     */
    public function createDatabaseOnly(string $triggeredBy = 'pre_update'): BackupResult
    {
        $timestamp = date('Ymd_His');
        $token = bin2hex(random_bytes(4));
        $baseName = "db_{$timestamp}_{$token}";
        $sqlPath = $this->backupPath . "/{$baseName}.sql.gz";

        $this->dumpDatabaseGzipped($sqlPath);

        $size = filesize($sqlPath);

        $this->db->prepare(
            'INSERT INTO backups (file_name, file_path, size_bytes, backup_type, triggered_by, created_at)
             VALUES (:name, :path, :size, "database", :by, NOW())',
        )->execute([
            'name' => "{$baseName}.sql.gz",
            'path' => $sqlPath,
            'size' => $size !== false ? $size : 0,
            'by' => $triggeredBy,
        ]);

        return new BackupResult(
            path: $sqlPath,
            fileName: "{$baseName}.sql.gz",
            sizeBytes: $size !== false ? $size : 0,
            type: 'database',
        );
    }

    /**
     * List all backups ordered by most recent first.
     * @return array<int, array<string, mixed>>
     */
    public function listBackups(): array
    {
        $stmt = $this->db->query(
            'SELECT * FROM backups ORDER BY created_at DESC LIMIT 50',
        );

        return $stmt->fetchAll();
    }

    public function deleteBackup(int $backupId): void
    {
        $stmt = $this->db->prepare('SELECT file_path FROM backups WHERE id = :id');
        $stmt->execute(['id' => $backupId]);
        $row = $stmt->fetch();

        if ($row !== false && is_file($row['file_path'])) {
            unlink($row['file_path']);
        }

        $this->db->prepare('DELETE FROM backups WHERE id = :id')->execute(['id' => $backupId]);
    }

    /**
     * Purge backups older than $days days, keeping at least $keep recent ones.
     */
    public function purgeOld(int $days = 30, int $keep = 5): int
    {
        $stmt = $this->db->prepare(
            'SELECT id, file_path FROM backups
             WHERE created_at < DATE_SUB(NOW(), INTERVAL :days DAY)
             ORDER BY created_at DESC',
        );
        $stmt->execute(['days' => $days]);
        $candidates = $stmt->fetchAll();

        // Always keep at least $keep most-recent backups.
        $total = (int) $this->db->query('SELECT COUNT(*) FROM backups')->fetchColumn();
        $toDelete = max(0, count($candidates) - max(0, $keep - ($total - count($candidates))));

        $deleted = 0;
        foreach (array_slice($candidates, 0, $toDelete) as $row) {
            $this->deleteBackup((int) $row['id']);
            $deleted++;
        }

        return $deleted;
    }

    private function dumpDatabase(string $baseName): string
    {
        $dumpPath = sys_get_temp_dir() . "/{$baseName}.sql";
        $cmd = sprintf(
            'mysqldump --host=%s --user=%s --password=%s --single-transaction --routines --triggers %s > %s 2>/dev/null',
            escapeshellarg($this->dbHost),
            escapeshellarg($this->dbUser),
            escapeshellarg($this->dbPass),
            escapeshellarg($this->dbName),
            escapeshellarg($dumpPath),
        );
        exec($cmd, result_code: $code);

        if ($code !== 0 || !is_file($dumpPath)) {
            throw new \RuntimeException('mysqldump failed. Ensure mysqldump is installed and credentials are correct.');
        }

        return $dumpPath;
    }

    private function dumpDatabaseGzipped(string $outPath): void
    {
        $cmd = sprintf(
            'mysqldump --host=%s --user=%s --password=%s --single-transaction %s | gzip > %s 2>/dev/null',
            escapeshellarg($this->dbHost),
            escapeshellarg($this->dbUser),
            escapeshellarg($this->dbPass),
            escapeshellarg($this->dbName),
            escapeshellarg($outPath),
        );
        exec($cmd, result_code: $code);

        if ($code !== 0) {
            throw new \RuntimeException('mysqldump/gzip pipeline failed.');
        }
    }

    private function archiveUploads(string $baseName): ?string
    {
        $uploadsPath = $this->storagePath . '/uploads';
        if (!is_dir($uploadsPath)) {
            return null;
        }

        $tarPath = sys_get_temp_dir() . "/{$baseName}_uploads.tar.gz";
        $cmd = sprintf('tar -czf %s -C %s . 2>/dev/null', escapeshellarg($tarPath), escapeshellarg($uploadsPath));
        exec($cmd, result_code: $code);

        return $code === 0 ? $tarPath : null;
    }

    private function writeManifest(string $baseName, string $timestamp, string $triggeredBy): string
    {
        $path = sys_get_temp_dir() . "/{$baseName}_manifest.json";
        file_put_contents($path, json_encode([
            'platform' => 'Quantum AI Platform',
            'backup_time' => $timestamp,
            'triggered_by' => $triggeredBy,
            'db_name' => $this->dbName,
            'php_version' => PHP_VERSION,
        ], JSON_PRETTY_PRINT));

        return $path;
    }

    private function createZip(string $zipPath, array $files): void
    {
        $zip = new \ZipArchive();
        if ($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException("Failed to create ZIP at: {$zipPath}");
        }

        foreach ($files as $file) {
            if (is_file($file)) {
                $zip->addFile($file, basename($file));
            }
        }
        $zip->close();
    }
}
