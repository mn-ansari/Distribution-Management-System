<?php
/**
 * Comprehensive Inventory Report
 * Shows all products with metrics: incoming stock, refills, sales, and waste
 */

require_once '../config/config.php';
requireLogin();

$conn = getDBConnection();

// Get current month start and end dates
$month_start = date('Y-m-01');
$month_end = date('Y-m-t');

// Get all active products
$stmt = mysqli_prepare($conn, "SELECT * FROM products WHERE status = 'active' ORDER BY name");
mysqli_stmt_execute($stmt);
$products_result = mysqli_stmt_get_result($stmt);
$products = [];

$total_incoming = 0;
$total_refills = 0;
$total_sold = 0;
$total_waste = 0;

while ($product = mysqli_fetch_assoc($products_result)) {
    // Calculate metrics for each product
    
    // 1. Total Incoming (Purchases + Returns)
    $stmt2 = mysqli_prepare($conn, "SELECT SUM(quantity) as total FROM stock_movements WHERE product_id = ? AND movement_type IN ('purchase', 'incoming') AND DATE(created_at) BETWEEN ? AND ?");
    mysqli_stmt_bind_param($stmt2, "iss", $product['id'], $month_start, $month_end);
    mysqli_stmt_execute($stmt2);
    $purchases = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt2));
    $product['total_purchases'] = floatval($purchases['total'] ?? 0);
    mysqli_stmt_close($stmt2);
    
    // 2. Number of Refills (count of distinct batches received)
    $stmt2 = mysqli_prepare($conn, "SELECT COUNT(DISTINCT batch_number) as refill_count FROM product_batches WHERE product_id = ? AND DATE(created_at) BETWEEN ? AND ?");
    mysqli_stmt_bind_param($stmt2, "iss", $product['id'], $month_start, $month_end);
    mysqli_stmt_execute($stmt2);
    $refills = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt2));
    $product['refill_count'] = intval($refills['refill_count'] ?? 0);
    mysqli_stmt_close($stmt2);
    
    // 3. Total Sold
    $stmt2 = mysqli_prepare($conn, "SELECT SUM(quantity) as total_sold FROM sales WHERE product_id = ? AND DATE(created_at) BETWEEN ? AND ?");
    mysqli_stmt_bind_param($stmt2, "iss", $product['id'], $month_start, $month_end);
    mysqli_stmt_execute($stmt2);
    $sales_data = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt2));
    $product['total_sold'] = floatval($sales_data['total_sold'] ?? 0);
    mysqli_stmt_close($stmt2);
    
    // 4. Waste (returns from stock_movements)
    $stmt2 = mysqli_prepare($conn, "SELECT SUM(quantity) as waste_qty FROM stock_movements WHERE product_id = ? AND movement_type = 'return' AND DATE(created_at) BETWEEN ? AND ?");
    mysqli_stmt_bind_param($stmt2, "iss", $product['id'], $month_start, $month_end);
    mysqli_stmt_execute($stmt2);
    $waste_data = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt2));
    $product['waste_quantity'] = floatval($waste_data['waste_qty'] ?? 0);
    mysqli_stmt_close($stmt2);
    
    $products[] = $product;
    
    // Calculate totals
    $total_incoming += $product['total_purchases'];
    $total_refills += $product['refill_count'];
    $total_sold += $product['total_sold'];
    $total_waste += $product['waste_quantity'];
}
mysqli_stmt_close($stmt);

closeDBConnection($conn);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inventory Report - All Products</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: Arial, sans-serif;
            padding: 20px;
            font-size: 11px;
            line-height: 1.6;
            color: #333;
        }
        
        .header {
            text-align: center;
            margin-bottom: 25px;
            border-bottom: 2px solid #000;
            padding-bottom: 15px;
        }
        
        .header h1 {
            font-size: 22px;
            margin-bottom: 5px;
            color: #1e293b;
        }
        
        .header p {
            font-size: 10px;
            color: #666;
        }
        
        .summary-section {
            margin-bottom: 25px;
        }
        
        .summary-title {
            background: #2563eb;
            color: white;
            padding: 10px;
            font-weight: bold;
            font-size: 12px;
            margin-bottom: 15px;
            border-radius: 4px;
        }
        
        .summary-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .summary-card {
            background: #f9fafb;
            border: 1px solid #e5e7eb;
            padding: 12px;
            border-radius: 4px;
            text-align: center;
        }
        
        .summary-label {
            font-size: 10px;
            color: #666;
            margin-bottom: 5px;
        }
        
        .summary-value {
            font-size: 20px;
            font-weight: bold;
            color: #2563eb;
        }
        
        .products-section {
            margin-bottom: 25px;
        }
        
        .section-title {
            background: #2563eb;
            color: white;
            padding: 10px;
            font-weight: bold;
            font-size: 12px;
            margin-bottom: 15px;
            border-radius: 4px;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
            margin: 0;
        }
        
        th {
            background: #2563eb;
            color: white;
            padding: 8px;
            text-align: left;
            font-weight: bold;
            font-size: 11px;
            border: 1px solid #2563eb;
        }
        
        td {
            padding: 8px;
            border: 1px solid #e5e7eb;
            font-size: 10px;
        }
        
        tbody tr:nth-child(even) {
            background: #f9fafb;
        }
        
        tbody tr.total-row {
            background: #e0e7ff;
            font-weight: bold;
        }
        
        tbody tr.total-row td {
            border-top: 2px solid #2563eb;
        }
        
        .product-name {
            font-weight: 500;
        }
        
        .number {
            text-align: right;
            font-family: 'Courier New', monospace;
        }
        
        .footer {
            text-align: center;
            margin-top: 25px;
            padding-top: 15px;
            border-top: 1px solid #e5e7eb;
            font-size: 9px;
            color: #999;
        }
        
        .no-data {
            text-align: center;
            padding: 20px;
            color: #999;
            background: #f9fafb;
            border-radius: 4px;
        }
        
        @media print {
            body {
                padding: 0;
                margin: 0;
                font-size: 10px;
            }
            .header {
                page-break-inside: avoid;
            }
            .summary-section {
                page-break-inside: avoid;
            }
            table {
                page-break-inside: avoid;
            }
        }
    </style>
</head>
<body>
    <div class="header">
        <h1>COMPREHENSIVE INVENTORY REPORT</h1>
        <p>HAN Enterprises - All Products</p>
        <p>Report Period: <?php echo date('F 1, Y', strtotime($month_start)); ?> to <?php echo date('F t, Y', strtotime($month_end)); ?></p>
    </div>
    
    <div class="summary-section">
        <div class="summary-title">MONTHLY SUMMARY (ALL PRODUCTS)</div>
        <div class="summary-grid">
            <div class="summary-card">
                <div class="summary-label">Total Incoming Stock</div>
                <div class="summary-value"><?php echo number_format($total_incoming, 0); ?></div>
            </div>
            <div class="summary-card">
                <div class="summary-label">Total Refills</div>
                <div class="summary-value"><?php echo $total_refills; ?></div>
            </div>
            <div class="summary-card">
                <div class="summary-label">Total Sold</div>
                <div class="summary-value"><?php echo number_format($total_sold, 0); ?></div>
            </div>
            <div class="summary-card">
                <div class="summary-label">Total Waste/Return</div>
                <div class="summary-value"><?php echo number_format($total_waste, 0); ?></div>
            </div>
        </div>
    </div>
    
    <?php if (!empty($products)): ?>
    <div class="products-section">
        <div class="section-title">DETAILED PRODUCT METRICS</div>
        <table>
            <thead>
                <tr>
                    <th>Product Name</th>
                    <th>SKU</th>
                    <th>Current Stock</th>
                    <th>Incoming</th>
                    <th>Refills</th>
                    <th>Sold</th>
                    <th>Waste</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($products as $product): ?>
                <tr>
                    <td class="product-name"><?php echo htmlspecialchars($product['name']); ?></td>
                    <td><?php echo htmlspecialchars($product['sku']); ?></td>
                    <td class="number"><?php echo number_format($product['stock_quantity'], 0); ?></td>
                    <td class="number"><?php echo number_format($product['total_purchases'], 0); ?></td>
                    <td class="number"><?php echo $product['refill_count']; ?></td>
                    <td class="number"><?php echo number_format($product['total_sold'], 0); ?></td>
                    <td class="number"><?php echo number_format($product['waste_quantity'], 0); ?></td>
                </tr>
                <?php endforeach; ?>
                <tr class="total-row">
                    <td colspan="3" style="text-align: right; padding-right: 8px;">TOTALS:</td>
                    <td class="number"><?php echo number_format($total_incoming, 0); ?></td>
                    <td class="number"><?php echo $total_refills; ?></td>
                    <td class="number"><?php echo number_format($total_sold, 0); ?></td>
                    <td class="number"><?php echo number_format($total_waste, 0); ?></td>
                </tr>
            </tbody>
        </table>
    </div>
    <?php else: ?>
    <div class="no-data">No products found in the system.</div>
    <?php endif; ?>
    
    <div class="footer">
        <p>Generated on <?php echo date('d F Y H:i:s'); ?> | Use browser print function (Ctrl+P or Cmd+P) to save as PDF</p>
    </div>
    
    <script>
        // Auto-print on load (optional - uncomment to auto-print)
        // window.onload = function() {
        //     window.print();
        // }
    </script>
</body>
</html>
