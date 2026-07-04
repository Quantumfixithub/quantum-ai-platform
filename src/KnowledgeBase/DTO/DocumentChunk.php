<?php

declare(strict_types=1);

namespace QuantumAI\KnowledgeBase\DTO;

final class DocumentChunk
{
    /**
     * @param array<int, float> $embedding
     */
    public function __construct(
        public readonly int $documentId,
        public readonly int $tenantId,
        public readonly int $chunkIndex,
        public readonly string $text,
        public readonly array $embedding,
        public readonly string $embeddingModel,
        public readonly string $embeddingProvider,
    ) {
    }
}
