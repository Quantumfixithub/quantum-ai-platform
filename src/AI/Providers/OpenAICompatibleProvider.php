<?php

declare(strict_types=1);

namespace QuantumAI\AI\Providers;

use QuantumAI\AI\DTO\AIEmbeddingResponse;
use QuantumAI\AI\DTO\AIHealthStatus;
use QuantumAI\AI\DTO\AIMessageRequest;
use QuantumAI\AI\DTO\AIMessageResponse;
use QuantumAI\AI\Exceptions\AIProviderErrorType;
use QuantumAI\AI\Exceptions\AIProviderException;

/**
 * Several providers (Groq, OpenRouter, LM Studio, and Azure OpenAI to a
 * point) deliberately expose an OpenAI-compatible /chat/completions
 * shape so existing OpenAI tooling works against them with minimal
 * changes. Rather than copy-paste OpenAIProvider three times, this base
 * class holds that shared request/response mapping; subclasses only
 * supply base URL, auth header style, pricing, and capability flags —
 * which is exactly the kind of duplication the interface is meant to
 * let us avoid, per the SRS's "no duplicated code" requirement.
 *
 * This does NOT weaken the abstraction: business logic still only ever
 * sees AIProviderInterface. This class is purely an implementation
 * detail shared by a few concrete providers.
 */
abstract class OpenAICompatibleProvider extends AbstractProvider
{
    abstract protected function chatCompletionsUrl(): string;

    abstract protected function embeddingsUrl(): ?string; // null => provider doesn't support embeddings

    abstract protected function healthCheckUrl(): string;

    /**
     * @return array<string, string>
     */
    abstract protected function authHeaders(): array;

    /**
     * @return array{prompt: float, completion: float}
     */
    abstract protected function pricingFor(string $model): array;

    abstract protected function requiresApiKey(): bool;

    protected function assertApiKeyIfRequired(): void
    {
        if ($this->requiresApiKey() && ($this->config->apiKey === null || $this->config->apiKey === '')) {
            throw new AIProviderException(
                "{$this->getName()} API key is not configured for this tenant.",
                $this->getName(),
                AIProviderErrorType::AuthenticationFailed,
            );
        }
    }

    public function sendMessage(AIMessageRequest $request): AIMessageResponse
    {
        $this->assertApiKeyIfRequired();

        $model = $request->model ?? $this->config->defaultModel;

        $payload = ['model' => $model, 'messages' => $request->messages, 'temperature' => $request->temperature];
        if ($request->maxTokens !== null) {
            $payload['max_tokens'] = $request->maxTokens;
        }

        $start = $this->nowMs();
        $result = $this->http->postJson($this->chatCompletionsUrl(), $this->authHeaders(), $payload);
        $latencyMs = (int) round($this->nowMs() - $start);

        if ($result['error'] !== null) {
            throw new AIProviderException("{$this->getName()} request failed: {$result['error']}", $this->getName(), AIProviderErrorType::Timeout);
        }

        $decoded = $this->decodeJsonOrFail($result['body']);

        if ($result['status'] >= 400) {
            throw $this->mapErrorResponse($result['status'], $decoded);
        }

        $choice = $decoded['choices'][0] ?? null;
        if ($choice === null) {
            throw new AIProviderException("{$this->getName()} response contained no choices.", $this->getName(), AIProviderErrorType::ServerError);
        }

        $promptTokens = (int) ($decoded['usage']['prompt_tokens'] ?? 0);
        $completionTokens = (int) ($decoded['usage']['completion_tokens'] ?? 0);
        $pricing = $this->pricingFor($model);

        return new AIMessageResponse(
            content: (string) ($choice['message']['content'] ?? ''),
            providerName: $this->getName(),
            model: (string) ($decoded['model'] ?? $model),
            promptTokens: $promptTokens,
            completionTokens: $completionTokens,
            estimatedCostUsd: ($promptTokens / 1000) * $pricing['prompt'] + ($completionTokens / 1000) * $pricing['completion'],
            latencyMs: $latencyMs,
            finishReason: (string) ($choice['finish_reason'] ?? 'stop'),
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
        $url = $this->embeddingsUrl();
        if ($url === null) {
            throw new AIProviderException(
                "{$this->getName()} does not support embeddings. Use a different provider for embedDocument().",
                $this->getName(),
                AIProviderErrorType::UnsupportedOperation,
            );
        }

        $this->assertApiKeyIfRequired();

        $model = $options['model'] ?? $this->config->embeddingModel ?? $this->config->defaultModel;

        $start = $this->nowMs();
        $result = $this->http->postJson($url, $this->authHeaders(), ['model' => $model, 'input' => $text]);
        $latencyMs = (int) round($this->nowMs() - $start);

        if ($result['error'] !== null) {
            throw new AIProviderException("{$this->getName()} embedding request failed: {$result['error']}", $this->getName(), AIProviderErrorType::Timeout);
        }

        $decoded = $this->decodeJsonOrFail($result['body']);

        if ($result['status'] >= 400) {
            throw $this->mapErrorResponse($result['status'], $decoded);
        }

        $vector = $decoded['data'][0]['embedding'] ?? null;
        if (!is_array($vector)) {
            throw new AIProviderException("{$this->getName()} embedding response contained no vector.", $this->getName(), AIProviderErrorType::ServerError);
        }

        return new AIEmbeddingResponse(
            vector: $vector,
            providerName: $this->getName(),
            model: $model,
            promptTokens: (int) ($decoded['usage']['prompt_tokens'] ?? 0),
            estimatedCostUsd: 0.0,
            latencyMs: $latencyMs,
        );
    }

    public function healthCheck(): AIHealthStatus
    {
        if ($this->requiresApiKey() && ($this->config->apiKey === null || $this->config->apiKey === '')) {
            return new AIHealthStatus($this->getName(), false, 0, 'No API key configured.');
        }

        $start = $this->nowMs();
        $result = $this->http->get($this->healthCheckUrl(), $this->authHeaders());
        $latencyMs = (int) round($this->nowMs() - $start);

        if ($result['error'] !== null) {
            return new AIHealthStatus($this->getName(), false, $latencyMs, $result['error']);
        }

        if ($result['status'] >= 400) {
            return new AIHealthStatus($this->getName(), false, $latencyMs, "HTTP {$result['status']}");
        }

        return new AIHealthStatus($this->getName(), true, $latencyMs);
    }

    /**
     * @return array<string, mixed>
     */
    protected function decodeJsonOrFail(string $body): array
    {
        $decoded = json_decode($body, true);
        if (!is_array($decoded)) {
            throw new AIProviderException("{$this->getName()} returned a non-JSON or empty response.", $this->getName(), AIProviderErrorType::ServerError);
        }

        return $decoded;
    }

    /**
     * @param array<string, mixed> $decoded
     */
    protected function mapErrorResponse(int $status, array $decoded): AIProviderException
    {
        $message = $decoded['error']['message'] ?? "HTTP {$status} from {$this->getName()}";
        $type = match (true) {
            $status === 401 => AIProviderErrorType::AuthenticationFailed,
            $status === 429 => AIProviderErrorType::RateLimited,
            $status >= 500 => AIProviderErrorType::ServerError,
            $status === 400 => AIProviderErrorType::InvalidRequest,
            default => AIProviderErrorType::Unknown,
        };

        return new AIProviderException((string) $message, $this->getName(), $type);
    }
}
