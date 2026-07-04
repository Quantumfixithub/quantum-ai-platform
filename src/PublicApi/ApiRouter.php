<?php

declare(strict_types=1);

namespace QuantumAI\PublicApi;

use QuantumAI\PublicApi\DTO\ApiRequest;
use QuantumAI\PublicApi\DTO\ApiResponse;
use QuantumAI\PublicApi\Middleware\ApiAuthMiddleware;

/**
 * Public REST API router.  Version prefix: /api/v1
 *
 * Route table (method, path pattern, scope, handler):
 *   POST  /api/v1/leads                  leads:write      LeadController::create
 *   POST  /api/v1/quotes                 quotes:write     QuoteController::create
 *   POST  /api/v1/appointments           appointments:write AppointmentController::create
 *   POST  /api/v1/tickets                tickets:write    TicketController::create
 *   GET   /api/v1/tickets/{ref}          tickets:read     TicketController::track
 *   POST  /api/v1/customers/verify       customers:read   CustomerController::verify
 *   GET   /api/v1/customers/me           customers:read   CustomerController::lookup
 *   GET   /api/v1/health                 (none)           healthCheck
 *
 * All routes (except /health) require a valid Bearer token. The scope
 * listed is the minimum scope checked for that route; API keys with
 * scope ['*'] pass all scope checks.
 *
 * Adding a new route = add one entry to $this->routes. Nothing else changes.
 */
final class ApiRouter
{
    /**
     * @param array<string, mixed> $services Pre-constructed controller instances.
     *   Keyed by controller class name.
     */
    public function __construct(
        private readonly ApiAuthMiddleware $auth,
        private readonly array $services,
    ) {
    }

    public function dispatch(string $method, string $path): never
    {
        $method = strtoupper($method);

        // Health check — no auth required.
        if ($method === 'GET' && $path === '/api/v1/health') {
            ApiResponse::ok(['status' => 'ok', 'version' => '1.0'])->send();
        }

        // Resolve Authorization header.
        $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
        $clientIp = $_SERVER['HTTP_X_FORWARDED_FOR']
            ?? $_SERVER['REMOTE_ADDR']
            ?? '0.0.0.0';

        // Route matching — extract path variables before auth so we have
        // the ticket number for the track route.
        [$routeMatch, $pathVars] = $this->matchRoute($method, $path);

        if ($routeMatch === null) {
            ApiResponse::notFound("No route matched {$method} {$path}.")->send();
        }

        [$scope, $controllerClass, $controllerMethod] = $routeMatch;

        // Auth + rate limit. Sends 401/429 and exits if it fails.
        $resolvedContext = $this->auth->authenticate($authHeader, (string) $clientIp, $scope);

        // Build the normalised request object.
        $apiRequest = ApiRequest::fromGlobals($resolvedContext);

        // Dispatch to controller.
        $controller = $this->services[$controllerClass]
            ?? throw new \RuntimeException("Controller not registered: {$controllerClass}");

        $response = $pathVars !== []
            ? $controller->$controllerMethod($apiRequest, ...array_values($pathVars))
            : $controller->$controllerMethod($apiRequest);

        $response->send();
    }

    /**
     * @return array{0: array{0: ?string, 1: string, 2: string}|null, 1: array<string, string>}
     */
    private function matchRoute(string $method, string $path): array
    {
        $routes = [
            // [method, pattern, scope, controller, method]
            ['POST', '#^/api/v1/leads$#', 'leads:write', Controllers\LeadController::class, 'create'],
            ['POST', '#^/api/v1/quotes$#', 'quotes:write', Controllers\QuoteController::class, 'create'],
            ['POST', '#^/api/v1/appointments$#', 'appointments:write', Controllers\AppointmentController::class, 'create'],
            ['POST', '#^/api/v1/tickets$#', 'tickets:write', Controllers\TicketController::class, 'create'],
            ['GET',  '#^/api/v1/tickets/(?P<ref>TKT-[0-9\-]+)$#', 'tickets:read', Controllers\TicketController::class, 'track'],
            ['POST', '#^/api/v1/customers/verify$#', 'customers:read', Controllers\CustomerController::class, 'verify'],
            ['GET',  '#^/api/v1/customers/me$#', 'customers:read', Controllers\CustomerController::class, 'lookup'],
        ];

        foreach ($routes as [$routeMethod, $pattern, $scope, $controller, $action]) {
            if ($routeMethod !== $method) {
                continue;
            }
            if (preg_match($pattern, $path, $matches)) {
                // Filter out integer-keyed matches (keep only named captures).
                $vars = array_filter(
                    $matches,
                    static fn ($k) => is_string($k),
                    ARRAY_FILTER_USE_KEY,
                );

                return [[$scope, $controller, $action], $vars];
            }
        }

        return [null, []];
    }
}
