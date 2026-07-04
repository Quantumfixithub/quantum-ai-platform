<?php

declare(strict_types=1);

namespace QuantumAI\PublicApi\DTO;

/**
 * Every public API response is this envelope — never raw json_encode()
 * in a controller. Enforces a consistent shape across every endpoint:
 *
 *   Success:  {"success": true,  "data": {...}, "meta": {...}}
 *   Error:    {"success": false, "error": {"code": "...", "message": "...", "fields": {...}}}
 *
 * The "fields" key in error responses is used for validation failures
 * so the website client can display per-field errors without parsing
 * the message string.
 */
final class ApiResponse
{
    private function __construct(
        private readonly bool $success,
        private readonly int $httpStatus,
        private readonly ?array $data,
        private readonly ?array $meta,
        private readonly ?array $error,
    ) {
    }

    public static function ok(array $data, array $meta = [], int $status = 200): self
    {
        return new self(true, $status, $data, $meta ?: null, null);
    }

    public static function created(array $data, array $meta = []): self
    {
        return new self(true, 201, $data, $meta ?: null, null);
    }

    public static function error(
        string $code,
        string $message,
        int $status = 400,
        array $fields = [],
    ): self {
        return new self(false, $status, null, null, array_filter([
            'code' => $code,
            'message' => $message,
            'fields' => $fields ?: null,
        ]));
    }

    public static function notFound(string $message = 'Resource not found.'): self
    {
        return self::error('not_found', $message, 404);
    }

    public static function unauthorized(string $message = 'Invalid or missing API key.'): self
    {
        return self::error('unauthorized', $message, 401);
    }

    public static function tooManyRequests(int $retryAfterSeconds = 60): self
    {
        return self::error(
            'rate_limit_exceeded',
            "Rate limit exceeded. Retry after {$retryAfterSeconds} seconds.",
            429,
        );
    }

    public static function serverError(string $message = 'An internal error occurred.'): self
    {
        return self::error('server_error', $message, 500);
    }

    public static function validationError(array $fields): self
    {
        return self::error(
            'validation_error',
            'One or more fields are invalid.',
            422,
            $fields,
        );
    }

    /** Send HTTP headers and body, then exit. */
    public function send(): never
    {
        http_response_code($this->httpStatus);
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');

        $envelope = ['success' => $this->success];
        if ($this->data !== null) {
            $envelope['data'] = $this->data;
        }
        if ($this->meta !== null) {
            $envelope['meta'] = $this->meta;
        }
        if ($this->error !== null) {
            $envelope['error'] = $this->error;
        }

        echo json_encode($envelope, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        exit;
    }

    /** For unit testing without actual HTTP output. */
    public function toArray(): array
    {
        $envelope = ['success' => $this->success, 'http_status' => $this->httpStatus];
        if ($this->data !== null) $envelope['data'] = $this->data;
        if ($this->meta !== null) $envelope['meta'] = $this->meta;
        if ($this->error !== null) $envelope['error'] = $this->error;

        return $envelope;
    }

    public function getStatus(): int { return $this->httpStatus; }
    public function isSuccess(): bool { return $this->success; }
}
