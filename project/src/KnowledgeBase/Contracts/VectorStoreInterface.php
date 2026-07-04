<?php

declare(strict_types=1);

namespace QuantumAI\KnowledgeBase\Contracts;

use QuantumAI\KnowledgeBase\DTO\DocumentChunk;
use QuantumAI\KnowledgeBase\DTO\RetrievedChunk;

/**
 * Storage and similarity-search abstraction for document embeddings.
 *
 * Phase 4 ships a MySQL implementation (MysqlVectorStore) that stores
 * vectors as JSON and performs cosine similarity in PHP — practical for
 * knowledge bases up to ~50K chunks per tenant at acceptable latency.
 *
 * Implementing this interface with Pinecone, Qdrant, pgvector, or any
 * dedicated vector database is a drop-in replacement with no changes
 * to the retrieval or embedding services above this boundary.
 */
interface VectorStoreInterface
{
    /**
     * Persist a chunk and its embedding vector.
     */
    public function upsert(DocumentChunk $chunk): void;

    /**
     * Remove all chunks belonging to a document (called before
     * re-indexing or when a document is deleted).
     */
    public function deleteByDocument(int $documentId): void;

    /**
     * Return the top $topK chunks most similar to $queryVector,
     * scoped to the given tenant, ordered by descending similarity.
     *
     * @param array<int, float> $queryVector
     * @return array<int, RetrievedChunk>
     */
    public function search(array $queryVector, int $tenantId, int $topK = 5): array;
}
