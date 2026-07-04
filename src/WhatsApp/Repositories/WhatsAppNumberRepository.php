<?php

declare(strict_types=1);

namespace QuantumAI\WhatsApp\Repositories;

use QuantumAI\Core\Database\AbstractRepository;

final class WhatsAppNumberRepository extends AbstractRepository
{
    protected function table(): string { return 'whatsapp_numbers'; }
    protected function tenantColumn(): string { return 'company_id'; }

    public function findByPhoneNumberId(string $phoneNumberId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM whatsapp_numbers WHERE phone_number_id = :id AND company_id = :company_id LIMIT 1',
        );
        $stmt->execute(['id' => $phoneNumberId, 'company_id' => $this->tenant->companyId]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    public function findByDisplayNumber(string $displayNumber): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM whatsapp_numbers WHERE display_number = :num AND company_id = :company_id LIMIT 1',
        );
        $stmt->execute(['num' => $displayNumber, 'company_id' => $this->tenant->companyId]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function allActive(): array
    {
        return $this->all(['is_active' => 1]);
    }
}
