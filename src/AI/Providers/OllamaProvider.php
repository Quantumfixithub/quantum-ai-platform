<?php

declare(strict_types=1);

namespace QuantumAI\AI\Providers;

use QuantumAI\AI\DTO\AIEmbeddingResponse;
use QuantumAI\AI\DTO\AIHealthStatus;
use QuantumAI\AI\DTO\AIMessageRequest;
use QuantumAI\AI\DTO\AIMessageResponse;
use QuantumAI\AI\DTO\AIProviderCapabilities;
use QuantumAI\AI\Exceptions\AIProviderErrorType;
use QuantumAI\AI\Exceptions\AIProviderException;

/**
 * Ollama, self-hosted. Uses its own native API shape (/api/chat,
 * /api/embeddings) rather than the OpenAI-compatible surface some
 * Ollama versions also expose — implemented natively here so this
 * provider doesn't silently depend on a compatibility layer that may
 * not be enabled on the admin's installation. No authentication, no
 * cost (local hardware), same "last in the failover chain" role as
 * LM Studio, with the same deployment caveat: it must be network-
 * reachable from wherever this platform runs.
 */
final class OllamaProvider extends AbstractProvider
{
    private const DEFAULT_BASE_URL = 'http://localhost:11434';

    public function getName(): string
    {
        return 'ollama';
    }

    public function sendMessage(AIMessageRequest $request): AIMessageResponse
    {
        $model = $request->model ?? $this->config->defaultModel;
        $url = $this->baseUrl() . '/api/chat';

        $payload = [
            'model' => $model,
            'messages' => $request->messages,
            'stream' => false,
            'options' => array_filter([
                'temperature' => $request->temperature,
                'num_predict' => $request->maxTokens,
            ], static fn ($v) => $v !== null),
        ];

        $start = $this->nowMs();
        $result = $this->http->postJson($url, ['Content-Type' => 'application/json'], $payload);
        $latencyMs = (int) round($this->nowMs() - $start);

        if ($result['error'] !== null) {
            throw new AIProviderException(
                "Ollama request failed: {$result['error']} (is Ollama running and reachable at {$this->baseUrl()}?)",
                $this->getName(),
                AIProviderErrorType::Timeout,
            );
        }

        $decoded = $this->decodeJsonOrFail($result['body']);

        if ($result['status'] >= 400) {
            throw $this->mapErrorResponse($result['status'], $decoded);
        }

        $content = $decoded['message']['content'] ?? null;
        if ($content === null) {
            throw new AIProviderException('Ollama response contained no message content.', $this->getName(), AIProviderErrorType::ServerError);
        }

        return new AIMessageResponse(
            content: (string) $content,
            providerName: $this->getName(),
            model: (string) ($decoded['model'] ?? $model),
            promptTokens: (int) ($decoded['prompt_eval_count'] ?? 0),
            completionTokens: (int) ($decoded['eval_count'] ?? 0),
            estimatedCostUsd: 0.0, // local hardware, no per-token billing
            latencyMs: $latencyMs,
            finishReason: ($decoded['done'] ?? false) ? 'stop' : 'incomplete',
            raw: $decoded,
        );
    }

    public function summarize(string $text, array $options = []): AIMessageResponse
    {
        $maxWords = (int) ($options['max_words'] ?? 150);

        return $this->sendMessage(new AIMessageRequest(
            messages: [
                ['role' => 'system', 'content' => "Summarize the following text in no more than {$maxWords} words."],
                ['role' => 'user', 'content' => $text],
            ],
            model: $options['model'] ?? null,
            temperature: 0.3,
        ));
    }

    public function embedDocument(string $text, array $options = []): AIEmbeddingResponse
    {
        $model = $options['model'] ?? $this->config->embeddingModel ?? 'nomic-embed-text';
        $url = $this->baseUrl() . '/api/embeddings';

        $start = $this->nowMs();
        $result = $this->http->postJson($url, ['Content-Type' => 'application/json'], [
            'model' => $model,
            'prompt' => $text,
        ]);
        $latencyMs = (int) round($this->nowMs() - $start);

        if ($result['error'] !== null) {
            throw new AIProviderException("Ollama embedding request failed: {$result['error']}", $this->getName(), AIProviderErrorType::Timeout);
        }

        $decoded = $this->decodeJsonOrFail($result['body']);

        if ($result['status'] >= 400) {
            throw $this->mapErrorResponse($result['status'], $decoded);
        }

        $vector = $decoded['embedding'] ?? null;
        if (!is_array($vector)) {
            throw new AIProviderException('Ollama embedding response contained no vector.', $this->getName(), AIProviderErrorType::ServerError);
        }

        return new AIEmbeddingResponse(
            vector: $vector,
            providerName: $this->getName(),
            model: $model,
            promptTokens: 0,
            estimatedCostUsd: 0.0,
            latencyMs: $latencyMs,
        );
    }

    public function healthCheck(): AIHealthStatus
    {
        $start = $this->nowMs();
        $result = $this->http->get($this->baseUrl() . '/api/tags');
        $latencyMs = (int) round($this->nowMs() - $start);

        if ($result['error'] !== null) {
            return new AIHealthStatus($this->getName(), false, $latencyMs, "{$result['error']} (is Ollama running at {$this->baseUrl()}?)");
        }

        if ($result['status'] >= 400) {
            return new AIHealthStatus($this->getName(), false, $latencyMs, "HTTP {$result['status']}");
        }

        return new AIHealthStatus($this->getName(), true, $latencyMs);
    }

    public function getCapabilities(): AIProviderCapabilities
    {
        return new AIProviderCapabilities(
            providerName: $this->getName(),
            supportedModels: [], // whatever models are `ollama pull`-ed locally; free-text in dashboard
            supportsChat: true,
            supportsEmbeddings: true,
            supportsStreaming: true,
            maxContextTokens: 8192, // varies a lot by model; conservative default
            requiresApiKey: false,
        );
    }

    private function baseUrl(): string
    {
        return $this->config->baseUrl ?? self::DEFAULT_BASE_URL;
    }

    private function decodeJsonOrFail(string $body): array
    {
        $decoded = json_decode($body, true);
        if (!is_array($decoded)) {
            throw new AIProviderException('Ollama returned a non-JSON or empty response.', $this->getName(), AIProviderErrorType::ServerError);
        }

        return $decoded;
    }

    private function mapErrorResponse(int $status, array $decoded): AIProviderException
    {
        $message = $decoded['error'] ?? "HTTP {$status} from Ollama";
        $type = match (true) {
            $status >= 500 => AIProviderErrorType::ServerError,
            $status === 404 => AIProviderErrorType::InvalidRequest, // typically "model not found" — pull it first
            $status === 400 => AIProviderErrorType::InvalidRequest,
            default => AIProviderErrorType::Unknown,
        };

        return new AIProviderException((string) $message, $this->getName(), $type);
    }
}
