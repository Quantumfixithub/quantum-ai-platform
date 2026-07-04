<?php

declare(strict_types=1);

namespace QuantumAI\PublicApi\Controllers;

use QuantumAI\CRM\CrmService;
use QuantumAI\PublicApi\ApiValidator;
use QuantumAI\PublicApi\DTO\ApiRequest;
use QuantumAI\PublicApi\DTO\ApiResponse;
use QuantumAI\Support\DTO\TicketPriority;
use QuantumAI\Support\SupportService;

/**
 * POST /api/v1/tickets        — Open a support ticket from the website
 * GET  /api/v1/tickets/{ref}  — Track a ticket by its reference number
 *
 * Required scope: tickets:write (POST), tickets:read (GET)
 *
 * POST body:
 *   subject          string   required  Short description of the issue
 *   customer_name    string   required
 *   customer_phone   string   required
 *   customer_email   string   optional
 *   message          string   required  Initial ticket message
 *   priority         string   optional  low|medium|high|urgent (default: medium)
 *
 * GET response:
 *   { "success": true, "data": { "ticket_number": "TKT-...", "status": "open", ... } }
 */
final class TicketController
{
    public function __construct(
        private readonly SupportService $support,
        private readonly CrmService $crm,
    ) {
    }

    public function create(ApiRequest $request): ApiResponse
    {
        $v = new ApiValidator($request->body);
        $v->required('subject')->string('subject')->maxLength('subject', 500);
        $v->required('customer_name')->string('customer_name')->maxLength('customer_name', 255);
        $v->required('customer_phone')->phone('customer_phone');
        $v->email('customer_email');
        $v->required('message')->string('message')->minLength('message', 10);
        $v->inList('priority', ['low', 'medium', 'high', 'urgent']);

        if ($v->fails()) {
            return ApiResponse::validationError($v->errors());
        }

        try {
            $customer = $this->crm->findOrCreateCustomerFromWhatsApp(
                whatsappPhone: $request->getString('customer_phone'),
                displayName: $request->getString('customer_name'),
            );

            $priority = TicketPriority::tryFrom($request->getString('priority', 'medium'))
                ?? TicketPriority::Medium;

            // Use customer id as a stand-in for user id here — in the full
            // MVC wiring this would come from the API key's associated user.
            $ticket = $this->support->openFromWebsite(
                subject: $request->getString('subject'),
                customerId: $customer->id,
                priority: $priority,
                initialMessage: $request->getString('message'),
                openedByUserId: null, // API-sourced tickets have no specific staff author
            );

            return ApiResponse::created([
                'id' => $ticket->id,
                'ticket_number' => $ticket->ticketNumber,
                'subject' => $ticket->subject,
                'status' => $ticket->status->value,
                'priority' => $ticket->priority->value,
                'channel' => $ticket->channel,
                'customer_id' => $ticket->customerId,
                'created_at' => $ticket->createdAt->format(DATE_ATOM),
            ], [
                'track_url_hint' => "/api/v1/tickets/{$ticket->ticketNumber}",
            ]);
        } catch (\Throwable $e) {
            error_log('[TicketController::create] ' . $e->getMessage());

            return ApiResponse::serverError();
        }
    }

    public function track(ApiRequest $request, string $ticketNumber): ApiResponse
    {
        if (!preg_match('/^TKT-\d{8}-\d{4}$/', $ticketNumber)) {
            return ApiResponse::notFound('Invalid ticket reference format.');
        }

        try {
            $ticket = $this->support->findByNumber($ticketNumber);

            if ($ticket === null) {
                return ApiResponse::notFound("Ticket {$ticketNumber} not found.");
            }

            return ApiResponse::ok([
                'ticket_number' => $ticket->ticketNumber,
                'subject' => $ticket->subject,
                'status' => $ticket->status->value,
                'priority' => $ticket->priority->value,
                'is_overdue' => $ticket->isOverdue(),
                'created_at' => $ticket->createdAt->format(DATE_ATOM),
                'resolved_at' => $ticket->resolvedAt?->format(DATE_ATOM),
            ]);
        } catch (\Throwable $e) {
            error_log('[TicketController::track] ' . $e->getMessage());

            return ApiResponse::serverError();
        }
    }
}
