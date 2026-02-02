<?php
require_once __DIR__ . '/../config/config.php';
requireLogin();
$page_title = 'Return Stock';
$conn = getDBConnection();
require_once __DIR__ . '/../includes/header.php';

$message = '';
$message_type = '';
?>

<style>
.return-stock-container {
    max-width: 1200px;
    margin: 0 auto;
}

.tabs {
    display: flex;
    gap: 10px;
    margin-bottom: 25px;
    border-bottom: 2px solid rgba(255, 255, 255, 0.2);
}

.btn-tab {
    padding: 12px 24px;
    background: rgba(0, 0, 0, 0.3);
    backdrop-filter: blur(10px);
    -webkit-backdrop-filter: blur(10px);
    border: 1px solid rgba(255, 255, 255, 0.2);
    border-bottom: 3px solid transparent;
    border-radius: 8px 8px 0 0;
    color: rgba(255, 255, 255, 0.8);
    font-size: 15px;
    font-weight: 500;
    cursor: pointer;
    transition: all 0.3s ease;
}

.btn-tab:hover {
    color: rgba(239, 68, 68, 0.95);
    background: rgba(255, 255, 255, 0.15);
    border-color: rgba(255, 255, 255, 0.3);
}

.btn-tab.active {
    color: rgba(255, 255, 255, 0.95);
    border-bottom-color: rgba(239, 68, 68, 0.8);
    background: rgba(255, 255, 255, 0.2);
    border-color: rgba(255, 255, 255, 0.3);
}

.tab-panel {
    background: linear-gradient(135deg, rgba(12,30,71,0.3) 0%, rgba(30,58,138,0.3) 30%, rgba(239,68,68,0.3) 70%, rgba(153,27,27,0.3) 100%);
    backdrop-filter: blur(20px);
    -webkit-backdrop-filter: blur(20px);
    padding: 30px;
    border-radius: 12px;
    border: 1px solid rgba(255, 255, 255, 0.2);
    box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
}

.form-section {
    margin-bottom: 25px;
}

.form-section label {
    display: block;
    margin-bottom: 8px;
    color: rgba(255, 255, 255, 0.95);
    font-weight: 500;
    font-size: 14px;
}

.form-section input,
.form-section select {
    width: 100%;
    padding: 10px 12px;
    border: 1px solid rgba(255, 255, 255, 0.2);
    border-radius: 8px;
    font-size: 14px;
    background: rgba(0, 0, 0, 0.3);
    color: rgba(255, 255, 255, 0.95);
    transition: all 0.2s ease;
}

.form-section input:focus,
.form-section select:focus {
    outline: none;
    border-color: rgba(239, 68, 68, 0.8);
    background: rgba(0, 0, 0, 0.4);
    box-shadow: 0 0 0 3px rgba(239, 68, 68, 0.2);
}

.return-item-row {
    display: grid;
    grid-template-columns: 2fr 1fr 1.5fr 2fr auto;
    gap: 15px;
    margin-bottom: 15px;
    padding: 20px;
    background: rgba(0, 0, 0, 0.3);
    border-radius: 10px;
    border: 1px solid rgba(255, 255, 255, 0.2);
    align-items: end;
}

.return-item-row > div {
    margin: 0;
}

.return-item-row label {
    display: block;
    margin-bottom: 6px;
    color: rgba(255, 255, 255, 0.9);
    font-weight: 500;
    font-size: 13px;
}

.return-item-row input,
.return-item-row select {
    width: 100%;
    padding: 9px 12px;
    border: 1px solid rgba(255, 255, 255, 0.2);
    border-radius: 6px;
    font-size: 14px;
    background: rgba(0, 0, 0, 0.3);
    color: rgba(255, 255, 255, 0.95);
}

.product-search-wrapper {
    position: relative;
}

.product-dropdown {
    position: absolute !important;
    z-index: 99999 !important;
    background: rgba(0, 0, 0, 0.9) !important;
    backdrop-filter: blur(20px) !important;
    -webkit-backdrop-filter: blur(20px) !important;
    border: 1px solid rgba(255, 255, 255, 0.3) !important;
    border-radius: 8px !important;
    max-height: 300px !important;
    overflow-y: auto !important;
    min-width: 350px !important;
    box-shadow: 0 10px 25px rgba(0,0,0,0.5) !important;
    margin-top: 2px !important;
}

.dropdown-item {
    padding: 10px 14px;
    cursor: pointer;
    border-bottom: 1px solid rgba(255, 255, 255, 0.1);
    color: rgba(255, 255, 255, 0.9);
    transition: background 0.15s ease;
}

.dropdown-item:hover {
    background: rgba(255, 255, 255, 0.15) !important;
}

.dropdown-item:last-child {
    border-bottom: none;
}

.btn {
    padding: 10px 20px;
    border: none;
    border-radius: 8px;
    font-size: 14px;
    font-weight: 500;
    cursor: pointer;
    transition: all 0.2s ease;
    display: inline-flex;
    align-items: center;
    gap: 6px;
}

.btn-primary {
    background: linear-gradient(135deg, #3b82f6 0%, #ef4444 100%);
    color: white;
    box-shadow: 0 2px 8px rgba(239, 68, 68, 0.3);
}

.btn-primary:hover {
    background: linear-gradient(135deg, #2563eb 0%, #dc2626 100%);
    box-shadow: 0 4px 12px rgba(239, 68, 68, 0.4);
    transform: translateY(-1px);
}

.btn-secondary {
    background: rgba(0, 0, 0, 0.3);
    color: rgba(255, 255, 255, 0.9);
    border: 1px solid rgba(255, 255, 255, 0.2);
    backdrop-filter: blur(10px);
    -webkit-backdrop-filter: blur(10px);
}

.btn-secondary:hover {
    background: rgba(255, 255, 255, 0.15);
    color: rgba(255, 255, 255, 0.95);
    border-color: rgba(255, 255, 255, 0.3);
}

.btn-danger {
    background: rgba(220, 38, 38, 0.2);
    color: rgba(239, 68, 68, 0.95);
    border: 1px solid rgba(239, 68, 68, 0.3);
    backdrop-filter: blur(10px);
    -webkit-backdrop-filter: blur(10px);
    padding: 8px 16px;
    font-size: 13px;
}

.btn-danger:hover {
    background: rgba(220, 38, 38, 0.3);
    border-color: rgba(239, 68, 68, 0.5);
}

.btn-sm {
    padding: 8px 16px;
    font-size: 13px;
}

.alert {
    padding: 16px 20px;
    border-radius: 10px;
    margin-bottom: 25px;
    display: flex;
    align-items: center;
    gap: 12px;
    font-size: 14px;
    font-weight: 500;
}

.alert-success {
    background: rgba(34, 197, 94, 0.2);
    color: rgba(34, 197, 94, 0.95);
    border: 1px solid rgba(34, 197, 94, 0.3);
    backdrop-filter: blur(10px);
    -webkit-backdrop-filter: blur(10px);
}

.alert-danger {
    background: rgba(220, 38, 38, 0.2);
    color: rgba(239, 68, 68, 0.95);
    border: 1px solid rgba(239, 68, 68, 0.3);
    backdrop-filter: blur(10px);
    -webkit-backdrop-filter: blur(10px);
}

.table-container {
    margin-top: 40px;
    background: linear-gradient(135deg, rgba(12, 30, 71, 0.3) 0%, rgba(30, 58, 138, 0.3) 30%, rgba(239, 68, 68, 0.3) 70%, rgba(153, 27, 27, 0.3) 100%);
    backdrop-filter: blur(20px);
    -webkit-backdrop-filter: blur(20px);
    padding: 25px;
    border-radius: 16px;
    box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
    border: 1px solid rgba(255, 255, 255, 0.2);
}

.table-container h3 {
    color: rgba(255, 255, 255, 0.95);
    font-size: 20px;
    margin-bottom: 20px;
    padding-bottom: 15px;
    border-bottom: 2px solid rgba(255, 255, 255, 0.2);
}

.table-responsive {
    overflow-x: auto;
}

.table {
    width: 100%;
    border-collapse: collapse;
    background: rgba(0, 0, 0, 0.5);
}

.table thead {
    background: rgba(0, 0, 0, 0.7);
}

.table th {
    padding: 14px 16px;
    text-align: left;
    font-weight: 600;
    font-size: 13px;
    color: rgba(255, 255, 255, 0.95);
    text-transform: uppercase;
    letter-spacing: 0.5px;
    border-bottom: 2px solid rgba(255, 255, 255, 0.2);
}

.table td {
    padding: 14px 16px;
    color: rgba(255, 255, 255, 0.9);
    font-size: 14px;
    border-bottom: 1px solid rgba(255, 255, 255, 0.1);
}

.table tbody tr {
    transition: background 0.2s ease;
}

.table tbody tr:hover {
    background: rgba(255, 255, 255, 0.1);
}

.form-actions {
    margin-top: 25px;
    display: flex;
    gap: 12px;
    align-items: center;
    padding-top: 20px;
    border-top: 1px solid rgba(255, 255, 255, 0.2);
}

.items-container {
    margin: 20px 0;
}

hr {
    border: none;
    border-top: 2px solid #f1f5f9;
    margin: 35px 0;
}

@media (max-width: 768px) {
    .return-item-row {
        grid-template-columns: 1fr;
        gap: 12px;
    }
    
    .tabs {
        flex-direction: column;
    }
    
    .btn-tab {
        width: 100%;
        text-align: left;
    }
}
</style>

<?php

// Fetch products for dropdown
$products = [];
$prod_res = mysqli_query($conn, "SELECT id, name, sku FROM products WHERE status='active' ORDER BY name ASC");
if ($prod_res) {
    while ($row = mysqli_fetch_assoc($prod_res)) {
        $products[] = $row;
    }
}

// Fetch recent delivered orders for shop returns
$orders = [];
$order_res = mysqli_query($conn, "SELECT id, order_number, customer_name FROM orders WHERE status='delivered' ORDER BY id DESC LIMIT 100");
if ($order_res) {
    while ($row = mysqli_fetch_assoc($order_res)) {
        $orders[] = $row;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user_id = $_SESSION['user_id'];
    if ($_POST['action'] === 'return_to_company') {
        // Company return: products added back to inventory
        $items = [];
        if (isset($_POST['product_id'])) {
            foreach ($_POST['product_id'] as $i => $pid) {
                $pid = intval($pid);
                $qty = floatval($_POST['quantity'][$i] ?? 0);
                $reason = sanitizeInput($_POST['reason'][$i] ?? '');
                $batch_number = sanitizeInput($_POST['batch_number'][$i] ?? '');
                if ($pid > 0 && $qty > 0) {
                    $items[] = ['product_id' => $pid, 'quantity' => $qty, 'reason' => $reason, 'batch_number' => $batch_number];
                }
            }
        }
        if (empty($items)) {
            $message = 'Please add at least one product with quantity.';
            $message_type = 'error';
        } else {
            mysqli_begin_transaction($conn);
            try {
                foreach ($items as $item) {
                    // Validate available stock before subtracting
                    $curStmt = mysqli_prepare($conn, 'SELECT stock_quantity FROM products WHERE id = ?');
                    mysqli_stmt_bind_param($curStmt, 'i', $item['product_id']);
                    mysqli_stmt_execute($curStmt);
                    $curRes = mysqli_stmt_get_result($curStmt);
                    $curRow = mysqli_fetch_assoc($curRes);
                    mysqli_stmt_close($curStmt);
                    $currentStock = isset($curRow['stock_quantity']) ? (int)$curRow['stock_quantity'] : 0;
                    if ($item['quantity'] > $currentStock) {
                        throw new Exception('Not enough stock to return to company for product ID ' . $item['product_id'] . '. Available: ' . $currentStock . ', Requested: ' . $item['quantity']);
                    }

                    // Update inventory: subtract for company return
                    $upd = mysqli_prepare($conn, 'UPDATE products SET stock_quantity = stock_quantity - ? WHERE id = ?');
                    mysqli_stmt_bind_param($upd, 'di', $item['quantity'], $item['product_id']);
                    mysqli_stmt_execute($upd);
                    mysqli_stmt_close($upd);
                    
                    // Update batch quantity if batch number provided
                    if (!empty($item['batch_number'])) {
                        $batchUpd = mysqli_prepare($conn, 'UPDATE product_batches SET quantity_available = quantity_available - ? WHERE product_id = ? AND batch_number = ?');
                        mysqli_stmt_bind_param($batchUpd, 'dis', $item['quantity'], $item['product_id'], $item['batch_number']);
                        mysqli_stmt_execute($batchUpd);
                        mysqli_stmt_close($batchUpd);
                    }

                    // Log movement: negative quantity to indicate outgoing
                    $negQty = -1 * $item['quantity'];
                    $mov = mysqli_prepare($conn, 'INSERT INTO stock_movements (product_id, movement_type, quantity, reference_id, reference_type, notes, created_by) VALUES (?, "return", ?, NULL, "company_return", ?, ?)');
                    mysqli_stmt_bind_param($mov, 'idss', $item['product_id'], $negQty, $item['reason'], $user_id);
                    mysqli_stmt_execute($mov);
                    mysqli_stmt_close($mov);
                    
                    // Save to return_transactions table
                    $ret = mysqli_prepare($conn, 'INSERT INTO return_transactions (return_type, product_id, product_name, quantity_returned, reason, returned_by, created_at) VALUES ("company", ?, ?, ?, ?, ?, NOW())');
                    $productName = 'Product ID: ' . $item['product_id'];
                    // Try to get product name
                    $pq = mysqli_prepare($conn, 'SELECT name FROM products WHERE id = ? LIMIT 1');
                    mysqli_stmt_bind_param($pq, 'i', $item['product_id']);
                    mysqli_stmt_execute($pq);
                    $pr = mysqli_stmt_get_result($pq);
                    if ($prow = mysqli_fetch_assoc($pr)) {
                        $productName = $prow['name'];
                    }
                    mysqli_stmt_close($pq);
                    
                    mysqli_stmt_bind_param($ret, 'isdis', $item['product_id'], $productName, $item['quantity'], $item['reason'], $user_id);
                    mysqli_stmt_execute($ret);
                    mysqli_stmt_close($ret);
                }
                mysqli_commit($conn);
                $message = 'Company stock return processed successfully.';
                $message_type = 'success';
            } catch (Exception $e) {
                mysqli_rollback($conn);
                $message = 'Error: ' . $e->getMessage();
                $message_type = 'error';
            }
        }
    } elseif ($_POST['action'] === 'return_by_shop') {
        // Shop return: products returned by shop, linked to shop name
        $shop_name = sanitizeInput($_POST['shop_name'] ?? '');
        $items = [];
        if (isset($_POST['product_id'])) {
            foreach ($_POST['product_id'] as $i => $pid) {
                $pid = intval($pid);
                $qty = floatval($_POST['quantity'][$i] ?? 0);
                $reason = sanitizeInput($_POST['reason'][$i] ?? '');
                if ($pid > 0 && $qty > 0) {
                    $items[] = ['product_id' => $pid, 'quantity' => $qty, 'reason' => $reason];
                }
            }
        }
        if (empty($shop_name)) {
            $message = 'Please enter shop name for return.';
            $message_type = 'error';
        } elseif (empty($items)) {
            $message = 'Please add at least one product with quantity.';
            $message_type = 'error';
        } else {
            mysqli_begin_transaction($conn);
            try {
                foreach ($items as $item) {
                    // Update inventory: add for shop returns (incoming to our inventory)
                    $upd = mysqli_prepare($conn, 'UPDATE products SET stock_quantity = stock_quantity + ? WHERE id = ?');
                    mysqli_stmt_bind_param($upd, 'di', $item['quantity'], $item['product_id']);
                    mysqli_stmt_execute($upd);
                    mysqli_stmt_close($upd);

                    // Log movement: positive quantity with shop name in notes
                    $notes = 'Shop: ' . $shop_name . ($item['reason'] ? ' | Reason: ' . $item['reason'] : '');
                    $mov = mysqli_prepare($conn, 'INSERT INTO stock_movements (product_id, movement_type, quantity, reference_id, reference_type, notes, created_by) VALUES (?, "return", ?, NULL, "shop_return", ?, ?)');
                    mysqli_stmt_bind_param($mov, 'idss', $item['product_id'], $item['quantity'], $notes, $user_id);
                    mysqli_stmt_execute($mov);
                    mysqli_stmt_close($mov);
                    
                    // Save to return_transactions table
                    $ret = mysqli_prepare($conn, 'INSERT INTO return_transactions (return_type, product_id, product_name, quantity_returned, reason, shop_name, returned_by, notes, created_at) VALUES ("shop", ?, ?, ?, ?, ?, ?, ?, NOW())');
                    $productName = 'Product ID: ' . $item['product_id'];
                    // Try to get product name
                    $pq = mysqli_prepare($conn, 'SELECT name FROM products WHERE id = ? LIMIT 1');
                    mysqli_stmt_bind_param($pq, 'i', $item['product_id']);
                    mysqli_stmt_execute($pq);
                    $pr = mysqli_stmt_get_result($pq);
                    if ($prow = mysqli_fetch_assoc($pr)) {
                        $productName = $prow['name'];
                    }
                    mysqli_stmt_close($pq);
                    
                    mysqli_stmt_bind_param($ret, 'isdisss', $item['product_id'], $productName, $item['quantity'], $item['reason'], $shop_name, $user_id, $notes);
                    mysqli_stmt_execute($ret);
                    mysqli_stmt_close($ret);
                }
                mysqli_commit($conn);
                $message = 'Shop stock return from "' . htmlspecialchars($shop_name) . '" processed successfully.';
                $message_type = 'success';
            } catch (Exception $e) {
                mysqli_rollback($conn);
                $message = 'Error: ' . $e->getMessage();
                $message_type = 'error';
            }
        }
    }
}
?>

<div class="return-stock-container">
    <?php if (!empty($message)): ?>
        <div class="alert alert-<?php echo $message_type === 'success' ? 'success' : 'danger'; ?>">
            <?php if ($message_type === 'success'): ?>
                ✓ <?php echo htmlspecialchars($message); ?>
            <?php else: ?>
                ⚠ <?php echo htmlspecialchars($message); ?>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="tabs">
        <button type="button" class="btn btn-tab active" id="tab-company">📦 Return to Company</button>
        <button type="button" class="btn btn-tab" id="tab-shop">🏪 Returned by Shops</button>
    </div>

    <div id="panel-company" class="tab-panel" style="display:block;">
        <form method="POST" action="">
            <input type="hidden" name="action" value="return_to_company">
            <div class="items-container" id="company-items-container">
                <div class="return-item-row">
                    <div class="product-search-wrapper">
                        <label>Product *</label>
                        <input type="text" class="product-search-input" placeholder="Type SKU or Product Name..." autocomplete="off">
                        <input type="hidden" name="product_id[]" class="product-id-input" required>
                        <div class="product-dropdown" style="display: none;"></div>
                        <select style="display:none;" class="product-data">
                            <option value="">Select Product</option>
                            <?php foreach ($products as $p): ?>
                                <option value="<?php echo $p['id']; ?>" data-sku="<?php echo htmlspecialchars($p['sku']); ?>" data-name="<?php echo htmlspecialchars($p['name']); ?>">
                                    <?php echo htmlspecialchars($p['name']); ?> (<?php echo htmlspecialchars($p['sku']); ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label>Quantity</label>
                        <input type="number" name="quantity[]" class="quantity-input" step="0.01" min="0.01" placeholder="0" required>
                    </div>
                    <div>
                        <label>Batch No</label>
                        <select name="batch_number[]" class="batch-select" required>
                            <option value="">Select Batch</option>
                        </select>
                    </div>
                        <div>
                            <label>Reason</label>
                            <input type="text" name="reason[]" placeholder="Expired/Damaged/etc.">
                        </div>
                        <div>
                            <button type="button" class="btn btn-danger btn-sm" onclick="removeRow(this)" style="display:none;">Remove</button>
                        </div>
                    </div>
                </div>
                <div class="form-actions">
                    <button type="button" class="btn btn-secondary btn-sm" onclick="addRow('company-items-container')">+ Add Item</button>
                    <button type="submit" class="btn btn-primary">📤 Process Return to Company</button>
                </div>
            </form>
        </div>

        <div id="panel-shop" class="tab-panel" style="display:none;">
            <form method="POST" action="">
                <input type="hidden" name="action" value="return_by_shop">
                <div class="form-section">
                    <label>Shop Name *</label>
                    <input type="text" name="shop_name" placeholder="Enter shop name" required>
                </div>
                <div class="items-container" id="shop-items-container">
                    <div class="return-item-row">
                        <div class="product-search-wrapper">
                            <label>Product *</label>
                            <input type="text" class="product-search-input" placeholder="Type SKU or Product Name..." autocomplete="off">
                            <input type="hidden" name="product_id[]" class="product-id-input" required>
                            <div class="product-dropdown" style="display: none;"></div>
                            <select style="display:none;" class="product-data">
                                <option value="">Select Product</option>
                                <?php foreach ($products as $p): ?>
                                    <option value="<?php echo $p['id']; ?>" data-sku="<?php echo htmlspecialchars($p['sku']); ?>" data-name="<?php echo htmlspecialchars($p['name']); ?>">
                                        <?php echo htmlspecialchars($p['name']); ?> (<?php echo htmlspecialchars($p['sku']); ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label>Quantity *</label>
                            <input type="number" name="quantity[]" step="0.01" min="0.01" placeholder="0" required>
                        </div>
                        <div>
                            <label>Reason</label>
                            <input type="text" name="reason[]" placeholder="Expiry/Rejected/Other">
                        </div>
                        <div>
                            <button type="button" class="btn btn-danger btn-sm" onclick="removeRow(this)" style="display:none;">Remove</button>
                        </div>
                    </div>
                </div>
                <div class="form-actions">
                    <button type="button" class="btn btn-secondary btn-sm" onclick="addRow('shop-items-container')">+ Add Item</button>
                    <button type="submit" class="btn btn-primary">📥 Process Shop Return</button>
                </div>
            </form>
        </div>
    </div>

    <hr>
    
    <div class="table-container">
        <h3>📋 Recent Returns</h3>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>Product</th>
                        <th>Type</th>
                        <th>Quantity</th>
                        <th>Reference</th>
                        <th>Notes</th>
                        <th>When</th>
                    </tr>
                </thead>
                <tbody>
                <?php
                $hist = mysqli_query($conn, "SELECT sm.*, p.name AS product_name FROM stock_movements sm INNER JOIN products p ON sm.product_id = p.id WHERE sm.movement_type='return' ORDER BY sm.id DESC LIMIT 20");
                if ($hist && mysqli_num_rows($hist) > 0) {
                    while ($row = mysqli_fetch_assoc($hist)) {
                        $type = $row['reference_type'] ?: 'return';
                        $ref = $row['reference_type'] === 'shop_return' ? ('Order #' . $row['reference_id']) : 'Company';
                        echo '<tr>';
                        echo '<td>' . htmlspecialchars($row['product_name']) . '</td>';
                        echo '<td>' . htmlspecialchars(ucwords(str_replace('_',' ', $type))) . '</td>';
                        echo '<td>' . htmlspecialchars($row['quantity']) . '</td>';
                        // Extract shop name from notes if shop_return
                        if ($row['reference_type'] === 'shop_return' && strpos($row['notes'], 'Shop: ') === 0) {
                            $parts = explode(' | ', $row['notes']);
                            $ref = str_replace('Shop: ', '', $parts[0]);
                        } else {
                            $ref = $row['reference_type'] === 'shop_return' ? 'Shop' : 'Company';
                        }
                        echo '<td>' . htmlspecialchars($row['notes']) . '</td>';
                        echo '<td>' . htmlspecialchars($row['created_at']) . '</td>';
                        echo '</tr>';
                    }
                } else {
                    echo '<tr><td colspan="6">No recent returns</td></tr>';
                }
                ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
// Tabs
const tabCompany = document.getElementById('tab-company');
const tabShop = document.getElementById('tab-shop');
const panelCompany = document.getElementById('panel-company');
const panelShop = document.getElementById('panel-shop');

tabCompany.addEventListener('click', function(){
    tabCompany.classList.add('active');
    tabShop.classList.remove('active');
    panelCompany.style.display = 'block';
    panelShop.style.display = 'none';
});

tabShop.addEventListener('click', function(){
    tabShop.classList.add('active');
    tabCompany.classList.remove('active');
    panelShop.style.display = 'block';
    panelCompany.style.display = 'none';
});

function addRow(containerId) {
    const container = document.getElementById(containerId);
    const row = document.createElement('div');
    row.className = 'return-item-row';
    
    // Different HTML for company vs shop returns
    if (containerId === 'company-items-container') {
        row.innerHTML = `
            <div class="product-search-wrapper">
                <label>Product</label>
                <input type="text" class="product-search-input" placeholder="Type SKU or Product Name..." autocomplete="off">
                <input type="hidden" name="product_id[]" class="product-id-input" required>
                <div class="product-dropdown" style="display: none;"></div>
                <select style="display:none;" class="product-data">
                    <option value="">Select Product</option>
                    <?php foreach ($products as $p): ?>
                        <option value="<?php echo $p['id']; ?>" data-sku="<?php echo htmlspecialchars($p['sku']); ?>" data-name="<?php echo htmlspecialchars($p['name']); ?>">
                            <?php echo htmlspecialchars($p['name']); ?> (<?php echo htmlspecialchars($p['sku']); ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label>Quantity</label>
                <input type="number" name="quantity[]" class="quantity-input" step="0.01" min="0.01" placeholder="0" required>
            </div>
            <div>
                <label>Batch No</label>
                <select name="batch_number[]" class="batch-select" required>
                    <option value="">Select Batch</option>
                </select>
            </div>
            <div>
                <label>Reason</label>
                <input type="text" name="reason[]" placeholder="Expired/Damaged/etc.">
            </div>
            <div>
                <button type="button" class="btn btn-danger btn-sm" onclick="removeRow(this)">Remove</button>
            </div>
        `;
    } else {
        row.innerHTML = `
            <div class="product-search-wrapper">
                <label>Product</label>
                <input type="text" class="product-search-input" placeholder="Type SKU or Product Name..." autocomplete="off">
                <input type="hidden" name="product_id[]" class="product-id-input" required>
                <div class="product-dropdown" style="display: none;"></div>
                <select style="display:none;" class="product-data">
                    <option value="">Select Product</option>
                    <?php foreach ($products as $p): ?>
                        <option value="<?php echo $p['id']; ?>" data-sku="<?php echo htmlspecialchars($p['sku']); ?>" data-name="<?php echo htmlspecialchars($p['name']); ?>">
                            <?php echo htmlspecialchars($p['name']); ?> (<?php echo htmlspecialchars($p['sku']); ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label>Quantity</label>
                <input type="number" name="quantity[]" step="0.01" min="0.01" placeholder="0" required>
            </div>
            <div>
                <label>Reason</label>
                <input type="text" name="reason[]" placeholder="Expired/Damaged/etc.">
            </div>
            <div>
                <button type="button" class="btn btn-danger btn-sm" onclick="removeRow(this)">Remove</button>
            </div>
        `;
    }
    
    container.appendChild(row);
    
    // Bind search functionality to the new row
    bindProductSearch(row);
    
    updateRemoveButtons(containerId);
}

function removeRow(btn) {
    const row = btn.closest('.return-item-row');
    const container = row.parentElement;
    row.remove();
    updateRemoveButtons(container.id);
}

function updateRemoveButtons(containerId) {
    const container = document.getElementById(containerId);
    const rows = container.querySelectorAll('.return-item-row');
    rows.forEach((row, idx) => {
        const btn = row.querySelector('.btn-danger');
        if (btn) btn.style.display = rows.length > 1 ? 'inline-block' : 'none';
    });
}

// init
function bindProductSearch(row) {
    const searchInput = row.querySelector('.product-search-input');
    const hiddenInput = row.querySelector('.product-id-input');
    const dropdown = row.querySelector('.product-dropdown');
    const dataSelect = row.querySelector('.product-data');
    
    if (!searchInput || !dropdown || !dataSelect) return;
    
    function filterProducts(query) {
        if (!query) {
            dropdown.style.display = 'none';
            return;
        }
        
        const q = query.toLowerCase().trim();
        if (q === '') {
            dropdown.style.display = 'none';
            return;
        }
        
        const options = Array.from(dataSelect.options);
        let html = '';
        let exactMatches = [];
        let startsWithMatches = [];
        let containsMatches = [];
        
        options.forEach(opt => {
            if (!opt.value) return;
            const sku = (opt.dataset.sku || '').toLowerCase().trim();
            const name = (opt.dataset.name || '').toLowerCase().trim();
            
            // Exact SKU match (highest priority)
            if (sku === q) {
                exactMatches.push(opt);
            }
            // SKU starts with query
            else if (sku.startsWith(q)) {
                startsWithMatches.push(opt);
            }
            // SKU or name contains query
            else if (sku.includes(q) || name.includes(q)) {
                containsMatches.push(opt);
            }
        });
        
        // Combine matches in priority order
        const allMatches = [...exactMatches, ...startsWithMatches, ...containsMatches];
        
        allMatches.forEach(opt => {
            html += `<div class="dropdown-item" data-value="${opt.value}" style="background: rgba(0, 0, 0, 0.85); color: rgba(255, 255, 255, 0.9);">
                <strong style="color: rgba(255, 255, 255, 0.95);">${opt.dataset.sku}</strong> - <span style="color: rgba(255, 255, 255, 0.85);">${opt.dataset.name}</span>
            </div>`;
        });
        
        if (allMatches.length > 0) {
            dropdown.innerHTML = html;
            dropdown.style.display = 'block';
            
            dropdown.style.position = 'absolute';
            dropdown.style.top = 'calc(100% + 2px)';
            dropdown.style.left = '0';
            dropdown.style.width = '100%';
            
            dropdown.querySelectorAll('.dropdown-item').forEach(item => {
                item.addEventListener('click', () => {
                    selectProduct(item.dataset.value);
                });
            });
        } else {
            dropdown.innerHTML = '<div style="padding: 10px; color: rgba(255, 255, 255, 0.7);">No products found</div>';
            dropdown.style.display = 'block';
            
            dropdown.style.position = 'absolute';
            dropdown.style.top = 'calc(100% + 2px)';
            dropdown.style.left = '0';
            dropdown.style.width = '100%';
        }
    }
    
    function selectProduct(productId) {
        const opt = dataSelect.querySelector(`option[value="${productId}"]`);
        if (!opt) return;
        
        hiddenInput.value = productId;
        searchInput.value = `${opt.dataset.sku} - ${opt.dataset.name}`;
        dropdown.style.display = 'none';
        
        // Fetch batches if batch select exists (company returns only)
        const batchSelect = row.querySelector('.batch-select');
        if (batchSelect && productId) {
            fetchBatches(productId, batchSelect);
        }
    }
    
    function fetchBatches(productId, batchSelect) {
        // Show loading
        batchSelect.innerHTML = '<option value="">Loading...</option>';
        
        console.log('Fetching batches for product:', productId);
        
        fetch('../api/get_product_batches.php?product_id=' + productId)
            .then(response => {
                console.log('Response status:', response.status);
                return response.json();
            })
            .then(data => {
                console.log('Received data:', data);
                batchSelect.innerHTML = '<option value="">Select Batch</option>';
                if (data.success && data.batches && data.batches.length > 0) {
                    data.batches.forEach(batch => {
                        const option = document.createElement('option');
                        option.value = batch.batch_number;
                        option.textContent = `${batch.batch_number} (Qty: ${batch.quantity_available})`;
                        option.dataset.available = batch.quantity_available;
                        batchSelect.appendChild(option);
                    });
                    // Auto-select first batch
                    if (batchSelect.options.length > 1) {
                        batchSelect.selectedIndex = 1;
                    }
                    console.log('Batches loaded:', data.batches.length);
                } else {
                    console.log('No batches found');
                    batchSelect.innerHTML = '<option value="">No batches available</option>';
                }
            })
            .catch(error => {
                console.error('Error fetching batches:', error);
                batchSelect.innerHTML = '<option value="">Error loading batches</option>';
            });
    }
    
    searchInput.addEventListener('input', (e) => {
        filterProducts(e.target.value);
    });
    
    searchInput.addEventListener('focus', () => {
        if (searchInput.value) {
            filterProducts(searchInput.value);
        }
    });
    
    document.addEventListener('click', (e) => {
        if (dropdown && !row.contains(e.target)) {
            dropdown.style.display = 'none';
        }
    });
}

// Bind search to all existing rows on page load
document.querySelectorAll('.return-item-row').forEach(row => {
    bindProductSearch(row);
});

updateRemoveButtons('company-items-container');
updateRemoveButtons('shop-items-container');
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
