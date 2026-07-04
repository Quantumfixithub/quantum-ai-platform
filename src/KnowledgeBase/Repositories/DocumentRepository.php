<?php

declare(strict_types=1);

namespace QuantumAI\KnowledgeBase\Repositories;

use QuantumAI\Core\Database\AbstractRepository;
use QuantumAI\KnowledgeBase\DTO\KnowledgeDocument;

final class DocumentRepository extends AbstractRepository
{
    protected function table(): string { return 'knowledge_documents'; }
    protected function tenantColumn(): string { return 'company_id'; }

    public function create(string $originalFileName, string $mimeType, string $storagePath): int
    {
        return (int) $this->insert([
            'original_file_name' => $originalFileName,
            'mime_type' => $mimeType,
            'storage_path' => $storagePath,
            'indexing_status' => 'pending',
            'chunk_count' => 0,
            'created_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
        ]);
    }

    public function setIndexingStatus(int $id, string $status, ?string $errorMessage = null, int $chunkCount = 0): void
    {
        $this->update($id, [
            'indexing_status' => $status,
            'indexing_error' => $errorMessage,
            'chunk_count' => $chunkCount,
            'indexed_at' => $status === 'indexed' ? (new \DateTimeImmutable())->format('Y-m-d H:i:s') : null,
        ]);
    }

    /**
     * @return array<int, KnowledgeDocument>
     */
    public function allIndexed(): array
    {
        return array_map(
            KnowledgeDocument::fromRow(...),
            $this->all(['indexing_status' => 'indexed']),
        );
    }

    public function findById(int $id): ?KnowledgeDocument
    {
        $row = $this->find($id);

        return $row === null ? null : KnowledgeDocument::fromRow($row);
    }
}
