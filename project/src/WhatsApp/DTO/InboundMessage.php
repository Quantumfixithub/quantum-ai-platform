<?php

declare(strict_types=1);

namespace QuantumAI\WhatsApp\DTO;

/**
 * Provider-agnostic representation of a message received from a customer.
 * No controller, service, or repository ever inspects a raw Meta/WhatsApp
 * payload array — they work with this DTO only.
 *
 * Media-bearing messages carry a $mediaId (provider-side) but NOT the file
 * bytes, because downloading can be slow and should be queued separately.
 * The platform stores mediaId and triggers a background download job.
 */
final class InboundMessage
{
    /**
     * @param array<string, mixed> $raw Original decoded payload for audit/debug
     *   purposes only. Business logic must never branch on $raw contents.
     */
    public function __construct(
        public readonly string $providerMessageId,
        public readonly string $from,              // customer's phone number
        public readonly string $to,                // the WhatsApp number that received this
        public readonly MessageType $type,
        public readonly \DateTimeImmutable $timestamp,

        // Set for text and caption-bearing media messages
        public readonly ?string $text = null,

        // Set for all media types
        public readonly ?string $mediaId = null,
        public readonly ?string $mediaMimeType = null,
        public readonly ?string $mediaFileName = null,
        public readonly ?int $mediaSizeBytes = null,

        // Set for location messages
        public readonly ?float $latitude = null,
        public readonly ?float $longitude = null,
        public readonly ?string $locationName = null,

        // Set for interactive replies (button click, list selection)
        public readonly ?string $interactiveReplyId = null,
        public readonly ?string $interactiveReplyTitle = null,

        // Set for reaction messages
        public readonly ?string $reactionEmoji = null,
        public readonly ?string $reactionToMessageId = null,

        // Customer display name as reported by the provider (not always present)
        public readonly ?string $customerName = null,

        public readonly array $raw = [],
    ) {
    }
}
