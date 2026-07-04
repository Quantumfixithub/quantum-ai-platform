<?php

declare(strict_types=1);

namespace QuantumAI\CRM;

use QuantumAI\CRM\DTO\Customer;
use QuantumAI\CRM\DTO\Lead;
use QuantumAI\CRM\DTO\LeadSource;
use QuantumAI\CRM\DTO\LeadStatus;
use QuantumAI\CRM\Repositories\CustomerRepository;
use QuantumAI\CRM\Repositories\LeadRepository;
use QuantumAI\CRM\Repositories\NoteRepository;

/**
 * CRM business logic. Key responsibilities:
 *
 * findOrCreateCustomerFromWhatsApp() — called by the WhatsApp service on
 *   every inbound message to resolve (or auto-create) a customer record.
 *   This is the bridge between conversations and the CRM.
 *
 * createLeadFromWhatsApp() — when the AI detects purchase intent in a
 *   conversation, the automation module calls this to create a qualified
 *   lead automatically.
 *
 * convertLeadToCustomer() — marks a lead as Won, creates a Customer
 *   record (or links to an existing one), returns the customer.
 */
final class CrmService
{
    public function __construct(
        private readonly CustomerRepository $customers,
        private readonly LeadRepository $leads,
        private readonly NoteRepository $notes,
    ) {
    }

    /**
     * Hot path called on every inbound WhatsApp message. Finds the
     * existing customer by phone number or creates a new one. Never
     * creates duplicates for the same phone number.
     */
    public function findOrCreateCustomerFromWhatsApp(
        string $whatsappPhone,
        ?string $displayName = null,
    ): Customer {
        $existing = $this->customers->findByWhatsAppPhone($whatsappPhone);
        if ($existing !== null) {
            return $existing;
        }

        $id = $this->customers->create(
            name: $displayName ?? $whatsappPhone,
            whatsappPhone: $whatsappPhone,
        );

        return Customer::fromRow([
            'id' => $id,
            'company_id' => 0, // populated from repo context; this stub is for return type
            'name' => $displayName ?? $whatsappPhone,
            'phone' => null,
            'email' => null,
            'whatsapp_phone' => $whatsappPhone,
            'address' => null,
            'notes' => null,
            'tags' => '[]',
            'custom_fields' => '{}',
            'created_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
        ]);
    }

    public function createLeadFromWhatsApp(
        string $name,
        string $whatsappPhone,
        ?float $estimatedValue = null,
        ?int $assignedUserId = null,
        array $customFields = [],
    ): Lead {
        $id = $this->leads->create(
            name: $name,
            source: LeadSource::WhatsApp,
            phone: $whatsappPhone,
            value: $estimatedValue,
            assignedUserId: $assignedUserId,
            customFields: $customFields,
        );

        return $this->leads->findById($id)
            ?? throw new \RuntimeException("Lead {$id} not found immediately after creation.");
    }

    public function createLeadFromWebsite(
        string $name,
        ?string $email = null,
        ?string $phone = null,
        ?float $estimatedValue = null,
        array $customFields = [],
    ): Lead {
        $id = $this->leads->create(
            name: $name,
            source: LeadSource::Website,
            phone: $phone,
            email: $email,
            value: $estimatedValue,
            customFields: $customFields,
        );

        return $this->leads->findById($id)
            ?? throw new \RuntimeException("Lead {$id} not found immediately after creation.");
    }

    /**
     * Convert a won lead into a Customer record, or link to an existing
     * one if the phone/email already matches a customer.
     */
    public function convertLeadToCustomer(Lead $lead): Customer
    {
        if ($lead->isConverted()) {
            $customer = $this->customers->findByWhatsAppPhone((string) $lead->phone)
                ?? throw new \RuntimeException("Lead already converted but customer not found.");

            return $customer;
        }

        // Try linking to existing customer first.
        $existing = null;
        if ($lead->phone !== null) {
            $existing = $this->customers->findByWhatsAppPhone($lead->phone);
        }
        if ($existing === null && $lead->email !== null) {
            $existing = $this->customers->findByEmail($lead->email);
        }

        if ($existing !== null) {
            $this->leads->convert($lead->id, $existing->id);

            return $existing;
        }

        // Create new customer.
        $customerId = $this->customers->create(
            name: $lead->name,
            whatsappPhone: $lead->phone,
            phone: $lead->phone,
            email: $lead->email,
        );
        $this->leads->convert($lead->id, $customerId);

        return Customer::fromRow([
            'id' => $customerId,
            'company_id' => 0,
            'name' => $lead->name,
            'phone' => $lead->phone,
            'email' => $lead->email,
            'whatsapp_phone' => $lead->phone,
            'address' => null,
            'notes' => null,
            'tags' => '[]',
            'custom_fields' => '{}',
            'created_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
        ]);
    }

    public function updateLeadStatus(int $leadId, LeadStatus $status, int $byUserId, ?string $note = null): void
    {
        $this->leads->setStatus($leadId, $status);

        if ($note !== null) {
            $this->notes->addNote('lead', $leadId, $note, $byUserId);
        }
    }

    public function addNote(
        string $entityType,
        int $entityId,
        string $content,
        int $byUserId,
        bool $isInternal = false,
    ): void {
        $this->notes->addNote($entityType, $entityId, $content, $byUserId, $isInternal);
    }
}
