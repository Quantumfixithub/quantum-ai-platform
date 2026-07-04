<?php

declare(strict_types=1);

namespace QuantumAI\AI;

final class BudgetExceededException extends \RuntimeException
{
    public function __construct(
        public readonly string $providerName,
        public readonly string $limitType,
    ) {
        parent::__construct("Provider '{$providerName}' is not eligible for use: {$limitType} reached.");
    }
}
