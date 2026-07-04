<?php

declare(strict_types=1);

namespace QuantumAI\CRM\Repositories;

use QuantumAI\Core\Database\AbstractRepository;
use QuantumAI\CRM\DTO\Lead;
use QuantumAI\CRM\DTO\LeadSource;
use QuantumAI\CRM\DTO\LeadStatus;

final class LeadRepository extends AbstractRepository
{
    protected function table(): string { return 'leads'; }
    protected function tenantColumn(): string { return 'company_id'; }

    public function create(
        string $name,
        LeadSource $source,
        ?string $phone = null,
        ?string $email = null,
        ?float $value = null,
        ?int $assignedUserId = null,
        array $customFields = [],
    ): int {
        return (int) $this->insert([
            'name' => $name,
            'phone' => $phone,
            'email' => $email,
            'status' => LeadStatus::New->value,
            'source' => $source->value,
            'value' => $value,
            'assigned_user_id' => $assignedUserId,
            'custom_fields' => json_encode($customFields, JSON_THROW_ON_ERROR),
            'created_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
        ]);
    }

    public function findById(int $id): ?Lead
    {
        $row = $this->find($id);

        return $row === null ? null : Lead::fromRow($row);
    }

    public function setStatus(int $id, LeadStatus $status): void
    {
        parent::update($id, ['status' => $status->value]);
    }

    public function convert(int $id, int $customerId): void
    {
        parent::update($id, [
            'customer_id' => $customerId,
            'status' => LeadStatus::Won->value,
            'converted_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
        ]);
    }

    /** @return array<int, Lead> */
    public function byStatus(LeadStatus $status): array
    {
        return array_map(Lead::fromRow(...), $this->all(['status' => $status->value]));
    }

    /** @return array<int, Lead> */
    public function assignedTo(int $userId): array
    {
        return array_map(Lead::fromRow(...), $this->all(['assigned_user_id' => $userId]));
    }
}
