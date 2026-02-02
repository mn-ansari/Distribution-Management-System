<?php
/**
 * Sales Management Page
 * Distribution Management System
 */

require_once '../config/config.php';
requireLogin();

$page_title = 'Sales';
$conn = getDBConnection();

// Get filters
$date_from = sanitizeInput($_GET['date_from'] ?? date('Y-m-d', strtotime('-7 days')));
$date_to = sanitizeInput($_GET['date_to'] ?? getCurrentDate());
$product_filter = intval($_GET['product'] ?? 0);
$employee_filter = intval($_GET['employee'] ?? 0);

$where_conditions = ["sale_date BETWEEN ? AND ?"];
$params = [$date_from, $date_to];
$types = 'ss';

if ($product_filter > 0) {
    $where_conditions[] = "s.product_id = ?";
    $params[] = $product_filter;
    $types .= 'i';
}

if ($employee_filter > 0) {
    $where_conditions[] = "s.sold_by = ?";
    $params[] = $employee_filter;
    $types .= 'i';
}

$where_clause = implode(' AND ', $where_conditions);

// Get sales
$query = "SELECT s.*, p.name as product_name, p.sku, u.full_name as sold_by_name, o.order_number 
          FROM sales s 
          LEFT JOIN products p ON s.product_id = p.id 
          LEFT JOIN users u ON s.sold_by = u.id 
          LEFT JOIN orders o ON s.order_id = o.id 
          WHERE $where_clause 
          ORDER BY s.sale_date DESC, s.created_at DESC";
$stmt = mysqli_prepare($conn, $query);
mysqli_stmt_bind_param($stmt, $types, ...$params);
mysqli_stmt_execute($stmt);
$sales_result = mysqli_stmt_get_result($stmt);

// Get summary statistics
$summary_query = "SELECT 
                    COUNT(DISTINCT s.order_id) as total_orders,
                    COUNT(*) as total_items,
                    SUM(s.quantity) as total_quantity,
                    SUM(s.total_amount) as total_amount
                  FROM sales s 
                  WHERE $where_clause";
$summary_stmt = mysqli_prepare($conn, $summary_query);
mysqli_stmt_bind_param($summary_stmt, $types, ...$params);
mysqli_stmt_execute($summary_stmt);
$summary_result = mysqli_stmt_get_result($summary_stmt);
$summary = mysqli_fetch_assoc($summary_result);
mysqli_stmt_close($summary_stmt);

// Get products for filter
$products_result = mysqli_query($conn, "SELECT id, name, sku FROM products WHERE status = 'active' ORDER BY name");

// Get employees for filter
$employees_result = mysqli_query($conn, "SELECT id, full_name FROM users WHERE role = 'employee' AND status = 'active' ORDER BY full_name");

// Get daily sales for chart
$daily_sales = [];
$chart_query = "SELECT sale_date, SUM(total_amount) as daily_total FROM sales WHERE sale_date BETWEEN ? AND ? GROUP BY sale_date ORDER BY sale_date";
$chart_stmt = mysqli_prepare($conn, $chart_query);
mysqli_stmt_bind_param($chart_stmt, "ss", $date_from, $date_to);
mysqli_stmt_execute($chart_stmt);
$chart_result = mysqli_stmt_get_result($chart_stmt);
while ($row = mysqli_fetch_assoc($chart_result)) {
    $daily_sales[] = [
        'date' => date('d M', strtotime($row['sale_date'])),
        'amount' => floatval($row['daily_total'])
    ];
}
mysqli_stmt_close($chart_stmt);

closeDBConnection($conn);

include '../includes/header.php';
?>

<div class="stats-grid">
    <div class="stat-card primary">
        <h3>Total Orders</h3>
        <div class="value"><?php echo $summary['total_orders']; ?></div>
    </div>
    
    <div class="stat-card success">
        <h3>Total Items Sold</h3>
        <div class="value"><?php echo $summary['total_items']; ?></div>
    </div>
    
    <div class="stat-card warning">
        <h3>Total Quantity</h3>
        <div class="value"><?php echo $summary['total_quantity']; ?></div>
    </div>
    
    <div class="stat-card danger">
        <h3>Total Sales Amount</h3>
        <div class="value"><?php echo formatCurrency($summary['total_amount']); ?></div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h2>Sales Records</h2>
    </div>
    
    <div class="search-filter-bar">
        <input type="date" id="date-from" value="<?php echo htmlspecialchars($date_from); ?>">
        <input type="date" id="date-to" value="<?php echo htmlspecialchars($date_to); ?>">
        <select id="product-filter">
            <option value="0">All Products</option>
            <?php while ($product = mysqli_fetch_assoc($products_result)): ?>
                <option value="<?php echo $product['id']; ?>" <?php echo $product_filter == $product['id'] ? 'selected' : ''; ?>>
                    <?php echo htmlspecialchars($product['name']); ?>
                </option>
            <?php endwhile; ?>
        </select>
        <select id="employee-filter">
            <option value="0">All Employees</option>
            <?php 
            mysqli_data_seek($employees_result, 0);
            while ($emp = mysqli_fetch_assoc($employees_result)): 
            ?>
                <option value="<?php echo $emp['id']; ?>" <?php echo $employee_filter == $emp['id'] ? 'selected' : ''; ?>>
                    <?php echo htmlspecialchars($emp['full_name']); ?>
                </option>
            <?php endwhile; ?>
        </select>
        <button type="button" class="btn btn-primary" onclick="applyFilters()">Apply Filters</button>
        <a href="sales.php" class="btn btn-secondary">Reset</a>
    </div>
    
    <div class="table-container">
        <table>
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Order #</th>
                    <th>Product</th>
                    <th>SKU</th>
                    <th>Quantity</th>
                    <th>Unit Price</th>
                    <th>Total Amount</th>
                    <th>Sold By</th>
                </tr>
            </thead>
            <tbody>
                <?php if (mysqli_num_rows($sales_result) > 0): ?>
                    <?php while ($sale = mysqli_fetch_assoc($sales_result)): ?>
                        <tr>
                            <td><?php echo formatDate($sale['sale_date']); ?></td>
                            <td><?php echo htmlspecialchars($sale['order_number']); ?></td>
                            <td><?php echo htmlspecialchars($sale['product_name']); ?></td>
                            <td><?php echo htmlspecialchars($sale['sku']); ?></td>
                            <td><?php echo $sale['quantity']; ?></td>
                            <td><?php echo formatCurrency($sale['unit_price']); ?></td>
                            <td><strong><?php echo formatCurrency($sale['total_amount']); ?></strong></td>
                            <td><?php echo htmlspecialchars($sale['sold_by_name'] ?? '-'); ?></td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="8" class="empty-state">No sales records found</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if (count($daily_sales) > 0): ?>
<div class="card">
    <div class="card-header">
        <h2>Sales Trend</h2>
    </div>
    <div class="chart-container">
        <canvas id="salesChart"></canvas>
    </div>
</div>
<?php endif; ?>

<script>
function applyFilters() {
    const dateFrom = document.getElementById('date-from').value;
    const dateTo = document.getElementById('date-to').value;
    const product = document.getElementById('product-filter').value;
    const employee = document.getElementById('employee-filter').value;
    const url = new URL(window.location.href);
    
    url.searchParams.set('date_from', dateFrom);
    url.searchParams.set('date_to', dateTo);
    if (product > 0) url.searchParams.set('product', product);
    else url.searchParams.delete('product');
    if (employee > 0) url.searchParams.set('employee', employee);
    else url.searchParams.delete('employee');
    
    window.location.href = url.toString();
}

<?php if (count($daily_sales) > 0): ?>
const salesData = <?php echo json_encode($daily_sales); ?>;
const ctx = document.getElementById('salesChart');
if (ctx) {
    new Chart(ctx, {
        type: 'bar',
        data: {
            labels: salesData.map(d => d.date),
            datasets: [{
                label: 'Sales (Rs)',
                data: salesData.map(d => d.amount),
                backgroundColor: '#2563eb',
                borderColor: '#1d4ed8',
                borderWidth: 1
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        callback: function(value) {
                            return 'Rs ' + value.toLocaleString();
                        }
                    }
                }
            }
        }
    });
}
<?php endif; ?>
</script>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<?php include '../includes/footer.php'; ?>

