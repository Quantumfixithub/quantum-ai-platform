<?php

declare(strict_types=1);

namespace QuantumAI\AI;

use QuantumAI\AI\DTO\AIMessageResponse;

/**
 * Tenant+provider budget/rate enforcement. AIProviderManager consults
 * this BEFORE dispatching a request (pre-flight: are we even allowed to
 * call this provider right now?) and AFTER a response comes back
 * (reconciliation: record actual spend/usage).
 *
 * This implementation is storage-agnostic via TenantProviderUsageStore —
 * in production that's backed by the `ai_usage_logs` / `tenant_ai_providers`
 * tables; for testing/demo it can be backed by an in-memory store.
 */
final class CostGuard
{
    public function __construct(
        private readonly TenantProviderUsageStore $store,
    ) {
    }

    /**
     * @throws BudgetExceededException if the provider is not eligible for use right now.
     */
    public function assertEligible(int $tenantId, string $providerName, BudgetPolicy $policy): void
    {
        $usage = $this->store->getTodayUsage($tenantId, $providerName);

        if ($policy->dailyBudgetUsd !== null && $usage->costTodayUsd >= $policy->dailyBudgetUsd) {
            throw new BudgetExceededException($providerName, 'daily budget');
        }

        $monthlyUsage = $this->store->getMonthUsage($tenantId, $providerName);
        if ($policy->monthlyBudgetUsd !== null && $monthlyUsage->costThisMonthUsd >= $policy->monthlyBudgetUsd) {
            throw new BudgetExceededException($providerName, 'monthly budget');
        }

        if ($policy->maxRequestsPerMinute !== null
            && $this->store->getRequestsInLastMinute($tenantId, $providerName) >= $policy->maxRequestsPerMinute
        ) {
            throw new BudgetExceededException($providerName, 'requests per minute limit');
        }
    }

    public function assertWithinPerRequestLimits(BudgetPolicy $policy, ?int $requestedMaxTokens): void
    {
        if ($policy->maxTokensPerRequest !== null
            && $requestedMaxTokens !== null
            && $requestedMaxTokens > $policy->maxTokensPerRequest
        ) {
            throw new BudgetExceededException('n/a', 'max tokens per request limit');
        }
    }

    public function recordUsage(int $tenantId, AIMessageResponse $response): void
    {
        $this->store->recordUsage($tenantId, $response->providerName, $response->totalTokens(), $response->estimatedCostUsd);
    }
}
