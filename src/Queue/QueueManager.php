<?php

declare(strict_types=1);

namespace QuantumAI\Queue;

use QuantumAI\Queue\Contracts\JobInterface;
use QuantumAI\Queue\Contracts\QueueDriverInterface;

/**
 * The single dispatch point for all background work. Services call
 * QueueManager::dispatch() — they never touch a driver directly.
 *
 * The worker process (run via CLI cron: php artisan queue:work, or in
 * this framework: php bin/worker.php) calls QueueManager::work() in a
 * loop to process pending jobs.
 */
final class QueueManager
{
    public function __construct(
        private readonly QueueDriverInterface $driver,
        /** @var array<string, callable(array<string,mixed>): JobInterface> */
        private readonly array $jobFactories = [],
    ) {
    }

    /**
     * Dispatch a job to its configured queue.
     * Returns the driver-assigned job ID for tracking.
     */
    public function dispatch(JobInterface $job): string
    {
        return $this->driver->push(
            queue: $job->getQueue(),
            jobClass: $job::class,
            payload: $job->toPayload(),
            delaySeconds: $job->getDelaySeconds(),
        );
    }

    /**
     * Dispatch a job to run after a delay.
     */
    public function dispatchAfter(JobInterface $job, int $delaySeconds): string
    {
        return $this->driver->push(
            queue: $job->getQueue(),
            jobClass: $job::class,
            payload: $job->toPayload(),
            delaySeconds: $delaySeconds,
        );
    }

    /**
     * Process one job from the specified queue. Returns true if a job
     * was found and processed, false if the queue was empty.
     * Called in a tight loop by the worker process.
     */
    public function work(string $queue = 'default'): bool
    {
        $raw = $this->driver->pop($queue);
        if ($raw === null) {
            return false;
        }

        $jobId = $raw['id'];
        $jobClass = $raw['job_class'];
        $payload = $raw['payload'];
        $attempts = $raw['attempts'];

        try {
            $job = $this->resolveJob($jobClass, $payload);
            $job->handle();
            $this->driver->acknowledge($jobId);
        } catch (\Throwable $e) {
            $maxAttempts = $this->resolveJob($jobClass, $payload)->getMaxAttempts();

            if ($attempts >= $maxAttempts) {
                $this->driver->fail($jobId, $e->getMessage());
                error_log("[QueueManager] Job {$jobClass} permanently failed after {$attempts} attempts: " . $e->getMessage());
            } else {
                // Exponential backoff: 5s, 25s, 125s, ...
                $delay = (int) (5 * (5 ** ($attempts - 1)));
                $this->driver->release($jobId, $delay);
                error_log("[QueueManager] Job {$jobClass} attempt {$attempts} failed, retrying in {$delay}s: " . $e->getMessage());
            }
        }

        return true;
    }

    public function size(string $queue = 'default'): int
    {
        return $this->driver->size($queue);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function resolveJob(string $jobClass, array $payload): JobInterface
    {
        if (isset($this->jobFactories[$jobClass])) {
            return ($this->jobFactories[$jobClass])($payload);
        }

        // Fallback: assume job class has a static fromPayload() method.
        if (method_exists($jobClass, 'fromPayload')) {
            return $jobClass::fromPayload($payload);
        }

        throw new \RuntimeException(
            "No factory registered for job class: {$jobClass}. "
            . 'Register it via QueueManager constructor or add a static fromPayload() method.',
        );
    }
}
