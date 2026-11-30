<?php
// Start session for login state or notifications
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// 1. Handle Logout Request if redirected here with action=logout
if (isset($_GET['action']) && $_GET['action'] === 'logout') {
    if (!empty($_SESSION['user_id'])) {
        require_once 'viros_config/viros_db.php';
        if (isset($conn) && $conn) {
            sqlsrv_query($conn, "UPDATE dbo.ve_users SET logout_count = ISNULL(logout_count, 0) + 1, updated_date = GETDATE() WHERE id = ?", [$_SESSION['user_id']]);
        }
    }
    $_SESSION = [];
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params["path"], $params["domain"],
            $params["secure"], $params["httponly"]
        );
    }
    session_destroy();
    header('Location: index.php?logged_out=1');
    exit;
}

// 2. If user is already logged in, redirect straight to dashboard
if (!empty($_SESSION['user_id']) || !empty($_SESSION['user'])) {
    header('Location: dashboard.php');
    exit;
}

// Include database connection
require_once 'viros_config/viros_db.php';

$error = '';
$success = (isset($_GET['logged_out']) && $_GET['logged_out'] == '1') ? 'You have been successfully logged out.' : '';

// Handle traditional form submission (fallback)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $login_input = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');
    $remember = isset($_POST['remember']);

    if (empty($login_input) || empty($password)) {
        $error = 'Please enter both username/email and password.';
    } else {
        // Query user from ve_users table
        $sql = "SELECT * FROM dbo.ve_users WHERE username = ? OR email = ?";
        $params = [$login_input, $login_input];
        $stmt = sqlsrv_query($conn, $sql, $params);

        if ($stmt && ($user = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC))) {
            // Check password (supports hashed password or plain text fallback)
            $password_valid = password_verify($password, $user['password']) || 
                              password_verify($password, $user['confirm_password'] ?? '') || 
                              ($password === $user['password']) || 
                              ($password === ($user['confirm_password'] ?? ''));

            if ($password_valid) {
                // Update login count and last login timestamp
                $updateSql = "UPDATE dbo.ve_users SET login_count = ISNULL(login_count, 0) + 1, last_login = GETDATE(), updated_date = GETDATE() WHERE id = ?";
                sqlsrv_query($conn, $updateSql, [$user['id']]);

                // Store session details
                $_SESSION['user_id']    = $user['id'];
                $_SESSION['user']       = $user['username'];
                $_SESSION['user_name']  = $user['name'];
                $_SESSION['user_email'] = $user['email'];
                $_SESSION['user_role']  = $user['role'];

                header('Location: dashboard.php');
                exit;
            } else {
                $error = 'Incorrect password. Please try again.';
            }
        } else {
            $error = 'No user account found with that username or email.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>iEMS &mdash; Sign In</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="viros_css/viros_style.css">
    <link rel="stylesheet" href="viros_css/viros_toast.css">
</head>
<body>

    <div class="login-wrapper">
        <div class="login-card">
            <!-- Brand / Logo -->
            <div class="card-brand">
                <img src="viros_images/viros_logo.png" alt="Integral EMS Logo" class="brand-logo-img">
            </div>

            <div class="card-header">
                <h1 class="card-title">Sign In</h1>
                <p class="card-subtitle">Inventory &amp; M.I.S Portal</p>
            </div>

            <form action="index.php" method="POST" autocomplete="on" id="loginForm">
                <div class="form-group">
                    <label for="username">Email or Username</label>
                    <div class="input-container">
                        <span class="input-icon left-icon">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path>
                                <polyline points="22,6 12,13 2,6"></polyline>
                            </svg>
                        </span>
                        <input 
                            type="text" 
                            id="username" 
                            name="username" 
                            placeholder="Enter email or username" 
                            required 
                            autofocus
                            value="<?= isset($_POST['username']) ? htmlspecialchars($_POST['username']) : '' ?>"
                        >
                    </div>
                </div>

                <div class="form-group">
                    <label for="password">Password</label>
                    <div class="input-container">
                        <span class="input-icon left-icon">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
                                <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                            </svg>
                        </span>
                        <input 
                            type="password" 
                            id="password" 
                            name="password" 
                            placeholder="Enter password" 
                            required
                        >
                        <button type="button" class="toggle-password" id="togglePassword" aria-label="Toggle password visibility">
                            <svg id="eyeIcon" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                <circle cx="12" cy="12" r="3"></circle>
                            </svg>
                        </button>
                    </div>
                </div>

                <div class="form-options">
                    <label class="remember-label">
                        <input type="checkbox" name="remember" id="remember">
                        <span>Remember me</span>
                    </label>
                    <!-- <a href="#forgot" class="forgot-link">Forgot?</a> -->
                </div>

                <button type="submit" class="btn-login">Log In</button>

                <div class="secure-badge">
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>
                    </svg>
                    <span>Secure Login</span>
                </div>
            </form>
        </div>

        <footer class="page-footer">
            &copy; <?= date('Y') ?> <a href="https://virosentrepreneurs.com" target="_blank" rel="noopener noreferrer" style="color:inherit;text-decoration:none;"><strong><em>Viros Entrepreneurs IT Solutions Pvt. Ltd.</em></strong></a> All rights reserved.
        </footer>
    </div>

    <!-- Global Toast System -->
    <script src="viros_js/viros_toast.js?v=<?= filemtime(__DIR__ . '/viros_js/viros_toast.js') ?>"></script>
    <script src="viros_js/viros_script.js?v=<?= filemtime(__DIR__ . '/viros_js/viros_script.js') ?>"></script>

    <?php if (!empty($error)): ?>
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                showToast(<?= json_encode($error) ?>, 'error');
            });
        </script>
    <?php endif; ?>

    <?php if (!empty($success)): ?>
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                showToast(<?= json_encode($success) ?>, 'success');
            });
        </script>
    <?php endif; ?>
</body>
</html>
