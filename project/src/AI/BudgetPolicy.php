<?php

declare(strict_types=1);

namespace QuantumAI\AI;

/**
 * Per-tenant, per-provider budget/limit configuration. Mirrors the
 * dashboard fields described in the SRS §7.6/§7.5 and is loaded from
 * the `tenant_ai_providers` table at runtime.
 */
final class BudgetPolicy
{
    public function __construct(
        public readonly ?float $dailyBudgetUsd = null,
        public readonly ?float $monthlyBudgetUsd = null,
        public readonly ?float $maxCostPerRequestUsd = null,
        public readonly ?int $maxRequestsPerMinute = null,
        public readonly ?int $maxTokensPerRequest = null,
    ) {
    }

    public static function unrestricted(): self
    {
        return new self();
    }
}
