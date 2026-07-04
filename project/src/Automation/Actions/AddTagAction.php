<?php
declare(strict_types=1);
namespace QuantumAI\Automation\Actions;
use QuantumAI\Automation\Contracts\ActionHandlerInterface;
use QuantumAI\Automation\DTO\ActionType;
use QuantumAI\Automation\DTO\TriggerContext;
use QuantumAI\Automation\DTO\WorkflowAction;
use QuantumAI\CRM\Repositories\CustomerRepository;
final class AddTagAction implements ActionHandlerInterface {
    public function __construct(private readonly CustomerRepository $customers) {}
    public function supports(string $actionType): bool { return $actionType === ActionType::AddTag->value; }
    public function execute(WorkflowAction $action, TriggerContext $context): bool {
        $tag = (string) ($action->config['tag'] ?? '');
        if ($tag === '' || $context->customerId === null) return false;
        try {
            $customer = $this->customers->find($context->customerId);
            if ($customer === null) return false;
            $tags = json_decode((string) ($customer['tags'] ?? '[]'), true) ?? [];
            if (!in_array($tag, $tags, true)) { $tags[] = $tag; $this->customers->update($context->customerId, ['tags' => $tags]); }
            return true;
        } catch (\Throwable $e) { error_log('[AddTagAction] ' . $e->getMessage()); return false; }
    }
}
