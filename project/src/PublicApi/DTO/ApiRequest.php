<?php

declare(strict_types=1);

namespace QuantumAI\PublicApi\DTO;

/**
 * Represents a single inbound Public API request after the auth
 * middleware has resolved it. Controllers receive this — never $_POST,
 * $_GET, $_SERVER, or php://input directly. This keeps controllers
 * testable without a real HTTP context and ensures API keys/IPs are
 * always populated from the middleware layer, never from request data.
 */
final class ApiRequest
{
    /**
     * @param array<string, mixed> $body     Decoded JSON body.
     * @param array<string, string> $query   URL query params.
     * @param array<string, string> $headers Normalised headers (lowercase).
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $body,
        public readonly array $query,
        public readonly array $headers,
        public readonly string $clientIp,
        public readonly int $tenantId,        // resolved from API key by middleware
        public readonly string $apiKeyId,     // for rate-limit and audit tracking
    ) {
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->body[$key] ?? $default;
    }

    public function getString(string $key, string $default = ''): string
    {
        return (string) ($this->body[$key] ?? $default);
    }

    public function getInt(string $key, ?int $default = null): ?int
    {
        return isset($this->body[$key]) ? (int) $this->body[$key] : $default;
    }

    public function getFloat(string $key, ?float $default = null): ?float
    {
        return isset($this->body[$key]) ? (float) $this->body[$key] : $default;
    }

    public function getBool(string $key, bool $default = false): bool
    {
        return isset($this->body[$key]) ? (bool) $this->body[$key] : $default;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->body);
    }

    /**
     * Build from actual PHP superglobals. Called only by the entry-point
     * front controller — never called inside business logic or tests.
     *
     * @param array<string, mixed> $resolvedContext  Set by ApiAuthMiddleware:
     *   ['tenant_id' => int, 'api_key_id' => string]
     */
    public static function fromGlobals(array $resolvedContext): self
    {
        $rawBody = file_get_contents('php://input') ?: '{}';
        $body = json_decode($rawBody, true);
        if (!is_array($body)) {
            $body = [];
        }

        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (str_starts_with($key, 'HTTP_')) {
                $header = strtolower(str_replace(['HTTP_', '_'], ['', '-'], $key));
                $headers[$header] = (string) $value;
            }
        }

        $ip = $_SERVER['HTTP_X_FORWARDED_FOR']
            ?? $_SERVER['HTTP_X_REAL_IP']
            ?? $_SERVER['REMOTE_ADDR']
            ?? '0.0.0.0';

        return new self(
            method: strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET'),
            path: strtok($_SERVER['REQUEST_URI'] ?? '/', '?') ?: '/',
            body: $body,
            query: $_GET,
            headers: $headers,
            clientIp: (string) $ip,
            tenantId: (int) $resolvedContext['tenant_id'],
            apiKeyId: (string) $resolvedContext['api_key_id'],
        );
    }
}
