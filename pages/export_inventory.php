<?php
require_once '../config/config.php';
requireLogin();

$conn = getDBConnection();

// Fetch active products with category
$query = "SELECT p.*, c.name as category_name FROM products p LEFT JOIN categories c ON p.category_id = c.id WHERE p.status = 'active' ORDER BY p.name";
$res = mysqli_query($conn, $query);

// Prepare filename with timestamp
$ts = date('Ymd_His');
$filename = "inventory_{$ts}.csv";

// Send headers for CSV download
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
// UTF-8 BOM for Excel to recognize encoding
echo "\xEF\xBB\xBF";

$out = fopen('php://output', 'w');
// Header row
fputcsv($out, ['Product Name','SKU','Category','Packing Details','Current Stock','Low Stock Threshold','Status','Action']);

if ($res && mysqli_num_rows($res) > 0) {
    while ($p = mysqli_fetch_assoc($res)) {
        $packing = $p['packing_details'] ?? ($p['packing'] ?? '-');
        $stock = isset($p['stock_quantity']) ? $p['stock_quantity'] : 0;
        $threshold = isset($p['low_stock_threshold']) ? $p['low_stock_threshold'] : 0;
        $status = ($stock <= $threshold) ? 'Low Stock' : 'In Stock';
        $action = 'Update Stock';

        fputcsv($out, [
            $p['name'] ?? '',
            $p['sku'] ?? '',
            $p['category_name'] ?? '',
            $packing,
            $stock,
            $threshold,
            $status,
            $action
        ]);
    }
}

fclose($out);
closeDBConnection($conn);
exit;

?>
