<?php

declare(strict_types=1);

namespace QuantumAI\PublicApi\Controllers;

use QuantumAI\CRM\CrmService;
use QuantumAI\CRM\DTO\LeadSource;
use QuantumAI\PublicApi\ApiValidator;
use QuantumAI\PublicApi\DTO\ApiRequest;
use QuantumAI\PublicApi\DTO\ApiResponse;

/**
 * POST /api/v1/leads
 *
 * Allows the tenant's external website to submit a new lead.
 * Required scope: leads:write
 *
 * Body:
 *   name          string  required  Full name of the lead
 *   email         string  optional  Email address
 *   phone         string  optional  Phone number (E.164 preferred)
 *   value         number  optional  Estimated deal value
 *   custom_fields object  optional  Any extra fields
 *
 * Response 201:
 *   { "success": true, "data": { "id": 42, "status": "new", ... } }
 */
final class LeadController
{
    public function __construct(
        private readonly CrmService $crm,
    ) {
    }

    public function create(ApiRequest $request): ApiResponse
    {
        $v = new ApiValidator($request->body);
        $v->required('name')->string('name')->maxLength('name', 255);
        $v->email('email');
        $v->phone('phone');
        $v->positiveNumber('value');

        if ($v->fails()) {
            return ApiResponse::validationError($v->errors());
        }

        try {
            $lead = $this->crm->createLeadFromWebsite(
                name: $request->getString('name'),
                email: $request->getString('email') ?: null,
                phone: $request->getString('phone') ?: null,
                estimatedValue: $request->getFloat('value'),
                customFields: is_array($request->get('custom_fields')) ? $request->get('custom_fields') : [],
            );

            return ApiResponse::created([
                'id' => $lead->id,
                'status' => $lead->status->value,
                'source' => $lead->source->value,
                'name' => $lead->name,
                'created_at' => $lead->createdAt->format(DATE_ATOM),
            ]);
        } catch (\Throwable $e) {
            error_log('[LeadController] ' . $e->getMessage());

            return ApiResponse::serverError();
        }
    }
}
