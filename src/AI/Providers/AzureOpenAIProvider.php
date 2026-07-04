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
 * Azure OpenAI. Body shape matches OpenAI's chat completions, but the
 * URL is resource+deployment specific
 * (https://{resource}.openai.azure.com/openai/deployments/{deployment}/chat/completions?api-version=...)
 * and auth is an 'api-key' header rather than 'Authorization: Bearer'.
 * Because routing is per-deployment rather than per-model, this
 * provider expects $config->baseUrl to already be the full resource URL
 * (e.g. https://my-resource.openai.azure.com) and uses
 * $config->extra['deployment'] / $config->extra['api_version'] for the
 * rest — both populated from tenant_ai_providers.base_url_override and
 * an extra JSON config column when the dashboard screen for this
 * provider is built. Implemented now, marked inactive in the provider
 * catalog (per SRS: "Future Ready"), so it's available the moment a
 * tenant needs it without further code changes.
 */
final class AzureOpenAIProvider extends AbstractProvider
{
    private const DEFAULT_API_VERSION = '2024-08-01-preview';

    // USD per 1K tokens, approximate — Azure pricing tracks OpenAI's base models closely but is region/contract dependent; confirm before relying on this for billing.
    private const PRICING = [
        'gpt-4o' => ['prompt' => 0.0025, 'completion' => 0.010],
        'gpt-4o-mini' => ['prompt' => 0.00015, 'completion' => 0.0006],
    ];

    public function getName(): string
    {
        return 'azure_openai';
    }

    public function sendMessage(AIMessageRequest $request): AIMessageResponse
    {
        $this->assertConfigured();

        $model = $request->model ?? $this->config->defaultModel;
        $url = $this->chatUrl();

        $payload = ['messages' => $request->messages, 'temperature' => $request->temperature];
        if ($request->maxTokens !== null) {
            $payload['max_tokens'] = $request->maxTokens;
        }

        $start = $this->nowMs();
        $result = $this->http->postJson($url, $this->authHeaders(), $payload);
        $latencyMs = (int) round($this->nowMs() - $start);

        if ($result['error'] !== null) {
            throw new AIProviderException("Azure OpenAI request failed: {$result['error']}", $this->getName(), AIProviderErrorType::Timeout);
        }

        $decoded = $this->decodeJsonOrFail($result['body']);

        if ($result['status'] >= 400) {
            throw $this->mapErrorResponse($result['status'], $decoded);
        }

        $choice = $decoded['choices'][0] ?? null;
        if ($choice === null) {
            throw new AIProviderException('Azure OpenAI response contained no choices.', $this->getName(), AIProviderErrorType::ServerError);
        }

        $promptTokens = (int) ($decoded['usage']['prompt_tokens'] ?? 0);
        $completionTokens = (int) ($decoded['usage']['completion_tokens'] ?? 0);

        return new AIMessageResponse(
            content: (string) ($choice['message']['content'] ?? ''),
            providerName: $this->getName(),
            model: $model,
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
        $this->assertConfigured();

        $deployment = $options['embedding_deployment'] ?? $this->config->extra['embedding_deployment'] ?? null;
        if ($deployment === null) {
            throw new AIProviderException(
                'No embedding deployment configured for this Azure OpenAI tenant.',
                $this->getName(),
                AIProviderErrorType::UnsupportedOperation,
            );
        }

        $url = rtrim((string) $this->config->baseUrl, '/')
            . "/openai/deployments/{$deployment}/embeddings?api-version=" . $this->apiVersion();

        $start = $this->nowMs();
        $result = $this->http->postJson($url, $this->authHeaders(), ['input' => $text]);
        $latencyMs = (int) round($this->nowMs() - $start);

        if ($result['error'] !== null) {
            throw new AIProviderException("Azure OpenAI embedding request failed: {$result['error']}", $this->getName(), AIProviderErrorType::Timeout);
        }

        $decoded = $this->decodeJsonOrFail($result['body']);

        if ($result['status'] >= 400) {
            throw $this->mapErrorResponse($result['status'], $decoded);
        }

        $vector = $decoded['data'][0]['embedding'] ?? null;
        if (!is_array($vector)) {
            throw new AIProviderException('Azure OpenAI embedding response contained no vector.', $this->getName(), AIProviderErrorType::ServerError);
        }

        return new AIEmbeddingResponse(
            vector: $vector,
            providerName: $this->getName(),
            model: (string) $deployment,
            promptTokens: (int) ($decoded['usage']['prompt_tokens'] ?? 0),
            estimatedCostUsd: 0.0,
            latencyMs: $latencyMs,
        );
    }

    public function healthCheck(): AIHealthStatus
    {
        if ($this->config->apiKey === null || $this->config->apiKey === '' || $this->config->baseUrl === null) {
            return new AIHealthStatus($this->getName(), false, 0, 'Azure OpenAI requires both an API key and a resource base URL.');
        }

        if (($this->config->extra['deployment'] ?? null) === null) {
            return new AIHealthStatus($this->getName(), false, 0, "No deployment name configured (set config->extra['deployment']).");
        }

        $start = $this->nowMs();
        $result = $this->http->postJson($this->chatUrl(), $this->authHeaders(), [
            'messages' => [['role' => 'user', 'content' => 'ping']],
            'max_tokens' => 1,
        ]);
        $latencyMs = (int) round($this->nowMs() - $start);

        if ($result['error'] !== null) {
            return new AIHealthStatus($this->getName(), false, $latencyMs, $result['error']);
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
            supportedModels: array_keys(self::PRICING),
            supportsChat: true,
            supportsEmbeddings: true,
            supportsStreaming: true,
            maxContextTokens: 128000,
            requiresApiKey: true,
        );
    }

    private function chatUrl(): string
    {
        $deployment = $this->config->extra['deployment'] ?? $this->config->defaultModel;

        return rtrim((string) $this->config->baseUrl, '/')
            . "/openai/deployments/{$deployment}/chat/completions?api-version=" . $this->apiVersion();
    }

    private function apiVersion(): string
    {
        return (string) ($this->config->extra['api_version'] ?? self::DEFAULT_API_VERSION);
    }

    private function assertConfigured(): void
    {
        if ($this->config->apiKey === null || $this->config->apiKey === '') {
            throw new AIProviderException('Azure OpenAI API key is not configured for this tenant.', $this->getName(), AIProviderErrorType::AuthenticationFailed);
        }
        if ($this->config->baseUrl === null || $this->config->baseUrl === '') {
            throw new AIProviderException('Azure OpenAI resource base URL is not configured for this tenant.', $this->getName(), AIProviderErrorType::InvalidRequest);
        }
    }

    private function authHeaders(): array
    {
        return [
            'api-key' => (string) $this->config->apiKey,
            'Content-Type' => 'application/json',
        ];
    }

    private function decodeJsonOrFail(string $body): array
    {
        $decoded = json_decode($body, true);
        if (!is_array($decoded)) {
            throw new AIProviderException('Azure OpenAI returned a non-JSON or empty response.', $this->getName(), AIProviderErrorType::ServerError);
        }

        return $decoded;
    }

    private function mapErrorResponse(int $status, array $decoded): AIProviderException
    {
        $message = $decoded['error']['message'] ?? "HTTP {$status} from Azure OpenAI";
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
        $pricing = self::PRICING[$model] ?? ['prompt' => 0.002, 'completion' => 0.008];

        return ($promptTokens / 1000) * $pricing['prompt'] + ($completionTokens / 1000) * $pricing['completion'];
    }
}
