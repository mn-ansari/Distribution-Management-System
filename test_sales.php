<?php
require_once 'config/config.php';
requireLogin();

$conn = getDBConnection();

echo "<h1>Sales Records Test</h1>";

// Check total sales records
$total_query = "SELECT COUNT(*) as total FROM sales";
$total_result = mysqli_query($conn, $total_query);
$total_row = mysqli_fetch_assoc($total_result);
echo "<p><strong>Total Sales Records in Database:</strong> " . $total_row['total'] . "</p>";

// Check today's sales
$today = date('Y-m-d');
$today_query = "SELECT COUNT(*) as total, SUM(total_amount) as total_amount FROM sales WHERE sale_date = ?";
$today_stmt = mysqli_prepare($conn, $today_query);
mysqli_stmt_bind_param($today_stmt, "s", $today);
mysqli_stmt_execute($today_stmt);
$today_result = mysqli_stmt_get_result($today_stmt);
$today_row = mysqli_fetch_assoc($today_result);
echo "<p><strong>Today's Sales (</strong> $today <strong>):</strong></p>";
echo "<ul>";
echo "<li>Record Count: " . ($today_row['total'] ?? 0) . "</li>";
echo "<li>Total Amount: Rs. " . number_format($today_row['total_amount'] ?? 0, 2) . "</li>";
echo "</ul>";

// Check recent sales records
echo "<h2>Recent Sales Records:</h2>";
$recent_query = "SELECT s.*, o.order_number, p.name as product_name FROM sales s 
                 LEFT JOIN orders o ON s.order_id = o.id 
                 LEFT JOIN products p ON s.product_id = p.id 
                 ORDER BY s.created_at DESC LIMIT 10";
$recent_result = mysqli_query($conn, $recent_query);

if (mysqli_num_rows($recent_result) > 0) {
    echo "<table border='1' cellpadding='5'>";
    echo "<tr><th>Order</th><th>Product</th><th>Qty</th><th>Unit Price</th><th>Total</th><th>Sale Date</th><th>Created</th></tr>";
    while ($row = mysqli_fetch_assoc($recent_result)) {
        echo "<tr>";
        echo "<td>" . ($row['order_number'] ?? 'N/A') . "</td>";
        echo "<td>" . ($row['product_name'] ?? 'N/A') . "</td>";
        echo "<td>" . $row['quantity'] . "</td>";
        echo "<td>Rs. " . number_format($row['unit_price'], 2) . "</td>";
        echo "<td>Rs. " . number_format($row['total_amount'], 2) . "</td>";
        echo "<td>" . $row['sale_date'] . "</td>";
        echo "<td>" . $row['created_at'] . "</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p><strong>No sales records found!</strong></p>";
}

// Check recent orders
echo "<h2>Recent Orders (to verify bills exist):</h2>";
$orders_query = "SELECT id, order_number, total_amount, created_at FROM orders ORDER BY created_at DESC LIMIT 10";
$orders_result = mysqli_query($conn, $orders_query);

if (mysqli_num_rows($orders_result) > 0) {
    echo "<table border='1' cellpadding='5'>";
    echo "<tr><th>Order #</th><th>Total</th><th>Created</th></tr>";
    while ($row = mysqli_fetch_assoc($orders_result)) {
        echo "<tr>";
        echo "<td>" . $row['order_number'] . "</td>";
        echo "<td>Rs. " . number_format($row['total_amount'], 2) . "</td>";
        echo "<td>" . $row['created_at'] . "</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p><strong>No orders found!</strong></p>";
}

closeDBConnection($conn);
?>
