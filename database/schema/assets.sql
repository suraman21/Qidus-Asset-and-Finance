-- Qidus Asset & Inventory department base schema. InnoDB is required.
-- Monetary values are stored as integer minor units (ETB santim/cents) to avoid floating-point drift.

CREATE TABLE IF NOT EXISTS asset_categories (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(32) NOT NULL,
    name VARCHAR(120) NOT NULL,
    color_index TINYINT UNSIGNED NOT NULL DEFAULT 0,
    default_useful_life_months SMALLINT UNSIGNED NULL,
    sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    UNIQUE KEY uq_asset_categories_code (code),
    UNIQUE KEY uq_asset_categories_name (name),
    KEY ix_asset_categories_active_sort (is_active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS asset_locations (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(32) NOT NULL,
    name VARCHAR(140) NOT NULL,
    lead_user_id BIGINT UNSIGNED NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    UNIQUE KEY uq_asset_locations_code (code),
    UNIQUE KEY uq_asset_locations_name (name),
    KEY ix_asset_locations_lead (lead_user_id),
    CONSTRAINT fk_asset_locations_lead FOREIGN KEY (lead_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS assets (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    asset_number VARCHAR(32) NOT NULL,
    name VARCHAR(180) NOT NULL,
    category_id BIGINT UNSIGNED NOT NULL,
    location_id BIGINT UNSIGNED NULL,
    custodian_name VARCHAR(160) NULL,
    serial_number VARCHAR(120) NULL,
    model VARCHAR(120) NULL,
    status ENUM('in_service','under_repair','retired','disposed') NOT NULL DEFAULT 'in_service',
    condition_label VARCHAR(60) NULL,
    acquisition_date_ec VARCHAR(16) NULL,
    acquisition_cost_cents BIGINT UNSIGNED NOT NULL DEFAULT 0,
    accumulated_depreciation_cents BIGINT UNSIGNED NOT NULL DEFAULT 0,
    residual_value_cents BIGINT UNSIGNED NOT NULL DEFAULT 0,
    useful_life_months SMALLINT UNSIGNED NULL,
    source_reference VARCHAR(40) NULL,
    is_legacy TINYINT(1) NOT NULL DEFAULT 0,
    notes TEXT NULL,
    created_by BIGINT UNSIGNED NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    UNIQUE KEY uq_assets_number (asset_number),
    KEY ix_assets_category (category_id),
    KEY ix_assets_location (location_id),
    KEY ix_assets_status (status),
    CONSTRAINT fk_assets_category FOREIGN KEY (category_id) REFERENCES asset_categories(id),
    CONSTRAINT fk_assets_location FOREIGN KEY (location_id) REFERENCES asset_locations(id) ON DELETE SET NULL,
    CONSTRAINT fk_assets_created_by FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS asset_sequences (
    series_key VARCHAR(16) NOT NULL PRIMARY KEY,
    prefix VARCHAR(16) NOT NULL,
    digits TINYINT UNSIGNED NOT NULL DEFAULT 6,
    next_number BIGINT UNSIGNED NOT NULL DEFAULT 1,
    last_issued_code VARCHAR(40) NULL,
    last_issued_at DATETIME(6) NULL,
    updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS asset_events (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    asset_id BIGINT UNSIGNED NULL,
    asset_number VARCHAR(32) NULL,
    event_type ENUM('register','custody','service','repair','disposal','retire','import','update') NOT NULL,
    title VARCHAR(200) NOT NULL,
    reference_code VARCHAR(40) NULL,
    actor_user_id BIGINT UNSIGNED NULL,
    actor_name VARCHAR(160) NULL,
    amount_cents BIGINT NULL,
    occurred_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    KEY ix_asset_events_occurred (occurred_at),
    KEY ix_asset_events_asset (asset_id),
    KEY ix_asset_events_type (event_type),
    CONSTRAINT fk_asset_events_asset FOREIGN KEY (asset_id) REFERENCES assets(id) ON DELETE SET NULL,
    CONSTRAINT fk_asset_events_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS asset_requests (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    request_type ENUM('disposal','purchase','custody','maintenance') NOT NULL,
    reference_code VARCHAR(40) NOT NULL,
    title VARCHAR(200) NOT NULL,
    summary VARCHAR(255) NULL,
    status ENUM('pending','approved','rejected','cancelled') NOT NULL DEFAULT 'pending',
    stage_label VARCHAR(120) NULL,
    amount_cents BIGINT NULL,
    is_urgent TINYINT(1) NOT NULL DEFAULT 0,
    submitted_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    decided_at DATETIME(6) NULL,
    UNIQUE KEY uq_asset_requests_reference (reference_code),
    KEY ix_asset_requests_status_type (status, request_type, submitted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
