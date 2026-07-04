-- Phase 7: Public API + Website Integration

-- -------------------------------------------------------------------------
-- api_keys
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS api_keys (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    name VARCHAR(100) NOT NULL,             -- human label e.g. "Website integration"
    key_prefix VARCHAR(10) NOT NULL,        -- first 8 chars of raw key, shown in dashboard
    key_hash VARCHAR(64) NOT NULL UNIQUE,   -- SHA-256 of the full raw key, never plaintext
    scopes_json JSON NOT NULL DEFAULT ('["*"]'),
    requests_per_minute INT UNSIGNED NULL DEFAULT 60,
    request_count BIGINT UNSIGNED NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    last_used_at TIMESTAMP NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_company_active (company_id, is_active),
    CONSTRAINT fk_ak_company FOREIGN KEY (company_id) REFERENCES companies(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -------------------------------------------------------------------------
-- rate_limit_counters
-- Short-lived counters for the sliding-window rate limiter.
-- A scheduled cleanup removes expired rows (expires_at < NOW()).
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS rate_limit_counters (
    `key` VARCHAR(120) PRIMARY KEY,
    count INT UNSIGNED NOT NULL DEFAULT 0,
    expires_at TIMESTAMP NOT NULL,
    KEY idx_expires (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Rate limit counter cleanup event (requires EVENT scheduler to be ON)
-- Run manually if not using MySQL events:
--   DELETE FROM rate_limit_counters WHERE expires_at < NOW()
CREATE EVENT IF NOT EXISTS cleanup_rate_limit_counters
    ON SCHEDULE EVERY 5 MINUTE
    DO DELETE FROM rate_limit_counters WHERE expires_at < NOW();
