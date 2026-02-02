-- Add batch_number column to loadsheet_items table
-- This allows tracking which batch each item comes from in the loadsheet

USE dms_db;

SET @dbname = DATABASE();
SET @tablename = "loadsheet_items";
SET @columnname = "batch_number";

SET @preparedStatement = (SELECT IF(
  (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE
      (table_name = @tablename)
      AND (table_schema = @dbname)
      AND (column_name = @columnname)
  ) > 0,
  "SELECT 1",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " VARCHAR(100) NULL COMMENT 'Batch number for batch-aware tracking in loadsheet'")
));
PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

-- Create index on batch_number for faster queries
CREATE INDEX IF NOT EXISTS idx_loadsheet_items_batch ON loadsheet_items(batch_number);
