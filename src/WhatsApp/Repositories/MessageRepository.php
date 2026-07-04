<?php

declare(strict_types=1);

namespace QuantumAI\WhatsApp\Repositories;

use QuantumAI\Core\Database\AbstractRepository;
use QuantumAI\WhatsApp\DTO\InboundMessage;
use QuantumAI\WhatsApp\DTO\MessageType;

final class MessageRepository extends AbstractRepository
{
    protected function table(): string { return 'messages'; }
    protected function tenantColumn(): string { return 'company_id'; }

    public function recordInbound(int $conversationId, InboundMessage $msg): int
    {
        return (int) $this->insert([
            'conversation_id' => $conversationId,
            'provider_message_id' => $msg->providerMessageId,
            'direction' => 'inbound',
            'type' => $msg->type->value,
            'body' => $msg->text,
            'media_id' => $msg->mediaId,
            'media_mime_type' => $msg->mediaMimeType,
            'media_file_name' => $msg->mediaFileName,
            'latitude' => $msg->latitude,
            'longitude' => $msg->longitude,
            'location_name' => $msg->locationName,
            'interactive_reply_id' => $msg->interactiveReplyId,
            'interactive_reply_title' => $msg->interactiveReplyTitle,
            'status' => 'received',
            'sent_at' => $msg->timestamp->format('Y-m-d H:i:s'),
            'created_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
        ]);
    }

    public function recordOutbound(
        int $conversationId,
        string $providerMessageId,
        MessageType $type,
        ?string $body,
        ?int $sentByUserId = null,
        bool $isAiGenerated = false,
    ): int {
        return (int) $this->insert([
            'conversation_id' => $conversationId,
            'provider_message_id' => $providerMessageId,
            'direction' => 'outbound',
            'type' => $type->value,
            'body' => $body,
            'status' => 'sent',
            'sent_by_user_id' => $sentByUserId,
            'is_ai_generated' => $isAiGenerated ? 1 : 0,
            'sent_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
            'created_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
        ]);
    }

    public function updateStatus(string $providerMessageId, string $status, ?string $errorMessage = null): void
    {
        $stmt = $this->db->prepare(
            'UPDATE messages SET status = :status, error_message = :error, delivered_at = :delivered_at
             WHERE provider_message_id = :provider_id AND company_id = :company_id',
        );
        $stmt->execute([
            'status' => $status,
            'error' => $errorMessage,
            'delivered_at' => in_array($status, ['delivered', 'read'], true)
                ? (new \DateTimeImmutable())->format('Y-m-d H:i:s')
                : null,
            'provider_id' => $providerMessageId,
            'company_id' => $this->tenant->companyId,
        ]);
    }

    /**
     * Load the last N messages for a conversation as a plain array,
     * for feeding into the AI context window.
     *
     * @return array<int, array{role: string, content: string}>
     */
    public function getConversationHistory(int $conversationId, int $limit = 20): array
    {
        $stmt = $this->db->prepare(
            'SELECT direction, body FROM messages
             WHERE conversation_id = :conv_id AND company_id = :company_id AND body IS NOT NULL
             ORDER BY sent_at DESC LIMIT :lim',
        );
        $stmt->bindValue('conv_id', $conversationId);
        $stmt->bindValue('company_id', $this->tenant->companyId);
        $stmt->bindValue('lim', $limit, \PDO::PARAM_INT);
        $stmt->execute();

        $rows = array_reverse($stmt->fetchAll());

        return array_map(static fn (array $row) => [
            'role' => $row['direction'] === 'inbound' ? 'user' : 'assistant',
            'content' => (string) $row['body'],
        ], $rows);
    }
}
