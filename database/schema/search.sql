-- Shared Global Search Index (v1.12.0, Track D PR #27, PRD §7.1, §10.2, §14, AC-16, AC-22).
-- MariaDB-backed, Amharic-normalized projection across operational records.
-- No Redis, Elasticsearch, or pdo_sqlite extension required (cPanel shared hosting safe).
-- SearchEngineInterface allows swapping in a TNTSearch adapter once OD-17 is verified.
-- Authorization is ALWAYS enforced at query time (both pre-filter and post-filter, incl.
-- parent-entity view rules on polymorphic documents per AC-19).

CREATE TABLE IF NOT EXISTS search_documents (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    module VARCHAR(32) NOT NULL,
    entity_type VARCHAR(48) NOT NULL,
    entity_id BIGINT UNSIGNED NOT NULL,
    permission_resource VARCHAR(64) NOT NULL,
    permission_action VARCHAR(32) NOT NULL DEFAULT 'view',
    secondary_resource VARCHAR(64) NULL,
    secondary_action VARCHAR(32) NULL,
    code VARCHAR(120) NOT NULL DEFAULT '',
    title VARCHAR(255) NOT NULL,
    subtitle VARCHAR(320) NOT NULL DEFAULT '',
    status_badge VARCHAR(48) NOT NULL DEFAULT '',
    url_path VARCHAR(255) NOT NULL,
    normalized_code VARCHAR(255) NOT NULL DEFAULT '',
    normalized_title VARCHAR(500) NOT NULL DEFAULT '',
    normalized_body MEDIUMTEXT NOT NULL,
    source_updated_at DATETIME(6) NOT NULL,
    indexed_at DATETIME(6) NOT NULL,
    UNIQUE KEY uq_search_documents_entity (entity_type, entity_id),
    KEY idx_search_documents_mod_type (module, entity_type),
    KEY idx_search_documents_perm (permission_resource, permission_action),
    KEY idx_search_documents_sec_perm (secondary_resource, secondary_action),
    KEY idx_search_documents_norm_code (normalized_code(120)),
    KEY idx_search_documents_norm_title (normalized_title(191)),
    KEY idx_search_documents_updated (source_updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS search_index_state (
    entity_type VARCHAR(48) NOT NULL PRIMARY KEY,
    source_row_count BIGINT UNSIGNED NOT NULL DEFAULT 0,
    source_max_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
    source_max_stamp VARCHAR(120) NOT NULL DEFAULT '',
    indexed_row_count BIGINT UNSIGNED NOT NULL DEFAULT 0,
    last_indexed_at DATETIME(6) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
