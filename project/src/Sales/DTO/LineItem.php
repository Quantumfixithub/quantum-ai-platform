<?php

declare(strict_types=1);

namespace QuantumAI\Sales\DTO;

final class LineItem
{
    public function __construct(
        public readonly string $description,
        public readonly float $quantity,
        public readonly float $unitPrice,
        public readonly float $discountPercent = 0.0,
    ) {
    }

    public function subtotal(): float
    {
        return $this->quantity * $this->unitPrice;
    }

    public function discountAmount(): float
    {
        return $this->subtotal() * ($this->discountPercent / 100);
    }

    public function total(): float
    {
        return $this->subtotal() - $this->discountAmount();
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            description: (string) $data['description'],
            quantity: (float) $data['quantity'],
            unitPrice: (float) $data['unit_price'],
            discountPercent: (float) ($data['discount_percent'] ?? 0),
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'description' => $this->description,
            'quantity' => $this->quantity,
            'unit_price' => $this->unitPrice,
            'discount_percent' => $this->discountPercent,
            'subtotal' => $this->subtotal(),
            'discount_amount' => $this->discountAmount(),
            'total' => $this->total(),
        ];
    }
}
