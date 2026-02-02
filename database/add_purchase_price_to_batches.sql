-- Add purchase_price column to product_batches table
-- This will store the actual purchase/buying price from supplier
-- while cost_price field will be used as Trade Price (TP)

ALTER TABLE product_batches 
ADD COLUMN purchase_price DECIMAL(10,2) DEFAULT NULL AFTER cost_price;

-- Note: Run this SQL in phpMyAdmin or MySQL console before using the feature
