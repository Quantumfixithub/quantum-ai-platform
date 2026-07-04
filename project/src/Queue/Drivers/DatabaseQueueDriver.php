<?php

declare(strict_types=1);

namespace QuantumAI\Queue\Drivers;

use QuantumAI\Queue\Contracts\QueueDriverInterface;

/**
 * MySQL-backed job queue. Uses SELECT ... FOR UPDATE SKIP LOCKED for
 * atomic job reservation — this is supported by MySQL 8+ and means
 * multiple worker processes can safely pop from the same queue without
 * double-processing a job, with no external coordination required.
 *
 * Adequate for workloads up to ~thousands of jobs/minute per server.
 * The RedisQueueDriver is the upgrade path for higher throughput; the
 * switch is a single config value, no code changes.
 */
final class DatabaseQueueDriver implements QueueDriverInterface
{
    public function __construct(
        private readonly \PDO $db,
    ) {
    }

    public function push(string $queue, string $jobClass, array $payload, int $delaySeconds = 0): string
    {
        $availableAt = (new \DateTimeImmutable())->modify("+{$delaySeconds} seconds");

        $stmt = $this->db->prepare(
            'INSERT INTO queue_jobs
                (queue, job_class, payload_json, attempts, status, available_at, created_at)
             VALUES
                (:queue, :job_class, :payload, 0, "pending", :available_at, NOW())',
        );
        $stmt->execute([
            'queue' => $queue,
            'job_class' => $jobClass,
            'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
            'available_at' => $availableAt->format('Y-m-d H:i:s'),
        ]);

        return (string) $this->db->lastInsertId();
    }

    public function pop(string $queue): ?array
    {
        // Atomic reserve: select + update in a transaction using SKIP LOCKED
        // so concurrent workers don't collide.
        $this->db->beginTransaction();

        try {
            $stmt = $this->db->prepare(
                'SELECT * FROM queue_jobs
                 WHERE queue = :queue AND status = "pending" AND available_at <= NOW()
                 ORDER BY id ASC LIMIT 1 FOR UPDATE SKIP LOCKED',
            );
            $stmt->execute(['queue' => $queue]);
            $row = $stmt->fetch();

            if ($row === false) {
                $this->db->rollBack();

                return null;
            }

            $this->db->prepare(
                'UPDATE queue_jobs SET status = "processing", attempts = attempts + 1,
                 reserved_at = NOW() WHERE id = :id',
            )->execute(['id' => $row['id']]);

            $this->db->commit();

            return [
                'id' => (string) $row['id'],
                'queue' => $row['queue'],
                'job_class' => $row['job_class'],
                'payload' => json_decode((string) $row['payload_json'], true),
                'attempts' => (int) $row['attempts'] + 1,
            ];
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function acknowledge(string $jobId): void
    {
        $this->db->prepare('DELETE FROM queue_jobs WHERE id = :id')
            ->execute(['id' => $jobId]);
    }

    public function release(string $jobId, int $delaySeconds = 5): void
    {
        $availableAt = (new \DateTimeImmutable())->modify("+{$delaySeconds} seconds");
        $this->db->prepare(
            'UPDATE queue_jobs SET status = "pending", reserved_at = NULL,
             available_at = :at WHERE id = :id',
        )->execute(['at' => $availableAt->format('Y-m-d H:i:s'), 'id' => $jobId]);
    }

    public function fail(string $jobId, string $errorMessage): void
    {
        // Move to failed_jobs for inspection, remove from active queue.
        $row = $this->db->prepare('SELECT * FROM queue_jobs WHERE id = :id')
            ->execute(['id' => $jobId]) ? null : null;

        $stmt = $this->db->prepare('SELECT * FROM queue_jobs WHERE id = :id');
        $stmt->execute(['id' => $jobId]);
        $row = $stmt->fetch();

        if ($row !== false && $row !== null) {
            $this->db->prepare(
                'INSERT INTO failed_jobs (queue, job_class, payload_json, error_message, failed_at)
                 VALUES (:queue, :job_class, :payload, :error, NOW())',
            )->execute([
                'queue' => $row['queue'],
                'job_class' => $row['job_class'],
                'payload' => $row['payload_json'],
                'error' => $errorMessage,
            ]);
        }

        $this->db->prepare('DELETE FROM queue_jobs WHERE id = :id')->execute(['id' => $jobId]);
    }

    public function size(string $queue): int
    {
        $stmt = $this->db->prepare(
            'SELECT COUNT(*) AS c FROM queue_jobs WHERE queue = :queue AND status = "pending"',
        );
        $stmt->execute(['queue' => $queue]);

        return (int) $stmt->fetch()['c'];
    }
}
