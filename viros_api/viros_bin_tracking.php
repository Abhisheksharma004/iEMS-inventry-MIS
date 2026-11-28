<?php
/**
 * iEMS - FG Store Rack Movement & BIN Return Tracking API
 * File: viros_api/viros_bin_tracking.php
 */

if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

header('Content-Type: application/json; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');

require_once __DIR__ . '/../viros_config/viros_db.php';

$action = $_GET['action'] ?? $_POST['action'] ?? '';

// 1. POST: Move Packed FG Lot to another FG Rack
if ($action === 'move_fg_rack') {
    $packId  = intval($_POST['pack_id'] ?? 0);
    $newRack = strtoupper(trim($_POST['rack_code'] ?? ''));

    if ($packId <= 0 || $newRack === '') {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Packing Lot and Target FG Rack are required.']);
        exit;
    }

    $pkStmt = sqlsrv_query($conn, "SELECT id, pack_no, bin_code FROM [dbo].[ve_packing_lots] WHERE id = ?", [$packId]);
    $lot = $pkStmt ? sqlsrv_fetch_array($pkStmt, SQLSRV_FETCH_ASSOC) : null;
    if (!$lot) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => 'Packing Lot not found.']);
        exit;
    }

    sqlsrv_begin_transaction($conn);
    try {
        sqlsrv_query($conn, "UPDATE [dbo].[ve_packing_lots] SET rack_code = ? WHERE id = ?", [$newRack, $packId]);
        sqlsrv_query($conn, "UPDATE [dbo].[ve_bins] SET current_location = ?, updated_at = GETDATE() WHERE bin_code = ?", [$newRack, $lot['bin_code']]);
        sqlsrv_commit($conn);
        echo json_encode(['status' => true, 'message' => "Moved {$lot['pack_no']} ({$lot['bin_code']}) to FG Rack {$newRack}."]);
    } catch (Exception $e) {
        sqlsrv_rollback($conn);
        http_response_code(500);
        echo json_encode(['status' => false, 'message' => 'Failed to move FG Rack.']);
    }
    exit;
}

// 2. GET: Lookup BIN by Code for Return
if ($action === 'lookup_bin') {
    $code = trim($_GET['code'] ?? '');
    if ($code === '') {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Please scan or enter BIN Code.']);
        exit;
    }
    $stmt = sqlsrv_query($conn, "
        SELECT b.*,
               CASE WHEN b.customer_code = 'ALL' THEN 'Company Owned / General' ELSE c.customer_name END AS customer_display
        FROM [dbo].[ve_bins] b
        LEFT JOIN [dbo].[ve_customers] c ON b.customer_code = c.customer_code
        WHERE UPPER(b.bin_code) = UPPER(?)
    ", [$code]);
    $bin = $stmt ? sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC) : null;
    if (!$bin) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => "BIN '{$code}' not found."]);
        exit;
    }
    echo json_encode(['status' => true, 'data' => $bin]);
    exit;
}

// 3. POST: Receive BIN Return (Reset to Available / Empty in FG Store)
if ($action === 'return_bin') {
    $binId = intval($_POST['bin_id'] ?? 0);
    $loc   = trim($_POST['return_location'] ?? 'FG Store');
    if ($binId <= 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'BIN ID required.']);
        exit;
    }

    $bStmt = sqlsrv_query($conn, "SELECT id, bin_code, current_status FROM [dbo].[ve_bins] WHERE id = ?", [$binId]);
    $bin = $bStmt ? sqlsrv_fetch_array($bStmt, SQLSRV_FETCH_ASSOC) : null;
    if (!$bin) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => 'BIN not found.']);
        exit;
    }

    $up = sqlsrv_query($conn, "
        UPDATE [dbo].[ve_bins]
        SET current_status = 'Available',
            current_location = ?,
            current_part_number = NULL,
            current_qty = 0,
            updated_at = GETDATE()
        WHERE id = ?
    ", [$loc ?: 'FG Store', $binId]);

    if ($up === false) {
        http_response_code(500);
        echo json_encode(['status' => false, 'message' => 'Failed to receive BIN return.']);
        exit;
    }
    echo json_encode(['status' => true, 'message' => "BIN {$bin['bin_code']} returned & marked Available at {$loc}."]);
    exit;
}

http_response_code(400);
echo json_encode(['status' => false, 'message' => 'Invalid action.']);
