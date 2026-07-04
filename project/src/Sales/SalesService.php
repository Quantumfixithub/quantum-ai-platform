<?php

declare(strict_types=1);

namespace QuantumAI\Sales;

use QuantumAI\Sales\DTO\DocumentStatus;
use QuantumAI\Sales\DTO\LineItem;
use QuantumAI\Sales\DTO\SalesDocument;
use QuantumAI\Sales\Repositories\SalesDocumentRepository;

final class SalesService
{
    public function __construct(
        private readonly SalesDocumentRepository $documents,
    ) {
    }

    /**
     * @param array<int, LineItem> $lineItems
     */
    public function createQuotation(
        array $lineItems,
        string $currency = 'NGN',
        ?int $customerId = null,
        ?int $leadId = null,
        float $taxPercent = 0.0,
        float $discountPercent = 0.0,
        ?string $notes = null,
        int $validForDays = 30,
    ): SalesDocument {
        $validUntil = new \DateTimeImmutable("+{$validForDays} days");

        $id = $this->documents->create(
            documentType: 'quotation',
            lineItems: $lineItems,
            currency: $currency,
            customerId: $customerId,
            leadId: $leadId,
            taxPercent: $taxPercent,
            discountPercent: $discountPercent,
            notes: $notes,
            validUntil: $validUntil,
        );

        return $this->documents->findById($id)
            ?? throw new \RuntimeException("Document {$id} not found after creation.");
    }

    public function convertQuotationToInvoice(
        int $quotationId,
        int $dueDays = 14,
    ): SalesDocument {
        $quotation = $this->documents->findById($quotationId);
        if ($quotation === null) {
            throw new \RuntimeException("Quotation {$quotationId} not found.");
        }

        // Mark quotation as accepted.
        $this->documents->setStatus($quotationId, DocumentStatus::Accepted);

        $dueAt = new \DateTimeImmutable("+{$dueDays} days");

        $id = $this->documents->create(
            documentType: 'invoice',
            lineItems: $quotation->lineItems,
            currency: $quotation->currency,
            customerId: $quotation->customerId,
            leadId: $quotation->leadId,
            quotationId: $quotationId,
            taxPercent: $quotation->taxPercent,
            discountPercent: $quotation->discountPercent,
            notes: $quotation->notes,
            dueAt: $dueAt,
        );

        return $this->documents->findById($id)
            ?? throw new \RuntimeException("Invoice {$id} not found after creation.");
    }

    public function markInvoicePaid(int $invoiceId, string $paymentReference = ''): SalesDocument
    {
        $this->documents->setStatus($invoiceId, DocumentStatus::Paid);

        if ($paymentReference !== '') {
            $invoice = $this->documents->findById($invoiceId);
            if ($invoice !== null) {
                $meta = $invoice->metadata;
                $meta['payment_reference'] = $paymentReference;
                $meta['paid_at'] = (new \DateTimeImmutable())->format(DATE_ATOM);
                $this->documents->setMetadata($invoiceId, $meta);
            }
        }

        return $this->documents->findById($invoiceId)
            ?? throw new \RuntimeException("Invoice {$invoiceId} not found.");
    }

    public function issueReceipt(int $invoiceId): SalesDocument
    {
        $invoice = $this->documents->findById($invoiceId);
        if ($invoice === null) {
            throw new \RuntimeException("Invoice {$invoiceId} not found.");
        }
        if ($invoice->status !== DocumentStatus::Paid) {
            throw new \RuntimeException("Cannot issue receipt for unpaid invoice {$invoiceId}.");
        }

        $id = $this->documents->create(
            documentType: 'receipt',
            lineItems: $invoice->lineItems,
            currency: $invoice->currency,
            customerId: $invoice->customerId,
            quotationId: $invoice->id,
            taxPercent: $invoice->taxPercent,
            discountPercent: $invoice->discountPercent,
        );
        $this->documents->setStatus($id, DocumentStatus::Paid);

        return $this->documents->findById($id)
            ?? throw new \RuntimeException("Receipt {$id} not found after creation.");
    }

    public function findByNumber(string $number): ?SalesDocument
    {
        return $this->documents->findByNumber($number);
    }

    /** @return array<int, SalesDocument> */
    public function overdueInvoices(): array
    {
        return $this->documents->overdueInvoices();
    }
}
