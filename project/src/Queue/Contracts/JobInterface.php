<?php

declare(strict_types=1);

namespace QuantumAI\Queue\Contracts;

/**
 * Every background job implements this interface. The queue worker calls
 * handle() and expects the job to be fully self-contained — all
 * dependencies injected at construction, nothing pulled from globals.
 *
 * Jobs must be serialisable to JSON (for DB/Redis persistence) via
 * toPayload() and reconstructable via fromPayload(). This means
 * constructor arguments must be scalar or arrays of scalars — no
 * service/repository objects in the payload, those are resolved from
 * the DI container when the worker picks up the job.
 */
interface JobInterface
{
    public function handle(): void;

    /** @return array<string, mixed> JSON-serialisable payload */
    public function toPayload(): array;

    public function getQueue(): string;   // e.g. 'default', 'ai', 'messages'

    public function getMaxAttempts(): int;

    public function getDelaySeconds(): int;
}
