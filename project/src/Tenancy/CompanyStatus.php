<?php

declare(strict_types=1);

namespace QuantumAI\Tenancy;

enum CompanyStatus: string
{
    case Active = 'active';
    case Suspended = 'suspended';
    case PendingSetup = 'pending_setup';

    public function allowsLogin(): bool
    {
        return $this === self::Active;
    }
}
