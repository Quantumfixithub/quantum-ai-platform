<?php

declare(strict_types=1);

namespace QuantumAI\KnowledgeBase\DTO;

final class KnowledgeDocument
{
    public function __construct(
        public readonly int $id,
        public readonly int $tenantId,
        public readonly string $originalFileName,
        public readonly string $mimeType,
        public readonly string $storagePath,
        public readonly string $indexingStatus,  // pending|processing|indexed|failed
        public readonly int $chunkCount,
        public readonly \DateTimeImmutable $createdAt,
    ) {
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self(
            id: (int) $row['id'],
            tenantId: (int) $row['company_id'],
            originalFileName: (string) $row['original_file_name'],
            mimeType: (string) $row['mime_type'],
            storagePath: (string) $row['storage_path'],
            indexingStatus: (string) $row['indexing_status'],
            chunkCount: (int) ($row['chunk_count'] ?? 0),
            createdAt: new \DateTimeImmutable((string) $row['created_at']),
        );
    }
}
