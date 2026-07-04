<?php

declare(strict_types=1);

namespace QuantumAI\Platform\Backup;

final class BackupResult
{
    public function __construct(
        public readonly string $path,
        public readonly string $fileName,
        public readonly int $sizeBytes,
        public readonly string $type,
        public readonly \DateTimeImmutable $createdAt = new \DateTimeImmutable(),
    ) {
    }

    public function sizeMb(): float
    {
        return round($this->sizeBytes / 1024 / 1024, 2);
    }
}
