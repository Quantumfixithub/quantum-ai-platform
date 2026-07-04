<?php

declare(strict_types=1);

namespace QuantumAI\Core\Database;

use QuantumAI\Tenancy\TenantContext;

/**
 * Base repository every tenant-scoped repository MUST extend. This is
 * where the SRS §4 isolation guarantee is actually enforced: every
 * find/all/insert/update/delete automatically scopes by tenant_id, and
 * — critically — the tenant_id used is ALWAYS the one from the injected
 * TenantContext, never a value the caller passes in $criteria or $data.
 * A repository instance is constructed for exactly one tenant; there is
 * no method on this class that can read or write another tenant's rows.
 *
 * Platform-level tables that are NOT tenant-scoped (companies,
 * super_admins, ai_providers catalog, modules) do not extend this class
 * — they use PlatformRepository instead, which is a deliberately
 * separate, smaller class so "this table spans tenants" is visible at
 * the type level, not just a constructor flag someone could get wrong.
 */
abstract class AbstractRepository
{
    abstract protected function table(): string;

    abstract protected function tenantColumn(): string; // almost always 'tenant_id'

    public function __construct(
        protected readonly \PDO $db,
        protected readonly TenantContext $tenant,
    ) {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(int|string $id, string $idColumn = 'id'): ?array
    {
        $sql = sprintf(
            'SELECT * FROM %s WHERE %s = :id AND %s = :tenant_id LIMIT 1',
            $this->table(),
            $idColumn,
            $this->tenantColumn(),
        );

        $stmt = $this->db->prepare($sql);
        $stmt->execute(['id' => $id, 'tenant_id' => $this->tenant->companyId]);

        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * @param array<string, mixed> $criteria Additional equality filters.
     *   tenant_id is ALWAYS injected from $this->tenant, regardless of
     *   what (if anything) the caller puts in $criteria for that key.
     * @return array<int, array<string, mixed>>
     */
    public function all(array $criteria = [], ?int $limit = null, ?int $offset = null): array
    {
        unset($criteria[$this->tenantColumn()]); // defense in depth: can't be overridden by caller input
        $criteria[$this->tenantColumn()] = $this->tenant->companyId;

        [$where, $params] = $this->buildWhere($criteria);

        $sql = "SELECT * FROM {$this->table()} WHERE {$where}";
        if ($limit !== null) {
            $sql .= ' LIMIT ' . $limit;
            if ($offset !== null) {
                $sql .= ' OFFSET ' . $offset;
            }
        }

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    public function count(array $criteria = []): int
    {
        unset($criteria[$this->tenantColumn()]);
        $criteria[$this->tenantColumn()] = $this->tenant->companyId;

        [$where, $params] = $this->buildWhere($criteria);

        $stmt = $this->db->prepare("SELECT COUNT(*) AS c FROM {$this->table()} WHERE {$where}");
        $stmt->execute($params);

        return (int) $stmt->fetch()['c'];
    }

    /**
     * @param array<string, mixed> $data tenant_id is forcibly set from context, never from $data.
     */
    public function insert(array $data): int|string
    {
        unset($data[$this->tenantColumn()]);
        $data[$this->tenantColumn()] = $this->tenant->companyId;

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
     * Update is restricted to rows belonging to the current tenant —
     * the WHERE clause always includes tenant_id, so attempting to
     * update another tenant's row by guessing its id silently affects
     * zero rows rather than succeeding.
     *
     * @param array<string, mixed> $data
     */
    public function update(int|string $id, array $data, string $idColumn = 'id'): int
    {
        unset($data[$this->tenantColumn()]); // tenant_id is never mutable via update()

        $assignments = implode(', ', array_map(static fn (string $c) => "{$c} = :set_{$c}", array_keys($data)));
        $params = [];
        foreach ($data as $key => $value) {
            $params['set_' . $key] = $value;
        }
        $params['id'] = $id;
        $params['tenant_id'] = $this->tenant->companyId;

        $sql = sprintf(
            'UPDATE %s SET %s WHERE %s = :id AND %s = :tenant_id',
            $this->table(),
            $assignments,
            $idColumn,
            $this->tenantColumn(),
        );

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        return $stmt->rowCount();
    }

    public function delete(int|string $id, string $idColumn = 'id'): int
    {
        $sql = sprintf(
            'DELETE FROM %s WHERE %s = :id AND %s = :tenant_id',
            $this->table(),
            $idColumn,
            $this->tenantColumn(),
        );

        $stmt = $this->db->prepare($sql);
        $stmt->execute(['id' => $id, 'tenant_id' => $this->tenant->companyId]);

        return $stmt->rowCount();
    }

    /**
     * @param array<string, mixed> $criteria
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function buildWhere(array $criteria): array
    {
        if ($criteria === []) {
            return ['1=1', []];
        }

        $clauses = [];
        $params = [];
        $i = 0;
        foreach ($criteria as $column => $value) {
            $param = 'w' . $i++;
            $clauses[] = "{$column} = :{$param}";
            $params[$param] = $value;
        }

        return [implode(' AND ', $clauses), $params];
    }
}
