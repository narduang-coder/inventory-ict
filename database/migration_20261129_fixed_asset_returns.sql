ALTER TABLE return_requests
MODIFY COLUMN item_id INT(11) NULL;

SET @fixed_asset_return_id_exists = (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'return_requests'
      AND COLUMN_NAME = 'fixed_asset_id'
);
SET @fixed_asset_return_id_ddl = IF(
    @fixed_asset_return_id_exists = 0,
    'ALTER TABLE return_requests ADD COLUMN fixed_asset_id INT UNSIGNED NULL AFTER item_id',
    'SELECT 1'
);
PREPARE fixed_asset_return_id_stmt FROM @fixed_asset_return_id_ddl;
EXECUTE fixed_asset_return_id_stmt;
DEALLOCATE PREPARE fixed_asset_return_id_stmt;

SET @return_destination_exists = (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'return_requests'
      AND COLUMN_NAME = 'return_destination'
);
SET @return_destination_ddl = IF(
    @return_destination_exists = 0,
    'ALTER TABLE return_requests ADD COLUMN return_destination VARCHAR(200) NULL AFTER asset_code',
    'SELECT 1'
);
PREPARE return_destination_stmt FROM @return_destination_ddl;
EXECUTE return_destination_stmt;
DEALLOCATE PREPARE return_destination_stmt;

SET @fixed_asset_return_index_exists = (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'return_requests'
      AND INDEX_NAME = 'idx_return_requests_fixed_asset_status'
);
SET @fixed_asset_return_index_ddl = IF(
    @fixed_asset_return_index_exists = 0,
    'CREATE INDEX idx_return_requests_fixed_asset_status ON return_requests (fixed_asset_id, status)',
    'SELECT 1'
);
PREPARE fixed_asset_return_index_stmt FROM @fixed_asset_return_index_ddl;
EXECUTE fixed_asset_return_index_stmt;
DEALLOCATE PREPARE fixed_asset_return_index_stmt;
