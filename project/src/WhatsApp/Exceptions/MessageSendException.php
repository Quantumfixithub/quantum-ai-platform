<?php
declare(strict_types=1);
namespace QuantumAI\WhatsApp\Exceptions;
final class MessageSendException extends \RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?int $providerErrorCode = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
