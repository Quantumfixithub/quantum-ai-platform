<?php

declare(strict_types=1);

namespace QuantumAI\PublicApi\Controllers;

use QuantumAI\PublicApi\ApiValidator;
use QuantumAI\PublicApi\DTO\ApiRequest;
use QuantumAI\PublicApi\DTO\ApiResponse;
use QuantumAI\Sales\DTO\LineItem;
use QuantumAI\Sales\SalesService;

/**
 * POST /api/v1/quotes
 *
 * Create a draft quotation from the external website, typically after a
 * visitor fills in a quote request form. The platform auto-assigns it to
 * the tenant's default currency and tax rate.
 * Required scope: quotes:write
 *
 * Body:
 *   customer_name  string   required
 *   email          string   optional
 *   phone          string   optional
 *   items          array    required  [{description, quantity, unit_price, discount_percent?}]
 *   currency       string   optional  defaults to tenant default
 *   tax_percent    number   optional
 *   notes          string   optional
 *   valid_for_days integer  optional  defaults to 30
 *
 * Response 201:
 *   { "success": true, "data": { "id": 1, "document_number": "QUO-...", "grand_total": 55250.00, ... } }
 */
final class QuoteController
{
    public function __construct(
        private readonly SalesService $sales,
    ) {
    }

    public function create(ApiRequest $request): ApiResponse
    {
        $v = new ApiValidator($request->body);
        $v->required('customer_name')->string('customer_name')->maxLength('customer_name', 255);
        $v->email('email');
        $v->phone('phone');
        $v->required('items');

        if ($v->fails()) {
            return ApiResponse::validationError($v->errors());
        }

        $rawItems = $request->get('items', []);
        if (!is_array($rawItems) || $rawItems === []) {
            return ApiResponse::validationError(['items' => 'At least one line item is required.']);
        }

        // Validate each item
        $lineItems = [];
        foreach ($rawItems as $i => $raw) {
            $iv = new ApiValidator(is_array($raw) ? $raw : []);
            $iv->required('description')->required('quantity')->required('unit_price');
            $iv->positiveNumber('quantity')->positiveNumber('unit_price');
            if ($iv->fails()) {
                $fieldErrors = [];
                foreach ($iv->errors() as $field => $msg) {
                    $fieldErrors["items.{$i}.{$field}"] = $msg;
                }

                return ApiResponse::validationError($fieldErrors);
            }

            $lineItems[] = new LineItem(
                description: (string) ($raw['description'] ?? ''),
                quantity: (float) ($raw['quantity'] ?? 1),
                unitPrice: (float) ($raw['unit_price'] ?? 0),
                discountPercent: (float) ($raw['discount_percent'] ?? 0),
            );
        }

        try {
            $quote = $this->sales->createQuotation(
                lineItems: $lineItems,
                currency: $request->getString('currency', 'NGN'),
                taxPercent: $request->getFloat('tax_percent', 0.0) ?? 0.0,
                notes: $request->getString('notes') ?: null,
                validForDays: $request->getInt('valid_for_days', 30) ?? 30,
            );

            return ApiResponse::created(array_merge($quote->toSummaryArray(), [
                'customer_name' => $request->getString('customer_name'),
                'line_items' => array_map(
                    static fn (LineItem $l) => $l->toArray(),
                    $quote->lineItems,
                ),
            ]));
        } catch (\Throwable $e) {
            error_log('[QuoteController] ' . $e->getMessage());

            return ApiResponse::serverError();
        }
    }
}
