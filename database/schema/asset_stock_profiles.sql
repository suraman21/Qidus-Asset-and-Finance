-- Asset Department printable-stock profiles. Geometry is stored in millimetres.
-- Drafts may be incomplete, but only validated active profiles may be used to print.
CREATE TABLE IF NOT EXISTS asset_stock_profiles (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    profile_name VARCHAR(120) NOT NULL,
    status ENUM('draft', 'active', 'retired') NOT NULL DEFAULT 'draft',
    media_type ENUM('sheet', 'roll') NULL,
    label_width_mm DECIMAL(8,2) NOT NULL,
    label_height_mm DECIMAL(8,2) NOT NULL,
    orientation ENUM('portrait', 'landscape') NULL,

    -- Sheet geometry: full sheet dimensions plus label grid and safe margins/gaps.
    sheet_width_mm DECIMAL(8,2) NULL,
    sheet_height_mm DECIMAL(8,2) NULL,
    sheet_rows SMALLINT UNSIGNED NULL,
    sheet_columns SMALLINT UNSIGNED NULL,
    sheet_margin_top_mm DECIMAL(8,2) NULL,
    sheet_margin_bottom_mm DECIMAL(8,2) NULL,
    sheet_margin_left_mm DECIMAL(8,2) NULL,
    sheet_margin_right_mm DECIMAL(8,2) NULL,
    sheet_gap_x_mm DECIMAL(8,2) NULL,
    sheet_gap_y_mm DECIMAL(8,2) NULL,

    -- Roll geometry: no sheet grid; continuous media has zero label gap.
    roll_width_mm DECIMAL(8,2) NULL,
    roll_feed_direction ENUM('width_first', 'height_first') NULL,
    roll_gap_mm DECIMAL(8,2) NULL,
    roll_continuous_media TINYINT(1) NULL,
    roll_margin_left_mm DECIMAL(8,2) NULL,
    roll_margin_right_mm DECIMAL(8,2) NULL,

    preferred_printer_hint VARCHAR(160) NULL,
    created_by BIGINT UNSIGNED NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_by BIGINT UNSIGNED NULL,
    updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    retired_at DATETIME(6) NULL,
    UNIQUE KEY uq_asset_stock_profile_name (profile_name),
    KEY ix_asset_stock_profiles_status_type (status, media_type),
    CONSTRAINT fk_asset_stock_profiles_created_by FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_asset_stock_profiles_updated_by FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
