<?php

declare(strict_types=1);

/**
 * Front Controller — the only public PHP file.
 * All requests are routed here via the web server rewrite rules.
 * Nginx config: try_files $uri $uri/ /index.php;
 * Apache:       RewriteRule ^ /index.php [L]
 */

$app = require dirname(__DIR__) . '/bootstrap.php';

/** @var \QuantumAI\Platform\Install\InstallationGuard $installGuard */
$installGuard = $app['installGuard'];

$requestPath = strtok($_SERVER['REQUEST_URI'] ?? '/', '?') ?: '/';
$requestMethod = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

// ── Health Check ─────────────────────────────────────────────────────────
// Intentionally handled BEFORE the install guard: platform health checks
// (Render, load balancers, uptime monitors) must always get a fast, honest
// 200/503 regardless of application "installed" state, and must never be
// redirected.
if ($requestMethod === 'GET' && $requestPath === '/api/v1/health') {
    try {
        $pdo = createPdo();
        $pdo->query('SELECT 1');
    } catch (\Throwable $e) {
        http_response_code(503);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'error' => ['code' => 'DATABASE_UNAVAILABLE', 'message' => 'Database connection failed.']]);
        exit;
    }
    http_response_code(200);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => true, 'data' => ['status' => 'ok', 'version' => PLATFORM_VERSION]]);
    exit;
}

// ── Install Wizard ───────────────────────────────────────────────────────
// Deployments on Render run migrations automatically (see
// docker/start-web.sh and bin/migrate.php) and set INSTALLED=true, so the
// interactive wizard is never required. This route is kept only as a safe,
// non-fatal fallback for anyone who reaches /install directly (the previous
// version of this file `require`d a src/Platform/Install/wizard.php that
// did not exist anywhere in the codebase, which would fatal-error).
if (str_starts_with($requestPath, '/install')) {
    if ($installGuard->isInstalled()) {
        header('Location: /');
        exit;
    }

    http_response_code(200);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html><head><title>Quantum AI Platform — Setup</title></head><body>'
       . '<h1>Quantum AI Platform</h1>'
       . '<p>This deployment has not finished initializing yet. If you are the operator, '
       . 'confirm that database migrations have run (<code>php bin/migrate.php</code>) and that '
       . '<code>INSTALLED=true</code> is set in the environment, then reload this page.</p>'
       . '</body></html>';
    exit;
}

// ── Block access if not installed ────────────────────────────────────────
if (!$installGuard->isInstalled()) {
    header('Location: /install');
    exit;
}

// ── Wire DB + services ───────────────────────────────────────────────────
try {
    $pdo = createPdo();
    $services = buildServices($pdo);
} catch (\Exception $e) {
    http_response_code(503);
    echo json_encode(['error' => 'Database connection failed. Please check configuration.']);
    exit;
}

// ── Public API ───────────────────────────────────────────────────────────
if (str_starts_with($requestPath, '/api/')) {
    $rateLimiter = new \QuantumAI\PublicApi\RateLimit\RateLimiter(
        new \QuantumAI\PublicApi\RateLimit\DatabaseRateLimitStore($pdo),
    );

    $authMiddleware = new \QuantumAI\PublicApi\Middleware\ApiAuthMiddleware(
        new \QuantumAI\PublicApi\ApiKeyRepository(
            $pdo,
            \QuantumAI\Tenancy\TenantContext::none(),
        ),
        $rateLimiter,
        $services['audit'],
        $pdo,
    );

    // Controllers are constructed on-demand only for the matched route.
    // Full DI wiring for each controller happens in their factories (not shown
    // here to keep this entry point readable) — the pattern is:
    //   new LeadController(new CrmService(new LeadRepository($pdo, $tenantCtx), ...))
    // where $tenantCtx is resolved from the API key by ApiAuthMiddleware.

    $router = new \QuantumAI\PublicApi\ApiRouter($authMiddleware, controllers: []);
    $router->dispatch($requestMethod, $requestPath);
}

// ── WhatsApp Webhooks ────────────────────────────────────────────────────
if (str_starts_with($requestPath, '/webhooks/whatsapp/')) {
    // Webhook routing extracted from URL: /webhooks/whatsapp/{tenant_slug}/{number_id}
    // Full wiring goes here in the HTTP layer phase.
    http_response_code(200);
    echo json_encode(['status' => 'ok']);
    exit;
}

// ── Dashboard (Admin SPA shell) ───────────────────────────────────────────
// The admin dashboard HTML is served here; AJAX calls hit /admin/api/* routes.
http_response_code(200);
header('Content-Type: text/html; charset=utf-8');
echo '<!DOCTYPE html><html><head><title>Quantum AI Platform</title></head>'
   . '<body><p>Dashboard — implement the MVC views layer.</p></body></html>';
