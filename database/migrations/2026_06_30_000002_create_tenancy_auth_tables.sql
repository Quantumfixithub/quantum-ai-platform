-- Phase 2: Tenancy + Auth
-- Tables: companies (tenants), users (company_admin + staff, tenant-scoped),
-- super_admins (platform-level), audit_logs (append-only, platform-wide)

-- -------------------------------------------------------------------------
-- companies (tenants)
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS companies (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    slug VARCHAR(100) NOT NULL UNIQUE,
    status ENUM('active','suspended','pending_setup') NOT NULL DEFAULT 'pending_setup',

    -- Branding / white-label (all configurable from Company Admin dashboard,
    -- none of these require code changes).
    logo_url VARCHAR(500) NULL,
    primary_color VARCHAR(7) NULL,          -- hex e.g. '#2563EB'
    secondary_color VARCHAR(7) NULL,
    website_url VARCHAR(500) NULL,
    support_email VARCHAR(255) NULL,
    support_phone VARCHAR(50) NULL,
    address TEXT NULL,
    timezone VARCHAR(50) NOT NULL DEFAULT 'UTC',
    locale VARCHAR(10) NOT NULL DEFAULT 'en',

    -- Working hours stored as JSON: {"mon":{"open":"09:00","close":"17:00"},...}
    working_hours JSON NULL,

    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    KEY idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -------------------------------------------------------------------------
-- users (company_admin + staff, always tenant-scoped via company_id)
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    email VARCHAR(255) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('company_admin','staff') NOT NULL DEFAULT 'staff',

    -- Staff-level permissions stored as a JSON array of permission strings.
    -- company_admin implicitly has all permissions (checked in AuthenticatedUser::hasPermission()).
    -- Adding a new permission never requires a migration — update the JSON.
    permissions JSON NOT NULL DEFAULT ('[]'),

    two_factor_enabled TINYINT(1) NOT NULL DEFAULT 0,
    two_factor_secret TEXT NULL,   -- AES-256-GCM encrypted, never plaintext

    is_active TINYINT(1) NOT NULL DEFAULT 1,

    -- Password reset (stored as hash only, never plaintext)
    password_reset_token_hash VARCHAR(64) NULL,
    password_reset_expires_at TIMESTAMP NULL,

    -- Soft delete — preserves audit trail, deleted users still appear in
    -- old conversation / audit records with their name.
    deleted_at TIMESTAMP NULL,

    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    -- A user's email is unique within their company, not platform-wide.
    -- (Company A and Company B can both have admin@example.com)
    UNIQUE KEY uniq_company_email (company_id, email),
    KEY idx_company_active (company_id, is_active),
    CONSTRAINT fk_users_company FOREIGN KEY (company_id) REFERENCES companies(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -------------------------------------------------------------------------
-- super_admins (platform-level, NOT company-scoped)
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS super_admins (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(255) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    two_factor_enabled TINYINT(1) NOT NULL DEFAULT 0,
    two_factor_secret TEXT NULL,   -- AES-256-GCM encrypted
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -------------------------------------------------------------------------
-- audit_logs (append-only, no UPDATE/DELETE should ever be run against this)
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS audit_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    event VARCHAR(100) NOT NULL,         -- e.g. 'auth.login_success', 'company.suspended'
    user_id INT UNSIGNED NULL,           -- NULL for anonymous / system events
    company_id INT UNSIGNED NULL,        -- NULL for Super Admin / platform events
    context_json JSON NULL,
    ip_address VARCHAR(45) NULL,         -- IPv4 or IPv6
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

    -- Fast lookup for Super Admin audit viewer
    KEY idx_event (event),
    KEY idx_company_date (company_id, created_at),
    KEY idx_user_date (user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- NOTE: In production, revoke UPDATE and DELETE on audit_logs from the
-- application DB user so the append-only guarantee is enforced at the
-- database layer, not just the PHP layer:
--   REVOKE UPDATE, DELETE ON quantum_ai.audit_logs FROM 'app_user'@'%';
