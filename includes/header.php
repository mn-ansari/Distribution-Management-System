<?php
/**
 * Header Include
 * Distribution
 */

if (!isLoggedIn()) {
    header('Location: ../index.php');
    exit();
}

$current_page = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo isset($page_title) ? $page_title . ' - ' : ''; ?><?php echo SITE_NAME; ?></title>
    <link rel="icon" type="image/png" href="../assets/images/logo/newnew.png">
    <link rel="stylesheet" href="../assets/css/style.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="../assets/css/modern-dashboard.css?v=<?php echo time(); ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
</head>
<body>
    <div class="wrapper">
        <!-- Sidebar -->
        <aside class="sidebar" id="sidebar">
            <div class="sidebar-header">
                <a href="dashboard.php" style="display: inline-block; line-height: 0;">
                    <img src="../assets/images/logo/newnew.png" alt="HAN Enterprises" class="sidebar-logo" style="cursor: pointer;">
                </a>
            </div>
            
            <nav class="sidebar-nav">
                <ul>
                    <li><a href="dashboard.php" class="<?php echo $current_page === 'dashboard.php' ? 'active' : ''; ?>">
                        <span class="icon">📊</span> <span class="nav-text">Dashboard</span>
                    </a></li>
                    
                    <li><a href="products.php" class="<?php echo $current_page === 'products.php' ? 'active' : ''; ?>">
                        <span class="icon">📦</span> <span class="nav-text">Products</span>
                    </a></li>
                    
                    <li><a href="inventory.php" class="<?php echo $current_page === 'inventory.php' ? 'active' : ''; ?>">
                        <span class="icon">📋</span> <span class="nav-text">Inventory</span>
                    </a></li>
                    
                    <li><a href="batch_management.php" class="<?php echo $current_page === 'batch_management.php' ? 'active' : ''; ?>">
                        <span class="icon">🏷️</span> <span class="nav-text">Batch Tracking</span>
                    </a></li>
                    
                    <li><a href="batch_profit_analysis.php" class="<?php echo $current_page === 'batch_profit_analysis.php' ? 'active' : ''; ?>">
                        <span class="icon">📊</span> <span class="nav-text">Batch Profit</span>
                    </a></li>
                    
                    <li><a href="orders.php" class="<?php echo $current_page === 'orders.php' ? 'active' : ''; ?>">
                        <span class="icon">🛒</span> <span class="nav-text">Orders</span>
                    </a></li>
                    
                    <li><a href="bill_form.php" class="<?php echo $current_page === 'bill_form.php' ? 'active' : ''; ?>">
                        <span class="icon">🧾</span> <span class="nav-text">Create Bill</span>
                    </a></li>
                    
                    <li><a href="loadsheet.php" class="<?php echo $current_page === 'loadsheet.php' ? 'active' : ''; ?>">
                        <span class="icon">📄</span> <span class="nav-text">Load Sheet</span>
                    </a></li>
                    
                    <li><a href="sales.php" class="<?php echo $current_page === 'sales.php' ? 'active' : ''; ?>">
                        <span class="icon">💰</span> <span class="nav-text">Sales</span>
                    </a></li>
                    <li><a href="return_stock.php" class="<?php echo $current_page === 'return_stock.php' ? 'active' : ''; ?>">
                        <span class="icon">🔄</span> <span class="nav-text">Return Stock</span>
                    </a></li>
                    <?php if (isAdmin()): ?>
                    <li><a href="employees.php" class="<?php echo $current_page === 'employees.php' ? 'active' : ''; ?>">
                        <span class="icon">👥</span> <span class="nav-text">Employees</span>
                    </a></li>
                    <?php endif; ?>
                </ul>
            </nav>
        </aside>

        <!-- Main Content -->
        <div class="main-content" id="mainContent">
            <header class="top-bar">
                <div class="top-bar-left">
                    <h1><?php echo isset($page_title) ? $page_title : 'Dashboard'; ?></h1>
                </div>
                <div class="top-bar-right">
                    <div class="search-bar">
                        <input type="text" placeholder="Search or use voice command..." id="globalSearch">
                        <span class="voice-icon">🎤</span>
                    </div>
                    <span class="user-info">
                        <span class="user-avatar"><?php echo strtoupper(substr($_SESSION['username'], 0, 1)); ?></span>
                        <div class="user-details">
                            <strong><?php echo htmlspecialchars($_SESSION['username']); ?></strong>
                            <span class="role-badge"><?php echo ucfirst($_SESSION['role']); ?></span>
                        </div>
                    </span>
                    <a href="../includes/logout.php" class="btn btn-sm btn-danger">Logout</a>
                </div>
            </header>
            
            <div class="content-area">

<script>
// Sidebar hover functionality and scroll wheel support
document.addEventListener('DOMContentLoaded', function() {
    const sidebar = document.getElementById('sidebar');
    const sidebarNav = sidebar.querySelector('.sidebar-nav');
    const mainContent = document.getElementById('mainContent');
    const currentPage = '<?php echo $current_page; ?>';
    
    // Set initial state based on current page
    if (currentPage !== 'dashboard.php') {
        sidebar.classList.add('collapsed');
        mainContent.style.marginLeft = '70px';
    }
    
    // Hover effect for sidebar
    sidebar.addEventListener('mouseenter', function() {
        sidebar.classList.remove('collapsed');
        mainContent.style.marginLeft = '260px';
    });
    
    sidebar.addEventListener('mouseleave', function() {
        if (currentPage !== 'dashboard.php') {
            sidebar.classList.add('collapsed');
            mainContent.style.marginLeft = '70px';
        }
    });
    
    // Prevent page scroll when hovering over sidebar and use wheel to scroll sidebar only
    sidebar.addEventListener('wheel', function(e) {
        e.preventDefault();
        e.stopPropagation();
        
        if (sidebarNav) {
            sidebarNav.scrollTop += e.deltaY;
        }
    }, { passive: false });
    
    // Also add to sidebar-nav for redundancy
    if (sidebarNav) {
        sidebarNav.addEventListener('wheel', function(e) {
            e.stopPropagation();
        }, { passive: true });
    }
});
</script>

