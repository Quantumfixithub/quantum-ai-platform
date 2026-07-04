# Quantum AI Platform

**Commercial white-label AI-powered WhatsApp Business Platform.**
Multi-tenant SaaS — deploy once, serve unlimited companies without modifying source code.

## Status: All 8 phases complete — 173 PHP files, 8 migrations, 245+ runtime assertions passing

| Phase | Module | Status |
|-------|--------|--------|
| 1 | AI Provider Abstraction (8 providers: OpenAI, Gemini, Anthropic, Groq, OpenRouter, Ollama, LM Studio, Azure OpenAI) | ✅ |
| 2 | Tenancy + Auth (multi-tenant isolation, 2FA TOTP, RBAC, AES-256-GCM encryption) | ✅ |
| 3 | WhatsApp Cloud API (all message types, webhook verification, delivery tracking) | ✅ |
| 4 | Knowledge Base + RAG (PDF/DOCX/XLSX/CSV/TXT extractors, vector search, AIPromptContext) | ✅ |
| 5 | CRM + Support (tickets) + Sales (quotes/invoices/receipts) + Appointments | ✅ |
| 6 | Automation Engine + Queue System + Analytics Dashboard | ✅ |
| 7 | Public REST API + OpenAPI 3.0 spec (leads, quotes, appointments, tickets, customers) | ✅ |
| 8 | Install wizard, health monitor, backup manager, license system, module registry, i18n, Docker, CI/CD | ✅ |

## Deploying

**Render (recommended, production):** see [DEPLOYMENT.md](./DEPLOYMENT.md).
`render.yaml` defines everything (web service, MySQL, background worker,
cron scheduler) — push to Git, create a Render Blueprint, click Deploy.

## Local development

```bash
# Docker Compose (recommended)
cp .env.example .env
# Generate a key and paste it into .env as APP_ENCRYPTION_KEY:
php -r "echo base64_encode(random_bytes(32));"
docker compose up -d --build
# Migrations run automatically on container boot.
curl http://localhost:8080/api/v1/health

# Bare metal (PHP 8.2+, MySQL 8+)
# Required extensions: pdo, pdo_mysql, mbstring, curl, zip, dom, fileinfo, openssl
composer install --no-dev --optimize-autoloader
php bin/migrate.php
php -S localhost:8080 -t public public/index.php
```

## Cron (handled by Render automatically — see render.yaml)
For non-Render deployments, run the scheduler once per minute:
```
* * * * * php /path/to/app/bin/scheduler.php
```

## Key architectural decisions
- **Row-level tenant isolation** — AbstractRepository injects tenant_id on every query; no cross-tenant leakage possible
- **Provider abstraction everywhere** — AI, messaging, payment providers all behind interfaces; swap without changing business logic
- **src/Core/polyfills.php must load first** — no namespace, provides global array_any() for PHP 8.2/8.3
- **Queue default: MySQL** (SELECT...FOR UPDATE SKIP LOCKED); Redis is a drop-in upgrade via QueueDriverInterface
- **Vector store default: MySQL JSON columns** (~50K chunks/tenant); swap to pgvector/Pinecone via VectorStoreInterface

## Public API
Authorization: Bearer <api_key> required on all routes except /api/v1/health.
POST /api/v1/leads | POST /api/v1/quotes | POST /api/v1/appointments
POST /api/v1/tickets | GET /api/v1/tickets/{ref} | POST /api/v1/customers/verify
OpenAPI spec: GET /api/v1/docs (served by Super Admin dashboard)

## Adding a new AI provider
1. Extend AbstractProvider (or OpenAICompatibleProvider for OpenAI-shaped APIs)
2. Implement: sendMessage, summarize, embedDocument, healthCheck, getCapabilities
3. Add one INSERT row to ai_providers migration
4. Register in bootstrap — done. Dashboard, failover, and cost tracking work automatically.
