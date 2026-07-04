<?php

declare(strict_types=1);

namespace QuantumAI\Automation;

use QuantumAI\Automation\Contracts\ActionHandlerInterface;
use QuantumAI\Automation\DTO\ActionType;
use QuantumAI\Automation\DTO\TriggerContext;
use QuantumAI\Automation\DTO\TriggerType;
use QuantumAI\Automation\DTO\Workflow;
use QuantumAI\Automation\DTO\WorkflowAction;
use QuantumAI\Automation\Repositories\WorkflowRepository;

/**
 * The automation engine. Called whenever something notable happens in
 * the platform (inbound message, lead created, ticket opened, etc.):
 *
 *   $engine->fire(TriggerContext::forMessageReceived(...));
 *
 * It finds all active workflows for the trigger type, evaluates their
 * conditions, and executes their actions in order. Each workflow
 * execution is independent — one workflow failing does not block others.
 *
 * Extending the system with a new trigger type = add a new TriggerType
 * enum case and call $engine->fire() at the right point in the relevant
 * service. No changes to the engine itself.
 *
 * Extending with a new action type = implement ActionHandlerInterface,
 * register with registerHandler(). No changes to the engine.
 */
final class AutomationEngine
{
    /** @var array<int, ActionHandlerInterface> */
    private array $handlers = [];

    public function __construct(
        private readonly WorkflowRepository $workflows,
    ) {
    }

    public function registerHandler(ActionHandlerInterface $handler): void
    {
        $this->handlers[] = $handler;
    }

    /**
     * Fire a trigger and execute all matching workflows for the tenant.
     * Returns the number of workflows executed.
     */
    public function fire(TriggerContext $context): int
    {
        $workflows = $this->workflows->findActiveByTrigger($context->triggerType);

        // MessageReceived events also evaluate KeywordMatched workflows — keyword
        // matching is a filter ON message_received events, not a separate trigger.
        if ($context->triggerType === TriggerType::MessageReceived) {
            $kwWorkflows = $this->workflows->findActiveByTrigger(TriggerType::KeywordMatched);
            $workflows = array_merge($workflows, $kwWorkflows);
        }

        $executed = 0;

        foreach ($workflows as $workflow) {
            if (!$this->matchesTriggerConditions($workflow, $context)) {
                continue;
            }

            try {
                $this->executeWorkflow($workflow, $context);
                $this->workflows->incrementExecutionCount($workflow->id);
                $executed++;
            } catch (\Throwable $e) {
                error_log(
                    "[AutomationEngine] Workflow '{$workflow->name}' (id:{$workflow->id}) "
                    . "failed on trigger {$context->triggerType->value}: " . $e->getMessage(),
                );
                // Continue with remaining workflows even if one fails.
            }
        }

        return $executed;
    }

    private function matchesTriggerConditions(Workflow $workflow, TriggerContext $context): bool
    {
        // Keyword matching — if configured, the message text must contain at least one keyword.
        if ($workflow->triggerType === TriggerType::KeywordMatched) {
            $keywords = (array) ($workflow->triggerConfig['keywords'] ?? []);
            if ($keywords === []) {
                return true;
            }
            $messageText = strtolower($context->messageText ?? '');

            return array_any($keywords, static fn (string $kw) => str_contains($messageText, strtolower($kw)));
        }

        return true; // No additional conditions for other trigger types.
    }

    private function executeWorkflow(Workflow $workflow, TriggerContext $context): void
    {
        foreach ($workflow->actions as $action) {
            // Wait action: pause execution (only useful in async/queued context;
            // here we implement it as a literal sleep for simplicity — in
            // production this would re-dispatch the remaining actions as a
            // delayed queue job, which Phase 6 documents as a future enhancement).
            if ($action->actionType === ActionType::Wait) {
                $seconds = (int) ($action->config['seconds'] ?? 0);
                if ($seconds > 0 && $seconds <= 300) { // max 5 min inline wait
                    sleep($seconds);
                }
                continue;
            }

            $handler = $this->resolveHandler($action);
            if ($handler === null) {
                error_log("[AutomationEngine] No handler for action type: {$action->actionType->value}");
                continue;
            }

            $handler->execute($action, $context);
        }
    }

    private function resolveHandler(WorkflowAction $action): ?ActionHandlerInterface
    {
        foreach ($this->handlers as $handler) {
            if ($handler->supports($action->actionType->value)) {
                return $handler;
            }
        }

        return null;
    }
}

