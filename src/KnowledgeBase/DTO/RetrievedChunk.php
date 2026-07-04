<?php

declare(strict_types=1);

namespace QuantumAI\KnowledgeBase\DTO;

final class RetrievedChunk
{
    public function __construct(
        public readonly int $documentId,
        public readonly int $chunkIndex,
        public readonly string $text,
        public readonly float $similarityScore,  // 0.0–1.0, higher = more relevant
        public readonly string $sourceFileName,
    ) {
    }
}
