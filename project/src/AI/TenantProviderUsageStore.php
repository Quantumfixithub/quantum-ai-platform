<?php

declare(strict_types=1);

namespace QuantumAI\AI;

/**
 * Storage abstraction for usage tracking, kept separate from CostGuard
 * so production (MySQL-backed, querying ai_usage_logs) and tests
 * (in-memory) can share the same CostGuard logic.
 */
interface TenantProviderUsageStore
{
    public function getTodayUsage(int $tenantId, string $providerName): DailyUsage;

    public function getMonthUsage(int $tenantId, string $providerName): MonthlyUsage;

    public function getRequestsInLastMinute(int $tenantId, string $providerName): int;

    public function recordUsage(int $tenantId, string $providerName, int $tokens, float $costUsd): void;
}
