<?php

declare(strict_types=1);

namespace QuantumAI\Platform\Health;

/**
 * Platform health monitor. Called by the Super Admin dashboard to
 * populate the system status panel and by the scheduler to detect
 * silent failures (e.g. a cron job that stopped running).
 *
 * Each check is independent — one failing never prevents the others
 * from running. Returns a structured map so the dashboard can render
 * each subsystem's status with colour coding.
 */
final class HealthMonitor
{
    public function __construct(
        private readonly \PDO $db,
        private readonly string $storagePath,
        private readonly ?string $redisUrl = null,
    ) {
    }

    /**
     * @return array<string, HealthStatus>
     */
    public function checkAll(): array
    {
        return [
            'database' => $this->checkDatabase(),
            'disk_storage' => $this->checkDiskStorage(),
            'queue' => $this->checkQueue(),
            'scheduler' => $this->checkScheduler(),
            'cache' => $this->checkCache(),
            'php_memory' => $this->checkPhpMemory(),
            'ssl_cert' => $this->checkSslCert(),
        ];
    }

    public function checkDatabase(): HealthStatus
    {
        $start = microtime(true);
        try {
            $this->db->query('SELECT 1');
            $latency = (int) round((microtime(true) - $start) * 1000);

            return new HealthStatus('database', true, "{$latency}ms", $latency);
        } catch (\Throwable $e) {
            return new HealthStatus('database', false, $e->getMessage());
        }
    }

    public function checkDiskStorage(): HealthStatus
    {
        $path = is_dir($this->storagePath) ? $this->storagePath : sys_get_temp_dir();
        $free = disk_free_space($path);
        $total = disk_total_space($path);

        if ($free === false || $total === false || $total === 0.0) {
            return new HealthStatus('disk_storage', false, 'Could not determine disk space.');
        }

        $usedPercent = (int) round((1 - $free / $total) * 100);
        $freeMb = round($free / 1024 / 1024);
        $healthy = $usedPercent < 90;

        return new HealthStatus(
            name: 'disk_storage',
            healthy: $healthy,
            detail: "{$usedPercent}% used — {$freeMb} MB free",
            numericValue: $usedPercent,
            warning: $usedPercent >= 75 && $healthy,
        );
    }

    public function checkQueue(): HealthStatus
    {
        try {
            $stmt = $this->db->query(
                "SELECT
                    COUNT(*) AS pending,
                    SUM(CASE WHEN available_at < DATE_SUB(NOW(), INTERVAL 10 MINUTE) THEN 1 ELSE 0 END) AS stale
                 FROM queue_jobs WHERE status = 'pending'",
            );
            $row = $stmt->fetch();
            $pending = (int) ($row['pending'] ?? 0);
            $stale = (int) ($row['stale'] ?? 0);

            $healthy = $stale < 10;

            return new HealthStatus(
                name: 'queue',
                healthy: $healthy,
                detail: "{$pending} pending, {$stale} stale (>10 min)",
                numericValue: $pending,
                warning: $stale > 0 && $healthy,
            );
        } catch (\Throwable $e) {
            return new HealthStatus('queue', false, $e->getMessage());
        }
    }

    public function checkScheduler(): HealthStatus
    {
        // The scheduler writes a heartbeat row to platform_settings each run.
        // If the last heartbeat is > 5 minutes old, the scheduler has stopped.
        try {
            $stmt = $this->db->prepare(
                "SELECT value FROM platform_settings WHERE `key` = 'scheduler_last_run' LIMIT 1",
            );
            $stmt->execute();
            $row = $stmt->fetch();

            if ($row === false) {
                return new HealthStatus('scheduler', false, 'Scheduler has never run. Ensure the cron entry is configured.');
            }

            $lastRun = new \DateTimeImmutable((string) $row['value']);
            $ageSeconds = time() - $lastRun->getTimestamp();
            $healthy = $ageSeconds < 300; // 5 minutes
            $ageMin = (int) round($ageSeconds / 60);

            return new HealthStatus(
                name: 'scheduler',
                healthy: $healthy,
                detail: "Last run: {$ageMin} minute(s) ago",
                numericValue: $ageSeconds,
                warning: $ageSeconds >= 120 && $healthy,
            );
        } catch (\Throwable $e) {
            return new HealthStatus('scheduler', false, $e->getMessage());
        }
    }

    public function checkCache(): HealthStatus
    {
        if ($this->redisUrl !== null) {
            try {
                $fp = @stream_socket_client($this->redisUrl, $errno, $errstr, 2);
                if ($fp === false) {
                    return new HealthStatus('cache', false, "Redis unreachable: {$errstr} (falling back to file cache)");
                }
                fclose($fp);

                return new HealthStatus('cache', true, 'Redis connected');
            } catch (\Throwable $e) {
                return new HealthStatus('cache', false, $e->getMessage(), warning: true);
            }
        }

        $cacheDir = $this->storagePath . '/cache';
        $writable = is_dir($cacheDir) && is_writable($cacheDir);

        return new HealthStatus(
            name: 'cache',
            healthy: $writable,
            detail: $writable ? 'File cache writable' : 'Cache directory not writable',
        );
    }

    public function checkPhpMemory(): HealthStatus
    {
        $limit = ini_get('memory_limit');
        $limitBytes = $this->parseIniBytes($limit);
        $usedBytes = memory_get_usage(real_usage: true);
        $percent = $limitBytes > 0 ? (int) round(($usedBytes / $limitBytes) * 100) : 0;
        $usedMb = round($usedBytes / 1024 / 1024, 1);

        return new HealthStatus(
            name: 'php_memory',
            healthy: true,
            detail: "{$usedMb} MB used (limit: {$limit})",
            numericValue: $percent,
        );
    }

    public function checkSslCert(): HealthStatus
    {
        $appUrl = getenv('APP_URL') ?: '';
        if (!str_starts_with($appUrl, 'https://')) {
            return new HealthStatus('ssl_cert', false, 'APP_URL does not use HTTPS.', warning: true);
        }

        $host = parse_url($appUrl, PHP_URL_HOST) ?? '';
        if ($host === '') {
            return new HealthStatus('ssl_cert', false, 'Cannot parse hostname from APP_URL.');
        }

        $ctx = stream_context_create(['ssl' => ['capture_peer_cert' => true, 'verify_peer' => true]]);
        $fp = @stream_socket_client("ssl://{$host}:443", $errno, $errstr, 5, STREAM_CLIENT_CONNECT, $ctx);

        if ($fp === false) {
            return new HealthStatus('ssl_cert', false, "SSL connection failed: {$errstr}", warning: true);
        }

        $params = stream_context_get_params($fp);
        fclose($fp);

        $cert = $params['options']['ssl']['peer_certificate'] ?? null;
        if ($cert === null) {
            return new HealthStatus('ssl_cert', false, 'Could not retrieve peer certificate.');
        }

        $info = openssl_x509_parse($cert);
        $expiryTs = (int) ($info['validTo_time_t'] ?? 0);
        $daysLeft = (int) round(($expiryTs - time()) / 86400);
        $healthy = $daysLeft > 0;

        return new HealthStatus(
            name: 'ssl_cert',
            healthy: $healthy,
            detail: $healthy ? "Valid — expires in {$daysLeft} day(s)" : 'Certificate has expired!',
            numericValue: $daysLeft,
            warning: $daysLeft < 30 && $healthy,
        );
    }

    private function parseIniBytes(string $val): int
    {
        $unit = strtolower(substr($val, -1));
        $num = (int) $val;

        return match ($unit) {
            'g' => $num * 1024 * 1024 * 1024,
            'm' => $num * 1024 * 1024,
            'k' => $num * 1024,
            default => $num,
        };
    }
}
