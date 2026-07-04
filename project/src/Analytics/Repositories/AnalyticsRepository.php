<?php

declare(strict_types=1);

namespace QuantumAI\Analytics\Repositories;

use QuantumAI\Core\Database\AbstractRepository;

/**
 * All analytics queries for the Company Admin dashboard. Intentionally
 * not a thin CRUD repository — analytics queries span multiple tables
 * and are read-only, so they live here rather than polluting the
 * business-logic repositories with cross-table aggregation. Every query
 * is scoped by tenant via $this->tenant->companyId.
 */
final class AnalyticsRepository extends AbstractRepository
{
    protected function table(): string { return 'conversations'; } // primary table for tenant guard
    protected function tenantColumn(): string { return 'company_id'; }

    // ─── Conversation metrics ─────────────────────────────────────────────

    /** @return array<string, int> */
    public function conversationSummary(string $from, string $to): array
    {
        $stmt = $this->db->prepare(
            'SELECT
               COUNT(*) AS total,
               SUM(status = "open") AS open,
               SUM(status = "resolved") AS resolved,
               SUM(status = "closed") AS closed
             FROM conversations
             WHERE company_id = :cid AND created_at BETWEEN :from AND :to',
        );
        $stmt->execute(['cid' => $this->tenant->companyId, 'from' => $from, 'to' => $to]);

        return $stmt->fetch() ?: ['total' => 0, 'open' => 0, 'resolved' => 0, 'closed' => 0];
    }

    /**
     * Conversations per day in range, for sparkline/bar charts.
     * @return array<int, array{date: string, count: int}>
     */
    public function conversationsPerDay(string $from, string $to): array
    {
        $stmt = $this->db->prepare(
            'SELECT DATE(created_at) AS date, COUNT(*) AS count
             FROM conversations WHERE company_id = :cid AND created_at BETWEEN :from AND :to
             GROUP BY DATE(created_at) ORDER BY date ASC',
        );
        $stmt->execute(['cid' => $this->tenant->companyId, 'from' => $from, 'to' => $to]);

        return array_map(static fn ($r) => ['date' => $r['date'], 'count' => (int) $r['count']], $stmt->fetchAll());
    }

    // ─── Message metrics ──────────────────────────────────────────────────

    /** @return array{total: int, inbound: int, outbound: int, ai_generated: int} */
    public function messageSummary(string $from, string $to): array
    {
        $stmt = $this->db->prepare(
            'SELECT
               COUNT(*) AS total,
               SUM(direction = "inbound") AS inbound,
               SUM(direction = "outbound") AS outbound,
               SUM(is_ai_generated = 1) AS ai_generated
             FROM messages
             WHERE company_id = :cid AND created_at BETWEEN :from AND :to',
        );
        $stmt->execute(['cid' => $this->tenant->companyId, 'from' => $from, 'to' => $to]);

        return $stmt->fetch() ?: ['total' => 0, 'inbound' => 0, 'outbound' => 0, 'ai_generated' => 0];
    }

    // ─── Lead metrics ─────────────────────────────────────────────────────

    /** @return array<string, int> */
    public function leadsByStatus(string $from, string $to): array
    {
        $stmt = $this->db->prepare(
            'SELECT status, COUNT(*) AS count FROM leads
             WHERE company_id = :cid AND created_at BETWEEN :from AND :to
             GROUP BY status',
        );
        $stmt->execute(['cid' => $this->tenant->companyId, 'from' => $from, 'to' => $to]);
        $result = [];
        foreach ($stmt->fetchAll() as $row) {
            $result[$row['status']] = (int) $row['count'];
        }

        return $result;
    }

    /** @return float Conversion rate: (won leads / total leads) * 100 */
    public function leadConversionRate(string $from, string $to): float
    {
        $stmt = $this->db->prepare(
            'SELECT COUNT(*) AS total, SUM(status = "won") AS won FROM leads
             WHERE company_id = :cid AND created_at BETWEEN :from AND :to',
        );
        $stmt->execute(['cid' => $this->tenant->companyId, 'from' => $from, 'to' => $to]);
        $row = $stmt->fetch();
        if (!$row || (int) $row['total'] === 0) return 0.0;

        return round(((int) $row['won'] / (int) $row['total']) * 100, 1);
    }

    // ─── Ticket metrics ───────────────────────────────────────────────────

    /** @return array<string, mixed> */
    public function ticketSummary(string $from, string $to): array
    {
        $stmt = $this->db->prepare(
            'SELECT
               COUNT(*) AS total,
               SUM(status = "open") AS open,
               SUM(status = "resolved") AS resolved,
               SUM(priority = "urgent") AS urgent,
               AVG(CASE WHEN resolved_at IS NOT NULL
                   THEN TIMESTAMPDIFF(MINUTE, created_at, resolved_at) END) AS avg_resolution_minutes
             FROM tickets
             WHERE company_id = :cid AND created_at BETWEEN :from AND :to',
        );
        $stmt->execute(['cid' => $this->tenant->companyId, 'from' => $from, 'to' => $to]);

        return $stmt->fetch() ?: ['total' => 0, 'open' => 0, 'resolved' => 0, 'urgent' => 0, 'avg_resolution_minutes' => null];
    }

    // ─── Revenue metrics ──────────────────────────────────────────────────

    /** @return array<string, float> */
    public function revenueSummary(string $from, string $to): array
    {
        $stmt = $this->db->prepare(
            "SELECT
               document_type,
               COUNT(*) AS count,
               SUM(JSON_EXTRACT(line_items_json, '$[*].total')) AS gross_total
             FROM sales_documents
             WHERE company_id = :cid AND created_at BETWEEN :from AND :to
               AND status IN ('paid','sent','accepted')
             GROUP BY document_type",
        );
        $stmt->execute(['cid' => $this->tenant->companyId, 'from' => $from, 'to' => $to]);
        $result = [];
        foreach ($stmt->fetchAll() as $row) {
            $result[$row['document_type'] . '_count'] = (int) $row['count'];
            $result[$row['document_type'] . '_total'] = (float) ($row['gross_total'] ?? 0);
        }

        return $result;
    }

    // ─── AI usage metrics ─────────────────────────────────────────────────

    /** @return array<string, mixed> */
    public function aiUsageSummary(string $from, string $to): array
    {
        $stmt = $this->db->prepare(
            'SELECT
               ap.name AS provider,
               COUNT(*) AS requests,
               SUM(aul.prompt_tokens + aul.completion_tokens) AS total_tokens,
               SUM(aul.estimated_cost_usd) AS total_cost_usd,
               AVG(aul.latency_ms) AS avg_latency_ms
             FROM ai_usage_logs aul
             JOIN ai_providers ap ON ap.id = aul.ai_provider_id
             WHERE aul.tenant_id = :cid AND aul.created_at BETWEEN :from AND :to
             GROUP BY ap.name',
        );
        $stmt->execute(['cid' => $this->tenant->companyId, 'from' => $from, 'to' => $to]);

        return $stmt->fetchAll() ?: [];
    }

    // ─── Customer metrics ─────────────────────────────────────────────────

    public function totalCustomers(): int
    {
        return $this->count(['deleted_at' => null]);
    }

    public function newCustomersInPeriod(string $from, string $to): int
    {
        $stmt = $this->db->prepare(
            'SELECT COUNT(*) AS c FROM customers
             WHERE company_id = :cid AND created_at BETWEEN :from AND :to AND deleted_at IS NULL',
        );
        $stmt->execute(['cid' => $this->tenant->companyId, 'from' => $from, 'to' => $to]);

        return (int) $stmt->fetch()['c'];
    }
}
