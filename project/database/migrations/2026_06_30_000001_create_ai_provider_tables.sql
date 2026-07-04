-- Phase 1: AI Provider Abstraction Layer
-- Tables: ai_providers (catalog), tenant_ai_providers (per-tenant config),
-- ai_usage_logs (cost/usage tracking feeding the dashboard + CostGuard)

CREATE TABLE IF NOT EXISTS ai_providers (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(50) NOT NULL UNIQUE,        -- e.g. 'openai', 'gemini', 'anthropic'
    display_name VARCHAR(100) NOT NULL,
    requires_api_key TINYINT(1) NOT NULL DEFAULT 1,
    default_base_url VARCHAR(255) NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1, -- platform-level kill switch
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS tenant_ai_providers (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    ai_provider_id INT UNSIGNED NOT NULL,
    priority INT NOT NULL DEFAULT 100,        -- lower number = tried first
    is_enabled TINYINT(1) NOT NULL DEFAULT 1,
    api_key_encrypted TEXT NULL,
    base_url_override VARCHAR(255) NULL,
    model_name VARCHAR(100) NULL,
    embedding_model_name VARCHAR(100) NULL,
    daily_budget_usd DECIMAL(10,4) NULL,
    monthly_budget_usd DECIMAL(10,4) NULL,
    max_cost_per_request_usd DECIMAL(10,4) NULL,
    max_requests_per_minute INT NULL,
    max_tokens_per_request INT NULL,
    last_health_check_at TIMESTAMP NULL,
    last_health_check_status TINYINT(1) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_tenant_provider (tenant_id, ai_provider_id),
    KEY idx_tenant_priority (tenant_id, priority),
    CONSTRAINT fk_tap_provider FOREIGN KEY (ai_provider_id) REFERENCES ai_providers(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ai_usage_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    ai_provider_id INT UNSIGNED NOT NULL,
    model_name VARCHAR(100) NULL,
    operation VARCHAR(30) NOT NULL,           -- 'chat' | 'summarize' | 'embedding'
    prompt_tokens INT UNSIGNED NOT NULL DEFAULT 0,
    completion_tokens INT UNSIGNED NOT NULL DEFAULT 0,
    estimated_cost_usd DECIMAL(10,6) NOT NULL DEFAULT 0,
    latency_ms INT UNSIGNED NOT NULL DEFAULT 0,
    outcome VARCHAR(20) NOT NULL,             -- 'success' | 'failover' | 'error'
    error_message TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_tenant_provider_date (tenant_id, ai_provider_id, created_at),
    CONSTRAINT fk_aul_provider FOREIGN KEY (ai_provider_id) REFERENCES ai_providers(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Seed the provider catalog. All 8 providers from the SRS are now
-- implemented (src/AI/Providers/*), so all are active by default;
-- per-tenant enablement still happens in tenant_ai_providers.is_enabled —
-- this is_active flag is the platform-level kill switch only.
INSERT INTO ai_providers (name, display_name, requires_api_key, default_base_url, is_active) VALUES
    ('openai', 'OpenAI', 1, 'https://api.openai.com/v1', 1),
    ('gemini', 'Google Gemini', 1, 'https://generativelanguage.googleapis.com/v1beta', 1),
    ('anthropic', 'Anthropic Claude', 1, 'https://api.anthropic.com/v1', 1),
    ('groq', 'Groq', 1, 'https://api.groq.com/openai/v1', 1),
    ('openrouter', 'OpenRouter', 1, 'https://openrouter.ai/api/v1', 1),
    ('ollama', 'Ollama (Self-hosted)', 0, 'http://localhost:11434', 1),
    ('lmstudio', 'LM Studio (Local)', 0, 'http://localhost:1234/v1', 1),
    ('azure_openai', 'Azure OpenAI', 1, NULL, 1)
ON DUPLICATE KEY UPDATE display_name = VALUES(display_name), is_active = VALUES(is_active);
