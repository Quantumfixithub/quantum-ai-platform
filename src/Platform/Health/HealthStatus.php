<?php

declare(strict_types=1);

namespace QuantumAI\Platform\Health;

final class HealthStatus
{
    public function __construct(
        public readonly string $name,
        public readonly bool $healthy,
        public readonly string $detail = '',
        public readonly ?int $numericValue = null,
        public readonly bool $warning = false,
        public readonly \DateTimeImmutable $checkedAt = new \DateTimeImmutable(),
    ) {
    }

    public function level(): string
    {
        if ($this->healthy && !$this->warning) return 'ok';
        if ($this->healthy && $this->warning) return 'warn';

        return 'error';
    }

    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'level' => $this->level(),
            'healthy' => $this->healthy,
            'warning' => $this->warning,
            'detail' => $this->detail,
            'numeric_value' => $this->numericValue,
            'checked_at' => $this->checkedAt->format(DATE_ATOM),
        ];
    }
}
