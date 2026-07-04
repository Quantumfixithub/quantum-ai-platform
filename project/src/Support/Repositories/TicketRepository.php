<?php

declare(strict_types=1);

namespace QuantumAI\Support\Repositories;

use QuantumAI\Core\Database\AbstractRepository;
use QuantumAI\Support\DTO\Ticket;
use QuantumAI\Support\DTO\TicketPriority;
use QuantumAI\Support\DTO\TicketStatus;

final class TicketRepository extends AbstractRepository
{
    protected function table(): string { return 'tickets'; }
    protected function tenantColumn(): string { return 'company_id'; }

    public function create(
        string $subject,
        TicketPriority $priority = TicketPriority::Medium,
        ?int $customerId = null,
        ?int $conversationId = null,
        ?string $channel = null,
        ?int $assignedUserId = null,
        ?\DateTimeImmutable $dueAt = null,
    ): int {
        $ticketNumber = $this->generateTicketNumber();

        return (int) $this->insert([
            'ticket_number' => $ticketNumber,
            'subject' => $subject,
            'customer_id' => $customerId,
            'conversation_id' => $conversationId,
            'status' => TicketStatus::Open->value,
            'priority' => $priority->value,
            'assigned_user_id' => $assignedUserId,
            'channel' => $channel,
            'due_at' => $dueAt?->format('Y-m-d H:i:s'),
            'created_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
        ]);
    }

    public function findById(int $id): ?Ticket
    {
        $row = $this->find($id);

        return $row === null ? null : Ticket::fromRow($row);
    }

    public function findByNumber(string $ticketNumber): ?Ticket
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM tickets WHERE ticket_number = :num AND company_id = :cid LIMIT 1',
        );
        $stmt->execute(['num' => $ticketNumber, 'cid' => $this->tenant->companyId]);
        $row = $stmt->fetch();

        return $row === false ? null : Ticket::fromRow($row);
    }

    public function setStatus(int $id, TicketStatus $status): void
    {
        $data = ['status' => $status->value];
        if ($status === TicketStatus::Resolved) {
            $data['resolved_at'] = (new \DateTimeImmutable())->format('Y-m-d H:i:s');
        }
        parent::update($id, $data);
    }

    public function assign(int $id, int $userId): void
    {
        parent::update($id, ['assigned_user_id' => $userId]);
    }

    /** @return array<int, Ticket> */
    public function openTickets(int $limit = 50): array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM tickets WHERE company_id = :cid
             AND status NOT IN ('closed') ORDER BY priority DESC, created_at ASC LIMIT :lim",
        );
        $stmt->bindValue('cid', $this->tenant->companyId);
        $stmt->bindValue('lim', $limit, \PDO::PARAM_INT);
        $stmt->execute();

        return array_map(Ticket::fromRow(...), $stmt->fetchAll());
    }

    /** @return array<int, Ticket> */
    public function overdueTickets(): array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM tickets WHERE company_id = :cid
             AND due_at < NOW() AND status NOT IN ('resolved','closed')",
        );
        $stmt->execute(['cid' => $this->tenant->companyId]);

        return array_map(Ticket::fromRow(...), $stmt->fetchAll());
    }

    private function generateTicketNumber(): string
    {
        // Format: TKT-YYYYMMDD-XXXX (sequential per day per tenant)
        $date = date('Ymd');
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) AS c FROM tickets WHERE company_id = :cid AND ticket_number LIKE :prefix",
        );
        $stmt->execute([
            'cid' => $this->tenant->companyId,
            'prefix' => "TKT-{$date}-%",
        ]);
        $count = (int) $stmt->fetch()['c'];

        return sprintf('TKT-%s-%04d', $date, $count + 1);
    }
}
