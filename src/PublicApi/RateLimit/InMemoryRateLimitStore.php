<?php
declare(strict_types=1);
namespace QuantumAI\PublicApi\RateLimit;
final class InMemoryRateLimitStore implements RateLimitStoreInterface {
    private array $counts = [];
    public function get(string $key): int { return $this->counts[$key] ?? 0; }
    public function increment(string $key, int $ttlSeconds): void { $this->counts[$key] = ($this->counts[$key] ?? 0) + 1; }
}
