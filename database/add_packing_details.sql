-- Add packing details column to products table
-- This allows storing packing information like "1 x 18 pc", "12 x 2 kg", etc.

SET @dbname = DATABASE();
SET @tablename = "products";
SET @columnname = "packing_details";

SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE 
    (TABLE_NAME = @tablename) AND 
    (TABLE_SCHEMA = @dbname) AND 
    (COLUMN_NAME = @columnname)
  ) > 0,
  "SELECT 1",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " VARCHAR(100) DEFAULT NULL AFTER description")
));

PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;
