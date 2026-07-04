<?php

declare(strict_types=1);

namespace QuantumAI\AI\DTO;

/**
 * Richer context used by generateResponse() — distinct from a raw
 * AIMessageRequest because it carries the pieces the AI module itself
 * assembles (system/persona prompt, retrieved knowledge base chunks,
 * conversation history) before handing off to a provider.
 */
final class AIPromptContext
{
    /**
     * @param array<int, array{role: string, content: string}> $history
     * @param array<int, string> $knowledgeChunks Retrieved RAG context, already ranked.
     * @param array<string, mixed> $metadata
     */
    public function __construct(
        public readonly string $systemPrompt,
        public readonly string $userMessage,
        public readonly array $history = [],
        public readonly array $knowledgeChunks = [],
        public readonly ?string $model = null,
        public readonly float $temperature = 0.7,
        public readonly ?int $maxTokens = null,
        public readonly array $metadata = [],
    ) {
    }

    /**
     * Flattens this context into the generic message list a provider expects.
     */
    public function toMessageRequest(): AIMessageRequest
    {
        $messages = [];

        $system = $this->systemPrompt;
        if ($this->knowledgeChunks !== []) {
            $system .= "\n\nRelevant knowledge base context:\n" . implode("\n---\n", $this->knowledgeChunks);
        }
        $messages[] = ['role' => 'system', 'content' => $system];

        foreach ($this->history as $turn) {
            $messages[] = $turn;
        }

        $messages[] = ['role' => 'user', 'content' => $this->userMessage];

        return new AIMessageRequest(
            messages: $messages,
            model: $this->model,
            temperature: $this->temperature,
            maxTokens: $this->maxTokens,
            metadata: $this->metadata,
        );
    }
}
