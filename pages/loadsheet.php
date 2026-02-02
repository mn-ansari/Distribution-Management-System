<?php
/**
 * Load Sheet Management Page
 * Distribution Management System - Manager Approval System
 * 
 * Two Options:
 * 1. Auto-generate from approved orders
 * 2. Manual load sheet creation
 */

require_once '../config/config.php';
require_once '../includes/loadsheet_manager_functions.php';
require_once '../includes/bill_to_loadsheet_functions.php';
require_once '../includes/stock_return_functions.php';
requireLogin();

$page_title = 'Load Sheet Management';
$conn = getDBConnection();

$message = '';
$message_type = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        if ($_POST['action'] === 'auto_generate') {
            // Auto-generate from selected bills
            $bill_ids = $_POST['selected_bills'] ?? [];
            $delivery_date = sanitizeInput($_POST['delivery_date']);
            $route = sanitizeInput($_POST['route'] ?? '');
            $vehicle_number = sanitizeInput($_POST['vehicle_number'] ?? '');
            $distributor_id = intval($_POST['distributor_id'] ?? 0);
            if ($distributor_id === 0) { $distributor_id = null; }
            $notes = sanitizeInput($_POST['notes'] ?? '');
            $created_by = $_SESSION['user_id'];
            
            if (empty($bill_ids)) {
                $message = "Please select at least one bill.";
                $message_type = 'error';
            } else {
                $result = autoGenerateLoadSheetFromBills($conn, $bill_ids, $delivery_date, $route, 
                                                          $vehicle_number, $distributor_id, $created_by, $notes);
                
                if ($result['success']) {
                    $message = "Load Sheet generated successfully! Load Sheet #: " . $result['loadsheet_no'];
                    $message_type = 'success';
                } else {
                    $message = "Error: " . $result['error'];
                    $message_type = 'error';
                }
            }
        } elseif ($_POST['action'] === 'manual_create') {
            // Manual load sheet creation
            $delivery_date = sanitizeInput($_POST['delivery_date']);
            $route = sanitizeInput($_POST['route'] ?? '');
            $vehicle_number = sanitizeInput($_POST['vehicle_number'] ?? '');
            $distributor_id = intval($_POST['distributor_id'] ?? 0);
            if ($distributor_id === 0) { $distributor_id = null; }
            $notes = sanitizeInput($_POST['notes'] ?? '');
            $created_by = $_SESSION['user_id'];
            
            // Get selected orders (if any)
            $selected_orders = $_POST['manual_orders'] ?? [];
            
            // Get custom items
            $custom_items = [];
            if (isset($_POST['custom_item_name'])) {
                foreach ($_POST['custom_item_name'] as $index => $name) {
                    if (!empty($name)) {
                        $custom_items[] = [
                            'name' => $name,
                            'quantity' => floatval($_POST['custom_item_quantity'][$index] ?? 0),
                            'unit' => $_POST['custom_item_unit'][$index] ?? 'pcs',
                            'reason' => $_POST['custom_item_reason'][$index] ?? ''
                        ];
                    }
                }
            }
            
            if (empty($selected_orders) && empty($custom_items)) {
                $message = "Please add at least one order or custom item.";
                $message_type = 'error';
            } else {
                $result = createManualLoadSheet($conn, $delivery_date, $route, $vehicle_number, 
                                               $distributor_id, $created_by, $selected_orders, 
                                               $custom_items, $notes);
                
                if ($result['success']) {
                    $message = "Manual Load Sheet created successfully! Load Sheet #: " . $result['loadsheet_no'];
                    $message_type = 'success';
                } else {
                    $message = "Error: " . $result['error'];
                    $message_type = 'error';
                }
            }
        // Finalize feature removed as per requirement
        } elseif ($_POST['action'] === 'return_products_from_loadsheet') {
            // Return products from loadsheet with bill reference
            $loadsheet_id = intval($_POST['loadsheet_id']);
            $bill_id = intval($_POST['bill_id']);
            $return_items_json = $_POST['return_items'] ?? '[]';
            $return_items = json_decode($return_items_json, true) ?? [];
            
            // Debug logging
            error_log("=== RETURN PRODUCTS START ===");
            error_log("Return Products - Loadsheet ID: " . $loadsheet_id);
            error_log("Return Products - Bill ID: " . $bill_id);
            error_log("Return Products - Items JSON: " . $return_items_json);
            error_log("Return Products - Items Count: " . count($return_items));
            error_log("Return Products - Session User ID: " . ($_SESSION['user_id'] ?? 'NOT SET'));
            
            // Check if stock_returns table exists
            $table_check = mysqli_query($conn, "SHOW TABLES LIKE 'stock_returns'");
            error_log("Table check result: " . mysqli_num_rows($table_check) . " tables found");
            if (mysqli_num_rows($table_check) == 0) {
                $message = "Error: stock_returns table does not exist. Please run database/stock_return_schema.sql";
                $message_type = 'error';
                error_log("ERROR: stock_returns table missing!");
            } elseif (empty($return_items)) {
                $message = "No return items provided.";
                $message_type = 'error';
                error_log("ERROR: No return items");
            } elseif ($bill_id <= 0 && $loadsheet_id <= 0) {
                $message = "Invalid bill or loadsheet ID.";
                $message_type = 'error';
                error_log("ERROR: Invalid IDs - Bill: $bill_id, Loadsheet: $loadsheet_id");
            } else {
                mysqli_begin_transaction($conn);
                try {
                    $success_count = 0;
                    $error_msg = '';
                
                    foreach ($return_items as $item) {
                        $product_id = intval($item['product_id']);
                        $quantity = floatval($item['quantity']);
                        $reason = sanitizeInput($item['reason'] ?? '');
                        $batch_number = sanitizeInput($item['batch_number'] ?? '');
                        
                        error_log("Processing return - Product: $product_id, Qty: $quantity, Batch: $batch_number");
                    
                        // Insert stock return record
                        $return_query = "INSERT INTO stock_returns (loadsheet_id, product_id, return_quantity, reason, returned_by, returned_at) VALUES (?, ?, ?, ?, ?, NOW())";
                        error_log("Executing query: $return_query");
                        error_log("With params: loadsheet_id=$loadsheet_id, product_id=$product_id, qty=$quantity, reason=$reason, user_id=$user_id");
                        
                        $return_stmt = mysqli_prepare($conn, $return_query);
                        if (!$return_stmt) {
                            throw new Exception("Failed to prepare statement: " . mysqli_error($conn));
                        }
                        
                        $user_id = $_SESSION['user_id'];
                        mysqli_stmt_bind_param($return_stmt, "iidsi", $loadsheet_id, $product_id, $quantity, $reason, $user_id);
                        
                        $exec_result = mysqli_stmt_execute($return_stmt);
                        if (!$exec_result) {
                            $error = mysqli_stmt_error($return_stmt);
                            error_log("Execute failed: " . $error);
                            mysqli_stmt_close($return_stmt);
                            throw new Exception("Error inserting return record: " . $error);
                        }
                        
                        $return_id = mysqli_insert_id($conn);
                        mysqli_stmt_close($return_stmt);
                        error_log("Return record inserted with ID: $return_id");

                        // Restore batch inventory to the same batch, if provided
                        if (!empty($batch_number)) {
                            error_log("Restoring batch: $batch_number for product: $product_id");
                            // Lock and update matching batch
                            $batch_sel = "SELECT id, quantity_available FROM product_batches WHERE product_id = ? AND batch_number = ? LIMIT 1 FOR UPDATE";
                            $batch_sel_stmt = mysqli_prepare($conn, $batch_sel);
                            mysqli_stmt_bind_param($batch_sel_stmt, "is", $product_id, $batch_number);
                            mysqli_stmt_execute($batch_sel_stmt);
                            $batch_sel_res = mysqli_stmt_get_result($batch_sel_stmt);
                            $batch_row = mysqli_fetch_assoc($batch_sel_res);
                            mysqli_stmt_close($batch_sel_stmt);

                            if (!$batch_row) {
                                throw new Exception("Batch not found for product ID " . $product_id . " (" . $batch_number . ")");
                            }
                            
                            $old_qty = $batch_row['quantity_available'];
                            error_log("Batch ID: {$batch_row['id']}, Old Qty: $old_qty, Adding: $quantity");

                            $batch_update = "UPDATE product_batches SET quantity_available = quantity_available + ? WHERE id = ?";
                            $batch_update_stmt = mysqli_prepare($conn, $batch_update);
                            mysqli_stmt_bind_param($batch_update_stmt, "di", $quantity, $batch_row['id']);
                            if (!mysqli_stmt_execute($batch_update_stmt)) {
                                $error = mysqli_stmt_error($batch_update_stmt);
                                mysqli_stmt_close($batch_update_stmt);
                                throw new Exception("Error updating batch quantity: " . $error);
                            }
                            $affected = mysqli_stmt_affected_rows($batch_update_stmt);
                            mysqli_stmt_close($batch_update_stmt);
                            error_log("Batch updated, affected rows: $affected");
                            
                            // Also restore batch_usage record if it exists (subtract the returned quantity)
                            $bill_id_int = intval($_POST['bill_id']);
                            $usage_restore_query = "UPDATE batch_usage SET quantity_used = quantity_used - ? 
                                                   WHERE batch_id = ? AND bill_id = ? AND quantity_used >= ?";
                            $usage_restore_stmt = mysqli_prepare($conn, $usage_restore_query);
                            $qty_int = intval($quantity);
                            mysqli_stmt_bind_param($usage_restore_stmt, "iiii", $qty_int, $batch_row['id'], $bill_id_int, $qty_int);
                            mysqli_stmt_execute($usage_restore_stmt);
                            $usage_affected = mysqli_stmt_affected_rows($usage_restore_stmt);
                            mysqli_stmt_close($usage_restore_stmt);
                            error_log("Batch usage updated, affected rows: $usage_affected");
                        }

                        // Also bump overall product stock to keep aggregates in sync
                        $restore_query = "UPDATE products SET stock_quantity = stock_quantity + ? WHERE id = ?";
                        $restore_stmt = mysqli_prepare($conn, $restore_query);
                        mysqli_stmt_bind_param($restore_stmt, "di", $quantity, $product_id);
                        if (!mysqli_stmt_execute($restore_stmt)) {
                            $error = mysqli_stmt_error($restore_stmt);
                            mysqli_stmt_close($restore_stmt);
                            throw new Exception("Error updating product stock: " . $error);
                        }
                        $prod_affected = mysqli_stmt_affected_rows($restore_stmt);
                        mysqli_stmt_close($restore_stmt);
                        error_log("Product stock updated, affected rows: $prod_affected");

                        $success_count++;
                    }
                
                    mysqli_commit($conn);
                    error_log("=== RETURN SUCCESS - $success_count products returned ===");
                    
                    // Verify data was inserted
                    $verify_query = "SELECT id, product_id, return_quantity, batch_number FROM stock_returns WHERE loadsheet_id = ? ORDER BY id DESC LIMIT 5";
                    $verify_stmt = mysqli_prepare($conn, $verify_query);
                    mysqli_stmt_bind_param($verify_stmt, "i", $loadsheet_id);
                    mysqli_stmt_execute($verify_stmt);
                    $verify_result = mysqli_stmt_get_result($verify_stmt);
                    error_log("Verifying inserted returns for loadsheet $loadsheet_id:");
                    while ($vrow = mysqli_fetch_assoc($verify_result)) {
                        error_log("  - Return ID: {$vrow['id']}, Product: {$vrow['product_id']}, Qty: {$vrow['return_quantity']}, Batch: {$vrow['batch_number']}");
                    }
                    mysqli_stmt_close($verify_stmt);
                    
                    $message = "Processed " . $success_count . " product return(s) successfully!";
                    $message_type = 'success';
                } catch (Exception $ex) {
                    mysqli_rollback($conn);
                    error_log("=== RETURN ERROR: " . $ex->getMessage() . " ===");
                    $message = "Error: " . $ex->getMessage();
                    $message_type = 'error';
                }
            }
        
        // Removed legacy 'return_stock' flow; new returns use the modal (return_products_from_loadsheet)
        } elseif ($_POST['action'] === 'mark_delivered') {
            $loadsheet_id = intval($_POST['loadsheet_id'] ?? 0);

            if ($loadsheet_id <= 0) {
                $message = "Invalid load sheet. Received loadsheet_id: " . var_export($_POST['loadsheet_id'] ?? 'NOT SET', true);
                $message_type = 'error';
            } else {
                mysqli_begin_transaction($conn);
                try {
                    // Fetch load sheet status and linked order (legacy single order mapping)
                    $ls_query = "SELECT id, status, order_id FROM load_sheets WHERE id = ? FOR UPDATE";
                    $ls_stmt = mysqli_prepare($conn, $ls_query);
                    mysqli_stmt_bind_param($ls_stmt, "i", $loadsheet_id);
                    mysqli_stmt_execute($ls_stmt);
                    $ls_result = mysqli_stmt_get_result($ls_stmt);
                    $ls_row = mysqli_fetch_assoc($ls_result);
                    mysqli_stmt_close($ls_stmt);

                    if (!$ls_row) {
                        throw new Exception('Load sheet not found.');
                    }

                    if ($ls_row['status'] === 'Delivered') {
                        throw new Exception('Load sheet is already marked as Delivered.');
                    }

                    // Update load sheet status
                    $update_ls = "UPDATE load_sheets SET status = 'Delivered', updated_at = NOW() WHERE id = ?";
                    $update_stmt = mysqli_prepare($conn, $update_ls);
                    mysqli_stmt_bind_param($update_stmt, "i", $loadsheet_id);
                    mysqli_stmt_execute($update_stmt);
                    mysqli_stmt_close($update_stmt);

                    // Collect linked orders (legacy single order + loadsheet_orders links)
                    $order_ids = [];
                    if (!empty($ls_row['order_id'])) {
                        $order_ids[] = intval($ls_row['order_id']);
                    }

                    $orders_link_query = "SELECT order_id FROM loadsheet_orders WHERE loadsheet_id = ? AND order_id IS NOT NULL";
                    $orders_link_stmt = mysqli_prepare($conn, $orders_link_query);
                    mysqli_stmt_bind_param($orders_link_stmt, "i", $loadsheet_id);
                    mysqli_stmt_execute($orders_link_stmt);
                    $orders_link_res = mysqli_stmt_get_result($orders_link_stmt);
                    while ($row = mysqli_fetch_assoc($orders_link_res)) {
                        $order_ids[] = intval($row['order_id']);
                    }
                    mysqli_stmt_close($orders_link_stmt);

                    if (!empty($order_ids)) {
                        $unique_order_ids = array_unique($order_ids);
                        $order_sql = "UPDATE orders SET status = 'delivered', updated_at = NOW() WHERE id = ?";
                        $order_stmt = mysqli_prepare($conn, $order_sql);
                        foreach ($unique_order_ids as $oid) {
                            $oid = intval($oid);
                            mysqli_stmt_bind_param($order_stmt, "i", $oid);
                            mysqli_stmt_execute($order_stmt);
                        }
                        mysqli_stmt_close($order_stmt);
                    }

                    mysqli_commit($conn);
                    $message = "Load sheet marked as Delivered. Linked orders updated to delivered.";
                    $message_type = 'success';
                } catch (Exception $e) {
                    mysqli_rollback($conn);
                    $message = "Error: " . $e->getMessage();
                    $message_type = 'error';
                }
            }
        } elseif ($_POST['action'] === 'add_bills_to_loadsheet') {
            // Add more bills to existing loadsheet
            $loadsheet_id = intval($_POST['loadsheet_id'] ?? 0);
            $bill_ids = $_POST['selected_bills_to_add'] ?? [];
            
            if ($loadsheet_id <= 0) {
                $message = "Invalid load sheet.";
                $message_type = 'error';
            } elseif (empty($bill_ids)) {
                $message = "Please select at least one bill to add.";
                $message_type = 'error';
            } else {
                $result = addBillsToExistingLoadSheet($conn, $loadsheet_id, $bill_ids);
                
                if ($result['success']) {
                    $message = "Bills added to load sheet successfully! Products aggregated.";
                    $message_type = 'success';
                } else {
                    $message = "Error: " . $result['error'];
                    $message_type = 'error';
                }
            }
        } elseif ($_POST['action'] === 'delete_loadsheet') {
            // Delete loadsheet and restore bills
            $loadsheet_id = intval($_POST['loadsheet_id'] ?? 0);
            
            if ($loadsheet_id <= 0) {
                $message = "Invalid load sheet.";
                $message_type = 'error';
            } else {
                $result = deleteLoadSheetAndRestoreBills($conn, $loadsheet_id);
                
                if ($result['success']) {
                    $message = "Load sheet deleted! " . $result['restored_bills'] . " bill(s) restored to available bills.";
                    $message_type = 'success';
                } else {
                    $message = "Error: " . $result['error'];
                    $message_type = 'error';
                }
            }
        }
    }
}

// Handle AJAX requests
if (isset($_POST['action']) && $_POST['action'] === 'fetch_available_bills') {
    // Return HTML for available bills in modal
    header('Content-Type: text/html; charset=utf-8');
    
    $selected_date = sanitizeInput($_POST['date'] ?? getCurrentDate());
    $loadsheet_id = intval($_POST['loadsheet_id'] ?? 0);
    
    // Get available bills
    $available_bills = getAvailableBillsForLoadSheet($conn, $selected_date);
    
    if (mysqli_num_rows($available_bills) > 0) {
        while ($bill = mysqli_fetch_assoc($available_bills)) {
            echo '<tr>';
            echo '<td style="padding: 10px; text-align: center; border-bottom: 1px solid rgba(255, 255, 255, 0.1); color: rgba(255, 255, 255, 0.9);">';
            echo '<input type="checkbox" name="selected_bills_to_add[]" value="' . $bill['id'] . '" class="bill-checkbox-modal">';
            echo '</td>';
            echo '<td style="padding: 10px; border-bottom: 1px solid rgba(255, 255, 255, 0.1); color: rgba(255, 255, 255, 0.9);"><strong>' . htmlspecialchars($bill['order_number']) . '</strong></td>';
            echo '<td style="padding: 10px; border-bottom: 1px solid rgba(255, 255, 255, 0.1); color: rgba(255, 255, 255, 0.9);">' . htmlspecialchars($bill['customer_name']) . '</td>';
            echo '<td style="padding: 10px; border-bottom: 1px solid rgba(255, 255, 255, 0.1); color: rgba(255, 255, 255, 0.9);">₹ ' . number_format($bill['total_amount'], 2) . '</td>';
            echo '<td style="padding: 10px; border-bottom: 1px solid rgba(255, 255, 255, 0.1); font-size: 12px; color: rgba(255, 255, 255, 0.85);">' . htmlspecialchars($bill['product_names']) . '</td>';
            echo '</tr>';
        }
    } else {
        echo '<tr>';
        echo '<td colspan="5" style="padding: 20px; text-align: center; color: rgba(255, 255, 255, 0.7);">No bills available to add</td>';
        echo '</tr>';
    }
    
    closeDBConnection($conn);
    exit;
}

// Get selected date
$selected_date = sanitizeInput($_GET['date'] ?? getCurrentDate());
$view_mode = sanitizeInput($_GET['mode'] ?? 'approve');

// Get pending bills for approval (confirmed bills without load sheets)
$pending_bills = getPendingBillsForLoadSheet($conn, $selected_date);

// Get pending orders for approval (for manual option)
$pending_orders = getPendingOrdersForLoadSheet($conn, $selected_date);

// Get delivery staff
$staff_query = "SELECT id, full_name FROM users WHERE role = 'employee' AND status = 'active' ORDER BY full_name";
$staff_result = mysqli_query($conn, $staff_query);

// Get all products for custom items
$products_query = "SELECT id, name, sku FROM products WHERE status = 'active' ORDER BY name";
$products_result = mysqli_query($conn, $products_query);

// Get existing load sheets for selected date
$loadsheets_query = "SELECT ls.*, u.full_name as distributor_name, creator.full_name as creator_name
                     FROM load_sheets ls
                     LEFT JOIN users u ON ls.distributor_id = u.id
                     LEFT JOIN users creator ON ls.created_by = creator.id
                     WHERE ls.delivery_date = ?
                     ORDER BY ls.created_at DESC";
$ls_stmt = mysqli_prepare($conn, $loadsheets_query);
mysqli_stmt_bind_param($ls_stmt, "s", $selected_date);
mysqli_stmt_execute($ls_stmt);
$loadsheets_result = mysqli_stmt_get_result($ls_stmt);

include '../includes/header.php';
?>

<?php if ($message): ?>
    <div class="alert alert-<?php echo $message_type; ?>" style="margin-bottom: 20px;">
        <?php echo htmlspecialchars($message); ?>
    </div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <h2>Load Sheet Management</h2>
        <div>
            <input type="date" id="loadsheet-date" value="<?php echo htmlspecialchars($selected_date); ?>" 
                   onchange="changeDate()" style="margin-right: 10px; background: rgba(0, 0, 0, 0.3); border: 1.5px solid rgba(255, 255, 255, 0.2); color: rgba(255, 255, 255, 0.95); padding: 8px; border-radius: 8px;">
        </div>
    </div>
    
    <!-- Mode Tabs -->
    <div class="tabs" style="border-bottom: 2px solid rgba(255, 255, 255, 0.2); margin-bottom: 20px;">
        <button class="tab-btn <?php echo $view_mode === 'approve' ? 'active' : ''; ?>" onclick="switchMode('approve')">Option 1: Select Bills & Generate Load Sheet</button>
        <button class="tab-btn <?php echo $view_mode === 'manual' ? 'active' : ''; ?>" onclick="switchMode('manual')">Option 2: Manual Load Sheet</button>
        <button class="tab-btn <?php echo $view_mode === 'view' ? 'active' : ''; ?>" onclick="switchMode('view')">View Load Sheets</button>
    </div>
    
    <?php if ($view_mode === 'approve'): ?>
        <!-- Option 1: Select Bills & Generate Load Sheet -->
        <div class="card" style="margin-bottom: 20px;">
            <div class="card-header">
                <h3 style="color: rgba(255, 255, 255, 0.95);">Select Bills for Load Sheet on <?php echo formatDate($selected_date); ?></h3>
                <a href="bill_form.php" class="btn btn-primary btn-sm">➕ Create New Bill</a>
            </div>
            
            <div style="background: rgba(34, 197, 94, 0.2); backdrop-filter: blur(10px); -webkit-backdrop-filter: blur(10px); padding: 15px; margin-bottom: 20px; border-radius: 12px; border-left: 4px solid rgba(34, 197, 94, 0.8); border: 1px solid rgba(255, 255, 255, 0.2);">
                <strong style="color: rgba(34, 197, 94, 0.95);">ℹ️ Note:</strong><span style="color: rgba(255, 255, 255, 0.9);"> Yahan sirf confirmed bills dikh rahi hain jo abhi tak load sheet mein include nahi hui. 
                Bill create karne ke liye navigation mein "Create Bill" use karein.</span>
            </div>
            
            <form method="POST" action="" id="auto-generate-form">
                <input type="hidden" name="action" value="auto_generate">
                <input type="hidden" name="delivery_date" value="<?php echo $selected_date; ?>">
                
                <?php if (count($pending_bills) > 0): ?>
                    <div class="table-container" style="max-height: 400px; overflow-y: auto;">
                        <table>
                            <thead>
                                <tr>
                                    <th style="width: 40px;"><input type="checkbox" id="select-all-bills"></th>
                                    <th>Bill #</th>
                                    <th>Customer</th>
                                    <th>Address</th>
                                    <th>Amount</th>
                                    <th>Items</th>
                                    <th>Confirmed Date</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($pending_bills as $bill): ?>
                                    <tr>
                                        <td>
                                            <input type="checkbox" name="selected_bills[]" value="<?php echo $bill['id']; ?>" 
                                                   class="bill-checkbox">
                                        </td>
                                        <td><strong><?php echo htmlspecialchars($bill['order_number']); ?></strong></td>
                                        <td><?php echo htmlspecialchars($bill['customer_name']); ?></td>
                                        <td><?php echo htmlspecialchars($bill['customer_address']); ?></td>
                                        <td><?php echo formatCurrency($bill['total_amount']); ?></td>
                                        <td>
                                            <ul style="margin: 0; padding-left: 20px; font-size: 12px; color: rgba(255, 255, 255, 0.85);">
                                                <?php foreach ($bill['items'] as $item): ?>
                                                    <li><?php echo htmlspecialchars($item['product_name']); ?> (<?php echo $item['quantity']; ?>)</li>
                                                <?php endforeach; ?>
                                            </ul>
                                        </td>
                                        <td><?php echo $bill['confirmed_at'] ? formatDate($bill['confirmed_at']) : formatDate($bill['created_at']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    
                    <div style="margin-top: 20px;">
                        <h4 style="color: rgba(255, 255, 255, 0.9);">Delivery Details</h4>
                        <div class="form-row" style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px;">
                            <div class="form-group">
                                <label>Route/Area</label>
                                <input type="text" name="route" placeholder="e.g., Route A - Downtown">
                            </div>
                            
                            <div class="form-group">
                                <label>Vehicle Number</label>
                                <input type="text" name="vehicle_number" placeholder="e.g., DL-01-AB-1234">
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label>Distributor/Delivery Person</label>
                            <select name="distributor_id">
                                <option value="0">Select Distributor</option>
                                <?php 
                                mysqli_data_seek($staff_result, 0);
                                while ($staff = mysqli_fetch_assoc($staff_result)): 
                                ?>
                                    <option value="<?php echo $staff['id']; ?>">
                                        <?php echo htmlspecialchars($staff['full_name']); ?>
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>

                        <button type="submit" class="btn btn-primary">Generate Load Sheet from Selected Bills</button>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <div class="icon">📋</div>
                        <p style="color: rgba(255, 255, 255, 0.9);">No pending bills available for <?php echo formatDate($selected_date); ?></p>
                        <p style="font-size: 14px; color: rgba(255, 255, 255, 0.7);">
                            Sab bills already load sheet mein assigned hain, ya phir koi confirmed bill nahi hai.
                        </p>
                        <a href="bill_form.php" class="btn btn-primary" style="margin-top: 15px;">Create New Bill</a>
                    </div>
                <?php endif; ?>
            </form>
        </div>
        
    <?php elseif ($view_mode === 'manual'): ?>
        <!-- Option 2: Manual Load Sheet Creation -->
        <div class="card" style="margin-bottom: 20px;">
            <div class="card-header">
                <h3 style="color: rgba(255, 255, 255, 0.95);">Create Manual Load Sheet for <?php echo formatDate($selected_date); ?></h3>
            </div>
            
            <form method="POST" action="" id="manual-create-form">
                <input type="hidden" name="action" value="manual_create">
                <input type="hidden" name="delivery_date" value="<?php echo $selected_date; ?>">
                
                <h4 style="margin-bottom: 15px; color: rgba(255, 255, 255, 0.9);">Delivery Details</h4>
                <div class="form-row" style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px;">
                    <div class="form-group">
                        <label>Route/Area *</label>
                        <input type="text" name="route" placeholder="e.g., Route A - Downtown" required>
                    </div>
                    
                    <div class="form-group">
                        <label>Vehicle Number</label>
                        <input type="text" name="vehicle_number" placeholder="e.g., DL-01-AB-1234">
                    </div>
                </div>
                
                <div class="form-group">
                    <label>Distributor/Delivery Person</label>
                    <select name="distributor_id">
                        <option value="0">Select Distributor</option>
                        <?php 
                        mysqli_data_seek($staff_result, 0);
                        while ($staff = mysqli_fetch_assoc($staff_result)): 
                        ?>
                            <option value="<?php echo $staff['id']; ?>">
                                <?php echo htmlspecialchars($staff['full_name']); ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                
                <hr style="margin: 20px 0;">
                
                <h4 style="margin-bottom: 15px; color: rgba(255, 255, 255, 0.9);">Add Existing Orders (Optional)</h4>
                <?php if (count($pending_orders) > 0): ?>
                    <div class="table-container" style="max-height: 300px; overflow-y: auto; margin-bottom: 20px;">
                        <table>
                            <thead>
                                <tr>
                                    <th style="width: 40px;"><input type="checkbox" id="select-all-manual"></th>
                                    <th>Order #</th>
                                    <th>Customer</th>
                                    <th>Amount</th>
                                    <th>Items</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($pending_orders as $order): ?>
                                    <tr>
                                        <td>
                                            <input type="checkbox" name="manual_orders[]" value="<?php echo $order['id']; ?>" 
                                                   class="manual-order-checkbox">
                                        </td>
                                        <td><strong><?php echo htmlspecialchars($order['order_number']); ?></strong></td>
                                        <td><?php echo htmlspecialchars($order['customer_name']); ?></td>
                                        <td><?php echo formatCurrency($order['total_amount']); ?></td>
                                        <td>
                                            <ul style="margin: 0; padding-left: 20px; font-size: 12px; color: rgba(255, 255, 255, 0.85);">
                                                <?php foreach ($order['items'] as $item): ?>
                                                    <li><?php echo htmlspecialchars($item['product_name']); ?> (<?php echo $item['quantity']; ?>)</li>
                                                <?php endforeach; ?>
                                            </ul>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <p style="color: rgba(255, 255, 255, 0.7); margin-bottom: 20px;">No pending orders available to add.</p>
                <?php endif; ?>
                
                <hr style="margin: 20px 0;">
                
                <h4 style="margin-bottom: 15px; color: rgba(255, 255, 255, 0.9);">Add Custom Items (Optional)</h4>
                <div id="custom-items-container">
                    <div class="custom-item-row" style="display: grid; grid-template-columns: 2fr 1fr 1fr 2fr auto; gap: 10px; margin-bottom: 10px; align-items: end; background: rgba(0, 0, 0, 0.3); border: 1px solid rgba(255, 255, 255, 0.2); border-radius: 8px;">
                        <div class="form-group" style="margin: 0;">
                            <label>Item Name *</label>
                            <input type="text" name="custom_item_name[]" placeholder="e.g., Special Item" required>
                        </div>
                        <div class="form-group" style="margin: 0;">
                            <label>Quantity *</label>
                            <input type="number" name="custom_item_quantity[]" step="0.01" min="0.01" placeholder="0" required>
                        </div>
                        <div class="form-group" style="margin: 0;">
                            <label>Unit</label>
                            <input type="text" name="custom_item_unit[]" value="pcs" placeholder="pcs">
                        </div>
                        <div class="form-group" style="margin: 0;">
                            <label>Reason</label>
                            <input type="text" name="custom_item_reason[]" placeholder="Why this item?">
                        </div>
                        <div>
                            <button type="button" class="btn btn-danger btn-sm" onclick="removeCustomItem(this)" style="display: none;">Remove</button>
                        </div>
                    </div>
                </div>
                <button type="button" class="btn btn-secondary" onclick="addCustomItem()">+ Add Another Custom Item</button>
                
                <hr style="margin: 20px 0;">
                
                <div class="form-group">
                    <label>Notes (Optional)</label>
                    <textarea name="notes" rows="3" placeholder="Any special instructions..."></textarea>
                </div>
                
                <button type="submit" class="btn btn-primary">Create Manual Load Sheet</button>
            </form>
        </div>
        
    <?php else: ?>
        <!-- View Load Sheets -->
        <div class="card">
            <div class="card-header">
                <h3 style="color: rgba(255, 255, 255, 0.95);">Load Sheets for <?php echo formatDate($selected_date); ?></h3>
                <button type="button" class="btn btn-primary" onclick="printAll()">Print/Export PDF</button>
            </div>
            
            <?php if (mysqli_num_rows($loadsheets_result) > 0): ?>
                <?php 
                mysqli_data_seek($loadsheets_result, 0);
                while ($ls = mysqli_fetch_assoc($loadsheets_result)): 
                    // Get load sheet items
                    // Pick items table based on availability (new vs legacy)
                    $items_table = 'loadsheet_items';
                    $check_new = mysqli_query($conn, "SHOW TABLES LIKE 'loadsheet_items'");
                    if (!$check_new || mysqli_num_rows($check_new) === 0) {
                        $items_table = 'load_sheet_items';
                    }
                    $items_query = ($items_table === 'loadsheet_items')
                        ? "SELECT lsi.*, p.name as product_name, p.sku, lsi.quantity as display_quantity, lsi.unit as display_unit
                            FROM loadsheet_items lsi
                            LEFT JOIN products p ON lsi.product_id = p.id
                            WHERE lsi.loadsheet_id = ?
                            ORDER BY lsi.is_custom, lsi.product_id"
                        : "SELECT lsi.*, p.name as product_name, p.sku, lsi.issued_quantity as display_quantity, lsi.unit as display_unit,
                            0 as is_custom, '' as reason
                            FROM load_sheet_items lsi
                            LEFT JOIN products p ON lsi.product_id = p.id
                            WHERE lsi.load_sheet_id = ?
                            ORDER BY lsi.product_id";
                    $items_stmt = mysqli_prepare($conn, $items_query);
                    mysqli_stmt_bind_param($items_stmt, "i", $ls['id']);
                    mysqli_stmt_execute($items_stmt);
                    $items_result = mysqli_stmt_get_result($items_stmt);
                    
                    // Get orders in this load sheet
                    $orders_query = "SELECT lo.*, o.order_number, o.customer_name 
                                     FROM loadsheet_orders lo
                                     LEFT JOIN orders o ON lo.order_id = o.id
                                     WHERE lo.loadsheet_id = ?";
                    $orders_stmt = mysqli_prepare($conn, $orders_query);
                    mysqli_stmt_bind_param($orders_stmt, "i", $ls['id']);
                    mysqli_stmt_execute($orders_stmt);
                    $orders_result = mysqli_stmt_get_result($orders_stmt);
                    
                    // Store orders in array for later use
                    $loadsheet_orders = [];
                    while ($ord = mysqli_fetch_assoc($orders_result)) {
                        $loadsheet_orders[] = $ord;
                    }
                    mysqli_data_seek($orders_result, 0);

                    // Fetch batch numbers used in linked bills for this loadsheet (by product)
                    $batch_map = [];
                    $batch_qty_map = [];
                    $bill_ids = array_filter(array_map('intval', array_column($loadsheet_orders, 'order_id')));
                    if (!empty($bill_ids)) {
                        $in_list = implode(',', $bill_ids);
                        // Try batch_usage first (FIFO tracking)
                        $batch_q = "SELECT b.product_id, b.batch_number, SUM(bu.quantity_used) AS qty
                                   FROM batch_usage bu
                                   JOIN product_batches b ON bu.batch_id = b.id
                                   WHERE bu.bill_id IN ($in_list)
                                   GROUP BY b.product_id, b.batch_number";
                        $batch_res = mysqli_query($conn, $batch_q);
                        if ($batch_res && mysqli_num_rows($batch_res) > 0) {
                            while ($brow = mysqli_fetch_assoc($batch_res)) {
                                $pid = intval($brow['product_id']);
                                $batch_map[$pid][] = $brow['batch_number'];
                                $batch_qty_map[$pid][] = [
                                    'batch_number' => $brow['batch_number'],
                                    'quantity' => floatval($brow['qty'] ?? 0)
                                ];
                            }
                            // Deduplicate batch numbers per product for cleaner display
                            foreach ($batch_map as $pid => $batches) {
                                $batch_map[$pid] = array_values(array_unique($batches));
                            }
                        } else {
                            // Fallback: fetch from loadsheet_items grouped by product + batch if it has batch column
                            $check_batch_col = "SHOW COLUMNS FROM loadsheet_items LIKE 'batch_number'";
                            $batch_col_res = mysqli_query($conn, $check_batch_col);
                            if ($batch_col_res && mysqli_num_rows($batch_col_res) > 0) {
                                // loadsheet_items has batch_number column; group by it
                                $lsi_q = "SELECT product_id, batch_number, SUM(quantity) AS qty
                                         FROM loadsheet_items
                                         WHERE loadsheet_id = ? AND batch_number IS NOT NULL AND batch_number != ''
                                         GROUP BY product_id, batch_number";
                                $lsi_stmt = mysqli_prepare($conn, $lsi_q);
                                mysqli_stmt_bind_param($lsi_stmt, "i", $ls['id']);
                                mysqli_stmt_execute($lsi_stmt);
                                $lsi_res = mysqli_stmt_get_result($lsi_stmt);
                                while ($lrow = mysqli_fetch_assoc($lsi_res)) {
                                    $pid = intval($lrow['product_id']);
                                    $batch_map[$pid][] = $lrow['batch_number'];
                                    $batch_qty_map[$pid][] = [
                                        'batch_number' => $lrow['batch_number'],
                                        'quantity' => floatval($lrow['qty'] ?? 0)
                                    ];
                                }
                                mysqli_stmt_close($lsi_stmt);
                                // Deduplicate batch numbers per product
                                foreach ($batch_map as $pid => $batches) {
                                    $batch_map[$pid] = array_values(array_unique($batches));
                                }
                            }
                        }
                    }
                    
                    // If batch_map is still empty, fetch all available batches for products in this loadsheet
                    if (empty($batch_map)) {
                        // Get all product IDs from loadsheet items
                        $product_ids = [];
                        mysqli_data_seek($items_result, 0);
                        while ($item = mysqli_fetch_assoc($items_result)) {
                            if (!empty($item['product_id'])) {
                                $product_ids[] = intval($item['product_id']);
                            }
                        }
                        $product_ids = array_unique($product_ids);
                        
                        if (!empty($product_ids)) {
                            $pid_list = implode(',', $product_ids);
                            $all_batches_q = "SELECT product_id, batch_number 
                                             FROM product_batches 
                                             WHERE product_id IN ($pid_list) AND quantity_available > 0
                                             ORDER BY product_id, batch_number";
                            $all_batches_res = mysqli_query($conn, $all_batches_q);
                            if ($all_batches_res) {
                                while ($brow = mysqli_fetch_assoc($all_batches_res)) {
                                    $pid = intval($brow['product_id']);
                                    if (!isset($batch_map[$pid])) {
                                        $batch_map[$pid] = [];
                                    }
                                    $batch_map[$pid][] = $brow['batch_number'];
                                }
                            }
                        }
                        mysqli_data_seek($items_result, 0);
                    }
                ?>
                    
                    <div id="loadsheet-card-<?php echo $ls['id']; ?>" data-loadsheet-id="<?php echo $ls['id']; ?>" class="card" style="margin-bottom: 20px; border: 2px solid #e0e0e0; page-break-inside: avoid;">
                        <div class="card-header" style="background: linear-gradient(135deg, rgba(12,30,71,0.3) 0%, rgba(30,58,138,0.3) 30%, rgba(239,68,68,0.3) 70%, rgba(153,27,27,0.3) 100%); backdrop-filter: blur(20px); -webkit-backdrop-filter: blur(20px); border: 1px solid rgba(255, 255, 255, 0.2); border-radius: 12px;">
                            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap;">
                                <div>
                                    <h4 style="color: rgba(255, 255, 255, 0.95);">Load Sheet #: <?php echo htmlspecialchars($ls['loadsheet_no']); ?></h4>
                                    <?php if ($ls['order_id']): 
                                        // Get bill details
                                        $bill_query = "SELECT order_number, customer_name FROM orders WHERE id = ?";
                                        $bill_stmt = mysqli_prepare($conn, $bill_query);
                                        mysqli_stmt_bind_param($bill_stmt, "i", $ls['order_id']);
                                        mysqli_stmt_execute($bill_stmt);
                                        $bill_result = mysqli_stmt_get_result($bill_stmt);
                                        $bill = mysqli_fetch_assoc($bill_result);
                                        mysqli_stmt_close($bill_stmt);
                                    ?>
                                        <p style="margin: 5px 0; color: rgba(25, 118, 210, 0.9);">
                                            <strong>📋 Bill:</strong> <?php echo htmlspecialchars($bill['order_number']); ?> 
                                            | <strong>Customer:</strong> <?php echo htmlspecialchars($bill['customer_name']); ?>
                                        </p>
                                    <?php endif; ?>
                                    <p style="margin: 5px 0; color: rgba(255, 255, 255, 0.9);">
                                        <strong>Type:</strong> <span class="badge badge-<?php echo $ls['type'] === 'Auto' ? 'primary' : 'warning'; ?>"><?php echo $ls['type']; ?></span>
                                        <?php if ($ls['order_id']): ?>
                                            <span class="badge badge-info">From Bill</span>
                                        <?php endif; ?>
                                        | <strong>Status:</strong> 
                                        <span class="status-badge status-<?php echo strtolower($ls['status']); ?>">
                                            <?php echo $ls['status']; ?>
                                        </span>
                                        | <strong>Route:</strong> <?php echo htmlspecialchars($ls['route'] ?: 'Not set'); ?>
                                    </p>
                                    <p style="margin: 5px 0; font-size: 12px; color: rgba(255, 255, 255, 0.85);">
                                        <strong>Created by:</strong> <?php echo htmlspecialchars($ls['creator_name']); ?> 
                                        | <strong>Distributor:</strong> <?php echo htmlspecialchars($ls['distributor_name'] ?: 'Not assigned'); ?>
                                        <?php if ($ls['vehicle_number']): ?>
                                            | <strong>Vehicle:</strong> <?php echo htmlspecialchars($ls['vehicle_number']); ?>
                                        <?php endif; ?>
                                    </p>
                                </div>
                                <!-- Finalize feature removed -->
                            </div>
                        </div>
                        
                        <div style="padding: 15px;">
                            <?php if (mysqli_num_rows($orders_result) > 0): ?>
                                <h5 style="margin-bottom: 10px; color: rgba(255, 255, 255, 0.95);">Orders in this Load Sheet:</h5>
                                <ul style="margin-bottom: 15px; color: rgba(255, 255, 255, 0.9);">
                                    <?php while ($order_link = mysqli_fetch_assoc($orders_result)): ?>
                                        <?php if ($order_link['order_id']): ?>
                                            <li><strong><?php echo htmlspecialchars($order_link['order_number']); ?></strong> - 
                                                <?php echo htmlspecialchars($order_link['customer_name']); ?></li>
                                        <?php endif; ?>
                                    <?php endwhile; ?>
                                </ul>
                            <?php endif; ?>
                            
                            <?php 
                            // Get stock statistics
                            $stock_stats = getLoadSheetStockStats($conn, $ls['id']);
                            ?>
                            
                            <h5 style="margin-bottom: 10px; color: rgba(255, 255, 255, 0.95);" class="hide-on-print">Stock Statistics</h5>
                            <div class="table-container hide-on-print">
                                <table>
                                    <thead>
                                        <tr>
                                            <th>Product</th>
                                            <th>SKU</th>
                                            <th>Stock Issued</th>
                                            <th>Stock Returned</th>
                                            <th>Stock Sold</th>
                                            <th>Unit</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (!empty($stock_stats)): ?>
                                            <?php foreach ($stock_stats as $stat): ?>
                                                <tr>
                                                    <td><strong><?php echo htmlspecialchars($stat['product_name']); ?></strong></td>
                                                    <td><?php echo htmlspecialchars($stat['sku']); ?></td>
                                                    <td style="color: rgba(25, 118, 210, 0.95); font-weight: bold;"><?php echo number_format($stat['issued'], 2); ?></td>
                                                    <td style="color: rgba(255, 152, 0, 0.95); font-weight: bold;"><?php echo number_format($stat['returned'], 2); ?></td>
                                                    <td style="color: rgba(40, 167, 69, 0.95); font-weight: bold;"><?php echo number_format($stat['sold'], 2); ?></td>
                                                    <td>pcs</td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <tr>
                                                <td colspan="6" style="text-align: center; color: rgba(255, 255, 255, 0.7);">No stock items in this load sheet</td>
                                            </tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                            
                            <hr style="margin: 20px 0;">
                            
                            <h5 style="margin-bottom: 10px; color: rgba(255, 255, 255, 0.95);">Items Details</h5>
                            <div class="table-container">
                                <table>
                                    <thead>
                                        <tr>
                                            <th>Item</th>
                                            <th>SKU</th>
                                            <th>Quantity</th>
                                            <th>Batch No</th>
                                            <th>Unit</th>
                                            <?php if ($ls['type'] === 'Manual'): ?>
                                                <th>Type</th>
                                                <th>Reason</th>
                                            <?php endif; ?>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php 
                                        mysqli_data_seek($items_result, 0);
                                        while ($item = mysqli_fetch_assoc($items_result)): 
                                            $qty = isset($item['display_quantity']) ? $item['display_quantity'] : ($item['quantity'] ?? $item['issued_quantity'] ?? 0);
                                            $unit = isset($item['display_unit']) ? $item['display_unit'] : ($item['unit'] ?? 'pcs');
                                            $pid = isset($item['product_id']) ? intval($item['product_id']) : 0;
                                            $batch_rows = ($pid && !empty($batch_qty_map[$pid])) ? $batch_qty_map[$pid] : [];
                                        ?>
                                            <?php if (!empty($batch_rows)): ?>
                                                <?php foreach ($batch_rows as $brow): 
                                                    $b_qty = floatval($brow['quantity']);
                                                    $b_num = $brow['batch_number'];
                                                ?>
                                                    <tr>
                                                        <td>
                                                            <?php echo htmlspecialchars($item['is_custom'] ? $item['custom_item_name'] : $item['product_name']); ?>
                                                        </td>
                                                        <td><?php echo htmlspecialchars($item['sku'] ?: '-'); ?></td>
                                                        <td><strong><?php echo number_format($b_qty, 2); ?></strong></td>
                                                        <td><?php echo htmlspecialchars($b_num); ?></td>
                                                        <td><?php echo htmlspecialchars($unit); ?></td>
                                                        <?php if ($ls['type'] === 'Manual'): ?>
                                                            <td>
                                                                <span class="badge badge-<?php echo $item['is_custom'] ? 'warning' : 'info'; ?>">
                                                                    <?php echo $item['is_custom'] ? 'Custom' : 'From Order'; ?>
                                                                </span>
                                                            </td>
                                                            <td><?php echo htmlspecialchars($item['reason'] ?: '-'); ?></td>
                                                        <?php endif; ?>
                                                    </tr>
                                                <?php endforeach; ?>
                                            <?php else: ?>
                                                <?php 
                                                    $batch_display = '-';
                                                    if ($pid && !empty($batch_map[$pid])) {
                                                        $batch_display = implode(', ', $batch_map[$pid]);
                                                    }
                                                ?>
                                                <tr>
                                                    <td>
                                                        <?php echo htmlspecialchars($item['is_custom'] ? $item['custom_item_name'] : $item['product_name']); ?>
                                                    </td>
                                                    <td><?php echo htmlspecialchars($item['sku'] ?: '-'); ?></td>
                                                    <td><strong><?php echo number_format($qty, 2); ?></strong></td>
                                                    <td><?php echo htmlspecialchars($batch_display); ?></td>
                                                    <td><?php echo htmlspecialchars($unit); ?></td>
                                                    <?php if ($ls['type'] === 'Manual'): ?>
                                                        <td>
                                                            <span class="badge badge-<?php echo $item['is_custom'] ? 'warning' : 'info'; ?>">
                                                                <?php echo $item['is_custom'] ? 'Custom' : 'From Order'; ?>
                                                            </span>
                                                        </td>
                                                        <td><?php echo htmlspecialchars($item['reason'] ?: '-'); ?></td>
                                                    <?php endif; ?>
                                                </tr>
                                            <?php endif; ?>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                            </div>
                            
                            <!-- Add More Bills / Delete Loadsheet Section -->
                            <hr style="margin: 30px 0;">
                            <div id="loadsheet-actions-<?php echo $ls['id']; ?>" class="hide-on-print" style="background: rgba(33, 150, 243, 0.2); backdrop-filter: blur(10px); -webkit-backdrop-filter: blur(10px); padding: 15px; border-radius: 12px; margin-bottom: 20px; border-left: 4px solid rgba(33, 150, 243, 0.8); border: 1px solid rgba(255, 255, 255, 0.2);">
                                <h5 style="margin-top: 0; margin-bottom: 10px; color: rgba(255, 255, 255, 0.95);">📦 Loadsheet Actions</h5>
                                <div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
                                    <?php if ($ls['status'] === 'Delivered'): ?>
                                        <!-- After delivered: Only print button should work -->
                                        <button type="button" class="btn btn-warning" onclick="printLoadSheet(<?php echo $ls['id']; ?>)">🖨️ Print Loadsheet</button>
                                    <?php else: ?>
                                        <button type="button" class="btn btn-success" onclick="openAddBillsModal(<?php echo $ls['id']; ?>, '<?php echo htmlspecialchars($selected_date); ?>')">
                                            ➕ Add More Bills in This Loadsheet
                                        </button>
                                        <?php 
                                        // Prepare products array for return modal
                                        $return_products = [];
                                        foreach ($stock_stats as $stat) {
                                            $product_id = intval($stat['product_id'] ?? 0);
                                            if ($product_id > 0) {
                                                $return_products[] = [
                                                    'id' => $product_id,
                                                    'name' => $stat['product_name'],
                                                    'available' => $stat['issued'] - $stat['returned'],
                                                    'batches' => $batch_map[$product_id] ?? []
                                                ];
                                            }
                                        }
                                           $orders_json = json_encode(array_values(array_map(function($o) { return ['id' => $o['id'], 'order_number' => $o['order_number'], 'customer_name' => $o['customer_name']]; }, $loadsheet_orders)));
                                           $products_json = json_encode($return_products);
                                        ?>
                                           <button type="button" class="btn btn-info return-products-btn" 
                                               data-loadsheet-id="<?php echo $ls['id']; ?>"
                                               data-orders='<?php echo htmlspecialchars($orders_json, ENT_QUOTES); ?>'
                                               data-products='<?php echo htmlspecialchars($products_json, ENT_QUOTES); ?>'>
                                            🔄 Return Products
                                        </button>
                                        <button type="button" class="btn btn-warning" onclick="printLoadSheet(<?php echo $ls['id']; ?>)">🖨️ Print Loadsheet</button>
                                        <button type="button" class="btn btn-danger" onclick="confirmDeleteLoadSheet(<?php echo $ls['id']; ?>, '<?php echo htmlspecialchars($ls['loadsheet_no']); ?>')">
                                            🗑️ Delete Loadsheet
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </div>
                            
                            <!-- Removed legacy Stock Return form; use the Return Products modal instead -->
                            <?php if ($ls['status'] !== 'Delivered'): ?>
                                <div class="hide-on-print" style="margin-top: 10px;">
                                    <form method="POST" action="" onsubmit="return confirmDelivered('<?php echo $ls['loadsheet_no']; ?>');" style="display: inline-block; margin: 0;">
                                        <input type="hidden" name="action" value="mark_delivered">
                                        <input type="hidden" name="loadsheet_id" value="<?php echo $ls['id']; ?>">
                                        <button type="submit" class="btn btn-success">Mark Delivered</button>
                                    </form>
                                </div>
                            <?php endif; ?>
                            
                            <?php 
                            // Show return history
                            $return_history = getStockReturnHistory($conn, $ls['id']);
                            if (!empty($return_history)): 
                            ?>
                                <h6 style="margin-top: 20px; margin-bottom: 10px; color: rgba(255, 255, 255, 0.95);" class="hide-on-print">Return History</h6>
                                <div class="table-container hide-on-print">
                                    <table style="font-size: 12px;">
                                        <thead>
                                            <tr>
                                                <th>Product</th>
                                                <th>Quantity</th>
                                                <th>Reason</th>
                                                <th>Returned By</th>
                                                <th>Date</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($return_history as $return): ?>
                                                <tr>
                                                    <td><?php echo htmlspecialchars($return['product_name']); ?></td>
                                                    <td><?php echo number_format($return['return_quantity'], 2); ?></td>
                                                    <td><?php echo htmlspecialchars($return['reason'] ?: '-'); ?></td>
                                                    <td><?php echo htmlspecialchars($return['returned_by_name'] ?: '-'); ?></td>
                                                    <td><?php echo formatDateTime($return['returned_at']); ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>
                            
                            <?php if ($ls['notes']): ?>
                                <div style="margin-top: 15px; color: rgba(255, 255, 255, 0.9);">
                                    <strong>Notes:</strong> <?php echo htmlspecialchars($ls['notes']); ?>
                                </div>
                            <?php endif; ?>
                            
                            <?php if ($ls['finalized_at']): ?>
                                <div style="margin-top: 15px; font-size: 12px; color: rgba(255, 255, 255, 0.8);">
                                    <strong>Finalized at:</strong> <?php echo formatDateTime($ls['finalized_at']); ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endwhile; ?>
            <?php else: ?>
                <div class="empty-state">
                    <div class="icon">📋</div>
                    <p style="color: rgba(255, 255, 255, 0.9);">No load sheets generated for <?php echo formatDate($selected_date); ?></p>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<style>
.tabs {
    display: flex;
    gap: 10px;
    margin-bottom: 20px;
}

.tab-btn {
    padding: 10px 20px;
    border: 1px solid rgba(255, 255, 255, 0.3);
    background: rgba(0, 0, 0, 0.3);
    backdrop-filter: blur(10px);
    -webkit-backdrop-filter: blur(10px);
    color: rgba(255, 255, 255, 0.9);
    cursor: pointer;
    font-size: 14px;
    border-radius: 8px;
    transition: all 0.2s ease;
}

.tab-btn.active {
    background: rgba(255, 255, 255, 0.2);
    color: rgba(255, 255, 255, 0.95);
    border-color: rgba(255, 255, 255, 0.5);
}

.status-badge {
    padding: 4px 8px;
    border-radius: 8px;
    font-size: 12px;
    font-weight: bold;
    backdrop-filter: blur(10px);
    -webkit-backdrop-filter: blur(10px);
    border: 1px solid rgba(255, 255, 255, 0.2);
}

.status-generated { background: rgba(23, 162, 184, 0.3); color: rgba(23, 162, 184, 0.95); }
.status-finalized { background: rgba(40, 167, 69, 0.3); color: rgba(40, 167, 69, 0.95); }
.status-dispatched { background: rgba(0, 123, 255, 0.3); color: rgba(0, 123, 255, 0.95); }
.status-delivered { background: rgba(108, 117, 125, 0.3); color: rgba(255, 255, 255, 0.95); }
.status-cancelled { background: rgba(220, 53, 69, 0.3); color: rgba(220, 53, 69, 0.95); }

.badge {
    padding: 4px 8px;
    border-radius: 8px;
    font-size: 12px;
    font-weight: bold;
    backdrop-filter: blur(10px);
    -webkit-backdrop-filter: blur(10px);
    border: 1px solid rgba(255, 255, 255, 0.2);
}

.badge-primary { background: rgba(0, 123, 255, 0.3); color: rgba(0, 123, 255, 0.95); }
.badge-warning { background: rgba(255, 193, 7, 0.3); color: rgba(255, 193, 7, 0.95); }
.badge-info { background: rgba(23, 162, 184, 0.3); color: rgba(23, 162, 184, 0.95); }

.custom-item-row {
    padding: 10px;
    background: rgba(0, 0, 0, 0.3);
    border: 1px solid rgba(255, 255, 255, 0.2);
    border-radius: 8px;
}

/* ===== PRINT STYLES ===== */
@media print {
    /* Hide non-print elements */
    .card-header button,
    .form-group,
    form,
    .btn,
    input[type="date"],
    .alert,
    .tabs,
    .card-header input,
    .tab-btn,
    button[type="button"],
    button[type="submit"],
    .hide-on-print {
        display: none !important;
    }
    
    /* Aggressive whitespace removal */
    html, body {
        margin: 0 !important;
        padding: 0 !important;
        border: 0 !important;
    }
    
    /* Print layout - Remove excessive spacing */
    body {
        font-family: Arial, sans-serif;
        font-size: 13px;
        color: #000;
        background: white;
        margin: 0;
        padding: 0;
        line-height: 1.2;
    }
    
    * {
        margin: 0 !important;
        padding: 0 !important;
    }
    
    /* Remove header/footer margins - absolute minimum */
    @page {
        margin: 0 !important;
    }
    
    .card {
        page-break-inside: avoid;
        border: 1px solid #000;
        margin-top: 0 !important;
        margin-bottom: 5px !important;
        padding: 6px !important;
    }
    
    .card-header {
        display: block !important;
        background: #f5f5f5 !important;
        padding: 4px !important;
        border-bottom: 2px solid #000;
        margin-bottom: 4px !important;
    }
    
    .card-header h3,
    .card-header h4 {
        margin: 0 !important;
        padding: 0 !important;
        font-size: 14px;
        line-height: 1.15;
    }
    
    .card-header p {
        margin: 2px 0 !important;
        padding: 0 !important;
        font-size: 11px;
        line-height: 1.15;
    }
    
    /* Print tables */
    .table-container {
        margin: 0 !important;
        padding: 0 !important;
        page-break-inside: avoid;
    }
    
    table {
        width: 100% !important;
        border-collapse: collapse;
        font-size: 12px;
        margin: 3px 0 !important;
    }
    
    table thead {
        display: table-header-group;
        background: #e0e0e0 !important;
    }
    
    table th {
        background: #e0e0e0 !important;
        border: 1px solid #000;
        padding: 2px 3px !important;
        font-weight: bold;
        text-align: left;
        font-size: 11px;
    }
    
    table td {
        border: 1px solid #ccc;
        padding: 2px 3px !important;
        text-align: left;
        font-size: 11px;
    }
    
    table tr:nth-child(even) {
        background: #f9f9f9 !important;
    }
    
    /* Headers and sections */
    h5,
    h6 {
        margin: 3px 0 2px 0 !important;
        padding: 0 !important;
        font-size: 12px;
        font-weight: bold;
        border-bottom: 1px solid #ccc;
        padding-bottom: 0 !important;
    }
    
    /* Badge styles for print */
    .badge,
    .status-badge {
        border: 1px solid #000;
        padding: 1px 3px;
        display: inline-block;
        font-size: 10px;
        margin: 0;
    }
    
    /* Remove page breaks for specific elements */
    hr {
        page-break-after: avoid;
        border: none;
        border-top: 1px solid #ccc;
        margin: 2px 0 !important;
        height: 0;
    }
    
    /* List styles */
    ul {
        margin: 2px 0 !important;
        padding-left: 14px !important;
    }
    
    ul li {
        margin: 1px 0 !important;
        font-size: 11px;
    }
    
    /* Ensure content is visible */
    .badge-primary,
    .badge-warning,
    .badge-info {
        border: 1px solid #000 !important;
        background: white !important;
        color: black !important;
    }
    
    .status-generated,
    .status-finalized,
    .status-dispatched,
    .status-delivered,
    .status-cancelled {
        border: 1px solid #000 !important;
        background: white !important;
        color: black !important;
    }
}
</style>

<script>
function changeDate() {
    const date = document.getElementById('loadsheet-date').value;
    const mode = '<?php echo $view_mode; ?>';
    window.location.href = '?date=' + date + '&mode=' + mode;
}

function switchMode(mode) {
    const date = document.getElementById('loadsheet-date').value;
    window.location.href = '?date=' + date + '&mode=' + mode;
}

function confirmDelivered(loadsheetNo) {
    return confirm('Mark Load Sheet ' + loadsheetNo + ' as Delivered? This will lock returns for this load sheet and set all linked orders to delivered.');
}

// Select all bills checkbox
document.getElementById('select-all-bills')?.addEventListener('change', function() {
    const checkboxes = document.querySelectorAll('.bill-checkbox');
    checkboxes.forEach(cb => cb.checked = this.checked);
});

document.getElementById('select-all-manual')?.addEventListener('change', function() {
    const checkboxes = document.querySelectorAll('.manual-order-checkbox');
    checkboxes.forEach(cb => cb.checked = this.checked);
});

// Custom items management
function addCustomItem() {
    const container = document.getElementById('custom-items-container');
    const newRow = document.createElement('div');
    newRow.className = 'custom-item-row';
    newRow.innerHTML = `
        <div class="form-group" style="margin: 0;">
            <label style="color: rgba(255, 255, 255, 0.9);">Item Name *</label>
            <input type="text" name="custom_item_name[]" placeholder="e.g., Special Item" required>
        </div>
        <div class="form-group" style="margin: 0;">
            <label style="color: rgba(255, 255, 255, 0.9);">Quantity *</label>
            <input type="number" name="custom_item_quantity[]" step="0.01" min="0.01" placeholder="0" required>
        </div>
        <div class="form-group" style="margin: 0;">
            <label style="color: rgba(255, 255, 255, 0.9);">Unit</label>
            <input type="text" name="custom_item_unit[]" value="pcs" placeholder="pcs">
        </div>
        <div class="form-group" style="margin: 0;">
            <label style="color: rgba(255, 255, 255, 0.9);">Reason</label>
            <input type="text" name="custom_item_reason[]" placeholder="Why this item?">
        </div>
        <div>
            <button type="button" class="btn btn-danger btn-sm" onclick="removeCustomItem(this)">Remove</button>
        </div>
    `;
    container.appendChild(newRow);
    
    // Show remove buttons if more than one row
    updateRemoveButtons();
}

function removeCustomItem(btn) {
    btn.closest('.custom-item-row').remove();
    updateRemoveButtons();
}

function updateRemoveButtons() {
    const rows = document.querySelectorAll('.custom-item-row');
    rows.forEach((row, index) => {
        const removeBtn = row.querySelector('button');
        if (removeBtn) {
            removeBtn.style.display = rows.length > 1 ? 'block' : 'none';
        }
    });
}

// Initialize remove buttons visibility
updateRemoveButtons();

// Removed legacy inline Stock Return UI functions (addReturnItem/removeReturnItem/updateReturnRemoveButtons)

/**
 * Open modal to add bills to existing loadsheet
 */
function openAddBillsModal(loadsheet_id, selected_date) {
    const modal = document.getElementById('addBillsModal');
    document.getElementById('modal-loadsheet-id').value = loadsheet_id;
    document.getElementById('modal-selected-date').value = selected_date;
    
    // Fetch available bills
    const formData = new FormData();
    formData.append('action', 'get_available_bills');
    formData.append('date', selected_date);
    
    fetch('', {
        method: 'GET',
        headers: {
            'X-Requested-With': 'XMLHttpRequest'
        }
    })
    .catch(err => console.error('Error:', err));
    
    // Show modal by setting display
    modal.style.display = 'block';
}

/**
 * Close add bills modal
 */
function closeAddBillsModal() {
    document.getElementById('addBillsModal').style.display = 'none';
}

/**
 * Confirm delete loadsheet
 */
function confirmDeleteLoadSheet(loadsheet_id, loadsheet_no) {
    if (confirm('Are you sure you want to delete Load Sheet #' + loadsheet_no + '?\n\nAll bills linked to this load sheet will be restored to "Available" status in the Select Bills tab.\n\nThis action cannot be undone!')) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.innerHTML = `
            <input type="hidden" name="action" value="delete_loadsheet">
            <input type="hidden" name="loadsheet_id" value="${loadsheet_id}">
        `;
        document.body.appendChild(form);
        form.submit();
    }
}

// Close modal when clicking outside of it
window.onclick = function(event) {
    const modal = document.getElementById('addBillsModal');
    if (event.target == modal) {
        modal.style.display = 'none';
    }
}
</script>

<!-- Modal for Returning Products -->
<div id="returnProductsModal" class="modal" style="display: none; position: fixed; z-index: 1000; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.5); overflow: auto;">
    <div class="modal-content" style="background: linear-gradient(135deg, rgba(12,30,71,0.3) 0%, rgba(30,58,138,0.3) 30%, rgba(239,68,68,0.3) 70%, rgba(153,27,27,0.3) 100%); backdrop-filter: blur(20px); -webkit-backdrop-filter: blur(20px); margin: 5% auto; padding: 20px; border: 1px solid rgba(255, 255, 255, 0.3); border-radius: 12px; width: 90%; max-width: 800px; max-height: 80vh; overflow-y: auto;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
            <h3 style="margin: 0; color: rgba(255, 255, 255, 0.95);">🔄 Return Products from Loadsheet</h3>
            <button type="button" class="btn btn-secondary" onclick="closeReturnModal()" style="font-size: 24px; padding: 0 10px; line-height: 1;">×</button>
        </div>
        
        <form id="returnProductsForm" style="margin-bottom: 20px;">
            <input type="hidden" id="return-modal-loadsheet-id" value="">
            
            <!-- Bill Selector -->
            <div class="form-group" style="margin-bottom: 20px;">
                <label for="return-modal-bill-id" style="font-weight: bold; display: block; margin-bottom: 8px; color: rgba(255, 255, 255, 0.95);">📄 Return Bill Is From (Which Bill):</label>
                <select id="return-modal-bill-id" style="width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 4px; font-size: 14px;" required>
                    <option value="">Select Bill/Order...</option>
                </select>
                <small style="color: rgba(255, 255, 255, 0.7); display: block; margin-top: 5px;">Select the bill from which products are being returned</small>
            </div>
            
            <!-- Return Items -->
            <div style="margin-bottom: 20px;">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px;">
                    <label style="font-weight: bold; display: block; color: rgba(255, 255, 255, 0.95);">📦 Products to Return:</label>
                    <button type="button" class="btn btn-sm" onclick="addReturnProductRow()" style="background: #4CAF50; color: white; padding: 5px 15px; border: none; border-radius: 4px; cursor: pointer; font-size: 12px;">+ Add Product</button>
                </div>
                <div id="return-products-container" style="border: 1px solid rgba(255, 255, 255, 0.2); border-radius: 8px; padding: 10px; background: rgba(0, 0, 0, 0.3);">
                    <div class="return-product-row" style="display: grid; grid-template-columns: 2fr 1.2fr 1fr 2fr auto; gap: 10px; margin-bottom: 10px; align-items: end;">
                        <div class="form-group" style="margin: 0;">
                            <label style="font-size: 12px; font-weight: bold; color: rgba(255, 255, 255, 0.9);">Product</label>
                            <select class="return-product-id" style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;" required>
                                <option value="">Select Product</option>
                            </select>
                        </div>
                        <div class="form-group" style="margin: 0;">
                            <label style="font-size: 12px; font-weight: bold; color: rgba(255, 255, 255, 0.9);">Batch No</label>
                            <select class="return-batch" style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
                                <option value="">Select Batch</option>
                            </select>
                        </div>
                        <div class="form-group" style="margin: 0;">
                            <label style="font-size: 12px; font-weight: bold; color: rgba(255, 255, 255, 0.9);">Return Qty</label>
                            <input type="number" class="return-qty" step="0.01" min="0.01" placeholder="0" style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;" required>
                        </div>
                        <div class="form-group" style="margin: 0;">
                            <label style="font-size: 12px; font-weight: bold; color: rgba(255, 255, 255, 0.9);">Reason</label>
                            <input type="text" class="return-reason" placeholder="Why returning?" style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
                        </div>
                        <div>
                            <button type="button" class="btn btn-danger" onclick="removeReturnProductRow(this)" style="padding: 8px 12px; font-size: 12px; background: #f44336; color: white; border: none; border-radius: 4px; cursor: pointer;">Remove</button>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Submit Buttons -->
            <div style="display: flex; gap: 10px; justify-content: flex-end;">
                <button type="button" class="btn btn-secondary" onclick="closeReturnModal()" style="padding: 10px 20px; background: #999; color: white; border: none; border-radius: 4px; cursor: pointer;">Cancel</button>
                <button type="button" class="btn btn-primary" onclick="submitReturnForm()" style="padding: 10px 20px; background: #2196F3; color: white; border: none; border-radius: 4px; cursor: pointer;">✅ Submit Return</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal for Adding Bills to Loadsheet -->
<div id="addBillsModal" class="modal" style="display: none; position: fixed; z-index: 1000; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.5); overflow: auto;">
    <div class="modal-content" style="background: linear-gradient(135deg, rgba(12,30,71,0.3) 0%, rgba(30,58,138,0.3) 30%, rgba(239,68,68,0.3) 70%, rgba(153,27,27,0.3) 100%); backdrop-filter: blur(20px); -webkit-backdrop-filter: blur(20px); margin: 5% auto; padding: 20px; border: 1px solid rgba(255, 255, 255, 0.3); border-radius: 12px; width: 90%; max-width: 800px; max-height: 80vh; overflow-y: auto;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
            <h3 style="margin: 0; color: rgba(255, 255, 255, 0.95);">📦 Add More Bills to Loadsheet</h3>
            <button type="button" class="btn btn-secondary" onclick="closeAddBillsModal()" style="font-size: 24px; padding: 0 10px; line-height: 1;">×</button>
        </div>
        
        <form method="POST" action="">
            <input type="hidden" name="action" value="add_bills_to_loadsheet">
            <input type="hidden" name="loadsheet_id" id="modal-loadsheet-id">
            <input type="hidden" name="selected_date" id="modal-selected-date">
            
            <p style="color: rgba(255, 255, 255, 0.8); margin-bottom: 15px;">Select bills to add to this loadsheet. Products will be aggregated (if product already exists, quantity will be updated).</p>
            
            <div class="table-container" style="max-height: 400px; overflow-y: auto; border: 1px solid rgba(255, 255, 255, 0.2); margin-bottom: 20px; background: rgba(0, 0, 0, 0.3); border-radius: 8px;">
                <table style="width: 100%; border-collapse: collapse;">
                    <thead style="position: sticky; top: 0; background: rgba(0, 0, 0, 0.7);">
                        <tr>
                            <th style="padding: 10px; text-align: left; border-bottom: 2px solid rgba(255, 255, 255, 0.2); width: 40px; color: rgba(255, 255, 255, 0.95);">
                                <input type="checkbox" id="select-all-bills-modal" onclick="selectAllBillsModal(this)">
                            </th>
                            <th style="padding: 10px; text-align: left; border-bottom: 2px solid rgba(255, 255, 255, 0.2); color: rgba(255, 255, 255, 0.95);">Bill #</th>
                            <th style="padding: 10px; text-align: left; border-bottom: 2px solid rgba(255, 255, 255, 0.2); color: rgba(255, 255, 255, 0.95);">Customer</th>
                            <th style="padding: 10px; text-align: left; border-bottom: 2px solid rgba(255, 255, 255, 0.2); color: rgba(255, 255, 255, 0.95);">Amount</th>
                            <th style="padding: 10px; text-align: left; border-bottom: 2px solid rgba(255, 255, 255, 0.2); color: rgba(255, 255, 255, 0.95);">Items</th>
                        </tr>
                    </thead>
                    <tbody id="modal-bills-list">
                        <tr>
                            <td colspan="5" style="padding: 20px; text-align: center; color: rgba(255, 255, 255, 0.7);">Loading bills...</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            
            <div style="display: flex; gap: 10px; justify-content: flex-end;">
                <button type="button" class="btn btn-secondary" onclick="closeAddBillsModal()">Cancel</button>
                <button type="submit" class="btn btn-success" id="add-bills-submit-btn">✓ Add Selected Bills</button>
            </div>
        </form>
    </div>
</div>

<script>
/**
 * Load and display available bills in modal
 */
function loadAvailableBillsInModal(loadsheet_id, selected_date) {
    // This will be loaded via AJAX when the modal opens
    const billsListContainer = document.getElementById('modal-bills-list');
    billsListContainer.innerHTML = '';
    
    // Fetch available bills using AJAX
    const xhr = new XMLHttpRequest();
    xhr.open('POST', '', true);
    xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
    xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
    
    xhr.onload = function() {
        if (xhr.status === 200) {
            const html = xhr.responseText;
            billsListContainer.innerHTML = html;
        }
    };
    
    xhr.send('action=fetch_available_bills&date=' + encodeURIComponent(selected_date) + '&loadsheet_id=' + loadsheet_id);
}

/**
 * Select/deselect all bills in modal
 */
function selectAllBillsModal(checkbox) {
    const billCheckboxes = document.querySelectorAll('#modal-bills-list input[type="checkbox"]');
    billCheckboxes.forEach(cb => cb.checked = checkbox.checked);
}

// Override openAddBillsModal to load bills
const originalOpenAddBillsModal = openAddBillsModal;
openAddBillsModal = function(loadsheet_id, selected_date) {
    const modal = document.getElementById('addBillsModal');
    document.getElementById('modal-loadsheet-id').value = loadsheet_id;
    document.getElementById('modal-selected-date').value = selected_date;
    modal.style.display = 'block';
    
    // Load available bills
    loadAvailableBillsInModal(loadsheet_id, selected_date);
};

/**
 * Open modal for product returns
 */
function openReturnModal(loadsheet_id, orders, products) {
    try {
        console.log('Opening return modal', loadsheet_id, orders, products);
        const modal = document.getElementById('returnProductsModal');
        if (!modal) {
            console.error('Modal not found');
            alert('Error: Return modal not found');
            return;
        }
        
        document.getElementById('return-modal-loadsheet-id').value = loadsheet_id;
        
        // Store products globally for use when adding rows
        window.loadsheetProducts = products || [];
        console.log('Stored products:', window.loadsheetProducts);
        
        // Populate bill selector
        const billSelect = document.getElementById('return-modal-bill-id');
        billSelect.innerHTML = '<option value="">Select Bill/Order...</option>';
        if (orders && orders.length > 0) {
            orders.forEach(order => {
                const opt = document.createElement('option');
                opt.value = order.id;
                opt.textContent = order.order_number + ' - ' + order.customer_name;
                billSelect.appendChild(opt);
            });
        }
        
        // Populate first product row dropdown
        const firstProductSelect = document.querySelector('.return-product-id');
        const firstBatchSelect = document.querySelector('.return-batch');
        if (firstProductSelect) {
            populateProductDropdown(firstProductSelect, products);
            firstProductSelect.addEventListener('change', () => {
                console.log('Product selected:', firstProductSelect.value);
                populateBatchDropdown(firstBatchSelect, firstProductSelect.value, products);
            });
            // If a product is already selected (prefilled), sync batch dropdown
            if (firstProductSelect.value) {
                populateBatchDropdown(firstBatchSelect, firstProductSelect.value, products);
            }
        }
        
        modal.style.display = 'block';
    } catch (error) {
        console.error('Error opening return modal:', error);
        alert('Error opening return modal: ' + error.message);
    }
}

/**
 * Close return products modal
 */
function closeReturnModal() {
    document.getElementById('returnProductsModal').style.display = 'none';
}

/**
 * Submit return form
 */
function submitReturnForm() {
    const form = document.getElementById('returnProductsForm');
    const billId = document.getElementById('return-modal-bill-id').value;
    const loadsheetId = document.getElementById('return-modal-loadsheet-id').value;
    
    if (!billId) {
        alert('Please select a bill');
        return;
    }
    
    const returnItems = [];
    const productRows = form.querySelectorAll('.return-product-row');
    let hasItems = false;
    
    productRows.forEach(row => {
        const productId = row.querySelector('.return-product-id').value;
        const qty = parseFloat(row.querySelector('.return-qty').value) || 0;
        const reason = row.querySelector('.return-reason').value;
        const batchNo = row.querySelector('.return-batch') ? row.querySelector('.return-batch').value : '';
        
        if (productId && qty > 0) {
            returnItems.push({
                product_id: productId,
                quantity: qty,
                reason: reason,
                batch_number: batchNo
            });
            hasItems = true;
        }
    });
    
    if (!hasItems) {
        alert('Please add at least one product to return');
        return;
    }
    
    // Submit form
    const formData = new FormData();
    formData.append('action', 'return_products_from_loadsheet');
    formData.append('loadsheet_id', loadsheetId);
    formData.append('bill_id', billId);
    formData.append('return_items', JSON.stringify(returnItems));
    
    console.log('Submitting return with data:', {
        loadsheet_id: loadsheetId,
        bill_id: billId,
        items: returnItems
    });
    
    fetch('', {
        method: 'POST',
        body: formData
    })
    .then(resp => resp.text())
    .then(data => {
        console.log('Server response:', data);
        closeReturnModal();
        alert('Return submitted successfully! Page will reload.');
        // Reload page to show updates
        window.location.reload();
    })
    .catch(err => {
        console.error('Error:', err);
        alert('Error submitting return: ' + err.message);
    });
}

function getLoadsheetProducts(loadsheet_id) {
    return window.loadsheetProducts || [];
}

function populateProductDropdown(selectElement, products) {
    if (!selectElement) return;
    selectElement.innerHTML = '<option value="">Select Product</option>';
    if (products && products.length > 0) {
        products.forEach(p => {
            if (p.available > 0) {
                const opt = document.createElement('option');
                opt.value = p.id;
                opt.textContent = p.name + ' (Available: ' + parseFloat(p.available).toFixed(2) + ')';
                opt.dataset.batches = JSON.stringify(p.batches || []);
                selectElement.appendChild(opt);
            }
        });
    }
}

function populateBatchDropdown(batchSelect, productId, products) {
    console.log('populateBatchDropdown called', {productId, products});
    if (!batchSelect) {
        console.log('No batch select element');
        return;
    }
    batchSelect.innerHTML = '<option value="">Select Batch</option>';
    const product = (products || []).find(p => String(p.id) === String(productId));
    console.log('Found product:', product);
    const batches = product && Array.isArray(product.batches) ? product.batches : [];
    console.log('Batches for product:', batches);
    batches.forEach(bn => {
        const opt = document.createElement('option');
        opt.value = bn;
        opt.textContent = bn;
        batchSelect.appendChild(opt);
    });
    console.log('Batch dropdown populated with', batchSelect.options.length - 1, 'batches');
    // Auto-select first batch if available
    const firstOption = batchSelect.options.length > 1 ? batchSelect.options[1] : null;
    if (firstOption) {
        batchSelect.value = firstOption.value;
    }
}

function addReturnProductRow() {
    const container = document.getElementById('return-products-container');
    const products = window.loadsheetProducts || [];
    const row = document.createElement('div');
    row.className = 'return-product-row';
    row.style.cssText = 'display: grid; grid-template-columns: 2fr 1.2fr 1fr 2fr auto; gap: 10px; margin-bottom: 10px; align-items: end; padding-top: 10px; border-top: 1px solid #ccc;';
    row.innerHTML = '<div style="margin: 0;"><select class="return-product-id" style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;" required><option value="">Select Product</option></select></div><div style="margin: 0;"><select class="return-batch" style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;"><option value="">Select Batch</option></select></div><div style="margin: 0;"><input type="number" class="return-qty" step="0.01" min="0.01" placeholder="0" style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;" required></div><div style="margin: 0;"><input type="text" class="return-reason" placeholder="Why returning?" style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;"></div><div><button type="button" onclick="removeReturnProductRow(this)" style="padding: 8px 12px; font-size: 12px; background: #f44336; color: white; border: none; border-radius: 4px; cursor: pointer;">Remove</button></div>';
    container.appendChild(row);
    const selectElement = row.querySelector('.return-product-id');
    const batchSelect = row.querySelector('.return-batch');
    populateProductDropdown(selectElement, products);
    selectElement.addEventListener('change', () => {
        populateBatchDropdown(batchSelect, selectElement.value, products);
    });
    // Auto-populate batch dropdown if a default product is preselected later
    if (selectElement.value) {
        populateBatchDropdown(batchSelect, selectElement.value, products);
    }
}

function removeReturnProductRow(btn) {
    btn.closest('.return-product-row').remove();
}

// Close modal when clicking outside of it
window.addEventListener('click', function(event) {
    const returnModal = document.getElementById('returnProductsModal');
    if (event.target === returnModal) {
        closeReturnModal();
    }
});

// Attach event listeners to Return Products buttons
document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('.return-products-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            const loadsheetId = parseInt(this.dataset.loadsheetId);
            const orders = JSON.parse(this.dataset.orders);
            const products = JSON.parse(this.dataset.products);
            openReturnModal(loadsheetId, orders, products);
        });
    });
});
</script>

<script>
// Print only the selected loadsheet card and strip non-item sections
function printLoadSheet(loadsheetId) {
    const card = document.getElementById(`loadsheet-card-${loadsheetId}`);
    if (!card) { window.print(); return; }

    // Clone the loadsheet card
    const clone = card.cloneNode(true);
    
    // Find the main content area inside the card (the div after header)
    const headerEl = clone.querySelector('.card-header');
    let contentEl = null;
    if (headerEl) {
        contentEl = headerEl.nextElementSibling; // typically the content wrapper div
    }

    // Attempt to locate the 'Items Details' heading and the following items table container
    let itemsHeading = null;
    let itemsTable = null;
    clone.querySelectorAll('h5').forEach(h => {
        if (h.textContent.trim().toLowerCase() === 'items details') {
            itemsHeading = h;
            const next = h.nextElementSibling;
            if (next && next.classList && next.classList.contains('table-container')) {
                itemsTable = next;
            }
        }
    });

    // Strip all non-item sections: actions, stock statistics, stock return, buttons/forms
    clone.querySelectorAll('.hide-on-print').forEach(el => el.remove());
    const actions = clone.querySelector(`#loadsheet-actions-${loadsheetId}`);
    if (actions) actions.remove();
    clone.querySelectorAll('.btn, form, button').forEach(el => el.remove());
    // Remove any h5/h6 that are not 'Items Details'
    clone.querySelectorAll('h5, h6').forEach(h => {
        const txt = h.textContent.trim().toLowerCase();
        if (txt !== 'items details') {
            h.remove();
        }
    });
    // Remove preceding and following <hr> elements to avoid extra lines
    clone.querySelectorAll('hr').forEach(hr => hr.remove());

    // If we located items heading and table, rebuild the content to include only those
    if (itemsHeading && itemsTable && contentEl) {
        const newContent = document.createElement('div');
        newContent.style.padding = '6px';
        // Move the existing nodes into new content
        newContent.appendChild(itemsHeading);
        newContent.appendChild(itemsTable);
        // Replace content area with the clean content
        contentEl.replaceWith(newContent);
    }

    // Open a new window for clean printing
    const w = window.open('', '_blank');
    if (!w) { window.print(); return; }
    w.document.open();
    w.document.write(`<!DOCTYPE html>
    <html><head>
        <meta charset="utf-8">
        <title>Loadsheet ${loadsheetId} - Print</title>
        <style>
            @page { margin: 0; }
            html, body { margin: 0; padding: 0; }
            body { font-family: Arial, sans-serif; font-size: 13px; line-height: 1.2; }
            .card { border: 1px solid #000; margin: 0; padding: 6px; }
            .card-header { background: #f5f5f5; padding: 4px; border-bottom: 2px solid #000; margin-bottom: 4px; }
            .table-container { margin: 0; padding: 0; }
            table { width: 100%; border-collapse: collapse; font-size: 12px; margin: 3px 0; }
            thead { display: table-header-group; background: #e0e0e0; }
            th { background: #e0e0e0; border: 1px solid #000; padding: 2px 3px; font-weight: bold; text-align: left; font-size: 11px; }
            td { border: 1px solid #ccc; padding: 2px 3px; text-align: left; font-size: 11px; }
            h5, h6 { margin: 3px 0 2px 0; font-size: 12px; font-weight: bold; border-bottom: 1px solid #ccc; }
        </style>
    </head><body></body></html>`);
    w.document.close();
    // Insert the cleaned card
    w.document.body.appendChild(clone);
    // Trigger print and close
    w.focus();
    w.print();
    w.close();
}

// Print all (existing behavior via window.print), but ensure no blank first page
function printAll() {
    window.print();
}
</script>

<?php 
closeDBConnection($conn);
include '../includes/footer.php'; 
?>
