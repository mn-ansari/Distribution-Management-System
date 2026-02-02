<?php
/**
 * Product Form (Add/Edit)
 * Distribution Management System
 */

require_once '../config/config.php';
requireLogin();

$page_title = 'Add Product';
$conn = getDBConnection();
$is_modal = isset($_GET['modal']) && $_GET['modal'] == '1';

$product = null;
$product_id = intval($_GET['id'] ?? 0);

// Get product if editing
if ($product_id > 0) {
    $page_title = 'Edit Product';
    $stmt = mysqli_prepare($conn, "SELECT * FROM products WHERE id = ?");
    mysqli_stmt_bind_param($stmt, "i", $product_id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $product = mysqli_fetch_assoc($result);
    mysqli_stmt_close($stmt);
    
    if (!$product) {
        header('Location: products.php');
        exit();
    }
}

// Handle form submission
$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = sanitizeInput($_POST['name'] ?? '');
    $sku = sanitizeInput($_POST['sku'] ?? '');
    $category_id = intval($_POST['category_id'] ?? 0);
    $stock_quantity = intval($_POST['stock_quantity'] ?? 0);
    $low_stock_threshold = intval($_POST['low_stock_threshold'] ?? 10);
    $description = sanitizeInput($_POST['description'] ?? '');
    $packing_details = sanitizeInput($_POST['packing_details'] ?? '');
    
    if (!empty($name) && !empty($sku)) {
        if ($product_id > 0) {
            // Update
            $stmt = mysqli_prepare($conn, "UPDATE products SET name = ?, sku = ?, category_id = ?, stock_quantity = ?, low_stock_threshold = ?, description = ?, packing_details = ? WHERE id = ?");
            mysqli_stmt_bind_param($stmt, "ssiiissi", $name, $sku, $category_id, $stock_quantity, $low_stock_threshold, $description, $packing_details, $product_id);
        } else {
            // Insert
            $stmt = mysqli_prepare($conn, "INSERT INTO products (name, sku, category_id, stock_quantity, low_stock_threshold, description, packing_details) VALUES (?, ?, ?, ?, ?, ?, ?)");
            mysqli_stmt_bind_param($stmt, "ssiiiss", $name, $sku, $category_id, $stock_quantity, $low_stock_threshold, $description, $packing_details);
        }
        
        if (mysqli_stmt_execute($stmt)) {
            if ($is_modal) {
                header('Content-Type: application/json');
                echo json_encode(['success' => true]);
                exit();
            } else {
                header('Location: products.php');
                exit();
            }
        } else {
            if ($is_modal) {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'message' => 'Error saving product: ' . mysqli_error($conn)]);
                exit();
            } else {
                $message = 'Error saving product: ' . mysqli_error($conn);
                $message_type = 'danger';
            }
        }
        mysqli_stmt_close($stmt);
    } else {
        $message = 'Please fill all required fields';
        $message_type = 'danger';
    }
}

// Get categories
$categories_result = mysqli_query($conn, "SELECT * FROM categories ORDER BY name");

closeDBConnection($conn);

if (!$is_modal) {
    include '../includes/header.php';
}
?>

<?php if (!$is_modal && $message): ?>
    <div class="alert alert-<?php echo $message_type; ?>"><?php echo $message; ?></div>
<?php endif; ?>

<div class="card" style="<?php echo $is_modal ? 'box-shadow:none;border:none;padding:0;margin:0;background:transparent;' : ''; ?>">
    <div class="card-header" style="<?php echo $is_modal ? 'display:flex;justify-content:space-between;align-items:center;background:transparent;border:none;padding:0;margin:0;' : ''; ?>">
        <h2 style="<?php echo $is_modal ? 'display:none;' : ''; ?>"><?php echo $product_id > 0 ? 'Edit Product' : 'Add New Product'; ?></h2>
        <?php if (!$is_modal): ?>
            <a href="products.php" class="btn btn-secondary">Back to Products</a>
        <?php else: ?>
            <button type="button" class="btn btn-secondary modal-cancel">Close</button>
        <?php endif; ?>
    </div>
    
    <form method="POST" action="" style="<?php echo $is_modal ? 'padding:0;' : ''; ?>">
        <div class="form-row">
            <div class="form-group">
                <label for="name">Product Name *</label>
                <input type="text" id="name" name="name" value="<?php echo htmlspecialchars($product['name'] ?? ''); ?>" required>
            </div>
            
            <div class="form-group">
                <label for="sku">Code *</label>
                <input type="text" id="sku" name="sku" value="<?php echo htmlspecialchars($product['sku'] ?? ''); ?>" required>
            </div>
        </div>
        
        <div class="form-row">
            <div class="form-group">
                <label for="category_id">Category</label>
                <select id="category_id" name="category_id">
                    <option value="0">No Category</option>
                    <?php while ($cat = mysqli_fetch_assoc($categories_result)): ?>
                        <option value="<?php echo $cat['id']; ?>" <?php echo ($product['category_id'] ?? 0) == $cat['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($cat['name']); ?>
                        </option>
                    <?php endwhile; ?>
                </select>
            </div>
        </div>
        
        <div class="form-group">
            <label for="low_stock_threshold">Low Stock Threshold</label>
            <input type="number" id="low_stock_threshold" name="low_stock_threshold" value="<?php echo $product['low_stock_threshold'] ?? 10; ?>" min="0" required>
        </div>
        
        <div class="form-group">
            <label for="description">Description</label>
            <textarea id="description" name="description" rows="4"><?php echo htmlspecialchars($product['description'] ?? ''); ?></textarea>
        </div>
        
        <div class="form-group">
            <label for="packing_details">Packing Details (e.g., 1 x 18 pc, 12 x 500g)</label>
            <input type="text" id="packing_details" name="packing_details" placeholder="e.g., 1 x 18 pc" value="<?php echo htmlspecialchars($product['packing_details'] ?? ''); ?>">
        </div>
        
        <div class="form-group form-actions">
            <button type="submit" class="btn btn-primary"><?php echo $product_id > 0 ? 'Update Product' : 'Add Product'; ?></button>
            <?php if ($is_modal): ?>
                <button type="button" class="btn btn-secondary modal-cancel">Cancel</button>
            <?php else: ?>
                <a href="products.php" class="btn btn-secondary">Cancel</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<?php if (!$is_modal) { include '../includes/footer.php'; } ?>


<?php if ($is_modal): ?>
<style>
    * {
        box-sizing: border-box;
    }

    body {
        background: transparent;
        margin: 0;
        padding: 0;
    }

    .card {
        background: transparent;
        padding: 0;
    }

    .card-header {
        background: transparent;
        border: none;
        padding: 0;
        margin: 0;
    }

    .card-header h2 {
        display: none;
    }

    form {
        padding: 0 !important;
    }

    .form-group {
        margin-bottom: 15px;
    }

    .form-group.form-actions {
        display: flex;
        gap: 10px;
        margin-top: 20px;
        padding-top: 15px;
        border-top: 1px solid rgba(255, 255, 255, 0.1);
    }

    .form-group.form-actions .btn {
        flex: 1;
        padding: 12px 20px;
        border: none;
        border-radius: 6px;
        font-size: 14px;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.3s ease;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }

    .form-group.form-actions .btn-primary {
        background: linear-gradient(135deg, #1e3a8a 0%, #7f1d1d 100%);
        color: rgba(255, 255, 255, 0.95);
        border: 1px solid rgba(255, 255, 255, 0.2);
    }

    .form-group.form-actions .btn-primary:hover {
        box-shadow: 0 8px 20px rgba(0, 0, 0, 0.4);
        background: linear-gradient(135deg, #2d5cb8 0%, #9d2929 100%);
        transform: translateY(-2px);
    }

    .form-group.form-actions .btn-primary:active {
        transform: translateY(0);
    }

    .form-group.form-actions .btn-secondary {
        background: rgba(255, 255, 255, 0.1);
        color: rgba(255, 255, 255, 0.9);
        border: 1px solid rgba(255, 255, 255, 0.2);
    }

    .form-group.form-actions .btn-secondary:hover {
        background: rgba(255, 255, 255, 0.15);
        border-color: rgba(255, 255, 255, 0.3);
        transform: translateY(-2px);
    }

    .form-group.form-actions .btn-secondary:active {
        transform: translateY(0);
    }

    .form-group label {
        display: block;
        color: rgba(255, 255, 255, 0.9);
        margin-bottom: 8px;
        font-size: 14px;
        font-weight: 500;
    }

    .form-group input,
    .form-group select,
    .form-group textarea {
        width: 100%;
        padding: 10px 12px;
        background: rgba(0, 0, 0, 0.3);
        border: 1px solid rgba(255, 255, 255, 0.2);
        border-radius: 6px;
        color: rgba(255, 255, 255, 0.95);
        font-family: inherit;
        font-size: 14px;
        transition: all 0.3s ease;
    }

    .form-group input:focus,
    .form-group select:focus,
    .form-group textarea:focus {
        outline: none;
        background: rgba(0, 0, 0, 0.5);
        border-color: rgba(255, 255, 255, 0.4);
        box-shadow: 0 0 10px rgba(255, 255, 255, 0.1);
    }

    .form-group input::placeholder {
        color: rgba(255, 255, 255, 0.5);
    }

    .form-group select option {
        background: rgba(12, 30, 71, 0.9);
        color: rgba(255, 255, 255, 0.95);
    }

    .form-row {
        display: grid;
        grid-template-columns: 1fr;
        gap: 12px;
        margin-bottom: 12px;
    }

    @media (min-width: 600px) {
        .form-row {
            grid-template-columns: 1fr 1fr;
        }
    }
</style>

<script>
document.querySelector('.modal-cancel').addEventListener('click', function() {
    if (window.parent && window.parent !== window) {
        window.parent.closeProductModal();
    }
});
</script>
<?php endif; ?>

