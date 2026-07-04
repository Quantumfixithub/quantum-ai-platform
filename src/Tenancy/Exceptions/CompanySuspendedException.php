<?php

declare(strict_types=1);

namespace QuantumAI\Tenancy\Exceptions;

final class CompanySuspendedException extends \RuntimeException
{
    public function __construct(public readonly int $companyId)
    {
        parent::__construct("Company {$companyId} is suspended; login and API access are blocked.");
    }
}
