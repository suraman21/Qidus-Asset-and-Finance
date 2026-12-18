-- Qidus Shared Platform & Department Settings schema (PRD §5.6, §7.2, §14, AST-03, v1.10.0).
-- Reusable key-value store partitioned by `module` so Assets, Inventory, Procurement,
-- and future Finance modules share one persistent configuration table without future DDL churn.
-- Every key, type, allowed value, and default is strictly whitelisted in PHP domain catalogs
-- (e.g. App\Platform\Settings\Domain\DepartmentSettingsCatalog); arbitrary keys are rejected.

CREATE TABLE IF NOT EXISTS platform_settings (
    setting_key VARCHAR(80) NOT NULL PRIMARY KEY,
    module VARCHAR(32) NOT NULL,
    setting_value TEXT NULL,
    updated_by_user_id BIGINT UNSIGNED NULL,
    updated_by_name VARCHAR(160) NULL,
    updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    KEY ix_platform_settings_module (module),
    CONSTRAINT fk_platform_settings_updated_by FOREIGN KEY (updated_by_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
