<?php

declare(strict_types=1);

namespace QuantumAI\Platform\Module;

/**
 * Module registry and lifecycle manager.
 *
 * Every feature of the platform is a "module" — a self-contained unit
 * with its own routes, migrations, service classes, and dashboard pages.
 * The core application only knows about modules through this registry.
 *
 * A module manifest (module.json) defines:
 *   {
 *     "name": "crm",
 *     "display_name": "CRM",
 *     "version": "1.0.0",
 *     "requires": ["core"],
 *     "provides": ["customers", "leads"]
 *   }
 *
 * Third-party developers create new modules by dropping a directory
 * under modules/ with a module.json and a Module.php bootstrap class.
 * They never touch the core codebase.
 */
final class ModuleRegistry
{
    /** @var array<string, ModuleManifest> name => manifest */
    private array $loaded = [];

    public function __construct(
        private readonly \PDO $db,
        private readonly string $modulesPath,
    ) {
    }

    /**
     * Discover all modules from the filesystem and cross-reference with
     * the database to get their enabled/disabled state.
     *
     * @return array<string, ModuleManifest>
     */
    public function discoverAll(): array
    {
        if ($this->loaded !== []) {
            return $this->loaded;
        }

        $dbRows = $this->loadDbState();
        $dirs = glob($this->modulesPath . '/*/module.json') ?: [];

        foreach ($dirs as $manifestFile) {
            $raw = file_get_contents($manifestFile);
            if ($raw === false) continue;

            $data = json_decode($raw, true);
            if (!is_array($data) || empty($data['name'])) continue;

            $name = (string) $data['name'];
            $dbState = $dbRows[$name] ?? [];

            $this->loaded[$name] = new ModuleManifest(
                name: $name,
                displayName: (string) ($data['display_name'] ?? $name),
                version: (string) ($data['version'] ?? '1.0.0'),
                requires: (array) ($data['requires'] ?? []),
                provides: (array) ($data['provides'] ?? []),
                isEnabled: (bool) ($dbState['is_enabled'] ?? true),
                isInstalled: isset($dbState['installed_at']),
                installedAt: isset($dbState['installed_at'])
                    ? new \DateTimeImmutable((string) $dbState['installed_at'])
                    : null,
                manifestPath: $manifestFile,
            );
        }

        return $this->loaded;
    }

    public function enable(string $moduleName): void
    {
        $this->upsertState($moduleName, ['is_enabled' => 1]);
    }

    public function disable(string $moduleName): void
    {
        $this->upsertState($moduleName, ['is_enabled' => 0]);
    }

    public function install(string $moduleName): void
    {
        $this->upsertState($moduleName, [
            'is_enabled' => 1,
            'installed_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
        ]);
    }

    public function isEnabled(string $moduleName): bool
    {
        $modules = $this->discoverAll();

        return ($modules[$moduleName] ?? null)?->isEnabled ?? false;
    }

    /** @return array<string, array<string, mixed>> */
    private function loadDbState(): array
    {
        try {
            $stmt = $this->db->query('SELECT * FROM modules');
            $rows = [];
            foreach ($stmt->fetchAll() as $row) {
                $rows[(string) $row['name']] = $row;
            }

            return $rows;
        } catch (\PDOException) {
            return []; // modules table doesn't exist yet (pre-install)
        }
    }

    private function upsertState(string $name, array $fields): void
    {
        $set = implode(', ', array_map(static fn ($k) => "`{$k}` = :{$k}", array_keys($fields)));
        $this->db->prepare(
            "INSERT INTO modules (name, {$this->csvKeys($fields)}, updated_at)
             VALUES (:name, {$this->csvPlaceholders($fields)}, NOW())
             ON DUPLICATE KEY UPDATE {$set}, updated_at = NOW()",
        )->execute(array_merge(['name' => $name], $fields));
    }

    private function csvKeys(array $fields): string
    {
        return implode(', ', array_map(static fn ($k) => "`{$k}`", array_keys($fields)));
    }

    private function csvPlaceholders(array $fields): string
    {
        return implode(', ', array_map(static fn ($k) => ":{$k}", array_keys($fields)));
    }
}
