<?php
/**
 * Orders Management Page
 * HAN Enterprises
 */

require_once '../config/config.php';
requireLogin();

$page_title = 'Orders';
$conn = getDBConnection();

$message = '';
$message_type = '';

// Handle status update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    $order_id = intval($_POST['order_id']);
    $status = sanitizeInput($_POST['status']);
    
    $stmt = mysqli_prepare($conn, "UPDATE orders SET status = ? WHERE id = ?");
    mysqli_stmt_bind_param($stmt, "si", $status, $order_id);
    
    if (mysqli_stmt_execute($stmt)) {
        $message = 'Order status updated successfully';
        $message_type = 'success';
    } else {
        $message = 'Error updating order status';
        $message_type = 'danger';
    }
    mysqli_stmt_close($stmt);
}

// Get filter
$status_filter = sanitizeInput($_GET['status'] ?? '');
$search = sanitizeInput($_GET['search'] ?? '');

$where_conditions = ["1=1"];
$params = [];
$types = '';

if (!empty($status_filter)) {
    $where_conditions[] = "o.status = ?";
    $params[] = $status_filter;
    $types .= 's';
}

if (!empty($search)) {
    $where_conditions[] = "(o.order_number LIKE ? OR o.customer_name LIKE ? OR o.customer_phone LIKE ?)";
    $search_param = "%$search%";
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
    $types .= 'sss';
}

$where_clause = implode(' AND ', $where_conditions);

$query = "SELECT o.*, u.full_name as created_by_name FROM orders o LEFT JOIN users u ON o.created_by = u.id WHERE $where_clause ORDER BY o.created_at DESC";
$stmt = mysqli_prepare($conn, $query);

if (!empty($params)) {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}

mysqli_stmt_execute($stmt);
$orders_result = mysqli_stmt_get_result($stmt);

closeDBConnection($conn);

include '../includes/header.php';
?>

<?php if ($message): ?>
    <div class="alert alert-<?php echo $message_type; ?>"><?php echo $message; ?></div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <h2>Orders</h2>
    </div>
    
    <div class="search-filter-bar">
        <input type="text" class="search-input" placeholder="Search by order number, customer name or phone..." value="<?php echo htmlspecialchars($search); ?>">
        <button type="button" class="btn btn-primary" onclick="applyFilters()">Apply Filters</button>
        <a href="orders.php" class="btn btn-secondary">Reset</a>
    </div>
    
    <div class="table-container">
        <table>
            <thead>
                <tr>
                    <th>Order #</th>
                    <th>Customer</th>
                    <th>Phone</th>
                    <th>Address</th>
                    <th>Amount</th>
                    <th>Status</th>
                    <th>Bill</th>
                    <th>Created By</th>
                    <th>Date</th>
                </tr>
            </thead>
            <tbody>
                <?php if (mysqli_num_rows($orders_result) > 0): ?>
                    <?php while ($order = mysqli_fetch_assoc($orders_result)): ?>
                        <tr>
                            <td><strong><?php echo htmlspecialchars($order['order_number']); ?></strong></td>
                            <td><?php echo htmlspecialchars($order['customer_name']); ?></td>
                            <td><?php echo htmlspecialchars($order['customer_phone'] ?? '-'); ?></td>
                            <td><?php echo htmlspecialchars(substr($order['customer_address'] ?? '-', 0, 50)); ?>...</td>
                            <td><?php echo formatCurrency($order['total_amount']); ?></td>
                            <td>
                                <?php 
                                    $status = strtolower($order['status']);
                                    $badgeClass = 'badge-secondary';
                                    if ($status === 'pending') $badgeClass = 'badge-warning';
                                    elseif ($status === 'delivered') $badgeClass = 'badge-success';
                                    elseif ($status === 'cancelled') $badgeClass = 'badge-danger';
                                ?>
                                <span class="badge <?php echo $badgeClass; ?>"><?php echo ucfirst($order['status']); ?></span>
                            </td>
                            <td><span class="badge badge-primary">Bill Created</span></td>
                            <td><?php echo htmlspecialchars($order['created_by_name'] ?? '-'); ?></td>
                            <td><?php echo formatDate($order['created_at']); ?></td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="9" class="empty-state">No orders found</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Status update removed (orders are shown as 'Bill Created') -->

<script>
function applyFilters() {
    const search = document.querySelector('.search-input').value;
    const url = new URL(window.location.href);
    
    if (search) url.searchParams.set('search', search);
    else url.searchParams.delete('search');
    window.location.href = url.toString();
}
 
</script>

<?php include '../includes/footer.php'; ?>

