<?php

declare(strict_types=1);

namespace QuantumAI\AI;

/**
 * Reference in-memory implementation of TenantProviderUsageStore. Used
 * by the CLI demo (bin/test-provider.php) and by unit
 * tests. The production equivalent (MySqlUsageStore) is a straightforward
 * PDO implementation against ai_usage_logs, added when the dashboard
 * module is built.
 */
final class InMemoryUsageStore implements TenantProviderUsageStore
{
    /** @var array<string, array<int, array{tokens:int, cost:float, at:int}>> */
    private array $entries = [];

    public function getTodayUsage(int $tenantId, string $providerName): DailyUsage
    {
        $cutoff = strtotime('today midnight');
        $cost = 0.0;
        foreach ($this->entriesFor($tenantId, $providerName) as $entry) {
            if ($entry['at'] >= $cutoff) {
                $cost += $entry['cost'];
            }
        }

        return new DailyUsage($cost);
    }

    public function getMonthUsage(int $tenantId, string $providerName): MonthlyUsage
    {
        $cutoff = strtotime('first day of this month midnight');
        $cost = 0.0;
        foreach ($this->entriesFor($tenantId, $providerName) as $entry) {
            if ($entry['at'] >= $cutoff) {
                $cost += $entry['cost'];
            }
        }

        return new MonthlyUsage($cost);
    }

    public function getRequestsInLastMinute(int $tenantId, string $providerName): int
    {
        $cutoff = time() - 60;
        $count = 0;
        foreach ($this->entriesFor($tenantId, $providerName) as $entry) {
            if ($entry['at'] >= $cutoff) {
                $count++;
            }
        }

        return $count;
    }

    public function recordUsage(int $tenantId, string $providerName, int $tokens, float $costUsd): void
    {
        $key = $this->key($tenantId, $providerName);
        $this->entries[$key][] = ['tokens' => $tokens, 'cost' => $costUsd, 'at' => time()];
    }

    /**
     * @return array<int, array{tokens:int, cost:float, at:int}>
     */
    private function entriesFor(int $tenantId, string $providerName): array
    {
        return $this->entries[$this->key($tenantId, $providerName)] ?? [];
    }

    private function key(int $tenantId, string $providerName): string
    {
        return $tenantId . ':' . $providerName;
    }
}
