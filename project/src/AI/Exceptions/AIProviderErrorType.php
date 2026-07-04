<?php

declare(strict_types=1);

namespace QuantumAI\AI\Exceptions;

/**
 * Classifies WHY a provider call failed, so AIProviderManager can decide
 * whether failover makes sense (e.g. Timeout/RateLimited/ServerError ->
 * try next provider) vs. not (e.g. InvalidRequest -> the request itself
 * is bad, retrying on another provider won't help, surface the error).
 */
enum AIProviderErrorType: string
{
    case AuthenticationFailed = 'authentication_failed';
    case RateLimited = 'rate_limited';
    case BudgetExceeded = 'budget_exceeded';
    case Timeout = 'timeout';
    case ServerError = 'server_error';
    case InvalidRequest = 'invalid_request';
    case UnsupportedOperation = 'unsupported_operation';
    case Unknown = 'unknown';

    public function isRetryableOnAnotherProvider(): bool
    {
        return match ($this) {
            self::InvalidRequest, self::UnsupportedOperation => false,
            default => true,
        };
    }
}
