<?php

declare(strict_types=1);

namespace QuantumAI\Platform\Module;

final class ModuleManifest
{
    public function __construct(
        public readonly string $name,
        public readonly string $displayName,
        public readonly string $version,
        public readonly array $requires,
        public readonly array $provides,
        public readonly bool $isEnabled,
        public readonly bool $isInstalled,
        public readonly ?\DateTimeImmutable $installedAt,
        public readonly string $manifestPath,
    ) {
    }

    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'display_name' => $this->displayName,
            'version' => $this->version,
            'requires' => $this->requires,
            'provides' => $this->provides,
            'is_enabled' => $this->isEnabled,
            'is_installed' => $this->isInstalled,
            'installed_at' => $this->installedAt?->format(DATE_ATOM),
        ];
    }
}
