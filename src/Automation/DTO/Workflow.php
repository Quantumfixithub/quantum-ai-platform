<?php

declare(strict_types=1);

namespace QuantumAI\Automation\DTO;

final class Workflow
{
    /**
     * @param array<int, WorkflowAction> $actions  Ordered action list
     * @param array<string, mixed> $triggerConfig   e.g. {'keywords': ['price','quote']}
     */
    public function __construct(
        public readonly int $id,
        public readonly int $tenantId,
        public readonly string $name,
        public readonly TriggerType $triggerType,
        public readonly array $triggerConfig,
        public readonly array $actions,
        public readonly bool $isActive,
        public readonly int $executionCount,
        public readonly \DateTimeImmutable $createdAt,
    ) {
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row, array $actions = []): self
    {
        return new self(
            id: (int) $row['id'],
            tenantId: (int) $row['company_id'],
            name: (string) $row['name'],
            triggerType: TriggerType::from((string) $row['trigger_type']),
            triggerConfig: json_decode((string) ($row['trigger_config_json'] ?? '{}'), true) ?? [],
            actions: $actions,
            isActive: (bool) $row['is_active'],
            executionCount: (int) ($row['execution_count'] ?? 0),
            createdAt: new \DateTimeImmutable((string) $row['created_at']),
        );
    }
}
