<?php
/**
 * Batch Management Page
 * Track product batches for FIFO, profit analysis, and supplier tracking
 */

require_once '../config/config.php';
requireLogin();
$page_title = 'Batch Management';
$conn = getDBConnection();

$message = '';
$message_type = '';

// Handle add batch
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = sanitizeInput($_POST['action']);
    
    if ($action === 'add_batch') {
        // Handle multiple products
        $product_ids = $_POST['product_id'] ?? [];
        $batch_numbers = $_POST['batch_number'] ?? [];
        $cost_prices = $_POST['cost_price'] ?? [];
        $purchase_prices = $_POST['purchase_price'] ?? [];
        $quantities = $_POST['quantity_received'] ?? [];
        $arrival_dates = $_POST['arrival_date'] ?? [];
        $expiry_dates = $_POST['expiry_date'] ?? [];
        $supplier_ids = $_POST['supplier_id'] ?? [];
        $notes_array = $_POST['notes'] ?? [];
        $user_id = $_SESSION['user_id'];
        
        $success_count = 0;
        $error_messages = [];
        
        // Start transaction
        mysqli_begin_transaction($conn);
        
        try {
            for ($i = 0; $i < count($product_ids); $i++) {
                $product_id = intval($product_ids[$i]);
                $batch_number = sanitizeInput($batch_numbers[$i]);
                $cost_price = floatval($cost_prices[$i]);
                $purchase_price = !empty($purchase_prices[$i]) ? floatval($purchase_prices[$i]) : null;
                $quantity = intval($quantities[$i]);
                $arrival_date = sanitizeInput($arrival_dates[$i]);
                $expiry_date = !empty($expiry_dates[$i]) ? sanitizeInput($expiry_dates[$i]) : null;
                $supplier_id = !empty($supplier_ids[$i]) ? intval($supplier_ids[$i]) : null;
                $notes = isset($notes_array[$i]) ? sanitizeInput($notes_array[$i]) : '';
                
                // Skip empty rows
                if (empty($product_id) || empty($batch_number) || empty($cost_price) || empty($quantity)) {
                    continue;
                }
                
                // Check if batch number already exists
                $check_stmt = mysqli_prepare($conn, "SELECT id FROM product_batches WHERE batch_number = ?");
                mysqli_stmt_bind_param($check_stmt, "s", $batch_number);
                mysqli_stmt_execute($check_stmt);
                $check_result = mysqli_stmt_get_result($check_stmt);
                
                if (mysqli_num_rows($check_result) > 0) {
                    $error_messages[] = "Batch number '$batch_number' already exists";
                    mysqli_stmt_close($check_stmt);
                    continue;
                }
                mysqli_stmt_close($check_stmt);
                
                // Handle NULL supplier_id - use 0 if not provided (supplier field is optional)
                $supplier_id_value = $supplier_id ?? 0;
                
                // Insert batch with purchase_price
                $insert_stmt = mysqli_prepare($conn, 
                    "INSERT INTO product_batches (product_id, batch_number, supplier_id, cost_price, purchase_price, quantity_received, quantity_available, arrival_date, expiry_date, notes, created_by) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                
                mysqli_stmt_bind_param($insert_stmt, "isiddiiissi", 
                    $product_id, $batch_number, $supplier_id_value, $cost_price, $purchase_price, $quantity, $quantity, 
                    $arrival_date, $expiry_date, $notes, $user_id);
                
                if (mysqli_stmt_execute($insert_stmt)) {
                    // Update product total stock
                    $update_stmt = mysqli_prepare($conn, 
                        "UPDATE products SET stock_quantity = stock_quantity + ? WHERE id = ?");
                    mysqli_stmt_bind_param($update_stmt, "ii", $quantity, $product_id);
                    mysqli_stmt_execute($update_stmt);
                    mysqli_stmt_close($update_stmt);
                    
                    $success_count++;
                } else {
                    $error_messages[] = "Error adding batch '$batch_number': " . mysqli_error($conn);
                }
                mysqli_stmt_close($insert_stmt);
            }
            
            // Commit transaction
            mysqli_commit($conn);
            
            if ($success_count > 0) {
                $message = "$success_count batch(es) added successfully. Stock updated.";
                if (count($error_messages) > 0) {
                    $message .= " Errors: " . implode(", ", $error_messages);
                }
                $message_type = 'success';
            } else {
                $message = 'No batches added. ' . implode(", ", $error_messages);
                $message_type = 'error';
            }
        } catch (Exception $e) {
            // Rollback on error
            mysqli_rollback($conn);
            $message = 'Error processing batches: ' . $e->getMessage();
            $message_type = 'error';
        }
    }
}

// Get all batches with product and supplier info
$batches_query = "SELECT 
    pb.*, 
    p.name as product_name, 
    p.sku, 
    s.name as supplier_name
FROM product_batches pb
LEFT JOIN products p ON pb.product_id = p.id
LEFT JOIN suppliers s ON pb.supplier_id = s.id
WHERE pb.status = 'active'
ORDER BY pb.arrival_date DESC";

$batches_result = mysqli_query($conn, $batches_query);

// Get all products
$products_query = "SELECT id, name, sku, stock_quantity FROM products WHERE status = 'active' ORDER BY name";
$products_result = mysqli_query($conn, $products_query);

// Get all suppliers
$suppliers_query = "SELECT id, name FROM suppliers WHERE status = 'active' ORDER BY name";
$suppliers_result = mysqli_query($conn, $suppliers_query);

include '../includes/header.php';
?>
<link rel="stylesheet" href="../assets/css/bill_styles.css">

<div style="max-width: 1400px; margin: 0 auto; padding: 20px;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px;">
        <h1 style="margin: 0; font-size: 28px; font-weight: 700; color: rgba(255, 255, 255, 0.95);">📦 Batch Management</h1>
        <button onclick="openBatchModal()" class="btn-action btn-primary-action" style="padding: 12px 24px; font-size: 15px;">
            ➕ Add New Batch
        </button>
    </div>

    <?php if($message): ?>
        <div class="alert alert-<?php echo $message_type; ?>" style="margin-bottom: 20px; padding: 15px 20px; border-radius: 8px;">
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php endif; ?>

    <!-- Batch List -->
    <div style="background: linear-gradient(135deg, rgba(12, 30, 71, 0.3) 0%, rgba(30, 58, 138, 0.3) 30%, rgba(239, 68, 68, 0.3) 70%, rgba(153, 27, 27, 0.3) 100%); backdrop-filter: blur(20px); -webkit-backdrop-filter: blur(20px); border: 1px solid rgba(255, 255, 255, 0.2); border-radius: 16px; padding: 20px; box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);">
        <table style="width: 100%; border-collapse: collapse; background: rgba(0, 0, 0, 0.5);">
            <thead>
                <tr style="border-bottom: 2px solid rgba(255, 255, 255, 0.2); background: rgba(0, 0, 0, 0.7);">
                    <th style="padding: 12px; text-align: left; font-weight: 600; font-size: 14px; color: rgba(255, 255, 255, 0.95);">Batch No</th>
                    <th style="padding: 12px; text-align: left; font-weight: 600; font-size: 14px; color: rgba(255, 255, 255, 0.95);">Product</th>
                    <th style="padding: 12px; text-align: left; font-weight: 600; font-size: 14px; color: rgba(255, 255, 255, 0.95);">Supplier</th>
                    <th style="padding: 12px; text-align: center; font-weight: 600; font-size: 14px; color: rgba(255, 255, 255, 0.95);">Trade Price (TP)</th>
                    <th style="padding: 12px; text-align: center; font-weight: 600; font-size: 14px; color: rgba(255, 255, 255, 0.95);">Received</th>
                    <th style="padding: 12px; text-align: center; font-weight: 600; font-size: 14px; color: rgba(255, 255, 255, 0.95);">Available</th>
                    <th style="padding: 12px; text-align: center; font-weight: 600; font-size: 14px; color: rgba(255, 255, 255, 0.95);">Arrival</th>
                    <th style="padding: 12px; text-align: center; font-weight: 600; font-size: 14px; color: rgba(255, 255, 255, 0.95);">Expiry</th>
                    <th style="padding: 12px; text-align: center; font-weight: 600; font-size: 14px; color: rgba(255, 255, 255, 0.95);">Profit/Unit</th>
                </tr>
            </thead>
            <tbody>
                <?php while($batch = mysqli_fetch_assoc($batches_result)): 
                    // Profit = Trade Price (cost_price) - Purchase Price
                    $trade_price = floatval($batch['cost_price']);
                    $purchase_price = floatval($batch['purchase_price'] ?? 0);
                    $profit_per_unit = $trade_price - $purchase_price;
                    $days_until_expiry = '';
                    $expiry_class = '';
                    
                    if ($batch['expiry_date']) {
                        $expiry = new DateTime($batch['expiry_date']);
                        $today = new DateTime(date('Y-m-d'));
                        $diff = $today->diff($expiry);
                        $days = $diff->days;
                        
                        if ($diff->invert == 1) {
                            $days_until_expiry = '⚠️ Expired ' . abs($days) . 'd ago';
                            $expiry_class = 'style="background-color: #fee2e2; color: #991b1b;"';
                        } elseif ($days <= 7) {
                            $days_until_expiry = '⏰ ' . $days . ' days left';
                            $expiry_class = 'style="background-color: #fef3c7; color: #92400e;"';
                        } else {
                            $days_until_expiry = '✅ ' . $days . ' days left';
                        }
                    }
                ?>
                <tr style="border-bottom: 1px solid rgba(255, 255, 255, 0.1);">
                    <td style="padding: 12px; font-weight: 600; color: rgba(255, 255, 255, 0.95);"><?php echo htmlspecialchars($batch['batch_number']); ?></td>
                    <td style="padding: 12px; color: rgba(255, 255, 255, 0.9);">
                        <div><?php echo htmlspecialchars($batch['product_name']); ?></div>
                        <div style="font-size: 12px; color: rgba(255, 255, 255, 0.7);"><?php echo htmlspecialchars($batch['sku']); ?></div>
                    </td>
                    <td style="padding: 12px; color: rgba(255, 255, 255, 0.8);"><?php echo htmlspecialchars($batch['supplier_name'] ?? 'N/A'); ?></td>
                    <td style="padding: 12px; text-align: center; color: rgba(255, 255, 255, 0.9);">Rs <?php echo number_format($batch['cost_price'], 2); ?></td>
                    <td style="padding: 12px; text-align: center; color: rgba(255, 255, 255, 0.9);"><?php echo intval($batch['quantity_received']); ?></td>
                    <td style="padding: 12px; text-align: center; font-weight: 600; color: rgba(255, 255, 255, 0.95);"><?php echo intval($batch['quantity_available']); ?></td>
                    <td style="padding: 12px; text-align: center; color: rgba(255, 255, 255, 0.8); font-size: 13px;"><?php echo formatDate($batch['arrival_date']); ?></td>
                    <td style="padding: 12px; text-align: center; font-size: 13px;" <?php echo $expiry_class; ?>>
                        <?php if($batch['expiry_date']): ?>
                            <div><?php echo formatDate($batch['expiry_date']); ?></div>
                            <div style="font-size: 11px; margin-top: 4px;"><?php echo $days_until_expiry; ?></div>
                        <?php else: ?>
                            <span style="color: #9ca3af;">No expiry</span>
                        <?php endif; ?>
                    </td>
                    <td style="padding: 12px; text-align: center; font-weight: 600;">
                        <span style="background: <?php echo $profit_per_unit > 0 ? '#dcfce7' : '#fee2e2'; ?>; color: <?php echo $profit_per_unit > 0 ? '#166534' : '#991b1b'; ?>; padding: 4px 8px; border-radius: 4px; display: inline-block;">
                            Rs <?php echo number_format($profit_per_unit, 2); ?>
                        </span>
                    </td>
                </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Add Batch Modal -->
<div id="batch-modal" class="batch-modal">
    <div id="batch-modal-backdrop" class="batch-modal-backdrop"></div>
    <div class="batch-modal-content">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
            <h2 style="margin: 0; font-size: 22px; font-weight: 700;">Add New Batch</h2>
        </div>

        <form method="POST" id="batch-form">
            <input type="hidden" name="action" value="add_batch">
            
            <!-- Products Container -->
            <div id="products-container" style="margin-bottom: 20px;">
                <div class="product-batch-row" style="background: #f9fafb; border: 1px solid #e5e7eb; border-radius: 8px; padding: 16px; margin-bottom: 16px;">
                    <div style="display: grid; gap: 16px;">
                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                            <div class="form-group">
                                <label style="display: block; margin-bottom: 8px; font-weight: 600; color: #374151; font-size: 13px;">Product *</label>
                                <div style="position: relative;">
                                    <input type="text" class="batch-product-search" placeholder="Type SKU or Product Name..." autocomplete="off" style="width: 100%; padding: 10px; border: 1.5px solid #d1d5db; border-radius: 8px; font-size: 14px;">
                                    <input type="hidden" name="product_id[]" class="batch-product-id" required>
                                    <div class="batch-product-dropdown" style="display: none; position: absolute; z-index: 1000; background: white; border: 1px solid #d1d5db; border-radius: 6px; max-height: 300px; overflow-y: auto; min-width: 400px; box-shadow: 0 4px 6px rgba(0,0,0,0.1); margin-top: 2px;"></div>
                                    <select style="display:none;" class="batch-product-data">
                                        <option value="">Select Product</option>
                                        <?php 
                                        mysqli_data_seek($products_result, 0);
                                        while($prod = mysqli_fetch_assoc($products_result)): 
                                        ?>
                                            <option value="<?php echo $prod['id']; ?>" 
                                                data-id="<?php echo $prod['id']; ?>"
                                                data-sku="<?php echo htmlspecialchars($prod['sku']); ?>"
                                                data-name="<?php echo htmlspecialchars($prod['name']); ?>">
                                                <?php echo htmlspecialchars($prod['name']); ?> (<?php echo htmlspecialchars($prod['sku']); ?>)
                                            </option>
                                        <?php endwhile; ?>
                                    </select>
                                </div>
                            </div>

                            <div class="form-group">
                                <label style="display: block; margin-bottom: 8px; font-weight: 600; color: #374151; font-size: 13px;">Batch Number *</label>
                                <input type="text" name="batch_number[]" placeholder="e.g., BATCH-001" required style="width: 100%; padding: 10px; border: 1.5px solid #d1d5db; border-radius: 8px; font-size: 14px;">
                            </div>
                        </div>

                        <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 16px;">
                            <div class="form-group">
                                <label style="display: block; margin-bottom: 8px; font-weight: 600; color: #374151; font-size: 13px;">Supplier</label>
                                <select name="supplier_id[]" style="width: 100%; padding: 10px; border: 1.5px solid #d1d5db; border-radius: 8px; font-size: 14px;">
                                    <option value="">Select Supplier</option>
                                    <?php 
                                    mysqli_data_seek($suppliers_result, 0);
                                    while($supp = mysqli_fetch_assoc($suppliers_result)): 
                                    ?>
                                        <option value="<?php echo $supp['id']; ?>">
                                            <?php echo htmlspecialchars($supp['name']); ?>
                                        </option>
                                    <?php endwhile; ?>
                                </select>
                            </div>

                            <div class="form-group">
                                <label style="display: block; margin-bottom: 8px; font-weight: 600; color: #374151; font-size: 13px;">Trade Price (TP) *</label>
                                <input type="number" name="cost_price[]" placeholder="0.00" step="0.01" min="0" required style="width: 100%; padding: 10px; border: 1.5px solid #d1d5db; border-radius: 8px; font-size: 14px;">
                            </div>

                            <div class="form-group">
                                <label style="display: block; margin-bottom: 8px; font-weight: 600; color: #374151; font-size: 13px;">Purchase Price</label>
                                <input type="number" name="purchase_price[]" placeholder="Optional" step="0.01" min="0" style="width: 100%; padding: 10px; border: 1.5px solid #d1d5db; border-radius: 8px; font-size: 14px;">
                            </div>
                        </div>

                        <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 16px;">
                            <div class="form-group">
                                <label style="display: block; margin-bottom: 8px; font-weight: 600; color: #374151; font-size: 13px;">Quantity Received *</label>
                                <input type="number" name="quantity_received[]" placeholder="0" min="1" required style="width: 100%; padding: 10px; border: 1.5px solid #d1d5db; border-radius: 8px; font-size: 14px;">
                            </div>

                            <div class="form-group">
                                <label style="display: block; margin-bottom: 8px; font-weight: 600; color: #374151; font-size: 13px;">Arrival Date *</label>
                                <input type="date" name="arrival_date[]" value="<?php echo date('Y-m-d'); ?>" required style="width: 100%; padding: 10px; border: 1.5px solid #d1d5db; border-radius: 8px; font-size: 14px;">
                            </div>

                            <div class="form-group">
                                <label style="display: block; margin-bottom: 8px; font-weight: 600; color: #374151; font-size: 13px;">Expiry Date</label>
                                <input type="date" name="expiry_date[]" style="width: 100%; padding: 10px; border: 1.5px solid #d1d5db; border-radius: 8px; font-size: 14px;">
                            </div>
                        </div>

                        <div class="form-group">
                            <label style="display: block; margin-bottom: 8px; font-weight: 600; color: #374151; font-size: 13px;">Notes</label>
                            <textarea name="notes[]" placeholder="Additional notes..." style="width: 100%; padding: 10px; border: 1.5px solid #d1d5db; border-radius: 8px; font-size: 14px; min-height: 60px; resize: vertical;"></textarea>
                        </div>

                        <button type="button" class="remove-product-btn" onclick="removeProductRow(this)" style="display: none; padding: 8px 16px; background: #dc2626; color: white; border: none; border-radius: 6px; cursor: pointer; font-size: 13px; font-weight: 600;">✕ Remove Product</button>
                    </div>
                </div>
            </div>

            <button type="button" onclick="addProductRow()" style="width: 100%; padding: 12px; background: #10b981; color: white; border: none; border-radius: 8px; cursor: pointer; font-size: 14px; font-weight: 600; margin-bottom: 20px;">
                ➕ Add More Products
            </button>

            <div style="display: flex; gap: 12px;">
                <button type="submit" class="btn-action btn-primary-action" style="flex: 1; padding: 12px;">✅ Add All Batches</button>
                <button type="button" onclick="closeBatchModal()" class="btn-action btn-secondary-action" style="flex: 1; padding: 12px;">❌ Cancel</button>
            </div>
        </form>
    </div>
</div>

<style>
    .batch-modal {
        display: none;
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        align-items: center;
        justify-content: center;
        z-index: 9999;
        flex-direction: column;
        overflow: hidden;
    }

    .batch-modal-backdrop {
        position: absolute;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background: rgba(0, 0, 0, 0.6);
        backdrop-filter: blur(8px);
        -webkit-backdrop-filter: blur(8px);
    }

    .batch-modal-content {
        position: relative;
        background: linear-gradient(135deg, rgba(12,30,71,0.95) 0%, rgba(153,27,27,0.95) 100%);
        border-radius: 12px;
        box-shadow: 0 20px 60px rgba(0, 0, 0, 0.4);
        width: 90%;
        max-width: 900px;
        height: 95vh;
        display: flex;
        flex-direction: column;
        border: 1px solid rgba(255, 255, 255, 0.1);
        z-index: 10000;
        overflow: hidden;
        padding: 30px;
    }

    .batch-modal-content form {
        overflow-y: auto;
        flex: 1;
    }

    .batch-modal-content h2 {
        color: rgba(255, 255, 255, 0.95) !important;
        margin-bottom: 20px;
    }

    .batch-modal-content .form-group label {
        color: rgba(255, 255, 255, 0.9) !important;
    }

    .batch-modal-content input,
    .batch-modal-content select,
    .batch-modal-content textarea {
        background: rgba(0, 0, 0, 0.3) !important;
        border: 1px solid rgba(255, 255, 255, 0.2) !important;
        color: rgba(255, 255, 255, 0.95) !important;
    }

    .batch-modal-content input:focus,
    .batch-modal-content select:focus,
    .batch-modal-content textarea:focus {
        background: rgba(0, 0, 0, 0.5) !important;
        border-color: rgba(255, 255, 255, 0.4) !important;
        outline: none;
        box-shadow: 0 0 10px rgba(255, 255, 255, 0.1);
    }

    .batch-modal-content input::placeholder,
    .batch-modal-content textarea::placeholder {
        color: rgba(255, 255, 255, 0.5) !important;
    }

    .batch-modal-content select option {
        background: rgba(12, 30, 71, 0.9);
        color: rgba(255, 255, 255, 0.95);
    }

    .batch-modal-content .product-batch-row {
        background: rgba(0, 0, 0, 0.2) !important;
        border: 1px solid rgba(255, 255, 255, 0.1) !important;
    }

    .batch-modal-content .btn-action {
        border: none;
        border-radius: 6px;
        cursor: pointer;
        font-size: 14px;
        font-weight: 600;
        transition: all 0.3s ease;
    }

    .batch-modal-content .btn-primary-action {
        background: linear-gradient(135deg, #1e3a8a 0%, #7f1d1d 100%);
        color: rgba(255, 255, 255, 0.95);
        border: 1px solid rgba(255, 255, 255, 0.2);
    }

    .batch-modal-content .btn-primary-action:hover {
        box-shadow: 0 8px 20px rgba(0, 0, 0, 0.4);
        background: linear-gradient(135deg, #2d5cb8 0%, #9d2929 100%);
        transform: translateY(-2px);
    }

    .batch-modal-content .btn-secondary-action {
        background: rgba(255, 255, 255, 0.1);
        color: rgba(255, 255, 255, 0.9);
        border: 1px solid rgba(255, 255, 255, 0.2);
    }

    .batch-modal-content .btn-secondary-action:hover {
        background: rgba(255, 255, 255, 0.15);
        border-color: rgba(255, 255, 255, 0.3);
        transform: translateY(-2px);
    }

    .batch-modal-content button[style*="background: #10b981"],
    .batch-modal-content button[style*="background: #dc2626"] {
        background: rgba(0, 0, 0, 0.2) !important;
        color: rgba(255, 255, 255, 0.9) !important;
        border: 1px solid rgba(255, 255, 255, 0.2) !important;
    }

    .batch-modal-content button[style*="background: #10b981"]:hover {
        background: rgba(16, 185, 129, 0.3) !important;
        border-color: rgba(16, 185, 129, 0.5) !important;
    }

    .batch-modal-content button[style*="background: #dc2626"]:hover {
        background: rgba(220, 38, 38, 0.3) !important;
        border-color: rgba(220, 38, 38, 0.5) !important;
    }

    .batch-modal-content .batch-product-dropdown {
        background: rgba(0, 0, 0, 0.4) !important;
        border: 1px solid rgba(255, 255, 255, 0.2) !important;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.3) !important;
    }

    @media (max-width: 768px) {
        .batch-modal-content {
            width: 95%;
        }
    }
</style>

<script>
function openBatchModal() {
    const modal = document.getElementById('batch-modal');
    modal.style.display = 'flex';
    document.body.style.overflow = 'hidden';
    // Initialize product search for existing rows
    document.querySelectorAll('.product-batch-row').forEach(row => {
        initBatchProductSearch(row);
    });
    document.addEventListener('keydown', handleBatchModalEscapeKey);
}

function closeBatchModal() {
    const modal = document.getElementById('batch-modal');
    modal.style.display = 'none';
    document.body.style.overflow = 'auto';
    document.removeEventListener('keydown', handleBatchModalEscapeKey);
    // Reset form
    document.getElementById('batch-form').reset();
    // Remove all extra product rows except first one
    const container = document.getElementById('products-container');
    const rows = container.querySelectorAll('.product-batch-row');
    for(let i = 1; i < rows.length; i++) {
        rows[i].remove();
    }
    updateRemoveButtons();
}

function handleBatchModalEscapeKey(e) {
    if (e.key === 'Escape') {
        closeBatchModal();
    }
}

// Close modal when clicking on backdrop
document.addEventListener('DOMContentLoaded', function() {
    const backdrop = document.getElementById('batch-modal-backdrop');
    if (backdrop) {
        backdrop.addEventListener('click', function() {
            closeBatchModal();
        });
    }
});

function initBatchProductSearch(row) {
    const searchInput = row.querySelector('.batch-product-search');
    const hiddenInput = row.querySelector('.batch-product-id');
    const dropdown = row.querySelector('.batch-product-dropdown');
    const dataSelect = row.querySelector('.batch-product-data');
    
    if (!searchInput || !hiddenInput || !dropdown || !dataSelect) {
        console.error('Product search elements not found in row');
        return;
    }
    
    function filterProducts(query) {
        if (!query || query.trim() === '') {
            dropdown.style.display = 'none';
            return;
        }
        
        const q = query.toLowerCase().trim();
        const options = Array.from(dataSelect.options);
        let exactSKUMatches = [];
        let startsSKUMatches = [];
        let containsSKUMatches = [];
        let nameMatches = [];
        
        options.forEach(opt => {
            if (!opt.value) return;
            const sku = (opt.dataset.sku || '').toLowerCase().trim();
            const name = (opt.dataset.name || '').toLowerCase();
            
            if (sku === q) {
                exactSKUMatches.push(opt);
            } else if (sku.startsWith(q)) {
                startsSKUMatches.push(opt);
            } else if (sku.includes(q)) {
                containsSKUMatches.push(opt);
            } else if (name.includes(q)) {
                nameMatches.push(opt);
            }
        });
        
        const allMatches = [...exactSKUMatches, ...startsSKUMatches, ...containsSKUMatches, ...nameMatches];
        
        if (allMatches.length > 0) {
            let html = '';
            allMatches.forEach(opt => {
                const displayName = opt.dataset.name || opt.textContent.split('(')[0].trim();
                html += `<div class="batch-dropdown-item" data-value="${opt.value}" style="padding: 10px; cursor: pointer; border-bottom: 1px solid rgba(255,255,255,0.1); background: rgba(0,0,0,0.2);">
                    <strong style="color: rgba(100,200,255,0.9);">${opt.dataset.sku}</strong> - <span style="color: rgba(255,255,255,0.8);">${displayName}</span>
                </div>`;
            });
            dropdown.innerHTML = html;
            dropdown.style.display = 'block';
            
            dropdown.querySelectorAll('.batch-dropdown-item').forEach(item => {
                item.addEventListener('mouseenter', function() {
                    this.style.background = 'rgba(255,255,255,0.1)';
                });
                item.addEventListener('mouseleave', function() {
                    this.style.background = 'rgba(0,0,0,0.2)';
                });
                item.addEventListener('click', () => {
                    selectProduct(item.dataset.value);
                });
            });
        } else {
            dropdown.innerHTML = '<div style="padding: 10px; color: rgba(255,255,255,0.5);">No products found</div>';
            dropdown.style.display = 'block';
        }
    }
    
    function selectProduct(productId) {
        const opt = dataSelect.querySelector(`option[value="${productId}"]`);
        if (!opt) return;
        
        hiddenInput.value = productId;
        searchInput.value = `${opt.dataset.sku} - ${opt.dataset.name}`;
        dropdown.style.display = 'none';
    }
    
    // Event listeners
    searchInput.addEventListener('input', (e) => {
        filterProducts(e.target.value);
    });
    
    searchInput.addEventListener('focus', () => {
        if (searchInput.value) {
            filterProducts(searchInput.value);
        }
    });
    
    // Close dropdown when clicking outside
    document.addEventListener('click', (e) => {
        if (!row.contains(e.target)) {
            dropdown.style.display = 'none';
        }
    });
}

function addProductRow() {
    const container = document.getElementById('products-container');
    const firstRow = container.querySelector('.product-batch-row');
    const newRow = firstRow.cloneNode(true);
    
    // Clear all input values
    newRow.querySelectorAll('input, select, textarea').forEach(field => {
        if(field.type === 'date' && field.name === 'arrival_date[]') {
            field.value = '<?php echo date('Y-m-d'); ?>';
        } else {
            field.value = '';
            if(field.tagName === 'SELECT') field.selectedIndex = 0;
            if(field.classList.contains('batch-product-search')) field.value = '';
        }
    });
    
    // Clear dropdown
    const dropdown = newRow.querySelector('.batch-product-dropdown');
    if (dropdown) {
        dropdown.style.display = 'none';
        dropdown.innerHTML = '';
    }
    
    container.appendChild(newRow);
    
    // Initialize product search for new row
    initBatchProductSearch(newRow);
    
    updateRemoveButtons();
}

function removeProductRow(btn) {
    const row = btn.closest('.product-batch-row');
    row.remove();
    updateRemoveButtons();
}

function updateRemoveButtons() {
    const rows = document.querySelectorAll('.product-batch-row');
    rows.forEach(row => {
        const removeBtn = row.querySelector('.remove-product-btn');
        if(removeBtn) {
            removeBtn.style.display = rows.length > 1 ? 'inline-block' : 'none';
        }
    });
}

// Initialize on page load
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('.product-batch-row').forEach(row => {
        initBatchProductSearch(row);
    });
});

// Close modal when clicking outside
document.getElementById('batch-modal')?.addEventListener('click', function(e) {
    if (e.target === this) {
        closeBatchModal();
    }
});
</script>
