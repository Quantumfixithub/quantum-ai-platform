<?php

declare(strict_types=1);

namespace QuantumAI\PublicApi\RateLimit;

/**
 * Sliding-window rate limiter. Checks and increments a per-key counter
 * for the current minute window. Uses MySQL for persistence (via the
 * rate_limit_counters table) with a short TTL; swap the storage backend
 * for Redis by implementing RateLimitStoreInterface.
 *
 * Approach: two-counter strategy (current minute + previous minute),
 * which approximates a true sliding window without expensive sorted-set
 * operations: effective_count = prev_count * (1 - elapsed_fraction) + cur_count.
 */
final class RateLimiter
{
    public function __construct(
        private readonly RateLimitStoreInterface $store,
    ) {
    }

    /**
     * Check rate limit and increment counter.
     *
     * @return RateLimitResult  remaining=0 and allowed=false when limited.
     */
    public function check(string $key, int $limitPerMinute): RateLimitResult
    {
        $now = time();
        $currentMinute = (int) floor($now / 60);
        $prevMinute = $currentMinute - 1;
        $elapsedFraction = ($now % 60) / 60;

        $curCount = $this->store->get($key . ':' . $currentMinute);
        $prevCount = $this->store->get($key . ':' . $prevMinute);

        // Sliding window estimate
        $effective = (int) round($prevCount * (1 - $elapsedFraction) + $curCount);

        if ($effective >= $limitPerMinute) {
            $retryAfter = 60 - ($now % 60);

            return new RateLimitResult(
                allowed: false,
                remaining: 0,
                limit: $limitPerMinute,
                retryAfterSeconds: $retryAfter,
            );
        }

        $this->store->increment($key . ':' . $currentMinute, ttlSeconds: 120);

        return new RateLimitResult(
            allowed: true,
            remaining: max(0, $limitPerMinute - $effective - 1),
            limit: $limitPerMinute,
            retryAfterSeconds: 0,
        );
    }
}
