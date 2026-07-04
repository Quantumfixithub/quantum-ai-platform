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
 * Reference / template provider implementation. Every other provider
 * (Gemini, Anthropic, Groq, OpenRouter, Ollama, LM Studio, Azure OpenAI)
 * follows this exact same shape: same constructor signature (inherited
 * from AbstractProvider), same method set, same error-wrapping
 * discipline. Only the HTTP request shape, auth header, response
 * parsing, and pricing table differ.
 */
final class OpenAIProvider extends AbstractProvider
{
    private const DEFAULT_BASE_URL = 'https://api.openai.com/v1';

    /**
     * USD per 1K tokens, (prompt, completion). Used for estimated cost
     * only — actual billing is governed by OpenAI's invoice, not this
     * platform. Kept here rather than hardcoded inline so it's the one
     * place to update when OpenAI changes pricing.
     */
    private const PRICING = [
        'gpt-4o' => ['prompt' => 0.0025, 'completion' => 0.010],
        'gpt-4o-mini' => ['prompt' => 0.00015, 'completion' => 0.0006],
        'gpt-4-turbo' => ['prompt' => 0.01, 'completion' => 0.03],
        'gpt-3.5-turbo' => ['prompt' => 0.0005, 'completion' => 0.0015],
    ];

    private const EMBEDDING_PRICING = [
        'text-embedding-3-small' => 0.00002,
        'text-embedding-3-large' => 0.00013,
    ];

    public function getName(): string
    {
        return 'openai';
    }

    public function sendMessage(AIMessageRequest $request): AIMessageResponse
    {
        if ($this->config->apiKey === null || $this->config->apiKey === '') {
            throw new AIProviderException(
                'OpenAI API key is not configured for this tenant.',
                $this->getName(),
                AIProviderErrorType::AuthenticationFailed,
            );
        }

        $model = $request->model ?? $this->config->defaultModel;
        $url = ($this->config->baseUrl ?? self::DEFAULT_BASE_URL) . '/chat/completions';

        $payload = [
            'model' => $model,
            'messages' => $request->messages,
            'temperature' => $request->temperature,
        ];
        if ($request->maxTokens !== null) {
            $payload['max_tokens'] = $request->maxTokens;
        }

        $start = $this->nowMs();
        $result = $this->http->postJson($url, $this->authHeaders(), $payload);
        $latencyMs = (int) round($this->nowMs() - $start);

        if ($result['error'] !== null) {
            throw new AIProviderException(
                "OpenAI request failed: {$result['error']}",
                $this->getName(),
                AIProviderErrorType::Timeout,
            );
        }

        $decoded = $this->decodeJsonOrFail($result['body']);

        if ($result['status'] >= 400) {
            throw $this->mapErrorResponse($result['status'], $decoded);
        }

        $choice = $decoded['choices'][0] ?? null;
        if ($choice === null) {
            throw new AIProviderException(
                'OpenAI response contained no choices.',
                $this->getName(),
                AIProviderErrorType::ServerError,
            );
        }

        $promptTokens = (int) ($decoded['usage']['prompt_tokens'] ?? 0);
        $completionTokens = (int) ($decoded['usage']['completion_tokens'] ?? 0);

        return new AIMessageResponse(
            content: (string) ($choice['message']['content'] ?? ''),
            providerName: $this->getName(),
            model: (string) ($decoded['model'] ?? $model),
            promptTokens: $promptTokens,
            completionTokens: $completionTokens,
            estimatedCostUsd: $this->estimateChatCost($model, $promptTokens, $completionTokens),
            latencyMs: $latencyMs,
            finishReason: (string) ($choice['finish_reason'] ?? 'stop'),
            raw: $decoded,
        );
    }

    public function summarize(string $text, array $options = []): AIMessageResponse
    {
        $maxWords = (int) ($options['max_words'] ?? 150);

        $request = new AIMessageRequest(
            messages: [
                ['role' => 'system', 'content' => "Summarize the following text in no more than {$maxWords} words. Be concise and preserve key facts."],
                ['role' => 'user', 'content' => $text],
            ],
            model: $options['model'] ?? null,
            temperature: 0.3,
        );

        return $this->sendMessage($request);
    }

    public function embedDocument(string $text, array $options = []): AIEmbeddingResponse
    {
        if ($this->config->apiKey === null || $this->config->apiKey === '') {
            throw new AIProviderException(
                'OpenAI API key is not configured for this tenant.',
                $this->getName(),
                AIProviderErrorType::AuthenticationFailed,
            );
        }

        $model = $options['model'] ?? $this->config->embeddingModel ?? 'text-embedding-3-small';
        $url = ($this->config->baseUrl ?? self::DEFAULT_BASE_URL) . '/embeddings';

        $start = $this->nowMs();
        $result = $this->http->postJson($url, $this->authHeaders(), [
            'model' => $model,
            'input' => $text,
        ]);
        $latencyMs = (int) round($this->nowMs() - $start);

        if ($result['error'] !== null) {
            throw new AIProviderException(
                "OpenAI embedding request failed: {$result['error']}",
                $this->getName(),
                AIProviderErrorType::Timeout,
            );
        }

        $decoded = $this->decodeJsonOrFail($result['body']);

        if ($result['status'] >= 400) {
            throw $this->mapErrorResponse($result['status'], $decoded);
        }

        $vector = $decoded['data'][0]['embedding'] ?? null;
        if (!is_array($vector)) {
            throw new AIProviderException(
                'OpenAI embedding response contained no vector.',
                $this->getName(),
                AIProviderErrorType::ServerError,
            );
        }

        $promptTokens = (int) ($decoded['usage']['prompt_tokens'] ?? 0);
        $pricePer1k = self::EMBEDDING_PRICING[$model] ?? 0.0001;

        return new AIEmbeddingResponse(
            vector: $vector,
            providerName: $this->getName(),
            model: $model,
            promptTokens: $promptTokens,
            estimatedCostUsd: ($promptTokens / 1000) * $pricePer1k,
            latencyMs: $latencyMs,
        );
    }

    public function healthCheck(): AIHealthStatus
    {
        if ($this->config->apiKey === null || $this->config->apiKey === '') {
            return new AIHealthStatus(
                providerName: $this->getName(),
                healthy: false,
                latencyMs: 0,
                errorMessage: 'No API key configured.',
            );
        }

        $url = ($this->config->baseUrl ?? self::DEFAULT_BASE_URL) . '/models';

        $start = $this->nowMs();
        $result = $this->http->get($url, $this->authHeaders());
        $latencyMs = (int) round($this->nowMs() - $start);

        if ($result['error'] !== null) {
            return new AIHealthStatus(
                providerName: $this->getName(),
                healthy: false,
                latencyMs: $latencyMs,
                errorMessage: $result['error'],
            );
        }

        if ($result['status'] >= 400) {
            $decoded = json_decode($result['body'], true);
            $message = is_array($decoded) ? ($decoded['error']['message'] ?? 'Unknown error') : 'Unknown error';

            return new AIHealthStatus(
                providerName: $this->getName(),
                healthy: false,
                latencyMs: $latencyMs,
                errorMessage: "HTTP {$result['status']}: {$message}",
            );
        }

        return new AIHealthStatus(
            providerName: $this->getName(),
            healthy: true,
            latencyMs: $latencyMs,
        );
    }

    public function getCapabilities(): AIProviderCapabilities
    {
        return new AIProviderCapabilities(
            providerName: $this->getName(),
            supportedModels: array_keys(self::PRICING),
            supportsChat: true,
            supportsEmbeddings: true,
            supportsStreaming: true,
            maxContextTokens: 128000,
            requiresApiKey: true,
        );
    }

    /**
     * @return array<string, string>
     */
    private function authHeaders(): array
    {
        return [
            'Authorization' => 'Bearer ' . $this->config->apiKey,
            'Content-Type' => 'application/json',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeJsonOrFail(string $body): array
    {
        $decoded = json_decode($body, true);
        if (!is_array($decoded)) {
            throw new AIProviderException(
                'OpenAI returned a non-JSON or empty response.',
                $this->getName(),
                AIProviderErrorType::ServerError,
            );
        }

        return $decoded;
    }

    private function mapErrorResponse(int $status, array $decoded): AIProviderException
    {
        $message = $decoded['error']['message'] ?? "HTTP {$status} from OpenAI";
        $type = match (true) {
            $status === 401 => AIProviderErrorType::AuthenticationFailed,
            $status === 429 => AIProviderErrorType::RateLimited,
            $status >= 500 => AIProviderErrorType::ServerError,
            $status === 400 => AIProviderErrorType::InvalidRequest,
            default => AIProviderErrorType::Unknown,
        };

        return new AIProviderException((string) $message, $this->getName(), $type);
    }

    private function estimateChatCost(string $model, int $promptTokens, int $completionTokens): float
    {
        $pricing = self::PRICING[$model] ?? ['prompt' => 0.001, 'completion' => 0.002];

        return ($promptTokens / 1000) * $pricing['prompt'] + ($completionTokens / 1000) * $pricing['completion'];
    }
}
