<?php

declare(strict_types=1);

namespace QuantumAI\Core\Database;

/**
 * Base for tables that intentionally span all tenants (companies,
 * super_admins, the ai_providers catalog, modules). Kept as a distinct,
 * smaller class from AbstractRepository on purpose: a repository class
 * extending THIS one is a visible, reviewable signal that "this table
 * has no tenant_id and cross-tenant access here is deliberate" — rather
 * than a constructor flag on a shared class that someone could
 * misconfigure and accidentally expose cross-tenant data.
 *
 * Only Super Admin-facing services may depend on repositories built on
 * this class. Company Admin / staff-facing services depend on
 * AbstractRepository-based repositories exclusively.
 */
abstract class PlatformRepository
{
    abstract protected function table(): string;

    public function __construct(
        protected readonly \PDO $db,
    ) {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(int|string $id, string $idColumn = 'id'): ?array
    {
        $stmt = $this->db->prepare("SELECT * FROM {$this->table()} WHERE {$idColumn} = :id LIMIT 1");
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findOneBy(string $column, mixed $value): ?array
    {
        $stmt = $this->db->prepare("SELECT * FROM {$this->table()} WHERE {$column} = :value LIMIT 1");
        $stmt->execute(['value' => $value]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function all(): array
    {
        $stmt = $this->db->query("SELECT * FROM {$this->table()}");

        return $stmt->fetchAll();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function insert(array $data): int|string
    {
        $columns = array_keys($data);
        $placeholders = array_map(static fn (string $c) => ':' . $c, $columns);

        $sql = sprintf(
            'INSERT INTO %s (%s) VALUES (%s)',
            $this->table(),
            implode(', ', $columns),
            implode(', ', $placeholders),
        );

        $stmt = $this->db->prepare($sql);
        $stmt->execute($data);

        return $this->db->lastInsertId();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function update(int|string $id, array $data, string $idColumn = 'id'): int
    {
        $assignments = implode(', ', array_map(static fn (string $c) => "{$c} = :set_{$c}", array_keys($data)));
        $params = [];
        foreach ($data as $key => $value) {
            $params['set_' . $key] = $value;
        }
        $params['id'] = $id;

        $stmt = $this->db->prepare("UPDATE {$this->table()} SET {$assignments} WHERE {$idColumn} = :id");
        $stmt->execute($params);

        return $stmt->rowCount();
    }
}
