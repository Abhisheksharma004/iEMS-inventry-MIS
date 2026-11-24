<?php
/**
 * iEMS - Logout Controller
 * File: logout.php
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Track logout in MSSQL ve_users table
if (!empty($_SESSION['user_id'])) {
    require_once __DIR__ . '/viros_config/viros_db.php';
    if (isset($conn) && $conn) {
        $updateSql = "UPDATE dbo.ve_users 
                      SET logout_count = ISNULL(logout_count, 0) + 1, 
                          updated_date = GETDATE() 
                      WHERE id = ?";
        sqlsrv_query($conn, $updateSql, [$_SESSION['user_id']]);
    }
}

// Unset all session variables
$_SESSION = [];

// Delete session cookie
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

// Destroy session
session_destroy();

// Redirect to login page
header('Location: index.php?logged_out=1');
exit;
?>