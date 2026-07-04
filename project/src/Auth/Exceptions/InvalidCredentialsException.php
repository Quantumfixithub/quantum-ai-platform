<?php

declare(strict_types=1);

namespace QuantumAI\Auth\Exceptions;

final class InvalidCredentialsException extends \RuntimeException
{
    public function __construct()
    {
        // Deliberately generic message — never reveal whether the email
        // exists or the password was wrong, to avoid user enumeration.
        parent::__construct('Invalid email or password.');
    }
}
