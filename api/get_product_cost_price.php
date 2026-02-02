<?php
/**
 * Get Product Cost Price from Latest Batch
 * Returns cost price and profit information for a product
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

// Get the latest (most recent) batch for this product to show cost price
$query = "SELECT 
    pb.id as batch_id,
    pb.batch_number,
    pb.cost_price,
    p.sale_price,
    (p.sale_price - pb.cost_price) as profit_per_unit,
    ((p.sale_price - pb.cost_price) / pb.cost_price * 100) as profit_margin_percent
FROM product_batches pb
LEFT JOIN products p ON pb.product_id = p.id
WHERE pb.product_id = ? AND pb.status = 'active'
ORDER BY pb.arrival_date DESC
LIMIT 1";

$stmt = mysqli_prepare($conn, $query);
mysqli_stmt_bind_param($stmt, "i", $product_id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$batch_info = mysqli_fetch_assoc($result);
mysqli_stmt_close($stmt);

if ($batch_info) {
    echo json_encode([
        'success' => true,
        'batch_id' => $batch_info['batch_id'],
        'batch_number' => $batch_info['batch_number'],
        'cost_price' => floatval($batch_info['cost_price']),
        'sale_price' => floatval($batch_info['sale_price']),
        'profit_per_unit' => floatval($batch_info['profit_per_unit']),
        'profit_margin_percent' => floatval($batch_info['profit_margin_percent'])
    ]);
} else {
    // Fallback to purchase_price from products table if no batch exists
    $fallback_query = "SELECT id, sale_price, purchase_price FROM products WHERE id = ?";
    $fallback_stmt = mysqli_prepare($conn, $fallback_query);
    mysqli_stmt_bind_param($fallback_stmt, "i", $product_id);
    mysqli_stmt_execute($fallback_stmt);
    $fallback_result = mysqli_stmt_get_result($fallback_stmt);
    $product = mysqli_fetch_assoc($fallback_result);
    mysqli_stmt_close($fallback_stmt);
    
    if ($product) {
        $profit = $product['sale_price'] - $product['purchase_price'];
        $margin = $product['purchase_price'] > 0 ? ($profit / $product['purchase_price'] * 100) : 0;
        
        echo json_encode([
            'success' => true,
            'batch_id' => 0,
            'batch_number' => 'Default (No Batch)',
            'cost_price' => floatval($product['purchase_price']),
            'sale_price' => floatval($product['sale_price']),
            'profit_per_unit' => floatval($profit),
            'profit_margin_percent' => floatval($margin)
        ]);
    } else {
        http_response_code(404);
        echo json_encode(['error' => 'Product not found']);
    }
}
