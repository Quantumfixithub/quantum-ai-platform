<?php

declare(strict_types=1);

namespace QuantumAI\Automation\Repositories;

use QuantumAI\Automation\DTO\TriggerType;
use QuantumAI\Automation\DTO\Workflow;
use QuantumAI\Automation\DTO\WorkflowAction;
use QuantumAI\Core\Database\AbstractRepository;

class WorkflowRepository extends AbstractRepository
{
    protected function table(): string { return 'workflows'; }
    protected function tenantColumn(): string { return 'company_id'; }

    /**
     * Load all active workflows for a given trigger type, including their
     * ordered actions. Called on every trigger fire — kept fast by the
     * composite index on (company_id, trigger_type, is_active).
     *
     * @return array<int, Workflow>
     */
    public function findActiveByTrigger(TriggerType $triggerType): array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM workflows WHERE company_id = :cid AND trigger_type = :type AND is_active = 1',
        );
        $stmt->execute(['cid' => $this->tenant->companyId, 'type' => $triggerType->value]);
        $rows = $stmt->fetchAll();

        $workflows = [];
        foreach ($rows as $row) {
            $actions = $this->loadActions((int) $row['id']);
            $workflows[] = Workflow::fromRow($row, $actions);
        }

        return $workflows;
    }

    /** @return array<int, WorkflowAction> */
    private function loadActions(int $workflowId): array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM workflow_actions WHERE workflow_id = :wid ORDER BY sort_order ASC',
        );
        $stmt->execute(['wid' => $workflowId]);

        return array_map(WorkflowAction::fromRow(...), $stmt->fetchAll());
    }

    public function incrementExecutionCount(int $workflowId): void
    {
        $this->db->prepare(
            'UPDATE workflows SET execution_count = execution_count + 1, last_executed_at = NOW() WHERE id = :id',
        )->execute(['id' => $workflowId]);
    }

    public function create(
        string $name,
        TriggerType $triggerType,
        array $triggerConfig = [],
    ): int {
        return (int) $this->insert([
            'name' => $name,
            'trigger_type' => $triggerType->value,
            'trigger_config_json' => json_encode($triggerConfig, JSON_THROW_ON_ERROR),
            'is_active' => 1,
            'execution_count' => 0,
            'created_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
        ]);
    }

    public function addAction(int $workflowId, string $actionType, array $config, int $sortOrder): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO workflow_actions (workflow_id, action_type, config_json, sort_order)
             VALUES (:wid, :type, :config, :sort)',
        );
        $stmt->execute([
            'wid' => $workflowId,
            'type' => $actionType,
            'config' => json_encode($config, JSON_THROW_ON_ERROR),
            'sort' => $sortOrder,
        ]);

        return (int) $this->db->lastInsertId();
    }
}
