<?php

declare(strict_types=1);

namespace QuantumAI\KnowledgeBase\Retrieval;

use QuantumAI\KnowledgeBase\Contracts\VectorStoreInterface;
use QuantumAI\KnowledgeBase\DTO\DocumentChunk;
use QuantumAI\KnowledgeBase\DTO\RetrievedChunk;

/**
 * MySQL-backed vector store. Embeddings are stored as JSON arrays in a
 * MEDIUMTEXT column (typically 1,536 floats for OpenAI text-embedding-3-small,
 * serialised to ~12 KB of JSON per chunk — fine for MySQL's row size limits).
 *
 * Similarity search strategy: load candidate chunks for the tenant into
 * PHP, compute cosine similarity against the query vector, return the
 * top K. This is O(n) per query, which is acceptable for knowledge bases
 * up to ~50K chunks per tenant (typical ceiling: a few hundred documents).
 * Beyond that, the VectorStoreInterface swap point lets you replace this
 * with Pinecone, Qdrant, pgvector, etc. without touching anything above
 * the interface boundary.
 *
 * Performance note: tenant isolation via the `company_id` index means
 * MySQL only loads that tenant's chunks, not every chunk across all
 * tenants — so the O(n) scan is bounded by one tenant's data, not the
 * whole platform.
 */
class MysqlVectorStore implements VectorStoreInterface
{
    public function __construct(
        private readonly \PDO $db,
    ) {
    }

    public function upsert(DocumentChunk $chunk): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO knowledge_chunks
                (company_id, document_id, chunk_index, chunk_text, embedding_json,
                 embedding_model, embedding_provider, created_at)
             VALUES
                (:company_id, :document_id, :chunk_index, :text, :embedding,
                 :model, :provider, NOW())
             ON DUPLICATE KEY UPDATE
                chunk_text = VALUES(chunk_text),
                embedding_json = VALUES(embedding_json),
                embedding_model = VALUES(embedding_model),
                embedding_provider = VALUES(embedding_provider)',
        );

        $stmt->execute([
            'company_id' => $chunk->tenantId,
            'document_id' => $chunk->documentId,
            'chunk_index' => $chunk->chunkIndex,
            'text' => $chunk->text,
            'embedding' => json_encode($chunk->embedding, JSON_THROW_ON_ERROR),
            'model' => $chunk->embeddingModel,
            'provider' => $chunk->embeddingProvider,
        ]);
    }

    public function deleteByDocument(int $documentId): void
    {
        $stmt = $this->db->prepare('DELETE FROM knowledge_chunks WHERE document_id = :doc_id');
        $stmt->execute(['doc_id' => $documentId]);
    }

    public function search(array $queryVector, int $tenantId, int $topK = 5): array
    {
        // Load all chunks for this tenant (bounded by tenant isolation).
        $stmt = $this->db->prepare(
            'SELECT kc.chunk_index, kc.chunk_text, kc.embedding_json,
                    kc.document_id, kd.original_file_name
             FROM knowledge_chunks kc
             JOIN knowledge_documents kd ON kd.id = kc.document_id
             WHERE kc.company_id = :company_id
               AND kd.indexing_status = "indexed"
             ORDER BY kc.document_id, kc.chunk_index',
        );
        $stmt->execute(['company_id' => $tenantId]);
        $rows = $stmt->fetchAll();

        if ($rows === []) {
            return [];
        }

        // Score all chunks.
        $scored = [];
        foreach ($rows as $row) {
            $chunkVector = json_decode((string) $row['embedding_json'], true);
            if (!is_array($chunkVector)) {
                continue;
            }
            $score = $this->cosineSimilarity($queryVector, $chunkVector);
            $scored[] = [
                'score' => $score,
                'document_id' => (int) $row['document_id'],
                'chunk_index' => (int) $row['chunk_index'],
                'text' => (string) $row['chunk_text'],
                'file_name' => (string) $row['original_file_name'],
            ];
        }

        // Sort descending by score and take top K.
        usort($scored, static fn (array $a, array $b) => $b['score'] <=> $a['score']);
        $scored = array_slice($scored, 0, $topK);

        return array_map(static fn (array $s) => new RetrievedChunk(
            documentId: $s['document_id'],
            chunkIndex: $s['chunk_index'],
            text: $s['text'],
            similarityScore: $s['score'],
            sourceFileName: $s['file_name'],
        ), $scored);
    }

    /**
     * Cosine similarity: dot(a, b) / (|a| * |b|).
     * Returns 0.0 on zero-length vectors to avoid division by zero.
     *
     * @param array<int, float> $a
     * @param array<int, float> $b
     */
    private function cosineSimilarity(array $a, array $b): float
    {
        $dot = 0.0;
        $magA = 0.0;
        $magB = 0.0;
        $len = min(count($a), count($b));

        for ($i = 0; $i < $len; $i++) {
            $dot += $a[$i] * $b[$i];
            $magA += $a[$i] ** 2;
            $magB += $b[$i] ** 2;
        }

        $magA = sqrt($magA);
        $magB = sqrt($magB);

        if ($magA === 0.0 || $magB === 0.0) {
            return 0.0;
        }

        return $dot / ($magA * $magB);
    }
}
