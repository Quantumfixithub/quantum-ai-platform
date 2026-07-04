<?php

declare(strict_types=1);

namespace QuantumAI\AI;

final class DailyUsage
{
    public function __construct(public readonly float $costTodayUsd)
    {
    }
}
