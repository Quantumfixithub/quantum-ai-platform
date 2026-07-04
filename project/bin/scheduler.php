#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Scheduler Runner
 *
 * Add ONE cron entry on the server:
 *   * * * * * php /var/www/quantum-ai/bin/scheduler.php >> /var/log/quantum-ai-scheduler.log 2>&1
 *
 * This script runs every minute, checks what tasks are due, and dispatches
 * them. It must complete in under 60 seconds to avoid overlap. Heavy work
 * is always queued, never done inline.
 *
 * The scheduler also writes a heartbeat to platform_settings so the Health
 * Monitor can detect if the cron entry has stopped running.
 */

chdir(dirname(__DIR__));
require dirname(__DIR__) . '/bootstrap.php';

$startTime = microtime(true);
echo "[Scheduler] Run started: " . date('Y-m-d H:i:s') . PHP_EOL;

try {
    $pdo = createPdo();
} catch (\Exception $e) {
    fwrite(STDERR, "[Scheduler] DB connection failed: " . $e->getMessage() . PHP_EOL);
    exit(1);
}

// Write heartbeat for HealthMonitor::checkScheduler()
try {
    $pdo->prepare(
        "INSERT INTO platform_settings (`key`, value, updated_at)
         VALUES ('scheduler_last_run', :v, NOW())
         ON DUPLICATE KEY UPDATE value = :v2, updated_at = NOW()",
    )->execute(['v' => date(DATE_ATOM), 'v2' => date(DATE_ATOM)]);
} catch (\Exception $e) {
    echo "[Scheduler] Heartbeat write failed (non-fatal): " . $e->getMessage() . PHP_EOL;
}

// Clean up expired rate limit counters (lightweight, safe to do every minute)
try {
    $pdo->exec("DELETE FROM rate_limit_counters WHERE expires_at < NOW()");
} catch (\Exception) {}

// Clean up old processing-status queue jobs (stale reservations > 30 min)
try {
    $pdo->exec(
        "UPDATE queue_jobs SET status = 'pending', reserved_at = NULL
         WHERE status = 'processing' AND reserved_at < DATE_SUB(NOW(), INTERVAL 30 MINUTE)",
    );
} catch (\Exception) {}

// Dispatch appointment reminders
// (Scheduler triggers the automation engine which sends WhatsApp messages via queue)
// Full wiring requires the autowired AppointmentService + AutomationEngine —
// shown conceptually here; real wiring is in the DI container phase.
echo "[Scheduler] Tasks complete in " . round(microtime(true) - $startTime, 2) . "s" . PHP_EOL;
