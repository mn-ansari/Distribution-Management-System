<?php
/**
 * Employee Form (Add/Edit)
 * Distribution Management System
 */

require_once '../config/config.php';
requireAdmin();

$page_title = 'Add Employee';
$conn = getDBConnection();

// Debug: Check if connection is valid
if (!$conn) {
    die('Database connection failed');
}

$employee = null;
$employee_id = intval($_GET['id'] ?? 0);

// Get employee if editing
if ($employee_id > 0) {
    $page_title = 'Edit Employee';
    $stmt = mysqli_prepare($conn, "SELECT * FROM users WHERE id = ? AND role = 'employee'");
    mysqli_stmt_bind_param($stmt, "i", $employee_id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $employee = mysqli_fetch_assoc($result);
    mysqli_stmt_close($stmt);
    
    if (!$employee) {
        header('Location: employees.php');
        exit();
    }
}

// Handle form submission
$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = sanitizeInput($_POST['username'] ?? '');
    $full_name = sanitizeInput($_POST['full_name'] ?? '');
    $email = sanitizeInput($_POST['email'] ?? '');
    $phone = sanitizeInput($_POST['phone'] ?? '');
    $status = sanitizeInput($_POST['status'] ?? 'active');
    $password = $_POST['password'] ?? '';
    
    if (!empty($username) && !empty($full_name)) {
        $stmt = null;
        if ($employee_id > 0) {
            // Update
            if (!empty($password)) {
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                $stmt = mysqli_prepare($conn, "UPDATE users SET username = ?, full_name = ?, email = ?, phone = ?, status = ?, password = ? WHERE id = ?");
                mysqli_stmt_bind_param($stmt, "ssssssi", $username, $full_name, $email, $phone, $status, $hashed_password, $employee_id);
            } else {
                $stmt = mysqli_prepare($conn, "UPDATE users SET username = ?, full_name = ?, email = ?, phone = ?, status = ? WHERE id = ?");
                mysqli_stmt_bind_param($stmt, "sssssi", $username, $full_name, $email, $phone, $status, $employee_id);
            }
        } else {
            // Insert new employee
            if (empty($password)) {
                $message = 'Password is required for new employees';
                $message_type = 'danger';
            } else {
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                $role = 'employee';
                $stmt = mysqli_prepare($conn, "INSERT INTO users (username, password, full_name, email, phone, role, status) VALUES (?, ?, ?, ?, ?, ?, ?)");
                if (!$stmt) {
                    $message = 'Database error: ' . mysqli_error($conn);
                    $message_type = 'danger';
                } else {
                    mysqli_stmt_bind_param($stmt, "sssssss", $username, $hashed_password, $full_name, $email, $phone, $role, $status);
                }
            }
        }
        
        if ($stmt && $message === '') {
            try {
                if (mysqli_stmt_execute($stmt)) {
                    $message = 'Employee saved successfully!';
                    $message_type = 'success';
                    header('Location: employees.php');
                    exit();
                } else {
                    $error = mysqli_stmt_error($stmt);
                    if (strpos($error, 'Duplicate entry') !== false) {
                        $message = 'ERROR: This username already exists. Please choose a different username.';
                    } else {
                        $message = 'ERROR: ' . $error;
                    }
                    $message_type = 'danger';
                }
            } catch (Exception $e) {
                if (strpos($e->getMessage(), 'Duplicate entry') !== false) {
                    $message = 'ERROR: This username already exists. Please choose a different username.';
                } else {
                    $message = 'ERROR: ' . $e->getMessage();
                }
                $message_type = 'danger';
            }
            mysqli_stmt_close($stmt);
        }
    } else {
        $message = 'Please fill all required fields';
        $message_type = 'danger';
    }
}

include '../includes/header.php';
?>

<?php if ($message): ?>
    <div class="alert alert-<?php echo $message_type; ?>"><?php echo $message; ?></div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <h2><?php echo $employee_id > 0 ? 'Edit Employee' : 'Add New Employee'; ?></h2>
        <a href="employees.php" class="btn btn-secondary">Back to Employees</a>
    </div>
    
    <form method="POST" action="">
        <div class="form-row">
            <div class="form-group">
                <label for="username">Username *</label>
                <input type="text" id="username" name="username" value="<?php echo htmlspecialchars($employee['username'] ?? ''); ?>" required>
            </div>
            
            <div class="form-group">
                <label for="full_name">Full Name *</label>
                <input type="text" id="full_name" name="full_name" value="<?php echo htmlspecialchars($employee['full_name'] ?? ''); ?>" required>
            </div>
        </div>
        
        <div class="form-row">
            <div class="form-group">
                <label for="email">Email</label>
                <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($employee['email'] ?? ''); ?>">
            </div>
            
            <div class="form-group">
                <label for="phone">Phone</label>
                <input type="text" id="phone" name="phone" value="<?php echo htmlspecialchars($employee['phone'] ?? ''); ?>">
            </div>
        </div>
        
        <div class="form-row">
            <div class="form-group">
                <label for="password">Password <?php echo $employee_id > 0 ? '(leave blank to keep current)' : '*'; ?></label>
                <input type="password" id="password" name="password" <?php echo $employee_id > 0 ? '' : 'required'; ?>>
            </div>
            
            <div class="form-group">
                <label for="status">Status *</label>
                <select id="status" name="status" required>
                    <option value="active" <?php echo ($employee['status'] ?? 'active') === 'active' ? 'selected' : ''; ?>>Active</option>
                    <option value="inactive" <?php echo ($employee['status'] ?? '') === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                </select>
            </div>
        </div>
        
        <div class="form-group">
            <button type="submit" class="btn btn-primary"><?php echo $employee_id > 0 ? 'Update Employee' : 'Add Employee'; ?></button>
            <a href="employees.php" class="btn btn-secondary">Cancel</a>
        </div>
    </form>
</div>

<?php closeDBConnection($conn); ?>
<?php include '../includes/footer.php'; ?>

