<?php
/**
 * Products Management Page
 * Distribution Management System
 */

require_once '../config/config.php';
requireLogin();

$page_title = 'Products';
$conn = getDBConnection();

$message = '';
$message_type = '';

// Handle delete
if (isset($_GET['delete']) && isAdmin()) {
    $id = intval($_GET['delete']);
    $stmt = mysqli_prepare($conn, "UPDATE products SET status = 'inactive' WHERE id = ?");
    mysqli_stmt_bind_param($stmt, "i", $id);
    if (mysqli_stmt_execute($stmt)) {
        $message = 'Product deleted successfully';
        $message_type = 'success';
    } else {
        $message = 'Error deleting product';
        $message_type = 'danger';
    }
    mysqli_stmt_close($stmt);
}

// Handle permanent delete (safe) - only if no FK references exist
if (isset($_GET['delete_permanent']) && isAdmin()) {
    $id = intval($_GET['delete_permanent']);

    // Delete related records in dependent tables (cascade delete)
    $delete_tables = [
        'order_items',
        'sales',
        'loadsheet_items',
        'stock_movements',
        'stock_returns'
    ];

    $delete_success = true;
    
    foreach ($delete_tables as $table) {
        $dstmt = mysqli_prepare($conn, "DELETE FROM $table WHERE product_id = ?");
        mysqli_stmt_bind_param($dstmt, "i", $id);
        if (!mysqli_stmt_execute($dstmt)) {
            $delete_success = false;
            $message = "Error deleting from $table: " . mysqli_error($conn);
            $message_type = 'danger';
            mysqli_stmt_close($dstmt);
            break;
        }
        mysqli_stmt_close($dstmt);
    }

    // After deleting dependent records, delete the product
    if ($delete_success) {
        $dstmt = mysqli_prepare($conn, "DELETE FROM products WHERE id = ?");
        mysqli_stmt_bind_param($dstmt, "i", $id);
        if (mysqli_stmt_execute($dstmt)) {
            $message = 'Product and all related records permanently deleted';
            $message_type = 'success';
        } else {
            $message = 'Error permanently deleting product: ' . mysqli_error($conn);
            $message_type = 'danger';
        }
        mysqli_stmt_close($dstmt);
    }
}

// Get search and filter parameters
$search = sanitizeInput($_GET['search'] ?? '');
$category_filter = intval($_GET['category'] ?? 0);
$status_filter = sanitizeInput($_GET['status'] ?? '');

// Build query
$where_conditions = ["status = 'active'"];
$params = [];
$types = '';

if (!empty($search)) {
    $where_conditions[] = "(name LIKE ? OR sku LIKE ?)";
    $search_param = "%$search%";
    $params[] = $search_param;
    $params[] = $search_param;
    $types .= 'ss';
}

if ($category_filter > 0) {
    $where_conditions[] = "category_id = ?";
    $params[] = $category_filter;
    $types .= 'i';
}

$where_clause = implode(' AND ', $where_conditions);

// Get products
$query = "SELECT p.*, c.name as category_name FROM products p LEFT JOIN categories c ON p.category_id = c.id WHERE $where_clause ORDER BY LENGTH(p.sku) ASC, p.sku ASC, p.name ASC";
$stmt = mysqli_prepare($conn, $query);

if (!empty($params)) {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}

mysqli_stmt_execute($stmt);
$products_result = mysqli_stmt_get_result($stmt);

// Get categories for filter
$categories_result = mysqli_query($conn, "SELECT * FROM categories ORDER BY name");

closeDBConnection($conn);

include '../includes/header.php';
?>

<?php if ($message): ?>
    <div class="alert alert-<?php echo $message_type; ?>"><?php echo $message; ?></div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <h2>Products</h2>
        <button class="btn btn-primary" onclick="openAddProductModal()">Add New Product</button>
    </div>
    
    <div class="search-filter-bar">
        <input type="text" class="search-input" placeholder="Search by name or SKU..." value="<?php echo htmlspecialchars($search); ?>">
        <select id="category-filter">
            <option value="0">All Categories</option>
            <?php while ($cat = mysqli_fetch_assoc($categories_result)): ?>
                <option value="<?php echo $cat['id']; ?>" <?php echo $category_filter == $cat['id'] ? 'selected' : ''; ?>>
                    <?php echo htmlspecialchars($cat['name']); ?>
                </option>
            <?php endwhile; ?>
        </select>
        <button type="button" class="btn btn-primary" onclick="applyFilters()">Apply Filters</button>
        <a href="products.php" class="btn btn-secondary">Reset</a>
    </div>
    
    <div class="table-container">
        <table>
            <thead>
                <tr>
                    <th>SKU</th>
                    <th>Product Name</th>
                    <th>Category</th>
                    <th>Stock</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (mysqli_num_rows($products_result) > 0): ?>
                    <?php while ($product = mysqli_fetch_assoc($products_result)): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($product['sku']); ?></td>
                            <td><?php echo htmlspecialchars($product['name']); ?></td>
                            <td><?php echo htmlspecialchars($product['category_name'] ?? 'N/A'); ?></td>
                            <td>
                                <?php if ($product['stock_quantity'] <= $product['low_stock_threshold']): ?>
                                    <span class="badge badge-danger"><?php echo $product['stock_quantity']; ?></span>
                                <?php else: ?>
                                    <?php echo $product['stock_quantity']; ?>
                                <?php endif; ?>
                            </td>
                            <td>
                                <button class="btn btn-sm btn-primary" onclick="openEditProductModal(<?php echo $product['id']; ?>)">Edit</button>
                                <?php if (isAdmin()): ?>
                                    <a href="?delete=<?php echo $product['id']; ?>" class="btn btn-sm btn-danger" onclick="return confirm('Are you sure you want to delete this product?')">Delete</a>
                                    <a href="?delete_permanent=<?php echo $product['id']; ?>" class="btn btn-sm btn-danger" onclick="return confirm('Permanent delete — this cannot be undone. Are you sure?')">Permanent Delete</a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="5" class="empty-state">No products found</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
function applyFilters() {
    const search = document.querySelector('.search-input').value;
    const category = document.getElementById('category-filter').value;
    const url = new URL(window.location.href);
    
    if (search) url.searchParams.set('search', search);
    else url.searchParams.delete('search');
    
    if (category > 0) url.searchParams.set('category', category);
    else url.searchParams.delete('category');
    
    window.location.href = url.toString();
}

function openAddProductModal() {
    const modal = document.getElementById('productModal');
    const iframe = document.getElementById('productFormIframe');
    modal.style.display = 'flex';
    document.body.style.overflow = 'hidden';
    iframe.src = 'product_form.php?modal=1';
    document.addEventListener('keydown', handleModalEscapeKey);
}

function openEditProductModal(productId) {
    const modal = document.getElementById('productModal');
    const iframe = document.getElementById('productFormIframe');
    modal.style.display = 'flex';
    document.body.style.overflow = 'hidden';
    iframe.src = 'product_form.php?id=' + productId + '&modal=1';
    document.addEventListener('keydown', handleModalEscapeKey);
}

function closeProductModal() {
    const modal = document.getElementById('productModal');
    modal.style.display = 'none';
    document.body.style.overflow = 'auto';
    document.removeEventListener('keydown', handleModalEscapeKey);
    // Reload products after form submission
    setTimeout(() => {
        location.reload();
    }, 500);
}

function handleModalEscapeKey(e) {
    if (e.key === 'Escape') {
        closeProductModal();
    }
}

// Close modal when clicking on backdrop
document.addEventListener('DOMContentLoaded', function() {
    const modal = document.getElementById('productModal');
    const backdrop = document.getElementById('modalBackdrop');
    
    if (backdrop) {
        backdrop.addEventListener('click', function() {
            closeProductModal();
        });
    }
    
    // Prevent closing when clicking inside modal
    const modalContent = document.querySelector('.modal-content');
    if (modalContent) {
        modalContent.addEventListener('click', function(e) {
            e.stopPropagation();
        });
    }
});
</script>

<?php include '../includes/footer.php'; ?>

<!-- Product Modal Popup -->
<div id="productModal" class="product-modal">
    <div id="modalBackdrop" class="modal-backdrop"></div>
    <div class="modal-content product-modal-content">
        <div class="modal-header">
            <h3>Product Form</h3>
        </div>
        <div class="modal-body">
            <iframe id="productFormIframe" class="product-form-iframe" frameborder="0"></iframe>
        </div>
    </div>
</div>

<style>
    .product-modal {
        display: none;
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        align-items: center;
        justify-content: center;
        z-index: 9999;
        flex-direction: column;
        overflow: hidden;
    }

    .modal-backdrop {
        position: absolute;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background: rgba(0, 0, 0, 0.6);
        backdrop-filter: blur(8px);
        -webkit-backdrop-filter: blur(8px);
    }

    .product-modal-content {
        position: relative;
        background: linear-gradient(135deg, rgba(12,30,71,0.95) 0%, rgba(153,27,27,0.95) 100%);
        border-radius: 12px;
        box-shadow: 0 20px 60px rgba(0, 0, 0, 0.4);
        width: 90%;
        max-width: 900px;
        height: 95vh;
        display: flex;
        flex-direction: column;
        border: 1px solid rgba(255, 255, 255, 0.1);
        z-index: 10000;
        overflow: hidden;
    }

    .modal-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 20px;
        border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        background: rgba(0, 0, 0, 0.3);
        flex-shrink: 0;
    }

    .modal-header h3 {
        color: rgba(255, 255, 255, 0.95);
        margin: 0;
        font-size: 18px;
    }

    .modal-close {
        background: none;
        border: none;
        color: rgba(255, 255, 255, 0.7);
        font-size: 24px;
        cursor: pointer;
        padding: 0;
        width: 30px;
        height: 30px;
        display: flex;
        align-items: center;
        justify-content: center;
        transition: color 0.3s ease;
    }

    .modal-close:hover {
        color: rgba(255, 255, 255, 0.95);
    }

    .modal-body {
        padding: 20px;
        overflow: hidden;
        flex: 1;
        display: flex;
    }

    .product-form-iframe {
        width: 100%;
        height: 100%;
        border: none;
        border-radius: 4px;
        background: transparent;
    }

    /* Responsive design */
    @media (max-width: 768px) {
        .product-modal-content {
            width: 95%;
            max-height: 90vh;
        }
    }

    @media (max-width: 480px) {
        .product-modal-content {
            width: 98%;
            max-height: 95vh;
        }

        .modal-header {
            padding: 15px;
        }

        .modal-body {
            padding: 15px;
        }

        .modal-header h3 {
            font-size: 16px;
        }
    }
</style>

