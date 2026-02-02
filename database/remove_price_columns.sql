-- Remove purchase_price and sale_price columns from products table
-- Prices are now managed per batch in product_batches table

ALTER TABLE products 
DROP COLUMN purchase_price,
DROP COLUMN sale_price;

-- Note: Run this SQL in phpMyAdmin or MySQL console
-- Make sure to backup your database before running this migration
