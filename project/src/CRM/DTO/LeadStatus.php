<?php
declare(strict_types=1);
namespace QuantumAI\CRM\DTO;
enum LeadStatus: string {
    case New = 'new'; case Contacted = 'contacted'; case Qualified = 'qualified';
    case Proposal = 'proposal'; case Won = 'won'; case Lost = 'lost';
    public function isTerminal(): bool { return $this === self::Won || $this === self::Lost; }
}
