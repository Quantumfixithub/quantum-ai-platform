<?php
declare(strict_types=1);
namespace QuantumAI\Automation\Actions;
use QuantumAI\Automation\Contracts\ActionHandlerInterface;
use QuantumAI\Automation\DTO\ActionType;
use QuantumAI\Automation\DTO\TriggerContext;
use QuantumAI\Automation\DTO\WorkflowAction;
final class WebhookCallAction implements ActionHandlerInterface {
    public function supports(string $actionType): bool { return $actionType === ActionType::WebhookCall->value; }
    public function execute(WorkflowAction $action, TriggerContext $context): bool {
        $url = (string) ($action->config['url'] ?? '');
        if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) return false;
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => 'POST',
            CURLOPT_POSTFIELDS => json_encode(['tenant_id'=>$context->tenantId,'trigger'=>$context->triggerType->value,'data'=>$context->data]),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_SSL_VERIFYPEER => true]);
        curl_exec($ch); $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        return $status >= 200 && $status < 300;
    }
}
