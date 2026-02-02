<?php
/**
 * Order View Page
 * Distribution Management System
 */

require_once '../config/config.php';
requireLogin();

$page_title = 'Order Details';
$conn = getDBConnection();

$order_id = intval($_GET['id'] ?? 0);

if ($order_id <= 0) {
    header('Location: orders.php');
    exit();
}

// Get order
$stmt = mysqli_prepare($conn, "SELECT o.*, u.full_name as created_by_name FROM orders o LEFT JOIN users u ON o.created_by = u.id WHERE o.id = ?");
mysqli_stmt_bind_param($stmt, "i", $order_id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$order = mysqli_fetch_assoc($result);
mysqli_stmt_close($stmt);

if (!$order) {
    header('Location: orders.php');
    exit();
}

// Get order items
$stmt = mysqli_prepare($conn, "SELECT oi.*, p.name as product_name, p.sku FROM order_items oi LEFT JOIN products p ON oi.product_id = p.id WHERE oi.order_id = ?");
mysqli_stmt_bind_param($stmt, "i", $order_id);
mysqli_stmt_execute($stmt);
$items_result = mysqli_stmt_get_result($stmt);

closeDBConnection($conn);

include '../includes/header.php';
?>

<div class="card">
    <div class="card-header">
        <h2>Order Details: <?php echo htmlspecialchars($order['order_number']); ?></h2>
        <a href="orders.php" class="btn btn-secondary">Back to Orders</a>
    </div>
    
    <div class="form-row">
        <div class="form-group">
            <label>Order Number</label>
            <input type="text" value="<?php echo htmlspecialchars($order['order_number']); ?>" readonly style="background: #f1f5f9;">
        </div>
        
        <div class="form-group">
            <label>Status</label>
            <div>
                <?php
                $status_class = $order['status'] === 'delivered' ? 'success' : ($order['status'] === 'cancelled' ? 'danger' : 'warning');
                ?>
                <span class="badge badge-<?php echo $status_class; ?>" style="font-size: 14px; padding: 8px 16px;">
                    <?php echo ucfirst($order['status']); ?>
                </span>
            </div>
        </div>
    </div>
    
    <div class="form-row">
        <div class="form-group">
            <label>Customer Name</label>
            <input type="text" value="<?php echo htmlspecialchars($order['customer_name']); ?>" readonly style="background: #f1f5f9;">
        </div>
        
        <div class="form-group">
            <label>Customer Phone</label>
            <input type="text" value="<?php echo htmlspecialchars($order['customer_phone'] ?? '-'); ?>" readonly style="background: #f1f5f9;">
        </div>
    </div>
    
    <div class="form-group">
        <label>Customer Address</label>
        <textarea readonly style="background: #f1f5f9;"><?php echo htmlspecialchars($order['customer_address'] ?? '-'); ?></textarea>
    </div>
    
    <div class="form-row">
        <div class="form-group">
            <label>Created By</label>
            <input type="text" value="<?php echo htmlspecialchars($order['created_by_name'] ?? '-'); ?>" readonly style="background: #f1f5f9;">
        </div>
        
        <div class="form-group">
            <label>Order Date</label>
            <input type="text" value="<?php echo formatDateTime($order['created_at']); ?>" readonly style="background: #f1f5f9;">
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h2>Order Items</h2>
    </div>
    
    <div class="table-container">
        <table>
            <thead>
                <tr>
                    <th>Product Name</th>
                    <th>SKU</th>
                    <th>Quantity</th>
                    <th>Unit Price</th>
                    <th>Subtotal</th>
                </tr>
            </thead>
            <tbody>
                <?php while ($item = mysqli_fetch_assoc($items_result)): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($item['product_name']); ?></td>
                        <td><?php echo htmlspecialchars($item['sku']); ?></td>
                        <td><?php echo $item['quantity']; ?></td>
                        <td><?php echo formatCurrency($item['unit_price']); ?></td>
                        <td><?php echo formatCurrency($item['subtotal']); ?></td>
                    </tr>
                <?php endwhile; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="4" style="text-align: right;"><strong>Total Amount:</strong></td>
                    <td><strong><?php echo formatCurrency($order['total_amount']); ?></strong></td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>

<?php include '../includes/footer.php'; ?>

