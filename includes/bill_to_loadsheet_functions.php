<?php
/**
 * Bill to Load Sheet Auto-Generation Functions
 * Fully automated flow: Bill Creation → Load Sheet Generation → Inventory Update
 * 
 * All operations are transactional for data consistency
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/loadsheet_manager_functions.php';

/**
 * Create Bill (Order) with automatic load sheet generation and inventory update
 * This is the main function that handles the complete automated flow
 * 
 * @param mysqli $conn Database connection
 * @param array $bill_data Bill details (customer info, items, etc.)
 * @param string $delivery_date Delivery date
 * @param string $route Delivery route/area
 * @param int $created_by User ID who created the bill
 * @return array Result with success status and data/error
 */
function createBillWithAutoLoadSheet($conn, $bill_data, $delivery_date, $route = '', $created_by, $auto_create_loadsheet = false) {
    mysqli_begin_transaction($conn);
    
    try {
        // Step 1: Validate stock availability BEFORE creating bill
        $stock_validation = validateStockAvailability($conn, $bill_data['items']);
        
        if (!$stock_validation['success']) {
            throw new Exception("Stock validation failed: " . $stock_validation['error']);
        }
        
        // Step 2: Generate bill number
        $bill_number = generateBillNumber($conn);
        
        // Step 3: Create Bill (Order) with confirmed status
        // Extract values to variables (required for bind_param by reference)
        $customer_name = $bill_data['customer_name'];
        $customer_phone = $bill_data['customer_phone'] ?? '';
        $customer_address = $bill_data['customer_address'] ?? '';
        $employee_name = $bill_data['employee_name'] ?? '';
        $bill_description = $bill_data['bill_description'] ?? '';
        $total_amount = $bill_data['total_amount'];

        // Detect if `employee_name` column exists in `orders` table and include it if present
        $include_employee_col = false;
        $chk_emp = mysqli_query($conn, "SHOW COLUMNS FROM orders LIKE 'employee_name'");
        if ($chk_emp && mysqli_num_rows($chk_emp) > 0) $include_employee_col = true;

        // Detect if `bill_description` column exists in `orders` table and include it if present
        $include_desc_col = false;
        $chk_desc = mysqli_query($conn, "SHOW COLUMNS FROM orders LIKE 'bill_description'");
        if ($chk_desc && mysqli_num_rows($chk_desc) > 0) $include_desc_col = true;

        $order_cols = ['order_number', 'customer_name', 'customer_phone', 'customer_address'];
        $order_vals = ['?', '?', '?', '?'];
        $order_types = 'ssss';
        $order_params = [
            &$bill_number,
            &$customer_name,
            &$customer_phone,
            &$customer_address
        ];

        if ($include_employee_col) {
            $order_cols[] = 'employee_name';
            $order_vals[] = '?';
            $order_types .= 's';
            $order_params[] = &$employee_name;
        }

        if ($include_desc_col) {
            $order_cols[] = 'bill_description';
            $order_vals[] = '?';
            $order_types .= 's';
            $order_params[] = &$bill_description;
        }

        $order_cols[] = 'total_amount';
        $order_vals[] = '?';
        $order_types .= 'd';
        $order_params[] = &$total_amount;

        $order_cols[] = 'status';
        $order_vals[] = "'pending'";
        $order_cols[] = 'confirmed';
        $order_vals[] = 'TRUE';
        $order_cols[] = 'confirmed_at';
        $order_vals[] = 'NOW()';
        $order_cols[] = 'created_by';
        $order_vals[] = '?';
        $order_types .= 'i';
        $order_params[] = &$created_by;

        $order_query = "INSERT INTO orders (" . implode(", ", $order_cols) . ") VALUES (" . implode(", ", $order_vals) . ")";
        $stmt = mysqli_prepare($conn, $order_query);

        $order_bind = [];
        $order_bind[] = &$order_types;
        foreach ($order_params as $k => $v) {
            $order_bind[] = &$order_params[$k];
        }
        call_user_func_array([$stmt, 'bind_param'], $order_bind);
        
        if (!mysqli_stmt_execute($stmt)) {
            throw new Exception("Failed to create bill: " . mysqli_error($conn));
        }
        
        $order_id = mysqli_insert_id($conn);
        mysqli_stmt_close($stmt);
        
        // Step 4: Insert order items (with discount support)
        foreach ($bill_data['items'] as $item) {
            // Use provided subtotal if available (already includes discount), otherwise calculate
            $subtotal = isset($item['subtotal']) ? $item['subtotal'] : ($item['quantity'] * $item['unit_price']);
            $discount = isset($item['discount']) ? $item['discount'] : 0;
            $discount_amount = isset($item['discount_amount']) ? $item['discount_amount'] : 0;
            $gross_amount = isset($item['gross_amount']) ? $item['gross_amount'] : ($item['quantity'] * $item['unit_price']);
            
            // Check if discount column exists in order_items
            $check_column = "SHOW COLUMNS FROM order_items LIKE 'discount'";
            $column_result = mysqli_query($conn, $check_column);
            $has_discount = mysqli_num_rows($column_result) > 0;
            
                // support optional scheme_quantity column
                $scheme_qty = floatval($item['scheme'] ?? $item['scheme_qty'] ?? 0);
                $batch_number = sanitizeInput($item['batch_number'] ?? '');  // Get batch number from item
                $check_scheme_col = "SHOW COLUMNS FROM order_items LIKE 'scheme_quantity'";
                $scheme_col_res = mysqli_query($conn, $check_scheme_col);
                $has_scheme_col = mysqli_num_rows($scheme_col_res) > 0;

                if ($has_discount) {
                    if ($has_scheme_col) {
                        $item_query = "INSERT INTO order_items 
                                      (order_id, product_id, quantity, batch_number, unit_price, discount, subtotal, scheme_quantity) 
                                      VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
                        $item_stmt = mysqli_prepare($conn, $item_query);
                        mysqli_stmt_bind_param($item_stmt, "iidsdddi", 
                            $order_id, 
                            $item['product_id'], 
                            $item['quantity'],
                            $batch_number,
                            $item['unit_price'], 
                            $discount,
                            $subtotal,
                            $scheme_qty
                        );
                    } else {
                        $item_query = "INSERT INTO order_items 
                                      (order_id, product_id, quantity, batch_number, unit_price, discount, subtotal) 
                                      VALUES (?, ?, ?, ?, ?, ?, ?)";
                        $item_stmt = mysqli_prepare($conn, $item_query);
                        mysqli_stmt_bind_param($item_stmt, "iidsddd", 
                            $order_id, 
                            $item['product_id'], 
                            $item['quantity'],
                            $batch_number,
                            $item['unit_price'], 
                            $discount,
                            $subtotal
                        );
                    }
                } else {
                    if ($has_scheme_col) {
                        $item_query = "INSERT INTO order_items 
                                      (order_id, product_id, quantity, batch_number, unit_price, subtotal, scheme_quantity) 
                                      VALUES (?, ?, ?, ?, ?, ?, ?)";
                        $item_stmt = mysqli_prepare($conn, $item_query);
                        mysqli_stmt_bind_param($item_stmt, "iidsddi", 
                            $order_id, 
                            $item['product_id'], 
                            $item['quantity'],
                            $batch_number,
                            $item['unit_price'], 
                            $subtotal,
                            $scheme_qty
                        );
                    } else {
                        $item_query = "INSERT INTO order_items 
                                      (order_id, product_id, quantity, batch_number, unit_price, subtotal) 
                                      VALUES (?, ?, ?, ?, ?, ?)";
                        $item_stmt = mysqli_prepare($conn, $item_query);
                        mysqli_stmt_bind_param($item_stmt, "iidsdd", 
                            $order_id, 
                            $item['product_id'], 
                            $item['quantity'],
                            $batch_number,
                            $item['unit_price'], 
                            $subtotal
                        );
                    }
                }
            
            if (!mysqli_stmt_execute($item_stmt)) {
                throw new Exception("Failed to insert order item: " . mysqli_error($conn));
            }
            mysqli_stmt_close($item_stmt);
        }
        
        // Step 5: Update Inventory (Deduct stock) and Update Batch quantities
        foreach ($bill_data['items'] as $item) {
            $scheme_qty = floatval($item['scheme'] ?? $item['scheme_qty'] ?? 0);
            $deduct_qty = floatval($item['quantity']) + $scheme_qty;
            $user_selected_batch = sanitizeInput($item['batch_number'] ?? '');  // Check if user selected a batch

            $update_stock_query = "UPDATE products 
                                  SET stock_quantity = stock_quantity - ? 
                                  WHERE id = ?";
            $update_stmt = mysqli_prepare($conn, $update_stock_query);
            mysqli_stmt_bind_param($update_stmt, "di", $deduct_qty, $item['product_id']);
            
            if (!mysqli_stmt_execute($update_stmt)) {
                throw new Exception("Failed to update inventory: " . mysqli_error($conn));
            }

            // Update batch quantities
            // If user selected a specific batch, deduct from that batch first
            // Otherwise, use FIFO (First In First Out)
            $remaining_qty = $deduct_qty;
            
            if (!empty($user_selected_batch)) {
                // User selected a specific batch - deduct from that batch first
                $batch_query = "SELECT id, quantity_available FROM product_batches 
                               WHERE product_id = ? AND batch_number = ? AND status = 'active'
                               LIMIT 1";
                $batch_stmt = mysqli_prepare($conn, $batch_query);
                mysqli_stmt_bind_param($batch_stmt, "is", $item['product_id'], $user_selected_batch);
                mysqli_stmt_execute($batch_stmt);
                $batch_result = mysqli_stmt_get_result($batch_stmt);
                
                if ($batch = mysqli_fetch_assoc($batch_result)) {
                    $batch_id = intval($batch['id']);
                    $available = floatval($batch['quantity_available']);
                    $to_deduct = min($remaining_qty, $available);
                    $to_deduct_int = intval($to_deduct);
                    
                    // Update batch quantity
                    $update_batch = "UPDATE product_batches SET quantity_available = quantity_available - ? WHERE id = ?";
                    $ub_stmt = mysqli_prepare($conn, $update_batch);
                    mysqli_stmt_bind_param($ub_stmt, "ii", $to_deduct_int, $batch_id);
                    mysqli_stmt_execute($ub_stmt);
                    mysqli_stmt_close($ub_stmt);
                    
                    // Log batch usage
                    $usage_query = "INSERT INTO batch_usage (batch_id, quantity_used, bill_id, used_at) VALUES (?, ?, ?, NOW())";
                    $usage_stmt = mysqli_prepare($conn, $usage_query);
                    mysqli_stmt_bind_param($usage_stmt, "iii", $batch_id, $to_deduct_int, $order_id);
                    mysqli_stmt_execute($usage_stmt);
                    mysqli_stmt_close($usage_stmt);
                    
                    $remaining_qty -= $to_deduct;
                }
                mysqli_stmt_close($batch_stmt);
            }
            
            // If remaining quantity after selected batch (or if no batch selected), use FIFO for the rest
            if ($remaining_qty > 0) {
                $batch_query = "SELECT id, quantity_available FROM product_batches 
                               WHERE product_id = ? AND status = 'active' AND quantity_available > 0 
                               ORDER BY arrival_date ASC, id ASC";
                $batch_stmt = mysqli_prepare($conn, $batch_query);
                mysqli_stmt_bind_param($batch_stmt, "i", $item['product_id']);
                mysqli_stmt_execute($batch_stmt);
                $batch_result = mysqli_stmt_get_result($batch_stmt);
                
                while ($batch = mysqli_fetch_assoc($batch_result)) {
                    if ($remaining_qty <= 0) break;
                    
                    // Skip the user-selected batch if we're doing FIFO (already processed above)
                    if (!empty($user_selected_batch)) {
                        $batch_num_q = "SELECT batch_number FROM product_batches WHERE id = ?";
                        $batch_num_stmt = mysqli_prepare($conn, $batch_num_q);
                        $bid = intval($batch['id']);
                        mysqli_stmt_bind_param($batch_num_stmt, "i", $bid);
                        mysqli_stmt_execute($batch_num_stmt);
                        $batch_num_res = mysqli_stmt_get_result($batch_num_stmt);
                        if ($batch_num = mysqli_fetch_assoc($batch_num_res)) {
                            if ($batch_num['batch_number'] === $user_selected_batch) {
                                mysqli_stmt_close($batch_num_stmt);
                                continue;  // Skip, already processed
                            }
                        }
                        mysqli_stmt_close($batch_num_stmt);
                    }
                    
                    $batch_id = intval($batch['id']);
                    $available = floatval($batch['quantity_available']);
                    $to_deduct = min($remaining_qty, $available);
                    $to_deduct_int = intval($to_deduct);
                    
                    // Update batch quantity
                    $update_batch = "UPDATE product_batches SET quantity_available = quantity_available - ? WHERE id = ?";
                    $ub_stmt = mysqli_prepare($conn, $update_batch);
                    mysqli_stmt_bind_param($ub_stmt, "ii", $to_deduct_int, $batch_id);
                    
                    if (!mysqli_stmt_execute($ub_stmt)) {
                        error_log("Failed to update batch $batch_id: " . mysqli_error($conn));
                    }
                    mysqli_stmt_close($ub_stmt);
                    
                    // Log batch usage
                    $usage_query = "INSERT INTO batch_usage (batch_id, quantity_used, bill_id, used_at) VALUES (?, ?, ?, NOW())";
                    $usage_stmt = mysqli_prepare($conn, $usage_query);
                    mysqli_stmt_bind_param($usage_stmt, "iii", $batch_id, $to_deduct_int, $order_id);
                    
                    if (!mysqli_stmt_execute($usage_stmt)) {
                        error_log("Failed to log batch usage for batch $batch_id: " . mysqli_error($conn));
                    }
                    mysqli_stmt_close($usage_stmt);
                    
                    $remaining_qty -= $to_deduct;
                }
                // Free result set and close statement to avoid resource leaks
                if ($batch_result) {
                    mysqli_free_result($batch_result);
                }
                mysqli_stmt_close($batch_stmt);
            }

            // Log stock movement for sold qty
            $movement_query = "INSERT INTO stock_movements 
                              (product_id, movement_type, quantity, reference_id, reference_type, created_by) 
                              VALUES (?, 'sale', ?, ?, 'bill', ?)";
            $movement_stmt = mysqli_prepare($conn, $movement_query);
            $negative_quantity = -floatval($item['quantity']);
            mysqli_stmt_bind_param($movement_stmt, "idii", 
                $item['product_id'], 
                $negative_quantity, 
                $order_id, 
                $created_by
            );
            mysqli_stmt_execute($movement_stmt);

            // If scheme qty exists, log separate movement (no charge)
            if ($scheme_qty > 0) {
                $scheme_move_q = "INSERT INTO stock_movements 
                                  (product_id, movement_type, quantity, reference_id, reference_type, created_by) 
                                  VALUES (?, 'scheme', ?, ?, 'bill', ?)";
                $sm_stmt = mysqli_prepare($conn, $scheme_move_q);
                $negative_scheme = -$scheme_qty;
                mysqli_stmt_bind_param($sm_stmt, "idii", 
                    $item['product_id'],
                    $negative_scheme,
                    $order_id,
                    $created_by
                );
                mysqli_stmt_execute($sm_stmt);
                mysqli_stmt_close($sm_stmt);
            }

            // Check for low stock and create alert if needed
            checkAndCreateLowStockAlert($conn, $item['product_id']);
            
            mysqli_stmt_close($update_stmt);
            mysqli_stmt_close($movement_stmt);
        }
        
        // Step 5a: Archive bill to bills_archive table (immutable backup)
        $bill_items_json = json_encode($bill_data['items']);
        $created_by_name = '';
        $user_query = "SELECT full_name FROM users WHERE id = ?";
        $user_stmt = mysqli_prepare($conn, $user_query);
        mysqli_stmt_bind_param($user_stmt, "i", $created_by);
        mysqli_stmt_execute($user_stmt);
        $user_result = mysqli_stmt_get_result($user_stmt);
        if ($user_row = mysqli_fetch_assoc($user_result)) {
            $created_by_name = $user_row['full_name'];
        }
        mysqli_stmt_close($user_stmt);
        
        // Archive bill - include optional columns (shop_address, employee_name, payment_mode, trade_offer) if present
        $optional_checks = ['shop_address', 'employee_name', 'payment_mode', 'trade_offer', 'bill_description'];
        $present_optionals = [];
        foreach ($optional_checks as $col) {
            $chk = mysqli_query($conn, "SHOW COLUMNS FROM bills_archive LIKE '" . $col . "'");
            if ($chk && mysqli_num_rows($chk) > 0) $present_optionals[] = $col;
        }

        $gst_pct = $bill_data['gst_percentage'] ?? 0;
        $gst_amt = $bill_data['gst_amount'] ?? 0;
        $tax_amt = $bill_data['tax_amount'] ?? 0;
        $total = $bill_data['total_amount'];
        $subtotal = $bill_data['subtotal_amount'];

        // Build dynamic insert
        $cols = "order_id, order_number, customer_name, customer_phone, customer_address";
        $vals = "?, ?, ?, ?, ?";
        $types = "issss";
        $params = [
            &$order_id,
            &$bill_number,
            &$customer_name,
            &$customer_phone,
            &$customer_address
        ];

        // Add optional columns and their values
        foreach ($present_optionals as $opt) {
            $cols .= ", " . $opt;
            $vals .= ", ?";
            // decide type by column
            if ($opt === 'trade_offer') {
                $types .= "d";
                $val = 0.0;
                if (isset($bill_data[$opt])) $val = floatval($bill_data[$opt]);
            } else {
                $types .= "s";
                $val = '';
                if (isset($bill_data[$opt])) $val = $bill_data[$opt];
                else if ($opt === 'employee_name') $val = $created_by_name;
            }
            ${"opt_" . $opt} = $val;
            $params[] = &${"opt_" . $opt};
        }

        // Append fixed columns
        $cols .= ", subtotal_amount, gst_percentage, gst_amount, tax_amount, total_amount, bill_items, delivery_date, route, created_by, created_by_name, confirmed_at";
        $vals .= ", ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW()";

        // types for appended fixed columns: subtotal,d gst_pct,d gst_amt,d tax_amt,d total,d, bill_items s, delivery_date s, route s, created_by i, created_by_name s
        $types .= "dddddsssis";

        $archive_query = "INSERT INTO bills_archive (" . $cols . ") VALUES (" . $vals . ")";
        $archive_stmt = mysqli_prepare($conn, $archive_query);

        // Prepare bind params array (first element types) - ensure values are passed by reference
        $bind_params = [];
        $bind_params[] = &$types;
        // push params in correct order preserving references
        foreach ($params as $k => $v) {
            $bind_params[] = & $params[$k];
        }
        $bind_params[] = &$subtotal;
        $bind_params[] = &$gst_pct;
        $bind_params[] = &$gst_amt;
        $bind_params[] = &$tax_amt;
        $bind_params[] = &$total;
        $bind_params[] = &$bill_items_json;
        $bind_params[] = &$delivery_date;
        $bind_params[] = &$route;
        $bind_params[] = &$created_by;
        $bind_params[] = &$created_by_name;

        // call bind_param dynamically using call_user_func_array
        call_user_func_array([$archive_stmt, 'bind_param'], $bind_params);
        if (!mysqli_stmt_execute($archive_stmt)) {
            throw new Exception("Failed to archive bill: " . mysqli_error($conn));
        }
        mysqli_stmt_close($archive_stmt);
        
        // Step 6: Generate Load Sheet automatically (only if requested)
        $loadsheet_id = null;
        $loadsheet_no = null;
        
        if ($auto_create_loadsheet) {
            $loadsheet_no = generateLoadSheetNumber($conn);
            
            $loadsheet_query = "INSERT INTO load_sheets 
                               (loadsheet_no, order_id, delivery_date, route, 
                                created_by, type, status, approved_at, finalized_at) 
                               VALUES (?, ?, ?, ?, ?, 'Auto', 'Finalized', NOW(), NOW())";
            $ls_stmt = mysqli_prepare($conn, $loadsheet_query);
            mysqli_stmt_bind_param($ls_stmt, "sissi", 
                $loadsheet_no, 
                $order_id, 
                $delivery_date, 
                $route, 
                $created_by
            );
            
            if (!mysqli_stmt_execute($ls_stmt)) {
                throw new Exception("Failed to create load sheet: " . mysqli_error($conn));
            }
            
            $loadsheet_id = mysqli_insert_id($conn);
            mysqli_stmt_close($ls_stmt);
            
            // Step 7: Add order link to load sheet orders table
            $ls_order_query = "INSERT INTO loadsheet_orders (loadsheet_id, order_id) VALUES (?, ?)";
            $ls_order_stmt = mysqli_prepare($conn, $ls_order_query);
            mysqli_stmt_bind_param($ls_order_stmt, "ii", $loadsheet_id, $order_id);
            mysqli_stmt_execute($ls_order_stmt);
            mysqli_stmt_close($ls_order_stmt);
            
            // Step 8: Add items to load sheet with batch tracking
            foreach ($bill_data['items'] as $item) {
                // Get product details
                $product_query = "SELECT name, sku FROM products WHERE id = ?";
                $prod_stmt = mysqli_prepare($conn, $product_query);
                mysqli_stmt_bind_param($prod_stmt, "i", $item['product_id']);
                mysqli_stmt_execute($prod_stmt);
                $prod_result = mysqli_stmt_get_result($prod_stmt);
                $product = mysqli_fetch_assoc($prod_result);
                
                // Get batches used for this product in this bill (from batch_usage)
                $batch_usage_query = "SELECT DISTINCT b.batch_number, SUM(bu.quantity_used) as qty
                                      FROM batch_usage bu
                                      JOIN product_batches b ON bu.batch_id = b.id
                                      WHERE bu.bill_id = ? AND b.product_id = ?
                                      GROUP BY b.batch_number";
                $batch_stmt = mysqli_prepare($conn, $batch_usage_query);
                mysqli_stmt_bind_param($batch_stmt, "ii", $order_id, $item['product_id']);
                mysqli_stmt_execute($batch_stmt);
                $batch_result = mysqli_stmt_get_result($batch_stmt);
                
                // If batches found, insert one row per batch with its quantity
                if (mysqli_num_rows($batch_result) > 0) {
                    while ($batch_row = mysqli_fetch_assoc($batch_result)) {
                        $batch_no = $batch_row['batch_number'];
                        $batch_qty = floatval($batch_row['qty']);
                        
                        $ls_item_query = "INSERT INTO loadsheet_items 
                                         (loadsheet_id, product_id, quantity, batch_number, is_custom) 
                                         VALUES (?, ?, ?, ?, FALSE)";
                        $ls_item_stmt = mysqli_prepare($conn, $ls_item_query);
                        mysqli_stmt_bind_param($ls_item_stmt, "iids", 
                            $loadsheet_id, 
                            $item['product_id'], 
                            $batch_qty,
                            $batch_no
                        );
                        mysqli_stmt_execute($ls_item_stmt);
                        mysqli_stmt_close($ls_item_stmt);
                    }
                } else {
                    // Fallback: if no batch data, insert single row without batch
                    $ls_item_query = "INSERT INTO loadsheet_items 
                                     (loadsheet_id, product_id, quantity, is_custom) 
                                     VALUES (?, ?, ?, FALSE)";
                    $ls_item_stmt = mysqli_prepare($conn, $ls_item_query);
                    mysqli_stmt_bind_param($ls_item_stmt, "iid", 
                        $loadsheet_id, 
                        $item['product_id'], 
                        $item['quantity']
                    );
                    mysqli_stmt_execute($ls_item_stmt);
                    mysqli_stmt_close($ls_item_stmt);
                }
                mysqli_stmt_close($batch_stmt);
                mysqli_stmt_close($prod_stmt);
            }
        }
        
        // Step 9: Create sales records for the bill
        require_once __DIR__ . '/stock_return_functions.php';
        $sales_result = createSalesRecordsFromBill($conn, $order_id, $created_by);
        if (!$sales_result['success']) {
            throw new Exception("Failed to create sales records: " . $sales_result['error']);
        }
        
        // Step 10: Archive bill with batch details
        require_once __DIR__ . '/bill_archive_functions.php';
        $archive_result = archiveBillWithBatches($conn, $order_id);
        if (!$archive_result['success']) {
            throw new Exception("Failed to archive bill: " . $archive_result['error']);
        }
        
        // All steps successful - commit transaction
        mysqli_commit($conn);
        
        return [
            'success' => true,
            'order_id' => $order_id,
            'bill_number' => $bill_number,
            'loadsheet_id' => $loadsheet_id,
            'loadsheet_no' => $loadsheet_no,
            'message' => 'Bill created, load sheet generated, and inventory updated successfully!'
        ];
        
    } catch (Exception $e) {
        // Rollback everything if any step fails
        mysqli_rollback($conn);
        
        return [
            'success' => false,
            'error' => $e->getMessage()
        ];
    }
}

/**
 * Validate stock availability for all items in bill
 */
function validateStockAvailability($conn, $items) {
    $insufficient_items = [];
    
    foreach ($items as $item) {
        $product_id = $item['product_id'];
        $required_quantity = floatval($item['quantity']);
        $scheme_qty = floatval($item['scheme'] ?? $item['scheme_qty'] ?? 0);
        $required_quantity += $scheme_qty; // include scheme qty in stock requirement
        
        $query = "SELECT stock_quantity, name, low_stock_threshold FROM products WHERE id = ?";
        $stmt = mysqli_prepare($conn, $query);
        mysqli_stmt_bind_param($stmt, "i", $product_id);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        
        if ($product = mysqli_fetch_assoc($result)) {
            $available_stock = floatval($product['stock_quantity']);
            
            if ($available_stock < $required_quantity) {
                $shortage = $required_quantity - $available_stock;
                $insufficient_items[] = [
                    'product' => $product['name'],
                    'required' => $required_quantity,
                    'available' => $available_stock,
                    'shortage' => $shortage
                ];
            }
        } else {
            $insufficient_items[] = [
                'product' => 'Unknown Product ID: ' . $product_id,
                'required' => $required_quantity,
                'available' => 0,
                'shortage' => $required_quantity
            ];
        }
        
        mysqli_stmt_close($stmt);
    }
    
    if (!empty($insufficient_items)) {
        $errors = [];
        foreach ($insufficient_items as $item) {
            $errors[] = $item['product'] . " - Required: " . $item['required'] . 
                       ", Available: " . $item['available'] . ", Shortage: " . $item['shortage'];
        }
        return [
            'success' => false,
            'error' => implode("; ", $errors)
        ];
    }
    
    return ['success' => true];
}

/**
 * Check if stock is low and create alert
 */
function checkAndCreateLowStockAlert($conn, $product_id) {
    $query = "SELECT stock_quantity, low_stock_threshold, name FROM products WHERE id = ?";
    $stmt = mysqli_prepare($conn, $query);
    mysqli_stmt_bind_param($stmt, "i", $product_id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    
    if ($product = mysqli_fetch_assoc($result)) {
        $current_stock = floatval($product['stock_quantity']);
        $threshold = floatval($product['low_stock_threshold']);
        
        // Check if already has unresolved alert
        $alert_check = "SELECT id FROM low_stock_alerts 
                       WHERE product_id = ? AND is_resolved = FALSE";
        $alert_stmt = mysqli_prepare($conn, $alert_check);
        mysqli_stmt_bind_param($alert_stmt, "i", $product_id);
        mysqli_stmt_execute($alert_stmt);
        $alert_result = mysqli_stmt_get_result($alert_stmt);
        
        if ($current_stock <= 0) {
            // Out of stock alert
            if (mysqli_num_rows($alert_result) == 0) {
                $alert_query = "INSERT INTO low_stock_alerts 
                               (product_id, current_stock, threshold, alert_type) 
                               VALUES (?, ?, ?, 'out_of_stock')";
                $alert_insert = mysqli_prepare($conn, $alert_query);
                mysqli_stmt_bind_param($alert_insert, "idd", $product_id, $current_stock, $threshold);
                mysqli_stmt_execute($alert_insert);
                mysqli_stmt_close($alert_insert);
            }
        } elseif ($current_stock <= $threshold) {
            // Low stock alert
            if (mysqli_num_rows($alert_result) == 0) {
                $alert_query = "INSERT INTO low_stock_alerts 
                               (product_id, current_stock, threshold, alert_type) 
                               VALUES (?, ?, ?, 'low_stock')";
                $alert_insert = mysqli_prepare($conn, $alert_query);
                mysqli_stmt_bind_param($alert_insert, "idd", $product_id, $current_stock, $threshold);
                mysqli_stmt_execute($alert_insert);
                mysqli_stmt_close($alert_insert);
            }
        }
        
        mysqli_stmt_close($alert_stmt);
    }
    
    mysqli_stmt_close($stmt);
}

/**
 * Generate unique bill number
 */
function generateBillNumber($conn) {
    $prefix = 'BILL';
    $year = date('Y');
    $month = date('m');
    $day = date('d');
    
    $query = "SELECT order_number FROM orders 
              WHERE order_number LIKE ? 
              ORDER BY id DESC LIMIT 1";
    $pattern = $prefix . $year . $month . $day . '%';
    $stmt = mysqli_prepare($conn, $query);
    mysqli_stmt_bind_param($stmt, "s", $pattern);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    
    if ($row = mysqli_fetch_assoc($result)) {
        $lastNumber = intval(substr($row['order_number'], -4));
        $newNumber = $lastNumber + 1;
    } else {
        $newNumber = 1;
    }
    
    mysqli_stmt_close($stmt);
    
    return $prefix . $year . $month . $day . str_pad($newNumber, 4, '0', STR_PAD_LEFT);
}

/**
 * Check if bill already has a load sheet (prevent duplicates)
 */
function billHasLoadSheet($conn, $order_id) {
    // Check in load_sheets.order_id (legacy single bill loadsheets)
    $query = "SELECT ls.id, ls.loadsheet_no 
              FROM load_sheets ls
              WHERE ls.order_id = ?";
    $stmt = mysqli_prepare($conn, $query);
    mysqli_stmt_bind_param($stmt, "i", $order_id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    
    if (mysqli_num_rows($result) > 0) {
        $row = mysqli_fetch_assoc($result);
        mysqli_stmt_close($stmt);
        return $row;
    }
    mysqli_stmt_close($stmt);
    
    // Also check in loadsheet_orders (new multi-bill loadsheets)
    $query2 = "SELECT ls.id, ls.loadsheet_no 
               FROM load_sheets ls
               INNER JOIN loadsheet_orders lo ON ls.id = lo.loadsheet_id
               WHERE lo.order_id = ?";
    $stmt2 = mysqli_prepare($conn, $query2);
    mysqli_stmt_bind_param($stmt2, "i", $order_id);
    mysqli_stmt_execute($stmt2);
    $result2 = mysqli_stmt_get_result($stmt2);
    
    if (mysqli_num_rows($result2) > 0) {
        $row = mysqli_fetch_assoc($result2);
        mysqli_stmt_close($stmt2);
        return $row;
    }
    
    mysqli_stmt_close($stmt2);
    return false;
}

/**
 * Get load sheet details by bill/order ID
 */
function getLoadSheetByBillId($conn, $order_id) {
    $query = "SELECT ls.*, o.order_number as bill_number, o.customer_name
              FROM load_sheets ls
              INNER JOIN orders o ON ls.order_id = o.id
              WHERE ls.order_id = ?";
    $stmt = mysqli_prepare($conn, $query);
    mysqli_stmt_bind_param($stmt, "i", $order_id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    
    $loadsheet = mysqli_fetch_assoc($result);
    mysqli_stmt_close($stmt);
    
    if ($loadsheet) {
        // Get items
        $items_query = "SELECT lsi.*, p.name as product_name, p.sku 
                       FROM loadsheet_items lsi
                       LEFT JOIN products p ON lsi.product_id = p.id
                       WHERE lsi.loadsheet_id = ?";
        $items_stmt = mysqli_prepare($conn, $items_query);
        mysqli_stmt_bind_param($items_stmt, "i", $loadsheet['id']);
        mysqli_stmt_execute($items_stmt);
        $items_result = mysqli_stmt_get_result($items_stmt);
        
        $items = [];
        while ($item = mysqli_fetch_assoc($items_result)) {
            $items[] = $item;
        }
        $loadsheet['items'] = $items;
        mysqli_stmt_close($items_stmt);
    }
    
    return $loadsheet;
}

/**
 * Get active low stock alerts
 */
function getLowStockAlerts($conn, $resolved_only = false) {
    $query = "SELECT lsa.*, p.name as product_name, p.sku 
              FROM low_stock_alerts lsa
              INNER JOIN products p ON lsa.product_id = p.id
              WHERE lsa.is_resolved = ? 
              ORDER BY lsa.created_at DESC";
    $stmt = mysqli_prepare($conn, $query);
    $resolved = $resolved_only ? 1 : 0;
    mysqli_stmt_bind_param($stmt, "i", $resolved);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    
    $alerts = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $alerts[] = $row;
    }
    
    mysqli_stmt_close($stmt);
    return $alerts;
}

/**
 * Resolve low stock alert
 */
function resolveLowStockAlert($conn, $alert_id, $resolved_by) {
    $query = "UPDATE low_stock_alerts 
             SET is_resolved = TRUE, resolved_at = NOW(), resolved_by = ? 
             WHERE id = ?";
    $stmt = mysqli_prepare($conn, $query);
    mysqli_stmt_bind_param($stmt, "ii", $resolved_by, $alert_id);
    $result = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    
    return $result;
}

