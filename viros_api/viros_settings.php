<?php
/**
 * iEMS - Settings, Users & System Configuration API
 * File: viros_api/viros_settings.php
 */

if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

header('Content-Type: application/json; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');

require_once __DIR__ . '/../viros_config/viros_db.php';

sqlsrv_query($conn, "
IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 've_system_settings')
BEGIN
    CREATE TABLE [dbo].[ve_system_settings] (
        [setting_key] VARCHAR(80) PRIMARY KEY,
        [setting_value] NVARCHAR(MAX) NULL,
        [updated_at] DATETIME DEFAULT GETDATE()
    )
END
");

sqlsrv_query($conn, "
IF COL_LENGTH('dbo.ve_users', 'allowed_pages') IS NULL
    ALTER TABLE dbo.ve_users ADD [allowed_pages] NVARCHAR(MAX) NULL;
IF COL_LENGTH('dbo.ve_users', 'user_status') IS NULL
    ALTER TABLE dbo.ve_users ADD [user_status] VARCHAR(20) NOT NULL DEFAULT 'active';
");

$action = $_GET['action'] ?? $_POST['action'] ?? '';

// 1. POST: Save / Update User
if ($action === 'save_user') {
    $id           = intval($_POST['id'] ?? 0);
    $username     = trim($_POST['username'] ?? '');
    $name         = trim($_POST['name'] ?? '');
    $email        = trim($_POST['email'] ?? '');
    $dept         = trim($_POST['department'] ?? '');
    $desig        = trim($_POST['designation'] ?? '');
    $role         = trim($_POST['role'] ?? 'Operator');
    $userStatus   = strtolower(trim($_POST['user_status'] ?? 'active')) === 'inactive' ? 'inactive' : 'active';
    $password     = trim($_POST['password'] ?? '');
    $confirmPass  = $_POST['confirm_password'] ?? null;
    $allowedRaw   = $_POST['allowed_pages'] ?? '[]';
    $allowedArr   = json_decode($allowedRaw, true);
    if (stripos($role, 'admin') !== false) {
        $allowedArr = ['*'];
    } elseif (!is_array($allowedArr)) {
        $allowedArr = ['dashboard.php'];
    }
    $allowedJson  = json_encode(array_values(array_unique($allowedArr)));

    if ($username === '' || $name === '') {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Username and Full Name are required.']);
        exit;
    }
    if ($password !== '' && $confirmPass !== null && $password !== trim($confirmPass)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Password and Confirm Password do not match.']);
        exit;
    }

    if ($id > 0) {
        if ($password !== '') {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $ok = sqlsrv_query($conn, "
                UPDATE dbo.ve_users
                SET username = ?, name = ?, email = ?, department = ?, designation = ?, role = ?, user_status = ?, allowed_pages = ?, password = ?, confirm_password = ?, updated_date = GETDATE()
                WHERE id = ?
            ", [$username, $name, $email, $dept, $desig, $role, $userStatus, $allowedJson, $hash, $hash, $id]);
        } else {
            $ok = sqlsrv_query($conn, "
                UPDATE dbo.ve_users
                SET username = ?, name = ?, email = ?, department = ?, designation = ?, role = ?, user_status = ?, allowed_pages = ?, updated_date = GETDATE()
                WHERE id = ?
            ", [$username, $name, $email, $dept, $desig, $role, $userStatus, $allowedJson, $id]);
        }
        if ($ok && $id === intval($_SESSION['user_id'] ?? 0)) {
            $_SESSION['user_role']     = $role;
            $_SESSION['allowed_pages'] = $allowedArr;
        }
        echo json_encode(['status' => (bool)$ok, 'message' => $ok ? 'User updated successfully.' : 'Failed to update user.']);
    } else {
        if ($password === '') {
            http_response_code(400);
            echo json_encode(['status' => false, 'message' => 'Password is required for new user.']);
            exit;
        }
        $dup = sqlsrv_query($conn, "SELECT id FROM dbo.ve_users WHERE UPPER(username) = UPPER(?)", [$username]);
        if ($dup && sqlsrv_fetch_array($dup, SQLSRV_FETCH_ASSOC)) {
            http_response_code(400);
            echo json_encode(['status' => false, 'message' => "Username '{$username}' already exists."]);
            exit;
        }
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $ok = sqlsrv_query($conn, "
            INSERT INTO dbo.ve_users (username, email, name, department, designation, role, user_status, allowed_pages, password, confirm_password, login_count, logout_count, created_date)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 0, GETDATE())
        ", [$username, $email, $name, $dept, $desig, $role, $userStatus, $allowedJson, $hash, $hash]);
        echo json_encode(['status' => (bool)$ok, 'message' => $ok ? 'User created successfully.' : 'Failed to create user.']);
    }
    exit;
}

// 2. POST: Toggle User Active / Inactive
if ($action === 'toggle_user_status') {
    $id = intval($_POST['id'] ?? 0);
    $st = strtolower(trim($_POST['user_status'] ?? 'inactive')) === 'active' ? 'active' : 'inactive';
    if ($id <= 0 || ($id === intval($_SESSION['user_id'] ?? 0))) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Cannot change status of currently logged-in user.']);
        exit;
    }
    $ok = sqlsrv_query($conn, "UPDATE dbo.ve_users SET user_status = ?, updated_date = GETDATE() WHERE id = ?", [$st, $id]);
    echo json_encode(['status' => (bool)$ok, 'message' => $ok ? "User marked {$st}." : 'Failed to update status.']);
    exit;
}

// 3. POST: Delete User
if ($action === 'delete_user') {
    $id = intval($_POST['id'] ?? 0);
    if ($id <= 0 || ($id === intval($_SESSION['user_id'] ?? 0))) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Cannot delete currently logged-in user.']);
        exit;
    }
    $ok = sqlsrv_query($conn, "DELETE FROM dbo.ve_users WHERE id = ?", [$id]);
    echo json_encode(['status' => (bool)$ok, 'message' => $ok ? 'User deleted.' : 'Failed to delete user.']);
    exit;
}

// 3. POST: Save Key-Value System / MES Settings
if ($action === 'save_settings') {
    $settings = json_decode($_POST['settings_json'] ?? '{}', true);
    if (!is_array($settings) || empty($settings)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'No settings payload provided.']);
        exit;
    }

    foreach ($settings as $k => $v) {
        $key = substr(trim((string)$k), 0, 80);
        $val = (string)$v;
        if ($key === '') continue;
        $chk = sqlsrv_query($conn, "SELECT setting_key FROM [dbo].[ve_system_settings] WHERE setting_key = ?", [$key]);
        if ($chk && sqlsrv_fetch_array($chk, SQLSRV_FETCH_ASSOC)) {
            sqlsrv_query($conn, "UPDATE [dbo].[ve_system_settings] SET setting_value = ?, updated_at = GETDATE() WHERE setting_key = ?", [$val, $key]);
        } else {
            sqlsrv_query($conn, "INSERT INTO [dbo].[ve_system_settings] (setting_key, setting_value) VALUES (?, ?)", [$key, $val]);
        }
    }
    echo json_encode(['status' => true, 'message' => 'Settings saved successfully.']);
    exit;
}

// 4. GET: Test SQL Server Connection
if ($action === 'test_db') {
    $q = sqlsrv_query($conn, "SELECT DB_NAME() AS db_name, @@SERVERNAME AS srv_name, (SELECT COUNT(*) FROM sys.tables) AS tbl_cnt");
    $info = $q ? sqlsrv_fetch_array($q, SQLSRV_FETCH_ASSOC) : null;
    if ($info) {
        echo json_encode(['status' => true, 'message' => "Connected to {$info['db_name']} on {$info['srv_name']} ({$info['tbl_cnt']} tables active).", 'data' => $info]);
    } else {
        http_response_code(500);
        echo json_encode(['status' => false, 'message' => 'SQL Server check failed.']);
    }
    exit;
}

http_response_code(400);
echo json_encode(['status' => false, 'message' => 'Invalid action.']);
