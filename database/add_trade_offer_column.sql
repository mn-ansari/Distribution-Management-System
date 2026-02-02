-- Add trade_offer column to bills_archive table (if not exists)
-- Run this migration to support Trade Offer per bill

USE dms_db;

-- Check if column exists, if not add it
SET @col_exists = 0;
SELECT COUNT(*) INTO @col_exists 
FROM information_schema.COLUMNS 
WHERE TABLE_SCHEMA = 'dms_db' 
AND TABLE_NAME = 'bills_archive' 
AND COLUMN_NAME = 'trade_offer';

SET @query = IF(@col_exists = 0, 
    'ALTER TABLE bills_archive ADD COLUMN trade_offer DECIMAL(10,2) DEFAULT 0 AFTER payment_mode',
    'SELECT "trade_offer column already exists" AS message');

PREPARE stmt FROM @query;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
