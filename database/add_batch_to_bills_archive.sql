-- Add batch_number column to bills_archive for batch-aware archiving
-- Stores batch information for each product in the bill

USE dms_db;

SET @dbname = DATABASE();
SET @tablename = "bills_archive";
SET @columnname = "batch_details";

SET @preparedStatement = (SELECT IF(
  (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE
      (table_name = @tablename)
      AND (table_schema = @dbname)
      AND (column_name = @columnname)
  ) > 0,
  "SELECT 1",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " JSON NULL COMMENT 'JSON array of batch details for each item: [{product_id, batch_number, quantity, unit_price}]'")
));
PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

-- Create index for searching by order_number
CREATE INDEX IF NOT EXISTS idx_bills_archive_order_number ON bills_archive(order_number);
CREATE INDEX IF NOT EXISTS idx_bills_archive_created_at ON bills_archive(created_at);
