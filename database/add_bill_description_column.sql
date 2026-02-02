-- Add bill description column to orders and bills_archive (if not exists)

SET @tablename = "orders";
SET @columnname = "bill_description";
SET @column_type = "TEXT";

SET @sql = (SELECT IF(
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS 
     WHERE table_schema = DATABASE() AND table_name = @tablename AND column_name = @columnname) = 0,
    CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " ", @column_type, " AFTER customer_address"),
    "SELECT 'Column bill_description already exists in orders'"
));
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @tablename = "bills_archive";
SET @columnname = "bill_description";
SET @column_type = "TEXT";

SET @sql = (SELECT IF(
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS 
     WHERE table_schema = DATABASE() AND table_name = @tablename AND column_name = @columnname) = 0,
    CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " ", @column_type, " AFTER customer_address"),
    "SELECT 'Column bill_description already exists in bills_archive'"
));
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
