<?php

declare(strict_types=1);

namespace QuantumAI\AI\Exceptions;

/**
 * Base exception every provider implementation must wrap its failures in.
 * Carries enough structured info for AIProviderManager to decide whether
 * to fail over to the next provider, and for the dashboard to render a
 * useful error.
 */
class AIProviderException extends \RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $providerName,
        public readonly AIProviderErrorType $errorType = AIProviderErrorType::Unknown,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
