<?php
/**
 * iEMS - Batch Barcodes & RM Store Put-away API Endpoint
 * File: viros_api/viros_batch_barcodes.php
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
// 1. GET: Fetch GRN Items Ready for Batch Barcode & Put-away
// --------------------------------------------------------------------------
if ($action === 'grn_items') {
    $grnId = intval($_GET['grn_id'] ?? 0);
    if ($grnId <= 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'GRN ID is required.']);
        exit;
    }

    $hSql = "
        SELECT g.id, g.grn_no, g.iqc_id, g.iqc_no, g.customer_code, c.customer_name, c.inventory_locked
        FROM [dbo].[ve_grns] g
        LEFT JOIN [dbo].[ve_customers] c ON g.customer_code = c.customer_code
        WHERE g.id = ?
    ";
    $hStmt = sqlsrv_query($conn, $hSql, [$grnId]);
    $header = $hStmt ? sqlsrv_fetch_array($hStmt, SQLSRV_FETCH_ASSOC) : null;
    if (!$header) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => 'GRN not found.']);
        exit;
    }

    $iStmt = sqlsrv_query(
        $conn,
        "SELECT id, item_code, item_name, lot_batch_no, received_qty AS accepted_qty, uom FROM [dbo].[ve_grn_items] WHERE grn_id = ? AND received_qty > 0 ORDER BY line_no ASC, id ASC",
        [$grnId]
    );
    $items = [];
    if ($iStmt) {
        while ($r = sqlsrv_fetch_array($iStmt, SQLSRV_FETCH_ASSOC)) {
            $items[] = $r;
        }
    }
    $header['items'] = $items;
    echo json_encode(['status' => true, 'data' => $header]);
    exit;
}

if ($action === 'iqc_items') {
    $iqcId = intval($_GET['iqc_id'] ?? 0);
    if ($iqcId <= 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'IQC ID is required.']);
        exit;
    }

    $hSql = "
        SELECT q.id, q.iqc_no, q.grn_id, q.grn_no, q.customer_code, c.customer_name, c.inventory_locked
        FROM [dbo].[ve_iqc_inspections] q
        LEFT JOIN [dbo].[ve_customers] c ON q.customer_code = c.customer_code
        WHERE q.id = ?
    ";
    $hStmt = sqlsrv_query($conn, $hSql, [$iqcId]);
    $header = $hStmt ? sqlsrv_fetch_array($hStmt, SQLSRV_FETCH_ASSOC) : null;
    if (!$header) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => 'IQC record not found.']);
        exit;
    }

    $iStmt = sqlsrv_query(
        $conn,
        "SELECT * FROM [dbo].[ve_iqc_items] WHERE iqc_id = ? AND decision = 'pass' AND accepted_qty > 0 ORDER BY id ASC",
        [$iqcId]
    );
    $items = [];
    if ($iStmt) {
        while ($r = sqlsrv_fetch_array($iStmt, SQLSRV_FETCH_ASSOC)) {
            $items[] = $r;
        }
    }
    $header['items'] = $items;
    echo json_encode(['status' => true, 'data' => $header]);
    exit;
}

// --------------------------------------------------------------------------
// 2. GET: List All Batch Barcodes
// --------------------------------------------------------------------------
if ($action === 'list') {
    $sql = "
        SELECT 
            b.id, b.batch_barcode, b.iqc_id, b.iqc_no, b.grn_id, b.grn_no,
            b.customer_code, b.inventory_locked, b.item_code, b.item_name,
            b.lot_batch_no, b.bin_location, b.initial_qty, b.available_qty, b.uom,
            CONVERT(VARCHAR(19), b.fifo_date, 120) AS fifo_date,
            CONVERT(VARCHAR(10), b.expiry_date, 120) AS expiry_date,
            b.batch_status, b.printed_count,
            c.customer_name
        FROM [dbo].[ve_stock_batches] b
        LEFT JOIN [dbo].[ve_customers] c ON b.customer_code = c.customer_code
        ORDER BY b.id DESC
    ";
    $stmt = sqlsrv_query($conn, $sql);
    if ($stmt === false) {
        http_response_code(500);
        echo json_encode(['status' => false, 'message' => 'Failed to fetch batches.']);
        exit;
    }

    $items = [];
    while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
        $items[] = $row;
    }
    echo json_encode(['status' => true, 'data' => $items]);
    exit;
}

// --------------------------------------------------------------------------
// 3. GET: Single Batch Details + Ledger History
// --------------------------------------------------------------------------
if ($action === 'get') {
    $id = intval($_GET['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Batch ID required.']);
        exit;
    }

    $sql = "
        SELECT b.*, CONVERT(VARCHAR(19), b.fifo_date, 120) AS fifo_date_str,
               CONVERT(VARCHAR(10), b.expiry_date, 120) AS expiry_date_str,
               c.customer_name
        FROM [dbo].[ve_stock_batches] b
        LEFT JOIN [dbo].[ve_customers] c ON b.customer_code = c.customer_code
        WHERE b.id = ?
    ";
    $stmt = sqlsrv_query($conn, $sql, [$id]);
    $batch = $stmt ? sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC) : null;
    if (!$batch) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => 'Batch not found.']);
        exit;
    }

    $lStmt = sqlsrv_query(
        $conn,
        "SELECT *, CONVERT(VARCHAR(19), created_at, 120) AS created_at_str FROM [dbo].[ve_stock_ledger] WHERE batch_barcode = ? ORDER BY id DESC",
        [$batch['batch_barcode']]
    );
    $ledger = [];
    if ($lStmt) {
        while ($lr = sqlsrv_fetch_array($lStmt, SQLSRV_FETCH_ASSOC)) {
            $ledger[] = $lr;
        }
    }
    $batch['ledger'] = $ledger;

    echo json_encode(['status' => true, 'data' => $batch]);
    exit;
}

// --------------------------------------------------------------------------
// 4. POST: Generate Batch Barcodes & Put-away to RM Store + Ledger Entry
// --------------------------------------------------------------------------
if ($action === 'generate') {
    $grnId     = intval($_POST['grnId'] ?? 0);
    $iqcId     = intval($_POST['iqcId'] ?? 0);
    $itemsRaw  = $_POST['items'] ?? '[]';
    $itemsList = is_array($itemsRaw) ? $itemsRaw : json_decode($itemsRaw, true);
    if (!is_array($itemsList) || empty($itemsList)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Please select at least one item to generate batch barcodes.']);
        exit;
    }

    if ($grnId > 0) {
        $srcStmt = sqlsrv_query(
            $conn,
            "SELECT g.id AS grn_id, g.grn_no, g.iqc_id, g.iqc_no, g.customer_code, c.inventory_locked FROM [dbo].[ve_grns] g LEFT JOIN [dbo].[ve_customers] c ON g.customer_code = c.customer_code WHERE g.id = ?",
            [$grnId]
        );
    } else {
        $srcStmt = sqlsrv_query(
            $conn,
            "SELECT q.id AS iqc_id, q.iqc_no, q.grn_id, q.grn_no, q.customer_code, c.inventory_locked FROM [dbo].[ve_iqc_inspections] q LEFT JOIN [dbo].[ve_customers] c ON q.customer_code = c.customer_code WHERE q.id = ?",
            [$iqcId]
        );
    }
    $iqc = $srcStmt ? sqlsrv_fetch_array($srcStmt, SQLSRV_FETCH_ASSOC) : null;
    if (!$iqc) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => 'Source GRN / IQC record not found.']);
        exit;
    }

    $datePrefix = 'BCH-' . date('Ymd') . '-';
    $seqStmt = sqlsrv_query($conn, "SELECT TOP 1 batch_barcode FROM [dbo].[ve_stock_batches] WHERE batch_barcode LIKE ? ORDER BY id DESC", ["{$datePrefix}%"]);
    $nextSeq = 1;
    if ($seqStmt && $sr = sqlsrv_fetch_array($seqStmt, SQLSRV_FETCH_ASSOC)) {
        $parts = explode('-', $sr['batch_barcode']);
        $last = end($parts);
        if (is_numeric($last)) $nextSeq = intval($last) + 1;
    }

    sqlsrv_begin_transaction($conn);
    try {
        $createdBarcodes = [];
        $invLocked = (int)($iqc['inventory_locked'] ?? 1);

        foreach ($itemsList as $it) {
            $qty = floatval($it['qty'] ?? 0);
            if ($qty <= 0) continue;

            $barcode  = sprintf("%s%03d", $datePrefix, $nextSeq++);
            $itemCode = trim($it['item_code'] ?? '');
            $itemName = trim($it['item_name'] ?? '');
            $lot      = trim($it['lot_batch_no'] ?? '');
            $binLoc   = trim($it['bin_location'] ?? 'RM-RACK-A1');
            $uom      = trim($it['uom'] ?? 'Nos');
            $exp      = !empty($it['expiry_date']) ? trim($it['expiry_date']) : null;

            $insBatch = "
                INSERT INTO [dbo].[ve_stock_batches] (
                    batch_barcode, iqc_id, iqc_no, grn_id, grn_no,
                    customer_code, inventory_locked, item_code, item_name,
                    lot_batch_no, bin_location, initial_qty, available_qty,
                    uom, fifo_date, expiry_date, batch_status, printed_count, created_by
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, GETDATE(), ?, 'in_stock', 0, ?)
            ";
            $bStmt = sqlsrv_query($conn, $insBatch, [
                $barcode, $iqc['iqc_id'] ?? null, $iqc['iqc_no'] ?? null, $iqc['grn_id'] ?? null, $iqc['grn_no'] ?? null,
                $iqc['customer_code'], $invLocked, $itemCode, $itemName,
                $lot, $binLoc, $qty, $qty, $uom, $exp, $currentUser
            ]);
            if ($bStmt === false) throw new Exception("Failed to create batch {$barcode}.");

            // Immutable Ledger Entry (PUTAWAY)
            $insLedger = "
                INSERT INTO [dbo].[ve_stock_ledger] (
                    txn_ref, txn_type, batch_barcode, customer_code,
                    item_code, item_name, bin_location, qty_in, qty_out, balance_qty,
                    uom, remarks, created_by
                ) VALUES (?, 'PUTAWAY', ?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?)
            ";
            $lStmt = sqlsrv_query($conn, $insLedger, [
                $iqc['grn_no'] ?? $iqc['iqc_no'] ?? $barcode, $barcode, $iqc['customer_code'],
                $itemCode, $itemName, $binLoc, $qty, $qty,
                $uom, "Put-away from " . ($iqc['grn_no'] ?? '') . " / " . ($iqc['iqc_no'] ?? ''), $currentUser
            ]);
            if ($lStmt === false) throw new Exception("Failed to write ledger entry for {$barcode}.");

            $createdBarcodes[] = $barcode;
        }

        sqlsrv_commit($conn);
        echo json_encode([
            'status' => true,
            'message' => count($createdBarcodes) . " Batch Barcode(s) generated & put away to RM Store.",
            'barcodes' => $createdBarcodes
        ]);
    } catch (Exception $e) {
        sqlsrv_rollback($conn);
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// --------------------------------------------------------------------------
// 5. POST: Increment Print Count
// --------------------------------------------------------------------------
if ($action === 'mark_printed') {
    $id = intval($_POST['id'] ?? 0);
    if ($id > 0) {
        sqlsrv_query($conn, "UPDATE [dbo].[ve_stock_batches] SET printed_count = printed_count + 1 WHERE id = ?", [$id]);
    }
    echo json_encode(['status' => true]);
    exit;
}

echo json_encode(['status' => false, 'message' => 'Invalid API action.']);
