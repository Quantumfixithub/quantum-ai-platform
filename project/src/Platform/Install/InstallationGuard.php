<?php

declare(strict_types=1);

namespace QuantumAI\Platform\Install;

/**
 * Prevents the install wizard from being accessed after installation is
 * complete. Checked on every request to the /install/* routes.
 *
 * Two independent signals must both be absent to permit installer access:
 *  1. The INSTALLED env var must not be 'true'
 *  2. The install.lock file must not exist
 *
 * Using two independent signals means a misconfigured env file alone
 * cannot accidentally re-expose the installer.
 */
final class InstallationGuard
{
    public function __construct(
        private readonly string $lockFilePath,
    ) {
    }

    public function isInstalled(): bool
    {
        return file_exists($this->lockFilePath)
            || getenv('INSTALLED') === 'true';
    }

    /**
     * Write the lock file and update INSTALLED in .env.
     * Called at the final step of the install wizard.
     */
    public function markInstalled(string $envPath): void
    {
        file_put_contents(
            $this->lockFilePath,
            'Installed: ' . date(DATE_ATOM) . PHP_EOL,
        );
        chmod($this->lockFilePath, 0444); // read-only

        // Patch INSTALLED=true into the .env without rewriting the whole file.
        if (is_writable($envPath)) {
            $env = file_get_contents($envPath) ?: '';
            $env = preg_replace('/^INSTALLED=.*/m', 'INSTALLED=true', $env);
            file_put_contents($envPath, $env);
        }
    }

    /**
     * Remove the lock — only used by automated test teardown.
     * Never expose this to the web interface.
     */
    public function reset(): void
    {
        if (file_exists($this->lockFilePath)) {
            unlink($this->lockFilePath);
        }
    }
}
