<?php
/**
 * Order Form (Create New Order)
 * Distribution Management System
 */

require_once '../config/config.php';
requireLogin();

$page_title = 'Create New Order';
$conn = getDBConnection();

$message = '';
$message_type = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $customer_name = sanitizeInput($_POST['customer_name'] ?? '');
    $customer_phone = sanitizeInput($_POST['customer_phone'] ?? '');
    $customer_address = sanitizeInput($_POST['customer_address'] ?? '');
    $total_amount = floatval($_POST['total_amount'] ?? 0);
    $product_ids = $_POST['product_id'] ?? [];
    $quantities = $_POST['quantity'] ?? [];
    $unit_prices = $_POST['unit_price'] ?? [];
    
    if (!empty($customer_name) && $total_amount > 0 && count($product_ids) > 0) {
        // Generate order number
        $order_number = 'ORD' . date('Ymd') . str_pad(rand(1, 9999), 4, '0', STR_PAD_LEFT);
        
        // Check if order number exists
        $check_stmt = mysqli_prepare($conn, "SELECT id FROM orders WHERE order_number = ?");
        mysqli_stmt_bind_param($check_stmt, "s", $order_number);
        mysqli_stmt_execute($check_stmt);
        $check_result = mysqli_stmt_get_result($check_stmt);
        
        if (mysqli_num_rows($check_result) > 0) {
            $order_number = 'ORD' . date('Ymd') . str_pad(rand(1, 9999), 4, '0', STR_PAD_LEFT);
        }
        mysqli_stmt_close($check_stmt);
        
        // Insert order
        $user_id = $_SESSION['user_id'];
        $status = 'pending';
        $stmt = mysqli_prepare($conn, "INSERT INTO orders (order_number, customer_name, customer_phone, customer_address, total_amount, status, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)");
        mysqli_stmt_bind_param($stmt, "ssssdsi", $order_number, $customer_name, $customer_phone, $customer_address, $total_amount, $status, $user_id);
        
        if (mysqli_stmt_execute($stmt)) {
            $order_id = mysqli_insert_id($conn);
            mysqli_stmt_close($stmt);
            
            // Insert order items
            $success = true;
            for ($i = 0; $i < count($product_ids); $i++) {
                if (!empty($product_ids[$i]) && !empty($quantities[$i]) && !empty($unit_prices[$i])) {
                    $product_id = intval($product_ids[$i]);
                    $quantity = intval($quantities[$i]);
                    $unit_price = floatval($unit_prices[$i]);
                    $subtotal = $quantity * $unit_price;
                    
                    $stmt = mysqli_prepare($conn, "INSERT INTO order_items (order_id, product_id, quantity, unit_price, subtotal) VALUES (?, ?, ?, ?, ?)");
                    mysqli_stmt_bind_param($stmt, "iiidd", $order_id, $product_id, $quantity, $unit_price, $subtotal);
                    
                    if (!mysqli_stmt_execute($stmt)) {
                        $success = false;
                    }
                    mysqli_stmt_close($stmt);
                }
            }
            
            if ($success) {
                header('Location: orders.php');
                exit();
            } else {
                $message = 'Error creating order items';
                $message_type = 'danger';
            }
        } else {
            $message = 'Error creating order: ' . mysqli_error($conn);
            $message_type = 'danger';
        }
    } else {
        $message = 'Please fill all required fields and add at least one product';
        $message_type = 'danger';
    }
}

// Get products
$products_result = mysqli_query($conn, "SELECT id, name, sku, sale_price FROM products WHERE status = 'active' ORDER BY name");

closeDBConnection($conn);

include '../includes/header.php';
?>

<?php if ($message): ?>
    <div class="alert alert-<?php echo $message_type; ?>"><?php echo $message; ?></div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <h2>Create New Order</h2>
        <a href="orders.php" class="btn btn-secondary">Back to Orders</a>
    </div>
    
    <form method="POST" action="" id="order-form">
        <h3 style="margin-bottom: 20px;">Customer Information</h3>
        
        <div class="form-row">
            <div class="form-group">
                <label for="customer_name">Customer Name *</label>
                <input type="text" id="customer_name" name="customer_name" required>
            </div>
            
            <div class="form-group">
                <label for="customer_phone">Customer Phone</label>
                <input type="text" id="customer_phone" name="customer_phone">
            </div>
        </div>
        
        <div class="form-group">
            <label for="customer_address">Customer Address</label>
            <textarea id="customer_address" name="customer_address" rows="3"></textarea>
        </div>
        
        <h3 style="margin: 30px 0 20px 0;">Order Items</h3>
        
        <div class="table-container">
            <table id="order-items-table">
                <thead>
                    <tr>
                        <th>Product</th>
                        <th>Quantity</th>
                        <th>Unit Price (Rs)</th>
                        <th>Subtotal (Rs)</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <tr class="order-item-row">
                        <td>
                            <select name="product_id[]" class="item-product" required onchange="updateItemPrice(this)">
                                <option value="">Select Product</option>
                                <?php while ($product = mysqli_fetch_assoc($products_result)): ?>
                                    <option value="<?php echo $product['id']; ?>" data-price="<?php echo $product['sale_price']; ?>">
                                        <?php echo htmlspecialchars($product['name'] . ' (' . $product['sku'] . ')'); ?>
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </td>
                        <td>
                            <input type="number" name="quantity[]" class="item-quantity" min="1" value="1" required onchange="calculateTotal()">
                        </td>
                        <td>
                            <input type="number" name="unit_price[]" class="item-price" step="0.01" required onchange="calculateTotal()">
                        </td>
                        <td class="item-subtotal">Rs 0.00</td>
                        <td>
                            <button type="button" class="btn btn-sm btn-danger" onclick="removeOrderItemRow(this)">Remove</button>
                        </td>
                    </tr>
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="3" style="text-align: right;"><strong>Total:</strong></td>
                        <td><strong id="order-total">Rs 0.00</strong></td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
        </div>
        
        <input type="hidden" id="order-total-input" name="total_amount" value="0">
        
        <div class="form-group" style="margin-top: 20px;">
            <button type="button" class="btn btn-success" onclick="addOrderItemRow()">Add Product</button>
        </div>
        
        <div class="form-group" style="margin-top: 30px;">
            <button type="submit" class="btn btn-primary">Create Order</button>
            <a href="orders.php" class="btn btn-secondary">Cancel</a>
        </div>
    </form>
</div>

<script>
// Get products for JavaScript
const products = <?php 
    mysqli_data_seek($products_result, 0);
    $products_array = [];
    while ($product = mysqli_fetch_assoc($products_result)) {
        $products_array[] = $product;
    }
    echo json_encode($products_array);
?>;

function getProductOptions() {
    let options = '<option value="">Select Product</option>';
    products.forEach(product => {
        options += `<option value="${product.id}" data-price="${product.sale_price}">${product.name} (${product.sku})</option>`;
    });
    return options;
}

function addOrderItemRow() {
    const tbody = document.querySelector('#order-items-table tbody');
    const row = document.createElement('tr');
    row.className = 'order-item-row';
    
    row.innerHTML = `
        <td>
            <select name="product_id[]" class="item-product" required onchange="updateItemPrice(this)">
                ${getProductOptions()}
            </select>
        </td>
        <td>
            <input type="number" name="quantity[]" class="item-quantity" min="1" value="1" required onchange="calculateTotal()">
        </td>
        <td>
            <input type="number" name="unit_price[]" class="item-price" step="0.01" required onchange="calculateTotal()">
        </td>
        <td class="item-subtotal">Rs 0.00</td>
        <td>
            <button type="button" class="btn btn-sm btn-danger" onclick="removeOrderItemRow(this)">Remove</button>
        </td>
    `;
    
    tbody.appendChild(row);
}

// Initialize total calculation on page load
document.addEventListener('DOMContentLoaded', function() {
    calculateTotal();
});
</script>

<?php include '../includes/footer.php'; ?>

