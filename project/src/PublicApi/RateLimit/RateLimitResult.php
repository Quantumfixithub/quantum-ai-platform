<?php
declare(strict_types=1);
namespace QuantumAI\PublicApi\RateLimit;
final class RateLimitResult {
    public function __construct(
        public readonly bool $allowed,
        public readonly int $remaining,
        public readonly int $limit,
        public readonly int $retryAfterSeconds,
    ) {}
}
