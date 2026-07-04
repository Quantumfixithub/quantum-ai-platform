<?php

declare(strict_types=1);

namespace QuantumAI\PublicApi;

/**
 * Lightweight fluent field validator for API request bodies.
 * Does not throw — collects all errors so the response can include
 * every invalid field at once (better UX than stopping at the first error).
 *
 * Usage:
 *   $v = new ApiValidator($request->body);
 *   $v->required('name')->string('name')->maxLength('name', 255);
 *   $v->required('email')->email('email');
 *   if ($v->fails()) return ApiResponse::validationError($v->errors());
 */
final class ApiValidator
{
    /** @var array<string, array<int, string>> field => [error messages] */
    private array $errors = [];

    /** @param array<string, mixed> $data */
    public function __construct(private readonly array $data) {}

    public function required(string $field): self
    {
        if (!isset($this->data[$field]) || $this->data[$field] === '') {
            $this->addError($field, "The {$field} field is required.");
        }

        return $this;
    }

    public function string(string $field): self
    {
        if (isset($this->data[$field]) && !is_string($this->data[$field])) {
            $this->addError($field, "The {$field} field must be a string.");
        }

        return $this;
    }

    public function email(string $field): self
    {
        if (isset($this->data[$field]) && !filter_var($this->data[$field], FILTER_VALIDATE_EMAIL)) {
            $this->addError($field, "The {$field} field must be a valid email address.");
        }

        return $this;
    }

    public function phone(string $field): self
    {
        if (isset($this->data[$field])) {
            $phone = preg_replace('/[^+\d]/', '', (string) $this->data[$field]);
            if (!preg_match('/^\+?\d{7,15}$/', $phone)) {
                $this->addError($field, "The {$field} field must be a valid phone number.");
            }
        }

        return $this;
    }

    public function maxLength(string $field, int $max): self
    {
        if (isset($this->data[$field]) && mb_strlen((string) $this->data[$field]) > $max) {
            $this->addError($field, "The {$field} field must not exceed {$max} characters.");
        }

        return $this;
    }

    public function minLength(string $field, int $min): self
    {
        if (isset($this->data[$field]) && mb_strlen((string) $this->data[$field]) < $min) {
            $this->addError($field, "The {$field} field must be at least {$min} characters.");
        }

        return $this;
    }

    public function numeric(string $field): self
    {
        if (isset($this->data[$field]) && !is_numeric($this->data[$field])) {
            $this->addError($field, "The {$field} field must be numeric.");
        }

        return $this;
    }

    public function positiveNumber(string $field): self
    {
        if (isset($this->data[$field]) && ((float) $this->data[$field]) <= 0) {
            $this->addError($field, "The {$field} field must be a positive number.");
        }

        return $this;
    }

    public function dateTime(string $field): self
    {
        if (isset($this->data[$field])) {
            try {
                new \DateTimeImmutable((string) $this->data[$field]);
            } catch (\Exception) {
                $this->addError($field, "The {$field} field must be a valid date/time (ISO 8601).");
            }
        }

        return $this;
    }

    public function inList(string $field, array $allowed): self
    {
        if (isset($this->data[$field]) && !in_array($this->data[$field], $allowed, true)) {
            $this->addError($field, "The {$field} field must be one of: " . implode(', ', $allowed) . '.');
        }

        return $this;
    }

    public function fails(): bool
    {
        return $this->errors !== [];
    }

    /** @return array<string, string> field => first error message */
    public function errors(): array
    {
        return array_map(static fn (array $msgs) => $msgs[0], $this->errors);
    }

    private function addError(string $field, string $message): void
    {
        $this->errors[$field][] = $message;
    }
}
