<?php

declare(strict_types=1);

namespace QuantumAI\Platform\Install;

/**
 * Runs database migrations in filename-order and records which have been
 * applied so re-running is safe (idempotent). Used by both the install
 * wizard (first run) and the update manager (incremental runs).
 */
final class MigrationRunner
{
    public function __construct(
        private readonly \PDO $db,
        private readonly string $migrationsPath,
    ) {
    }

    /**
     * Run all pending migrations. Returns the count of newly-applied migrations.
     */
    public function runPending(): int
    {
        $this->ensureMigrationsTable();
        $applied = $this->appliedMigrations();
        $files = $this->migrationFiles();
        $count = 0;

        foreach ($files as $file) {
            $name = basename($file);
            if (in_array($name, $applied, true)) {
                continue;
            }

            $sql = file_get_contents($file);
            if ($sql === false || trim($sql) === '') {
                continue;
            }

            try {
                // Split on semicolons so multi-statement migration files work.
                //
                // Bug fix: this used to split the RAW file content on ';',
                // which breaks as soon as a `-- comment` line contains a
                // semicolon (several migrations have prose comments like
                // "...at runtime; no migration needed for them."). The
                // naive split turned the text after that semicolon into
                // its own "statement" and sent it to MySQL, causing a
                // syntax error and aborting the whole migration. Strip SQL
                // comments first so only real statements remain.
                foreach (array_filter(array_map('trim', explode(';', $this->stripComments($sql)))) as $statement) {
                    if ($statement !== '') {
                        $this->db->exec($statement);
                    }
                }

                $this->db->prepare(
                    'INSERT INTO migrations (name, applied_at) VALUES (:name, :at)',
                )->execute(['name' => $name, 'at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s')]);

                $count++;
            } catch (\PDOException $e) {
                throw new \RuntimeException(
                    "Migration {$name} failed: " . $e->getMessage(),
                    previous: $e,
                );
            }
        }

        return $count;
    }

    /** @return array<int, string> Applied migration names. */
    public function appliedMigrations(): array
    {
        $this->ensureMigrationsTable();
        $stmt = $this->db->query('SELECT name FROM migrations ORDER BY id ASC');

        return $stmt->fetchAll(\PDO::FETCH_COLUMN);
    }

    /** @return array<int, string> Sorted list of pending migration file names. */
    public function pendingMigrations(): array
    {
        $applied = $this->appliedMigrations();

        return array_values(array_filter(
            array_map('basename', $this->migrationFiles()),
            static fn (string $f) => !in_array($f, $applied, true),
        ));
    }

    /**
     * Removes `-- line comments` and `/* block comments *\/` from a SQL
     * file before it is split into statements, so a semicolon that
     * happens to appear inside a comment can't be mistaken for a
     * statement terminator. None of this project's migrations rely on
     * semicolons inside string literals, so a comment-aware split (rather
     * than a full SQL tokenizer) is sufficient here.
     */
    private function stripComments(string $sql): string
    {
        // Block comments: /* ... */ (non-greedy, DOTALL via 's' modifier).
        $sql = preg_replace('#/\*.*?\*/#s', '', $sql) ?? $sql;

        // Line comments: -- ... to end of line (MySQL requires a space or
        // control character after "--"; this covers the common case).
        $sql = preg_replace('/--.*$/m', '', $sql) ?? $sql;

        return $sql;
    }

    private function migrationFiles(): array
    {
        $files = glob($this->migrationsPath . '/*.sql') ?: [];
        sort($files); // lexicographic = date-prefixed order

        return $files;
    }

    private function ensureMigrationsTable(): void
    {
        // MySQL 8 (production/Render) uses AUTO_INCREMENT; SQLite (unit tests)
        // uses AUTOINCREMENT. The previous single hardcoded statement used the
        // SQLite spelling only, which is a syntax error against MySQL and
        // would fail the very first migration run in production. Detect the
        // active driver and use the correct dialect for each.
        $driver = $this->db->getAttribute(\PDO::ATTR_DRIVER_NAME);

        $sql = $driver === 'sqlite'
            ? 'CREATE TABLE IF NOT EXISTS migrations (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name VARCHAR(255) NOT NULL UNIQUE,
                applied_at TEXT NOT NULL
            )'
            : 'CREATE TABLE IF NOT EXISTS migrations (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(255) NOT NULL UNIQUE,
                applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';

        $this->db->exec($sql);
    }
}
