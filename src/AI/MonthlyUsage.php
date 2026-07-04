<?php

declare(strict_types=1);

namespace QuantumAI\AI;

final class MonthlyUsage
{
    public function __construct(public readonly float $costThisMonthUsd)
    {
    }
}
