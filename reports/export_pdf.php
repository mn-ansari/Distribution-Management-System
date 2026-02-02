<?php
/**
 * PDF Export Handler
 * Distribution Management System
 * Note: This uses browser print-to-PDF functionality
 * For production, consider using libraries like TCPDF or FPDF
 */

require_once '../config/config.php';
requireLogin();

$report_type = sanitizeInput($_GET['type'] ?? 'sales');
$date_from = sanitizeInput($_GET['date_from'] ?? date('Y-m-01'));
$date_to = sanitizeInput($_GET['date_to'] ?? getCurrentDate());

$conn = getDBConnection();

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Export Report - <?php echo ucfirst($report_type); ?></title>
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
        }
        
        .header {
            text-align: center;
            margin-bottom: 30px;
            border-bottom: 2px solid #000;
            padding-bottom: 10px;
        }
        
        .header h1 {
            font-size: 24px;
            margin-bottom: 5px;
        }
        
        .header p {
            font-size: 14px;
            color: #666;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 20px;
        }
        
        table th, table td {
            border: 1px solid #ddd;
            padding: 8px;
            text-align: left;
        }
        
        table th {
            background-color: #f2f2f2;
            font-weight: bold;
        }
        
        .summary {
            margin: 20px 0;
            padding: 15px;
            background-color: #f9f9f9;
            border: 1px solid #ddd;
        }
        
        .summary h3 {
            margin-bottom: 10px;
        }
        
        .footer {
            margin-top: 30px;
            text-align: center;
            font-size: 10px;
            color: #666;
            border-top: 1px solid #ddd;
            padding-top: 10px;
        }
        
        @media print {
            body {
                padding: 10px;
            }
            
            .no-print {
                display: none;
            }
        }
    </style>
</head>
<body>
    <div class="no-print" style="margin-bottom: 20px; text-align: center;">
        <button onclick="window.print()" style="padding: 10px 20px; font-size: 16px; background: #2563eb; color: white; border: none; border-radius: 5px; cursor: pointer;">Print / Save as PDF</button>
        <button onclick="window.close()" style="padding: 10px 20px; font-size: 16px; background: #64748b; color: white; border: none; border-radius: 5px; cursor: pointer; margin-left: 10px;">Close</button>
    </div>
    
    <div class="header">
        <h1><?php echo SITE_NAME; ?></h1>
        <h2><?php echo ucfirst($report_type); ?> Report</h2>
        <p>Generated on: <?php echo formatDateTime(getCurrentDateTime()); ?></p>
        <p>Period: <?php echo formatDate($date_from); ?> to <?php echo formatDate($date_to); ?></p>
    </div>
    
    <?php if ($report_type === 'sales'): ?>
        <?php
        $query = "SELECT 
                    s.sale_date,
                    COUNT(DISTINCT s.order_id) as total_orders,
                    SUM(s.quantity) as total_quantity,
                    SUM(s.total_amount) as total_amount,
                    COUNT(DISTINCT s.product_id) as unique_products
                  FROM sales s 
                  WHERE s.sale_date BETWEEN ? AND ?
                  GROUP BY s.sale_date
                  ORDER BY s.sale_date DESC";
        $stmt = mysqli_prepare($conn, $query);
        mysqli_stmt_bind_param($stmt, "ss", $date_from, $date_to);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        
        $total_orders = 0;
        $total_quantity = 0;
        $total_amount = 0;
        $sales_data = [];
        while ($row = mysqli_fetch_assoc($result)) {
            $sales_data[] = $row;
            $total_orders += $row['total_orders'];
            $total_quantity += $row['total_quantity'];
            $total_amount += $row['total_amount'];
        }
        mysqli_stmt_close($stmt);
        ?>
        
        <div class="summary">
            <h3>Summary</h3>
            <p><strong>Total Orders:</strong> <?php echo $total_orders; ?></p>
            <p><strong>Total Quantity Sold:</strong> <?php echo $total_quantity; ?></p>
            <p><strong>Total Sales Amount:</strong> <?php echo formatCurrency($total_amount); ?></p>
        </div>
        
        <table>
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Orders</th>
                    <th>Products</th>
                    <th>Quantity</th>
                    <th>Amount</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($sales_data as $row): ?>
                    <tr>
                        <td><?php echo formatDate($row['sale_date']); ?></td>
                        <td><?php echo $row['total_orders']; ?></td>
                        <td><?php echo $row['unique_products']; ?></td>
                        <td><?php echo $row['total_quantity']; ?></td>
                        <td><?php echo formatCurrency($row['total_amount']); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td><strong>Total</strong></td>
                    <td><strong><?php echo $total_orders; ?></strong></td>
                    <td>-</td>
                    <td><strong><?php echo $total_quantity; ?></strong></td>
                    <td><strong><?php echo formatCurrency($total_amount); ?></strong></td>
                </tr>
            </tfoot>
        </table>
        
    <?php elseif ($report_type === 'inventory'): ?>
        <?php
        $query = "SELECT 
                    p.name,
                    p.sku,
                    c.name as category_name,
                    p.stock_quantity,
                    p.low_stock_threshold,
                    p.purchase_price,
                    p.sale_price,
                    (p.stock_quantity * p.purchase_price) as total_value
                  FROM products p
                  LEFT JOIN categories c ON p.category_id = c.id
                  WHERE p.status = 'active'
                  ORDER BY p.name";
        $result = mysqli_query($conn, $query);
        
        $total_value = 0;
        $low_stock_count = 0;
        $inventory_data = [];
        while ($row = mysqli_fetch_assoc($result)) {
            $inventory_data[] = $row;
            $total_value += $row['total_value'];
            if ($row['stock_quantity'] <= $row['low_stock_threshold']) {
                $low_stock_count++;
            }
        }
        ?>
        
        <div class="summary">
            <h3>Summary</h3>
            <p><strong>Total Products:</strong> <?php echo count($inventory_data); ?></p>
            <p><strong>Low Stock Items:</strong> <?php echo $low_stock_count; ?></p>
            <p><strong>Total Inventory Value:</strong> <?php echo formatCurrency($total_value); ?></p>
        </div>
        
        <table>
            <thead>
                <tr>
                    <th>Product Name</th>
                    <th>SKU</th>
                    <th>Category</th>
                    <th>Stock</th>
                    <th>Threshold</th>
                    <th>Purchase Price</th>
                    <th>Trade Price (TP)</th>
                    <th>Total Value</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($inventory_data as $row): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($row['name']); ?></td>
                        <td><?php echo htmlspecialchars($row['sku']); ?></td>
                        <td><?php echo htmlspecialchars($row['category_name'] ?? 'N/A'); ?></td>
                        <td><?php echo $row['stock_quantity']; ?></td>
                        <td><?php echo $row['low_stock_threshold']; ?></td>
                        <td><?php echo formatCurrency($row['purchase_price']); ?></td>
                        <td><?php echo formatCurrency($row['sale_price']); ?></td>
                        <td><?php echo formatCurrency($row['total_value']); ?></td>
                        <td><?php echo $row['stock_quantity'] <= $row['low_stock_threshold'] ? 'Low Stock' : 'In Stock'; ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        
    <?php elseif ($report_type === 'employee'): ?>
        <?php
        $query = "SELECT 
                    u.full_name,
                    COUNT(DISTINCT s.order_id) as total_orders,
                    SUM(s.quantity) as total_quantity,
                    SUM(s.total_amount) as total_sales,
                    COUNT(DISTINCT DATE(s.sale_date)) as active_days
                  FROM users u
                  LEFT JOIN sales s ON u.id = s.sold_by AND s.sale_date BETWEEN ? AND ?
                  WHERE u.role = 'employee' AND u.status = 'active'
                  GROUP BY u.id, u.full_name
                  ORDER BY total_sales DESC";
        $stmt = mysqli_prepare($conn, $query);
        mysqli_stmt_bind_param($stmt, "ss", $date_from, $date_to);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        
        $employee_data = [];
        while ($row = mysqli_fetch_assoc($result)) {
            $employee_data[] = $row;
        }
        mysqli_stmt_close($stmt);
        ?>
        
        <table>
            <thead>
                <tr>
                    <th>Employee Name</th>
                    <th>Total Orders</th>
                    <th>Total Quantity Sold</th>
                    <th>Total Sales</th>
                    <th>Active Days</th>
                    <th>Average Sales/Day</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($employee_data as $row): ?>
                    <tr>
                        <td><strong><?php echo htmlspecialchars($row['full_name']); ?></strong></td>
                        <td><?php echo $row['total_orders']; ?></td>
                        <td><?php echo $row['total_quantity']; ?></td>
                        <td><?php echo formatCurrency($row['total_sales']); ?></td>
                        <td><?php echo $row['active_days']; ?></td>
                        <td>
                            <?php 
                            $avg = $row['active_days'] > 0 ? $row['total_sales'] / $row['active_days'] : 0;
                            echo formatCurrency($avg);
                            ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
    
    <div class="footer">
        <p>This report was generated by <?php echo SITE_NAME; ?> on <?php echo formatDateTime(getCurrentDateTime()); ?></p>
    </div>
    
    <script>
        // Auto-print on load (optional)
        // window.onload = function() {
        //     window.print();
        // }
    </script>
</body>
</html>

<?php
closeDBConnection($conn);
?>

