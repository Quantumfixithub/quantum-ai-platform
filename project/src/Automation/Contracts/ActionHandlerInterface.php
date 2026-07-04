<?php

declare(strict_types=1);

namespace QuantumAI\Automation\Contracts;

use QuantumAI\Automation\DTO\TriggerContext;
use QuantumAI\Automation\DTO\WorkflowAction;

interface ActionHandlerInterface
{
    public function supports(string $actionType): bool;

    /**
     * Execute the action. Should not throw on soft failures (e.g. a
     * message send that fails) — log and return false so the engine
     * can continue to the next action. Throw only on hard errors that
     * should halt the workflow and trigger retry logic.
     */
    public function execute(WorkflowAction $action, TriggerContext $context): bool;
}
