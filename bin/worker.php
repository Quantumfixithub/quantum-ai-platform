#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Queue Worker
 *
 * Runs as a long-lived process, polling the job queue and executing jobs.
 * Start with: php bin/worker.php [queue] [--max-jobs=500] [--sleep=3]
 *
 * In production, use a process manager (Supervisor, systemd) to keep this
 * running and restart it automatically:
 *
 *   [program:quantum-ai-worker]
 *   command=php /var/www/quantum-ai/bin/worker.php default
 *   autostart=true
 *   autorestart=true
 *   numprocs=2
 *   stderr_logfile=/var/log/quantum-ai-worker.err.log
 */

chdir(dirname(__DIR__));
require dirname(__DIR__) . '/bootstrap.php';

$queue = $argv[1] ?? 'default';
$maxJobs = (int) ($_ENV['WORKER_MAX_JOBS'] ?? 500);
$sleepSeconds = (int) ($_ENV['WORKER_SLEEP'] ?? 3);

// Parse --max-jobs and --sleep from argv
foreach (array_slice($argv, 2) as $arg) {
    if (str_starts_with($arg, '--max-jobs=')) {
        $maxJobs = (int) substr($arg, 11);
    } elseif (str_starts_with($arg, '--sleep=')) {
        $sleepSeconds = (int) substr($arg, 8);
    }
}

echo "[Worker] Starting — queue: {$queue}, max-jobs: {$maxJobs}, sleep: {$sleepSeconds}s" . PHP_EOL;

try {
    $pdo = createPdo();
} catch (\Exception $e) {
    fwrite(STDERR, "[Worker] DB connection failed: " . $e->getMessage() . PHP_EOL);
    exit(1);
}

$driver = new \QuantumAI\Queue\Drivers\DatabaseQueueDriver($pdo);
$manager = new \QuantumAI\Queue\QueueManager($driver, jobFactories: [
    // Register job factories here as new job types are added.
    // Pattern: ClassName::class => fn(array $payload) => new ClassName(...$payload, ...injectedServices)
]);

$processed = 0;
$running = true;

// Graceful shutdown on SIGTERM / SIGINT
if (function_exists('pcntl_signal')) {
    pcntl_signal(SIGTERM, static function () use (&$running): void { $running = false; });
    pcntl_signal(SIGINT, static function () use (&$running): void { $running = false; });
}

while ($running && $processed < $maxJobs) {
    if (function_exists('pcntl_signal_dispatch')) {
        pcntl_signal_dispatch();
    }

    $found = $manager->work($queue);

    if ($found) {
        $processed++;
        echo "[Worker] Processed job #{$processed}" . PHP_EOL;
    } else {
        sleep($sleepSeconds);
    }
}

echo "[Worker] Shutting down after {$processed} jobs." . PHP_EOL;
