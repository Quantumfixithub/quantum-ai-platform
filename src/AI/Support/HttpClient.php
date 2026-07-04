<?php

declare(strict_types=1);

namespace QuantumAI\AI\Support;

/**
 * Small dependency-free HTTP client (cURL-based) shared by provider
 * implementations, so provider classes stay focused on request/response
 * mapping rather than transport plumbing. Not intended as a general
 * purpose HTTP layer for the rest of the app.
 */
final class HttpClient
{
    public function __construct(
        private readonly int $timeoutSeconds = 30,
        private readonly int $connectTimeoutSeconds = 10,
    ) {
    }

    /**
     * @param array<string, string> $headers
     * @param array<string, mixed>|null $jsonBody
     * @return array{status: int, body: string, headers: array<string, string>, error: ?string}
     */
    public function request(string $method, string $url, array $headers = [], ?array $jsonBody = null): array
    {
        $ch = curl_init($url);

        $headerLines = [];
        foreach ($headers as $key => $value) {
            $headerLines[] = "{$key}: {$value}";
        }

        $options = [
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $this->timeoutSeconds,
            CURLOPT_CONNECTTIMEOUT => $this->connectTimeoutSeconds,
            CURLOPT_HTTPHEADER => $headerLines,
            CURLOPT_SSL_VERIFYPEER => true,
        ];

        if ($jsonBody !== null) {
            $options[CURLOPT_POSTFIELDS] = json_encode($jsonBody, JSON_THROW_ON_ERROR);
        }

        curl_setopt_array($ch, $options);

        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_errno($ch) !== 0 ? curl_error($ch) : null;
        curl_close($ch);

        return [
            'status' => $status,
            'body' => $body === false ? '' : $body,
            'headers' => [],
            'error' => $error,
        ];
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function postJson(string $url, array $headers, array $payload): array
    {
        return $this->request('POST', $url, $headers, $payload);
    }

    public function get(string $url, array $headers = []): array
    {
        return $this->request('GET', $url, $headers);
    }
}
