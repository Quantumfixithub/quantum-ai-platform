-- Phase 3: WhatsApp Cloud API Integration
-- Tables: whatsapp_numbers, conversations, messages

-- -------------------------------------------------------------------------
-- whatsapp_numbers
-- Supports unlimited numbers per tenant (SRS core feature).
-- Each row is one Meta-registered phone number with its own credentials.
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS whatsapp_numbers (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    display_number VARCHAR(20) NOT NULL,      -- e.g. '+2348012345678'
    phone_number_id VARCHAR(50) NOT NULL,     -- Meta's phone number ID (internal, not the display number)
    access_token_encrypted TEXT NOT NULL,     -- AES-256-GCM encrypted System User token
    app_secret VARCHAR(255) NOT NULL,         -- used for X-Hub-Signature-256 verification
    verify_token VARCHAR(100) NOT NULL,       -- for webhook GET verification handshake
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    is_test_number TINYINT(1) NOT NULL DEFAULT 0,  -- Meta test numbers behave slightly differently
    label VARCHAR(100) NULL,                  -- human-readable name e.g. 'Customer Support Line'
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_company_phone_number_id (company_id, phone_number_id),
    KEY idx_company_active (company_id, is_active),
    CONSTRAINT fk_wn_company FOREIGN KEY (company_id) REFERENCES companies(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -------------------------------------------------------------------------
-- conversations
-- One per (company, whatsapp_number, customer_phone) set.
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS conversations (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    whatsapp_number_id INT UNSIGNED NOT NULL,
    customer_phone VARCHAR(20) NOT NULL,
    customer_name VARCHAR(255) NULL,
    status ENUM('open','pending','resolved','closed') NOT NULL DEFAULT 'open',
    ai_enabled TINYINT(1) NOT NULL DEFAULT 1,
    assigned_user_id INT UNSIGNED NULL,      -- staff member handling this conv
    last_message_at TIMESTAMP NULL,
    closed_at TIMESTAMP NULL,
    deleted_at TIMESTAMP NULL,               -- soft delete
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    -- Find open conv for a customer on a specific number — the hot query path
    KEY idx_company_number_phone_status (company_id, whatsapp_number_id, customer_phone, status),
    KEY idx_company_last_message (company_id, last_message_at),
    CONSTRAINT fk_conv_company FOREIGN KEY (company_id) REFERENCES companies(id),
    CONSTRAINT fk_conv_number FOREIGN KEY (whatsapp_number_id) REFERENCES whatsapp_numbers(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -------------------------------------------------------------------------
-- messages
-- Every inbound and outbound message, append-friendly.
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS messages (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    conversation_id INT UNSIGNED NOT NULL,
    provider_message_id VARCHAR(100) NULL UNIQUE, -- Meta's wamid
    direction ENUM('inbound','outbound') NOT NULL,
    type VARCHAR(20) NOT NULL,                -- matches MessageType enum values

    -- Text content (also used for media captions)
    body TEXT NULL,

    -- Media
    media_id VARCHAR(100) NULL,              -- provider-side media ID
    media_mime_type VARCHAR(100) NULL,
    media_file_name VARCHAR(255) NULL,
    local_media_path VARCHAR(500) NULL,      -- set after background download completes

    -- Location
    latitude DECIMAL(9,6) NULL,
    longitude DECIMAL(9,6) NULL,
    location_name VARCHAR(255) NULL,

    -- Interactive replies
    interactive_reply_id VARCHAR(100) NULL,
    interactive_reply_title VARCHAR(255) NULL,

    -- Delivery tracking
    status VARCHAR(20) NOT NULL DEFAULT 'received', -- received|sent|delivered|read|failed
    error_message TEXT NULL,
    sent_at TIMESTAMP NULL,
    delivered_at TIMESTAMP NULL,

    -- Outbound metadata
    sent_by_user_id INT UNSIGNED NULL,       -- NULL = AI-generated or system
    is_ai_generated TINYINT(1) NOT NULL DEFAULT 0,

    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

    KEY idx_conv_sent_at (conversation_id, sent_at),
    KEY idx_company_conv (company_id, conversation_id),
    CONSTRAINT fk_msg_company FOREIGN KEY (company_id) REFERENCES companies(id),
    CONSTRAINT fk_msg_conv FOREIGN KEY (conversation_id) REFERENCES conversations(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
