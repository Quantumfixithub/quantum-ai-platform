<?php

declare(strict_types=1);

namespace QuantumAI\Queue\Contracts;

/**
 * Storage backend for the job queue. Two implementations ship:
 *   DatabaseQueueDriver  - zero extra infra, uses the queue_jobs table.
 *   RedisQueueDriver     - faster, uses Redis BLPOP; falls back to DB
 *                          automatically if Redis is unavailable.
 * The QueueManager uses this interface exclusively so driver choice is
 * a config decision, not a code decision.
 */
interface QueueDriverInterface
{
    /**
     * Push a job onto the specified queue.
     *
     * @param array<string, mixed> $payload Already-serialised job payload
     *   (includes job class name so the worker can reconstruct it).
     */
    public function push(string $queue, string $jobClass, array $payload, int $delaySeconds = 0): string;

    /**
     * Reserve the next available job for processing. Returns null if the
     * queue is empty. Must mark the job as 'processing' atomically to
     * prevent another worker from picking up the same job.
     *
     * @return array<string, mixed>|null {id, queue, job_class, payload, attempts}
     */
    public function pop(string $queue): ?array;

    /** Mark a job as successfully completed and remove it from the queue. */
    public function acknowledge(string $jobId): void;

    /**
     * Release a job back to the queue after a failure, with an
     * incremented attempt count and an optional delay before retry.
     */
    public function release(string $jobId, int $delaySeconds = 5): void;

    /** Permanently fail a job — moves it to the failed_jobs table/set. */
    public function fail(string $jobId, string $errorMessage): void;

    public function size(string $queue): int;
}
