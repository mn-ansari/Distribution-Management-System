<?php
/**
 * Inventory Management Page
 * HAN Enterprises
 */

require_once '../config/config.php';
requireLogin();

$page_title = 'Inventory';
$conn = getDBConnection();

$message = '';
$message_type = '';

// Handle stock update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_stock'])) {
    $product_id = intval($_POST['product_id']);
    $quantity = intval($_POST['quantity']);
    $movement_type = sanitizeInput($_POST['movement_type']);
    $batch_id = intval($_POST['batch_id'] ?? 0);
    $notes = sanitizeInput($_POST['notes'] ?? '');
    
    // Get current stock
    $stmt = mysqli_prepare($conn, "SELECT stock_quantity FROM products WHERE id = ?");
    mysqli_stmt_bind_param($stmt, "i", $product_id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $product = mysqli_fetch_assoc($result);
    mysqli_stmt_close($stmt);
    
    $current_stock = $product['stock_quantity'];
    
    // Calculate new stock
    if ($movement_type === 'purchase' || $movement_type === 'return') {
        $new_stock = $current_stock + $quantity;
    } else {
        $new_stock = $current_stock - $quantity;
    }
    
    if ($new_stock >= 0) {
        // Update product stock
        $stmt = mysqli_prepare($conn, "UPDATE products SET stock_quantity = ? WHERE id = ?");
        mysqli_stmt_bind_param($stmt, "ii", $new_stock, $product_id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        
        // Record stock movement
        $user_id = $_SESSION['user_id'];
        $stmt = mysqli_prepare($conn, "INSERT INTO stock_movements (product_id, movement_type, quantity, notes, created_by) VALUES (?, ?, ?, ?, ?)");
        $movement_quantity = ($movement_type === 'purchase' || $movement_type === 'return') ? $quantity : -$quantity;
        mysqli_stmt_bind_param($stmt, "isisi", $product_id, $movement_type, $movement_quantity, $notes, $user_id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        // If it's a sale/adjustment with batch selection, track batch usage
        if (($movement_type === 'sale' || $movement_type === 'adjustment') && $batch_id > 0) {
            // Update batch quantity_available
            $update_batch = mysqli_prepare($conn, "UPDATE product_batches SET quantity_available = quantity_available - ? WHERE id = ? AND product_id = ?");
            mysqli_stmt_bind_param($update_batch, "iii", $quantity, $batch_id, $product_id);
            mysqli_stmt_execute($update_batch);
            mysqli_stmt_close($update_batch);
            
            // Record batch usage for FIFO tracking
            $insert_usage = mysqli_prepare($conn, "INSERT INTO batch_usage (batch_id, quantity_used) VALUES (?, ?)");
            mysqli_stmt_bind_param($insert_usage, "ii", $batch_id, $quantity);
            mysqli_stmt_execute($insert_usage);
            mysqli_stmt_close($insert_usage);
        }
        
        $message = 'Stock updated successfully' . ($batch_id > 0 ? ' (Batch tracked)' : '');
        $message_type = 'success';
    } else {
        $message = 'Insufficient stock';
        $message_type = 'danger';
    }
}

// Get selected product
$selected_product_id = intval($_GET['product_id'] ?? 0);
$selected_product = null;

if ($selected_product_id > 0) {
    $stmt = mysqli_prepare($conn, "SELECT * FROM products WHERE id = ?");
    mysqli_stmt_bind_param($stmt, "i", $selected_product_id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $selected_product = mysqli_fetch_assoc($result);
    mysqli_stmt_close($stmt);
}

// Get all products
$search = sanitizeInput($_GET['search'] ?? '');
$where_clause = "status = 'active'";
$params = [];
$types = '';

if (!empty($search)) {
    $where_clause .= " AND (name LIKE ? OR sku LIKE ?)";
    $search_param = "%$search%";
    $params[] = $search_param;
    $params[] = $search_param;
    $types = 'ss';
}

$query = "SELECT p.*, c.name as category_name FROM products p LEFT JOIN categories c ON p.category_id = c.id WHERE $where_clause ORDER BY LENGTH(p.sku) ASC, p.sku ASC, p.name ASC";
$stmt = mysqli_prepare($conn, $query);
if (!empty($params)) {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}

mysqli_stmt_execute($stmt);
$products_result = mysqli_stmt_get_result($stmt);

// Get stock movements for selected product
$movements = [];
if ($selected_product_id > 0) {
    $stmt = mysqli_prepare($conn, "SELECT sm.*, u.full_name as created_by_name FROM stock_movements sm LEFT JOIN users u ON sm.created_by = u.id WHERE sm.product_id = ? ORDER BY sm.created_at DESC LIMIT 20");
    mysqli_stmt_bind_param($stmt, "i", $selected_product_id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($result)) {
        $movements[] = $row;
    }
    mysqli_stmt_close($stmt);
}

closeDBConnection($conn);

include '../includes/header.php';
?>

<?php if ($message): ?>
    <div class="alert alert-<?php echo $message_type; ?>"><?php echo $message; ?></div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <h2>Inventory Management</h2>
    </div>
    
    <div class="search-filter-bar">
        <input type="text" class="search-input" placeholder="Search products..." value="<?php echo htmlspecialchars($search); ?>">
        <button type="button" class="btn btn-primary" onclick="applySearch()">Search</button>
        <a href="inventory.php" class="btn btn-secondary">Reset</a>
        <a href="export_inventory.php" class="btn btn-success" style="margin-left:8px;">Export to Excel</a>
        <button type="button" class="btn btn-info" onclick="openProductReportModal()" style="margin-left:8px;">Generate Report</button>
    </div>
    
    <div class="table-container">
        <table>
            <thead>
                <tr>
                    <th>SKU</th>
                    <th>Product Name</th>
                    <th>Category</th>
                    <th>Packing Details</th>
                    <th>Current Stock</th>
                    <th>Low Stock Threshold</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if (mysqli_num_rows($products_result) > 0): ?>
                    <?php while ($product = mysqli_fetch_assoc($products_result)): ?>
                        <tr class="<?php echo $selected_product_id == $product['id'] ? 'highlight' : ''; ?>">
                            <td><?php echo htmlspecialchars($product['sku']); ?></td>
                            <td><?php echo htmlspecialchars($product['name']); ?></td>
                            <td><?php echo htmlspecialchars($product['category_name'] ?? 'N/A'); ?></td>
                            <td><?php echo htmlspecialchars($product['packing_details'] ?? '-'); ?></td>
                            <td><strong><?php echo $product['stock_quantity']; ?></strong></td>
                            <td><?php echo $product['low_stock_threshold']; ?></td>
                            <td>
                                <?php if ($product['stock_quantity'] <= $product['low_stock_threshold']): ?>
                                    <span class="badge badge-danger">Low Stock</span>
                                <?php else: ?>
                                    <span class="badge badge-success">In Stock</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="7" class="empty-state">No products found</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Product Report Modal -->
<div id="productReportModal" class="modal" style="display: none;">
    <div class="modal-backdrop" onclick="closeProductReportModal()"></div>
    <div class="modal-content">
        <div class="modal-header">
            <h2>Generate Inventory Report</h2>
            <button type="button" class="modal-close" onclick="closeProductReportModal()">&times;</button>
        </div>
        
        <div style="padding: 20px; text-align: center;">
            <p style="font-size: 14px; margin-bottom: 20px; color: #666;">
                This will generate a comprehensive inventory report for all products including incoming stock, sales, waste, and detailed transactions.
            </p>
        </div>
        
        <div class="modal-footer">
            <button type="button" class="btn btn-primary" onclick="generateReportFromModal()">Generate Report</button>
            <button type="button" class="btn btn-secondary" onclick="closeProductReportModal()">Cancel</button>
        </div>
    </div>
</div>

<!-- Update Stock Modal -->
<div id="updateStockModal" class="modal" style="display: none;">
    <div class="modal-backdrop" onclick="closeUpdateStockModal()"></div>
    <div class="modal-content">
        <div class="modal-header">
            <h2 id="modalTitle">Update Stock</h2>
            <button type="button" class="modal-close" onclick="closeUpdateStockModal()">&times;</button>
        </div>
        
        <div class="form-row">
            <div class="form-group">
                <label>Current Stock</label>
                <input type="text" id="modalCurrentStock" readonly style="background: #f1f5f9;">
            </div>
            <div class="form-group">
                <label>Packing Details</label>
                <input type="text" id="modalPackingDetails" readonly style="background: #f1f5f9;">
            </div>
            <div class="form-group">
                <label>Low Stock Threshold</label>
                <input type="text" id="modalLowStockThreshold" readonly style="background: #f1f5f9;">
            </div>
        </div>
        
        <form method="POST" action="" id="updateStockForm">
            <input type="hidden" name="product_id" id="modalProductId" value="">
            
            <div class="form-row">
                <div class="form-group">
                    <label for="movement_type">Movement Type *</label>
                    <select id="movement_type" name="movement_type" required onchange="updateBatchOptions()">
                        <option value="purchase">Purchase/Add Stock</option>
                        <option value="sale">Sale/Remove Stock</option>
                        <option value="adjustment">Adjustment</option>
                        <option value="return">Return</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="quantity">Quantity *</label>
                    <input type="number" id="quantity" name="quantity" min="1" required>
                </div>
            </div>

            <div class="form-row" id="batchSection" style="display: none;">
                <div class="form-group">
                    <label for="batch_id">Select Batch (FIFO) *</label>
                    <select id="batch_id" name="batch_id" style="width: 100%;">
                        <option value="">-- Choose Batch --</option>
                    </select>
                    <small style="color: #6b7280; margin-top: 4px; display: block;">Shows available batches in order (earliest first)</small>
                </div>
            </div>
            
            <div class="form-group">
                <label for="notes">Notes</label>
                <textarea id="notes" name="notes" rows="3"></textarea>
            </div>
            
            <div class="modal-footer">
                <button type="submit" name="update_stock" class="btn btn-primary">Update Stock</button>
                <button type="button" class="btn btn-secondary" onclick="closeUpdateStockModal()">Cancel</button>
            </div>
        </form>
    </div>
</div>
    
<?php if (count($movements) > 0): ?>
    <div class="card">
        <div class="card-header">
            <h2>Stock Movement History</h2>
        </div>
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Type</th>
                        <th>Quantity</th>
                        <th>Notes</th>
                        <th>Updated By</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($movements as $movement): ?>
                        <tr>
                            <td><?php echo formatDateTime($movement['created_at']); ?></td>
                            <td>
                                <span class="badge badge-<?php echo $movement['movement_type'] === 'purchase' || $movement['movement_type'] === 'return' ? 'success' : 'danger'; ?>">
                                    <?php echo ucfirst($movement['movement_type']); ?>
                                </span>
                            </td>
                            <td><?php echo $movement['quantity'] > 0 ? '+' : ''; ?><?php echo $movement['quantity']; ?></td>
                            <td><?php echo htmlspecialchars($movement['notes'] ?? '-'); ?></td>
                            <td><?php echo htmlspecialchars($movement['created_by_name'] ?? 'System'); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<script>
function applySearch() {
    const search = document.querySelector('.search-input').value;
    const url = new URL(window.location.href);
    if (search) {
        url.searchParams.set('search', search);
    } else {
        url.searchParams.delete('search');
    }
    window.location.href = url.toString();
}

function openUpdateStockModal(productId, productName) {
    // Fetch product details
    const xhr = new XMLHttpRequest();
    xhr.onreadystatechange = function() {
        if (this.readyState === 4) {
            if (this.status === 200) {
                try {
                    const response = JSON.parse(this.responseText);
                    const product = response.data || response; // Handle both nested and direct responses
                    
                    // Populate modal fields
                    document.getElementById('modalTitle').textContent = 'Update Stock: ' + productName;
                    document.getElementById('modalProductId').value = productId;
                    document.getElementById('modalCurrentStock').value = product.stock_quantity || '0';
                    document.getElementById('modalPackingDetails').value = product.packing_details || '-';
                    document.getElementById('modalLowStockThreshold').value = product.low_stock_threshold || '0';
                    
                    // Reset form fields
                    document.getElementById('movement_type').value = 'purchase';
                    document.getElementById('quantity').value = '';
                    document.getElementById('notes').value = '';
                    document.getElementById('batch_id').value = '';
                    
                    // Load batches for this product
                    loadBatchesForProduct(productId);
                    
                    // Show modal
                    document.getElementById('updateStockModal').style.display = 'flex';
                } catch (e) {
                    alert('Error parsing product data: ' + e.message);
                    console.error('API Response:', this.responseText);
                }
            } else {
                alert('Error loading product details. Status: ' + this.status);
                console.error('API Error Response:', this.responseText);
            }
        }
    };
    
    xhr.open('GET', '../api/get_product_details.php?product_id=' + productId, true);
    xhr.send();
}

function loadBatchesForProduct(productId) {
    const xhr = new XMLHttpRequest();
    xhr.onreadystatechange = function() {
        if (this.readyState === 4 && this.status === 200) {
            try {
                const batches = JSON.parse(this.responseText);
                const batchSelect = document.getElementById('batch_id');
                batchSelect.innerHTML = '<option value="">-- Choose Batch --</option>';
                
                if (batches && batches.length > 0) {
                    batches.forEach(function(batch) {
                        const option = document.createElement('option');
                        option.value = batch.id;
                        option.textContent = batch.batch_number + ' (Available: ' + batch.quantity_available + ')';
                        if (batch.expiry_date) {
                            option.textContent += ' - Exp: ' + batch.expiry_date;
                        }
                        batchSelect.appendChild(option);
                    });
                }
            } catch (e) {
                console.error('Error loading batches:', e);
            }
        }
    };
    xhr.open('GET', '../api/get_product_batches.php?product_id=' + productId, true);
    xhr.send();
}

function updateBatchOptions() {
    const movementType = document.getElementById('movement_type').value;
    const batchSection = document.getElementById('batchSection');
    
    // Show batch section for sale and adjustment movements (removes from inventory)
    if (movementType === 'sale' || movementType === 'adjustment') {
        batchSection.style.display = 'block';
        document.getElementById('batch_id').required = true;
    } else {
        batchSection.style.display = 'none';
        document.getElementById('batch_id').required = false;
    }
}

function closeUpdateStockModal() {
    document.getElementById('updateStockModal').style.display = 'none';
}

// Close modal when clicking on backdrop
document.addEventListener('DOMContentLoaded', function() {
    const modal = document.getElementById('updateStockModal');
    if (modal) {
        modal.addEventListener('click', function(e) {
            if (e.target === modal.querySelector('.modal-backdrop')) {
                closeUpdateStockModal();
            }
        });
    }
    
    // Handle modal form submission
    const updateStockForm = document.getElementById('updateStockForm');
    if (updateStockForm) {
        updateStockForm.addEventListener('submit', function(e) {
            const quantity = document.getElementById('quantity').value;
            if (!quantity || parseFloat(quantity) <= 0) {
                e.preventDefault();
                alert('Please enter a valid quantity');
                return false;
            }
            // Allow form to submit normally - page will reload with success/error message
        });
    }
    
    // If there's a success message, close the modal
    const successMsg = document.querySelector('.alert-success');
    if (successMsg && successMsg.textContent.includes('Stock updated')) {
        setTimeout(function() {
            closeUpdateStockModal();
        }, 500);
    }
});

// Generate Product Report
function generateProductReport(productId) {
    if (!productId) {
        alert('Please select a product first');
        return;
    }
    const productName = document.getElementById('modalTitle').textContent.replace('Update Stock: ', '');
    window.open('../reports/product_report.php?product_id=' + productId + '&product_name=' + encodeURIComponent(productName), '_blank');
}

// Product Report Modal Functions
function openProductReportModal() {
    document.getElementById('productReportModal').style.display = 'flex';
}

function closeProductReportModal() {
    document.getElementById('productReportModal').style.display = 'none';
}

function generateReportFromModal() {
    // Generate report for all products
    window.open('../reports/inventory_report.php', '_blank');
    closeProductReportModal();
}

// Close product report modal when clicking on backdrop
document.addEventListener('DOMContentLoaded', function() {
    const modal = document.getElementById('productReportModal');
    if (modal) {
        modal.addEventListener('click', function(e) {
            if (e.target === modal.querySelector('.modal-backdrop')) {
                closeProductReportModal();
            }
        });
    }
});
</script>

<style>
.highlight {
    background-color: #fef3c7 !important;
}

/* Modal Styles */
.modal {
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    display: flex;
    align-items: center;
    justify-content: center;
    z-index: 1000;
}

.modal-backdrop {
    position: absolute;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: rgba(0, 0, 0, 0.5);
    backdrop-filter: blur(4px);
    -webkit-backdrop-filter: blur(4px);
}

.modal-content {
    position: relative;
    background: white;
    border-radius: 12px;
    box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1);
    max-width: 600px;
    width: 90%;
    max-height: 90vh;
    overflow-y: auto;
    padding: 32px;
    z-index: 1001;
}

.modal-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 24px;
    padding-bottom: 16px;
    border-bottom: 1px solid #e5e7eb;
}

.modal-header h2 {
    margin: 0;
    font-size: 24px;
    color: #1e293b;
}

.modal-close {
    background: none;
    border: none;
    font-size: 28px;
    cursor: pointer;
    color: #6b7280;
    padding: 0;
    width: 32px;
    height: 32px;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: color 0.2s ease;
}

.modal-close:hover {
    color: #1e293b;
}

.modal-footer {
    display: flex;
    gap: 12px;
    margin-top: 24px;
    padding-top: 16px;
    border-top: 1px solid #e5e7eb;
}

.modal-footer .btn {
    flex: 1;
}

@media (max-width: 768px) {
    .modal-content {
        padding: 20px;
    }
}
</style>

<?php include '../includes/footer.php'; ?>

