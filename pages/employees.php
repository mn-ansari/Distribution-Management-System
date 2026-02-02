<?php
/**
 * Employees Management Page
 * Distribution Management System
 */

require_once '../config/config.php';
requireAdmin();

$page_title = 'Employees';
$conn = getDBConnection();

$message = '';
$message_type = '';

// Handle delete
if (isset($_GET['delete'])) {
    $id = intval($_GET['delete']);
    if ($id != $_SESSION['user_id']) {
        $stmt = mysqli_prepare($conn, "UPDATE users SET status = 'inactive' WHERE id = ?");
        mysqli_stmt_bind_param($stmt, "i", $id);
        if (mysqli_stmt_execute($stmt)) {
            $message = 'Employee deleted successfully';
            $message_type = 'success';
        } else {
            $message = 'Error deleting employee';
            $message_type = 'danger';
        }
        mysqli_stmt_close($stmt);
    } else {
        $message = 'Cannot delete your own account';
        $message_type = 'danger';
    }
}

// Get employees
$search = sanitizeInput($_GET['search'] ?? '');
$status_filter = sanitizeInput($_GET['status'] ?? '');

$where_conditions = ["role = 'employee'"];
$params = [];
$types = '';

if (!empty($search)) {
    $where_conditions[] = "(username LIKE ? OR full_name LIKE ? OR email LIKE ?)";
    $search_param = "%$search%";
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
    $types .= 'sss';
}

if (!empty($status_filter)) {
    $where_conditions[] = "status = ?";
    $params[] = $status_filter;
    $types .= 's';
}

$where_clause = implode(' AND ', $where_conditions);

$query = "SELECT * FROM users WHERE $where_clause ORDER BY created_at DESC";
$stmt = mysqli_prepare($conn, $query);

if (!empty($params)) {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}

mysqli_stmt_execute($stmt);
$employees_result = mysqli_stmt_get_result($stmt);

closeDBConnection($conn);

include '../includes/header.php';
?>

<?php if ($message): ?>
    <div class="alert alert-<?php echo $message_type; ?>"><?php echo $message; ?></div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <h2>Employees</h2>
        <a href="employee_form.php" class="btn btn-primary">Add New Employee</a>
    </div>
    
    <div class="search-filter-bar">
        <input type="text" class="search-input" placeholder="Search employees..." value="<?php echo htmlspecialchars($search); ?>">
        <select id="status-filter">
            <option value="">All Status</option>
            <option value="active" <?php echo $status_filter === 'active' ? 'selected' : ''; ?>>Active</option>
            <option value="inactive" <?php echo $status_filter === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
        </select>
        <button type="button" class="btn btn-primary" onclick="applyFilters()">Apply Filters</button>
        <a href="employees.php" class="btn btn-secondary">Reset</a>
    </div>
    
    <div class="table-container">
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Username</th>
                    <th>Full Name</th>
                    <th>Email</th>
                    <th>Phone</th>
                    <th>Status</th>
                    <th>Created</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (mysqli_num_rows($employees_result) > 0): ?>
                    <?php while ($employee = mysqli_fetch_assoc($employees_result)): ?>
                        <tr>
                            <td><?php echo $employee['id']; ?></td>
                            <td><?php echo htmlspecialchars($employee['username']); ?></td>
                            <td><?php echo htmlspecialchars($employee['full_name']); ?></td>
                            <td><?php echo htmlspecialchars($employee['email'] ?? '-'); ?></td>
                            <td><?php echo htmlspecialchars($employee['phone'] ?? '-'); ?></td>
                            <td>
                                <span class="badge badge-<?php echo $employee['status'] === 'active' ? 'success' : 'danger'; ?>">
                                    <?php echo ucfirst($employee['status']); ?>
                                </span>
                            </td>
                            <td><?php echo formatDate($employee['created_at']); ?></td>
                            <td>
                                <a href="employee_form.php?id=<?php echo $employee['id']; ?>" class="btn btn-sm btn-primary">Edit</a>
                                <?php if ($employee['id'] != $_SESSION['user_id']): ?>
                                    <a href="?delete=<?php echo $employee['id']; ?>" class="btn btn-sm btn-danger" onclick="return confirm('Are you sure you want to delete this employee?')">Delete</a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="8" class="empty-state">No employees found</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
function applyFilters() {
    const search = document.querySelector('.search-input').value;
    const status = document.getElementById('status-filter').value;
    const url = new URL(window.location.href);
    
    if (search) url.searchParams.set('search', search);
    else url.searchParams.delete('search');
    
    if (status) url.searchParams.set('status', status);
    else url.searchParams.delete('status');
    
    window.location.href = url.toString();
}
</script>

<?php include '../includes/footer.php'; ?>

