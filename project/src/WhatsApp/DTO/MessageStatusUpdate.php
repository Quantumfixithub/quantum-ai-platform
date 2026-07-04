<?php

declare(strict_types=1);

namespace QuantumAI\WhatsApp\DTO;

enum MessageStatus: string
{
    case Sent = 'sent';
    case Delivered = 'delivered';
    case Read = 'read';
    case Failed = 'failed';
}

final class MessageStatusUpdate
{
    public function __construct(
        public readonly string $providerMessageId,
        public readonly string $recipientPhone,
        public readonly MessageStatus $status,
        public readonly \DateTimeImmutable $timestamp,
        public readonly ?string $errorMessage = null,
        public readonly ?int $errorCode = null,
    ) {
    }
}
