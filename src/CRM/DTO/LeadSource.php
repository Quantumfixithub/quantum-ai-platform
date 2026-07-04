<?php
declare(strict_types=1);
namespace QuantumAI\CRM\DTO;
enum LeadSource: string {
    case WhatsApp = 'whatsapp'; case Website = 'website'; case Manual = 'manual';
    case Import = 'import'; case Referral = 'referral';
}
