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
 * Anthropic Claude, via /v1/messages. Two bridging differences from the
 * OpenAI shape: auth is an 'x-api-key' header (+ 'anthropic-version'),
 * not a Bearer token, and the system prompt is a top-level 'system'
 * field rather than a message with role 'system'. Anthropic has no
 * embeddings endpoint, so embedDocument() throws a clearly-typed
 * UnsupportedOperation error rather than pretending to support it —
 * callers should check getCapabilities()->supportsEmbeddings first.
 */
final class AnthropicProvider extends AbstractProvider
{
    private const DEFAULT_BASE_URL = 'https://api.anthropic.com/v1';
    private const ANTHROPIC_VERSION = '2023-06-01';

    // USD per 1K tokens, approximate — confirm against current Anthropic pricing before relying on this for billing.
    private const PRICING = [
        'claude-opus-4-6' => ['prompt' => 0.015, 'completion' => 0.075],
        'claude-sonnet-4-6' => ['prompt' => 0.003, 'completion' => 0.015],
        'claude-haiku-4-5-20251001' => ['prompt' => 0.0008, 'completion' => 0.004],
    ];

    public function getName(): string
    {
        return 'anthropic';
    }

    public function sendMessage(AIMessageRequest $request): AIMessageResponse
    {
        $this->assertApiKey();

        $model = $request->model ?? $this->config->defaultModel;
        $url = $this->baseUrl() . '/messages';

        [$systemPrompt, $messages] = $this->toAnthropicShape($request->messages);

        $payload = array_filter([
            'model' => $model,
            'messages' => $messages,
            'system' => $systemPrompt,
            'temperature' => $request->temperature,
            'max_tokens' => $request->maxTokens ?? 1024, // Anthropic requires max_tokens
        ], static fn ($v) => $v !== null);

        $start = $this->nowMs();
        $result = $this->http->postJson($url, $this->authHeaders(), $payload);
        $latencyMs = (int) round($this->nowMs() - $start);

        if ($result['error'] !== null) {
            throw new AIProviderException("Anthropic request failed: {$result['error']}", $this->getName(), AIProviderErrorType::Timeout);
        }

        $decoded = $this->decodeJsonOrFail($result['body']);

        if ($result['status'] >= 400) {
            throw $this->mapErrorResponse($result['status'], $decoded);
        }

        $text = $decoded['content'][0]['text'] ?? null;
        if ($text === null) {
            throw new AIProviderException('Anthropic response contained no content.', $this->getName(), AIProviderErrorType::ServerError);
        }

        $promptTokens = (int) ($decoded['usage']['input_tokens'] ?? 0);
        $completionTokens = (int) ($decoded['usage']['output_tokens'] ?? 0);

        return new AIMessageResponse(
            content: (string) $text,
            providerName: $this->getName(),
            model: (string) ($decoded['model'] ?? $model),
            promptTokens: $promptTokens,
            completionTokens: $completionTokens,
            estimatedCostUsd: $this->estimateChatCost($model, $promptTokens, $completionTokens),
            latencyMs: $latencyMs,
            finishReason: (string) ($decoded['stop_reason'] ?? 'end_turn'),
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
        throw new AIProviderException(
            'Anthropic does not provide an embeddings API. Use a different provider for embedDocument().',
            $this->getName(),
            AIProviderErrorType::UnsupportedOperation,
        );
    }

    public function healthCheck(): AIHealthStatus
    {
        if ($this->config->apiKey === null || $this->config->apiKey === '') {
            return new AIHealthStatus($this->getName(), false, 0, 'No API key configured.');
        }

        // Anthropic has no dedicated health endpoint; a minimal 1-token
        // message is the standard way to verify auth + connectivity.
        $start = $this->nowMs();
        $result = $this->http->postJson($this->baseUrl() . '/messages', $this->authHeaders(), [
            'model' => $this->config->defaultModel,
            'messages' => [['role' => 'user', 'content' => 'ping']],
            'max_tokens' => 1,
        ]);
        $latencyMs = (int) round($this->nowMs() - $start);

        if ($result['error'] !== null) {
            return new AIHealthStatus($this->getName(), false, $latencyMs, $result['error']);
        }

        if ($result['status'] >= 400) {
            $decoded = json_decode($result['body'], true);
            $message = is_array($decoded) ? ($decoded['error']['message'] ?? "HTTP {$result['status']}") : "HTTP {$result['status']}";

            return new AIHealthStatus($this->getName(), false, $latencyMs, (string) $message);
        }

        return new AIHealthStatus($this->getName(), true, $latencyMs);
    }

    public function getCapabilities(): AIProviderCapabilities
    {
        return new AIProviderCapabilities(
            providerName: $this->getName(),
            supportedModels: array_keys(self::PRICING),
            supportsChat: true,
            supportsEmbeddings: false,
            supportsStreaming: true,
            maxContextTokens: 200000,
            requiresApiKey: true,
        );
    }

    private function baseUrl(): string
    {
        return $this->config->baseUrl ?? self::DEFAULT_BASE_URL;
    }

    private function assertApiKey(): void
    {
        if ($this->config->apiKey === null || $this->config->apiKey === '') {
            throw new AIProviderException('Anthropic API key is not configured for this tenant.', $this->getName(), AIProviderErrorType::AuthenticationFailed);
        }
    }

    private function authHeaders(): array
    {
        return [
            'x-api-key' => (string) $this->config->apiKey,
            'anthropic-version' => self::ANTHROPIC_VERSION,
            'Content-Type' => 'application/json',
        ];
    }

    /**
     * @param array<int, array{role: string, content: string}> $messages
     * @return array{0: ?string, 1: array<int, array<string, string>>}
     */
    private function toAnthropicShape(array $messages): array
    {
        $systemPrompt = null;
        $turns = [];

        foreach ($messages as $message) {
            if ($message['role'] === 'system') {
                $systemPrompt = $systemPrompt === null ? $message['content'] : $systemPrompt . "\n" . $message['content'];
                continue;
            }
            $turns[] = ['role' => $message['role'], 'content' => $message['content']];
        }

        return [$systemPrompt, $turns];
    }

    private function decodeJsonOrFail(string $body): array
    {
        $decoded = json_decode($body, true);
        if (!is_array($decoded)) {
            throw new AIProviderException('Anthropic returned a non-JSON or empty response.', $this->getName(), AIProviderErrorType::ServerError);
        }

        return $decoded;
    }

    private function mapErrorResponse(int $status, array $decoded): AIProviderException
    {
        $message = $decoded['error']['message'] ?? "HTTP {$status} from Anthropic";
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
        $pricing = self::PRICING[$model] ?? ['prompt' => 0.003, 'completion' => 0.015];

        return ($promptTokens / 1000) * $pricing['prompt'] + ($completionTokens / 1000) * $pricing['completion'];
    }
}
