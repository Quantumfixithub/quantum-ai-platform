<?php

declare(strict_types=1);

namespace QuantumAI\Tests\AI;

use PHPUnit\Framework\TestCase;
use QuantumAI\AI\AIProviderManager;
use QuantumAI\AI\BudgetPolicy;
use QuantumAI\AI\Contracts\AIProviderInterface;
use QuantumAI\AI\CostGuard;
use QuantumAI\AI\DTO\AIEmbeddingResponse;
use QuantumAI\AI\DTO\AIHealthStatus;
use QuantumAI\AI\DTO\AIMessageRequest;
use QuantumAI\AI\DTO\AIMessageResponse;
use QuantumAI\AI\DTO\AIPromptContext;
use QuantumAI\AI\DTO\AIProviderCapabilities;
use QuantumAI\AI\Exceptions\AIProviderErrorType;
use QuantumAI\AI\Exceptions\AIProviderException;
use QuantumAI\AI\InMemoryUsageStore;
use QuantumAI\AI\Providers\OpenAIProvider;
use QuantumAI\AI\Support\ProviderConfig;

/**
 * A fake provider implementation used purely for testing
 * AIProviderManager's failover behavior without real network calls.
 * Real provider implementations (OpenAIProvider, etc.) are tested
 * separately, mocking HttpClient.
 */
final class FakeProvider implements AIProviderInterface
{
    public function __construct(
        private readonly string $name,
        private readonly bool $shouldFail = false,
        private readonly AIProviderErrorType $errorType = AIProviderErrorType::ServerError,
    ) {
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function sendMessage(AIMessageRequest $request): AIMessageResponse
    {
        if ($this->shouldFail) {
            throw new AIProviderException("Simulated failure from {$this->name}", $this->name, $this->errorType);
        }

        return new AIMessageResponse(
            content: "response from {$this->name}",
            providerName: $this->name,
            model: 'fake-model',
            promptTokens: 10,
            completionTokens: 5,
            estimatedCostUsd: 0.001,
            latencyMs: 5,
        );
    }

    public function generateResponse(AIPromptContext $context): AIMessageResponse
    {
        return $this->sendMessage($context->toMessageRequest());
    }

    public function summarize(string $text, array $options = []): AIMessageResponse
    {
        return $this->sendMessage(AIMessageRequest::fromUserText($text));
    }

    public function embedDocument(string $text, array $options = []): AIEmbeddingResponse
    {
        return new AIEmbeddingResponse([0.1, 0.2], $this->name, 'fake-embed', 5, 0.0001, 5);
    }

    public function healthCheck(): AIHealthStatus
    {
        return new AIHealthStatus($this->name, !$this->shouldFail, 5);
    }

    public function getCapabilities(): AIProviderCapabilities
    {
        return new AIProviderCapabilities($this->name, ['fake-model'], true, true, false, 8000, false);
    }
}

final class AIProviderManagerTest extends TestCase
{
    public function testSucceedsOnFirstHealthyProvider(): void
    {
        $manager = new AIProviderManager(1, new CostGuard(new InMemoryUsageStore()));
        $manager->addProvider(new FakeProvider('primary'), BudgetPolicy::unrestricted());

        $response = $manager->sendMessage(AIMessageRequest::fromUserText('hello'));

        self::assertSame('response from primary', $response->content);
    }

    public function testFailsOverToSecondProviderOnRetryableError(): void
    {
        $manager = new AIProviderManager(1, new CostGuard(new InMemoryUsageStore()));
        $manager->addProvider(new FakeProvider('primary', shouldFail: true, errorType: AIProviderErrorType::Timeout), BudgetPolicy::unrestricted());
        $manager->addProvider(new FakeProvider('secondary'), BudgetPolicy::unrestricted());

        $response = $manager->sendMessage(AIMessageRequest::fromUserText('hello'));

        self::assertSame('response from secondary', $response->content);
    }

    public function testDoesNotFailOverOnNonRetryableError(): void
    {
        $manager = new AIProviderManager(1, new CostGuard(new InMemoryUsageStore()));
        $manager->addProvider(new FakeProvider('primary', shouldFail: true, errorType: AIProviderErrorType::InvalidRequest), BudgetPolicy::unrestricted());
        $manager->addProvider(new FakeProvider('secondary'), BudgetPolicy::unrestricted());

        $this->expectException(AIProviderException::class);
        $manager->sendMessage(AIMessageRequest::fromUserText('hello'));
    }

    public function testThrowsWhenAllProvidersFail(): void
    {
        $manager = new AIProviderManager(1, new CostGuard(new InMemoryUsageStore()));
        $manager->addProvider(new FakeProvider('a', shouldFail: true), BudgetPolicy::unrestricted());
        $manager->addProvider(new FakeProvider('b', shouldFail: true), BudgetPolicy::unrestricted());

        $this->expectException(\RuntimeException::class);
        $manager->sendMessage(AIMessageRequest::fromUserText('hello'));
    }

    /**
     * Contract test: every AIProviderInterface implementation must
     * accept a basic AIMessageRequest shape and respect getCapabilities().
     * Real network-calling providers are excluded here and tested with
     * mocked HTTP in provider-specific test files.
     */
    public function testFakeProviderSatisfiesInterfaceContract(): void
    {
        $provider = new FakeProvider('contract-check');

        self::assertInstanceOf(AIProviderInterface::class, $provider);
        self::assertNotEmpty($provider->getName());
        self::assertInstanceOf(AIProviderCapabilities::class, $provider->getCapabilities());
        self::assertInstanceOf(AIHealthStatus::class, $provider->healthCheck());
    }
}

final class AIMessageRequestTest extends TestCase
{
    public function testRejectsEmptyMessages(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new AIMessageRequest(messages: []);
    }

    public function testRejectsInvalidRole(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new AIMessageRequest(messages: [['role' => 'bogus', 'content' => 'hi']]);
    }

    public function testFromUserTextBuildsValidRequest(): void
    {
        $request = AIMessageRequest::fromUserText('hi there');

        self::assertCount(1, $request->messages);
        self::assertSame('user', $request->messages[0]['role']);
    }
}

final class OpenAIProviderConfigTest extends TestCase
{
    public function testHealthCheckReportsUnhealthyWithoutApiKey(): void
    {
        $provider = new OpenAIProvider(new ProviderConfig(apiKey: null, baseUrl: null, defaultModel: 'gpt-4o-mini'));

        $status = $provider->healthCheck();

        self::assertFalse($status->healthy);
        self::assertNotNull($status->errorMessage);
    }

    public function testGetCapabilitiesReportsChatAndEmbeddingSupport(): void
    {
        $provider = new OpenAIProvider(new ProviderConfig(apiKey: 'sk-test', baseUrl: null, defaultModel: 'gpt-4o-mini'));

        $capabilities = $provider->getCapabilities();

        self::assertSame('openai', $capabilities->providerName);
        self::assertTrue($capabilities->supportsChat);
        self::assertTrue($capabilities->supportsEmbeddings);
    }
}
