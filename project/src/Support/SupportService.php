<?php

declare(strict_types=1);

namespace QuantumAI\Support;

use QuantumAI\CRM\Repositories\NoteRepository;
use QuantumAI\Support\DTO\Ticket;
use QuantumAI\Support\DTO\TicketPriority;
use QuantumAI\Support\DTO\TicketStatus;
use QuantumAI\Support\Repositories\TicketRepository;

final class SupportService
{
    public function __construct(
        private readonly TicketRepository $tickets,
        private readonly NoteRepository $notes,
    ) {
    }

    public function openFromWhatsApp(
        string $subject,
        int $conversationId,
        ?int $customerId = null,
        TicketPriority $priority = TicketPriority::Medium,
    ): Ticket {
        $id = $this->tickets->create(
            subject: $subject,
            priority: $priority,
            customerId: $customerId,
            conversationId: $conversationId,
            channel: 'whatsapp',
        );

        return $this->tickets->findById($id)
            ?? throw new \RuntimeException("Ticket {$id} not found immediately after creation.");
    }

    public function openFromWebsite(
        string $subject,
        ?int $customerId = null,
        TicketPriority $priority = TicketPriority::Medium,
        ?string $initialMessage = null,
        ?int $openedByUserId = null,
    ): Ticket {
        $id = $this->tickets->create(
            subject: $subject,
            priority: $priority,
            customerId: $customerId,
            channel: 'website',
        );

        if ($initialMessage !== null && $openedByUserId !== null) {
            $this->notes->addNote('ticket', $id, $initialMessage, $openedByUserId, isInternal: false);
        }

        return $this->tickets->findById($id)
            ?? throw new \RuntimeException("Ticket {$id} not found immediately after creation.");
    }

    public function resolve(int $ticketId, int $byUserId, ?string $resolutionNote = null): void
    {
        $this->tickets->setStatus($ticketId, TicketStatus::Resolved);

        if ($resolutionNote !== null) {
            $this->notes->addNote('ticket', $ticketId, $resolutionNote, $byUserId, isInternal: false);
        }
    }

    public function close(int $ticketId): void
    {
        $this->tickets->setStatus($ticketId, TicketStatus::Closed);
    }

    public function escalate(
        int $ticketId,
        int $escalatedToUserId,
        int $byUserId,
        string $reason,
    ): void {
        $this->tickets->assign($ticketId, $escalatedToUserId);
        $this->tickets->setStatus($ticketId, TicketStatus::InProgress);
        $this->notes->addNote(
            entityType: 'ticket',
            entityId: $ticketId,
            content: "Escalated: {$reason}",
            createdByUserId: $byUserId,
            isInternal: true,
        );
    }

    public function addInternalNote(int $ticketId, string $note, int $byUserId): void
    {
        $this->notes->addNote('ticket', $ticketId, $note, $byUserId, isInternal: true);
    }

    public function findByNumber(string $ticketNumber): ?Ticket
    {
        return $this->tickets->findByNumber($ticketNumber);
    }

    /** @return array<int, Ticket> */
    public function openTickets(int $limit = 50): array
    {
        return $this->tickets->openTickets($limit);
    }

    /** @return array<int, Ticket> */
    public function overdueTickets(): array
    {
        return $this->tickets->overdueTickets();
    }
}
