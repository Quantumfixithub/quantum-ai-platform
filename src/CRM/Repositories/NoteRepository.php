<?php

declare(strict_types=1);

namespace QuantumAI\CRM\Repositories;

use QuantumAI\Core\Database\AbstractRepository;
use QuantumAI\CRM\DTO\Note;

final class NoteRepository extends AbstractRepository
{
    protected function table(): string { return 'notes'; }
    protected function tenantColumn(): string { return 'company_id'; }

    public function addNote(
        string $entityType,
        int $entityId,
        string $content,
        int $createdByUserId,
        bool $isInternal = false,
    ): int {
        return (int) $this->insert([
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'content' => $content,
            'is_internal' => $isInternal ? 1 : 0,
            'created_by_user_id' => $createdByUserId,
            'created_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
        ]);
    }

    /** @return array<int, Note> */
    public function forEntity(string $entityType, int $entityId): array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM notes WHERE entity_type = :type AND entity_id = :eid
             AND company_id = :cid ORDER BY created_at ASC',
        );
        $stmt->execute([
            'type' => $entityType,
            'eid' => $entityId,
            'cid' => $this->tenant->companyId,
        ]);

        return array_map(Note::fromRow(...), $stmt->fetchAll());
    }
}
