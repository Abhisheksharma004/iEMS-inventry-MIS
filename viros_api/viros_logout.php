<?php
/**
 * iEMS - Logout API Endpoint
 * File: viros_api/viros_logout.php
 * Method: POST or GET
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=UTF-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

// Handle preflight OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// Track logout in database if user session is active
if (!empty($_SESSION['user_id'])) {
    require_once __DIR__ . '/../viros_config/viros_db.php';
    if (isset($conn) && $conn) {
        $updateSql = "UPDATE dbo.ve_users 
                      SET logout_count = ISNULL(logout_count, 0) + 1, 
                          updated_date = GETDATE() 
                      WHERE id = ?";
        sqlsrv_query($conn, $updateSql, [$_SESSION['user_id']]);
    }
}

// Clear all session data
$_SESSION = [];
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}
session_destroy();

// Return response
http_response_code(200);
echo json_encode([
    'status'       => true,
    'message'      => 'Logged out successfully.',
    'redirect_url' => 'index.php'
]);
exit;
?>