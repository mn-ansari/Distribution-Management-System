<?php
/**
 * Dashboard Page
 * HAN Enterprises
 */

require_once '../config/config.php';
requireLogin();

$page_title = 'Dashboard';
$conn = getDBConnection();
require_once __DIR__ . '/../includes/loadsheet_manager_functions.php';

// Get Statistics
$stats = [];

// Total Products
$result = mysqli_query($conn, "SELECT COUNT(*) as count FROM products WHERE status = 'active'");
$stats['products'] = mysqli_fetch_assoc($result)['count'];

// Total Employees
$result = mysqli_query($conn, "SELECT COUNT(*) as count FROM users WHERE role = 'employee' AND status = 'active'");
$stats['employees'] = mysqli_fetch_assoc($result)['count'];

// Today's Sales (sum of confirmed orders for today)
$today = getCurrentDate();
$sales_q = "SELECT COALESCE(SUM(total_amount),0) as total FROM orders WHERE (confirmed = TRUE OR confirmed = 1) AND DATE(confirmed_at) = ?";
$stmt = mysqli_prepare($conn, $sales_q);
mysqli_stmt_bind_param($stmt, "s", $today);
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);
$row = mysqli_fetch_assoc($res);
$stats['today_sales'] = floatval($row['total'] ?? 0);
mysqli_stmt_close($stmt);

// Pending Orders: use helper to count pending bills that are not yet in a load sheet
$pending_bills = getPendingBillsForLoadSheet($conn, $today);
$stats['pending_orders'] = count($pending_bills);

// Low Stock Products
$result = mysqli_query($conn, "SELECT COUNT(*) as count FROM products WHERE stock_quantity <= low_stock_threshold AND status = 'active'");
$stats['low_stock'] = mysqli_fetch_assoc($result)['count'];

// Get Low Stock Products
$low_stock_products = [];
$result = mysqli_query($conn, "SELECT id, name, sku, stock_quantity, low_stock_threshold FROM products WHERE stock_quantity <= low_stock_threshold AND status = 'active' ORDER BY stock_quantity ASC LIMIT 10");
while ($row = mysqli_fetch_assoc($result)) {
    $low_stock_products[] = $row;
}

// Get Recent Orders
$recent_orders = [];
$result = mysqli_query($conn, "SELECT o.*, u.full_name as created_by_name FROM orders o LEFT JOIN users u ON o.created_by = u.id ORDER BY o.created_at DESC LIMIT 5");
while ($row = mysqli_fetch_assoc($result)) {
    $recent_orders[] = $row;
}

// Get Sales Data for Chart (Last 7 days) using confirmed orders
$start_date = $_GET['start_date'] ?? date('Y-m-d', strtotime('-7 days'));
$end_date = $_GET['end_date'] ?? date('Y-m-d');

$sales_data = [];
$current = strtotime($start_date);
$end = strtotime($end_date);

while ($current <= $end) {
    $date = date('Y-m-d', $current);
    $q = "SELECT COALESCE(SUM(total_amount), 0) as total FROM orders WHERE (confirmed = TRUE OR confirmed = 1) AND DATE(confirmed_at) = ?";
    $s = mysqli_prepare($conn, $q);
    mysqli_stmt_bind_param($s, "s", $date);
    mysqli_stmt_execute($s);
    $r = mysqli_stmt_get_result($s);
    $row = mysqli_fetch_assoc($r);
    $sales_data[] = [
        'date' => date('d M', strtotime($date)),
        'amount' => floatval($row['total'])
    ];
    mysqli_stmt_close($s);
    $current = strtotime('+1 day', $current);
}

closeDBConnection($conn);

include '../includes/header.php';
?>

<!-- Hero Chart Section -->
<div class="hero-chart glass-card">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 15px;">
        <h2 style="margin: 0;">📈 Real-time Sales Analytics</h2>
        <div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
            <div>
                <label for="start-date" style="color: rgba(255,255,255,0.8); font-size: 14px; display: block; margin-bottom: 5px;">From Date</label>
                <input type="date" id="start-date" value="<?php echo htmlspecialchars($start_date); ?>" style="padding: 8px 12px; background: rgba(0,0,0,0.3); border: 1px solid rgba(255,255,255,0.2); border-radius: 6px; color: rgba(255,255,255,0.95); font-size: 14px;">
            </div>
            <div>
                <label for="end-date" style="color: rgba(255,255,255,0.8); font-size: 14px; display: block; margin-bottom: 5px;">To Date</label>
                <input type="date" id="end-date" value="<?php echo htmlspecialchars($end_date); ?>" style="padding: 8px 12px; background: rgba(0,0,0,0.3); border: 1px solid rgba(255,255,255,0.2); border-radius: 6px; color: rgba(255,255,255,0.95); font-size: 14px;">
            </div>
            <button onclick="filterChartData()" style="padding: 8px 16px; background: linear-gradient(135deg, #1e3a8a 0%, #7f1d1d 100%); color: rgba(255,255,255,0.95); border: none; border-radius: 6px; cursor: pointer; font-weight: 600; margin-top: 22px;">Filter</button>
            <button onclick="resetChartData()" style="padding: 8px 16px; background: rgba(255,255,255,0.1); color: rgba(255,255,255,0.9); border: 1px solid rgba(255,255,255,0.2); border-radius: 6px; cursor: pointer; font-weight: 600; margin-top: 22px;">Reset</button>
        </div>
    </div>
    <div class="chart-container">
        <canvas id="salesChart"></canvas>
    </div>
</div>

<!-- Stats Grid with Glassmorphism -->
<div class="stats-grid">
    <div class="stat-card primary glass-card">
        <h3>Total Products</h3>
        <div class="value"><?php echo $stats['products']; ?></div>
        <div class="change">Active products in inventory</div>
    </div>
    
    <div class="stat-card success glass-card">
        <h3>Total Employees</h3>
        <div class="value"><?php echo $stats['employees']; ?></div>
        <div class="change">Active delivery staff</div>
    </div>
    
    <div class="stat-card warning glass-card">
        <h3>Today's Sales</h3>
        <div class="value"><?php echo formatCurrency($stats['today_sales']); ?></div>
        <div class="change">Total sales today</div>
    </div>
    
    <div class="stat-card danger glass-card">
        <h3>Pending Orders</h3>
        <div class="value"><?php echo $stats['pending_orders']; ?></div>
        <div class="change">Orders awaiting delivery</div>
    </div>
</div>

<!-- Activity Grid -->
<div class="activity-grid">
    <!-- Recent Voice-Assisted Transactions -->
    <div class="activity-card glass-card">
        <h3>🎤 Recent Voice Transactions</h3>
        <?php
        // Get last 5 orders as voice transactions
        $voice_orders = array_slice($recent_orders, 0, 5);
        if (count($voice_orders) > 0):
            foreach ($voice_orders as $order):
        ?>
            <div class="activity-item">
                <div>
                    <strong><?php echo htmlspecialchars($order['customer_name']); ?></strong>
                    <div style="font-size: 12px; color: rgba(255, 255, 255, 0.7);">
                        <?php echo htmlspecialchars($order['order_number']); ?> • <?php echo formatCurrency($order['total_amount']); ?>
                    </div>
                </div>
                <span class="success-badge">Success</span>
            </div>
        <?php
            endforeach;
        else:
        ?>
            <p style="text-align: center; color: rgba(255, 255, 255, 0.7); padding: 20px;">No recent transactions</p>
        <?php endif; ?>
    </div>

    <!-- Low Stock Alerts -->
    <div class="activity-card glass-card">
        <h3>⚠️ Low Stock Alerts</h3>
        <?php if (count($low_stock_products) > 0): ?>
            <?php foreach (array_slice($low_stock_products, 0, 5) as $product): ?>
                <div class="activity-item">
                    <div>
                        <strong><?php echo htmlspecialchars($product['name']); ?></strong>
                        <div style="font-size: 12px; color: rgba(255, 255, 255, 0.7);">
                            Stock: <?php echo $product['stock_quantity']; ?> / <?php echo $product['low_stock_threshold']; ?>
                        </div>
                    </div>
                    <span class="badge badge-danger">Low</span>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <p style="text-align: center; color: rgba(255, 255, 255, 0.7); padding: 20px;">✅ All stock levels good</p>
        <?php endif; ?>
    </div>
</div>

<!-- Detailed Tables -->
<div class="row" style="display: grid; grid-template-columns: 1fr; gap: 20px;">    
    <div class="glass-card" style="padding: 24px;">
        <div class="card-header" style="margin-bottom: 20px;">
            <h2 style="font-size: 18px; font-weight: 700; color: rgba(255, 255, 255, 0.95); margin: 0;">📋 Recent Orders</h2>
        </div>
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>Order #</th>
                        <th>Customer</th>
                        <th>Amount</th>
                        <th>Status</th>
                        <th>Date</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($recent_orders) > 0): ?>
                        <?php foreach ($recent_orders as $order): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($order['order_number']); ?></td>
                                <td><?php echo htmlspecialchars($order['customer_name']); ?></td>
                                <td><?php echo formatCurrency($order['total_amount']); ?></td>
                                <td>
                                    <?php
                                    $status_class = $order['status'] === 'delivered' ? 'success' : ($order['status'] === 'cancelled' ? 'danger' : 'warning');
                                    ?>
                                    <span class="badge badge-<?php echo $status_class; ?>"><?php echo ucfirst($order['status']); ?></span>
                                </td>
                                <td><?php echo formatDate($order['created_at']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="5" class="empty-state">No recent orders</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php
$extra_js = '<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>' . "\n" .
    '<script>' . "\n" .
    'let chartInstance = null;' . "\n" .
    'document.addEventListener("DOMContentLoaded", function(){' . "\n" .
    '  const salesData = ' . json_encode($sales_data) . ';' . "\n" .
    '  initializeChart(salesData);' . "\n" .
    '});' . "\n" .
    'function initializeChart(salesData) {' . "\n" .
    '  const ctx = document.getElementById("salesChart");' . "\n" .
    '  if (ctx && typeof Chart !== "undefined") {' . "\n" .
    '    if (chartInstance) chartInstance.destroy();' . "\n" .
    '    chartInstance = new Chart(ctx, {' . "\n" .
    '      type: "line",' . "\n" .
    '      data: {' . "\n" .
    '        labels: salesData.map(d => d.date),' . "\n" .
    '        datasets: [{' . "\n" .
    '          label: "Sales (Rs)",' . "\n" .
    '          data: salesData.map(d => d.amount),' . "\n" .
    '          borderColor: "#3b82f6",' . "\n" .
    '          backgroundColor: "rgba(59, 130, 246, 0.1)",' . "\n" .
    '          tension: 0.4,' . "\n" .
    '          fill: true,' . "\n" .
    '          borderWidth: 3,' . "\n" .
    '          pointRadius: 5,' . "\n" .
    '          pointHoverRadius: 7,' . "\n" .
    '          pointBackgroundColor: "#3b82f6",' . "\n" .
    '          pointBorderColor: "#fff",' . "\n" .
    '          pointBorderWidth: 2' . "\n" .
    '        }]' . "\n" .
    '      },' . "\n" .
    '      options: {' . "\n" .
    '        responsive: true,' . "\n" .
    '        maintainAspectRatio: true,' . "\n" .
    '        plugins: {' . "\n" .
    '          legend: { display: false },' . "\n" .
    '          tooltip: {' . "\n" .
    '            backgroundColor: "rgba(255, 255, 255, 0.95)",' . "\n" .
    '            titleColor: "#1e293b",' . "\n" .
    '            bodyColor: "#64748b",' . "\n" .
    '            borderColor: "#e2e8f0",' . "\n" .
    '            borderWidth: 1,' . "\n" .
    '            padding: 12,' . "\n" .
    '            displayColors: false' . "\n" .
    '          }' . "\n" .
    '        },' . "\n" .
    '        scales: {' . "\n" .
    '          y: {' . "\n" .
    '            beginAtZero: true,' . "\n" .
    '            grid: { color: "rgba(0, 0, 0, 0.05)" },' . "\n" .
    '            ticks: { callback: function(value) { return "Rs " + value.toLocaleString(); } }' . "\n" .
    '          },' . "\n" .
    '          x: { grid: { display: false } }' . "\n" .
    '        }' . "\n" .
    '      }' . "\n" .
    '    });' . "\n" .
    '  }' . "\n" .
    '}' . "\n" .
    'function filterChartData() {' . "\n" .
    '  const startDate = document.getElementById("start-date").value;' . "\n" .
    '  const endDate = document.getElementById("end-date").value;' . "\n" .
    '  if (!startDate || !endDate) {' . "\n" .
    '    alert("Please select both dates");' . "\n" .
    '    return;' . "\n" .
    '  }' . "\n" .
    '  if (new Date(startDate) > new Date(endDate)) {' . "\n" .
    '    alert("Start date must be before end date");' . "\n" .
    '    return;' . "\n" .
    '  }' . "\n" .
    '  window.location.href = "?start_date=" + startDate + "&end_date=" + endDate;' . "\n" .
    '}' . "\n" .
    'function resetChartData() {' . "\n" .
    '  window.location.href = "dashboard.php";' . "\n" .
    '}' . "\n" .
    '</script>';

include '../includes/footer.php';
?>

