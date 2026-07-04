<?php

declare(strict_types=1);

namespace QuantumAI\AI;

use QuantumAI\AI\Contracts\AIProviderInterface;
use QuantumAI\AI\DTO\AIMessageRequest;
use QuantumAI\AI\DTO\AIMessageResponse;
use QuantumAI\AI\DTO\AIPromptContext;
use QuantumAI\AI\Exceptions\AIProviderException;

/**
 * The single entry point the rest of the application is allowed to use
 * for AI functionality. Controllers/services depend on THIS class (or
 * directly on AIProviderInterface for a single fixed provider, never on
 * a concrete provider class).
 *
 * Responsibilities:
 *  - Hold an ordered, per-tenant list of (provider, policy) pairs.
 *  - Before dispatch: skip providers that CostGuard says are ineligible
 *    (budget/rate limit reached) and skip providers in a short health
 *    "cool-down" after a recent failure.
 *  - On dispatch failure: classify the error; if it's the kind of error
 *    that failing over could plausibly fix, try the next eligible
 *    provider; otherwise stop and surface the error.
 *  - On success: record usage via CostGuard and clear any cool-down.
 *
 * This class deliberately has ONE public surface that mirrors
 * AIProviderInterface (sendMessage/generateResponse/summarize) so a
 * caller using AIProviderManager doesn't need to know failover even
 * exists — from the outside it behaves like a single, very reliable
 * provider.
 */
final class AIProviderManager
{
    private const COOL_DOWN_SECONDS = 60;

    /** @var array<int, ProviderEntry> ordered by priority, highest priority first */
    private array $entries = [];

    /** @var array<string, int> providerName => unix timestamp until which it's skipped */
    private array $coolDowns = [];

    public function __construct(
        private readonly int $tenantId,
        private readonly CostGuard $costGuard,
        /** @var (callable(string): void)|null */
        private readonly mixed $logger = null,
    ) {
    }

    public function addProvider(AIProviderInterface $provider, BudgetPolicy $policy, bool $enabled = true): self
    {
        $this->entries[] = new ProviderEntry($provider, $policy, $enabled);

        return $this;
    }

    public function sendMessage(AIMessageRequest $request): AIMessageResponse
    {
        return $this->dispatch(fn (AIProviderInterface $provider) => $provider->sendMessage($request), $request->maxTokens);
    }

    public function generateResponse(AIPromptContext $context): AIMessageResponse
    {
        return $this->dispatch(fn (AIProviderInterface $provider) => $provider->generateResponse($context), $context->maxTokens);
    }

    public function summarize(string $text, array $options = []): AIMessageResponse
    {
        return $this->dispatch(fn (AIProviderInterface $provider) => $provider->summarize($text, $options), null);
    }

    /**
     * @return array<int, array{provider: string, healthy: bool, latency_ms: int, error: ?string}>
     */
    public function healthCheckAll(): array
    {
        $results = [];
        foreach ($this->entries as $entry) {
            $status = $entry->provider->healthCheck();
            $results[] = $status->toArray();
        }

        return $results;
    }

    /**
     * @param callable(AIProviderInterface): AIMessageResponse $call
     */
    private function dispatch(callable $call, ?int $requestedMaxTokens): AIMessageResponse
    {
        if ($this->entries === []) {
            throw new \LogicException('AIProviderManager has no providers configured for this tenant.');
        }

        $lastException = null;

        foreach ($this->entries as $entry) {
            if (!$entry->enabled) {
                continue;
            }

            $providerName = $entry->provider->getName();

            if ($this->isInCoolDown($providerName)) {
                $this->log("Skipping {$providerName}: in cool-down after recent failure.");
                continue;
            }

            try {
                $this->costGuard->assertEligible($this->tenantId, $providerName, $entry->policy);
                $this->costGuard->assertWithinPerRequestLimits($entry->policy, $requestedMaxTokens);
            } catch (BudgetExceededException $e) {
                $this->log("Skipping {$providerName}: {$e->getMessage()}");
                $lastException = $e;
                continue;
            }

            try {
                $response = $call($entry->provider);
                $this->costGuard->recordUsage($this->tenantId, $response);
                unset($this->coolDowns[$providerName]);

                return $response;
            } catch (AIProviderException $e) {
                $this->log("Provider {$providerName} failed: {$e->getMessage()}");
                $lastException = $e;

                if (!$e->errorType->isRetryableOnAnotherProvider()) {
                    throw $e;
                }

                $this->coolDowns[$providerName] = time() + self::COOL_DOWN_SECONDS;
                // continue to next provider in priority order — this is the failover.
            }
        }

        throw new \RuntimeException(
            'All configured AI providers failed or were ineligible for this tenant.',
            previous: $lastException,
        );
    }

    private function isInCoolDown(string $providerName): bool
    {
        return isset($this->coolDowns[$providerName]) && $this->coolDowns[$providerName] > time();
    }

    private function log(string $message): void
    {
        if ($this->logger !== null) {
            ($this->logger)('[AIProviderManager] ' . $message);
        }
    }
}

