<?php
/**
 * iEMS - Login API Endpoint
 * File: viros_api/viros_login.php
 * Method: POST
 * Accepts: JSON or Form-data
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=UTF-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

// Handle preflight OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// Ensure POST request method
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'status'  => false,
        'message' => 'Method Not Allowed. Please use POST.'
    ]);
    exit;
}

// Include database connection
require_once __DIR__ . '/../viros_config/viros_db.php';

// Parse input (supports both JSON payload and form-data $_POST)
$inputJSON = file_get_contents('php://input');
$data = json_decode($inputJSON, true);

$username = trim($data['username'] ?? $_POST['username'] ?? '');
$password = trim($data['password'] ?? $_POST['password'] ?? '');
$remember = !empty($data['remember']) || !empty($_POST['remember']);

// Validation
if (empty($username) || empty($password)) {
    http_response_code(400);
    echo json_encode([
        'status'  => false,
        'message' => 'Both username/email and password are required.'
    ]);
    exit;
}

try {
    // Ensure allowed_pages and user_status columns exist
    sqlsrv_query($conn, "IF COL_LENGTH('dbo.ve_users', 'allowed_pages') IS NULL ALTER TABLE dbo.ve_users ADD [allowed_pages] NVARCHAR(MAX) NULL; IF COL_LENGTH('dbo.ve_users', 'user_status') IS NULL ALTER TABLE dbo.ve_users ADD [user_status] VARCHAR(20) NOT NULL DEFAULT 'active';");

    // Query user by username or email from ve_users
    $sql = "SELECT id, username, email, name, department, designation, role, password, confirm_password, login_count, allowed_pages, ISNULL(user_status, 'active') AS user_status 
            FROM dbo.ve_users 
            WHERE username = ? OR email = ?";
    $params = [$username, $username];
    $stmt = sqlsrv_query($conn, $sql, $params);

    if ($stmt === false) {
        http_response_code(500);
        echo json_encode([
            'status'  => false,
            'message' => 'Database query failed.',
            'error'   => sqlsrv_errors()
        ]);
        exit;
    }

    $user = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);

    if (!$user) {
        http_response_code(401);
        echo json_encode([
            'status'  => false,
            'message' => 'User account not found.'
        ]);
        exit;
    }

    // Verify password against hashed password (with fallback checks)
    $password_valid = password_verify($password, $user['password']) || 
                      password_verify($password, $user['confirm_password'] ?? '') || 
                      ($password === $user['password']) || 
                      ($password === ($user['confirm_password'] ?? ''));

    if (!$password_valid) {
        http_response_code(401);
        echo json_encode([
            'status'  => false,
            'message' => 'Incorrect password. Please try again.'
        ]);
        exit;
    }

    if (strtolower($user['user_status'] ?? 'active') === 'inactive') {
        http_response_code(403);
        echo json_encode([
            'status'  => false,
            'message' => 'Your account is inactive. Please contact Administrator.'
        ]);
        exit;
    }

    // Update login count and last login timestamp
    $updateSql = "UPDATE dbo.ve_users 
                  SET login_count = ISNULL(login_count, 0) + 1, 
                      last_login = GETDATE(), 
                      updated_date = GETDATE() 
                  WHERE id = ?";
    sqlsrv_query($conn, $updateSql, [$user['id']]);

    // Set PHP session
    $_SESSION['user_id']    = $user['id'];
    $_SESSION['user']       = $user['username'];
    $_SESSION['user_name']  = $user['name'];
    $_SESSION['user_email'] = $user['email'];
    $_SESSION['user_role']     = $user['role'];
    $decodedPages = !empty($user['allowed_pages']) ? json_decode($user['allowed_pages'], true) : null;
    $_SESSION['allowed_pages'] = is_array($decodedPages) ? $decodedPages : null;

    // Success response
    http_response_code(200);
    echo json_encode([
        'status'  => true,
        'message' => 'Login successful.',
        'data'    => [
            'user_id'      => $user['id'],
            'username'     => $user['username'],
            'name'         => $user['name'],
            'email'        => $user['email'],
            'department'   => $user['department'],
            'designation'  => $user['designation'],
            'role'         => $user['role'],
            'redirect_url' => 'dashboard.php'
        ]
    ]);
    exit;

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'status'  => false,
        'message' => 'An unexpected server error occurred: ' . $e->getMessage()
    ]);
    exit;
}
?>