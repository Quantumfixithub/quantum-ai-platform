<?php

declare(strict_types=1);

namespace QuantumAI\PublicApi\Controllers;

use QuantumAI\Appointments\AppointmentService;
use QuantumAI\CRM\CrmService;
use QuantumAI\PublicApi\ApiValidator;
use QuantumAI\PublicApi\DTO\ApiRequest;
use QuantumAI\PublicApi\DTO\ApiResponse;

/**
 * POST /api/v1/appointments
 *
 * Book an appointment from the external website's booking widget.
 * Required scope: appointments:write
 *
 * Body:
 *   title            string   required  e.g. "AC Service", "Consultation"
 *   customer_name    string   required
 *   customer_phone   string   required
 *   customer_email   string   optional
 *   starts_at        string   required  ISO 8601 datetime
 *   duration_minutes integer  required  Appointment length in minutes
 *   location         string   optional
 *   notes            string   optional
 *   assigned_user_id integer  optional  Staff member to assign
 *
 * Response 201:
 *   { "success": true, "data": { "id": 10, "title": "...", "starts_at": "...", "status": "scheduled" } }
 */
final class AppointmentController
{
    public function __construct(
        private readonly AppointmentService $appointments,
        private readonly CrmService $crm,
    ) {
    }

    public function create(ApiRequest $request): ApiResponse
    {
        $v = new ApiValidator($request->body);
        $v->required('title')->string('title')->maxLength('title', 255);
        $v->required('customer_name')->string('customer_name')->maxLength('customer_name', 255);
        $v->required('customer_phone')->phone('customer_phone');
        $v->email('customer_email');
        $v->required('starts_at')->dateTime('starts_at');
        $v->required('duration_minutes')->numeric('duration_minutes')->positiveNumber('duration_minutes');

        if ($v->fails()) {
            return ApiResponse::validationError($v->errors());
        }

        try {
            $startsAt = new \DateTimeImmutable($request->getString('starts_at'));

            if ($startsAt < new \DateTimeImmutable()) {
                return ApiResponse::validationError(['starts_at' => 'Appointment must be scheduled in the future.']);
            }

            // Find or create customer from the provided contact details.
            $customer = $this->crm->findOrCreateCustomerFromWhatsApp(
                whatsappPhone: $request->getString('customer_phone'),
                displayName: $request->getString('customer_name'),
            );

            $appointment = $this->appointments->book(
                title: $request->getString('title'),
                startsAt: $startsAt,
                durationMinutes: $request->getInt('duration_minutes') ?? 60,
                customerId: $customer->id,
                assignedUserId: $request->getInt('assigned_user_id'),
                location: $request->getString('location') ?: null,
                notes: $request->getString('notes') ?: null,
                checkConflicts: true,
            );

            return ApiResponse::created([
                'id' => $appointment->id,
                'title' => $appointment->title,
                'starts_at' => $appointment->startsAt->format(DATE_ATOM),
                'ends_at' => $appointment->endsAt->format(DATE_ATOM),
                'duration_minutes' => $appointment->durationMinutes(),
                'status' => $appointment->status->value,
                'location' => $appointment->location,
                'customer_id' => $appointment->customerId,
            ]);
        } catch (\RuntimeException $e) {
            // Conflict detected — return a meaningful 409 rather than 500.
            if (str_contains($e->getMessage(), 'conflicting')) {
                return ApiResponse::error(
                    'scheduling_conflict',
                    'The requested time slot is unavailable. Please choose a different time.',
                    409,
                );
            }

            error_log('[AppointmentController] ' . $e->getMessage());

            return ApiResponse::serverError();
        }
    }
}
