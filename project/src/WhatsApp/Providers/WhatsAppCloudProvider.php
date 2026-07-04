<?php

declare(strict_types=1);

namespace QuantumAI\WhatsApp\Providers;

use QuantumAI\AI\Support\HttpClient;
use QuantumAI\WhatsApp\Contracts\MessagingProviderInterface;
use QuantumAI\WhatsApp\DTO\InboundMessage;
use QuantumAI\WhatsApp\DTO\MessageStatus;
use QuantumAI\WhatsApp\DTO\MessageStatusUpdate;
use QuantumAI\WhatsApp\DTO\MessageType;
use QuantumAI\WhatsApp\DTO\OutboundMessage;
use QuantumAI\WhatsApp\DTO\SendResult;
use QuantumAI\WhatsApp\DTO\WebhookVerificationRequest;
use QuantumAI\WhatsApp\Exceptions\MediaDownloadException;
use QuantumAI\WhatsApp\Exceptions\MediaUploadException;
use QuantumAI\WhatsApp\Exceptions\MessageSendException;
use QuantumAI\WhatsApp\Exceptions\WebhookParseException;
use QuantumAI\WhatsApp\Exceptions\WebhookVerificationException;

/**
 * Meta WhatsApp Cloud API (Graph API v19+).
 * Docs: https://developers.facebook.com/docs/whatsapp/cloud-api
 *
 * Tenant configuration is injected via WhatsAppConfig — no hardcoding
 * of tokens, phone number IDs, or verify tokens anywhere in this file.
 * This is how the platform supports unlimited numbers per tenant (SRS
 * core feature) without code changes: each WhatsApp number in
 * whatsapp_numbers is its own WhatsAppConfig, and WhatsAppService
 * constructs the right provider instance for the number the webhook
 * arrived on or the outbound message needs to be sent from.
 */
final class WhatsAppCloudProvider implements MessagingProviderInterface
{
    private const GRAPH_API_BASE = 'https://graph.facebook.com/v19.0';

    public function __construct(
        private readonly WhatsAppConfig $config,
        private readonly HttpClient $http = new HttpClient(timeoutSeconds: 30),
    ) {
    }

    public function getName(): string
    {
        return 'whatsapp_cloud';
    }

    // -------------------------------------------------------------------------
    // Webhook verification (GET request from Meta when you register a webhook)
    // -------------------------------------------------------------------------

    public function verifyWebhook(WebhookVerificationRequest $request): string
    {
        if ($request->mode !== 'subscribe') {
            throw new WebhookVerificationException("Unsupported hub.mode: {$request->mode}");
        }

        if (!hash_equals($request->configuredVerifyToken, $request->verifyToken)) {
            throw new WebhookVerificationException('Webhook verify token mismatch.');
        }

        return $request->challenge;
    }

    // -------------------------------------------------------------------------
    // Webhook signature verification (POST — must happen before parseInboundWebhook)
    // -------------------------------------------------------------------------

    /**
     * Verifies the X-Hub-Signature-256 header against the raw request body.
     * MUST be called before JSON-decoding the body so the raw bytes match.
     *
     * @throws WebhookVerificationException
     */
    public function verifySignature(string $rawBody, string $signatureHeader): void
    {
        if (!str_starts_with($signatureHeader, 'sha256=')) {
            throw new WebhookVerificationException('Missing or malformed X-Hub-Signature-256 header.');
        }

        $expected = 'sha256=' . hash_hmac('sha256', $rawBody, $this->config->appSecret);
        if (!hash_equals($expected, $signatureHeader)) {
            throw new WebhookVerificationException('Webhook signature verification failed.');
        }
    }

    // -------------------------------------------------------------------------
    // Inbound message parsing
    // -------------------------------------------------------------------------

    public function parseInboundWebhook(array $payload): ?InboundMessage
    {
        try {
            $entry = $payload['entry'][0] ?? null;
            $change = $entry['changes'][0] ?? null;
            $value = $change['value'] ?? null;

            if ($value === null || !isset($value['messages'][0])) {
                return null; // status update or other non-message event
            }

            $msg = $value['messages'][0];
            $contact = $value['contacts'][0] ?? null;
            $to = $value['metadata']['display_phone_number'] ?? '';

            return $this->buildInboundMessage($msg, $contact, $to);
        } catch (\Throwable $e) {
            throw new WebhookParseException("Failed to parse WhatsApp webhook payload: {$e->getMessage()}", 0, $e);
        }
    }

    public function parseStatusUpdates(array $payload): array
    {
        $updates = [];

        try {
            $entry = $payload['entry'][0] ?? null;
            $statuses = $entry['changes'][0]['value']['statuses'] ?? [];

            foreach ($statuses as $status) {
                $updates[] = new MessageStatusUpdate(
                    providerMessageId: (string) ($status['id'] ?? ''),
                    recipientPhone: (string) ($status['recipient_id'] ?? ''),
                    status: MessageStatus::tryFrom((string) ($status['status'] ?? '')) ?? MessageStatus::Failed,
                    timestamp: new \DateTimeImmutable('@' . ($status['timestamp'] ?? time())),
                    errorMessage: $status['errors'][0]['title'] ?? null,
                    errorCode: isset($status['errors'][0]['code']) ? (int) $status['errors'][0]['code'] : null,
                );
            }
        } catch (\Throwable) {
            // Status update parsing is non-critical — don't crash the webhook handler.
        }

        return $updates;
    }

    // -------------------------------------------------------------------------
    // Outbound message sending
    // -------------------------------------------------------------------------

    public function send(OutboundMessage $message): SendResult
    {
        $url = self::GRAPH_API_BASE . "/{$this->config->phoneNumberId}/messages";
        $payload = $this->buildOutboundPayload($message);

        $result = $this->http->postJson($url, $this->authHeaders(), $payload);

        if ($result['error'] !== null) {
            throw new MessageSendException("WhatsApp Cloud API network error: {$result['error']}");
        }

        $decoded = $this->decodeJsonOrFail($result['body'], 'send');

        if ($result['status'] >= 400) {
            $error = $decoded['error'] ?? [];
            throw new MessageSendException(
                (string) ($error['message'] ?? "HTTP {$result['status']} from WhatsApp API"),
                (int) ($error['code'] ?? 0),
            );
        }

        $messageId = $decoded['messages'][0]['id'] ?? null;
        if ($messageId === null) {
            throw new MessageSendException('WhatsApp API response contained no message ID.');
        }

        return new SendResult(
            providerMessageId: (string) $messageId,
            providerName: $this->getName(),
        );
    }

    // -------------------------------------------------------------------------
    // Media upload / download
    // -------------------------------------------------------------------------

    public function uploadMedia(string $filePath, string $mimeType): string
    {
        if (!is_readable($filePath)) {
            throw new MediaUploadException("File not readable: {$filePath}");
        }

        $url = self::GRAPH_API_BASE . "/{$this->config->phoneNumberId}/media";

        // Use CURLFile for multipart upload — the only place in the
        // codebase that doesn't use HttpClient::postJson() because this
        // is a multipart/form-data request, not JSON.
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 120,
            CURLOPT_HTTPHEADER => ["Authorization: Bearer {$this->config->accessToken}"],
            CURLOPT_POSTFIELDS => [
                'file' => new \CURLFile($filePath, $mimeType, basename($filePath)),
                'type' => $mimeType,
                'messaging_product' => 'whatsapp',
            ],
        ]);

        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_errno($ch) !== 0 ? curl_error($ch) : null;
        curl_close($ch);

        if ($curlError !== null) {
            throw new MediaUploadException("Media upload network error: {$curlError}");
        }

        $decoded = $this->decodeJsonOrFail((string) $body, 'upload');

        if ($status >= 400) {
            throw new MediaUploadException(
                (string) ($decoded['error']['message'] ?? "HTTP {$status} from WhatsApp media upload"),
            );
        }

        $mediaId = $decoded['id'] ?? null;
        if ($mediaId === null) {
            throw new MediaUploadException('WhatsApp media upload response contained no media ID.');
        }

        return (string) $mediaId;
    }

    public function downloadMedia(string $mediaId): string
    {
        // Step 1: resolve the actual download URL from the media ID.
        $urlResult = $this->http->get(self::GRAPH_API_BASE . "/{$mediaId}", $this->authHeaders());
        if ($urlResult['error'] !== null) {
            throw new MediaDownloadException("Failed to resolve media URL: {$urlResult['error']}");
        }

        $urlData = $this->decodeJsonOrFail($urlResult['body'], 'media URL resolve');
        $downloadUrl = $urlData['url'] ?? null;
        if ($downloadUrl === null) {
            throw new MediaDownloadException('WhatsApp API returned no URL for media ID: ' . $mediaId);
        }

        // Step 2: download the actual file bytes.
        $fileResult = $this->http->get((string) $downloadUrl, $this->authHeaders());
        if ($fileResult['error'] !== null) {
            throw new MediaDownloadException("Failed to download media: {$fileResult['error']}");
        }

        return $fileResult['body'];
    }

    // -------------------------------------------------------------------------
    // Health check
    // -------------------------------------------------------------------------

    public function healthCheck(): bool
    {
        $result = $this->http->get(
            self::GRAPH_API_BASE . "/{$this->config->phoneNumberId}",
            $this->authHeaders(),
        );

        return $result['error'] === null && $result['status'] < 400;
    }

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    private function buildInboundMessage(array $msg, ?array $contact, string $to): InboundMessage
    {
        $type = MessageType::tryFrom((string) ($msg['type'] ?? '')) ?? MessageType::Unknown;
        $timestamp = new \DateTimeImmutable('@' . ($msg['timestamp'] ?? time()));

        $text = null;
        $mediaId = $mediaMimeType = $mediaFileName = null;
        $mediaSizeBytes = null;
        $latitude = $longitude = $locationName = null;
        $interactiveReplyId = $interactiveReplyTitle = null;
        $reactionEmoji = $reactionToMessageId = null;

        switch ($type) {
            case MessageType::Text:
                $text = (string) ($msg['text']['body'] ?? '');
                break;

            case MessageType::Image:
            case MessageType::Video:
            case MessageType::Audio:
            case MessageType::Voice:
            case MessageType::Sticker:
                $section = $msg[$type->value] ?? [];
                $mediaId = (string) ($section['id'] ?? '');
                $mediaMimeType = (string) ($section['mime_type'] ?? '');
                $text = (string) ($section['caption'] ?? '') ?: null;
                break;

            case MessageType::Document:
                $doc = $msg['document'] ?? [];
                $mediaId = (string) ($doc['id'] ?? '');
                $mediaMimeType = (string) ($doc['mime_type'] ?? '');
                $mediaFileName = (string) ($doc['filename'] ?? '');
                $text = (string) ($doc['caption'] ?? '') ?: null;
                break;

            case MessageType::Location:
                $loc = $msg['location'] ?? [];
                $latitude = (float) ($loc['latitude'] ?? 0);
                $longitude = (float) ($loc['longitude'] ?? 0);
                $locationName = (string) ($loc['name'] ?? '') ?: null;
                break;

            case MessageType::Interactive:
                $interactive = $msg['interactive'] ?? [];
                $interactiveType = $interactive['type'] ?? '';
                if ($interactiveType === 'button_reply') {
                    $interactiveReplyId = (string) ($interactive['button_reply']['id'] ?? '');
                    $interactiveReplyTitle = (string) ($interactive['button_reply']['title'] ?? '');
                } elseif ($interactiveType === 'list_reply') {
                    $interactiveReplyId = (string) ($interactive['list_reply']['id'] ?? '');
                    $interactiveReplyTitle = (string) ($interactive['list_reply']['title'] ?? '');
                }
                break;

            case MessageType::Reaction:
                $reaction = $msg['reaction'] ?? [];
                $reactionEmoji = (string) ($reaction['emoji'] ?? '');
                $reactionToMessageId = (string) ($reaction['message_id'] ?? '');
                break;
        }

        return new InboundMessage(
            providerMessageId: (string) ($msg['id'] ?? ''),
            from: (string) ($msg['from'] ?? ''),
            to: $to,
            type: $type,
            timestamp: $timestamp,
            text: $text,
            mediaId: $mediaId,
            mediaMimeType: $mediaMimeType,
            mediaFileName: $mediaFileName,
            mediaSizeBytes: $mediaSizeBytes,
            latitude: $latitude,
            longitude: $longitude,
            locationName: $locationName,
            interactiveReplyId: $interactiveReplyId,
            interactiveReplyTitle: $interactiveReplyTitle,
            reactionEmoji: $reactionEmoji,
            reactionToMessageId: $reactionToMessageId,
            customerName: (string) ($contact['profile']['name'] ?? '') ?: null,
            raw: $msg,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function buildOutboundPayload(OutboundMessage $message): array
    {
        $base = ['messaging_product' => 'whatsapp', 'to' => $message->to, 'type' => $message->type->value];

        if ($message->replyToMessageId !== null) {
            $base['context'] = ['message_id' => $message->replyToMessageId];
        }

        return match ($message->type) {
            MessageType::Text => array_merge($base, ['text' => ['body' => $message->text, 'preview_url' => false]]),

            MessageType::Image => array_merge($base, ['image' => array_filter([
                'id' => $message->mediaId,
                'link' => $message->mediaUrl,
                'caption' => $message->mediaCaption,
            ])]),

            MessageType::Document => array_merge($base, ['document' => array_filter([
                'id' => $message->mediaId,
                'link' => $message->mediaUrl,
                'caption' => $message->mediaCaption,
                'filename' => $message->mediaFileName,
            ])]),

            MessageType::Audio => array_merge($base, ['audio' => array_filter([
                'id' => $message->mediaId,
                'link' => $message->mediaUrl,
            ])]),

            MessageType::Video => array_merge($base, ['video' => array_filter([
                'id' => $message->mediaId,
                'link' => $message->mediaUrl,
                'caption' => $message->mediaCaption,
            ])]),

            MessageType::Location => array_merge($base, ['location' => [
                'latitude' => $message->latitude,
                'longitude' => $message->longitude,
                'name' => $message->locationName,
                'address' => $message->locationAddress,
            ]]),

            MessageType::Interactive => $this->buildInteractivePayload($base, $message),

            MessageType::Template => array_merge($base, ['template' => $message->template]),

            default => throw new MessageSendException("Unsupported outbound message type: {$message->type->value}"),
        };
    }

    /**
     * @param array<string, mixed> $base
     * @return array<string, mixed>
     */
    private function buildInteractivePayload(array $base, OutboundMessage $message): array
    {
        $interactive = [];

        if ($message->interactiveHeader !== null) {
            $interactive['header'] = ['type' => 'text', 'text' => $message->interactiveHeader];
        }
        if ($message->interactiveBody !== null) {
            $interactive['body'] = ['text' => $message->interactiveBody];
        }
        if ($message->interactiveFooter !== null) {
            $interactive['footer'] = ['text' => $message->interactiveFooter];
        }

        if ($message->sections !== []) {
            // List message
            $interactive['type'] = 'list';
            $interactive['action'] = [
                'button' => $message->listButtonText ?? 'Select',
                'sections' => $message->sections,
            ];
        } else {
            // Button message (max 3 buttons)
            $interactive['type'] = 'button';
            $interactive['action'] = [
                'buttons' => array_map(static fn (array $b) => [
                    'type' => 'reply',
                    'reply' => ['id' => $b['id'], 'title' => $b['title']],
                ], array_slice($message->buttons, 0, 3)),
            ];
        }

        return array_merge($base, ['interactive' => $interactive]);
    }

    /**
     * @return array<string, string>
     */
    private function authHeaders(): array
    {
        return ['Authorization' => 'Bearer ' . $this->config->accessToken];
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeJsonOrFail(string $body, string $context): array
    {
        $decoded = json_decode($body, true);
        if (!is_array($decoded)) {
            throw new MessageSendException("WhatsApp API returned a non-JSON response during {$context}.");
        }

        return $decoded;
    }
}
