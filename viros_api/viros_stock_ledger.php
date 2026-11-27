<?php
/**
 * iEMS - Stock Ledger (FIFO) & RM Inventory Audit API
 * File: viros_api/viros_stock_ledger.php
 */

if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

header('Content-Type: application/json; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');

require_once __DIR__ . '/../viros_config/viros_db.php';

$action = $_GET['action'] ?? $_POST['action'] ?? '';
$currentUser = $_SESSION['user_name'] ?? $_SESSION['full_name'] ?? $_SESSION['username'] ?? 'Store';

// --------------------------------------------------------------------------
// 1. GET: List Ledger Transactions
// --------------------------------------------------------------------------
if ($action === 'list_ledger') {
    $sql = "
        SELECT 
            l.id, l.txn_ref, l.txn_type, l.batch_barcode, l.customer_code,
            l.item_code, l.item_name, l.bin_location,
            l.qty_in, l.qty_out, l.balance_qty, l.uom, l.remarks, l.created_by,
            CONVERT(VARCHAR(19), l.created_at, 120) AS created_at_str,
            c.customer_name
        FROM [dbo].[ve_stock_ledger] l
        LEFT JOIN [dbo].[ve_customers] c ON l.customer_code = c.customer_code
        ORDER BY l.id DESC
    ";
    $stmt = sqlsrv_query($conn, $sql);
    if ($stmt === false) {
        http_response_code(500);
        echo json_encode(['status' => false, 'message' => 'Failed to fetch stock ledger.']);
        exit;
    }
    $rows = [];
    while ($r = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) $rows[] = $r;
    echo json_encode(['status' => true, 'data' => $rows]);
    exit;
}

// --------------------------------------------------------------------------
// 2. GET: FIFO Available Stock Queue (Oldest First)
// --------------------------------------------------------------------------
if ($action === 'fifo_stock') {
    $sql = "
        SELECT 
            b.id, b.batch_barcode, b.customer_code, b.inventory_locked,
            b.item_code, b.item_name, b.lot_batch_no, b.bin_location,
            b.available_qty, b.initial_qty, b.uom, b.batch_status,
            CONVERT(VARCHAR(19), b.fifo_date, 120) AS fifo_date,
            DATEDIFF(DAY, b.fifo_date, GETDATE()) AS age_days,
            c.customer_name
        FROM [dbo].[ve_stock_batches] b
        LEFT JOIN [dbo].[ve_customers] c ON b.customer_code = c.customer_code
        WHERE b.available_qty > 0 AND b.batch_status = 'in_stock'
        ORDER BY b.fifo_date ASC, b.id ASC
    ";
    $stmt = sqlsrv_query($conn, $sql);
    if ($stmt === false) {
        http_response_code(500);
        echo json_encode(['status' => false, 'message' => 'Failed to fetch FIFO stock.']);
        exit;
    }
    $rows = [];
    while ($r = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) $rows[] = $r;
    echo json_encode(['status' => true, 'data' => $rows]);
    exit;
}

// --------------------------------------------------------------------------
// 3. POST: Bin Transfer / Controlled Ledger Adjustment
// --------------------------------------------------------------------------
if ($action === 'bin_transfer') {
    $batchId = intval($_POST['batchId'] ?? 0);
    $newBin  = trim($_POST['newBinLocation'] ?? '');
    $remarks = trim($_POST['transferRemarks'] ?? '');

    if ($batchId <= 0 || empty($newBin)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Batch and new Bin Location are required.']);
        exit;
    }

    $bStmt = sqlsrv_query($conn, "SELECT * FROM [dbo].[ve_stock_batches] WHERE id = ?", [$batchId]);
    $batch = $bStmt ? sqlsrv_fetch_array($bStmt, SQLSRV_FETCH_ASSOC) : null;
    if (!$batch) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => 'Batch not found.']);
        exit;
    }

    $oldBin = $batch['bin_location'];
    if (strcasecmp($oldBin, $newBin) === 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'New Bin Location is same as current location.']);
        exit;
    }

    sqlsrv_begin_transaction($conn);
    try {
        sqlsrv_query($conn, "UPDATE [dbo].[ve_stock_batches] SET bin_location = ? WHERE id = ?", [$newBin, $batchId]);
        sqlsrv_query(
            $conn,
            "INSERT INTO [dbo].[ve_stock_ledger] (txn_ref, txn_type, batch_barcode, customer_code, item_code, item_name, bin_location, qty_in, qty_out, balance_qty, uom, remarks, created_by) VALUES (?, 'BIN_TRANSFER', ?, ?, ?, ?, ?, 0, 0, ?, ?, ?, ?)",
            [
                'TRF-' . date('His'), $batch['batch_barcode'], $batch['customer_code'],
                $batch['item_code'], $batch['item_name'], $newBin, $batch['available_qty'],
                $batch['uom'], "Moved from {$oldBin} to {$newBin}. " . $remarks, $currentUser
            ]
        );
        sqlsrv_commit($conn);
        echo json_encode(['status' => true, 'message' => "Batch {$batch['batch_barcode']} moved to {$newBin}."]);
    } catch (Exception $e) {
        sqlsrv_rollback($conn);
        http_response_code(500);
        echo json_encode(['status' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

echo json_encode(['status' => false, 'message' => 'Invalid API action.']);
