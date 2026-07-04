<?php

declare(strict_types=1);

namespace QuantumAI\Platform\Install;

final class CheckResult
{
    public function __construct(
        public readonly string $label,
        public readonly bool $passed,
        public readonly bool $required,
        public readonly string $detail = '',
    ) {
    }

    public function status(): string
    {
        if ($this->passed) return 'pass';

        return $this->required ? 'fail' : 'warn';
    }

    public function toArray(): array
    {
        return [
            'label' => $this->label,
            'status' => $this->status(),
            'passed' => $this->passed,
            'required' => $this->required,
            'detail' => $this->detail,
        ];
    }
}
