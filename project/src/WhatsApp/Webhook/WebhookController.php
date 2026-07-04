<?php

declare(strict_types=1);

namespace QuantumAI\WhatsApp\Webhook;

use QuantumAI\WhatsApp\Providers\WhatsAppCloudProvider;
use QuantumAI\WhatsApp\Providers\WhatsAppConfig;
use QuantumAI\WhatsApp\DTO\WebhookVerificationRequest;
use QuantumAI\WhatsApp\WhatsAppService;
use QuantumAI\WhatsApp\Exceptions\WebhookVerificationException;

/**
 * Thin controller for the /webhooks/whatsapp/{tenant_slug} endpoint.
 * The route is registered in the platform's front controller; the slug
 * in the URL is used to resolve the tenant (via TenantResolutionMiddleware)
 * so one deployed instance handles all tenants.
 *
 * Two verbs:
 *  GET  - webhook verification handshake from Meta when registering the URL
 *  POST - inbound messages and status updates from Meta
 *
 * This controller MUST respond to Meta within ~5 seconds. For AI response
 * generation (which can take 2-10s) the pattern is:
 *  1. Return 200 immediately after recording the inbound message.
 *  2. Dispatch an AI response job to the queue.
 *  3. The queue worker generates the AI reply and calls WhatsAppService::send().
 *
 * The queue itself is built in Phase 6 (Automation / Infrastructure). This
 * controller documents the hook point; the AI call is stubbed with a
 * comment so Phase 4 (Knowledge Base + RAG) can slot straight in.
 */
final class WebhookController
{
    public function __construct(
        private readonly WhatsAppService $whatsApp,
    ) {
    }

    public function handleGet(array $queryParams, int $whatsappNumberId): never
    {
        $provider = $this->whatsApp->buildProviderForNumber($whatsappNumberId);
        $numberRow = $this->getNumberRow($whatsappNumberId);

        try {
            $challenge = $provider->verifyWebhook(new WebhookVerificationRequest(
                mode: (string) ($queryParams['hub_mode'] ?? ''),
                challenge: (string) ($queryParams['hub_challenge'] ?? ''),
                verifyToken: (string) ($queryParams['hub_verify_token'] ?? ''),
                configuredVerifyToken: (string) ($numberRow['verify_token'] ?? ''),
            ));
            http_response_code(200);
            echo $challenge;
        } catch (WebhookVerificationException $e) {
            http_response_code(403);
            echo 'Forbidden';
        }
        exit;
    }

    public function handlePost(string $rawBody, string $signatureHeader, int $whatsappNumberId): never
    {
        // Always return 200 to Meta immediately — failure causes retries.
        // Errors are logged, not surfaced to Meta.
        http_response_code(200);
        header('Content-Type: application/json');
        echo json_encode(['status' => 'ok']);

        // Verify signature AFTER sending 200 to keep response time fast.
        // If signature fails we simply don't process and log the anomaly.
        try {
            $provider = $this->whatsApp->buildProviderForNumber($whatsappNumberId);
            $provider->verifySignature($rawBody, $signatureHeader);
        } catch (WebhookVerificationException) {
            // Signature mismatch — could be a probe/attack. Log and exit.
            error_log('[WebhookController] Signature verification failed for number id: ' . $whatsappNumberId);
            exit;
        }

        $payload = json_decode($rawBody, true);
        if (!is_array($payload)) {
            exit;
        }

        // Process status updates (delivery receipts, read receipts).
        $statusUpdates = $provider->parseStatusUpdates($payload);
        foreach ($statusUpdates as $update) {
            try {
                $this->whatsApp->handleStatusUpdate($update);
            } catch (\Throwable $e) {
                error_log('[WebhookController] Status update error: ' . $e->getMessage());
            }
        }

        // Process inbound message.
        $inbound = $provider->parseInboundWebhook($payload);
        if ($inbound === null) {
            exit; // non-message event (status only, system notification, etc.)
        }

        try {
            $result = $this->whatsApp->handleInbound($inbound);

            if ($result->aiEnabled && $inbound->text !== null) {
                /**
                 * === Phase 4 hook point ===
                 * Dispatch an AI response job to the queue here.
                 * The job payload needs: conversationId, conversationHistory,
                 * inboundMessage->text, whatsappNumberId, tenant_id.
                 *
                 * Pseudocode (replaced with real queue call in Phase 6):
                 *   Queue::dispatch(new GenerateAiResponseJob(
                 *       tenantId: $this->tenant->companyId,
                 *       conversationId: $result->conversationId,
                 *       history: $result->conversationHistory,
                 *       userMessage: $inbound->text,
                 *       whatsappNumberId: $result->whatsappNumberId,
                 *   ));
                 */
            }
        } catch (\Throwable $e) {
            error_log('[WebhookController] Inbound processing error: ' . $e->getMessage());
        }

        exit;
    }

    /**
     * @return array<string, mixed>
     */
    private function getNumberRow(int $whatsappNumberId): array
    {
        // In the full MVC layer this comes from WhatsAppNumberRepository
        // injected into the controller. Stubbed here as a reminder that
        // the controller needs access to the raw verify_token field for
        // the GET verification path.
        throw new \LogicException('Inject WhatsAppNumberRepository and resolve the row here in the full MVC wiring.');
    }
}
