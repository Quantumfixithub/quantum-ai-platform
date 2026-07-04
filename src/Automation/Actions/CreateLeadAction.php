<?php
declare(strict_types=1);
namespace QuantumAI\Automation\Actions;
use QuantumAI\Automation\Contracts\ActionHandlerInterface;
use QuantumAI\Automation\DTO\ActionType;
use QuantumAI\Automation\DTO\TriggerContext;
use QuantumAI\Automation\DTO\WorkflowAction;
use QuantumAI\CRM\CrmService;
final class CreateLeadAction implements ActionHandlerInterface {
    public function __construct(private readonly CrmService $crm) {}
    public function supports(string $actionType): bool { return $actionType === ActionType::CreateLead->value; }
    public function execute(WorkflowAction $action, TriggerContext $context): bool {
        try {
            $this->crm->createLeadFromWhatsApp(
                name: $context->customerName ?? $context->customerPhone ?? 'Unknown',
                whatsappPhone: $context->customerPhone ?? '',
                estimatedValue: isset($action->config['estimated_value']) ? (float) $action->config['estimated_value'] : null,
                assignedUserId: isset($action->config['assigned_user_id']) ? (int) $action->config['assigned_user_id'] : null,
            );
            return true;
        } catch (\Throwable $e) { error_log('[CreateLeadAction] ' . $e->getMessage()); return false; }
    }
}
