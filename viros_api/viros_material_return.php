<?php
/**
 * iEMS - Material Return Note (MRN) API Endpoint
 * File: viros_api/viros_material_return.php
 */

if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

header('Content-Type: application/json; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');

require_once __DIR__ . '/../viros_config/viros_db.php';

$action = $_GET['action'] ?? $_POST['action'] ?? '';
$currentUser = $_SESSION['full_name'] ?? $_SESSION['username'] ?? 'Store';

// --------------------------------------------------------------------------
// 1. GET: Next MRN No
// --------------------------------------------------------------------------
if ($action === 'next_code') {
    $sql = "SELECT TOP 1 mrn_no FROM [dbo].[ve_material_returns] WHERE mrn_no LIKE 'MRN-%' ORDER BY id DESC";
    $stmt = sqlsrv_query($conn, $sql);
    $nextNum = 1;
    if ($stmt && $row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
        if (preg_match('/MRN-(\d+)/', $row['mrn_no'], $m)) {
            $nextNum = intval($m[1]) + 1;
        }
    }
    echo json_encode(['status' => true, 'next_code' => sprintf('MRN-%03d', $nextNum)]);
    exit;
}

// --------------------------------------------------------------------------
// 2. GET: List MRNs
// --------------------------------------------------------------------------
if ($action === 'list') {
    $sql = "
        SELECT 
            m.*, CONVERT(VARCHAR(10), m.mrn_date, 120) AS mrn_date_str,
            c.customer_name
        FROM [dbo].[ve_material_returns] m
        LEFT JOIN [dbo].[ve_customers] c ON m.customer_code = c.customer_code
        ORDER BY m.id DESC
    ";
    $stmt = sqlsrv_query($conn, $sql);
    if ($stmt === false) {
        http_response_code(500);
        echo json_encode(['status' => false, 'message' => 'Failed to fetch MRN list.']);
        exit;
    }
    $rows = [];
    while ($r = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) $rows[] = $r;
    echo json_encode(['status' => true, 'data' => $rows]);
    exit;
}

// --------------------------------------------------------------------------
// 3. POST: Create MRN
// --------------------------------------------------------------------------
if ($action === 'save') {
    $mrnNo       = trim($_POST['mrnNo'] ?? '');
    $mrnDate     = trim($_POST['mrnDate'] ?? date('Y-m-d'));
    $batchId     = intval($_POST['mrnBatchId'] ?? 0);
    $returnQty   = floatval($_POST['mrnReturnQty'] ?? 0);
    $binLocation = trim($_POST['mrnBinLocation'] ?? '');
    $floorSource = trim($_POST['mrnFloorSource'] ?? 'SMT Floor 1');
    $xrayVer     = !empty($_POST['mrnXrayVerified']) ? 1 : 0;
    $xrayQty     = isset($_POST['mrnXrayQty']) && $_POST['mrnXrayQty'] !== '' ? floatval($_POST['mrnXrayQty']) : null;
    $returnedBy  = trim($_POST['mrnReturnedBy'] ?? 'Operator');
    $remarks     = trim($_POST['mrnRemarks'] ?? '');

    if ($batchId <= 0 || $returnQty <= 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Please select a Batch and enter Return Qty > 0.']);
        exit;
    }

    $bStmt = sqlsrv_query($conn, "SELECT * FROM [dbo].[ve_stock_batches] WHERE id = ?", [$batchId]);
    $batch = $bStmt ? sqlsrv_fetch_array($bStmt, SQLSRV_FETCH_ASSOC) : null;
    if (!$batch) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => 'Batch not found.']);
        exit;
    }

    if (empty($binLocation)) $binLocation = $batch['bin_location'];

    if (empty($mrnNo)) {
        $stmt = sqlsrv_query($conn, "SELECT TOP 1 mrn_no FROM [dbo].[ve_material_returns] WHERE mrn_no LIKE 'MRN-%' ORDER BY id DESC");
        $nextNum = 1;
        if ($stmt && $r = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
            if (preg_match('/MRN-(\d+)/', $r['mrn_no'], $m)) $nextNum = intval($m[1]) + 1;
        }
        $mrnNo = sprintf('MRN-%03d', $nextNum);
    }

    $dupStmt = sqlsrv_query($conn, "SELECT id FROM [dbo].[ve_material_returns] WHERE mrn_no = ?", [$mrnNo]);
    if ($dupStmt && sqlsrv_has_rows($dupStmt)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => "Duplicate MRN No: {$mrnNo} already exists."]);
        exit;
    }

    $insSql = "
        INSERT INTO [dbo].[ve_material_returns] (
            mrn_no, mrn_date, batch_id, batch_barcode, customer_code,
            item_code, item_name, return_qty, uom, bin_location,
            xray_verified, xray_counted_qty, floor_source, mrn_status,
            returned_by, remarks
        ) OUTPUT INSERTED.id
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending_verify', ?, ?)
    ";
    $stmt = sqlsrv_query($conn, $insSql, [
        $mrnNo, $mrnDate, $batchId, $batch['batch_barcode'], $batch['customer_code'],
        $batch['item_code'], $batch['item_name'], $returnQty, $batch['uom'], $binLocation,
        $xrayVer, $xrayQty, $floorSource, $returnedBy, $remarks
    ]);
    if ($stmt === false) {
        http_response_code(500);
        echo json_encode(['status' => false, 'message' => 'Failed to create MRN.']);
        exit;
    }
    $id = (int)sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)['id'];
    echo json_encode(['status' => true, 'message' => "MRN {$mrnNo} created (Pending Store & X-Ray Verification).", 'id' => $id]);
    exit;
}

// --------------------------------------------------------------------------
// 4. POST: Verify X-Ray Count & Accept Return into RM Store + Ledger
// --------------------------------------------------------------------------
if ($action === 'verify_accept') {
    $id      = intval($_POST['id'] ?? 0);
    $xrayQty = isset($_POST['xray_qty']) && $_POST['xray_qty'] !== '' ? floatval($_POST['xray_qty']) : null;
    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'MRN ID required.']);
        exit;
    }

    $mStmt = sqlsrv_query($conn, "SELECT * FROM [dbo].[ve_material_returns] WHERE id = ?", [$id]);
    $mrn = $mStmt ? sqlsrv_fetch_array($mStmt, SQLSRV_FETCH_ASSOC) : null;
    if (!$mrn) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => 'MRN not found.']);
        exit;
    }
    if ($mrn['mrn_status'] === 'accepted') {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'MRN already verified and accepted.']);
        exit;
    }

    $creditQty = $xrayQty !== null ? $xrayQty : floatval($mrn['return_qty']);

    sqlsrv_begin_transaction($conn);
    try {
        sqlsrv_query(
            $conn,
            "UPDATE [dbo].[ve_material_returns] SET xray_verified = 1, xray_counted_qty = ?, mrn_status = 'accepted', verified_by = ?, updated_at = GETDATE() WHERE id = ?",
            [$creditQty, $currentUser, $id]
        );

        // Update batch available_qty & bin_location
        sqlsrv_query(
            $conn,
            "UPDATE [dbo].[ve_stock_batches] SET available_qty = available_qty + ?, bin_location = ?, batch_status = 'in_stock' WHERE id = ?",
            [$creditQty, $mrn['bin_location'], $mrn['batch_id']]
        );

        // Fetch updated balance
        $bStmt = sqlsrv_query($conn, "SELECT available_qty FROM [dbo].[ve_stock_batches] WHERE id = ?", [$mrn['batch_id']]);
        $newBal = ($bStmt && $br = sqlsrv_fetch_array($bStmt, SQLSRV_FETCH_ASSOC)) ? floatval($br['available_qty']) : $creditQty;

        // Write immutable RETURN_MRN ledger entry
        sqlsrv_query(
            $conn,
            "INSERT INTO [dbo].[ve_stock_ledger] (txn_ref, txn_type, batch_barcode, customer_code, item_code, item_name, bin_location, qty_in, qty_out, balance_qty, uom, remarks, created_by) VALUES (?, 'RETURN_MRN', ?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?)",
            [
                $mrn['mrn_no'], $mrn['batch_barcode'], $mrn['customer_code'],
                $mrn['item_code'], $mrn['item_name'], $mrn['bin_location'],
                $creditQty, $newBal, $mrn['uom'],
                "X-Ray Verified Return from {$mrn['floor_source']}", $currentUser
            ]
        );

        sqlsrv_commit($conn);
        echo json_encode(['status' => true, 'message' => "MRN {$mrn['mrn_no']} X-Ray Verified & Accepted ({$creditQty} {$mrn['uom']} added back to RM Stock)."]);
    } catch (Exception $e) {
        sqlsrv_rollback($conn);
        http_response_code(500);
        echo json_encode(['status' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// --------------------------------------------------------------------------
// 5. POST: Delete Pending MRN
// --------------------------------------------------------------------------
if ($action === 'delete') {
    $id = intval($_POST['id'] ?? 0);
    $chk = sqlsrv_query($conn, "SELECT mrn_no, mrn_status FROM [dbo].[ve_material_returns] WHERE id = ?", [$id]);
    $row = $chk ? sqlsrv_fetch_array($chk, SQLSRV_FETCH_ASSOC) : null;
    if (!$row) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => 'MRN not found.']);
        exit;
    }
    if ($row['mrn_status'] === 'accepted') {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Cannot delete an accepted MRN already posted to Stock Ledger.']);
        exit;
    }
    sqlsrv_query($conn, "DELETE FROM [dbo].[ve_material_returns] WHERE id = ?", [$id]);
    echo json_encode(['status' => true, 'message' => "MRN {$row['mrn_no']} deleted."]);
    exit;
}

echo json_encode(['status' => false, 'message' => 'Invalid API action.']);
