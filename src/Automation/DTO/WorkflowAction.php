<?php

declare(strict_types=1);

namespace QuantumAI\Automation\DTO;

final class WorkflowAction
{
    /** @param array<string, mixed> $config */
    public function __construct(
        public readonly int $id,
        public readonly int $workflowId,
        public readonly int $sortOrder,
        public readonly ActionType $actionType,
        public readonly array $config,
    ) {
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self(
            id: (int) $row['id'],
            workflowId: (int) $row['workflow_id'],
            sortOrder: (int) $row['sort_order'],
            actionType: ActionType::from((string) $row['action_type']),
            config: json_decode((string) ($row['config_json'] ?? '{}'), true) ?? [],
        );
    }
}
