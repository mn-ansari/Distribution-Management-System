<?php
/**
 * Export Bill to PDF (Print-friendly HTML that can be saved as PDF)
 */

require_once '../config/config.php';
requireLogin();

$bill_id = intval($_GET['id'] ?? 0);
if (!$bill_id) {
    die('Invalid bill ID');
}

$conn = getDBConnection();

// Get bill details
$bill_query = "SELECT o.*, u.full_name as accountant_name
               FROM orders o
               LEFT JOIN users u ON o.created_by = u.id
               WHERE o.id = ? AND o.confirmed = TRUE";
$bill_stmt = mysqli_prepare($conn, $bill_query);
mysqli_stmt_bind_param($bill_stmt, "i", $bill_id);
mysqli_stmt_execute($bill_stmt);
$bill_result = mysqli_stmt_get_result($bill_stmt);

if (mysqli_num_rows($bill_result) == 0) {
    die('Bill not found');
}

$bill = mysqli_fetch_assoc($bill_result);

// Check if bill_description column exists
$has_bill_description = false;
$desc_check = mysqli_query($conn, "SHOW COLUMNS FROM orders LIKE 'bill_description'");
if ($desc_check && mysqli_num_rows($desc_check) > 0) {
    $has_bill_description = true;
}

// Get bill items
$items_query = "SELECT oi.*, p.name as product_name, p.sku as product_code
                FROM order_items oi
                INNER JOIN products p ON oi.product_id = p.id
                WHERE oi.order_id = ?
                ORDER BY oi.id";
$items_stmt = mysqli_prepare($conn, $items_query);
mysqli_stmt_bind_param($items_stmt, "i", $bill_id);
mysqli_stmt_execute($items_stmt);
$items_result = mysqli_stmt_get_result($items_stmt);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bill <?php echo htmlspecialchars($bill['order_number']); ?> - PDF Export</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Arial', sans-serif;
            padding: 40px;
            background: white;
            color: #333;
        }
        
        .bill-header {
            text-align: center;
            border-bottom: 3px solid #1976d2;
            padding-bottom: 20px;
            margin-bottom: 30px;
        }
        
        .bill-header h1 {
            color: #1976d2;
            font-size: 32px;
            margin-bottom: 10px;
        }
        
        .bill-header h2 {
            color: #666;
            font-size: 20px;
            font-weight: normal;
        }
        
        .bill-info {
            display: flex;
            justify-content: space-between;
            margin-bottom: 30px;
            padding: 20px;
            background: #f8f9fa;
            border-radius: 8px;
        }
        
        .bill-info div {
            flex: 1;
        }
        
        .bill-info strong {
            color: #1976d2;
            display: block;
            margin-bottom: 5px;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 30px;
        }
        
        table th {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 12px;
            text-align: left;
            font-weight: 600;
        }
        
        table td {
            padding: 10px 12px;
            border-bottom: 1px solid #e0e0e0;
        }
        
        table tr:hover {
            background: #f8f9fa;
        }
        
        .product-code {
            background: #1976d2;
            color: white;
            padding: 4px 8px;
            border-radius: 4px;
            font-weight: bold;
            font-size: 11px;
        }
        
        .summary {
            margin-top: 30px;
            padding: 20px;
            background: #f8f9fa;
            border-radius: 8px;
        }
        
        .summary-row {
            display: flex;
            justify-content: space-between;
            padding: 10px 0;
            border-bottom: 1px solid #e0e0e0;
        }
        
        .summary-row:last-child {
            border-bottom: none;
            font-size: 22px;
            font-weight: bold;
            color: #1976d2;
            margin-top: 10px;
        }
        
        .footer {
            margin-top: 40px;
            text-align: center;
            padding-top: 20px;
            border-top: 2px dashed #e0e0e0;
            color: #666;
            font-size: 12px;
        }
        
        .no-print {
            text-align: center;
            margin-bottom: 20px;
        }
        
        .no-print button {
            padding: 12px 24px;
            margin: 0 10px;
            font-size: 16px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            background: #1976d2;
            color: white;
        }
        
        .no-print button:hover {
            background: #1565c0;
        }
        
        @media print {
            body {
                padding: 20px;
            }
            
            .no-print {
                display: none;
            }
            
            @page {
                margin: 1cm;
            }
        }
    </style>
</head>
<body>
    <div class="no-print">
        <button onclick="window.print()">🖨️ Print / Save as PDF</button>
        <button onclick="window.close()">❌ Close</button>
    </div>
    
    <div class="bill-header">
        <div style="color: #667eea; font-size: 24px; font-weight: bold; margin-bottom: 10px;">HAN Enterprises</div>
        <h1><?php echo SITE_NAME; ?></h1>
        <h2>BILL / INVOICE</h2>
    </div>
    
    <div class="bill-info">
        <div>
            <strong>Bill Number:</strong>
            <?php echo htmlspecialchars($bill['order_number']); ?>
            <br><br>
            <strong>Date:</strong>
            <?php echo formatDateTime($bill['confirmed_at'] ?? $bill['created_at']); ?>
            <br><br>
            <strong>Accountant:</strong>
            <?php echo htmlspecialchars($bill['accountant_name'] ?: 'N/A'); ?>
        </div>
        <div>
            <strong>Customer Name:</strong>
            <?php echo htmlspecialchars($bill['customer_name']); ?>
            <br><br>
            <strong>Phone:</strong>
            <?php echo htmlspecialchars($bill['customer_phone'] ?: 'N/A'); ?>
            <br><br>
            <?php if ($bill['customer_address']): ?>
                <strong>Address:</strong>
                <?php echo htmlspecialchars($bill['customer_address']); ?>
            <?php endif; ?>
            <?php if ($has_bill_description && !empty(trim($bill['bill_description'] ?? ''))): ?>
                <br><br>
                <strong>Description:</strong>
                <?php echo htmlspecialchars($bill['bill_description']); ?>
            <?php endif; ?>
        </div>
    </div>
    
    <table>
        <thead>
            <tr>
                <th>Code</th>
                <th>Product Description</th>
                <th>Qty</th>
                <th>Unit Price</th>
                <th>Gross Amount</th>
                <th>Discount</th>
                <th>Net Amount</th>
            </tr>
        </thead>
        <tbody>
            <?php 
            $subtotal = 0;
            while ($item = mysqli_fetch_assoc($items_result)): 
                $gross = $item['quantity'] * $item['unit_price'];
                $discount = isset($item['discount']) ? floatval($item['discount']) : 0;
                $discount_amt = ($gross * $discount) / 100;
                $net = $gross - $discount_amt;
                $subtotal += $net;
            ?>
                <tr>
                    <td><span class="product-code"><?php echo htmlspecialchars($item['product_code']); ?></span></td>
                    <td><?php echo htmlspecialchars($item['product_name']); ?></td>
                    <td><?php echo number_format($item['quantity'], 2); ?></td>
                    <td>Rs <?php echo number_format($item['unit_price'], 2); ?></td>
                    <td>Rs <?php echo number_format($gross, 2); ?></td>
                    <td><?php echo number_format($discount, 2); ?>%</td>
                    <td><strong>Rs <?php echo number_format($net, 2); ?></strong></td>
                </tr>
            <?php endwhile; ?>
        </tbody>
    </table>
    
    <div class="summary">
        <div class="summary-row">
            <span>Subtotal:</span>
            <span>Rs <?php echo number_format($subtotal, 2); ?></span>
        </div>
        <?php 
        // Get trade offer from archive if column exists
        $trade_offer = 0.0;
        $col_chk = mysqli_query($conn, "SHOW COLUMNS FROM bills_archive LIKE 'trade_offer'");
        if ($col_chk && mysqli_num_rows($col_chk) > 0) {
            $arch_q = "SELECT trade_offer FROM bills_archive WHERE order_id = ?";
            $arch_s = mysqli_prepare($conn, $arch_q);
            mysqli_stmt_bind_param($arch_s, "i", $bill_id);
            mysqli_stmt_execute($arch_s);
            $arch_r = mysqli_stmt_get_result($arch_s);
            if ($arch_row = mysqli_fetch_assoc($arch_r)) {
                $trade_offer = floatval($arch_row['trade_offer'] ?? 0);
            }
            mysqli_stmt_close($arch_s);
        }
        // Calculate GST if available
        $gst_percent = 0; 
        $gst_amount = ($subtotal * $gst_percent) / 100;
        $tax_amount = 0;
        $total = max(0, $subtotal - $trade_offer) + $gst_amount + $tax_amount;
        ?>
        <?php if ($trade_offer > 0): ?>
            <div class="summary-row">
                <span>Trade Offer:</span>
                <span>- Rs <?php echo number_format($trade_offer, 2); ?></span>
            </div>
        <?php endif; ?>
        <?php if ($gst_amount > 0): ?>
            <div class="summary-row">
                <span>GST (<?php echo $gst_percent; ?>%):</span>
                <span>Rs <?php echo number_format($gst_amount, 2); ?></span>
            </div>
        <?php endif; ?>
        <?php if ($tax_amount > 0): ?>
            <div class="summary-row">
                <span>Additional Tax:</span>
                <span>Rs <?php echo number_format($tax_amount, 2); ?></span>
            </div>
        <?php endif; ?>
        <div class="summary-row">
            <span>Total Amount:</span>
            <span>Rs <?php echo number_format($total, 2); ?></span>
        </div>
    </div>
    
    <div class="footer">
        <p>This is a computer-generated bill. No signature required.</p>
        <p>Generated on <?php echo formatDateTime(getCurrentDateTime()); ?></p>
    </div>
    
    <script>
        // Auto-print option (uncomment if needed)
        // window.onload = function() {
        //     window.print();
        // }
    </script>
</body>
</html>

<?php
closeDBConnection($conn);
?>

