<?php
declare(strict_types=1);
namespace QuantumAI\Automation\Actions;
use QuantumAI\Automation\Contracts\ActionHandlerInterface;
use QuantumAI\Automation\DTO\ActionType;
use QuantumAI\Automation\DTO\TriggerContext;
use QuantumAI\Automation\DTO\WorkflowAction;
use QuantumAI\WhatsApp\Repositories\ConversationRepository;
final class DisableAiAction implements ActionHandlerInterface {
    public function __construct(private readonly ConversationRepository $conversations) {}
    public function supports(string $actionType): bool { return $actionType === ActionType::DisableAi->value; }
    public function execute(WorkflowAction $action, TriggerContext $context): bool {
        if ($context->conversationId === null) return false;
        try { $this->conversations->setAiEnabled($context->conversationId, false); return true; }
        catch (\Throwable $e) { error_log('[DisableAiAction] ' . $e->getMessage()); return false; }
    }
}
