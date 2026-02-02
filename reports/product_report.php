<?php
/**
 * Product Monthly Report
 * Shows incoming stock, refills, sales, and waste
 */

require_once '../config/config.php';
requireLogin();

$product_id = intval($_GET['product_id'] ?? 0);
$product_name = sanitizeInput($_GET['product_name'] ?? '');

if ($product_id <= 0) {
    die('Invalid product ID');
}

$conn = getDBConnection();

// Get product details
$stmt = mysqli_prepare($conn, "SELECT * FROM products WHERE id = ?");
mysqli_stmt_bind_param($stmt, "i", $product_id);
mysqli_stmt_execute($stmt);
$product = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$product) {
    die('Product not found');
}

// Get current month start and end dates
$month_start = date('Y-m-01');
$month_end = date('Y-m-t');

// Calculate metrics for the current month

// 1. Total Purchases
$stmt = mysqli_prepare($conn, "SELECT SUM(quantity) as total FROM stock_movements WHERE product_id = ? AND movement_type IN ('purchase', 'return') AND DATE(created_at) BETWEEN ? AND ?");
mysqli_stmt_bind_param($stmt, "iss", $product_id, $month_start, $month_end);
mysqli_stmt_execute($stmt);
$purchases = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
$total_purchases = floatval($purchases['total'] ?? 0);
mysqli_stmt_close($stmt);

// 2. Number of refills (count of purchase movements)
$stmt = mysqli_prepare($conn, "SELECT COUNT(*) as refill_count FROM stock_movements WHERE product_id = ? AND movement_type = 'purchase' AND DATE(created_at) BETWEEN ? AND ?");
mysqli_stmt_bind_param($stmt, "iss", $product_id, $month_start, $month_end);
mysqli_stmt_execute($stmt);
$refills = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
$refill_count = intval($refills['refill_count'] ?? 0);
mysqli_stmt_close($stmt);

// 3. Total Sold (from sales table)
$stmt = mysqli_prepare($conn, "SELECT SUM(quantity) as total_sold FROM sales WHERE product_id = ? AND DATE(created_at) BETWEEN ? AND ?");
mysqli_stmt_bind_param($stmt, "iss", $product_id, $month_start, $month_end);
mysqli_stmt_execute($stmt);
$sales_data = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
$total_sold = floatval($sales_data['total_sold'] ?? 0);
mysqli_stmt_close($stmt);

// 4. Waste (from stock returns)
$stmt = mysqli_prepare($conn, "SELECT SUM(return_quantity) as waste_qty FROM stock_returns WHERE product_id = ? AND DATE(returned_at) BETWEEN ? AND ?");
mysqli_stmt_bind_param($stmt, "iss", $product_id, $month_start, $month_end);
mysqli_stmt_execute($stmt);
$waste_data = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
$waste_quantity = floatval($waste_data['waste_qty'] ?? 0);
mysqli_stmt_close($stmt);

// Get detailed transactions for the month
$transactions = [];

// Get stock movements
$stmt = mysqli_prepare($conn, "SELECT 'Stock Movement' as type, DATE(created_at) as date, movement_type, quantity, notes as description FROM stock_movements WHERE product_id = ? AND DATE(created_at) BETWEEN ? AND ? ORDER BY created_at DESC");
mysqli_stmt_bind_param($stmt, "iss", $product_id, $month_start, $month_end);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
while ($row = mysqli_fetch_assoc($result)) {
    $transactions[] = $row;
}
mysqli_stmt_close($stmt);

// Get sales
$stmt = mysqli_prepare($conn, "SELECT 'Sale' as type, DATE(created_at) as date, '' as movement_type, quantity, '' as description FROM sales WHERE product_id = ? AND DATE(created_at) BETWEEN ? AND ? ORDER BY created_at DESC");
mysqli_stmt_bind_param($stmt, "iss", $product_id, $month_start, $month_end);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
while ($row = mysqli_fetch_assoc($result)) {
    $transactions[] = $row;
}
mysqli_stmt_close($stmt);

// Get returns
$stmt = mysqli_prepare($conn, "SELECT 'Waste/Return' as type, DATE(returned_at) as date, '' as movement_type, return_quantity as quantity, reason as description FROM stock_returns WHERE product_id = ? AND DATE(returned_at) BETWEEN ? AND ? ORDER BY returned_at DESC");
mysqli_stmt_bind_param($stmt, "iss", $product_id, $month_start, $month_end);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
while ($row = mysqli_fetch_assoc($result)) {
    $transactions[] = $row;
}
mysqli_stmt_close($stmt);

// Sort transactions by date descending
usort($transactions, function($a, $b) {
    return strtotime($b['date']) - strtotime($a['date']);
});

closeDBConnection($conn);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Product Report - <?php echo htmlspecialchars($product['name']); ?></title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: Arial, sans-serif;
            padding: 20px;
            font-size: 12px;
            line-height: 1.6;
            color: #333;
        }
        
        .header {
            text-align: center;
            margin-bottom: 30px;
            border-bottom: 2px solid #000;
            padding-bottom: 15px;
        }
        
        .header h1 {
            font-size: 24px;
            margin-bottom: 5px;
            color: #1e293b;
        }
        
        .header p {
            font-size: 11px;
            color: #666;
        }
        
        .section {
            margin-bottom: 30px;
        }
        
        .section-title {
            background: #2563eb;
            color: white;
            padding: 10px;
            font-weight: bold;
            font-size: 13px;
            margin-bottom: 15px;
            border-radius: 4px;
        }
        
        .product-info {
            background: #f9fafb;
            border: 1px solid #e5e7eb;
            padding: 15px;
            margin-bottom: 20px;
            border-radius: 4px;
        }
        
        .info-row {
            display: flex;
            justify-content: space-between;
            padding: 8px 0;
            border-bottom: 1px solid #e5e7eb;
        }
        
        .info-row:last-child {
            border-bottom: none;
        }
        
        .info-label {
            font-weight: bold;
            color: #1e293b;
            min-width: 150px;
        }
        
        .info-value {
            color: #666;
        }
        
        .metrics {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .metric-card {
            background: #f9fafb;
            border: 1px solid #e5e7eb;
            padding: 15px;
            border-radius: 4px;
            text-align: center;
        }
        
        .metric-label {
            font-size: 11px;
            color: #666;
            margin-bottom: 5px;
        }
        
        .metric-value {
            font-size: 24px;
            font-weight: bold;
            color: #2563eb;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
            margin: 15px 0;
        }
        
        th {
            background: #2563eb;
            color: white;
            padding: 10px;
            text-align: left;
            font-weight: bold;
            font-size: 12px;
            border: 1px solid #2563eb;
        }
        
        td {
            padding: 10px;
            border: 1px solid #e5e7eb;
            font-size: 11px;
        }
        
        tbody tr:nth-child(even) {
            background: #f9fafb;
        }
        
        .footer {
            text-align: center;
            margin-top: 30px;
            padding-top: 15px;
            border-top: 1px solid #e5e7eb;
            font-size: 10px;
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
            }
            .header {
                page-break-inside: avoid;
            }
            .section {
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
        <h1>PRODUCT MONTHLY REPORT</h1>
        <p>HAN Enterprises</p>
        <p>Report Period: <?php echo date('F 1, Y', strtotime($month_start)); ?> to <?php echo date('F t, Y', strtotime($month_end)); ?></p>
    </div>
    
    <div class="section">
        <div class="section-title">PRODUCT INFORMATION</div>
        <div class="product-info">
            <div class="info-row">
                <span class="info-label">Product Name:</span>
                <span class="info-value"><?php echo htmlspecialchars($product['name']); ?></span>
            </div>
            <div class="info-row">
                <span class="info-label">SKU:</span>
                <span class="info-value"><?php echo htmlspecialchars($product['sku']); ?></span>
            </div>
            <div class="info-row">
                <span class="info-label">Packing Details:</span>
                <span class="info-value"><?php echo htmlspecialchars($product['packing_details'] ?? '-'); ?></span>
            </div>
            <div class="info-row">
                <span class="info-label">Current Stock:</span>
                <span class="info-value"><?php echo number_format($product['stock_quantity'], 0); ?> units</span>
            </div>
        </div>
    </div>
    
    <div class="section">
        <div class="section-title">MONTHLY SUMMARY</div>
        <div class="metrics">
            <div class="metric-card">
                <div class="metric-label">Total Incoming Stock</div>
                <div class="metric-value"><?php echo number_format($total_purchases, 0); ?></div>
            </div>
            <div class="metric-card">
                <div class="metric-label">Number of Refills</div>
                <div class="metric-value"><?php echo $refill_count; ?></div>
            </div>
            <div class="metric-card">
                <div class="metric-label">Total Sold</div>
                <div class="metric-value"><?php echo number_format($total_sold, 0); ?></div>
            </div>
            <div class="metric-card">
                <div class="metric-label">Waste/Return</div>
                <div class="metric-value"><?php echo number_format($waste_quantity, 0); ?></div>
            </div>
        </div>
    </div>
    
    <?php if (!empty($transactions)): ?>
    <div class="section">
        <div class="section-title">TRANSACTION DETAILS</div>
        <table>
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Type</th>
                    <th>Quantity</th>
                    <th>Description</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($transactions as $trans): ?>
                <tr>
                    <td><?php echo date('d/m/Y', strtotime($trans['date'])); ?></td>
                    <td>
                        <?php echo htmlspecialchars($trans['type']); ?>
                        <?php if ($trans['movement_type']): ?>
                            (<?php echo ucfirst(htmlspecialchars($trans['movement_type'])); ?>)
                        <?php endif; ?>
                    </td>
                    <td><?php echo number_format($trans['quantity'], 2); ?></td>
                    <td><?php echo htmlspecialchars($trans['description'] ?? '-'); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php else: ?>
    <div class="section">
        <div class="no-data">No transactions found for this period.</div>
    </div>
    <?php endif; ?>
    
    <div class="footer">
        <p>Generated on <?php echo date('d F Y H:i:s'); ?> | Use browser print function to save as PDF</p>
    </div>
    
    <script>
        // Auto-print on load (optional - uncomment to auto-print)
        // window.onload = function() {
        //     window.print();
        // }
    </script>
</body>
</html>
