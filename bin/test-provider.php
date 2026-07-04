<?php

declare(strict_types=1);

/**
 * Phase 1 vertical-slice demo.
 *
 * This is the CLI stand-in for the "dashboard screen" described in the
 * SRS (§7.7 step 4-5) — it does exactly what that screen will do:
 * build a tenant's configured provider(s), run healthCheck(), and send
 * a real message, so you can confirm the whole path works before the
 * actual dashboard UI is built in the Tenancy/Auth phase.
 *
 * Usage:
 *   OPENAI_API_KEY=sk-... php bin/test-provider.php
 */

require __DIR__ . '/../vendor/autoload.php';

use QuantumAI\AI\AIProviderManager;
use QuantumAI\AI\BudgetPolicy;
use QuantumAI\AI\CostGuard;
use QuantumAI\AI\DTO\AIMessageRequest;
use QuantumAI\AI\InMemoryUsageStore;
use QuantumAI\AI\Providers\AnthropicProvider;
use QuantumAI\AI\Providers\GeminiProvider;
use QuantumAI\AI\Providers\OpenAIProvider;
use QuantumAI\AI\Support\ProviderConfig;

$apiKey = getenv('OPENAI_API_KEY') ?: null;

if ($apiKey === null) {
    fwrite(STDERR, "Set OPENAI_API_KEY in the environment to run this demo against the real API.\n");
    fwrite(STDERR, "Example: OPENAI_API_KEY=sk-... php bin/test-provider.php\n");
    exit(1);
}

$tenantId = 1; // stand-in for Quantum Fix as tenant #1

$config = new ProviderConfig(
    apiKey: $apiKey,
    baseUrl: null, // use provider default
    defaultModel: 'gpt-4o-mini',
);

$openAi = new OpenAIProvider($config);

echo "=== Step 1: healthCheck() ===\n";
$health = $openAi->healthCheck();
printf("Provider: %s | Healthy: %s | Latency: %dms%s\n",
    $health->providerName,
    $health->healthy ? 'YES' : 'NO',
    $health->latencyMs,
    $health->errorMessage ? " | Error: {$health->errorMessage}" : '',
);

if (!$health->healthy) {
    exit(1);
}

echo "\n=== Step 2: getCapabilities() ===\n";
$capabilities = $openAi->getCapabilities();
printf("Models: %s\nSupports embeddings: %s | Max context: %d tokens\n",
    implode(', ', $capabilities->supportedModels),
    $capabilities->supportsEmbeddings ? 'yes' : 'no',
    $capabilities->maxContextTokens,
);

echo "\n=== Step 3: AIProviderManager->sendMessage() (single-provider, failover scaffolding present) ===\n";

$usageStore = new InMemoryUsageStore();
$costGuard = new CostGuard($usageStore);

$manager = new AIProviderManager(
    tenantId: $tenantId,
    costGuard: $costGuard,
    logger: fn (string $msg) => fwrite(STDOUT, $msg . "\n"),
);

$manager->addProvider(
    provider: $openAi,
    policy: new BudgetPolicy(dailyBudgetUsd: 5.00, maxRequestsPerMinute: 30),
);

// If you also export GEMINI_API_KEY / ANTHROPIC_API_KEY, this demo wires
// them in as failover targets after OpenAI, exactly like a tenant's
// real priority list in tenant_ai_providers — proving the multi-provider
// abstraction, not just a single provider in isolation.
if ($geminiKey = getenv('GEMINI_API_KEY')) {
    $manager->addProvider(
        new GeminiProvider(new ProviderConfig(apiKey: $geminiKey, baseUrl: null, defaultModel: 'gemini-1.5-flash')),
        new BudgetPolicy(dailyBudgetUsd: 5.00),
    );
}
if ($anthropicKey = getenv('ANTHROPIC_API_KEY')) {
    $manager->addProvider(
        new AnthropicProvider(new ProviderConfig(apiKey: $anthropicKey, baseUrl: null, defaultModel: 'claude-sonnet-4-6')),
        new BudgetPolicy(dailyBudgetUsd: 5.00),
    );
}

$response = $manager->sendMessage(AIMessageRequest::fromUserText(
    text: 'In one short sentence, confirm you received this test message from the Quantum AI Platform provider layer.',
    metadata: ['tenant_id' => $tenantId],
));

echo "\nAI response: {$response->content}\n";
printf(
    "Model: %s | Tokens: %d (prompt %d / completion %d) | Est. cost: $%.6f | Latency: %dms\n",
    $response->model,
    $response->totalTokens(),
    $response->promptTokens,
    $response->completionTokens,
    $response->estimatedCostUsd,
    $response->latencyMs,
);

echo "\n=== Done. The provider abstraction layer works end-to-end. ===\n";
