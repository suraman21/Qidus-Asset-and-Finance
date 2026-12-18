-- Qidus Shared Documents & Document Centre schema (PRD §5.6, §9.2, §12.4, AC-19, v1.9.0).
-- Files are stored outside public/ (storage/app/private/documents/...) under randomized keys
-- and served solely through authorized controllers with parent-entity RBAC enforcement.
-- Polymorphic entity_type + entity_id lets Assets, Inventory, Procurement, and future Finance
-- share one document service without cross-module foreign key coupling.

CREATE TABLE IF NOT EXISTS documents (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    document_number VARCHAR(32) NOT NULL,
    module VARCHAR(32) NOT NULL,
    entity_type VARCHAR(48) NOT NULL,
    entity_id BIGINT UNSIGNED NULL,
    entity_code VARCHAR(40) NULL,
    category VARCHAR(40) NOT NULL DEFAULT 'other',
    title VARCHAR(180) NOT NULL,
    notes VARCHAR(500) NULL,
    original_filename VARCHAR(180) NOT NULL,
    storage_disk VARCHAR(24) NOT NULL DEFAULT 'local_private',
    storage_key VARCHAR(255) NOT NULL,
    mime_type VARCHAR(120) NOT NULL,
    extension VARCHAR(16) NOT NULL,
    size_bytes BIGINT UNSIGNED NOT NULL,
    sha256 CHAR(64) NOT NULL,
    is_image TINYINT(1) NOT NULL DEFAULT 0,
    is_reencoded TINYINT(1) NOT NULL DEFAULT 0,
    uploaded_by_user_id BIGINT UNSIGNED NULL,
    uploaded_by_name VARCHAR(160) NOT NULL,
    uploaded_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    deleted_at DATETIME(6) NULL,
    deleted_by_user_id BIGINT UNSIGNED NULL,
    deleted_by_name VARCHAR(160) NULL,
    delete_reason VARCHAR(255) NULL,
    UNIQUE KEY uq_documents_number (document_number),
    UNIQUE KEY uq_documents_storage_key (storage_key),
    KEY ix_documents_entity (entity_type, entity_id, deleted_at),
    KEY ix_documents_module_uploaded (module, deleted_at, uploaded_at),
    KEY ix_documents_category (category, deleted_at),
    KEY ix_documents_uploaded (deleted_at, uploaded_at),
    KEY ix_documents_uploader (uploaded_by_user_id),
    CONSTRAINT fk_documents_uploader FOREIGN KEY (uploaded_by_user_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_documents_deleter FOREIGN KEY (deleted_by_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
