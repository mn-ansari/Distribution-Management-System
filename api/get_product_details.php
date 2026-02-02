<?php
/**
 * API Endpoint: Get Product Details
 * Returns product information including packing details
 */

require_once '../config/config.php';

header('Content-Type: application/json');

// Get product ID from request
$product_id = intval($_GET['product_id'] ?? 0);

if ($product_id <= 0) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid product ID']);
    exit;
}

$conn = getDBConnection();

// Query product with packing details
$query = "SELECT id, name, sku, sale_price, stock_quantity, packing_details, low_stock_threshold 
          FROM products 
          WHERE id = ? AND status = 'active'";

$stmt = mysqli_prepare($conn, $query);
mysqli_stmt_bind_param($stmt, "i", $product_id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

if ($row = mysqli_fetch_assoc($result)) {
    echo json_encode([
        'success' => true,
        'data' => [
            'id' => intval($row['id']),
            'name' => $row['name'],
            'sku' => $row['sku'],
            'sale_price' => floatval($row['sale_price']),
            'stock_quantity' => intval($row['stock_quantity']),
            'packing_details' => $row['packing_details'] ?? '',
            'low_stock_threshold' => intval($row['low_stock_threshold'] ?? 0)
        ]
    ]);
} else {
    http_response_code(404);
    echo json_encode(['error' => 'Product not found']);
}

mysqli_stmt_close($stmt);
closeDBConnection($conn);
?>
