<?php

declare(strict_types=1);

namespace QuantumAI\Sales\DTO;

/**
 * Shared structure for Quotations and Invoices. They differ only in
 * their document number prefix (QUO vs INV) and lifecycle status set.
 * Using a single class with a $type discriminator avoids duplicating
 * ~20 identical fields across two DTO classes.
 */
final class SalesDocument
{
    /**
     * @param array<int, LineItem> $lineItems
     * @param array<string, mixed> $metadata  e.g. payment_link, payment_gateway_ref
     */
    public function __construct(
        public readonly int $id,
        public readonly int $tenantId,
        public readonly string $documentType, // 'quotation' | 'invoice' | 'receipt'
        public readonly string $documentNumber,
        public readonly ?int $customerId,
        public readonly ?int $leadId,
        public readonly ?int $quotationId,   // set on invoice converted from a quotation
        public readonly string $currency,
        public readonly array $lineItems,
        public readonly float $taxPercent,
        public readonly float $discountPercent,
        public readonly ?string $notes,
        public readonly DocumentStatus $status,
        public readonly ?\DateTimeImmutable $validUntil,
        public readonly ?\DateTimeImmutable $dueAt,
        public readonly ?\DateTimeImmutable $paidAt,
        public readonly array $metadata,
        public readonly \DateTimeImmutable $createdAt,
    ) {
    }

    public function subtotal(): float
    {
        return array_sum(array_map(static fn (LineItem $l) => $l->total(), $this->lineItems));
    }

    public function discountAmount(): float
    {
        return $this->subtotal() * ($this->discountPercent / 100);
    }

    public function taxableAmount(): float
    {
        return $this->subtotal() - $this->discountAmount();
    }

    public function taxAmount(): float
    {
        return $this->taxableAmount() * ($this->taxPercent / 100);
    }

    public function grandTotal(): float
    {
        return $this->taxableAmount() + $this->taxAmount();
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        $lineItemsRaw = json_decode((string) ($row['line_items_json'] ?? '[]'), true) ?? [];
        $lineItems = array_map(LineItem::fromArray(...), $lineItemsRaw);

        return new self(
            id: (int) $row['id'],
            tenantId: (int) $row['company_id'],
            documentType: (string) $row['document_type'],
            documentNumber: (string) $row['document_number'],
            customerId: isset($row['customer_id']) ? (int) $row['customer_id'] : null,
            leadId: isset($row['lead_id']) ? (int) $row['lead_id'] : null,
            quotationId: isset($row['quotation_id']) ? (int) $row['quotation_id'] : null,
            currency: (string) ($row['currency'] ?? 'NGN'),
            lineItems: $lineItems,
            taxPercent: (float) ($row['tax_percent'] ?? 0),
            discountPercent: (float) ($row['discount_percent'] ?? 0),
            notes: $row['notes'] ?? null,
            status: DocumentStatus::from((string) ($row['status'] ?? 'draft')),
            validUntil: isset($row['valid_until']) ? new \DateTimeImmutable((string) $row['valid_until']) : null,
            dueAt: isset($row['due_at']) ? new \DateTimeImmutable((string) $row['due_at']) : null,
            paidAt: isset($row['paid_at']) ? new \DateTimeImmutable((string) $row['paid_at']) : null,
            metadata: json_decode((string) ($row['metadata_json'] ?? '{}'), true) ?? [],
            createdAt: new \DateTimeImmutable((string) $row['created_at']),
        );
    }

    /** @return array<string, mixed> */
    public function toSummaryArray(): array
    {
        return [
            'id' => $this->id,
            'document_number' => $this->documentNumber,
            'document_type' => $this->documentType,
            'currency' => $this->currency,
            'subtotal' => round($this->subtotal(), 2),
            'discount_amount' => round($this->discountAmount(), 2),
            'tax_amount' => round($this->taxAmount(), 2),
            'grand_total' => round($this->grandTotal(), 2),
            'status' => $this->status->value,
            'created_at' => $this->createdAt->format(DATE_ATOM),
        ];
    }
}
