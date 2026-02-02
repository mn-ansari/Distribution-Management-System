<?php
/**
 * Batch Profit Analysis Report
 * Shows profit margins by batch and product
 */

require_once '../config/config.php';
requireLogin();

$page_title = 'Batch Profit Analysis';
$conn = getDBConnection();

// Get all batches with trade price and calculate profit
$batches_query = "SELECT 
    pb.id,
    pb.batch_number,
    p.id as product_id,
    p.name as product_name,
    p.sku,
    pb.cost_price as trade_price,
    pb.purchase_price,
    pb.cost_price,
    (pb.cost_price - COALESCE(pb.purchase_price, 0)) as profit_per_unit,
    (CASE WHEN pb.purchase_price > 0 THEN ((pb.cost_price - pb.purchase_price) / pb.purchase_price * 100) ELSE 0 END) as profit_margin_percent,
    pb.quantity_received,
    pb.quantity_available,
    (pb.quantity_received - pb.quantity_available) as quantity_sold,
    s.name as supplier_name,
    pb.arrival_date,
    pb.expiry_date,
    pb.status
FROM product_batches pb
LEFT JOIN products p ON pb.product_id = p.id
LEFT JOIN suppliers s ON pb.supplier_id = s.id
ORDER BY p.name, pb.arrival_date DESC";

$batches_result = mysqli_query($conn, $batches_query);

// Calculate totals
$total_profit = 0;
$batches_data = [];
while ($batch = mysqli_fetch_assoc($batches_result)) {
    $batch['total_profit'] = $batch['profit_per_unit'] * $batch['quantity_sold'];
    $total_profit += $batch['total_profit'];
    $batches_data[] = $batch;
}

include '../includes/header.php';
?>
<link rel="stylesheet" href="../assets/css/bill_styles.css">

<div style="max-width: 1400px; margin: 0 auto; padding: 20px;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px;">
        <h1 style="margin: 0; font-size: 28px; font-weight: 700; color: rgba(255, 255, 255, 0.95);">📊 Batch Profit Analysis</h1>
    </div>

    <!-- Summary Cards -->
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px; margin-bottom: 30px;">
        <div style="background: linear-gradient(135deg, rgba(12, 30, 71, 0.3) 0%, rgba(30, 58, 138, 0.3) 30%, rgba(239, 68, 68, 0.3) 70%, rgba(153, 27, 27, 0.3) 100%); backdrop-filter: blur(20px); -webkit-backdrop-filter: blur(20px); border: 1px solid rgba(255, 255, 255, 0.2); border-radius: 16px; padding: 20px; box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);">
            <div style="font-size: 13px; color: rgba(255, 255, 255, 0.8); margin-bottom: 8px;">Total Batches</div>
            <div style="font-size: 32px; font-weight: 700; color: rgba(255, 255, 255, 0.95);"><?php echo count($batches_data); ?></div>
        </div>
        
        <div style="background: linear-gradient(135deg, rgba(12, 30, 71, 0.3) 0%, rgba(30, 58, 138, 0.3) 30%, rgba(239, 68, 68, 0.3) 70%, rgba(153, 27, 27, 0.3) 100%); backdrop-filter: blur(20px); -webkit-backdrop-filter: blur(20px); border: 1px solid rgba(255, 255, 255, 0.2); border-radius: 16px; padding: 20px; box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);">
            <div style="font-size: 13px; color: rgba(255, 255, 255, 0.8); margin-bottom: 8px;">Total Units Sold</div>
            <div style="font-size: 32px; font-weight: 700; color: rgba(255, 255, 255, 0.95);">
                <?php 
                $total_units = array_sum(array_column($batches_data, 'quantity_sold'));
                echo $total_units;
                ?>
            </div>
        </div>

        <div style="background: linear-gradient(135deg, rgba(12, 30, 71, 0.3) 0%, rgba(30, 58, 138, 0.3) 30%, rgba(239, 68, 68, 0.3) 70%, rgba(153, 27, 27, 0.3) 100%); backdrop-filter: blur(20px); -webkit-backdrop-filter: blur(20px); border: 1px solid rgba(255, 255, 255, 0.2); border-radius: 16px; padding: 20px; box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);">
            <div style="font-size: 13px; color: rgba(34, 197, 94, 0.9); margin-bottom: 8px;">💰 Total Profit</div>
            <div style="font-size: 32px; font-weight: 700; color: rgba(34, 197, 94, 0.95);">Rs <?php echo number_format($total_profit, 2); ?></div>
        </div>
    </div>

    <!-- Profit by Batch Table -->
    <div style="background: linear-gradient(135deg, rgba(12, 30, 71, 0.3) 0%, rgba(30, 58, 138, 0.3) 30%, rgba(239, 68, 68, 0.3) 70%, rgba(153, 27, 27, 0.3) 100%); backdrop-filter: blur(20px); -webkit-backdrop-filter: blur(20px); border: 1px solid rgba(255, 255, 255, 0.2); border-radius: 16px; padding: 20px; box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);">
        <h2 style="margin: 0 0 20px 0; font-size: 18px; font-weight: 700; color: rgba(255, 255, 255, 0.95);">Detailed Batch Breakdown</h2>
        <table style="width: 100%; border-collapse: collapse; background: rgba(0, 0, 0, 0.5);">
            <thead>
                <tr style="border-bottom: 2px solid rgba(255, 255, 255, 0.2); background: rgba(0, 0, 0, 0.7);">
                    <th style="padding: 12px; text-align: left; font-weight: 600; font-size: 13px; color: rgba(255, 255, 255, 0.95);">Batch No</th>
                    <th style="padding: 12px; text-align: left; font-weight: 600; font-size: 13px; color: rgba(255, 255, 255, 0.95);">Product</th>
                    <th style="padding: 12px; text-align: center; font-weight: 600; font-size: 13px; color: rgba(255, 255, 255, 0.95);">Trade Price (TP)</th>
                    <th style="padding: 12px; text-align: center; font-weight: 600; font-size: 13px; color: rgba(255, 255, 255, 0.95);">Purchase Price</th>
                    <th style="padding: 12px; text-align: center; font-weight: 600; font-size: 13px; color: rgba(255, 255, 255, 0.95);">Profit/Unit</th>
                    <th style="padding: 12px; text-align: center; font-weight: 600; font-size: 13px; color: rgba(255, 255, 255, 0.95);">Margin %</th>
                    <th style="padding: 12px; text-align: center; font-weight: 600; font-size: 13px; color: rgba(255, 255, 255, 0.95);">Sold</th>
                    <th style="padding: 12px; text-align: center; font-weight: 600; font-size: 13px; color: rgba(255, 255, 255, 0.95);">Available</th>
                    <th style="padding: 12px; text-align: center; font-weight: 600; font-size: 13px; color: rgba(255, 255, 255, 0.95);">Total Profit</th>
                    <th style="padding: 12px; text-align: center; font-weight: 600; font-size: 13px; color: rgba(255, 255, 255, 0.95);">Supplier</th>
                    <th style="padding: 12px; text-align: center; font-weight: 600; font-size: 13px; color: rgba(255, 255, 255, 0.95);">Arrival</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach($batches_data as $batch): 
                    $margin_color = $batch['profit_margin_percent'] > 0 ? '#dcfce7' : '#fee2e2';
                    $text_color = $batch['profit_margin_percent'] > 0 ? '#166534' : '#991b1b';
                ?>
                <tr style="border-bottom: 1px solid rgba(255, 255, 255, 0.1);">
                    <td style="padding: 12px; font-weight: 600; color: rgba(255, 255, 255, 0.95);"><?php echo htmlspecialchars($batch['batch_number']); ?></td>
                    <td style="padding: 12px; color: rgba(255, 255, 255, 0.9);">
                        <div><?php echo htmlspecialchars($batch['product_name']); ?></div>
                        <div style="font-size: 12px; color: rgba(255, 255, 255, 0.7);"><?php echo htmlspecialchars($batch['sku']); ?></div>
                    </td>
                    <td style="padding: 12px; text-align: center; font-weight: 600; color: rgba(255, 255, 255, 0.95);">Rs <?php echo number_format($batch['trade_price'], 2); ?></td>
                    <td style="padding: 12px; text-align: center; font-weight: 600; color: rgba(255, 255, 255, 0.9);">
                        <?php echo $batch['purchase_price'] ? 'Rs ' . number_format($batch['purchase_price'], 2) : '<span style="color: rgba(255, 255, 255, 0.6);">N/A</span>'; ?>
                    </td>
                    <td style="padding: 12px; text-align: center; font-weight: 600; color: rgba(34, 197, 94, 0.95);">Rs <?php echo number_format($batch['profit_per_unit'], 2); ?></td>
                    <td style="padding: 12px; text-align: center; font-weight: 600; background: <?php echo $margin_color; ?>; color: <?php echo $text_color; ?>;">
                        <?php echo number_format($batch['profit_margin_percent'], 1); ?>%
                    </td>
                    <td style="padding: 12px; text-align: center; color: rgba(255, 255, 255, 0.9);"><?php echo intval($batch['quantity_sold']); ?></td>
                    <td style="padding: 12px; text-align: center; color: rgba(245, 158, 11, 0.95); font-weight: 600;"><?php echo intval($batch['quantity_available']); ?></td>
                    <td style="padding: 12px; text-align: center; font-weight: 700; color: rgba(34, 197, 94, 0.95);">
                        Rs <?php echo number_format($batch['total_profit'], 2); ?>
                    </td>
                    <td style="padding: 12px; text-align: center; font-size: 12px; color: rgba(255, 255, 255, 0.8);">
                        <?php echo htmlspecialchars($batch['supplier_name'] ?? 'N/A'); ?>
                    </td>
                    <td style="padding: 12px; text-align: center; font-size: 12px; color: rgba(255, 255, 255, 0.8);">
                        <?php echo formatDate($batch['arrival_date']); ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- Comparison by Product -->
    <div style="background: linear-gradient(135deg, rgba(12, 30, 71, 0.3) 0%, rgba(30, 58, 138, 0.3) 30%, rgba(239, 68, 68, 0.3) 70%, rgba(153, 27, 27, 0.3) 100%); backdrop-filter: blur(20px); -webkit-backdrop-filter: blur(20px); border: 1px solid rgba(255, 255, 255, 0.2); border-radius: 16px; padding: 20px; margin-top: 30px; box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);">
        <h2 style="margin: 0 0 20px 0; font-size: 18px; font-weight: 700; color: rgba(255, 255, 255, 0.95);">🔍 Same Products - Different Batches</h2>
        
        <?php
        // Group by product to show price changes
        $products_comparison = [];
        foreach($batches_data as $batch) {
            $key = $batch['product_id'];
            if (!isset($products_comparison[$key])) {
                $products_comparison[$key] = [
                    'name' => $batch['product_name'],
                    'batches' => []
                ];
            }
            $products_comparison[$key]['batches'][] = $batch;
        }

        // Show only products with multiple batches
        $multi_batch_products = array_filter($products_comparison, function($p) { return count($p['batches']) > 1; });

        if (count($multi_batch_products) > 0):
        ?>
            <table style="width: 100%; border-collapse: collapse; background: rgba(0, 0, 0, 0.5);">
                <thead>
                    <tr style="border-bottom: 2px solid rgba(255, 255, 255, 0.2); background: rgba(0, 0, 0, 0.7);">
                        <th style="padding: 12px; text-align: left; font-weight: 600; font-size: 13px; color: rgba(255, 255, 255, 0.95);">Product</th>
                        <th style="padding: 12px; text-align: left; font-weight: 600; font-size: 13px; color: rgba(255, 255, 255, 0.95);">Batch No</th>
                        <th style="padding: 12px; text-align: center; font-weight: 600; font-size: 13px; color: rgba(255, 255, 255, 0.95);">Trade Price (TP)</th>
                        <th style="padding: 12px; text-align: center; font-weight: 600; font-size: 13px; color: rgba(255, 255, 255, 0.95);">Profit/Unit</th>
                        <th style="padding: 12px; text-align: center; font-weight: 600; font-size: 13px; color: rgba(255, 255, 255, 0.95);">Arrival</th>
                        <th style="padding: 12px; text-align: center; font-weight: 600; font-size: 13px; color: rgba(255, 255, 255, 0.95);">Available</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($multi_batch_products as $product): ?>
                        <?php foreach($product['batches'] as $index => $batch): ?>
                            <tr style="border-bottom: 1px solid rgba(255, 255, 255, 0.1);">
                                <?php if($index === 0): ?>
                                    <td rowspan="<?php echo count($product['batches']); ?>" style="padding: 12px; font-weight: 600; color: rgba(255, 255, 255, 0.95); vertical-align: top;">
                                        <?php echo htmlspecialchars($product['name']); ?>
                                    </td>
                                <?php endif; ?>
                                <td style="padding: 12px; color: rgba(255, 255, 255, 0.9);">
                                    <span style="background: rgba(59, 130, 246, 0.3); color: rgba(147, 197, 253, 0.95); padding: 4px 8px; border-radius: 4px; font-weight: 600;">
                                        <?php echo htmlspecialchars($batch['batch_number']); ?>
                                    </span>
                                </td>
                                <td style="padding: 12px; text-align: center; font-weight: 600; color: #1e40af;">
                                    Rs <?php echo number_format($batch['trade_price'], 2); ?>
                                </td>
                                <td style="padding: 12px; text-align: center; font-weight: 600; color: #166534;">
                                    Rs <?php echo number_format($batch['profit_per_unit'], 2); ?>
                                </td>
                                <td style="padding: 12px; text-align: center; color: #6b7280; font-size: 12px;">
                                    <?php echo formatDate($batch['arrival_date']); ?>
                                </td>
                                <td style="padding: 12px; text-align: center; color: #f59e0b; font-weight: 600;">
                                    <?php echo intval($batch['quantity_available']); ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p style="color: #6b7280; text-align: center; padding: 40px;">
                ℹ️ Abhi tak koi bhi product ke multiple batches nahi hain. Jab same product ke do ya do se zyada batches hoge, tab yahan dikhega!
            </p>
        <?php endif; ?>
    </div>

    <!-- Tips -->
    <div style="background: #fef3c7; border-left: 4px solid #f59e0b; border-radius: 8px; padding: 20px; margin-top: 30px;">
        <h3 style="margin: 0 0 12px 0; color: #92400e;">💡 Batch Pricing Tips:</h3>
        <ul style="margin: 0; padding-left: 20px; color: #92400e;">
            <li>Jab new batch aaye toh uska Trade Price (TP) alag record hota hai</li>
            <li>FIFO system se purana batch pehle use hoga (automatic)</li>
            <li>Bill me profit calculation batch ke actual Trade Price se hoti hai</li>
            <li>Zyada profit margin wale suppliers ko prefer kare</li>
            <li>Monthly report check kare - kaunsa batch best perform kar raha hai</li>
        </ul>
    </div>
</div>

<?php include '../includes/footer.php'; ?>
