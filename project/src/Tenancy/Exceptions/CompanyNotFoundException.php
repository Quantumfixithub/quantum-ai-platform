<?php

declare(strict_types=1);

namespace QuantumAI\Tenancy\Exceptions;

final class CompanyNotFoundException extends \RuntimeException
{
    public static function withSlug(string $slug): self
    {
        return new self("No company found with slug '{$slug}'.");
    }

    public static function withId(int $id): self
    {
        return new self("No company found with id {$id}.");
    }
}
