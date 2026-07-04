<?php
declare(strict_types=1);
namespace QuantumAI\PublicApi\RateLimit;
interface RateLimitStoreInterface {
    public function get(string $key): int;
    public function increment(string $key, int $ttlSeconds): void;
}
