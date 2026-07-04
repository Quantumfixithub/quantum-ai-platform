<?php

declare(strict_types=1);

namespace QuantumAI\KnowledgeBase\Retrieval;

use QuantumAI\AI\DTO\AIPromptContext;
use QuantumAI\KnowledgeBase\Contracts\VectorStoreInterface;
use QuantumAI\KnowledgeBase\DTO\RetrievedChunk;
use QuantumAI\KnowledgeBase\Embeddings\EmbeddingService;

/**
 * Retrieval-Augmented Generation (RAG) entry point.
 *
 * retrieve() is the only method the rest of the platform calls. It:
 *   1. Embeds the user's query using the same provider as the documents.
 *   2. Finds the top-K most semantically similar chunks.
 *   3. Filters by a minimum similarity threshold (default 0.70) to
 *      avoid injecting irrelevant context that confuses the AI.
 *   4. Returns the chunk texts, ready to be injected into AIPromptContext.
 *
 * buildPromptContext() is the Phase 4 → Phase 3 integration point:
 * the webhook controller / AI queue job calls this after WhatsAppService
 * returns an InboundHandleResult, then passes the AIPromptContext
 * directly to AIProviderManager::generateResponse().
 */
final class RetrievalService
{
    private const DEFAULT_TOP_K = 5;
    private const DEFAULT_MIN_SCORE = 0.70;

    public function __construct(
        private readonly EmbeddingService $embeddings,
        private readonly VectorStoreInterface $store,
    ) {
    }

    /**
     * @return array<int, RetrievedChunk> Ordered by relevance (highest first).
     */
    public function retrieve(string $query, int $tenantId, int $topK = self::DEFAULT_TOP_K, float $minScore = self::DEFAULT_MIN_SCORE): array
    {
        $queryVector = $this->embeddings->embedText($query);
        $candidates = $this->store->search($queryVector, $tenantId, $topK);

        return array_values(array_filter(
            $candidates,
            static fn (RetrievedChunk $c) => $c->similarityScore >= $minScore,
        ));
    }

    /**
     * The critical Phase 3↔4 integration seam. Takes everything produced
     * by WhatsAppService::handleInbound() plus the tenant's configured
     * system prompt, retrieves relevant knowledge, and returns an
     * AIPromptContext that AIProviderManager::generateResponse() accepts
     * directly.
     *
     * @param array<int, array{role: string, content: string}> $conversationHistory
     * @param array<string, mixed> $metadata   e.g. ['tenant_id'=>1, 'conversation_id'=>42]
     */
    public function buildPromptContext(
        string $userMessage,
        string $systemPrompt,
        int $tenantId,
        array $conversationHistory = [],
        array $metadata = [],
        int $topK = self::DEFAULT_TOP_K,
        float $minScore = self::DEFAULT_MIN_SCORE,
    ): AIPromptContext {
        $chunks = $this->retrieve($userMessage, $tenantId, $topK, $minScore);
        $knowledgeTexts = array_map(
            static fn (RetrievedChunk $c) => "[Source: {$c->sourceFileName}]\n{$c->text}",
            $chunks,
        );

        return new AIPromptContext(
            systemPrompt: $systemPrompt,
            userMessage: $userMessage,
            history: $conversationHistory,
            knowledgeChunks: $knowledgeTexts,
            metadata: $metadata,
        );
    }
}
