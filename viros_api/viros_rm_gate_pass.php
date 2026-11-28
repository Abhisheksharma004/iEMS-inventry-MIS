<?php
/**
 * iEMS - RM Gate Pass API (RGP & NRGP for Raw Material Stock)
 * File: viros_api/viros_rm_gate_pass.php
 */

if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

header('Content-Type: application/json; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');

require_once __DIR__ . '/../viros_config/viros_db.php';

sqlsrv_query($conn, "
IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 've_rm_gate_passes')
BEGIN
    CREATE TABLE [dbo].[ve_rm_gate_passes] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [gp_type] VARCHAR(10) NOT NULL,
        [gp_no] VARCHAR(40) NOT NULL,
        [gp_date] DATE NOT NULL,
        [expected_return_date] DATE NULL,
        [customer_code] VARCHAR(50) NOT NULL,
        [purpose] VARCHAR(100) NULL,
        [vehicle_no] VARCHAR(50) NULL,
        [gp_status] VARCHAR(30) DEFAULT 'out',
        [remarks] NVARCHAR(500) NULL,
        [created_by] VARCHAR(100) NULL,
        [created_at] DATETIME DEFAULT GETDATE()
    )
END
");

sqlsrv_query($conn, "
IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 've_rm_gate_pass_items')
BEGIN
    CREATE TABLE [dbo].[ve_rm_gate_pass_items] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [gp_id] INT NOT NULL,
        [batch_id] INT NOT NULL,
        [batch_barcode] VARCHAR(60) NOT NULL,
        [item_code] VARCHAR(80) NOT NULL,
        [item_name] NVARCHAR(150) NOT NULL,
        [bin_location] VARCHAR(50) NULL,
        [uom] VARCHAR(20) DEFAULT 'NOS',
        [out_qty] DECIMAL(12,4) NOT NULL DEFAULT 0,
        [returned_qty] DECIMAL(12,4) NOT NULL DEFAULT 0
    )
END
");

$action = $_GET['action'] ?? $_POST['action'] ?? '';
$currentUser = $_SESSION['user_name'] ?? $_SESSION['full_name'] ?? $_SESSION['username'] ?? 'RMStore';

// 1. GET: Next Code
if ($action === 'next_code') {
    $type = strtoupper(trim($_GET['type'] ?? 'RGP'));
    if (!in_array($type, ['RGP', 'NRGP'], true)) $type = 'RGP';
    $prefix = "RM-{$type}-";
    $stmt = sqlsrv_query($conn, "SELECT TOP 1 gp_no FROM [dbo].[ve_rm_gate_passes] WHERE gp_type = ? AND gp_no LIKE ? ORDER BY id DESC", [$type, $prefix . '%']);
    $nextNum = 1;
    if ($stmt && $r = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
        if (preg_match('/-(\d+)$/', $r['gp_no'], $m)) $nextNum = intval($m[1]) + 1;
    }
    echo json_encode(['status' => true, 'next_code' => sprintf('%s%03d', $prefix, $nextNum)]);
    exit;
}

// 2. GET: Available RM Batches for Customer
if ($action === 'get_rm_batches') {
    $cust = trim($_GET['customer_code'] ?? '');
    if ($cust === '') {
        echo json_encode(['status' => true, 'data' => []]);
        exit;
    }
    $stmt = sqlsrv_query($conn, "
        SELECT id, batch_barcode, item_code, item_name, bin_location, uom, available_qty
        FROM [dbo].[ve_stock_batches]
        WHERE customer_code = ? AND batch_status = 'in_stock' AND available_qty > 0
        ORDER BY id ASC
    ", [$cust]);
    $list = [];
    while ($stmt && $r = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) $list[] = $r;
    echo json_encode(['status' => true, 'data' => $list]);
    exit;
}

// 3. GET: Detail for View / Return / Print
if ($action === 'get_detail') {
    $gpId = intval($_GET['id'] ?? 0);
    $hStmt = sqlsrv_query($conn, "
        SELECT gp.*,
               CONVERT(VARCHAR(10), gp.gp_date, 120) AS gp_date_str,
               CONVERT(VARCHAR(10), gp.expected_return_date, 120) AS exp_ret_str,
               c.customer_name, c.gstin, c.phone, c.address_line1, c.city, c.state, c.pincode
        FROM [dbo].[ve_rm_gate_passes] gp
        LEFT JOIN [dbo].[ve_customers] c ON gp.customer_code = c.customer_code
        WHERE gp.id = ?
    ", [$gpId]);
    $header = $hStmt ? sqlsrv_fetch_array($hStmt, SQLSRV_FETCH_ASSOC) : null;
    if (!$header) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => 'RM Gate Pass not found.']);
        exit;
    }
    $iStmt = sqlsrv_query($conn, "SELECT * FROM [dbo].[ve_rm_gate_pass_items] WHERE gp_id = ? ORDER BY id ASC", [$gpId]);
    $items = [];
    while ($iStmt && $r = sqlsrv_fetch_array($iStmt, SQLSRV_FETCH_ASSOC)) $items[] = $r;
    echo json_encode(['status' => true, 'header' => $header, 'items' => $items]);
    exit;
}

// 4. POST: Save RM Gate Pass (RGP / NRGP)
if ($action === 'save_rm_gp') {
    $gpType   = strtoupper(trim($_POST['gp_type'] ?? 'RGP'));
    if (!in_array($gpType, ['RGP', 'NRGP'], true)) $gpType = 'RGP';
    $gpNo     = strtoupper(trim($_POST['gp_no'] ?? ''));
    $gpDate   = trim($_POST['gp_date'] ?? date('Y-m-d'));
    $expRet   = trim($_POST['expected_return_date'] ?? '');
    $custCode = trim($_POST['customer_code'] ?? '');
    $purpose  = trim($_POST['purpose'] ?? '');
    $vehicle  = strtoupper(trim($_POST['vehicle_no'] ?? ''));
    $remarks  = trim($_POST['remarks'] ?? '');
    $items    = json_decode($_POST['items_json'] ?? '[]', true);

    if ($gpNo === '' || $custCode === '' || !is_array($items) || count($items) === 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Pass No, Customer, and at least one RM Batch are required.']);
        exit;
    }

    $dup = sqlsrv_query($conn, "SELECT id FROM [dbo].[ve_rm_gate_passes] WHERE UPPER(gp_no) = UPPER(?)", [$gpNo]);
    if ($dup && sqlsrv_fetch_array($dup, SQLSRV_FETCH_ASSOC)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => "Gate Pass '{$gpNo}' already exists."]);
        exit;
    }

    $initStatus = ($gpType === 'RGP') ? 'out' : 'closed';
    $expRetParam = ($gpType === 'RGP' && $expRet !== '') ? $expRet : null;

    sqlsrv_begin_transaction($conn);
    try {
        $insH = sqlsrv_query($conn, "
            INSERT INTO [dbo].[ve_rm_gate_passes]
            (gp_type, gp_no, gp_date, expected_return_date, customer_code, purpose, vehicle_no, gp_status, remarks, created_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?);
            SELECT SCOPE_IDENTITY() AS id;
        ", [$gpType, $gpNo, $gpDate, $expRetParam, $custCode, $purpose, $vehicle, $initStatus, $remarks, $currentUser]);
        if (!$insH) throw new Exception("Failed to save RM Gate Pass.");
        sqlsrv_next_result($insH);
        $idRow = sqlsrv_fetch_array($insH, SQLSRV_FETCH_ASSOC);
        $gpId = intval($idRow['id'] ?? 0);
        if ($gpId <= 0) throw new Exception("Could not retrieve RM Gate Pass ID.");

        $added = 0;
        $txnType = ($gpType === 'RGP') ? 'RM_RGP_OUT' : 'RM_NRGP_OUT';
        foreach ($items as $it) {
            $batchId = intval($it['batch_id'] ?? 0);
            $qty     = floatval($it['out_qty'] ?? 0);
            if ($batchId <= 0 || $qty <= 0) continue;

            $bStmt = sqlsrv_query($conn, "SELECT * FROM [dbo].[ve_stock_batches] WHERE id = ?", [$batchId]);
            $batch = $bStmt ? sqlsrv_fetch_array($bStmt, SQLSRV_FETCH_ASSOC) : null;
            if (!$batch) throw new Exception("RM Batch ID {$batchId} not found.");
            $avail = floatval($batch['available_qty']);
            if ($qty > $avail + 0.0001) {
                throw new Exception("Qty ({$qty}) exceeds available RM stock ({$avail}) for {$batch['batch_barcode']}.");
            }
            $newAvail = max(0.0, $avail - $qty);
            $newBStatus = ($newAvail <= 0.0001) ? 'issued_gp' : 'in_stock';

            sqlsrv_query($conn, "
                INSERT INTO [dbo].[ve_rm_gate_pass_items]
                (gp_id, batch_id, batch_barcode, item_code, item_name, bin_location, uom, out_qty, returned_qty)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0)
            ", [$gpId, $batch['id'], $batch['batch_barcode'], $batch['item_code'], $batch['item_name'], $batch['bin_location'], $batch['uom'], $qty]);

            sqlsrv_query($conn, "
                UPDATE [dbo].[ve_stock_batches]
                SET available_qty = ?, batch_status = ?
                WHERE id = ?
            ", [$newAvail, $newBStatus, $batch['id']]);

            sqlsrv_query($conn, "
                INSERT INTO [dbo].[ve_stock_ledger]
                (txn_ref, txn_type, batch_barcode, customer_code, item_code, item_name, bin_location, qty_in, qty_out, balance_qty, uom, remarks, created_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?, ?)
            ", [$gpNo, $txnType, $batch['batch_barcode'], $custCode, $batch['item_code'], $batch['item_name'], $batch['bin_location'], $qty, $newAvail, $batch['uom'], $purpose ?: 'RM Gate Pass', $currentUser]);

            $added++;
        }
        if ($added === 0) throw new Exception("Please select at least one RM Batch with valid qty.");

        sqlsrv_commit($conn);
        echo json_encode(['status' => true, 'message' => "{$gpNo} generated & RM Stock updated!"]);
    } catch (Exception $e) {
        sqlsrv_rollback($conn);
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// 5. POST: Receive RGP Return back into RM Stock
if ($action === 'receive_return') {
    $gpId = intval($_POST['gp_id'] ?? 0);
    $retItems = json_decode($_POST['items_json'] ?? '[]', true);
    if ($gpId <= 0 || !is_array($retItems) || count($retItems) === 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Invalid return data.']);
        exit;
    }

    $hQ = sqlsrv_query($conn, "SELECT gp_no, customer_code FROM [dbo].[ve_rm_gate_passes] WHERE id = ?", [$gpId]);
    $gpRow = $hQ ? sqlsrv_fetch_array($hQ, SQLSRV_FETCH_ASSOC) : null;
    if (!$gpRow) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => 'RM Gate Pass not found.']);
        exit;
    }

    sqlsrv_begin_transaction($conn);
    try {
        foreach ($retItems as $ri) {
            $itemId = intval($ri['item_id'] ?? 0);
            $recQty = floatval($ri['receive_qty'] ?? 0);
            if ($itemId <= 0 || $recQty <= 0) continue;

            $q = sqlsrv_query($conn, "SELECT * FROM [dbo].[ve_rm_gate_pass_items] WHERE id = ? AND gp_id = ?", [$itemId, $gpId]);
            $row = $q ? sqlsrv_fetch_array($q, SQLSRV_FETCH_ASSOC) : null;
            if (!$row) throw new Exception("Item ID {$itemId} not found.");
            $pend = floatval($row['out_qty']) - floatval($row['returned_qty']);
            if ($recQty > $pend + 0.0001) {
                throw new Exception("Return qty ({$recQty}) exceeds pending qty ({$pend}) for {$row['item_code']}.");
            }

            sqlsrv_query($conn, "UPDATE [dbo].[ve_rm_gate_pass_items] SET returned_qty = returned_qty + ? WHERE id = ?", [$recQty, $itemId]);
            sqlsrv_query($conn, "UPDATE [dbo].[ve_stock_batches] SET available_qty = available_qty + ?, batch_status = 'in_stock' WHERE id = ?", [$recQty, $row['batch_id']]);

            $bQ = sqlsrv_query($conn, "SELECT available_qty FROM [dbo].[ve_stock_batches] WHERE id = ?", [$row['batch_id']]);
            $bR = $bQ ? sqlsrv_fetch_array($bQ, SQLSRV_FETCH_ASSOC) : null;
            $newBal = floatval($bR['available_qty'] ?? $recQty);

            sqlsrv_query($conn, "
                INSERT INTO [dbo].[ve_stock_ledger]
                (txn_ref, txn_type, batch_barcode, customer_code, item_code, item_name, bin_location, qty_in, qty_out, balance_qty, uom, remarks, created_by)
                VALUES (?, 'RM_RGP_RETURN', ?, ?, ?, ?, ?, ?, 0, ?, ?, 'RM RGP Returned to Store', ?)
            ", [$gpRow['gp_no'], $row['batch_barcode'], $gpRow['customer_code'], $row['item_code'], $row['item_name'], $row['bin_location'], $recQty, $newBal, $row['uom'], $currentUser]);
        }

        $sStmt = sqlsrv_query($conn, "SELECT ISNULL(SUM(out_qty), 0) AS t_out, ISNULL(SUM(returned_qty), 0) AS t_ret FROM [dbo].[ve_rm_gate_pass_items] WHERE gp_id = ?", [$gpId]);
        $sr = $sStmt ? sqlsrv_fetch_array($sStmt, SQLSRV_FETCH_ASSOC) : ['t_out' => 0, 't_ret' => 0];
        $newStatus = (floatval($sr['t_ret']) >= floatval($sr['t_out']) - 0.0001) ? 'returned' : (floatval($sr['t_ret']) > 0 ? 'partial_returned' : 'out');
        sqlsrv_query($conn, "UPDATE [dbo].[ve_rm_gate_passes] SET gp_status = ? WHERE id = ?", [$newStatus, $gpId]);

        sqlsrv_commit($conn);
        echo json_encode(['status' => true, 'message' => "RM returned to store! Status: " . strtoupper(str_replace('_', ' ', $newStatus))]);
    } catch (Exception $e) {
        sqlsrv_rollback($conn);
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

http_response_code(400);
echo json_encode(['status' => false, 'message' => 'Invalid action.']);
