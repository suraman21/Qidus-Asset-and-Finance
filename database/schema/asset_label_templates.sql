-- Structured, versioned label templates. Kept separate from physical media stock profiles.
CREATE TABLE IF NOT EXISTS asset_label_templates (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    template_key VARCHAR(64) NOT NULL,
    template_mode ENUM('standard_dual', 'compact_qr') NOT NULL,
    template_name VARCHAR(120) NOT NULL,
    definition_version SMALLINT UNSIGNED NOT NULL,
    definition_json JSON NOT NULL,
    row_version INT UNSIGNED NOT NULL DEFAULT 1,
    status ENUM('active', 'retired') NOT NULL DEFAULT 'active',
    created_by BIGINT UNSIGNED NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_by BIGINT UNSIGNED NULL,
    updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    retired_at DATETIME(6) NULL,
    UNIQUE KEY uq_asset_label_templates_key (template_key),
    UNIQUE KEY uq_asset_label_templates_name (template_name),
    KEY ix_asset_label_templates_status_mode (status, template_mode),
    CONSTRAINT fk_asset_label_templates_created_by FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_asset_label_templates_updated_by FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
