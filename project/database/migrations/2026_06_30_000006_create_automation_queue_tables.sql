-- Phase 6: Automation + Analytics (Queue + Workflow tables)

-- -------------------------------------------------------------------------
-- Queue
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS queue_jobs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    queue VARCHAR(50) NOT NULL DEFAULT 'default',
    job_class VARCHAR(255) NOT NULL,
    payload_json JSON NOT NULL,
    attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    status ENUM('pending','processing') NOT NULL DEFAULT 'pending',
    available_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reserved_at TIMESTAMP NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    -- Composite index for the hot SELECT ... FOR UPDATE SKIP LOCKED pop query
    KEY idx_queue_status_available (queue, status, available_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS failed_jobs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    queue VARCHAR(50) NOT NULL,
    job_class VARCHAR(255) NOT NULL,
    payload_json JSON NOT NULL,
    error_message TEXT NOT NULL,
    failed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_queue (queue),
    KEY idx_failed_at (failed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -------------------------------------------------------------------------
-- Automation
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS workflows (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    name VARCHAR(255) NOT NULL,
    trigger_type VARCHAR(50) NOT NULL,
    trigger_config_json JSON NOT NULL DEFAULT ('{}'),
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    execution_count INT UNSIGNED NOT NULL DEFAULT 0,
    last_executed_at TIMESTAMP NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_company_trigger_active (company_id, trigger_type, is_active),
    CONSTRAINT fk_wf_company FOREIGN KEY (company_id) REFERENCES companies(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS workflow_actions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    workflow_id INT UNSIGNED NOT NULL,
    action_type VARCHAR(50) NOT NULL,
    config_json JSON NOT NULL DEFAULT ('{}'),
    sort_order TINYINT UNSIGNED NOT NULL DEFAULT 0,
    CONSTRAINT fk_wfa_workflow FOREIGN KEY (workflow_id) REFERENCES workflows(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS workflow_execution_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    workflow_id INT UNSIGNED NOT NULL,
    company_id INT UNSIGNED NOT NULL,
    trigger_type VARCHAR(50) NOT NULL,
    context_json JSON NULL,
    outcome VARCHAR(20) NOT NULL,   -- 'success' | 'partial' | 'failed'
    error_message TEXT NULL,
    executed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_workflow_date (workflow_id, executed_at),
    KEY idx_company_date (company_id, executed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
