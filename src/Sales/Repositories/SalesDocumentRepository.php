<?php

declare(strict_types=1);

namespace QuantumAI\Sales\Repositories;

use QuantumAI\Core\Database\AbstractRepository;
use QuantumAI\Sales\DTO\DocumentStatus;
use QuantumAI\Sales\DTO\LineItem;
use QuantumAI\Sales\DTO\SalesDocument;

final class SalesDocumentRepository extends AbstractRepository
{
    protected function table(): string { return 'sales_documents'; }
    protected function tenantColumn(): string { return 'company_id'; }

    /**
     * @param array<int, LineItem> $lineItems
     */
    public function create(
        string $documentType,
        array $lineItems,
        string $currency = 'NGN',
        ?int $customerId = null,
        ?int $leadId = null,
        ?int $quotationId = null,
        float $taxPercent = 0.0,
        float $discountPercent = 0.0,
        ?string $notes = null,
        ?\DateTimeImmutable $validUntil = null,
        ?\DateTimeImmutable $dueAt = null,
    ): int {
        $docNumber = $this->generateDocumentNumber($documentType);

        return (int) $this->insert([
            'document_type' => $documentType,
            'document_number' => $docNumber,
            'customer_id' => $customerId,
            'lead_id' => $leadId,
            'quotation_id' => $quotationId,
            'currency' => $currency,
            'line_items_json' => json_encode(array_map(
                static fn (LineItem $l) => $l->toArray(), $lineItems,
            ), JSON_THROW_ON_ERROR),
            'tax_percent' => $taxPercent,
            'discount_percent' => $discountPercent,
            'notes' => $notes,
            'status' => DocumentStatus::Draft->value,
            'valid_until' => $validUntil?->format('Y-m-d H:i:s'),
            'due_at' => $dueAt?->format('Y-m-d H:i:s'),
            'metadata_json' => '{}',
            'created_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
        ]);
    }

    public function findById(int $id): ?SalesDocument
    {
        $row = $this->find($id);

        return $row === null ? null : SalesDocument::fromRow($row);
    }

    public function findByNumber(string $number): ?SalesDocument
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM sales_documents WHERE document_number = :num AND company_id = :cid LIMIT 1',
        );
        $stmt->execute(['num' => $number, 'cid' => $this->tenant->companyId]);
        $row = $stmt->fetch();

        return $row === false ? null : SalesDocument::fromRow($row);
    }

    public function setStatus(int $id, DocumentStatus $status, array $extraFields = []): void
    {
        $data = array_merge(['status' => $status->value], $extraFields);
        if ($status === DocumentStatus::Paid) {
            $data['paid_at'] = (new \DateTimeImmutable())->format('Y-m-d H:i:s');
        }
        parent::update($id, $data);
    }

    public function setMetadata(int $id, array $metadata): void
    {
        parent::update($id, ['metadata_json' => json_encode($metadata, JSON_THROW_ON_ERROR)]);
    }

    /** @return array<int, SalesDocument> */
    public function byCustomer(int $customerId, string $type): array
    {
        $rows = $this->all(['customer_id' => $customerId, 'document_type' => $type]);

        return array_map(SalesDocument::fromRow(...), $rows);
    }

    /** @return array<int, SalesDocument> */
    public function overdueInvoices(): array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM sales_documents
             WHERE company_id = :cid AND document_type = 'invoice'
             AND due_at < NOW() AND status NOT IN ('paid','cancelled')",
        );
        $stmt->execute(['cid' => $this->tenant->companyId]);

        return array_map(SalesDocument::fromRow(...), $stmt->fetchAll());
    }

    private function generateDocumentNumber(string $type): string
    {
        $prefix = match ($type) {
            'quotation' => 'QUO',
            'invoice' => 'INV',
            'receipt' => 'RCP',
            default => strtoupper(substr($type, 0, 3)),
        };
        $date = date('Ymd');
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) AS c FROM sales_documents
             WHERE company_id = :cid AND document_type = :type AND document_number LIKE :prefix",
        );
        $stmt->execute([
            'cid' => $this->tenant->companyId,
            'type' => $type,
            'prefix' => "{$prefix}-{$date}-%",
        ]);
        $count = (int) $stmt->fetch()['c'];

        return sprintf('%s-%s-%04d', $prefix, $date, $count + 1);
    }
}
