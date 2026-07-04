<?php

declare(strict_types=1);

namespace QuantumAI\AI\Contracts;

use QuantumAI\AI\DTO\AIEmbeddingResponse;
use QuantumAI\AI\DTO\AIHealthStatus;
use QuantumAI\AI\DTO\AIMessageRequest;
use QuantumAI\AI\DTO\AIMessageResponse;
use QuantumAI\AI\DTO\AIPromptContext;
use QuantumAI\AI\DTO\AIProviderCapabilities;
use QuantumAI\AI\Exceptions\AIProviderException;

/**
 * The ONLY contract the rest of the application is allowed to depend on
 * for AI functionality. No controller, service, or module outside of
 * src/AI/Providers/* may reference a provider's SDK or HTTP client
 * directly — they depend on this interface (or on AIProviderManager,
 * which itself depends only on this interface).
 *
 * Implementations must:
 *  - never throw a provider-SDK-specific exception across this boundary;
 *    wrap all failures in AIProviderException.
 *  - always populate cost/token/latency fields on responses, even if
 *    estimated, so cost control (CostGuard) and dashboards stay accurate.
 *  - be stateless / safe to reuse across requests (no per-request mutable
 *    state stored on $this).
 */
interface AIProviderInterface
{
    /**
     * Identifier used in config, logs, and the dashboard (e.g. "openai").
     */
    public function getName(): string;

    /**
     * Low-level: send a fully-formed message list and get a response back.
     *
     * @throws AIProviderException
     */
    public function sendMessage(AIMessageRequest $request): AIMessageResponse;

    /**
     * Higher-level: build a response from system prompt + history +
     * retrieved knowledge base context. Default implementation simply
     * flattens the context and calls sendMessage(), but providers may
     * override if they have a more efficient native path.
     *
     * @throws AIProviderException
     */
    public function generateResponse(AIPromptContext $context): AIMessageResponse;

    /**
     * Summarize an arbitrary block of text.
     *
     * @param array<string, mixed> $options e.g. ['max_words' => 150]
     * @throws AIProviderException
     */
    public function summarize(string $text, array $options = []): AIMessageResponse;

    /**
     * Generate a vector embedding for a piece of text (used for RAG
     * indexing of the knowledge base). Providers that don't support
     * embeddings must throw AIProviderException with a clear message
     * rather than silently failing — callers check getCapabilities()
     * first to avoid relying on this.
     *
     * @param array<string, mixed> $options
     * @throws AIProviderException
     */
    public function embedDocument(string $text, array $options = []): AIEmbeddingResponse;

    /**
     * Lightweight connectivity/auth check. Must not throw — failures are
     * reported via AIHealthStatus::$healthy = false so the caller (e.g.
     * AIProviderManager, or the "Test Connection" button in the dashboard)
     * can handle it without a try/catch.
     */
    public function healthCheck(): AIHealthStatus;

    /**
     * Static-ish description of what this provider supports, so the
     * manager and dashboard can make decisions (e.g. skip embedDocument()
     * for a provider that doesn't support it) without trial and error.
     */
    public function getCapabilities(): AIProviderCapabilities;
}
