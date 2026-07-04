<?php

declare(strict_types=1);

namespace QuantumAI\Support\DTO;

enum TicketStatus: string
{
    case Open = 'open';
    case InProgress = 'in_progress';
    case PendingCustomer = 'pending_customer';
    case Resolved = 'resolved';
    case Closed = 'closed';

    public function isTerminal(): bool
    {
        return $this === self::Closed;
    }

    public function isOpen(): bool
    {
        return !$this->isTerminal() && $this !== self::Resolved;
    }
}
