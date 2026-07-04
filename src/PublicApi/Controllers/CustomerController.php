<?php

declare(strict_types=1);

namespace QuantumAI\PublicApi\Controllers;

use QuantumAI\CRM\Repositories\CustomerRepository;
use QuantumAI\PublicApi\ApiValidator;
use QuantumAI\PublicApi\DTO\ApiRequest;
use QuantumAI\PublicApi\DTO\ApiResponse;

/**
 * POST /api/v1/customers/verify  — Check if a phone/email is a known customer
 * GET  /api/v1/customers/me      — Look up a customer by phone (passed as query param)
 *
 * Required scope: customers:read
 *
 * Verify body:
 *   phone    string  optional  (one of phone or email required)
 *   email    string  optional
 *
 * These endpoints intentionally return minimal data — enough for the
 * website to personalise a returning visitor's experience (e.g. pre-fill
 * a form) without exposing the full CRM record through an unauthenticated
 * channel. The API key scope controls which fields are visible.
 */
final class CustomerController
{
    public function __construct(
        private readonly CustomerRepository $customers,
    ) {
    }

    public function verify(ApiRequest $request): ApiResponse
    {
        $phone = $request->getString('phone') ?: null;
        $email = $request->getString('email') ?: null;

        if ($phone === null && $email === null) {
            return ApiResponse::validationError([
                'phone' => 'At least one of phone or email is required.',
            ]);
        }

        $v = new ApiValidator($request->body);
        if ($phone !== null) $v->phone('phone');
        if ($email !== null) $v->email('email');

        if ($v->fails()) {
            return ApiResponse::validationError($v->errors());
        }

        try {
            $customer = null;

            if ($phone !== null) {
                $customer = $this->customers->findByWhatsAppPhone($phone);
            }
            if ($customer === null && $email !== null) {
                $customer = $this->customers->findByEmail($email);
            }

            if ($customer === null) {
                return ApiResponse::ok([
                    'exists' => false,
                    'customer' => null,
                ]);
            }

            return ApiResponse::ok([
                'exists' => true,
                'customer' => [
                    'id' => $customer->id,
                    'name' => $customer->name,
                    // Return only safe fields — never expose internal notes,
                    // tags, or custom fields through this public endpoint.
                    'has_whatsapp' => $customer->whatsappPhone !== null,
                    'member_since' => $customer->createdAt->format('Y-m'),
                ],
            ]);
        } catch (\Throwable $e) {
            error_log('[CustomerController::verify] ' . $e->getMessage());

            return ApiResponse::serverError();
        }
    }

    public function lookup(ApiRequest $request): ApiResponse
    {
        $phone = $request->query['phone'] ?? '';
        $email = $request->query['email'] ?? '';

        if ($phone === '' && $email === '') {
            return ApiResponse::error('missing_param', 'Provide phone or email as a query parameter.', 400);
        }

        try {
            $customer = null;
            if ($phone !== '') {
                $customer = $this->customers->findByWhatsAppPhone($phone);
            }
            if ($customer === null && $email !== '') {
                $customer = $this->customers->findByEmail($email);
            }

            if ($customer === null) {
                return ApiResponse::notFound('No customer found with the provided contact details.');
            }

            return ApiResponse::ok([
                'id' => $customer->id,
                'name' => $customer->name,
                'has_whatsapp' => $customer->whatsappPhone !== null,
                'member_since' => $customer->createdAt->format('Y-m'),
            ]);
        } catch (\Throwable $e) {
            error_log('[CustomerController::lookup] ' . $e->getMessage());

            return ApiResponse::serverError();
        }
    }
}
