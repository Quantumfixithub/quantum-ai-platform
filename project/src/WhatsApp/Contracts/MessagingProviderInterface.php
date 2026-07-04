<?php

declare(strict_types=1);

namespace QuantumAI\WhatsApp\Contracts;

use QuantumAI\WhatsApp\DTO\InboundMessage;
use QuantumAI\WhatsApp\DTO\OutboundMessage;
use QuantumAI\WhatsApp\DTO\SendResult;
use QuantumAI\WhatsApp\DTO\WebhookVerificationRequest;

/**
 * Messaging provider contract. The WhatsApp Cloud API is the only
 * implementation in Phase 3, but the rest of the application only
 * ever sees this interface — the same pattern as AIProviderInterface.
 * If the platform needs to support Twilio, Vonage, or a future
 * alternative to Meta's API, a new class implementing this interface
 * is all that's required; no business logic changes.
 */
interface MessagingProviderInterface
{
    public function getName(): string;

    /**
     * Verify a webhook challenge from the provider. Returns the
     * challenge string on success; throws on failure.
     *
     * @throws \QuantumAI\WhatsApp\Exceptions\WebhookVerificationException
     */
    public function verifyWebhook(WebhookVerificationRequest $request): string;

    /**
     * Parse a raw provider webhook payload into a normalized
     * InboundMessage. Returns null if the payload is a non-message
     * event (e.g. delivery status, read receipt) that the platform
     * handles separately via processStatusUpdate().
     *
     * @param array<string, mixed> $payload Already JSON-decoded.
     * @throws \QuantumAI\WhatsApp\Exceptions\WebhookParseException
     */
    public function parseInboundWebhook(array $payload): ?InboundMessage;

    /**
     * @param array<string, mixed> $payload
     * @return array<int, \QuantumAI\WhatsApp\DTO\MessageStatusUpdate>
     */
    public function parseStatusUpdates(array $payload): array;

    /**
     * Send an outbound message. Returns a SendResult containing the
     * provider-assigned message ID on success.
     *
     * @throws \QuantumAI\WhatsApp\Exceptions\MessageSendException
     */
    public function send(OutboundMessage $message): SendResult;

    /**
     * Upload a media file to the provider's media hosting and return
     * the provider-side media ID (used in subsequent send() calls).
     *
     * @throws \QuantumAI\WhatsApp\Exceptions\MediaUploadException
     */
    public function uploadMedia(string $filePath, string $mimeType): string;

    /**
     * Download provider-hosted media by its ID. Returns the raw
     * file bytes so the platform can store it locally.
     *
     * @throws \QuantumAI\WhatsApp\Exceptions\MediaDownloadException
     */
    public function downloadMedia(string $mediaId): string;

    public function healthCheck(): bool;
}
