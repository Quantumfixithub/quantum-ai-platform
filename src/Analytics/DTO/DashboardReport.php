<?php

declare(strict_types=1);

namespace QuantumAI\Analytics\DTO;

/**
 * Compiled dashboard snapshot for one date range. The controller
 * JSON-encodes this for AJAX dashboard calls; the same data is used
 * by the PDF/Excel export (Phase 8). All values are pre-computed and
 * rounded — no further calculation in the view layer.
 */
final class DashboardReport
{
    public function __construct(
        public readonly string $from,
        public readonly string $to,
        public readonly int $totalCustomers,
        public readonly int $newCustomers,
        public readonly array $conversations,       // summary + per-day series
        public readonly array $messages,            // summary
        public readonly array $leads,               // by-status + conversion rate
        public readonly array $tickets,             // summary + avg resolution
        public readonly array $revenue,             // by document type
        public readonly array $aiUsage,             // by provider
        public readonly \DateTimeImmutable $generatedAt = new \DateTimeImmutable(),
    ) {
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'period' => ['from' => $this->from, 'to' => $this->to],
            'generated_at' => $this->generatedAt->format(DATE_ATOM),
            'customers' => [
                'total' => $this->totalCustomers,
                'new_this_period' => $this->newCustomers,
            ],
            'conversations' => $this->conversations,
            'messages' => $this->messages,
            'leads' => $this->leads,
            'tickets' => $this->tickets,
            'revenue' => $this->revenue,
            'ai_usage' => $this->aiUsage,
        ];
    }

    public function toJson(): string
    {
        return json_encode($this->toArray(), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);
    }
}
