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
 * Google Gemini. Uses the Generative Language API, which differs from
 * the OpenAI-style chat shape in two notable ways this class has to
 * bridge: (1) the API key is a query parameter, not an Authorization
 * header; (2) messages are "contents" with role 'user'/'model' (not
 * 'assistant') and a system prompt is a separate top-level field, not a
 * message in the array. None of that leaks past sendMessage() — callers
 * still pass a normal AIMessageRequest with 'system'/'user'/'assistant'
 * roles and get a normal AIMessageResponse back.
 */
final class GeminiProvider extends AbstractProvider
{
    private const DEFAULT_BASE_URL = 'https://generativelanguage.googleapis.com/v1beta';

    // USD per 1K tokens, approximate — confirm against current Google pricing before relying on this for billing.
    private const PRICING = [
        'gemini-1.5-pro' => ['prompt' => 0.00125, 'completion' => 0.005],
        'gemini-1.5-flash' => ['prompt' => 0.000075, 'completion' => 0.0003],
        'gemini-2.0-flash' => ['prompt' => 0.0001, 'completion' => 0.0004],
    ];

    public function getName(): string
    {
        return 'gemini';
    }

    public function sendMessage(AIMessageRequest $request): AIMessageResponse
    {
        $this->assertApiKey();

        $model = $request->model ?? $this->config->defaultModel;
        $url = $this->baseUrl() . "/models/{$model}:generateContent?key=" . urlencode((string) $this->config->apiKey);

        [$systemPrompt, $contents] = $this->toGeminiShape($request->messages);

        $payload = ['contents' => $contents];
        if ($systemPrompt !== null) {
            $payload['systemInstruction'] = ['parts' => [['text' => $systemPrompt]]];
        }
        $payload['generationConfig'] = array_filter([
            'temperature' => $request->temperature,
            'maxOutputTokens' => $request->maxTokens,
        ], static fn ($v) => $v !== null);

        $start = $this->nowMs();
        $result = $this->http->postJson($url, ['Content-Type' => 'application/json'], $payload);
        $latencyMs = (int) round($this->nowMs() - $start);

        if ($result['error'] !== null) {
            throw new AIProviderException("Gemini request failed: {$result['error']}", $this->getName(), AIProviderErrorType::Timeout);
        }

        $decoded = $this->decodeJsonOrFail($result['body']);

        if ($result['status'] >= 400) {
            throw $this->mapErrorResponse($result['status'], $decoded);
        }

        $text = $decoded['candidates'][0]['content']['parts'][0]['text'] ?? null;
        if ($text === null) {
            throw new AIProviderException('Gemini response contained no candidates.', $this->getName(), AIProviderErrorType::ServerError);
        }

        $promptTokens = (int) ($decoded['usageMetadata']['promptTokenCount'] ?? 0);
        $completionTokens = (int) ($decoded['usageMetadata']['candidatesTokenCount'] ?? 0);

        return new AIMessageResponse(
            content: (string) $text,
            providerName: $this->getName(),
            model: $model,
            promptTokens: $promptTokens,
            completionTokens: $completionTokens,
            estimatedCostUsd: $this->estimateChatCost($model, $promptTokens, $completionTokens),
            latencyMs: $latencyMs,
            finishReason: (string) ($decoded['candidates'][0]['finishReason'] ?? 'STOP'),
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
        $this->assertApiKey();

        $model = $options['model'] ?? $this->config->embeddingModel ?? 'text-embedding-004';
        $url = $this->baseUrl() . "/models/{$model}:embedContent?key=" . urlencode((string) $this->config->apiKey);

        $start = $this->nowMs();
        $result = $this->http->postJson($url, ['Content-Type' => 'application/json'], [
            'model' => "models/{$model}",
            'content' => ['parts' => [['text' => $text]]],
        ]);
        $latencyMs = (int) round($this->nowMs() - $start);

        if ($result['error'] !== null) {
            throw new AIProviderException("Gemini embedding request failed: {$result['error']}", $this->getName(), AIProviderErrorType::Timeout);
        }

        $decoded = $this->decodeJsonOrFail($result['body']);

        if ($result['status'] >= 400) {
            throw $this->mapErrorResponse($result['status'], $decoded);
        }

        $vector = $decoded['embedding']['values'] ?? null;
        if (!is_array($vector)) {
            throw new AIProviderException('Gemini embedding response contained no vector.', $this->getName(), AIProviderErrorType::ServerError);
        }

        return new AIEmbeddingResponse(
            vector: $vector,
            providerName: $this->getName(),
            model: $model,
            promptTokens: 0, // Gemini's embedContent does not return token usage
            estimatedCostUsd: 0.0,
            latencyMs: $latencyMs,
        );
    }

    public function healthCheck(): AIHealthStatus
    {
        if ($this->config->apiKey === null || $this->config->apiKey === '') {
            return new AIHealthStatus($this->getName(), false, 0, 'No API key configured.');
        }

        $url = $this->baseUrl() . '/models?key=' . urlencode($this->config->apiKey);

        $start = $this->nowMs();
        $result = $this->http->get($url);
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
            maxContextTokens: 1000000,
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
            throw new AIProviderException('Gemini API key is not configured for this tenant.', $this->getName(), AIProviderErrorType::AuthenticationFailed);
        }
    }

    /**
     * @param array<int, array{role: string, content: string}> $messages
     * @return array{0: ?string, 1: array<int, array<string, mixed>>}
     */
    private function toGeminiShape(array $messages): array
    {
        $systemPrompt = null;
        $contents = [];

        foreach ($messages as $message) {
            if ($message['role'] === 'system') {
                $systemPrompt = $systemPrompt === null ? $message['content'] : $systemPrompt . "\n" . $message['content'];
                continue;
            }
            $contents[] = [
                'role' => $message['role'] === 'assistant' ? 'model' : 'user',
                'parts' => [['text' => $message['content']]],
            ];
        }

        return [$systemPrompt, $contents];
    }

    private function decodeJsonOrFail(string $body): array
    {
        $decoded = json_decode($body, true);
        if (!is_array($decoded)) {
            throw new AIProviderException('Gemini returned a non-JSON or empty response.', $this->getName(), AIProviderErrorType::ServerError);
        }

        return $decoded;
    }

    private function mapErrorResponse(int $status, array $decoded): AIProviderException
    {
        $message = $decoded['error']['message'] ?? "HTTP {$status} from Gemini";
        $type = match (true) {
            $status === 401 || $status === 403 => AIProviderErrorType::AuthenticationFailed,
            $status === 429 => AIProviderErrorType::RateLimited,
            $status >= 500 => AIProviderErrorType::ServerError,
            $status === 400 => AIProviderErrorType::InvalidRequest,
            default => AIProviderErrorType::Unknown,
        };

        return new AIProviderException((string) $message, $this->getName(), $type);
    }

    private function estimateChatCost(string $model, int $promptTokens, int $completionTokens): float
    {
        $pricing = self::PRICING[$model] ?? ['prompt' => 0.0005, 'completion' => 0.0015];

        return ($promptTokens / 1000) * $pricing['prompt'] + ($completionTokens / 1000) * $pricing['completion'];
    }
}
