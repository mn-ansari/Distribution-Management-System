<?php
/**
 * Bill Archiving with Batch Tracking
 * Archives bills to bills_archive table with batch details
 */

require_once __DIR__ . '/../config/config.php';

/**
 * Archive a bill with its batch details
 * Captures each product with its batch number for audit trail
 * 
 * @param mysqli $conn Database connection
 * @param int $order_id Order/Bill ID to archive
 * @return array Success/error result
 */
function archiveBillWithBatches($conn, $order_id) {
    try {
        $has_bill_desc = false;
        $chk_desc = mysqli_query($conn, "SHOW COLUMNS FROM orders LIKE 'bill_description'");
        if ($chk_desc && mysqli_num_rows($chk_desc) > 0) $has_bill_desc = true;

        $has_bill_desc_archive = false;
        $chk_desc_arch = mysqli_query($conn, "SHOW COLUMNS FROM bills_archive LIKE 'bill_description'");
        if ($chk_desc_arch && mysqli_num_rows($chk_desc_arch) > 0) $has_bill_desc_archive = true;

        // Fetch bill details
        $order_query = "SELECT o.id, o.order_number, o.customer_name, o.customer_phone, o.customer_address";
        if ($has_bill_desc) {
            $order_query .= ", o.bill_description";
        }
        $order_query .= ", o.total_amount, o.created_by, u.full_name as created_by_name, o.confirmed_at
                        FROM orders o
                        LEFT JOIN users u ON o.created_by = u.id
                        WHERE o.id = ?";
        $order_stmt = mysqli_prepare($conn, $order_query);
        mysqli_stmt_bind_param($order_stmt, "i", $order_id);
        mysqli_stmt_execute($order_stmt);
        $order_result = mysqli_stmt_get_result($order_stmt);
        $order = mysqli_fetch_assoc($order_result);
        mysqli_stmt_close($order_stmt);
        
        if (!$order) {
            return ['success' => false, 'error' => 'Order not found'];
        }
        
        // Fetch order items with batch information
        $items_query = "SELECT oi.product_id, oi.quantity, oi.unit_price, p.name as product_name
                       FROM order_items oi
                       LEFT JOIN products p ON oi.product_id = p.id
                       WHERE oi.order_id = ?";
        $items_stmt = mysqli_prepare($conn, $items_query);
        mysqli_stmt_bind_param($items_stmt, "i", $order_id);
        mysqli_stmt_execute($items_stmt);
        $items_result = mysqli_stmt_get_result($items_stmt);
        
        $bill_items = [];
        $batch_details = [];
        
        while ($item = mysqli_fetch_assoc($items_result)) {
            $bill_items[] = [
                'product_id' => $item['product_id'],
                'product_name' => $item['product_name'],
                'quantity' => floatval($item['quantity']),
                'unit_price' => floatval($item['unit_price'])
            ];
            
            // Get batch information for this product in this order
            $batch_query = "SELECT DISTINCT b.batch_number, SUM(bu.quantity_used) as qty
                           FROM batch_usage bu
                           JOIN product_batches b ON bu.batch_id = b.id
                           WHERE bu.bill_id = ? AND b.product_id = ?
                           GROUP BY b.batch_number";
            $batch_stmt = mysqli_prepare($conn, $batch_query);
            mysqli_stmt_bind_param($batch_stmt, "ii", $order_id, $item['product_id']);
            mysqli_stmt_execute($batch_stmt);
            $batch_result = mysqli_stmt_get_result($batch_stmt);
            
            $product_batches = [];
            while ($batch = mysqli_fetch_assoc($batch_result)) {
                $product_batches[] = [
                    'batch_number' => $batch['batch_number'],
                    'quantity' => floatval($batch['qty'])
                ];
            }
            mysqli_stmt_close($batch_stmt);
            
            // Fallback: if no batch_usage found, try to get from loadsheet_items
            if (empty($product_batches)) {
                $li_query = "SELECT DISTINCT batch_number, SUM(quantity) as qty
                            FROM loadsheet_items
                            WHERE product_id = ? AND batch_number IS NOT NULL AND batch_number != ''
                            GROUP BY batch_number";
                $li_stmt = mysqli_prepare($conn, $li_query);
                mysqli_stmt_bind_param($li_stmt, "i", $item['product_id']);
                mysqli_stmt_execute($li_stmt);
                $li_result = mysqli_stmt_get_result($li_stmt);
                
                while ($li_batch = mysqli_fetch_assoc($li_result)) {
                    $product_batches[] = [
                        'batch_number' => $li_batch['batch_number'],
                        'quantity' => floatval($li_batch['qty'])
                    ];
                }
                mysqli_stmt_close($li_stmt);
            }
            
            // Store batch details
            if (!empty($product_batches)) {
                $batch_details[] = [
                    'product_id' => $item['product_id'],
                    'product_name' => $item['product_name'],
                    'batches' => $product_batches,
                    'total_quantity' => floatval($item['quantity'])
                ];
            }
        }
        mysqli_stmt_close($items_stmt);
        
        // Check if already archived
        $check_query = "SELECT id FROM bills_archive WHERE order_id = ?";
        $check_stmt = mysqli_prepare($conn, $check_query);
        mysqli_stmt_bind_param($check_stmt, "i", $order_id);
        mysqli_stmt_execute($check_stmt);
        $check_result = mysqli_stmt_get_result($check_stmt);
        
        if (mysqli_num_rows($check_result) > 0) {
            // Update existing archive
            $archive_query = "UPDATE bills_archive 
                             SET bill_items = ?, batch_details = ?, updated_at = NOW()
                             WHERE order_id = ?";
            $archive_stmt = mysqli_prepare($conn, $archive_query);
            $items_json = json_encode($bill_items);
            $batch_json = json_encode($batch_details);
            mysqli_stmt_bind_param($archive_stmt, "ssi", $items_json, $batch_json, $order_id);
        } else {
            // Insert new archive record
            $archive_cols = "order_id, order_number, customer_name, customer_phone, customer_address";
            $archive_vals = "?, ?, ?, ?, ?";
            $archive_types = "issss";
            $archive_params = [
                &$order['id'],
                &$order['order_number'],
                &$order['customer_name'],
                &$order['customer_phone'],
                &$order['customer_address']
            ];

            if ($has_bill_desc && $has_bill_desc_archive) {
                $archive_cols .= ", bill_description";
                $archive_vals .= ", ?";
                $archive_types .= "s";
                $archive_params[] = &$order['bill_description'];
            }

            $archive_cols .= ", total_amount, bill_items, batch_details, created_by, created_by_name, confirmed_at";
            $archive_vals .= ", ?, ?, ?, ?, ?, ?";
            $archive_types .= "dssiss";

            $archive_query = "INSERT INTO bills_archive (" . $archive_cols . ") VALUES (" . $archive_vals . ")";
            $archive_stmt = mysqli_prepare($conn, $archive_query);
            $items_json = json_encode($bill_items);
            $batch_json = json_encode($batch_details);

            $archive_params[] = &$order['total_amount'];
            $archive_params[] = &$items_json;
            $archive_params[] = &$batch_json;
            $archive_params[] = &$order['created_by'];
            $archive_params[] = &$order['created_by_name'];
            $archive_params[] = &$order['confirmed_at'];

            $archive_bind = [];
            $archive_bind[] = &$archive_types;
            foreach ($archive_params as $k => $v) {
                $archive_bind[] = &$archive_params[$k];
            }
            call_user_func_array([$archive_stmt, 'bind_param'], $archive_bind);
        }
        
        if (!mysqli_stmt_execute($archive_stmt)) {
            return ['success' => false, 'error' => 'Archive failed: ' . mysqli_error($conn)];
        }
        mysqli_stmt_close($archive_stmt);
        mysqli_stmt_close($check_stmt);
        
        return ['success' => true, 'message' => 'Bill archived with batch details'];
        
    } catch (Exception $e) {
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

/**
 * Get archived bill details with batch information
 */
function getArchivedBillWithBatches($conn, $order_id) {
    $query = "SELECT * FROM bills_archive WHERE order_id = ?";
    $stmt = mysqli_prepare($conn, $query);
    mysqli_stmt_bind_param($stmt, "i", $order_id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $archive = mysqli_fetch_assoc($result);
    mysqli_stmt_close($stmt);
    
    if ($archive) {
        // Parse JSON fields
        $archive['bill_items'] = json_decode($archive['bill_items'], true) ?? [];
        $archive['batch_details'] = json_decode($archive['batch_details'], true) ?? [];
    }
    
    return $archive;
}
