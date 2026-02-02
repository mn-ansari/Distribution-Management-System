-- Add discount column to order_items table (if not exists)
-- Run this migration to support discount per product

USE dms_db;

-- Check if column exists, if not add it
SET @col_exists = 0;
SELECT COUNT(*) INTO @col_exists 
FROM information_schema.COLUMNS 
WHERE TABLE_SCHEMA = 'dms_db' 
AND TABLE_NAME = 'order_items' 
AND COLUMN_NAME = 'discount';

SET @query = IF(@col_exists = 0, 
    'ALTER TABLE order_items ADD COLUMN discount DECIMAL(5,2) DEFAULT 0.00 AFTER unit_price',
    'SELECT "Discount column already exists" AS message');

PREPARE stmt FROM @query;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

