<?php
declare(strict_types=1);
namespace QuantumAI\PublicApi\RateLimit;
final class DatabaseRateLimitStore implements RateLimitStoreInterface {
    public function __construct(private readonly \PDO $db) {}
    public function get(string $key): int {
        $stmt = $this->db->prepare('SELECT count FROM rate_limit_counters WHERE `key` = :key');
        $stmt->execute(['key' => $key]);
        $row = $stmt->fetch();
        return $row === false ? 0 : (int) $row['count'];
    }
    public function increment(string $key, int $ttlSeconds): void {
        $exp = (new \DateTimeImmutable())->modify("+{$ttlSeconds} seconds")->format('Y-m-d H:i:s');
        $this->db->prepare(
            'INSERT INTO rate_limit_counters (`key`, count, expires_at) VALUES (:key, 1, :exp)
             ON DUPLICATE KEY UPDATE count = count + 1, expires_at = :exp2'
        )->execute(['key' => $key, 'exp' => $exp, 'exp2' => $exp]);
    }
}
