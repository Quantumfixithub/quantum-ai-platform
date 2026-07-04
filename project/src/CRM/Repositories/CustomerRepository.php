<?php

declare(strict_types=1);

namespace QuantumAI\CRM\Repositories;

use QuantumAI\Core\Database\AbstractRepository;
use QuantumAI\CRM\DTO\Customer;

final class CustomerRepository extends AbstractRepository
{
    protected function table(): string { return 'customers'; }
    protected function tenantColumn(): string { return 'company_id'; }

    public function findByWhatsAppPhone(string $phone): ?Customer
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM customers WHERE whatsapp_phone = :phone AND company_id = :cid AND deleted_at IS NULL LIMIT 1',
        );
        $stmt->execute(['phone' => $phone, 'cid' => $this->tenant->companyId]);
        $row = $stmt->fetch();

        return $row === false ? null : Customer::fromRow($row);
    }

    public function findByEmail(string $email): ?Customer
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM customers WHERE email = :email AND company_id = :cid AND deleted_at IS NULL LIMIT 1',
        );
        $stmt->execute(['email' => $email, 'cid' => $this->tenant->companyId]);
        $row = $stmt->fetch();

        return $row === false ? null : Customer::fromRow($row);
    }

    public function create(
        string $name,
        ?string $whatsappPhone = null,
        ?string $phone = null,
        ?string $email = null,
    ): int {
        return (int) $this->insert([
            'name' => $name,
            'phone' => $phone,
            'email' => $email,
            'whatsapp_phone' => $whatsappPhone,
            'tags' => '[]',
            'custom_fields' => '{}',
            'created_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
        ]);
    }

    public function update(int $id, array $data): int
    {
        // JSON encode tags/custom_fields if passed as arrays
        if (isset($data['tags']) && is_array($data['tags'])) {
            $data['tags'] = json_encode($data['tags'], JSON_THROW_ON_ERROR);
        }
        if (isset($data['custom_fields']) && is_array($data['custom_fields'])) {
            $data['custom_fields'] = json_encode($data['custom_fields'], JSON_THROW_ON_ERROR);
        }

        return parent::update($id, $data);
    }

    public function softDelete(int $id): void
    {
        parent::update($id, ['deleted_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s')]);
    }

    /**
     * Full-text search across name, phone, email.
     * @return array<int, Customer>
     */
    public function search(string $query, int $limit = 20): array
    {
        $like = '%' . $query . '%';
        $stmt = $this->db->prepare(
            'SELECT * FROM customers
             WHERE company_id = :cid AND deleted_at IS NULL
               AND (name LIKE :q OR phone LIKE :q2 OR email LIKE :q3 OR whatsapp_phone LIKE :q4)
             ORDER BY name LIMIT :lim',
        );
        $stmt->bindValue('cid', $this->tenant->companyId);
        $stmt->bindValue('q', $like);
        $stmt->bindValue('q2', $like);
        $stmt->bindValue('q3', $like);
        $stmt->bindValue('q4', $like);
        $stmt->bindValue('lim', $limit, \PDO::PARAM_INT);
        $stmt->execute();

        return array_map(Customer::fromRow(...), $stmt->fetchAll());
    }

    /** @return array<int, Customer> */
    public function paginate(int $page = 1, int $perPage = 25): array
    {
        $offset = ($page - 1) * $perPage;
        $rows = $this->all(['deleted_at' => null], $perPage, $offset);

        return array_map(Customer::fromRow(...), $rows);
    }
}
