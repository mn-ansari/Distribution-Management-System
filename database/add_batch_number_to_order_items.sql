-- Add batch_number column to order_items table
-- This tracks which batch the user selected for each item in the bill

ALTER TABLE order_items ADD COLUMN batch_number VARCHAR(100) NULL AFTER quantity;

-- Create index for faster lookups
CREATE INDEX idx_order_items_batch ON order_items(order_id, batch_number);

-- Comment explaining the purpose
ALTER TABLE order_items MODIFY COLUMN batch_number VARCHAR(100) 
  COMMENT 'Batch number selected by user when creating the bill. Used to track which batch each item comes from.';
