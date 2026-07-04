<?php

declare(strict_types=1);

namespace QuantumAI\Analytics;

use QuantumAI\Analytics\DTO\DashboardReport;
use QuantumAI\Analytics\Repositories\AnalyticsRepository;

final class AnalyticsService
{
    public function __construct(
        private readonly AnalyticsRepository $repo,
    ) {
    }

    /**
     * Compile a full dashboard report for the given date range.
     * Default: last 30 days.
     */
    public function buildDashboardReport(
        ?\DateTimeImmutable $from = null,
        ?\DateTimeImmutable $to = null,
    ): DashboardReport {
        $to ??= new \DateTimeImmutable();
        $from ??= $to->modify('-30 days');

        $fromStr = $from->format('Y-m-d 00:00:00');
        $toStr = $to->format('Y-m-d 23:59:59');

        $convSummary = $this->repo->conversationSummary($fromStr, $toStr);
        $convPerDay = $this->repo->conversationsPerDay($fromStr, $toStr);
        $leadsByStatus = $this->repo->leadsByStatus($fromStr, $toStr);
        $conversionRate = $this->repo->leadConversionRate($fromStr, $toStr);

        return new DashboardReport(
            from: $fromStr,
            to: $toStr,
            totalCustomers: $this->repo->totalCustomers(),
            newCustomers: $this->repo->newCustomersInPeriod($fromStr, $toStr),
            conversations: [
                'summary' => $convSummary,
                'per_day' => $convPerDay,
            ],
            messages: $this->repo->messageSummary($fromStr, $toStr),
            leads: [
                'by_status' => $leadsByStatus,
                'conversion_rate_percent' => $conversionRate,
            ],
            tickets: $this->repo->ticketSummary($fromStr, $toStr),
            revenue: $this->repo->revenueSummary($fromStr, $toStr),
            aiUsage: $this->repo->aiUsageSummary($fromStr, $toStr),
        );
    }

    /** Convenience: last 7 days */
    public function lastSevenDays(): DashboardReport
    {
        $to = new \DateTimeImmutable();

        return $this->buildDashboardReport($to->modify('-7 days'), $to);
    }

    /** Convenience: current month */
    public function currentMonth(): DashboardReport
    {
        $to = new \DateTimeImmutable();
        $from = new \DateTimeImmutable('first day of this month midnight');

        return $this->buildDashboardReport($from, $to);
    }
}
