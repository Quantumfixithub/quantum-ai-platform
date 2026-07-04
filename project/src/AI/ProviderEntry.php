<?php

declare(strict_types=1);

namespace QuantumAI\AI;

use QuantumAI\AI\Contracts\AIProviderInterface;

/**
 * Internal pairing of a provider instance with its tenant-specific policy
 * and enabled flag, used only by AIProviderManager.
 */
final class ProviderEntry
{
    public function __construct(
        public readonly AIProviderInterface $provider,
        public readonly BudgetPolicy $policy,
        public readonly bool $enabled,
    ) {
    }
}
