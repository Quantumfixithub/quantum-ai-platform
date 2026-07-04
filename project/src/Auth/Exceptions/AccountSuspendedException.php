<?php

declare(strict_types=1);

namespace QuantumAI\Auth\Exceptions;

final class AccountSuspendedException extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('This account or company is suspended.');
    }
}
