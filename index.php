<?php
/**
 * Login Page
 * Distribution Management System
 */

require_once 'config/config.php';

/* ensure session is started */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/* redirect if already logged in */
if (function_exists('isLoggedIn') && isLoggedIn()) {
    header('Location: pages/dashboard.php');
    exit();
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($username === '' || $password === '') {
        $error = 'Please enter both username and password';
    } else {

        $conn = getDBConnection();

        $sql = "SELECT id, username, password, role, status 
                FROM users 
                WHERE username = ? 
                LIMIT 1";

        $stmt = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param($stmt, "s", $username);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);

        if ($user = mysqli_fetch_assoc($result)) {

            if ($user['status'] !== 'active') {
                $error = 'Account is inactive';
            } else {

                if (password_verify($password, $user['password'])) {

                    session_regenerate_id(true);

                    $_SESSION['user_id']  = $user['id'];
                    $_SESSION['username'] = $user['username'];
                    $_SESSION['role']     = $user['role'];

                    header('Location: pages/dashboard.php');
                    exit();
                } else {
                    $error = 'Invalid username or password';
                }
            }

        } else {
            $error = 'Invalid username or password';
        }

        mysqli_stmt_close($stmt);
        closeDBConnection($conn);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | <?php echo htmlspecialchars(SITE_NAME); ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="login-page">

<div class="login-container">
    <div class="login-box">

        <h1><?php echo htmlspecialchars(SITE_NAME); ?></h1>
        <h2>Login</h2>

        <?php if ($error): ?>
            <div class="alert alert-danger">
                <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <form method="POST" autocomplete="off">
            <div class="form-group">
                <label>Username</label>
                <input type="text" name="username" required>
            </div>

            <div class="form-group">
                <label>Password</label>
                <input type="password" name="password" required>
            </div>

            <button type="submit" class="btn btn-primary btn-block">
                Login
            </button>
        </form>

        <div class="login-info">
            <p><strong>Default Admin</strong></p>
            <p>Username: admin</p>
            <p>Password: admin123</p>
        </div>

    </div>
</div>

</body>
</html>
