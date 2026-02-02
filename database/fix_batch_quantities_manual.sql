-- Manual fix for batch quantities
-- Run this if you have existing bills that didn't update batch quantities

-- For batch 00001 - if 14 pieces were sold
UPDATE product_batches 
SET quantity_available = quantity_available - 14 
WHERE batch_number = '00001' AND quantity_available >= 14;

-- Log the usage manually (replace <bill_id> with actual bill ID)
-- INSERT INTO batch_usage (batch_id, quantity_used, bill_id, used_at) 
-- SELECT id, 14, <bill_id>, NOW() 
-- FROM product_batches 
-- WHERE batch_number = '00001';

-- To check current batch status:
SELECT 
    pb.batch_number,
    p.name as product_name,
    pb.quantity_received,
    pb.quantity_available,
    (pb.quantity_received - pb.quantity_available) as quantity_sold
FROM product_batches pb
JOIN products p ON pb.product_id = p.id
WHERE pb.batch_number IN ('00001', '00002');
