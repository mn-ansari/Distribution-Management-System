<?php
/**
 * Stock Return Functions
 * Handle stock returns from load sheets
 */

require_once __DIR__ . '/../config/config.php';

/**
 * Process stock return for a load sheet
 */
function processStockReturn($conn, $loadsheet_id, $return_items, $returned_by) {
    // Check if stock_returns table exists
    $table_check = "SHOW TABLES LIKE 'stock_returns'";
    $table_result = mysqli_query($conn, $table_check);
    
    if (mysqli_num_rows($table_result) == 0) {
        return [
            'success' => false,
            'error' => 'Stock returns table does not exist. Please run database/stock_return_schema.sql first.'
        ];
    }
    
    mysqli_begin_transaction($conn);
    
    try {
        // Validate load sheet exists
        $ls_query = "SELECT id, loadsheet_no, status FROM load_sheets WHERE id = ?";
        $ls_stmt = mysqli_prepare($conn, $ls_query);
        mysqli_stmt_bind_param($ls_stmt, "i", $loadsheet_id);
        mysqli_stmt_execute($ls_stmt);
        $ls_result = mysqli_stmt_get_result($ls_stmt);
        
        if (mysqli_num_rows($ls_result) == 0) {
            throw new Exception("Load sheet not found");
        }
        $loadsheet = mysqli_fetch_assoc($ls_result);
        mysqli_stmt_close($ls_stmt);

        if (strcasecmp($loadsheet['status'], 'Delivered') === 0) {
            throw new Exception("This load sheet is already Delivered. Returns are disabled.");
        }
        
        // Process each return item
        foreach ($return_items as $item) {
            // Validate return quantity doesn't exceed issued quantity
            $issued_query = "SELECT SUM(quantity) as total_issued 
                            FROM loadsheet_items 
                            WHERE loadsheet_id = ? AND product_id = ?";
            $issued_stmt = mysqli_prepare($conn, $issued_query);
            mysqli_stmt_bind_param($issued_stmt, "ii", $loadsheet_id, $item['product_id']);
            mysqli_stmt_execute($issued_stmt);
            $issued_result = mysqli_stmt_get_result($issued_stmt);
            $issued_data = mysqli_fetch_assoc($issued_result);
            $total_issued = floatval($issued_data['total_issued'] ?? 0);
            
            // Get already returned quantity
            $returned_query = "SELECT SUM(return_quantity) as total_returned 
                              FROM stock_returns 
                              WHERE loadsheet_id = ? AND product_id = ?";
            $returned_stmt = mysqli_prepare($conn, $returned_query);
            mysqli_stmt_bind_param($returned_stmt, "ii", $loadsheet_id, $item['product_id']);
            mysqli_stmt_execute($returned_stmt);
            $returned_result = mysqli_stmt_get_result($returned_stmt);
            $returned_data = mysqli_fetch_assoc($returned_result);
            $total_returned = floatval($returned_data['total_returned'] ?? 0);
            
            $available_to_return = $total_issued - $total_returned;
            
            if ($item['quantity'] > $available_to_return) {
                $product_query = "SELECT name FROM products WHERE id = ?";
                $prod_stmt = mysqli_prepare($conn, $product_query);
                mysqli_stmt_bind_param($prod_stmt, "i", $item['product_id']);
                mysqli_stmt_execute($prod_stmt);
                $prod_result = mysqli_stmt_get_result($prod_stmt);
                $product = mysqli_fetch_assoc($prod_result);
                mysqli_stmt_close($prod_stmt);
                
                throw new Exception($product['name'] . ": Return quantity (" . $item['quantity'] . ") exceeds available (" . $available_to_return . ")");
            }
            
            // Add stock back to inventory
            $update_query = "UPDATE products SET stock_quantity = stock_quantity + ? WHERE id = ?";
            $update_stmt = mysqli_prepare($conn, $update_query);
            mysqli_stmt_bind_param($update_stmt, "di", $item['quantity'], $item['product_id']);
            mysqli_stmt_execute($update_stmt);
            
            // Log stock movement
            $movement_query = "INSERT INTO stock_movements 
                              (product_id, movement_type, quantity, reference_id, reference_type, notes, created_by) 
                              VALUES (?, 'return', ?, ?, 'stock_return', ?, ?)";
            $movement_stmt = mysqli_prepare($conn, $movement_query);
            mysqli_stmt_bind_param($movement_stmt, "idiss", 
                $item['product_id'], 
                $item['quantity'], 
                $loadsheet_id, 
                $item['reason'], 
                $returned_by
            );
            mysqli_stmt_execute($movement_stmt);
            
            // Record stock return
            $return_query = "INSERT INTO stock_returns 
                            (loadsheet_id, product_id, return_quantity, reason, returned_by) 
                            VALUES (?, ?, ?, ?, ?)";
            $return_stmt = mysqli_prepare($conn, $return_query);
            mysqli_stmt_bind_param($return_stmt, "iidsi", 
                $loadsheet_id, 
                $item['product_id'], 
                $item['quantity'], 
                $item['reason'], 
                $returned_by
            );
            mysqli_stmt_execute($return_stmt);
            
            mysqli_stmt_close($update_stmt);
            mysqli_stmt_close($movement_stmt);
            mysqli_stmt_close($return_stmt);
            mysqli_stmt_close($issued_stmt);
            mysqli_stmt_close($returned_stmt);
        }
        
        // Update sales records to reflect returns
        $sales_update_result = updateSalesRecordsForReturn($conn, $loadsheet_id, $return_items);
        if (!$sales_update_result['success']) {
            throw new Exception("Failed to update sales records: " . $sales_update_result['error']);
        }
        
        mysqli_commit($conn);
        
        return ['success' => true];
        
    } catch (Exception $e) {
        mysqli_rollback($conn);
        return [
            'success' => false,
            'error' => $e->getMessage()
        ];
    }
}

/**
 * Get stock statistics for a load sheet
 */
function getLoadSheetStockStats($conn, $loadsheet_id) {
    // Pick the items table based on availability
    $items_table = null;
    $has_new = mysqli_query($conn, "SHOW TABLES LIKE 'loadsheet_items'");
    if ($has_new && mysqli_num_rows($has_new) > 0) {
        $items_table = 'loadsheet_items';
    } else {
        $has_old = mysqli_query($conn, "SHOW TABLES LIKE 'load_sheet_items'");
        if ($has_old && mysqli_num_rows($has_old) > 0) {
            $items_table = 'load_sheet_items';
        }
    }
    if (!$items_table) {
        return [];
    }

    // Get issued quantities depending on schema
    if ($items_table === 'loadsheet_items') {
        $issued_query = "SELECT lsi.product_id, p.name as product_name, p.sku,
                         SUM(lsi.quantity) as issued_quantity
                         FROM loadsheet_items lsi
                         INNER JOIN products p ON lsi.product_id = p.id
                         WHERE lsi.loadsheet_id = ? AND lsi.is_custom = FALSE
                         GROUP BY lsi.product_id";
    } else {
        // legacy schema: load_sheet_items uses issued_quantity column and no is_custom flag
        $issued_query = "SELECT lsi.product_id, p.name as product_name, p.sku,
                         SUM(lsi.issued_quantity) as issued_quantity
                         FROM load_sheet_items lsi
                         INNER JOIN products p ON lsi.product_id = p.id
                         WHERE lsi.load_sheet_id = ?
                         GROUP BY lsi.product_id";
    }

    $issued_stmt = mysqli_prepare($conn, $issued_query);
    mysqli_stmt_bind_param($issued_stmt, "i", $loadsheet_id);
    mysqli_stmt_execute($issued_stmt);
    $issued_result = mysqli_stmt_get_result($issued_stmt);
    
    $stats = [];
    while ($row = mysqli_fetch_assoc($issued_result)) {
        $product_id = $row['product_id'];
        $stats[$product_id] = [
            'product_id' => $product_id,
            'product_name' => $row['product_name'],
            'sku' => $row['sku'],
            'issued' => floatval($row['issued_quantity']),
            'returned' => 0,
            'sold' => 0
        ];
    }
    mysqli_stmt_close($issued_stmt);
    
    // Get returned quantities (if stock_returns table exists)
    if (!empty($stats)) {
        // Check if stock_returns table exists first
        $table_check = "SHOW TABLES LIKE 'stock_returns'";
        $table_result = mysqli_query($conn, $table_check);
        
        if (mysqli_num_rows($table_result) > 0) {
            $returned_query = "SELECT product_id, SUM(return_quantity) as total_returned
                              FROM stock_returns
                              WHERE loadsheet_id = ?
                              GROUP BY product_id";
            $returned_stmt = mysqli_prepare($conn, $returned_query);
            mysqli_stmt_bind_param($returned_stmt, "i", $loadsheet_id);
            mysqli_stmt_execute($returned_stmt);
            $returned_result = mysqli_stmt_get_result($returned_stmt);
            
            while ($row = mysqli_fetch_assoc($returned_result)) {
                $product_id = $row['product_id'];
                if (isset($stats[$product_id])) {
                    $stats[$product_id]['returned'] = floatval($row['total_returned']);
                    $stats[$product_id]['sold'] = $stats[$product_id]['issued'] - $stats[$product_id]['returned'];
                }
            }
            mysqli_stmt_close($returned_stmt);
        } else {
            // Table doesn't exist, set returned to 0 for all items
            foreach ($stats as $product_id => &$stat) {
                $stat['returned'] = 0;
                $stat['sold'] = $stat['issued'];
            }
        }
    }

    // Fallback: if no stats and table has only custom items, surface them for display
    if (empty($stats) && $items_table) {
        if ($items_table === 'loadsheet_items') {
            $custom_query = "SELECT custom_item_name as product_name, '' as sku, quantity as issued_quantity, unit
                              FROM loadsheet_items
                              WHERE loadsheet_id = ?";
        } else {
            $custom_query = "SELECT custom_item_name as product_name, '' as sku, issued_quantity as issued_quantity, unit
                              FROM load_sheet_items
                              WHERE load_sheet_id = ?";
        }
        $custom_stmt = mysqli_prepare($conn, $custom_query);
        mysqli_stmt_bind_param($custom_stmt, "i", $loadsheet_id);
        mysqli_stmt_execute($custom_stmt);
        $custom_result = mysqli_stmt_get_result($custom_stmt);
        while ($row = mysqli_fetch_assoc($custom_result)) {
            $name = $row['product_name'] ?: 'Custom Item';
            $stats[] = [
                'product_name' => $name,
                'sku' => $row['sku'],
                'issued' => floatval($row['issued_quantity'] ?? 0),
                'returned' => 0,
                'sold' => floatval($row['issued_quantity'] ?? 0),
            ];
        }
        mysqli_stmt_close($custom_stmt);
    }
    
    return $stats;
}

/**
 * Get stock return history for a load sheet
 */
function getStockReturnHistory($conn, $loadsheet_id) {
    // Check if table exists first
    $table_check = "SHOW TABLES LIKE 'stock_returns'";
    $table_result = mysqli_query($conn, $table_check);
    
    if (mysqli_num_rows($table_result) == 0) {
        return []; // Return empty array if table doesn't exist
    }
    
    $query = "SELECT sr.*, p.name as product_name, p.sku, u.full_name as returned_by_name
              FROM stock_returns sr
              INNER JOIN products p ON sr.product_id = p.id
              LEFT JOIN users u ON sr.returned_by = u.id
              WHERE sr.loadsheet_id = ?
              ORDER BY sr.returned_at DESC";
    $stmt = mysqli_prepare($conn, $query);
    mysqli_stmt_bind_param($stmt, "i", $loadsheet_id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    
    $returns = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $returns[] = $row;
    }
    mysqli_stmt_close($stmt);
    
    return $returns;
}

/**
 * Create sales records when a bill is created
 * This is called after a bill is created to record the sale
 */
function createSalesRecordsFromBill($conn, $order_id, $sold_by_id) {
    try {
        error_log("DEBUG: createSalesRecordsFromBill called - order_id=$order_id, sold_by_id=$sold_by_id");
        
        // Get order details
        $order_query = "SELECT id, order_number FROM orders WHERE id = ?";
        $order_stmt = mysqli_prepare($conn, $order_query);
        mysqli_stmt_bind_param($order_stmt, "i", $order_id);
        mysqli_stmt_execute($order_stmt);
        $order_result = mysqli_stmt_get_result($order_stmt);
        
        if (mysqli_num_rows($order_result) == 0) {
            throw new Exception("Order not found");
        }
        $order = mysqli_fetch_assoc($order_result);
        mysqli_stmt_close($order_stmt);
        error_log("DEBUG: Found order - order_number={$order['order_number']}");
        
        // Get order items
        $items_query = "SELECT oi.* 
                       FROM order_items oi 
                       WHERE oi.order_id = ?";
        $items_stmt = mysqli_prepare($conn, $items_query);
        mysqli_stmt_bind_param($items_stmt, "i", $order_id);
        mysqli_stmt_execute($items_stmt);
        $items_result = mysqli_stmt_get_result($items_stmt);
        
        $item_count = 0;
        $sale_date = getCurrentDate();
        
        // Create sales record for each item
        while ($item = mysqli_fetch_assoc($items_result)) {
            $item_count++;
            // Use unit_price from order_items (which is the TP from batch)
            $unit_price = floatval($item['unit_price']);
            $total_amount = floatval($item['quantity']) * $unit_price;
            
            error_log("DEBUG: Creating sales record - product_id={$item['product_id']}, qty={$item['quantity']}, price=$unit_price, total=$total_amount");
            
            $sales_query = "INSERT INTO sales (order_id, product_id, quantity, unit_price, total_amount, sold_by, sale_date) 
                           VALUES (?, ?, ?, ?, ?, ?, ?)";
            $sales_stmt = mysqli_prepare($conn, $sales_query);
            mysqli_stmt_bind_param($sales_stmt, "iidddis", 
                $order_id,
                $item['product_id'],
                $item['quantity'],
                $unit_price,
                $total_amount,
                $sold_by_id,
                $sale_date
            );
            
            if (!mysqli_stmt_execute($sales_stmt)) {
                error_log("DEBUG: Failed to insert sales record: " . mysqli_stmt_error($sales_stmt));
                throw new Exception("Failed to create sales record: " . mysqli_stmt_error($sales_stmt));
            }
            error_log("DEBUG: Sales record created successfully - ID=" . mysqli_insert_id($conn));
            mysqli_stmt_close($sales_stmt);
        }
        mysqli_stmt_close($items_stmt);
        
        error_log("DEBUG: createSalesRecordsFromBill completed - created $item_count sales records");
        return ['success' => true, 'message' => "Created $item_count sales records"];
        
    } catch (Exception $e) {
        error_log("ERROR in createSalesRecordsFromBill: " . $e->getMessage());
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

/**
 * Update sales records when stock is returned
 * Reduces the quantity sold by the amount returned
 */
function updateSalesRecordsForReturn($conn, $loadsheet_id, $return_items) {
    try {
        // Get the order associated with this loadsheet
        $order_query = "SELECT order_id FROM load_sheets WHERE id = ?";
        $order_stmt = mysqli_prepare($conn, $order_query);
        mysqli_stmt_bind_param($order_stmt, "i", $loadsheet_id);
        mysqli_stmt_execute($order_stmt);
        $order_result = mysqli_stmt_get_result($order_stmt);
        
        if (mysqli_num_rows($order_result) == 0) {
            return ['success' => false, 'error' => 'Load sheet not found'];
        }
        
        $order_row = mysqli_fetch_assoc($order_result);
        $order_id = $order_row['order_id'];
        mysqli_stmt_close($order_stmt);
        
        // Update sales record for each returned item
        foreach ($return_items as $item) {
            // Get the sales record for this product
            $sales_query = "SELECT id, quantity, unit_price FROM sales WHERE order_id = ? AND product_id = ?";
            $sales_stmt = mysqli_prepare($conn, $sales_query);
            mysqli_stmt_bind_param($sales_stmt, "ii", $order_id, $item['product_id']);
            mysqli_stmt_execute($sales_stmt);
            $sales_result = mysqli_stmt_get_result($sales_stmt);
            
            if (mysqli_num_rows($sales_result) > 0) {
                $sales_record = mysqli_fetch_assoc($sales_result);
                $new_quantity = max(0, $sales_record['quantity'] - $item['quantity']);
                $new_total = $new_quantity * floatval($sales_record['unit_price']);
                
                // Update the sales record
                $update_query = "UPDATE sales SET quantity = ?, total_amount = ? WHERE id = ?";
                $update_stmt = mysqli_prepare($conn, $update_query);
                mysqli_stmt_bind_param($update_stmt, "ddi", 
                    $new_quantity,
                    $new_total,
                    $sales_record['id']
                );
                
                if (!mysqli_stmt_execute($update_stmt)) {
                    throw new Exception("Failed to update sales record: " . mysqli_stmt_error($update_stmt));
                }
                mysqli_stmt_close($update_stmt);
            }
            mysqli_stmt_close($sales_stmt);
        }
        
        return ['success' => true, 'message' => 'Sales records updated'];
        
    } catch (Exception $e) {
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

