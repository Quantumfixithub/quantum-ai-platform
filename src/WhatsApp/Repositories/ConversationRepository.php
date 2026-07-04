<?php

declare(strict_types=1);

namespace QuantumAI\WhatsApp\Repositories;

use QuantumAI\Core\Database\AbstractRepository;

/**
 * One conversation per unique (tenant, whatsapp_number_id, customer_phone)
 * combination. Finding-or-creating on inbound message is the hot path:
 * an inbound message from a new customer creates a conversation; all
 * subsequent messages on the same number/phone pair reuse it.
 */
final class ConversationRepository extends AbstractRepository
{
    protected function table(): string { return 'conversations'; }
    protected function tenantColumn(): string { return 'company_id'; }

    /**
     * Find an open conversation for this customer on this specific WA number.
     * @return array<string, mixed>|null
     */
    public function findOpenByPhoneAndNumber(string $customerPhone, int $whatsappNumberId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM conversations
             WHERE company_id = :company_id
               AND whatsapp_number_id = :number_id
               AND customer_phone = :phone
               AND status != "closed"
             ORDER BY last_message_at DESC
             LIMIT 1',
        );
        $stmt->execute([
            'company_id' => $this->tenant->companyId,
            'number_id' => $whatsappNumberId,
            'phone' => $customerPhone,
        ]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    public function createConversation(
        string $customerPhone,
        ?string $customerName,
        int $whatsappNumberId,
    ): int {
        return (int) $this->insert([
            'whatsapp_number_id' => $whatsappNumberId,
            'customer_phone' => $customerPhone,
            'customer_name' => $customerName,
            'status' => 'open',
            'ai_enabled' => 1,
            'last_message_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
            'created_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
        ]);
    }

    public function touchLastMessage(int $conversationId): void
    {
        $this->update($conversationId, ['last_message_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s')]);
    }

    public function updateCustomerName(int $conversationId, string $name): void
    {
        $this->update($conversationId, ['customer_name' => $name]);
    }

    public function setStatus(int $conversationId, string $status): void
    {
        $this->update($conversationId, ['status' => $status]);
    }

    public function setAiEnabled(int $conversationId, bool $enabled): void
    {
        $this->update($conversationId, ['ai_enabled' => $enabled ? 1 : 0]);
    }
}
