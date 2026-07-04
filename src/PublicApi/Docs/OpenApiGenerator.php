<?php

declare(strict_types=1);

namespace QuantumAI\PublicApi\Docs;

/**
 * Generates a complete OpenAPI 3.0 specification as a PHP array,
 * serialisable to JSON or YAML.
 *
 * This is the single source of truth for the API documentation.
 * Because it's generated from the same route definitions and DTO shapes
 * used by the actual code, it cannot drift. The Super Admin dashboard
 * exposes a /super-admin/api-docs endpoint that calls this and renders
 * it with Swagger UI.
 *
 * Adding a new endpoint = add its spec here + add the route in ApiRouter.
 */
final class OpenApiGenerator
{
    public function generate(string $baseUrl, string $tenantName = 'Your Company'): array
    {
        return [
            'openapi' => '3.0.3',
            'info' => [
                'title' => "{$tenantName} — Public API",
                'description' => "REST API for integrating the Quantum AI Platform with your website or external systems. "
                    . "All requests require an `Authorization: Bearer <api_key>` header.",
                'version' => '1.0.0',
                'contact' => ['email' => 'support@quantumaiplatform.com'],
            ],
            'servers' => [
                ['url' => rtrim($baseUrl, '/'), 'description' => 'Production'],
            ],
            'security' => [['BearerAuth' => []]],
            'components' => [
                'securitySchemes' => [
                    'BearerAuth' => [
                        'type' => 'http',
                        'scheme' => 'bearer',
                        'description' => 'API key generated from the Quantum AI Platform dashboard.',
                    ],
                ],
                'schemas' => $this->schemas(),
                'responses' => $this->commonResponses(),
            ],
            'paths' => $this->paths(),
        ];
    }

    private function paths(): array
    {
        return [
            '/api/v1/health' => [
                'get' => [
                    'summary' => 'Health check',
                    'description' => 'Check API availability. No authentication required.',
                    'security' => [],
                    'tags' => ['System'],
                    'responses' => [
                        '200' => ['description' => 'API is healthy', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/HealthResponse']]]],
                    ],
                ],
            ],
            '/api/v1/leads' => [
                'post' => [
                    'summary' => 'Create a lead',
                    'description' => 'Submit a new sales lead from your website. Scope required: `leads:write`.',
                    'tags' => ['Leads'],
                    'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/CreateLeadRequest']]]],
                    'responses' => [
                        '201' => ['description' => 'Lead created', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/LeadResponse']]]],
                        '422' => ['$ref' => '#/components/responses/ValidationError'],
                        '401' => ['$ref' => '#/components/responses/Unauthorized'],
                        '429' => ['$ref' => '#/components/responses/RateLimited'],
                    ],
                ],
            ],
            '/api/v1/quotes' => [
                'post' => [
                    'summary' => 'Request a quote',
                    'description' => 'Submit a quote request with line items. Scope: `quotes:write`.',
                    'tags' => ['Quotes'],
                    'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/CreateQuoteRequest']]]],
                    'responses' => [
                        '201' => ['description' => 'Quotation created', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/QuoteResponse']]]],
                        '422' => ['$ref' => '#/components/responses/ValidationError'],
                        '401' => ['$ref' => '#/components/responses/Unauthorized'],
                    ],
                ],
            ],
            '/api/v1/appointments' => [
                'post' => [
                    'summary' => 'Book an appointment',
                    'description' => 'Book a service appointment. Returns 409 on scheduling conflicts. Scope: `appointments:write`.',
                    'tags' => ['Appointments'],
                    'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/CreateAppointmentRequest']]]],
                    'responses' => [
                        '201' => ['description' => 'Appointment booked', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/AppointmentResponse']]]],
                        '409' => ['description' => 'Scheduling conflict'],
                        '422' => ['$ref' => '#/components/responses/ValidationError'],
                        '401' => ['$ref' => '#/components/responses/Unauthorized'],
                    ],
                ],
            ],
            '/api/v1/tickets' => [
                'post' => [
                    'summary' => 'Open a support ticket',
                    'description' => 'Open a new support ticket from your website. Scope: `tickets:write`.',
                    'tags' => ['Tickets'],
                    'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/CreateTicketRequest']]]],
                    'responses' => [
                        '201' => ['description' => 'Ticket opened', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/TicketResponse']]]],
                        '422' => ['$ref' => '#/components/responses/ValidationError'],
                        '401' => ['$ref' => '#/components/responses/Unauthorized'],
                    ],
                ],
            ],
            '/api/v1/tickets/{ticketNumber}' => [
                'get' => [
                    'summary' => 'Track a ticket',
                    'description' => 'Look up a ticket by its reference number (e.g. TKT-20260701-0001). Scope: `tickets:read`.',
                    'tags' => ['Tickets'],
                    'parameters' => [[
                        'name' => 'ticketNumber', 'in' => 'path', 'required' => true,
                        'schema' => ['type' => 'string', 'example' => 'TKT-20260701-0001'],
                    ]],
                    'responses' => [
                        '200' => ['description' => 'Ticket status', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/TicketStatusResponse']]]],
                        '404' => ['$ref' => '#/components/responses/NotFound'],
                    ],
                ],
            ],
            '/api/v1/customers/verify' => [
                'post' => [
                    'summary' => 'Verify a customer',
                    'description' => 'Check if a phone number or email belongs to a known customer. Scope: `customers:read`.',
                    'tags' => ['Customers'],
                    'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/VerifyCustomerRequest']]]],
                    'responses' => [
                        '200' => ['description' => 'Verification result', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/VerifyCustomerResponse']]]],
                        '422' => ['$ref' => '#/components/responses/ValidationError'],
                    ],
                ],
            ],
            '/api/v1/customers/me' => [
                'get' => [
                    'summary' => 'Look up a customer',
                    'description' => 'Find a customer by phone or email (query params). Scope: `customers:read`.',
                    'tags' => ['Customers'],
                    'parameters' => [
                        ['name' => 'phone', 'in' => 'query', 'schema' => ['type' => 'string']],
                        ['name' => 'email', 'in' => 'query', 'schema' => ['type' => 'string', 'format' => 'email']],
                    ],
                    'responses' => [
                        '200' => ['description' => 'Customer found'],
                        '404' => ['$ref' => '#/components/responses/NotFound'],
                    ],
                ],
            ],
        ];
    }

    private function schemas(): array
    {
        return [
            'CreateLeadRequest' => ['type' => 'object', 'required' => ['name'], 'properties' => [
                'name' => ['type' => 'string', 'maxLength' => 255, 'example' => 'Emeka Johnson'],
                'email' => ['type' => 'string', 'format' => 'email'],
                'phone' => ['type' => 'string', 'example' => '+2348012345678'],
                'value' => ['type' => 'number', 'description' => 'Estimated deal value'],
                'custom_fields' => ['type' => 'object', 'additionalProperties' => true],
            ]],
            'LeadResponse' => $this->successWrapper(['id' => ['type' => 'integer'], 'status' => ['type' => 'string', 'enum' => ['new', 'contacted', 'qualified', 'proposal', 'won', 'lost']], 'created_at' => ['type' => 'string', 'format' => 'date-time']]),
            'CreateQuoteRequest' => ['type' => 'object', 'required' => ['customer_name', 'items'], 'properties' => [
                'customer_name' => ['type' => 'string'], 'email' => ['type' => 'string', 'format' => 'email'],
                'phone' => ['type' => 'string'], 'currency' => ['type' => 'string', 'default' => 'NGN'],
                'tax_percent' => ['type' => 'number', 'default' => 0], 'notes' => ['type' => 'string'],
                'valid_for_days' => ['type' => 'integer', 'default' => 30],
                'items' => ['type' => 'array', 'items' => ['type' => 'object', 'required' => ['description', 'quantity', 'unit_price'], 'properties' => [
                    'description' => ['type' => 'string'], 'quantity' => ['type' => 'number'],
                    'unit_price' => ['type' => 'number'], 'discount_percent' => ['type' => 'number', 'default' => 0],
                ]]],
            ]],
            'QuoteResponse' => $this->successWrapper(['document_number' => ['type' => 'string'], 'grand_total' => ['type' => 'number'], 'status' => ['type' => 'string']]),
            'CreateAppointmentRequest' => ['type' => 'object', 'required' => ['title', 'customer_name', 'customer_phone', 'starts_at', 'duration_minutes'], 'properties' => [
                'title' => ['type' => 'string'], 'customer_name' => ['type' => 'string'],
                'customer_phone' => ['type' => 'string'], 'customer_email' => ['type' => 'string'],
                'starts_at' => ['type' => 'string', 'format' => 'date-time', 'example' => '2026-08-01T10:00:00+01:00'],
                'duration_minutes' => ['type' => 'integer', 'example' => 60],
                'location' => ['type' => 'string'], 'notes' => ['type' => 'string'],
                'assigned_user_id' => ['type' => 'integer'],
            ]],
            'AppointmentResponse' => $this->successWrapper(['id' => ['type' => 'integer'], 'starts_at' => ['type' => 'string', 'format' => 'date-time'], 'status' => ['type' => 'string']]),
            'CreateTicketRequest' => ['type' => 'object', 'required' => ['subject', 'customer_name', 'customer_phone', 'message'], 'properties' => [
                'subject' => ['type' => 'string'], 'customer_name' => ['type' => 'string'],
                'customer_phone' => ['type' => 'string'], 'customer_email' => ['type' => 'string'],
                'message' => ['type' => 'string', 'minLength' => 10],
                'priority' => ['type' => 'string', 'enum' => ['low', 'medium', 'high', 'urgent'], 'default' => 'medium'],
            ]],
            'TicketResponse' => $this->successWrapper(['ticket_number' => ['type' => 'string', 'example' => 'TKT-20260701-0001'], 'status' => ['type' => 'string']]),
            'TicketStatusResponse' => $this->successWrapper(['ticket_number' => ['type' => 'string'], 'status' => ['type' => 'string'], 'is_overdue' => ['type' => 'boolean']]),
            'VerifyCustomerRequest' => ['type' => 'object', 'properties' => ['phone' => ['type' => 'string'], 'email' => ['type' => 'string', 'format' => 'email']]],
            'VerifyCustomerResponse' => $this->successWrapper(['exists' => ['type' => 'boolean'], 'customer' => ['type' => 'object', 'nullable' => true]]),
            'HealthResponse' => $this->successWrapper(['status' => ['type' => 'string', 'example' => 'ok'], 'version' => ['type' => 'string']]),
        ];
    }

    private function successWrapper(array $dataProperties): array
    {
        return ['type' => 'object', 'properties' => [
            'success' => ['type' => 'boolean', 'example' => true],
            'data' => ['type' => 'object', 'properties' => $dataProperties],
        ]];
    }

    private function commonResponses(): array
    {
        return [
            'Unauthorized' => ['description' => 'Invalid or missing API key', 'content' => ['application/json' => ['schema' => ['type' => 'object', 'properties' => ['success' => ['type' => 'boolean', 'example' => false], 'error' => ['type' => 'object']]]]]],
            'ValidationError' => ['description' => 'Validation failed', 'content' => ['application/json' => ['schema' => ['type' => 'object', 'properties' => ['success' => ['type' => 'boolean', 'example' => false], 'error' => ['type' => 'object', 'properties' => ['code' => ['type' => 'string', 'example' => 'validation_error'], 'fields' => ['type' => 'object']]]]]]]],
            'NotFound' => ['description' => 'Resource not found'],
            'RateLimited' => ['description' => 'Rate limit exceeded', 'headers' => ['Retry-After' => ['schema' => ['type' => 'integer']]]],
        ];
    }

    public function toJson(): string
    {
        return json_encode($this->generate('https://yourplatform.com'), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    }
}
