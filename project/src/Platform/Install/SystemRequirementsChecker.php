<?php

declare(strict_types=1);

namespace QuantumAI\Platform\Install;

/**
 * Pre-flight system requirements checker.
 * Called by the install wizard before attempting any DB operations.
 * Returns a structured result so the wizard can render a checklist
 * with pass/fail/warning per item rather than a bare error message.
 */
final class SystemRequirementsChecker
{
    private const MIN_PHP = '8.2.0';

    private const REQUIRED_EXTENSIONS = [
        'pdo', 'pdo_mysql', 'json', 'mbstring', 'openssl',
        'curl', 'zip', 'dom', 'libxml', 'fileinfo',
    ];

    private const RECOMMENDED_EXTENSIONS = [
        'redis', 'imagick', 'intl',
    ];

    /**
     * @return array{passed: bool, checks: array<string, CheckResult>}
     */
    public function run(): array
    {
        $checks = [];

        $checks['php_version'] = $this->checkPhpVersion();
        $checks['writable_storage'] = $this->checkWritableDirectories();
        $checks['pdftotext'] = $this->checkPdfToText();

        foreach (self::REQUIRED_EXTENSIONS as $ext) {
            $checks["ext_{$ext}"] = $this->checkExtension($ext, required: true);
        }
        foreach (self::RECOMMENDED_EXTENSIONS as $ext) {
            $checks["ext_{$ext}_recommended"] = $this->checkExtension($ext, required: false);
        }

        $checks['mysql_version'] = $this->checkMySqlVersion();
        $checks['openssl_available'] = $this->checkOpenSsl();
        $checks['curl_https'] = $this->checkCurlHttps();

        $passed = array_reduce(
            $checks,
            static fn (bool $carry, CheckResult $r) => $carry && ($r->passed || !$r->required),
            true,
        );

        return ['passed' => $passed, 'checks' => $checks];
    }

    private function checkPhpVersion(): CheckResult
    {
        $ok = version_compare(PHP_VERSION, self::MIN_PHP, '>=');

        return new CheckResult(
            label: 'PHP Version ≥ ' . self::MIN_PHP,
            passed: $ok,
            required: true,
            detail: 'Detected: ' . PHP_VERSION,
        );
    }

    private function checkExtension(string $name, bool $required): CheckResult
    {
        $loaded = extension_loaded($name);

        return new CheckResult(
            label: "PHP extension: {$name}",
            passed: $loaded,
            required: $required,
            detail: $loaded ? 'Loaded' : ($required ? "Missing — run: apt-get install php-{$name}" : 'Not loaded (optional)'),
        );
    }

    private function checkWritableDirectories(): CheckResult
    {
        $dirs = ['storage/uploads', 'storage/backups', 'storage/logs', 'storage/cache'];
        $failed = [];

        foreach ($dirs as $dir) {
            $path = BASE_PATH . '/' . $dir;
            if (!is_dir($path)) {
                @mkdir($path, 0750, recursive: true);
            }
            if (!is_writable($path)) {
                $failed[] = $dir;
            }
        }

        return new CheckResult(
            label: 'Storage directories writable',
            passed: $failed === [],
            required: true,
            detail: $failed === [] ? 'All writable' : 'Not writable: ' . implode(', ', $failed) . '. Run: chmod -R 750 storage/',
        );
    }

    private function checkPdfToText(): CheckResult
    {
        exec('which pdftotext 2>/dev/null', $out, $code);
        $found = $code === 0;

        return new CheckResult(
            label: 'pdftotext (PDF indexing)',
            passed: $found,
            required: false,
            detail: $found ? 'Available' : 'Not found — PDF knowledge base indexing unavailable. Install: apt-get install poppler-utils',
        );
    }

    private function checkMySqlVersion(): CheckResult
    {
        // Can only fully verify at connection time; check PDO availability as proxy.
        $ok = extension_loaded('pdo_mysql');

        return new CheckResult(
            label: 'MySQL 8+ (via PDO)',
            passed: $ok,
            required: true,
            detail: $ok ? 'pdo_mysql available — version verified at connection step' : 'pdo_mysql extension not loaded',
        );
    }

    private function checkOpenSsl(): CheckResult
    {
        $ok = function_exists('openssl_encrypt') && in_array('aes-256-gcm', openssl_get_cipher_methods(), true);

        return new CheckResult(
            label: 'OpenSSL with AES-256-GCM',
            passed: $ok,
            required: true,
            detail: $ok ? 'AES-256-GCM available' : 'AES-256-GCM not available in this OpenSSL build',
        );
    }

    private function checkCurlHttps(): CheckResult
    {
        if (!extension_loaded('curl')) {
            return new CheckResult('cURL with HTTPS', false, true, 'cURL not loaded');
        }
        $info = curl_version();
        $ok = isset($info['features']) && ($info['features'] & CURL_VERSION_SSL) !== 0;

        return new CheckResult(
            label: 'cURL with HTTPS/SSL',
            passed: $ok,
            required: true,
            detail: $ok ? 'SSL support present' : 'cURL built without SSL — outbound API calls will fail',
        );
    }
}
