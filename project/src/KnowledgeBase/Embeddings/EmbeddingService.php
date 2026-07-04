<?php

declare(strict_types=1);

namespace QuantumAI\KnowledgeBase\Embeddings;

use QuantumAI\AI\AIProviderManager;
use QuantumAI\KnowledgeBase\DTO\DocumentChunk;
use QuantumAI\KnowledgeBase\Exceptions\IndexingException;

/**
 * Generates vector embeddings for text chunks using whatever AI provider
 * is configured for the tenant (via AIProviderManager). The Knowledge
 * Base module never calls an embedding API directly — it goes through
 * the same provider abstraction layer as chat responses.
 *
 * Important: embeddings from different providers/models are NOT
 * comparable. The embedding_model and embedding_provider are stored on
 * every chunk (see DocumentChunk DTO and knowledge_chunks schema).
 * If a tenant changes their embedding provider, existing chunks must be
 * re-indexed — KnowledgeBaseService::reindex() handles this.
 */
final class EmbeddingService
{
    public function __construct(
        private readonly AIProviderManager $ai,
    ) {
    }

    /**
     * Embed a single text string. Used for query embedding at retrieval time.
     *
     * @return array<int, float>
     * @throws IndexingException
     */
    public function embedText(string $text): array
    {
        try {
            $response = $this->ai->embedDocument($text);

            return $response->vector;
        } catch (\Throwable $e) {
            throw new IndexingException(
                "Failed to generate embedding: {$e->getMessage()}",
                previous: $e,
            );
        }
    }

    /**
     * Embed a full set of chunk texts, returning DocumentChunk objects
     * with vectors populated. Batches requests to avoid hammering the
     * API — embeddings are called one-at-a-time here for simplicity and
     * provider compatibility; the queue (Phase 6) handles concurrency by
     * running multiple workers rather than batching within one call.
     *
     * @param array<int, string> $texts
     * @param int $documentId
     * @param int $tenantId
     * @return array<int, DocumentChunk>
     * @throws IndexingException
     */
    public function embedChunks(array $texts, int $documentId, int $tenantId): array
    {
        $chunks = [];

        foreach ($texts as $index => $text) {
            try {
                $response = $this->ai->embedDocument($text);
                $chunks[] = new DocumentChunk(
                    documentId: $documentId,
                    tenantId: $tenantId,
                    chunkIndex: $index,
                    text: $text,
                    embedding: $response->vector,
                    embeddingModel: $response->model,
                    embeddingProvider: $response->providerName,
                );
            } catch (\Throwable $e) {
                throw new IndexingException(
                    "Failed to embed chunk {$index} of document {$documentId}: {$e->getMessage()}",
                    previous: $e,
                );
            }
        }

        return $chunks;
    }
}
