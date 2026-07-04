<?php

declare(strict_types=1);

namespace QuantumAI\KnowledgeBase;

use QuantumAI\KnowledgeBase\Chunking\FixedSizeChunker;
use QuantumAI\KnowledgeBase\Contracts\VectorStoreInterface;
use QuantumAI\KnowledgeBase\Embeddings\EmbeddingService;
use QuantumAI\KnowledgeBase\Exceptions\ExtractionException;
use QuantumAI\KnowledgeBase\Exceptions\IndexingException;
use QuantumAI\KnowledgeBase\Extractors\ExtractorFactory;
use QuantumAI\KnowledgeBase\Repositories\DocumentRepository;
use QuantumAI\Tenancy\TenantContext;

/**
 * Orchestrates the complete document indexing pipeline:
 *
 *   ingestDocument()  Upload → persist metadata → queue indexing job
 *   indexDocument()   Extract text → chunk → embed → store vectors
 *                     (called by the queue worker, not inline in the
 *                     request — document upload must return fast)
 *   deleteDocument()  Remove stored file + chunks + metadata
 *   reindex()         Re-embed all docs (used after changing embedding provider)
 *
 * The queue worker hook point is documented in ingestDocument() with the
 * same comment pattern as the WhatsApp webhook controller, since the
 * actual queue is built in Phase 6.
 */
final class KnowledgeBaseService
{
    public function __construct(
        private readonly DocumentRepository $documents,
        private readonly ExtractorFactory $extractors,
        private readonly FixedSizeChunker $chunker,
        private readonly EmbeddingService $embeddings,
        private readonly VectorStoreInterface $store,
        private readonly TenantContext $tenant,
        private readonly string $storageBasePath,
    ) {
    }

    /**
     * Accepts an uploaded file, persists it to storage, records the
     * document in the DB with status 'pending', and dispatches an
     * indexing job to the queue.
     *
     * Returns the new document ID (available immediately for the UI to
     * display with a "processing" spinner).
     *
     * @throws \InvalidArgumentException if the MIME type is unsupported
     */
    public function ingestDocument(
        string $tmpFilePath,
        string $originalFileName,
        string $mimeType,
    ): int {
        // Validate file type before we store anything.
        $this->extractors->getForFile($tmpFilePath, $mimeType);

        $storagePath = $this->persistFile($tmpFilePath, $originalFileName);

        $documentId = $this->documents->create($originalFileName, $mimeType, $storagePath);

        /**
         * === Phase 6 queue hook ===
         * Queue::dispatch(new IndexDocumentJob(
         *     tenantId: $this->tenant->companyId,
         *     documentId: $documentId,
         * ));
         *
         * Until the queue is built, callers can invoke indexDocument()
         * synchronously for the initial dev/test experience.
         */

        return $documentId;
    }

    /**
     * Full pipeline: extract → chunk → embed → store.
     * Runs in a queue worker — expected execution time: seconds to minutes
     * depending on document size and embedding provider latency.
     *
     * @throws ExtractionException
     * @throws IndexingException
     */
    public function indexDocument(int $documentId): void
    {
        $doc = $this->documents->findById($documentId);
        if ($doc === null) {
            throw new IndexingException("Document {$documentId} not found.");
        }

        $this->documents->setIndexingStatus($documentId, 'processing');

        try {
            // 1. Extract text.
            $extractor = $this->extractors->getForFile($doc->storagePath, $doc->mimeType);
            $text = $extractor->extract($doc->storagePath);

            if (trim($text) === '') {
                throw new ExtractionException("Document produced no extractable text: {$doc->originalFileName}");
            }

            // 2. Chunk.
            $chunkTexts = $this->chunker->chunk($text);

            if ($chunkTexts === []) {
                throw new IndexingException("Chunking produced no chunks for document {$documentId}.");
            }

            // 3. Embed.
            $chunks = $this->embeddings->embedChunks($chunkTexts, $documentId, $this->tenant->companyId);

            // 4. Store (clearing old chunks first for idempotent re-indexing).
            $this->store->deleteByDocument($documentId);
            foreach ($chunks as $chunk) {
                $this->store->upsert($chunk);
            }

            $this->documents->setIndexingStatus($documentId, 'indexed', chunkCount: count($chunks));
        } catch (\Throwable $e) {
            $this->documents->setIndexingStatus($documentId, 'failed', errorMessage: $e->getMessage());
            throw $e;
        }
    }

    /**
     * Re-index all indexed documents for this tenant. Used when the
     * tenant switches embedding providers (the new provider produces
     * incomparable vectors, so all must be regenerated).
     */
    public function reindex(): void
    {
        foreach ($this->documents->allIndexed() as $doc) {
            $this->indexDocument($doc->id);
        }
    }

    /**
     * Delete a document: remove from storage, remove chunks, remove record.
     */
    public function deleteDocument(int $documentId): void
    {
        $doc = $this->documents->findById($documentId);
        if ($doc === null) {
            return;
        }

        if (is_file($doc->storagePath)) {
            @unlink($doc->storagePath);
        }

        $this->store->deleteByDocument($documentId);
        $this->documents->delete($documentId);
    }

    private function persistFile(string $tmpPath, string $originalFileName): string
    {
        $ext = strtolower(pathinfo($originalFileName, PATHINFO_EXTENSION));
        $dir = rtrim($this->storageBasePath, '/') . '/' . $this->tenant->companyId . '/knowledge/';

        if (!is_dir($dir)) {
            mkdir($dir, 0750, recursive: true);
        }

        $fileName = date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $dest = $dir . $fileName;

        if (!move_uploaded_file($tmpPath, $dest) && !rename($tmpPath, $dest)) {
            throw new \RuntimeException("Failed to move uploaded file to storage: {$dest}");
        }

        return $dest;
    }
}
