<?php
/**
 * Get Product Batches API
 * Returns all available batches for a product in FIFO order (earliest first)
 */

require_once '../config/config.php';
requireLogin();

$product_id = intval($_GET['product_id'] ?? 0);

if (!$product_id) {
    http_response_code(400);
    echo json_encode(['error' => 'Product ID required']);
    exit;
}

$conn = getDBConnection();

// Get all active batches for this product, ordered by arrival date (FIFO)
$query = "SELECT id, batch_number, cost_price, quantity_received, quantity_available, 
                 arrival_date, expiry_date, supplier_id
          FROM product_batches
          WHERE product_id = ? AND status = 'active'
          ORDER BY arrival_date ASC";

$stmt = mysqli_prepare($conn, $query);
mysqli_stmt_bind_param($stmt, "i", $product_id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

$batches = [];
while ($row = mysqli_fetch_assoc($result)) {
    $batches[] = $row;
}

mysqli_stmt_close($stmt);

header('Content-Type: application/json');
echo json_encode([
    'success' => true,
    'batches' => $batches
]);
