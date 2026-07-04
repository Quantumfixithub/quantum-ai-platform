-- Phase 8: Platform Infrastructure
-- Tables: platform_settings, modules, backups

CREATE TABLE IF NOT EXISTS platform_settings (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `key` VARCHAR(100) NOT NULL UNIQUE,
    value TEXT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Seed platform defaults
INSERT INTO platform_settings (`key`, value) VALUES
    ('platform_version', '1.0.0'),
    ('scheduler_last_run', NULL),
    ('license_data', NULL),
    ('license_key', NULL)
ON DUPLICATE KEY UPDATE `key` = `key`;

-- -------------------------------------------------------------------------
-- modules
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS modules (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL UNIQUE,
    is_enabled TINYINT(1) NOT NULL DEFAULT 1,
    installed_at TIMESTAMP NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Seed core modules (always installed, cannot be disabled without code changes)
INSERT INTO modules (name, is_enabled, installed_at) VALUES
    ('core',          1, NOW()),
    ('auth',          1, NOW()),
    ('tenancy',       1, NOW()),
    ('whatsapp',      1, NOW()),
    ('ai',            1, NOW()),
    ('knowledgebase', 1, NOW()),
    ('crm',           1, NOW()),
    ('support',       1, NOW()),
    ('sales',         1, NOW()),
    ('appointments',  1, NOW()),
    ('automation',    1, NOW()),
    ('analytics',     1, NOW()),
    ('public_api',    1, NOW())
ON DUPLICATE KEY UPDATE is_enabled = VALUES(is_enabled);

-- -------------------------------------------------------------------------
-- backups
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS backups (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    file_name VARCHAR(255) NOT NULL,
    file_path VARCHAR(500) NOT NULL,
    size_bytes BIGINT UNSIGNED NOT NULL DEFAULT 0,
    backup_type ENUM('full','database','files') NOT NULL DEFAULT 'full',
    triggered_by VARCHAR(50) NOT NULL DEFAULT 'manual',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -------------------------------------------------------------------------
-- English base translations (lang/en/*.json loaded at runtime — no DB table)
-- -------------------------------------------------------------------------
-- Translation files live under lang/{locale}/{module}.json
-- Example: lang/en/crm.json, lang/fr/crm.json, etc.
-- The Translator class reads these at runtime; no migration needed for them.
