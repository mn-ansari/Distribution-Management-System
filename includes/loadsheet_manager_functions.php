<?php
/**
 * Manager Load Sheet Functions
 * Distribution Management System - Order-Based with Manager Approval
 */

require_once __DIR__ . '/../config/config.php';

/**
 * Generate unique load sheet number
 */
function generateLoadSheetNumber($conn) {
    $prefix = 'LS';
    $year = date('Y');
    $month = date('m');
    
    $query = "SELECT loadsheet_no FROM load_sheets 
              WHERE loadsheet_no LIKE ? 
              ORDER BY id DESC LIMIT 1";
    $pattern = $prefix . $year . $month . '%';
    $stmt = mysqli_prepare($conn, $query);
    mysqli_stmt_bind_param($stmt, "s", $pattern);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    
    if ($row = mysqli_fetch_assoc($result)) {
        $lastNumber = intval(substr($row['loadsheet_no'], -4));
        $newNumber = $lastNumber + 1;
    } else {
        $newNumber = 1;
    }
    
    return $prefix . $year . $month . str_pad($newNumber, 4, '0', STR_PAD_LEFT);
}

/**
 * Check if order is already in an active load sheet
 */
function isOrderInActiveLoadSheet($conn, $order_id) {
    $query = "SELECT ls.id, ls.loadsheet_no 
              FROM load_sheets ls
              INNER JOIN loadsheet_orders lo ON ls.id = lo.loadsheet_id
              WHERE lo.order_id = ? 
              AND ls.status NOT IN ('Delivered', 'Cancelled')";
    $stmt = mysqli_prepare($conn, $query);
    mysqli_stmt_bind_param($stmt, "i", $order_id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    
    if (mysqli_num_rows($result) > 0) {
        return mysqli_fetch_assoc($result);
    }
    return false;
}

/**
 * Auto-generate load sheet from selected orders
 */
function autoGenerateLoadSheet($conn, $order_ids, $delivery_date, $route, $vehicle_number, $distributor_id, $created_by, $notes = '') {
    mysqli_begin_transaction($conn);
    
    try {
        // Validate orders - check if any order is already in active load sheet
        $invalid_orders = [];
        foreach ($order_ids as $order_id) {
            $existing = isOrderInActiveLoadSheet($conn, $order_id);
            if ($existing) {
                $invalid_orders[] = "Order ID $order_id already in Load Sheet: " . $existing['loadsheet_no'];
            }
        }
        
        if (!empty($invalid_orders)) {
            throw new Exception("Cannot add orders: " . implode(", ", $invalid_orders));
        }
        
        // Generate load sheet number
        $loadsheet_no = generateLoadSheetNumber($conn);
        
        // Create load sheet
        $insert_query = "INSERT INTO load_sheets 
                         (loadsheet_no, delivery_date, route, vehicle_number, distributor_id, 
                          created_by, type, status, notes, approved_at) 
                         VALUES (?, ?, ?, ?, ?, ?, 'Auto', 'Generated', ?, NOW())";
        $stmt = mysqli_prepare($conn, $insert_query);
        mysqli_stmt_bind_param($stmt, "ssssiis", 
            $loadsheet_no, $delivery_date, $route, $vehicle_number, $distributor_id, $created_by, $notes);
        mysqli_stmt_execute($stmt);
        $loadsheet_id = mysqli_insert_id($conn);
        
        // Add orders to load sheet
        $items_to_add = []; // Will store aggregated items
        
        foreach ($order_ids as $order_id) {
            // Add order link
            $order_link_query = "INSERT INTO loadsheet_orders (loadsheet_id, order_id) VALUES (?, ?)";
            $order_stmt = mysqli_prepare($conn, $order_link_query);
            mysqli_stmt_bind_param($order_stmt, "ii", $loadsheet_id, $order_id);
            mysqli_stmt_execute($order_stmt);
            
            // Get order items and aggregate
            $items_query = "SELECT oi.product_id, SUM(oi.quantity) as total_quantity, p.name as product_name, p.sku
                            FROM order_items oi
                            INNER JOIN products p ON oi.product_id = p.id
                            WHERE oi.order_id = ?
                            GROUP BY oi.product_id";
            $items_stmt = mysqli_prepare($conn, $items_query);
            mysqli_stmt_bind_param($items_stmt, "i", $order_id);
            mysqli_stmt_execute($items_stmt);
            $items_result = mysqli_stmt_get_result($items_stmt);
            
            while ($item = mysqli_fetch_assoc($items_result)) {
                $product_id = $item['product_id'];
                if (!isset($items_to_add[$product_id])) {
                    $items_to_add[$product_id] = [
                        'quantity' => 0,
                        'product_name' => $item['product_name'],
                        'sku' => $item['sku']
                    ];
                }
                $items_to_add[$product_id]['quantity'] += intval($item['total_quantity']);
            }
            mysqli_stmt_close($items_stmt);
        }
        
        // Add aggregated items to load sheet
        foreach ($items_to_add as $product_id => $item_data) {
            $item_query = "INSERT INTO loadsheet_items 
                           (loadsheet_id, product_id, quantity, is_custom) 
                           VALUES (?, ?, ?, FALSE)";
            $item_stmt = mysqli_prepare($conn, $item_query);
            mysqli_stmt_bind_param($item_stmt, "iid", $loadsheet_id, $product_id, $item_data['quantity']);
            mysqli_stmt_execute($item_stmt);
            mysqli_stmt_close($item_stmt);
        }
        
        mysqli_commit($conn);
        
        return [
            'success' => true,
            'loadsheet_id' => $loadsheet_id,
            'loadsheet_no' => $loadsheet_no
        ];
        
    } catch (Exception $e) {
        mysqli_rollback($conn);
        return [
            'success' => false,
            'error' => $e->getMessage()
        ];
    }
}

/**
 * Create manual load sheet
 */
function createManualLoadSheet($conn, $delivery_date, $route, $vehicle_number, $distributor_id, 
                               $created_by, $orders = [], $custom_items = [], $notes = '') {
    mysqli_begin_transaction($conn);
    
    try {
        // Validate orders if provided
        if (!empty($orders)) {
            foreach ($orders as $order_id) {
                $existing = isOrderInActiveLoadSheet($conn, $order_id);
                if ($existing) {
                    throw new Exception("Order ID $order_id already in Load Sheet: " . $existing['loadsheet_no']);
                }
            }
        }
        
        // Generate load sheet number
        $loadsheet_no = generateLoadSheetNumber($conn);
        
        // Normalize distributor_id (0 => NULL to satisfy FK)
        if (empty($distributor_id)) { $distributor_id = null; }

        // Create load sheet
        $insert_query = "INSERT INTO load_sheets 
                         (loadsheet_no, delivery_date, route, vehicle_number, distributor_id, 
                          created_by, type, status, notes, approved_at) 
                         VALUES (?, ?, ?, ?, ?, ?, 'Manual', 'Generated', ?, NOW())";
        $stmt = mysqli_prepare($conn, $insert_query);
        mysqli_stmt_bind_param($stmt, "ssssiis", 
            $loadsheet_no, $delivery_date, $route, $vehicle_number, $distributor_id, $created_by, $notes);
        mysqli_stmt_execute($stmt);
        $loadsheet_id = mysqli_insert_id($conn);
        
        // Add orders if provided
        if (!empty($orders)) {
            $items_to_add = [];
            
            foreach ($orders as $order_id) {
                // Add order link
                $order_link_query = "INSERT INTO loadsheet_orders (loadsheet_id, order_id) VALUES (?, ?)";
                $order_stmt = mysqli_prepare($conn, $order_link_query);
                mysqli_stmt_bind_param($order_stmt, "ii", $loadsheet_id, $order_id);
                mysqli_stmt_execute($order_stmt);
                
                // Get order items
                $items_query = "SELECT oi.product_id, SUM(oi.quantity) as total_quantity
                                FROM order_items oi
                                WHERE oi.order_id = ?
                                GROUP BY oi.product_id";
                $items_stmt = mysqli_prepare($conn, $items_query);
                mysqli_stmt_bind_param($items_stmt, "i", $order_id);
                mysqli_stmt_execute($items_stmt);
                $items_result = mysqli_stmt_get_result($items_stmt);
                
                while ($item = mysqli_fetch_assoc($items_result)) {
                    $product_id = $item['product_id'];
                    if (!isset($items_to_add[$product_id])) {
                        $items_to_add[$product_id] = 0;
                    }
                    $items_to_add[$product_id] += intval($item['total_quantity']);
                }
                mysqli_stmt_close($items_stmt);
            }
            
            // Add order items
            foreach ($items_to_add as $product_id => $quantity) {
                $item_query = "INSERT INTO loadsheet_items 
                               (loadsheet_id, product_id, quantity, is_custom) 
                               VALUES (?, ?, ?, FALSE)";
                $item_stmt = mysqli_prepare($conn, $item_query);
                mysqli_stmt_bind_param($item_stmt, "iid", $loadsheet_id, $product_id, $quantity);
                mysqli_stmt_execute($item_stmt);
                mysqli_stmt_close($item_stmt);
            }
        }
        
        // Add custom items
        foreach ($custom_items as $custom_item) {
            $item_query = "INSERT INTO loadsheet_items 
                           (loadsheet_id, product_id, custom_item_name, quantity, unit, reason, is_custom) 
                           VALUES (?, NULL, ?, ?, ?, ?, TRUE)";
            $item_stmt = mysqli_prepare($conn, $item_query);
            $item_name = $custom_item['name'];
            $quantity = floatval($custom_item['quantity']);
            $unit = $custom_item['unit'] ?? 'pcs';
            $reason = $custom_item['reason'] ?? '';
            mysqli_stmt_bind_param($item_stmt, "isdss", $loadsheet_id, $item_name, $quantity, $unit, $reason);
            mysqli_stmt_execute($item_stmt);
            mysqli_stmt_close($item_stmt);
        }
        
        mysqli_commit($conn);
        
        return [
            'success' => true,
            'loadsheet_id' => $loadsheet_id,
            'loadsheet_no' => $loadsheet_no
        ];
        
    } catch (Exception $e) {
        mysqli_rollback($conn);
        return [
            'success' => false,
            'error' => $e->getMessage()
        ];
    }
}

/**
 * Finalize load sheet - deduct stock and mark as finalized
 */
function finalizeLoadSheet($conn, $loadsheet_id, $finalized_by) {
    mysqli_begin_transaction($conn);
    
    try {
        // Get load sheet items (only non-custom items need stock check)
        $query = "SELECT lsi.*, p.name as product_name, p.stock_quantity as available_stock
                  FROM loadsheet_items lsi
                  LEFT JOIN products p ON lsi.product_id = p.id
                  WHERE lsi.loadsheet_id = ? AND lsi.is_custom = FALSE";
        $stmt = mysqli_prepare($conn, $query);
        mysqli_stmt_bind_param($stmt, "i", $loadsheet_id);
        mysqli_stmt_execute($stmt);
        $items_result = mysqli_stmt_get_result($stmt);
        
        // Check stock availability
        $shortages = [];
        while ($item = mysqli_fetch_assoc($items_result)) {
            $required = floatval($item['quantity']);
            $available = floatval($item['available_stock']);
            
            if ($available < $required) {
                $shortage = $required - $available;
                $shortages[] = $item['product_name'] . " - Shortage: " . $shortage;
            }
        }
        
        if (!empty($shortages)) {
            throw new Exception("Insufficient stock: " . implode(", ", $shortages));
        }
        
        // Deduct stock
        mysqli_data_seek($items_result, 0);
        while ($item = mysqli_fetch_assoc($items_result)) {
            $deduct_query = "UPDATE products SET stock_quantity = stock_quantity - ? WHERE id = ?";
            $deduct_stmt = mysqli_prepare($conn, $deduct_query);
            $quantity = floatval($item['quantity']);
            mysqli_stmt_bind_param($deduct_stmt, "di", $quantity, $item['product_id']);
            mysqli_stmt_execute($deduct_stmt);
            
            // Log stock movement
            $movement_query = "INSERT INTO stock_movements 
                               (product_id, movement_type, quantity, reference_id, reference_type, created_by) 
                               VALUES (?, 'sale', ?, ?, 'load_sheet', ?)";
            $movement_stmt = mysqli_prepare($conn, $movement_query);
            $negative_quantity = -$quantity;
            mysqli_stmt_bind_param($movement_stmt, "idii", 
                $item['product_id'], $negative_quantity, $loadsheet_id, $finalized_by);
            mysqli_stmt_execute($movement_stmt);
            
            mysqli_stmt_close($deduct_stmt);
            mysqli_stmt_close($movement_stmt);
        }
        
        // Update load sheet status
        $update_query = "UPDATE load_sheets SET status = 'Finalized', finalized_at = NOW() WHERE id = ?";
        $update_stmt = mysqli_prepare($conn, $update_query);
        mysqli_stmt_bind_param($update_stmt, "i", $loadsheet_id);
        mysqli_stmt_execute($update_stmt);
        mysqli_stmt_close($update_stmt);
        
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
 * Get pending orders not in any active load sheet
 */
function getPendingOrdersForLoadSheet($conn, $date = null) {
    if (!$date) {
        $date = date('Y-m-d');
    }
    
    $query = "SELECT o.*, 
              (SELECT COUNT(*) FROM loadsheet_orders lo 
               INNER JOIN load_sheets ls ON lo.loadsheet_id = ls.id 
               WHERE lo.order_id = o.id 
               AND ls.status NOT IN ('Delivered', 'Cancelled')) as in_active_loadsheet
              FROM orders o
              WHERE o.status = 'pending'
              HAVING in_active_loadsheet = 0
              ORDER BY o.created_at DESC";
    
    $result = mysqli_query($conn, $query);
    $orders = [];
    
    while ($row = mysqli_fetch_assoc($result)) {
        // Get order items
        $items_query = "SELECT oi.*, p.name as product_name, p.sku 
                        FROM order_items oi
                        LEFT JOIN products p ON oi.product_id = p.id
                        WHERE oi.order_id = ?";
        $items_stmt = mysqli_prepare($conn, $items_query);
        mysqli_stmt_bind_param($items_stmt, "i", $row['id']);
        mysqli_stmt_execute($items_stmt);
        $items_result = mysqli_stmt_get_result($items_stmt);
        
        $items = [];
        while ($item = mysqli_fetch_assoc($items_result)) {
            $items[] = $item;
        }
        $row['items'] = $items;
        $orders[] = $row;
        mysqli_stmt_close($items_stmt);
    }
    
    return $orders;
}

/**
 * Get pending bills (confirmed bills without load sheets)
 */
function getPendingBillsForLoadSheet($conn, $date = null) {
    if (!$date) {
        $date = date('Y-m-d');
    }
    
    // Get confirmed bills that don't have load sheets yet
    // Also check if bill doesn't have load sheet via loadsheet_orders table
    $query = "SELECT o.*
              FROM orders o
              LEFT JOIN load_sheets ls ON ls.order_id = o.id
              LEFT JOIN loadsheet_orders lo ON lo.order_id = o.id
              LEFT JOIN load_sheets ls2 ON lo.loadsheet_id = ls2.id AND ls2.status NOT IN ('Delivered', 'Cancelled')
              WHERE (o.confirmed = TRUE OR o.confirmed = 1) 
              AND o.status = 'pending'
              AND ls.id IS NULL
              AND ls2.id IS NULL
              ORDER BY o.confirmed_at DESC, o.created_at DESC";
    
    $result = mysqli_query($conn, $query);
    $bills = [];
    
    while ($row = mysqli_fetch_assoc($result)) {
        // Get order items
        $items_query = "SELECT oi.*, p.name as product_name, p.sku 
                        FROM order_items oi
                        LEFT JOIN products p ON oi.product_id = p.id
                        WHERE oi.order_id = ?";
        $items_stmt = mysqli_prepare($conn, $items_query);
        mysqli_stmt_bind_param($items_stmt, "i", $row['id']);
        mysqli_stmt_execute($items_stmt);
        $items_result = mysqli_stmt_get_result($items_stmt);
        
        $items = [];
        while ($item = mysqli_fetch_assoc($items_result)) {
            $items[] = $item;
        }
        $row['items'] = $items;
        $bills[] = $row;
        mysqli_stmt_close($items_stmt);
    }
    
    return $bills;
}

/**
 * Auto-generate load sheet from selected bills
 */
function autoGenerateLoadSheetFromBills($conn, $bill_ids, $delivery_date, $route, $vehicle_number, $distributor_id, $created_by, $notes = '') {
    mysqli_begin_transaction($conn);
    
    try {
        // Validate bills - check if any bill already has a load sheet
        $invalid_bills = [];
        foreach ($bill_ids as $bill_id) {
            $existing = billHasLoadSheet($conn, $bill_id);
            if ($existing) {
                $invalid_bills[] = "Bill ID $bill_id already has Load Sheet: " . $existing['loadsheet_no'];
            }
        }
        
        if (!empty($invalid_bills)) {
            throw new Exception("Cannot add bills: " . implode(", ", $invalid_bills));
        }
        
        // Generate load sheet number
        $loadsheet_no = generateLoadSheetNumber($conn);
        
        if (empty($distributor_id)) { $distributor_id = null; }
        // Create load sheet (without order_id since multiple bills will be grouped)
        $insert_query = "INSERT INTO load_sheets 
                         (loadsheet_no, delivery_date, route, vehicle_number, distributor_id, 
                          created_by, type, status, notes, approved_at) 
                         VALUES (?, ?, ?, ?, ?, ?, 'Auto', 'Generated', ?, NOW())";
        $stmt = mysqli_prepare($conn, $insert_query);
        mysqli_stmt_bind_param($stmt, "ssssiis", 
            $loadsheet_no, $delivery_date, $route, $vehicle_number, $distributor_id, $created_by, $notes);
        mysqli_stmt_execute($stmt);
        $loadsheet_id = mysqli_insert_id($conn);
        
        // Add bills to load sheet and aggregate items
        $items_to_add = []; // Will store aggregated items
        
        foreach ($bill_ids as $bill_id) {
            // Add bill link to loadsheet_orders
            $bill_link_query = "INSERT INTO loadsheet_orders (loadsheet_id, order_id) VALUES (?, ?)";
            $bill_stmt = mysqli_prepare($conn, $bill_link_query);
            mysqli_stmt_bind_param($bill_stmt, "ii", $loadsheet_id, $bill_id);
            mysqli_stmt_execute($bill_stmt);
            
            // Get bill items and aggregate
            $items_query = "SELECT oi.product_id, SUM(oi.quantity) as total_quantity, p.name as product_name, p.sku
                            FROM order_items oi
                            INNER JOIN products p ON oi.product_id = p.id
                            WHERE oi.order_id = ?
                            GROUP BY oi.product_id";
            $items_stmt = mysqli_prepare($conn, $items_query);
            mysqli_stmt_bind_param($items_stmt, "i", $bill_id);
            mysqli_stmt_execute($items_stmt);
            $items_result = mysqli_stmt_get_result($items_stmt);
            
            while ($item = mysqli_fetch_assoc($items_result)) {
                $product_id = $item['product_id'];
                if (!isset($items_to_add[$product_id])) {
                    $items_to_add[$product_id] = [
                        'quantity' => 0,
                        'product_name' => $item['product_name'],
                        'sku' => $item['sku']
                    ];
                }
                $items_to_add[$product_id]['quantity'] += intval($item['total_quantity']);
            }
            mysqli_stmt_close($items_stmt);
            mysqli_stmt_close($bill_stmt);
        }
        
        // Add aggregated items to load sheet
        foreach ($items_to_add as $product_id => $item_data) {
            $item_query = "INSERT INTO loadsheet_items 
                           (loadsheet_id, product_id, quantity, is_custom) 
                           VALUES (?, ?, ?, FALSE)";
            $item_stmt = mysqli_prepare($conn, $item_query);
            $quantity = $item_data['quantity'];
            mysqli_stmt_bind_param($item_stmt, "iid", $loadsheet_id, $product_id, $quantity);
            mysqli_stmt_execute($item_stmt);
            mysqli_stmt_close($item_stmt);
        }
        
        mysqli_commit($conn);
        
        return [
            'success' => true,
            'loadsheet_id' => $loadsheet_id,
            'loadsheet_no' => $loadsheet_no
        ];
        
    } catch (Exception $e) {
        mysqli_rollback($conn);
        return [
            'success' => false,
            'error' => $e->getMessage()
        ];
    }
}

/**
 * Get load sheet details
 */
function getLoadSheetDetails($conn, $loadsheet_id) {
    $query = "SELECT ls.*, u.full_name as distributor_name, creator.full_name as creator_name
              FROM load_sheets ls
              LEFT JOIN users u ON ls.distributor_id = u.id
              LEFT JOIN users creator ON ls.created_by = creator.id
              WHERE ls.id = ?";
    $stmt = mysqli_prepare($conn, $query);
    mysqli_stmt_bind_param($stmt, "i", $loadsheet_id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    
    return mysqli_fetch_assoc($result);
}

/**
 * Get bills available to add to a loadsheet (not already in any loadsheet)
 */
function getAvailableBillsForLoadSheet($conn, $delivery_date) {
    $query = "SELECT o.id, o.order_number, o.customer_name, o.customer_address, o.total_amount,
                     COUNT(oi.id) as item_count, GROUP_CONCAT(p.name SEPARATOR ', ') as product_names
              FROM orders o
              INNER JOIN order_items oi ON o.id = oi.order_id
              INNER JOIN products p ON oi.product_id = p.id
              WHERE o.confirmed = TRUE 
              AND o.status = 'pending'
              AND DATE(o.confirmed_at) = ?
              AND o.id NOT IN (
                SELECT lo.order_id FROM loadsheet_orders lo
                INNER JOIN load_sheets ls ON lo.loadsheet_id = ls.id
                WHERE ls.status NOT IN ('Delivered', 'Cancelled')
              )
              AND o.id NOT IN (
                SELECT order_id FROM load_sheets WHERE order_id IS NOT NULL
                AND status NOT IN ('Delivered', 'Cancelled')
              )
              GROUP BY o.id
              ORDER BY o.created_at DESC";
    
    $stmt = mysqli_prepare($conn, $query);
    mysqli_stmt_bind_param($stmt, "s", $delivery_date);
    mysqli_stmt_execute($stmt);
    return mysqli_stmt_get_result($stmt);
}

/**
 * Add bills to existing loadsheet with quantity aggregation
 */
function addBillsToExistingLoadSheet($conn, $loadsheet_id, $bill_ids) {
    mysqli_begin_transaction($conn);
    
    try {
        // Validate loadsheet exists
        $ls_query = "SELECT id FROM load_sheets WHERE id = ?";
        $ls_stmt = mysqli_prepare($conn, $ls_query);
        mysqli_stmt_bind_param($ls_stmt, "i", $loadsheet_id);
        mysqli_stmt_execute($ls_stmt);
        $ls_result = mysqli_stmt_get_result($ls_stmt);
        
        if (mysqli_num_rows($ls_result) === 0) {
            throw new Exception("Load sheet not found");
        }
        mysqli_stmt_close($ls_stmt);
        
        // Process each bill
        foreach ($bill_ids as $bill_id) {
            $bill_id = intval($bill_id);
            
            // Check if bill already in this loadsheet
            $check_query = "SELECT id FROM loadsheet_orders 
                           WHERE loadsheet_id = ? AND order_id = ?";
            $check_stmt = mysqli_prepare($conn, $check_query);
            mysqli_stmt_bind_param($check_stmt, "ii", $loadsheet_id, $bill_id);
            mysqli_stmt_execute($check_stmt);
            $check_result = mysqli_stmt_get_result($check_stmt);
            
            if (mysqli_num_rows($check_result) > 0) {
                mysqli_stmt_close($check_stmt);
                continue; // Skip if already in loadsheet
            }
            mysqli_stmt_close($check_stmt);
            
            // Add bill link to loadsheet
            $bill_link_query = "INSERT INTO loadsheet_orders (loadsheet_id, order_id) 
                               VALUES (?, ?)";
            $bill_stmt = mysqli_prepare($conn, $bill_link_query);
            mysqli_stmt_bind_param($bill_stmt, "ii", $loadsheet_id, $bill_id);
            
            if (!mysqli_stmt_execute($bill_stmt)) {
                throw new Exception("Failed to link bill to loadsheet: " . mysqli_error($conn));
            }
            mysqli_stmt_close($bill_stmt);
            
            // Get bill items and aggregate into loadsheet
            $items_query = "SELECT oi.product_id, SUM(oi.quantity) as total_quantity, p.name as product_name, p.sku
                           FROM order_items oi
                           INNER JOIN products p ON oi.product_id = p.id
                           WHERE oi.order_id = ?
                           GROUP BY oi.product_id";
            $items_stmt = mysqli_prepare($conn, $items_query);
            mysqli_stmt_bind_param($items_stmt, "i", $bill_id);
            mysqli_stmt_execute($items_stmt);
            $items_result = mysqli_stmt_get_result($items_stmt);
            
            while ($item = mysqli_fetch_assoc($items_result)) {
                $product_id = intval($item['product_id']);
                $add_quantity = floatval($item['total_quantity']);
                
                // Check if product already in loadsheet
                $exist_query = "SELECT id, quantity FROM loadsheet_items 
                               WHERE loadsheet_id = ? AND product_id = ? AND is_custom = FALSE";
                $exist_stmt = mysqli_prepare($conn, $exist_query);
                mysqli_stmt_bind_param($exist_stmt, "ii", $loadsheet_id, $product_id);
                mysqli_stmt_execute($exist_stmt);
                $exist_result = mysqli_stmt_get_result($exist_stmt);
                
                if (mysqli_num_rows($exist_result) > 0) {
                    // Update existing item - add to quantity
                    $exist_row = mysqli_fetch_assoc($exist_result);
                    $item_id = intval($exist_row['id']);
                    $new_quantity = floatval($exist_row['quantity']) + $add_quantity;
                    
                    $update_query = "UPDATE loadsheet_items 
                                    SET quantity = ? 
                                    WHERE id = ?";
                    $update_stmt = mysqli_prepare($conn, $update_query);
                    mysqli_stmt_bind_param($update_stmt, "di", $new_quantity, $item_id);
                    
                    if (!mysqli_stmt_execute($update_stmt)) {
                        throw new Exception("Failed to update loadsheet item: " . mysqli_error($conn));
                    }
                    mysqli_stmt_close($update_stmt);
                } else {
                    // Insert new item to loadsheet
                    $insert_query = "INSERT INTO loadsheet_items 
                                    (loadsheet_id, product_id, quantity, is_custom) 
                                    VALUES (?, ?, ?, FALSE)";
                    $insert_stmt = mysqli_prepare($conn, $insert_query);
                    mysqli_stmt_bind_param($insert_stmt, "iid", $loadsheet_id, $product_id, $add_quantity);
                    
                    if (!mysqli_stmt_execute($insert_stmt)) {
                        throw new Exception("Failed to add item to loadsheet: " . mysqli_error($conn));
                    }
                    mysqli_stmt_close($insert_stmt);
                }
                
                mysqli_stmt_close($exist_stmt);
            }
            mysqli_stmt_close($items_stmt);
        }
        
        // Update loadsheet updated_at timestamp
        $update_ls = "UPDATE load_sheets SET updated_at = NOW() WHERE id = ?";
        $update_stmt = mysqli_prepare($conn, $update_ls);
        mysqli_stmt_bind_param($update_stmt, "i", $loadsheet_id);
        mysqli_stmt_execute($update_stmt);
        mysqli_stmt_close($update_stmt);
        
        mysqli_commit($conn);
        
        return [
            'success' => true,
            'message' => 'Bills added to load sheet successfully!'
        ];
        
    } catch (Exception $e) {
        mysqli_rollback($conn);
        return [
            'success' => false,
            'error' => $e->getMessage()
        ];
    }
}

/**
 * Delete loadsheet and restore all linked bills to available status
 */
function deleteLoadSheetAndRestoreBills($conn, $loadsheet_id) {
    mysqli_begin_transaction($conn);
    
    try {
        // Get all bills linked to this loadsheet
        $bills_query = "SELECT order_id FROM loadsheet_orders WHERE loadsheet_id = ?";
        $bills_stmt = mysqli_prepare($conn, $bills_query);
        mysqli_stmt_bind_param($bills_stmt, "i", $loadsheet_id);
        mysqli_stmt_execute($bills_stmt);
        $bills_result = mysqli_stmt_get_result($bills_stmt);
        
        $bill_ids = [];
        while ($row = mysqli_fetch_assoc($bills_result)) {
            if (!empty($row['order_id'])) {
                $bill_ids[] = intval($row['order_id']);
            }
        }
        mysqli_stmt_close($bills_stmt);
        
        // Delete loadsheet items
        $delete_items = "DELETE FROM loadsheet_items WHERE loadsheet_id = ?";
        $items_stmt = mysqli_prepare($conn, $delete_items);
        mysqli_stmt_bind_param($items_stmt, "i", $loadsheet_id);
        mysqli_stmt_execute($items_stmt);
        mysqli_stmt_close($items_stmt);
        
        // Delete loadsheet orders links
        $delete_orders = "DELETE FROM loadsheet_orders WHERE loadsheet_id = ?";
        $orders_stmt = mysqli_prepare($conn, $delete_orders);
        mysqli_stmt_bind_param($orders_stmt, "i", $loadsheet_id);
        mysqli_stmt_execute($orders_stmt);
        mysqli_stmt_close($orders_stmt);
        
        // Delete loadsheet
        $delete_ls = "DELETE FROM load_sheets WHERE id = ?";
        $ls_stmt = mysqli_prepare($conn, $delete_ls);
        mysqli_stmt_bind_param($ls_stmt, "i", $loadsheet_id);
        
        if (!mysqli_stmt_execute($ls_stmt)) {
            throw new Exception("Failed to delete load sheet: " . mysqli_error($conn));
        }
        mysqli_stmt_close($ls_stmt);
        
        // Restore bills to confirmed status (if needed)
        if (!empty($bill_ids)) {
            $restore_query = "UPDATE orders SET status = 'pending' WHERE id = ? AND status IN ('pending', 'confirmed')";
            $restore_stmt = mysqli_prepare($conn, $restore_query);
            
            foreach ($bill_ids as $bill_id) {
                mysqli_stmt_bind_param($restore_stmt, "i", $bill_id);
                mysqli_stmt_execute($restore_stmt);
            }
            mysqli_stmt_close($restore_stmt);
        }
        
        mysqli_commit($conn);
        
        return [
            'success' => true,
            'message' => 'Load sheet deleted and bills restored successfully!',
            'restored_bills' => count($bill_ids)
        ];
        
    } catch (Exception $e) {
        mysqli_rollback($conn);
        return [
            'success' => false,
            'error' => $e->getMessage()
        ];
    }
}



