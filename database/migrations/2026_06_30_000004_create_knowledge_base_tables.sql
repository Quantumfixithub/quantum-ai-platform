-- Phase 4: Knowledge Base + RAG
-- Tables: knowledge_documents, knowledge_chunks

CREATE TABLE IF NOT EXISTS knowledge_documents (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    original_file_name VARCHAR(255) NOT NULL,
    mime_type VARCHAR(100) NOT NULL,
    storage_path VARCHAR(500) NOT NULL,
    indexing_status ENUM('pending','processing','indexed','failed','extraction_unavailable')
        NOT NULL DEFAULT 'pending',
    indexing_error TEXT NULL,
    chunk_count INT UNSIGNED NOT NULL DEFAULT 0,
    indexed_at TIMESTAMP NULL,
    deleted_at TIMESTAMP NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_company_status (company_id, indexing_status),
    CONSTRAINT fk_kd_company FOREIGN KEY (company_id) REFERENCES companies(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS knowledge_chunks (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    document_id INT UNSIGNED NOT NULL,
    chunk_index INT UNSIGNED NOT NULL,
    chunk_text MEDIUMTEXT NOT NULL,

    -- Vector stored as a JSON array (e.g. 1536 floats for text-embedding-3-small).
    -- Typical size: ~12 KB per chunk. VectorStoreInterface is the swap point
    -- for pgvector / Pinecone / Qdrant when this outgrows MySQL.
    embedding_json MEDIUMTEXT NOT NULL,

    -- Track which provider/model generated this embedding because vectors from
    -- different models are NOT comparable — re-indexing is required when switching.
    embedding_model VARCHAR(100) NOT NULL,
    embedding_provider VARCHAR(50) NOT NULL,

    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

    -- Unique constraint enables ON DUPLICATE KEY UPDATE for idempotent upsert.
    UNIQUE KEY uniq_doc_chunk (document_id, chunk_index),
    KEY idx_company_doc (company_id, document_id),
    CONSTRAINT fk_kc_company FOREIGN KEY (company_id) REFERENCES companies(id),
    CONSTRAINT fk_kc_document FOREIGN KEY (document_id) REFERENCES knowledge_documents(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
