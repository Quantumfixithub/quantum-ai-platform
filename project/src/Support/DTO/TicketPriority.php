<?php

declare(strict_types=1);

namespace QuantumAI\Support\DTO;

enum TicketPriority: string
{
    case Low = 'low';
    case Medium = 'medium';
    case High = 'high';
    case Urgent = 'urgent';
}
