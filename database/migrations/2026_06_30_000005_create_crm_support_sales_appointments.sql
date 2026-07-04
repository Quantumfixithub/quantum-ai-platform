-- Phase 5: CRM + Support + Sales + Appointments

-- -------------------------------------------------------------------------
-- CRM
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS customers (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    name VARCHAR(255) NOT NULL,
    phone VARCHAR(30) NULL,
    email VARCHAR(255) NULL,
    whatsapp_phone VARCHAR(30) NULL,
    address TEXT NULL,
    notes TEXT NULL,
    tags JSON NOT NULL DEFAULT ('[]'),
    custom_fields JSON NOT NULL DEFAULT ('{}'),
    deleted_at TIMESTAMP NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_company_whatsapp (company_id, whatsapp_phone),
    KEY idx_company_email (company_id, email),
    CONSTRAINT fk_cust_company FOREIGN KEY (company_id) REFERENCES companies(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS leads (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    name VARCHAR(255) NOT NULL,
    phone VARCHAR(30) NULL,
    email VARCHAR(255) NULL,
    status ENUM('new','contacted','qualified','proposal','won','lost') NOT NULL DEFAULT 'new',
    source ENUM('whatsapp','website','manual','import','referral') NOT NULL DEFAULT 'manual',
    value DECIMAL(15,2) NULL,
    assigned_user_id INT UNSIGNED NULL,
    customer_id INT UNSIGNED NULL,
    custom_fields JSON NOT NULL DEFAULT ('{}'),
    converted_at TIMESTAMP NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_company_status (company_id, status),
    CONSTRAINT fk_lead_company FOREIGN KEY (company_id) REFERENCES companies(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS notes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    entity_type VARCHAR(30) NOT NULL,
    entity_id INT UNSIGNED NOT NULL,
    content TEXT NOT NULL,
    is_internal TINYINT(1) NOT NULL DEFAULT 0,
    created_by_user_id INT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_entity (company_id, entity_type, entity_id),
    CONSTRAINT fk_note_company FOREIGN KEY (company_id) REFERENCES companies(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -------------------------------------------------------------------------
-- Support
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS tickets (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    ticket_number VARCHAR(30) NOT NULL,
    subject VARCHAR(500) NOT NULL,
    customer_id INT UNSIGNED NULL,
    conversation_id INT UNSIGNED NULL,
    status ENUM('open','in_progress','pending_customer','resolved','closed') NOT NULL DEFAULT 'open',
    priority ENUM('low','medium','high','urgent') NOT NULL DEFAULT 'medium',
    assigned_user_id INT UNSIGNED NULL,
    channel VARCHAR(30) NULL,
    due_at TIMESTAMP NULL,
    resolved_at TIMESTAMP NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_company_ticket_number (company_id, ticket_number),
    KEY idx_company_status_priority (company_id, status, priority),
    CONSTRAINT fk_ticket_company FOREIGN KEY (company_id) REFERENCES companies(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -------------------------------------------------------------------------
-- Sales
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS services (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    name VARCHAR(255) NOT NULL,
    description TEXT NULL,
    unit_price DECIMAL(15,2) NOT NULL,
    currency VARCHAR(10) NOT NULL DEFAULT 'NGN',
    unit VARCHAR(50) NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_company_active (company_id, is_active),
    CONSTRAINT fk_service_company FOREIGN KEY (company_id) REFERENCES companies(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS sales_documents (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    document_type ENUM('quotation','invoice','receipt') NOT NULL,
    document_number VARCHAR(30) NOT NULL,
    customer_id INT UNSIGNED NULL,
    lead_id INT UNSIGNED NULL,
    quotation_id INT UNSIGNED NULL,   -- invoice/receipt linked to a quotation
    currency VARCHAR(10) NOT NULL DEFAULT 'NGN',
    line_items_json JSON NOT NULL,
    tax_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    discount_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    notes TEXT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'draft',
    valid_until TIMESTAMP NULL,
    due_at TIMESTAMP NULL,
    paid_at TIMESTAMP NULL,
    metadata_json JSON NOT NULL DEFAULT ('{}'),
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_company_doc_number (company_id, document_number),
    KEY idx_company_type_status (company_id, document_type, status),
    CONSTRAINT fk_sdoc_company FOREIGN KEY (company_id) REFERENCES companies(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -------------------------------------------------------------------------
-- Appointments
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS appointments (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    title VARCHAR(255) NOT NULL,
    customer_id INT UNSIGNED NULL,
    assigned_user_id INT UNSIGNED NULL,
    starts_at TIMESTAMP NOT NULL,
    ends_at TIMESTAMP NOT NULL,
    status ENUM('scheduled','confirmed','rescheduled','cancelled','completed','no_show')
        NOT NULL DEFAULT 'scheduled',
    location VARCHAR(255) NULL,
    notes TEXT NULL,
    reminder_sent_at TIMESTAMP NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_company_starts (company_id, starts_at),
    KEY idx_company_user (company_id, assigned_user_id, starts_at),
    CONSTRAINT fk_appt_company FOREIGN KEY (company_id) REFERENCES companies(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
