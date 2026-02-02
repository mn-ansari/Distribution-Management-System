<?php
require_once '../config/config.php';
require_once '../includes/bill_to_loadsheet_functions.php';
requireLogin();

$page_title = 'Bills Management';
$conn = getDBConnection();

$message = '';
$message_type = '';
$view_mode = sanitizeInput($_GET['mode'] ?? 'create');
$bill_date = sanitizeInput($_GET['date'] ?? date('Y-m-d'));

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $customer_name = sanitizeInput($_POST['customer_name'] ?? '');
    $customer_phone = sanitizeInput($_POST['customer_phone'] ?? '');
    $customer_address = sanitizeInput($_POST['customer_address'] ?? '');
    $delivery_date = sanitizeInput($_POST['delivery_date'] ?? date('Y-m-d'));
    $route = sanitizeInput($_POST['route'] ?? '');
    $shop_address = sanitizeInput($_POST['shop_address'] ?? '');
    $employee_name = sanitizeInput($_POST['employee_name'] ?? ($_SESSION['full_name'] ?? ''));
    $payment_mode = sanitizeInput($_POST['payment_mode'] ?? 'Cash');
    $bill_created_by = sanitizeInput($_POST['bill_created_by'] ?? ($_SESSION['username'] ?? 'Unknown'));
    $bill_description = sanitizeInput($_POST['bill_description'] ?? '');

    $product_ids = $_POST['product_id'] ?? [];
    $quantities = $_POST['quantity'] ?? [];
    $packings = $_POST['packing'] ?? [];
    $batch_numbers = $_POST['batch_number'] ?? [];  // Capture batch selection from form
    // detect if products table has packing_details column; used when packing not provided by form
    $hasPackingCol = false;
    $col_check_q = "SHOW COLUMNS FROM products LIKE 'packing_details'";
    $col_check_res = mysqli_query($conn, $col_check_q);
    if ($col_check_res && mysqli_num_rows($col_check_res) > 0) {
        $hasPackingCol = true;
    }
    $tps = $_POST['tp'] ?? [];
    $discounts = $_POST['discount'] ?? [];
    $schemes = $_POST['scheme'] ?? [];
    $units = $_POST['unit'] ?? [];
    // GST and Tax removed from UI; keep as zero for compatibility
    $gst_percentage = 0;
    $tax_amount = 0;

    $subtotal_amount = 0;
    $items = [];

    for ($i = 0; $i < count($product_ids); $i++) {
        if (!empty($product_ids[$i]) && !empty($quantities[$i]) && !empty($tps[$i])) {
            $quantity = floatval($quantities[$i]);
            $unit_price = floatval($tps[$i]);  // TP is the selling price
            $discount = floatval($discounts[$i] ?? 0);

            $gross_amount = $quantity * $unit_price;
            $discount_amount = ($gross_amount * $discount)/100;
            $net_amount = $gross_amount - $discount_amount;

            $subtotal_amount += $net_amount;

            // determine packing: prefer submitted value, otherwise fetch from products table
            $packing_val = trim($packings[$i] ?? '');
            if ($packing_val === '') {
                if (!empty($hasPackingCol)) {
                    $pq = "SELECT packing_details FROM products WHERE id = ?";
                    $pp = mysqli_prepare($conn, $pq);
                    mysqli_stmt_bind_param($pp, "i", $product_ids[$i]);
                    mysqli_stmt_execute($pp);
                    $pres = mysqli_stmt_get_result($pp);
                    if ($prow = mysqli_fetch_assoc($pres)) {
                        $packing_val = $prow['packing_details'] ?? '';
                    }
                    mysqli_stmt_close($pp);
                } else {
                    $packing_val = '';
                }
            }

            $items[] = [
                'product_id' => intval($product_ids[$i]),
                'quantity' => $quantity,
                'unit_price' => $unit_price,
                'discount_percent' => $discount,
                'discount_amount' => $discount_amount,
                'packing' => $packing_val,
                'batch_number' => sanitizeInput($batch_numbers[$i] ?? ''),  // Store batch number selected
                'scheme' => intval($schemes[$i] ?? 0),
                'unit' => $units[$i] ?? 'pcs',
                'gross_amount' => $gross_amount,
                'subtotal' => $net_amount
            ];
        }
    }

    $gst_amount = 0;
    $trade_offer = floatval($_POST['trade_offer'] ?? 0);
    $final_total = max(0, $subtotal_amount - $trade_offer); // no GST or tax, minus trade offer

    if (!empty($customer_name) && $final_total > 0 && count($items) > 0) {
        $bill_data = [
            'customer_name' => $customer_name,
            'customer_phone' => $customer_phone,
            'customer_address' => $customer_address,
            'shop_address' => $shop_address,
            'employee_name' => $employee_name,
            'payment_mode' => $payment_mode,
            'bill_created_by' => $bill_created_by,
            'bill_description' => $bill_description,
            'subtotal_amount' => $subtotal_amount,
            'gst_percentage' => $gst_percentage,
            'gst_amount' => $gst_amount,
            'tax_amount' => $tax_amount,
            'trade_offer' => $trade_offer,
            'total_amount' => $final_total,
            'items' => $items
        ];

        $created_by = $_SESSION['user_id'];
        $result = createBillWithAutoLoadSheet($conn, $bill_data, $delivery_date, $route, $created_by, false);

        if ($result['success']) {
            $message = "Bill created successfully! Bill #: " . $result['bill_number'];
            $message_type = 'success';
            
            // Generate PDF instead of Excel
            $bill_number = $result['bill_number'];
            $bill_id = $result['bill_id'] ?? null;
            
            // Set session data for PDF generation redirect
            $_SESSION['pdf_bill_id'] = $bill_id;
            $_SESSION['pdf_bill_number'] = $bill_number;
            
            // Clear form after successful creation
            $_POST = [];
        } else {
            $message = "Error: " . $result['error'];
            $message_type = 'error';
        }
    } else {
        $message = 'Please fill all required fields and add at least one product';
        $message_type = 'error';
    }
}

// Get products with batch information
$hasPackingCol = false;
$col_check_q = "SHOW COLUMNS FROM products LIKE 'packing_details'";
$col_check_res = mysqli_query($conn, $col_check_q);
if ($col_check_res && mysqli_num_rows($col_check_res) > 0) {
    $hasPackingCol = true;
}

// Get products and their batches for bill creation
$products_with_batches = [];
$products_query = "SELECT id, name, sku, packing_details, stock_quantity, low_stock_threshold 
               FROM products 
               WHERE status='active' 
               ORDER BY name";
$products_result = mysqli_query($conn, $products_query);

// Fetch all products and get their batches
while ($prod = mysqli_fetch_assoc($products_result)) {
    $product_id = $prod['id'];
    
    // Get all active batches for this product
    $batches_query = "SELECT id, batch_number, cost_price, quantity_available 
                     FROM product_batches 
                     WHERE product_id = ? AND status = 'active' AND quantity_available > 0
                     ORDER BY arrival_date ASC";
    $batches_stmt = mysqli_prepare($conn, $batches_query);
    mysqli_stmt_bind_param($batches_stmt, "i", $product_id);
    mysqli_stmt_execute($batches_stmt);
    $batches_result = mysqli_stmt_get_result($batches_stmt);
    
    $batches = [];
    while ($batch = mysqli_fetch_assoc($batches_result)) {
        $batches[] = $batch;
    }
    mysqli_stmt_close($batches_stmt);
    
    $prod['batches'] = $batches;
    $products_with_batches[] = $prod;
}

// Reset pointer for later use
mysqli_data_seek($products_result, 0);

// Get bills for history
if ($view_mode === 'history') {
    // detect optional archive columns
    $has_shop_addr = false;
    $has_employee_name = false;
    $has_payment_mode = false;
    $has_trade_offer = false;
    $has_bill_description = false;
    $check1 = mysqli_query($conn, "SHOW COLUMNS FROM bills_archive LIKE 'shop_address'");
    if ($check1 && mysqli_num_rows($check1) > 0) $has_shop_addr = true;
    $check2 = mysqli_query($conn, "SHOW COLUMNS FROM bills_archive LIKE 'employee_name'");
    if ($check2 && mysqli_num_rows($check2) > 0) $has_employee_name = true;
    $check3 = mysqli_query($conn, "SHOW COLUMNS FROM bills_archive LIKE 'payment_mode'");
    if ($check3 && mysqli_num_rows($check3) > 0) $has_payment_mode = true;
    $check4 = mysqli_query($conn, "SHOW COLUMNS FROM bills_archive LIKE 'trade_offer'");
    if ($check4 && mysqli_num_rows($check4) > 0) $has_trade_offer = true;
    $check5 = mysqli_query($conn, "SHOW COLUMNS FROM bills_archive LIKE 'bill_description'");
    if ($check5 && mysqli_num_rows($check5) > 0) $has_bill_description = true;

    $select_extra = '';
    if ($has_shop_addr) $select_extra .= ', shop_address';
    if ($has_employee_name) $select_extra .= ', employee_name';
    if ($has_payment_mode) $select_extra .= ', payment_mode';
    if ($has_trade_offer) $select_extra .= ', trade_offer';
    if ($has_bill_description) $select_extra .= ', bill_description';

    $bills_query = "SELECT id as archive_id, order_id, order_number, customer_name, customer_phone, customer_address, created_by, created_by_name as accountant_name, 
                           total_amount, subtotal_amount, gst_amount, gst_percentage, tax_amount, bill_items, 
                           confirmed_at, delivery_date, route" . $select_extra . "\n                    FROM bills_archive\n                    WHERE DATE(confirmed_at) = ?\n                    ORDER BY confirmed_at DESC";
    $bills_stmt = mysqli_prepare($conn, $bills_query);
    mysqli_stmt_bind_param($bills_stmt, "s", $bill_date);
    mysqli_stmt_execute($bills_stmt);
    $bills_result = mysqli_stmt_get_result($bills_stmt);
}

include '../includes/header.php';
?>
<link rel="stylesheet" href="../assets/css/bill_styles.css?v=<?php echo time(); ?>">

<div class="bill-container">
    <div class="bill-header">
        <div>
            <h2>📋 Bills Management System</h2>
        </div>
        <div class="bill-header-actions">
            <a href="orders.php" class="btn-action btn-secondary-action">← Back to Orders</a>
        </div>
    </div>

    <div class="mode-switch">
        <button class="mode-btn <?php echo $view_mode==='create'?'active':'' ?>" onclick="switchMode('create')">
            ➕ Create New Bill
        </button>
        <button class="mode-btn <?php echo $view_mode==='history'?'active':'' ?>" onclick="switchMode('history')">
            📊 Bill History
        </button>
    </div>

<?php if($message): ?>
    <div class="alert alert-<?php echo $message_type; ?>" style="display: flex; justify-content: space-between; align-items: center; padding: 15px 20px;">
        <span><?php echo htmlspecialchars($message); ?></span>
        <?php if($message_type === 'success' && isset($_SESSION['pdf_bill_id'])): ?>
            <a href="generate_bill_pdf.php?bill_id=<?php echo intval($_SESSION['pdf_bill_id']); ?>" 
               target="_blank" 
               class="btn-action" 
               style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 8px 16px; border-radius: 8px; text-decoration: none; font-weight: 600;">
                📥 Download PDF
            </a>
        <?php endif; ?>
    </div>
    <?php unset($_SESSION['pdf_bill_id']); ?>
<?php endif; ?>

<?php if($view_mode==='create'): ?>
<!-- ===================== CREATE BILL ===================== -->
<form id="bill-form" method="POST">
    
    <!-- Items Table -->
    <div class="section-title">📦 Products & Items</div>
    <table id="bill-items-table">
        <thead>
            <tr>
                <th>Code</th>
                <th>Product</th>
                <th>Packing</th>
                <th>Batch No</th>
                <th>Stock</th>
                <th>Qty</th>
                <th>Scheme</th>
                <th>Unit</th>
                <th>T.P</th>
                <th>Gross Amt</th>
                <th>Disc %</th>
                <th>Disc Amt</th>
                <th>Net Amt</th>
                <th>Action</th>
            </tr>
        </thead>
        <tbody>
            <tr class="bill-item-row">
                <td class="item-code">-</td>
                <td style="position: relative; z-index: 10;">
                    <input type="text" class="item-product-search" placeholder="Type SKU or Product Name..." autocomplete="off" style="width: 100%; padding: 8px; border: 1px solid rgba(255, 255, 255, 0.2); border-radius: 6px; font-size: 13px; background: rgba(0, 0, 0, 0.3); color: rgba(255, 255, 255, 0.95);">
                    <input type="hidden" name="product_id[]" class="item-product" required>
                    <div class="product-dropdown" style="display: none; position: absolute; z-index: 9999; background: white; border: 1px solid #d1d5db; border-radius: 6px; max-height: 300px; overflow-y: auto; min-width: 400px; box-shadow: 0 10px 25px rgba(0,0,0,0.2); margin-top: 2px;"></div>
                    <select style="display:none;" class="item-product-data">
                        <option value="">Select Product</option>
                        <?php 
                        foreach($products_with_batches as $p):
                            $cost_price = (count($p['batches']) > 0) ? $p['batches'][0]['cost_price'] : 0;
                        ?>
                        <option value="<?php echo $p['id']?>" 
                            data-product-id="<?php echo $p['id']?>"
                            data-code="<?php echo $p['sku']?>" 
                            data-name="<?php echo htmlspecialchars($p['name'])?>"
                            data-cost-price="<?php echo $cost_price ?>"
                            data-packing="<?php echo htmlspecialchars($p['packing_details'] ?? '')?>"
                            data-stock="<?php echo $p['stock_quantity']?>"
                            data-batches='<?php echo json_encode($p['batches']); ?>'>
                            <?php echo htmlspecialchars($p['name']); ?> (<?php echo htmlspecialchars($p['sku']); ?>) - Rs <?php echo number_format($cost_price, 2); ?>/unit
                        </option>
                        <?php endforeach; ?>
                    </select>
                </td>
                <td><input type="text" name="packing[]" class="item-packing" placeholder="Packing" readonly></td>
                <td>
                    <select name="batch_number[]" class="item-batch" onchange="updateBatchPrice(this)">
                        <option value="">Select Batch</option>
                    </select>
                </td>
                <td class="item-stock">-</td>
                <td><input type="number" name="quantity[]" class="item-quantity" value="1" min="1" step="1" required></td>
                <td><input type="number" name="scheme[]" class="item-scheme" value="0" min="0" step="1"></td>
                <td><input type="text" name="unit[]" class="item-unit" placeholder="pcs"></td>
                <td><input type="number" name="tp[]" class="item-tp" value="0" step="0.01" readonly></td>
                <td><span class="item-gross">Rs 0.00</span></td>
                <td><input type="number" name="discount[]" class="item-discount" value="0" min="0" max="100" step="0.01"></td>
                <td><span class="item-discount-amt">Rs 0.00</span></td>
                <td><span class="item-subtotal"><strong>Rs 0.00</strong></span></td>
                <td><button type="button" class="btn-danger" onclick="removeBillItemRow(this)">✕</button></td>
            </tr>
        </tbody>
    </table>
    
    <button type="button" onclick="addBillItemRow()" class="btn-action btn-primary-action">➕ Add Product</button>

    <!-- Summary Section -->
    <div class="summary-box">
        <div class="summary-row">
            <span>Subtotal:</span>
            <span id="bill-subtotal">Rs 0.00</span>
        </div>
        <div class="summary-row">
            <span>Trade Offer (Rs):</span>
            <input type="number" id="trade-offer" name="trade_offer" step="0.01" value="0" min="0" onchange="calculateTotal()" style="width: 150px; padding: 8px; border: 1.5px solid rgba(255, 255, 255, 0.2); border-radius: 8px; font-size: 13px; background: rgba(0, 0, 0, 0.3); color: rgba(255, 255, 255, 0.95);">
        </div>
        <div class="summary-row">
            <span>Total Amount:</span>
            <span id="bill-total">Rs 0.00</span>
        </div>
    </div>

    <!-- Payable Price -->
    <div class="payable-price-box">
        <span>💰 Total Payable Price</span>
        <span id="payable-price">Rs 0.00</span>
    </div>

    <!-- Customer Information Section -->
    <div class="section-title">🏪 Customer Information</div>
    <div class="form-grid-2">
        <div class="form-group">
            <label>Shop Name *</label>
            <input type="text" name="customer_name" placeholder="Enter shop name" value="<?php echo htmlspecialchars($_POST['customer_name']??'') ?>" required>
        </div>
        <div class="form-group">
            <label>Contact Number</label>
            <input type="text" name="customer_phone" placeholder="Enter phone number" value="<?php echo htmlspecialchars($_POST['customer_phone']??'') ?>">
        </div>
        <div class="form-group" style="grid-column: 1 / -1;">
            <label>Shop Address</label>
            <textarea name="customer_address" placeholder="Enter shop address"><?php echo htmlspecialchars($_POST['customer_address']??'') ?></textarea>
        </div>
        <div class="form-group">
            <label>Area/Route</label>
            <input type="text" name="route" placeholder="Enter area name" value="<?php echo htmlspecialchars($_POST['route']??'') ?>">
        </div>
    </div>

    <!-- Order Information Section -->
    <div class="section-title">📅 Order Information</div>
    <div class="form-grid-3">
        <div class="form-group">
            <label>Employee Name</label>
            <input type="text" name="employee_name" placeholder="Employee name" value="<?php echo htmlspecialchars($_POST['employee_name'] ?? $_SESSION['full_name'] ?? '')?>">
        </div>
        <div class="form-group">
            <label>Mode of Payment</label>
            <select name="payment_mode">
                <option value="Cash" <?php echo (($_POST['payment_mode']??'')==='Cash')?'selected':''?>>💵 Cash</option>
                <option value="Card" <?php echo (($_POST['payment_mode']??'')==='Card')?'selected':''?>>💳 Card</option>
                <option value="Mobile" <?php echo (($_POST['payment_mode']??'')==='Mobile')?'selected':''?>>📱 Mobile</option>
                <option value="Credit" <?php echo (($_POST['payment_mode']??'')==='Credit')?'selected':''?>>📝 Credit</option>
            </select>
        </div>
        <div class="form-group">
            <label>Delivery Date</label>
            <input type="date" name="delivery_date" value="<?php echo htmlspecialchars($_POST['delivery_date']??date('Y-m-d')) ?>">
        </div>
        <div class="form-group">
            <label>Bill Created By</label>
            <input type="text" name="bill_created_by" placeholder="Who created this bill" value="<?php echo htmlspecialchars($_POST['bill_created_by'] ?? ($_SESSION['username'] ?? '')) ?>" required>
        </div>
        <div class="form-group" style="grid-column: 1 / -1;">
            <label>Bill Description (بل تفصیل)</label>
            <textarea name="bill_description" placeholder="Enter bill description or notes / بل کی تفصیل یا نوٹس درج کریں" rows="3" dir="auto" lang="ur" style="font-family: 'Segoe UI', 'Noto Nastaliq Urdu', 'Jameel Noori Nastaleeq', Arial, sans-serif; line-height: 1.8;"><?php echo htmlspecialchars($_POST['bill_description'] ?? '') ?></textarea>
        </div>
    </div>

    <!-- Submit Button -->
    <div style="margin-top: 28px; display: flex; gap: 12px;">
        <button type="submit" class="btn-action btn-primary-action">✅ Create Bill</button>
        <button type="reset" class="btn-action btn-secondary-action">🔄 Reset Form</button>
    </div>
</form>

<?php else: ?>
<!-- ===================== BILL HISTORY ===================== -->
<div class="form-group">
    <label>Filter by Date:</label>
    <input type="date" id="bill-history-date" value="<?php echo htmlspecialchars($bill_date) ?>" onchange="changeDate()" style="max-width: 200px; background: rgba(0, 0, 0, 0.3); border: 1.5px solid rgba(255, 255, 255, 0.2); color: rgba(255, 255, 255, 0.95); padding: 8px; border-radius: 8px;">
</div>

<?php if(mysqli_num_rows($bills_result)>0): ?>
    <div style="display: grid; grid-template-columns: 1fr; gap: 20px;">
    <?php while($bill=mysqli_fetch_assoc($bills_result)):
$bill_items = json_decode($bill['bill_items'], true) ?? [];
    // Get returned quantities for this order (if stock_returns table and loadsheets exist)
    $returns_map = [];
    $returns_details = [];
    $check_tbl = mysqli_query($conn, "SHOW TABLES LIKE 'stock_returns'");
    if (mysqli_num_rows($check_tbl) > 0) {
        $ret_q = "SELECT sr.product_id, SUM(sr.return_quantity) as total_returned
                  FROM stock_returns sr
                  INNER JOIN load_sheets ls ON sr.loadsheet_id = ls.id
                  WHERE ls.order_id = ?
                  GROUP BY sr.product_id";
        $ret_s = mysqli_prepare($conn, $ret_q);
        mysqli_stmt_bind_param($ret_s, "i", $bill['order_id']);
        mysqli_stmt_execute($ret_s);
        $ret_r = mysqli_stmt_get_result($ret_s);
        while ($rr = mysqli_fetch_assoc($ret_r)) {
            $returns_map[intval($rr['product_id'])] = floatval($rr['total_returned']);
        }
        mysqli_stmt_close($ret_s);

        // Also fetch detailed return records for display
        $ret_details_q = "SELECT sr.product_id, sr.return_quantity, sr.reason, sr.returned_at, ls.loadsheet_no, u.full_name as returned_by
                          FROM stock_returns sr
                          INNER JOIN load_sheets ls ON sr.loadsheet_id = ls.id
                          LEFT JOIN users u ON sr.returned_by = u.id
                          WHERE ls.order_id = ?
                          ORDER BY sr.returned_at DESC";
        $rd_s = mysqli_prepare($conn, $ret_details_q);
        mysqli_stmt_bind_param($rd_s, "i", $bill['order_id']);
        mysqli_stmt_execute($rd_s);
        $rd_r = mysqli_stmt_get_result($rd_s);
        while ($d = mysqli_fetch_assoc($rd_r)) {
            $returns_details[] = $d;
        }
        mysqli_stmt_close($rd_s);
    }
?>
<div id="bill-card-<?php echo $bill['order_id'] ?>" class="bill-history-card" data-employee-name="<?php echo htmlspecialchars($bill['employee_name'] ?? $bill['created_by_name'] ?? $bill['accountant_name'] ?? 'N/A') ?>" data-area="<?php echo htmlspecialchars($bill['route'] ?? '') ?>">
    <div class="bill-history-card-header">
        <div class="bill-company-name">HAN Enterprises</div>
        <div class="bill-company-address">909 Block-2 P.E.C.H.S Karachi</div>
        <p style="font-size: 16px; color: rgba(255, 255, 255, 0.85); margin: 8px 0 0 0;">
            <?php echo htmlspecialchars($bill['shop_address'] ?? $bill['customer_address'] ?? '909 Block-2 P.E.C.H.S Karachi') ?>
        </p>
        <p style="font-size: 16px; color: rgba(255, 255, 255, 0.8); margin: 6px 0 0 0;">
            Contact: <?php echo htmlspecialchars($bill['customer_phone'] ?? '-')?><br>
            Area: <?php echo htmlspecialchars($bill['route'] ?? '-')?><br>
            Sales Person: <strong><?php echo htmlspecialchars($bill['employee_name'] ?? $bill['created_by_name'] ?? $bill['accountant_name'] ?? 'N/A')?></strong>
        </p>
    </div>
    <div class="bill-meta-info">
        <div class="bill-meta-item">Date: <?php echo formatDate($bill['confirmed_at']) ?></div>
        <?php if(!empty($bill['payment_mode'])): ?>
            <div class="bill-meta-item">Mode: <?php echo htmlspecialchars($bill['payment_mode'])?></div>
        <?php endif; ?>
    </div>
    
    <div style="margin-bottom: 16px; font-size: 16px; font-weight: 700; text-align: center; padding-bottom: 12px; border-bottom: 1px solid rgba(255, 255, 255, 0.2); color: rgba(255, 255, 255, 0.95);">
        Shop: <strong><?php echo htmlspecialchars($bill['customer_name'])?></strong>
    </div>
    
    <div style="text-align: right; margin-bottom: 16px;">
        <button type="button" onclick="printBill('bill-card-<?php echo $bill['order_id'] ?>')" class="btn-print">Print Bill</button>
    </div>
    
    <table>
        <tr>
            <th>Code</th><th>Product</th><th>Packing</th><th>Scheme</th><th>Qty</th><th>Unit</th><th>TP</th><th>Gross</th><th>Discount %</th><th>Discount Amt</th><th>Net</th>
        </tr>
<?php
$bill_total = 0;
// We'll compute adjusted totals considering returns
$computed_subtotal = 0.0;
foreach($bill_items as $it):
    $product_id = $it['product_id'] ?? 0;
    $quantity = floatval($it['quantity'] ?? 0);
    $unit_price = floatval($it['unit_price'] ?? 0);
    $discount = floatval($it['discount_percent'] ?? $it['discount'] ?? 0);
    $discount_amount = floatval($it['discount_amount'] ?? 0);
    $packing = $it['packing'] ?? '';
    $scheme = $it['scheme'] ?? '';
    $unit = $it['unit'] ?? 'pcs';
    $gross_amount = floatval($it['gross_amount'] ?? 0);
    $subtotal = floatval($it['subtotal'] ?? 0);
    
    // Get product code/name from DB
    $prod_q = "SELECT sku, name FROM products WHERE id = ?";
    $prod_s = mysqli_prepare($conn, $prod_q);
    mysqli_stmt_bind_param($prod_s, "i", $product_id);
    mysqli_stmt_execute($prod_s);
    $prod_r = mysqli_stmt_get_result($prod_s);
    $prod_row = mysqli_fetch_assoc($prod_r) ?? ['sku' => '?', 'name' => 'Unknown'];
    mysqli_stmt_close($prod_s);
    
    $gross = $quantity * $unit_price;
    $discount_percent = $discount;
    $discount_amt = $discount_amount;
    // Determine returned quantity for this product (clamped)
    $returned_qty = isset($returns_map[$product_id]) ? $returns_map[$product_id] : 0;
    if ($returned_qty < 0) $returned_qty = 0;
    if ($returned_qty > $quantity) $returned_qty = $quantity;

    // Adjust discount proportionally per unit
    $per_unit_discount = ($quantity > 0) ? ($discount_amt / $quantity) : 0;

    $remaining_qty = max(0, $quantity - $returned_qty);
    $adjusted_gross = $remaining_qty * $unit_price;
    $adjusted_discount_amt = $per_unit_discount * $remaining_qty;
    $net = $adjusted_gross - $adjusted_discount_amt;

    $bill_total += $net;
    $computed_subtotal += $net;
?>
<tr>
<td><?php echo htmlspecialchars($prod_row['sku'])?></td>
<td><?php echo htmlspecialchars($prod_row['name'])?></td>
<td><?php echo htmlspecialchars($packing)?></td>
<td><?php echo htmlspecialchars($scheme)?></td>
<td><?php echo number_format($quantity, 2)?><br>
    <?php if(!empty($returns_map[$product_id]) && $returns_map[$product_id] > 0): ?>
        <div style="font-size:12px;color:#b91c1c;margin-top:4px;">Returned: <?php echo number_format($returns_map[$product_id],2)?> pcs</div>
    <?php endif; ?>
</td>
<td><?php echo htmlspecialchars($unit)?></td>
<td><?php echo number_format($unit_price,2)?></td>
<td><?php echo number_format($gross,2)?></td>
<td><?php echo number_format($discount_percent,2) ?>%</td>
<td>Rs <?php echo number_format($discount_amt,2) ?></td>
<td>Rs <?php echo number_format($net,2)?></td>
</tr>
<?php endforeach;?>
<tr>
<td colspan="7" style="text-align:right"><strong>Subtotal:</strong></td>
<td><strong>Rs <?php echo number_format($computed_subtotal,2) ?></strong></td>
</tr>
<?php 
    // Recompute GST and Tax proportionally based on original bill values
    $orig_subtotal = floatval($bill['subtotal_amount']);
    if ($orig_subtotal > 0 && floatval($bill['gst_amount']) > 0) {
        $gst_pct = (floatval($bill['gst_amount']) / $orig_subtotal) * 100;
    } else {
        $gst_pct = 0;
    }
    $computed_gst = ($computed_subtotal * floatval($bill['gst_percentage']))/100;
    $computed_tax = 0.0;
    if ($orig_subtotal > 0) {
        $scale = $computed_subtotal / $orig_subtotal;
        $computed_tax = floatval($bill['tax_amount']) * $scale;
    }
?>
<?php if($computed_gst > 0): ?>
<tr>
<td colspan="7" style="text-align:right"><strong>GST:</strong></td>
<td><strong>Rs <?php echo number_format($computed_gst,2) ?></strong></td>
</tr>
<?php endif; ?>
<?php if($computed_tax > 0): ?>
<tr>
<td colspan="7" style="text-align:right"><strong>Tax:</strong></td>
<td><strong>Rs <?php echo number_format($computed_tax,2) ?></strong></td>
</tr>
<?php endif; ?>
<?php $trade_offer_val = isset($bill['trade_offer']) ? floatval($bill['trade_offer']) : 0; ?>
<?php if($trade_offer_val > 0): ?>
<tr>
<td colspan="7" style="text-align:right"><strong>Trade Offer:</strong></td>
<td><strong>- Rs <?php echo number_format($trade_offer_val,2) ?></strong></td>
</tr>
<?php endif; ?>
<tr>
<td colspan="7" style="text-align:right"><strong>Total Amount:</strong></td>
<td><strong>Rs <?php echo number_format(max(0, $computed_subtotal - $trade_offer_val) + $computed_gst + $computed_tax,2) ?></strong></td>
</tr>
</table>

<?php if (!empty($bill['bill_description'])): ?>
<div style="margin-top: 15px; padding: 12px; background: #f9fafb; border-left: 3px solid #3b82f6; border-radius: 4px;">
    <!-- <strong style="color: #1e40af; font-size: 13px;">📝 Bill Description (بل تفصیل):</strong> -->
    <p style="margin: 6px 0 0 0;  font-size: 14px; line-height: 1.8; font-family: 'Segoe UI', 'Noto Nastaliq Urdu', 'Jameel Noori Nastaleeq', Arial, sans-serif; direction: auto; text-align: start;"><?php echo nl2br(htmlspecialchars($bill['bill_description'])); ?></p>
</div>
<?php endif; ?>

<?php if (!empty($returns_details)): ?>
    <div style="margin-top:10px;padding:10px;border:1px dashed #f3f4f6;background:#fff;"> 
        <strong>Return Details:</strong>
        <table style="margin-top:8px;">
            <tr><th>Loadsheet</th><th>Product</th><th>Returned Qty</th><th>Reason</th><th>Returned At</th><th>By</th></tr>
            <?php foreach($returns_details as $rd):
                $pname_q = "SELECT name, sku FROM products WHERE id = ?";
                $pname_s = mysqli_prepare($conn, $pname_q);
                mysqli_stmt_bind_param($pname_s, "i", $rd['product_id']);
                mysqli_stmt_execute($pname_s);
                $pname_r = mysqli_stmt_get_result($pname_s);
                $pinfo = mysqli_fetch_assoc($pname_r) ?? ['name'=>'Unknown','sku'=>'?'];
                mysqli_stmt_close($pname_s);
            ?>
            <tr>
                <td><?php echo htmlspecialchars($rd['loadsheet_no'] ?? 'N/A')?></td>
                <td><?php echo htmlspecialchars($pinfo['name'])?> (<?php echo htmlspecialchars($pinfo['sku'])?>)</td>
                <td><?php echo number_format($rd['return_quantity'],2)?></td>
                <td><?php echo htmlspecialchars($rd['reason'] ?? '')?></td>
                <td><?php echo formatDate($rd['returned_at'] ?? '')?></td>
                <td><?php echo htmlspecialchars($rd['returned_by'] ?? '')?></td>
            </tr>
            <?php endforeach; ?>
        </table>
    </div>
<?php endif; ?>
</div>
<?php endwhile; else: ?>
<p style="text-align: center; color: #666; padding: 40px 20px; font-size: 15px;">📭 No bills found for <?php echo htmlspecialchars($bill_date) ?></p>
<?php endif; ?>
    </div>
    </div>
<?php endif; ?>
</div>

<script>
const products = <?php 
mysqli_data_seek($products_result, 0);
$pArr=[];
while($p=mysqli_fetch_assoc($products_result)){
    $pArr[]=['id'=>$p['id'],'name'=>$p['name'],'sku'=>$p['sku'],'packing'=>$p['packing_details']??'','stock_quantity'=>$p['stock_quantity']];
}
echo json_encode($pArr);
?>;

function bindRow(row){
const searchInput = row.querySelector('.item-product-search');
const hiddenInput = row.querySelector('.item-product');
const dropdown = row.querySelector('.product-dropdown');
const dataSelect = row.querySelector('.item-product-data');
const qty=row.querySelector('.item-quantity');
const packingField=row.querySelector('.item-packing');
const disc=row.querySelector('.item-discount');
const schemeField=row.querySelector('.item-scheme');
const tpField=row.querySelector('.item-tp');
const unitSelect=row.querySelector('.item-unit');
const batchSelect=row.querySelector('.item-batch');

console.log('Binding row', {searchInput, hiddenInput, dropdown, dataSelect});

// Filter and show product dropdown
function filterProducts(query) {
    console.log('Filtering products with query:', query);
    if (!query) {
        dropdown.style.display = 'none';
        return;
    }
    
    const q = query.toLowerCase().trim();
    if (q === '') {
        dropdown.style.display = 'none';
        return;
    }
    
    const options = Array.from(dataSelect.options);
    let html = '';
    let exactSKUMatches = [];
    let startsSKUMatches = [];
    let containsSKUMatches = [];
    let nameMatches = [];
    
    console.log('Total options:', options.length, 'Query:', q);
    
    options.forEach(opt => {
        if (!opt.value) return;
        const sku = (opt.dataset.code || '').toLowerCase().trim();
        const name = (opt.dataset.name || '').toLowerCase().trim();
        
        console.log('Checking SKU:', sku, 'against query:', q);
        
        // Exact SKU match (highest priority)
        if (sku === q) {
            console.log('Exact match found:', sku);
            exactSKUMatches.push(opt);
        }
        // SKU starts with query (second priority)
        else if (sku.startsWith(q)) {
            console.log('Starts with match:', sku);
            startsSKUMatches.push(opt);
        }
        // SKU contains query (third priority)
        else if (sku.includes(q)) {
            console.log('Contains match:', sku);
            containsSKUMatches.push(opt);
        }
        // Name contains query (lowest priority)
        else if (name.includes(q)) {
            console.log('Name match:', name);
            nameMatches.push(opt);
        }
    });
    
    // Combine in priority order
    const allMatches = [...exactSKUMatches, ...startsSKUMatches, ...containsSKUMatches, ...nameMatches];
    const count = allMatches.length;
    
    console.log('Match counts - Exact:', exactSKUMatches.length, 'Starts:', startsSKUMatches.length, 'Contains:', containsSKUMatches.length, 'Name:', nameMatches.length);
    
    allMatches.forEach(opt => {
        const displayName = opt.dataset.name || opt.textContent.split('(')[0].trim();
        html += `<div class="dropdown-item" data-value="${opt.value}" style="padding: 10px; cursor: pointer; border-bottom: 1px solid rgba(255, 255, 255, 0.1); background: rgba(0, 0, 0, 0.85); color: rgba(255, 255, 255, 0.9);">
            <strong style="color: rgba(255, 255, 255, 0.95);">${opt.dataset.code}</strong> - <span style="color: rgba(255, 255, 255, 0.85);">${displayName}</span>
        </div>`;
    });
    
    if (count > 0) {
        dropdown.innerHTML = html;
        dropdown.style.display = 'block';
        
        // Position dropdown relative to input
        dropdown.style.position = 'absolute';
        dropdown.style.top = 'calc(100% + 2px)';
        dropdown.style.left = '0';
        dropdown.style.width = '100%';
        
        // Add click handlers
        dropdown.querySelectorAll('.dropdown-item').forEach(item => {
            item.addEventListener('mouseenter', function() {
                this.style.background = '#f3f4f6';
            });
            item.addEventListener('mouseleave', function() {
                this.style.background = 'white';
            });
            item.addEventListener('click', () => {
                console.log('Product selected:', item.dataset.value);
                selectProduct(item.dataset.value);
            });
        });
    } else {
        dropdown.innerHTML = '<div style="padding: 10px; color: rgba(255, 255, 255, 0.7);">No products found</div>';
        dropdown.style.display = 'block';
        
        // Position dropdown relative to input
        dropdown.style.position = 'absolute';
        dropdown.style.top = 'calc(100% + 2px)';
        dropdown.style.left = '0';
        dropdown.style.width = '100%';
    }
}

function selectProduct(productId) {
    const opt = dataSelect.querySelector(`option[value="${productId}"]`);
    if (!opt) return;
    
    hiddenInput.value = productId;
    searchInput.value = `${opt.dataset.code} - ${opt.textContent.split('(')[0].trim()}`;
    dropdown.style.display = 'none';
    updateRowFromProduct();
}

// Function to update row based on selected product/batch
function updateRowFromProduct() {
    const productId = hiddenInput.value;
    if (!productId) {
        // Reset fields
        row.querySelector('.item-code').innerText = '-';
        row.querySelector('.item-stock').innerText = '-';
        if(tpField) tpField.value = '0';
        if(packingField) packingField.value = '';
        if(schemeField) schemeField.value = '0';
        if(batchSelect) {
            batchSelect.innerHTML = '<option value="">Select Batch</option>';
        }
        return;
    }
    
    const opt = dataSelect.querySelector(`option[value="${productId}"]`);
    if(!opt || !opt.value) {
        // Reset fields when no product selected
        row.querySelector('.item-code').innerText = '-';
        row.querySelector('.item-stock').innerText = '-';
        if(tpField) tpField.value = '0';
        if(packingField) packingField.value = '';
        if(schemeField) schemeField.value = '0';
        if(batchSelect) {
            batchSelect.innerHTML = '<option value="">Select Batch</option>';
        }
        return;
    }
    
    const s = parseFloat(opt.dataset.stock || 0);
    const c = opt.dataset.code || '-';
    const packingValue = opt.dataset.packing || '';
    
    // Get batches from data attribute
    const batchesJson = opt.dataset.batches || '[]';
    const batches = JSON.parse(batchesJson);
    
    // Populate batch dropdown
    if(batchSelect) {
        batchSelect.innerHTML = '<option value="">Select Batch</option>';
        if(batches && batches.length > 0) {
            batches.forEach(batch => {
                const opt = document.createElement('option');
                opt.value = batch.batch_number;
                opt.textContent = `Batch ${batch.batch_number} (Rs ${parseFloat(batch.cost_price).toFixed(2)}/unit, Available: ${batch.quantity_available})`;
                opt.dataset.costPrice = batch.cost_price;
                batchSelect.appendChild(opt);
            });
            // Auto-select first batch
            if(batchSelect.options.length > 1) {
                batchSelect.value = batches[0].batch_number;
                updateBatchPrice(batchSelect);
            }
        }
    }
    
    // Use first batch cost price as default TP
    let tpValue = (batches && batches.length > 0) ? parseFloat(batches[0].cost_price) : 0;
    
    // Update basic fields immediately
    row.querySelector('.item-code').innerText = c;
    row.querySelector('.item-stock').innerText = s;
    
    if(tpField) { 
        tpField.value = tpValue.toFixed(2); 
        tpField.readOnly = true; 
    }
    
    if(schemeField) schemeField.value = '0';
    
    qty.dataset.stock = s;
    
    // Fetch packing_details from API
    if(packingField && productId) {
        fetch('../api/get_product_details.php?product_id=' + productId)
            .then(response => response.json())
            .then(data => {
                if(data.success && data.data) {
                    const packingDetails = data.data.packing_details || '';
                    packingField.value = packingDetails;
                    packingField.readOnly = true; 
                    packingField.style.backgroundColor = '#f3f4f6';
                    packingField.placeholder = packingDetails ? '' : 'No packing details available';
                } else {
                    // Fallback to data attribute if API fails
                    packingField.value = packingValue;
                    packingField.readOnly = true; 
                    packingField.style.backgroundColor = '#f3f4f6';
                    packingField.placeholder = packingValue ? '' : 'N/A';
                }
            })
            .catch(error => {
                // Fallback to data attribute on error
                console.warn('Error fetching packing details:', error);
                packingField.value = packingValue;
                packingField.readOnly = true; 
                packingField.style.backgroundColor = '#f3f4f6';
                packingField.placeholder = packingValue ? '' : 'N/A';
            });
    }
    
    calculateTotal();
}

// Event listeners for search
if (searchInput) {
    console.log('Adding event listeners to search input');
    searchInput.addEventListener('input', (e) => {
        console.log('Input event triggered:', e.target.value);
        filterProducts(e.target.value);
    });
    
    searchInput.addEventListener('focus', () => {
        console.log('Focus event triggered');
        if (searchInput.value) {
            filterProducts(searchInput.value);
        }
    });
    
    searchInput.addEventListener('keyup', (e) => {
        console.log('Keyup event triggered:', e.target.value);
        filterProducts(e.target.value);
    });
} else {
    console.error('Search input not found!');
}

// Close dropdown when clicking outside
document.addEventListener('click', (e) => {
    if (dropdown && !row.contains(e.target)) {
        dropdown.style.display = 'none';
    }
});

// Initialize on page load
updateRowFromProduct();

qty.addEventListener('input',calculateTotal);
disc.addEventListener('input',calculateTotal);
if(schemeField) schemeField.addEventListener('input',()=>{/* scheme doesn't affect pricing */});
if(tpField) tpField.addEventListener('input',calculateTotal);
}

/**
 * Update TP (cost price) when batch selection changes
 */
function updateBatchPrice(batchSelect) {
    const row = batchSelect.closest('tr');
    if (!row) return;
    
    const opt = batchSelect.options[batchSelect.selectedIndex];
    if (!opt.value) return;
    
    const costPrice = parseFloat(opt.dataset.costPrice || 0);
    const tpField = row.querySelector('.item-tp');
    
    if (tpField) {
        tpField.value = costPrice.toFixed(2);
        tpField.readOnly = true;
    }
    
    calculateTotal();
}

/**
 * Update product row with fetched details
 * Called when product is selected via onchange
 */
function updateProductRow(selectElement) {
    const row = selectElement.closest('tr');
    if (!row) return;
    
    // Trigger the bindRow logic
    const rowQuerySelector = row.querySelector('.bill-item-row');
    if (rowQuerySelector) {
        bindRow(row);
    }
}

function calculateTotal(){
let subtotal=0;
document.querySelectorAll('.bill-item-row').forEach(row=>{
const q=parseFloat(row.querySelector('.item-quantity').value||0);
const tp=parseFloat(row.querySelector('.item-tp').value||0);
const d=parseFloat(row.querySelector('.item-discount').value||0);
const gross=q*tp;
const disc=(gross*d)/100;
const net=gross-disc;
row.querySelector('.item-gross').innerText='Rs '+gross.toFixed(2);
row.querySelector('.item-discount-amt').innerText='Rs '+disc.toFixed(2);
row.querySelector('.item-subtotal').innerHTML='<strong>Rs '+net.toFixed(2)+'</strong>';
subtotal+=net;
});
const tradeOffer = parseFloat(document.getElementById('trade-offer').value||0);
const total = Math.max(0, subtotal - tradeOffer);
document.getElementById('bill-subtotal').innerText='Rs '+subtotal.toFixed(2);
document.getElementById('bill-total').innerText='Rs '+total.toFixed(2);
document.getElementById('payable-price').innerText='Rs '+total.toFixed(2);
}

function addBillItemRow(){
const tbody=document.querySelector('#bill-items-table tbody');
const row=tbody.querySelector('.bill-item-row').cloneNode(true);
row.querySelectorAll('input').forEach(i=>{
    if(i.name==='quantity[]') i.value=1;
    else if(i.name==='packing[]') i.value='';
    else if(i.classList.contains('item-product-search')) i.value='';
    else i.value=0;
});
row.querySelector('.item-code').innerText='-';
row.querySelector('.item-stock').innerText='-';
row.querySelector('.item-gross').innerText='Rs 0.00';
row.querySelector('.item-discount-amt').innerText='Rs 0.00';
row.querySelector('.item-subtotal').innerHTML='<strong>Rs 0.00</strong>';
const unitSel=row.querySelector('.item-unit'); if(unitSel) unitSel.value='pcs';
const tpFieldNew = row.querySelector('.item-tp'); if(tpFieldNew) tpFieldNew.readOnly = true;
tbody.appendChild(row);
bindRow(row);
updateRemoveButtons();
calculateTotal();
}

function removeBillItemRow(btn){
btn.closest('.bill-item-row').remove();
calculateTotal();
updateRemoveButtons();
}

function updateRemoveButtons(){
const rows=document.querySelectorAll('.bill-item-row');
rows.forEach(r=>{const b=r.querySelector('.btn-danger');if(b)b.style.display=rows.length>1?'inline-block':'none';});
}

function switchMode(m){
let date='';
if(m==='history') date=document.getElementById('bill-history-date')?.value||'<?php echo date("Y-m-d")?>';
window.location.href='?mode='+m+(date?'&date='+date:'');
}
function changeDate(){
const d=document.getElementById('bill-history-date').value;
window.location.href='?mode=history&date='+d;
}

document.addEventListener('DOMContentLoaded',function(){
document.querySelectorAll('.bill-item-row').forEach(bindRow);
updateRemoveButtons();
calculateTotal();
});

function printBill(id){
    const el = document.getElementById(id);
    if(!el) return;
    const clone = el.cloneNode(true);
    // Remove print button from clone
    const btn = clone.querySelector('button');
    if(btn) btn.remove();
    
    // Extract employee name from data attribute
    const employeeName = el.getAttribute('data-employee-name') || 'N/A';
    const area = el.getAttribute('data-area') || 'N/A';
    
    const w = window.open('','_blank');
    const html = `<!doctype html><html><head><title>Bill Print</title>
    <style>
        body{font-family:Arial,sans-serif;padding:20px;margin:0;background:#fff;}
        .bill-print{max-width:900px;margin:0 auto; padding:30px; border:2px solid #000;}
        .bill-header-section{margin-bottom:20px; border-bottom:2px solid #000; padding-bottom:15px;}
        .bill-header-title{font-size:28px; font-weight:900; margin:0; text-align:center;}
        .bill-address{text-align:center; font-size:13px; margin:5px 0;}
        .bill-metadata{display:flex; justify-content:space-between; margin-top:15px; font-size:12px;}
        .metadata-item{flex:1;}
        table{width:100%; border-collapse:collapse; margin:16px 0;}
        table th, table td{border:1px solid #000; padding:10px; text-align:left; font-size:12px;}
        table th{background:#f0f0f0; font-weight:bold;}
        .bill-info{margin:12px 0; font-size:13px;}
        tr:last-child td{border-top:2px solid #000;}
        .employee-section{margin:15px 0; padding:15px; background:#f9f9f9; border:1px solid #ddd; border-radius:4px;}
        .employee-label{font-weight:bold; font-size:13px;}
        .area-section{margin:15px 0; padding:12px; background:#f0f7ff; border:1px solid #dbeafe; border-radius:4px;}
        .area-label{font-weight:bold; font-size:16px; color:#1e40af;}
    </style>
    </head><body><div class="bill-print">
        ${clone.innerHTML}
    </div></body></html>`;
    w.document.write(html);
    w.document.close();
    w.focus();
    setTimeout(()=>{ w.print(); w.close(); },500);
}
</script>
