<?php
/**
 * Generate Bill PDF
 * Creates a professional PDF bill with print-to-PDF functionality
 */

require_once '../config/config.php';
require_once '../includes/functions.php';

if (!isLoggedIn()) {
    header('Location: ../index.php');
    exit();
}

if (!isset($_GET['bill_id'])) {
    die('No bill ID provided');
}

global $conn;
$bill_id = intval($_GET['bill_id']);

// Fetch bill data
$query = "SELECT * FROM bills_archive WHERE id = ? LIMIT 1";
$stmt = mysqli_prepare($conn, $query);
mysqli_stmt_bind_param($stmt, "i", $bill_id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$bill = mysqli_fetch_assoc($result);
mysqli_stmt_close($stmt);

if (!$bill) {
    die('Bill not found');
}

// Fetch bill items
$itemsQuery = "SELECT bi.*, p.sku, p.name FROM bill_items bi 
               LEFT JOIN products p ON bi.product_id = p.id 
               WHERE bi.bill_id = ?";
$itemsStmt = mysqli_prepare($conn, $itemsQuery);
mysqli_stmt_bind_param($itemsStmt, "i", $bill_id);
mysqli_stmt_execute($itemsStmt);
$itemsResult = mysqli_stmt_get_result($itemsStmt);
$items = [];
while ($row = mysqli_fetch_assoc($itemsResult)) {
    $items[] = $row;
}
mysqli_stmt_close($itemsStmt);

// Calculate totals
$totalGross = 0;
$totalDiscount = 0;
$totalNet = 0;

foreach ($items as $item) {
    $gross = floatval($item['gross_amount'] ?? 0);
    $discAmt = floatval($item['discount_amount'] ?? 0);
    $net = floatval($item['subtotal'] ?? 0);

    $totalGross += $gross;
    $totalDiscount += $discAmt;
    $totalNet += $net;
}

$tradeOffer = floatval($bill['trade_offer'] ?? 0);
$finalTotal = max(0, $totalNet - $tradeOffer);

// Generate HTML
$html = '<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { 
            font-family: Arial, sans-serif; 
            padding: 20px; 
            font-size: 11pt; 
            line-height: 1.4;
            background: white;
        }
        @page { size: A4; margin: 10mm; }
        @media print {
            body { padding: 0; background: white; }
        }
        .header { 
            text-align: center; 
            border-bottom: 3px solid #000; 
            padding-bottom: 12px; 
            margin-bottom: 8px; 
        }
        .header h1 { 
            font-size: 18pt; 
            font-weight: bold; 
            margin: 0 0 4px 0;
        }
        .header p { 
            margin: 0; 
            font-size: 10pt; 
        }
        .area-info { 
            font-size: 10pt; 
            margin: 8px 0; 
            font-weight: bold;
        }
        .bill-info { 
            display: flex; 
            justify-content: space-between; 
            margin: 10px 0; 
            font-size: 10pt;
            gap: 20px;
        }
        .bill-info-left { 
            flex: 1; 
            line-height: 1.6;
            font-size: 10pt;
        }
        .bill-info-left strong { 
            display: inline;
            font-weight: bold;
        }
        .bill-info-left div {
            margin: 4px 0;
            font-size: 10pt;
        }
        .bill-info-right { 
            flex: 1; 
            line-height: 1.6;
        }
        .shop-title { 
            font-weight: bold; 
            font-size: 11pt; 
            margin: 12px 0 8px 0; 
            padding: 8px 0;
            border-bottom: 1px solid #ccc;
        }
        .bill-description {
            margin: 8px 0 12px 0;
            padding: 6px 8px;
            border: 1px solid #ccc;
            font-size: 10pt;
            background: #fafafa;
        }
        .bill-description strong {
            display: inline-block;
            margin-right: 6px;
        }
        table { 
            width: 100%; 
            border-collapse: collapse; 
            margin: 8px 0; 
            font-size: 9pt;
        }
        table th { 
            background-color: #f0f0f0; 
            border: 1px solid #333; 
            padding: 5px; 
            font-weight: bold; 
            text-align: center;
        }
        table td { 
            border: 1px solid #333; 
            padding: 4px 5px; 
        }
        table td.number { text-align: right; }
        table td.center { text-align: center; }
        table td.left { text-align: left; }
        .totals-box {
            margin-top: 10px;
            border: 1px solid #ccc;
        }
        .total-row { 
            display: flex; 
            justify-content: flex-end; 
            gap: 15px; 
            margin: 4px 0; 
            font-size: 9pt;
            padding: 4px 10px;
        }
        .total-label { 
            width: 130px; 
            text-align: right; 
        }
        .total-value { 
            width: 100px; 
            text-align: right;
            border-bottom: 1px solid #999;
        }
        .final-total { 
            font-weight: bold; 
            font-size: 11pt; 
            background-color: #c8dcff; 
            padding: 6px 10px;
            border-top: 2px solid #333;
        }
        .final-total .total-value {
            border-bottom: none;
            font-weight: bold;
        }
        .print-button {
            text-align: center;
            margin-top: 20px;
            padding-top: 15px;
            border-top: 1px dashed #ccc;
        }
        .print-button button {
            padding: 10px 25px;
            font-size: 12pt;
            background: #667eea;
            color: white;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-weight: bold;
        }
        .print-button button:hover {
            background: #764ba2;
        }
        @media print {
            .print-button { display: none; }
        }
    </style>
</head>
<body>
    <div class="area-info">
        Area: ' . htmlspecialchars($bill['route'] ?? 'N/A') . '
    </div>

    <div class="bill-info">
        <div class="bill-info-left">
            <div><strong>Date:</strong> ' . date('d M Y', strtotime($bill['created_at'] ?? 'now')) . '</div>
            <div><strong>Mode:</strong> ' . htmlspecialchars($bill['payment_mode'] ?? 'Cash') . '</div>
        </div>
    </div>

    <div class="shop-title">
        Shop: ' . htmlspecialchars($bill['shop_name'] ?? $bill['customer_name'] ?? 'N/A') . '
    </div>

    <table>
        <thead>
            <tr>
                <th>Code</th>
                <th>Product</th>
                <th>Packing</th>
                <th>Qty</th>
                <th>Unit</th>
                <th>TP</th>
                <th>Gross</th>
                <th>Disc%</th>
                <th>Disc Amt</th>
                <th>Net</th>
            </tr>
        </thead>
        <tbody>';

    foreach ($items as $item) {
        $code = substr($item['sku'] ?? '', 0, 10);
        $product = substr($item['name'] ?? '', 0, 30);
        $packing = substr($item['packing'] ?? '', 0, 15);
        $qty = number_format(floatval($item['quantity'] ?? 0), 2);
        $unit = htmlspecialchars($item['unit'] ?? 'Pcs');
        $tp = number_format(floatval($item['unit_price'] ?? 0), 2);
        $gross = number_format(floatval($item['gross_amount'] ?? 0), 2);
        $discPct = number_format(floatval($item['discount_percent'] ?? 0), 2);
        $discAmt = number_format(floatval($item['discount_amount'] ?? 0), 2);
        $net = number_format(floatval($item['subtotal'] ?? 0), 2);

        $html .= '<tr>
                    <td class="center">' . htmlspecialchars($code) . '</td>
                    <td class="left">' . htmlspecialchars($product) . '</td>
                    <td class="center">' . htmlspecialchars($packing) . '</td>
                    <td class="number">' . $qty . '</td>
                    <td class="center">' . $unit . '</td>
                    <td class="number">' . $tp . '</td>
                    <td class="number">' . $gross . '</td>
                    <td class="number">' . $discPct . '</td>
                    <td class="number">' . $discAmt . '</td>
                    <td class="number">' . $net . '</td>
                </tr>';
    }

    $html .= '</tbody>
    </table>

    <div class="totals-box">
        <div class="total-row">
            <div class="total-label">Subtotal:</div>
            <div class="total-value">Rs ' . number_format($totalGross, 2) . '</div>
        </div>
        <div class="total-row">
            <div class="total-label">Discount Amount:</div>
            <div class="total-value">Rs ' . number_format($totalDiscount, 2) . '</div>
        </div>';
    
    if ($tradeOffer > 0) {
        $html .= '<div class="total-row">
                    <div class="total-label">Trade Offer:</div>
                    <div class="total-value">Rs ' . number_format($tradeOffer, 2) . '</div>
                </div>';
    }

    $html .= '<div class="total-row final-total">
                <div class="total-label">Total Amount:</div>
                <div class="total-value">Rs ' . number_format($finalTotal, 2) . '</div>
            </div>
    </div>';
    
    // Add bill description at the bottom if present
    if (!empty(trim($bill['bill_description'] ?? ''))) {
        $html .= '<div class="bill-description">
                    <strong>Description:</strong> ' . htmlspecialchars($bill['bill_description']) . '
                </div>';
    }

    $html .= '<div class="print-button">
        <button onclick="window.print()">🖨️ Print / Save as PDF</button>
    </div>
</body>
</html>';

// Output HTML
header('Content-Type: text/html; charset=UTF-8');
echo $html;
?>

