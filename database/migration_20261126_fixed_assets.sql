CREATE TABLE IF NOT EXISTS fixed_assets (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    asset_tag VARCHAR(40) NULL,
    name VARCHAR(200) NOT NULL,
    serial_number VARCHAR(100) NULL,
    brand VARCHAR(100) NULL,
    model VARCHAR(100) NULL,
    purchase_cost DECIMAL(15, 2) NOT NULL DEFAULT 0.00,
    acquired_date DATE NULL,
    department VARCHAR(200) NOT NULL,
    location VARCHAR(200) NULL,
    custodian VARCHAR(200) NULL,
    asset_condition VARCHAR(20) NOT NULL DEFAULT 'good',
    remark TEXT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_fixed_assets_asset_tag (asset_tag),
    KEY idx_fixed_assets_active (is_active),
    KEY idx_fixed_assets_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE fixed_asset_history
MODIFY action_type ENUM('issued','transferred','created','updated','retired') NOT NULL;

SET @fixed_assets_department_exists = (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'fixed_assets'
      AND COLUMN_NAME = 'department'
);

SET @fixed_assets_department_ddl = IF(
    @fixed_assets_department_exists = 0,
    'ALTER TABLE fixed_assets ADD COLUMN department VARCHAR(200) NOT NULL DEFAULT '''' AFTER acquired_date',
    'SELECT 1'
);

PREPARE fixed_assets_department_stmt FROM @fixed_assets_department_ddl;
EXECUTE fixed_assets_department_stmt;
DEALLOCATE PREPARE fixed_assets_department_stmt;

SET @fixed_assets_asset_category_exists = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'fixed_assets' AND COLUMN_NAME = 'asset_category');
SET @fixed_assets_asset_category_ddl = IF(@fixed_assets_asset_category_exists = 0, 'ALTER TABLE fixed_assets ADD COLUMN asset_category VARCHAR(200) NULL AFTER model', 'SELECT 1');
PREPARE fixed_assets_asset_category_stmt FROM @fixed_assets_asset_category_ddl; EXECUTE fixed_assets_asset_category_stmt; DEALLOCATE PREPARE fixed_assets_asset_category_stmt;

SET @fixed_assets_quantity_exists = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'fixed_assets' AND COLUMN_NAME = 'quantity');
SET @fixed_assets_quantity_ddl = IF(@fixed_assets_quantity_exists = 0, 'ALTER TABLE fixed_assets ADD COLUMN quantity INT UNSIGNED NOT NULL DEFAULT 1 AFTER asset_category', 'SELECT 1');
PREPARE fixed_assets_quantity_stmt FROM @fixed_assets_quantity_ddl; EXECUTE fixed_assets_quantity_stmt; DEALLOCATE PREPARE fixed_assets_quantity_stmt;

SET @fixed_assets_head_unit_exists = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'fixed_assets' AND COLUMN_NAME = 'head_unit');
SET @fixed_assets_head_unit_ddl = IF(@fixed_assets_head_unit_exists = 0, 'ALTER TABLE fixed_assets ADD COLUMN head_unit VARCHAR(200) NULL AFTER custodian', 'SELECT 1');
PREPARE fixed_assets_head_unit_stmt FROM @fixed_assets_head_unit_ddl; EXECUTE fixed_assets_head_unit_stmt; DEALLOCATE PREPARE fixed_assets_head_unit_stmt;

SET @fixed_assets_image_data_exists = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'fixed_assets' AND COLUMN_NAME = 'image_data');
SET @fixed_assets_image_data_ddl = IF(@fixed_assets_image_data_exists = 0, 'ALTER TABLE fixed_assets ADD COLUMN image_data LONGBLOB NULL AFTER head_unit', 'SELECT 1');
PREPARE fixed_assets_image_data_stmt FROM @fixed_assets_image_data_ddl; EXECUTE fixed_assets_image_data_stmt; DEALLOCATE PREPARE fixed_assets_image_data_stmt;

SET @fixed_assets_image_mime_exists = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'fixed_assets' AND COLUMN_NAME = 'image_mime');
SET @fixed_assets_image_mime_ddl = IF(@fixed_assets_image_mime_exists = 0, 'ALTER TABLE fixed_assets ADD COLUMN image_mime VARCHAR(100) NULL AFTER image_data', 'SELECT 1');
PREPARE fixed_assets_image_mime_stmt FROM @fixed_assets_image_mime_ddl; EXECUTE fixed_assets_image_mime_stmt; DEALLOCATE PREPARE fixed_assets_image_mime_stmt;

SET @fixed_assets_image_name_exists = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'fixed_assets' AND COLUMN_NAME = 'image_name');
SET @fixed_assets_image_name_ddl = IF(@fixed_assets_image_name_exists = 0, 'ALTER TABLE fixed_assets ADD COLUMN image_name VARCHAR(255) NULL AFTER image_mime', 'SELECT 1');
PREPARE fixed_assets_image_name_stmt FROM @fixed_assets_image_name_ddl; EXECUTE fixed_assets_image_name_stmt; DEALLOCATE PREPARE fixed_assets_image_name_stmt;

SET @fixed_assets_doc_data_exists = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'fixed_assets' AND COLUMN_NAME = 'doc_data');
SET @fixed_assets_doc_data_ddl = IF(@fixed_assets_doc_data_exists = 0, 'ALTER TABLE fixed_assets ADD COLUMN doc_data LONGBLOB NULL AFTER image_name', 'SELECT 1');
PREPARE fixed_assets_doc_data_stmt FROM @fixed_assets_doc_data_ddl; EXECUTE fixed_assets_doc_data_stmt; DEALLOCATE PREPARE fixed_assets_doc_data_stmt;

SET @fixed_assets_doc_mime_exists = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'fixed_assets' AND COLUMN_NAME = 'doc_mime');
SET @fixed_assets_doc_mime_ddl = IF(@fixed_assets_doc_mime_exists = 0, 'ALTER TABLE fixed_assets ADD COLUMN doc_mime VARCHAR(100) NULL AFTER doc_data', 'SELECT 1');
PREPARE fixed_assets_doc_mime_stmt FROM @fixed_assets_doc_mime_ddl; EXECUTE fixed_assets_doc_mime_stmt; DEALLOCATE PREPARE fixed_assets_doc_mime_stmt;

SET @fixed_assets_doc_name_exists = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'fixed_assets' AND COLUMN_NAME = 'doc_name');
SET @fixed_assets_doc_name_ddl = IF(@fixed_assets_doc_name_exists = 0, 'ALTER TABLE fixed_assets ADD COLUMN doc_name VARCHAR(255) NULL AFTER doc_mime', 'SELECT 1');
PREPARE fixed_assets_doc_name_stmt FROM @fixed_assets_doc_name_ddl; EXECUTE fixed_assets_doc_name_stmt; DEALLOCATE PREPARE fixed_assets_doc_name_stmt;

CREATE TABLE IF NOT EXISTS fixed_asset_history (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    fixed_asset_id INT UNSIGNED NOT NULL,
    action_type VARCHAR(30) NOT NULL,
    reference_no VARCHAR(60) NULL,
    item_id INT UNSIGNED NULL,
    issued_to VARCHAR(200) NULL,
    department VARCHAR(200) NULL,
    location VARCHAR(200) NULL,
    head_unit VARCHAR(200) NULL,
    quantity INT UNSIGNED NOT NULL DEFAULT 1,
    remark TEXT NULL,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_fixed_asset_history_asset (fixed_asset_id),
    KEY idx_fixed_asset_history_action (action_type),
    KEY idx_fixed_asset_history_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
