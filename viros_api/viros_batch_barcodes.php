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
$currentUser = $_SESSION['user_name'] ?? $_SESSION['full_name'] ?? $_SESSION['username'] ?? 'Store';

// --------------------------------------------------------------------------
// 1. GET: Fetch IQC Items Ready for Batch Barcode & Put-away
// --------------------------------------------------------------------------
if ($action === 'iqc_items') {
    $iqcId    = intval($_GET['iqc_id'] ?? 0);
    $inwardNo = trim($_GET['inward_no'] ?? '');

    if ($iqcId <= 0 && $inwardNo === '') {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Inward No or IQC ID is required.']);
        exit;
    }

    if ($inwardNo !== '') {
        $inwStmt = sqlsrv_query($conn, "SELECT id, inward_no, inward_status FROM [dbo].[ve_inwards] WHERE UPPER(inward_no) = UPPER(?)", [$inwardNo]);
        $inwRow = $inwStmt ? sqlsrv_fetch_array($inwStmt, SQLSRV_FETCH_ASSOC) : null;
        if (!$inwRow) {
            http_response_code(404);
            echo json_encode(['status' => false, 'message' => "Material Inward '{$inwardNo}' not found."]);
            exit;
        }
        $st = strtolower($inwRow['inward_status'] ?? 'pending_iqc');
        if ($st === 'pending_iqc' || $st === 'received') {
            http_response_code(400);
            echo json_encode(['status' => false, 'message' => "IQC is not completed yet for {$inwRow['inward_no']}."]);
            exit;
        }
        if ($st === 'iqc_failed') {
            http_response_code(400);
            echo json_encode(['status' => false, 'message' => "IQC failed for {$inwRow['inward_no']}. Cannot generate batch barcodes."]);
            exit;
        }
        $qLookup = sqlsrv_query($conn, "SELECT TOP 1 id FROM [dbo].[ve_iqc_inspections] WHERE inward_id = ? ORDER BY id DESC", [(int)$inwRow['id']]);
        $qRow = $qLookup ? sqlsrv_fetch_array($qLookup, SQLSRV_FETCH_ASSOC) : null;
        if (!$qRow) {
            http_response_code(400);
            echo json_encode(['status' => false, 'message' => "IQC inspection not completed yet for {$inwRow['inward_no']}."]);
            exit;
        }
        $iqcId = (int)$qRow['id'];
    }

    $hSql = "
        SELECT q.id, q.iqc_no, q.inward_id, q.inward_no, q.overall_decision, q.customer_code, c.customer_name, c.inventory_locked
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
    if (strtolower($header['overall_decision'] ?? '') === 'fail') {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => "IQC failed for " . ($header['inward_no'] ?: $header['iqc_no']) . ". Cannot generate batch barcodes."]);
        exit;
    }

    $iStmt = sqlsrv_query(
        $conn,
        "SELECT qi.id, qi.item_code, qi.item_name, qi.lot_batch_no,
                (qi.accepted_qty - ISNULL((
                    SELECT SUM(b.initial_qty)
                    FROM [dbo].[ve_stock_batches] b
                    WHERE b.iqc_id = qi.iqc_id AND b.item_code = qi.item_code AND ISNULL(b.lot_batch_no, '') = ISNULL(qi.lot_batch_no, '')
                ), 0)) AS accepted_qty,
                qi.uom
         FROM [dbo].[ve_iqc_items] qi
         WHERE qi.iqc_id = ? AND qi.decision IN ('pass', 'hold')
           AND (qi.accepted_qty - ISNULL((
               SELECT SUM(b.initial_qty)
               FROM [dbo].[ve_stock_batches] b
               WHERE b.iqc_id = qi.iqc_id AND b.item_code = qi.item_code AND ISNULL(b.lot_batch_no, '') = ISNULL(qi.lot_batch_no, '')
           ), 0)) > 0.0001
         ORDER BY qi.id ASC",
        [$iqcId]
    );
    $items = [];
    if ($iStmt) {
        while ($r = sqlsrv_fetch_array($iStmt, SQLSRV_FETCH_ASSOC)) {
            $items[] = $r;
        }
    }
    if (empty($items)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => "Batch barcodes already generated for all IQC-accepted items of " . ($header['inward_no'] ?: $header['iqc_no']) . "."]);
        exit;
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
// 3b. GET: All Batches for an Inward / IQC (for Grouped View & Print All)
// --------------------------------------------------------------------------
if ($action === 'inward_batches') {
    $iqcId    = intval($_GET['iqc_id'] ?? 0);
    $inwardNo = trim($_GET['inward_no'] ?? '');

    if ($iqcId > 0) {
        $sql = "
            SELECT b.*, CONVERT(VARCHAR(19), b.fifo_date, 120) AS fifo_date_str,
                   q.inward_no, c.customer_name
            FROM [dbo].[ve_stock_batches] b
            LEFT JOIN [dbo].[ve_iqc_inspections] q ON b.iqc_id = q.id
            LEFT JOIN [dbo].[ve_customers] c ON b.customer_code = c.customer_code
            WHERE b.iqc_id = ?
            ORDER BY b.id ASC
        ";
        $stmt = sqlsrv_query($conn, $sql, [$iqcId]);
    } else {
        $sql = "
            SELECT b.*, CONVERT(VARCHAR(19), b.fifo_date, 120) AS fifo_date_str,
                   q.inward_no, c.customer_name
            FROM [dbo].[ve_stock_batches] b
            LEFT JOIN [dbo].[ve_iqc_inspections] q ON b.iqc_id = q.id
            LEFT JOIN [dbo].[ve_customers] c ON b.customer_code = c.customer_code
            WHERE q.inward_no = ? OR b.iqc_no = ? OR b.batch_barcode = ?
            ORDER BY b.id ASC
        ";
        $stmt = sqlsrv_query($conn, $sql, [$inwardNo, $inwardNo, $inwardNo]);
    }

    $batches = [];
    if ($stmt) {
        while ($r = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
            $batches[] = $r;
        }
    }
    if (empty($batches)) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => 'No batches found for this Inward.']);
        exit;
    }

    $first = $batches[0];
    $totalInit = 0;
    $totalAvail = 0;
    foreach ($batches as $b) {
        $totalInit += floatval($b['initial_qty'] ?? 0);
        $totalAvail += floatval($b['available_qty'] ?? 0);
    }

    echo json_encode([
        'status' => true,
        'data' => [
            'inward_no' => $first['inward_no'] ?: $first['iqc_no'] ?: $first['batch_barcode'],
            'iqc_id' => $first['iqc_id'],
            'customer_code' => $first['customer_code'],
            'customer_name' => $first['customer_name'],
            'inventory_locked' => $first['inventory_locked'],
            'total_initial_qty' => $totalInit,
            'total_available_qty' => $totalAvail,
            'batches' => $batches
        ]
    ]);
    exit;
}

// --------------------------------------------------------------------------
// 4. POST: Generate Batch Barcodes & Put-away to RM Store + Ledger Entry
// --------------------------------------------------------------------------
if ($action === 'generate') {
    $iqcId     = intval($_POST['iqcId'] ?? 0);
    $itemsRaw  = $_POST['items'] ?? '[]';
    $itemsList = is_array($itemsRaw) ? $itemsRaw : json_decode($itemsRaw, true);
    if (!is_array($itemsList) || empty($itemsList)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Please select at least one item to generate batch barcodes.']);
        exit;
    }

    $srcStmt = sqlsrv_query(
        $conn,
        "SELECT q.id AS iqc_id, q.iqc_no, q.inward_id, q.inward_no, q.customer_code, c.inventory_locked FROM [dbo].[ve_iqc_inspections] q LEFT JOIN [dbo].[ve_customers] c ON q.customer_code = c.customer_code WHERE q.id = ?",
        [$iqcId]
    );
    $iqc = $srcStmt ? sqlsrv_fetch_array($srcStmt, SQLSRV_FETCH_ASSOC) : null;
    if (!$iqc) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => 'Source IQC record not found.']);
        exit;
    }

    $datePrefix = date('mY'); // MMYYYY (e.g. 112026)
    $seqStmt = sqlsrv_query($conn, "SELECT TOP 1 batch_barcode FROM [dbo].[ve_stock_batches] WHERE batch_barcode LIKE ? AND LEN(batch_barcode) >= 9 ORDER BY id DESC", ["{$datePrefix}%"]);
    $nextSeq = 1;
    if ($seqStmt && $sr = sqlsrv_fetch_array($seqStmt, SQLSRV_FETCH_ASSOC)) {
        $tail = substr($sr['batch_barcode'], 6);
        if (is_numeric($tail)) $nextSeq = intval($tail) + 1;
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
            $binLoc   = trim($it['bin_location'] ?? '') ?: 'UNASSIGNED';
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
                $iqc['inward_no'] ?? $iqc['iqc_no'] ?? $barcode, $barcode, $iqc['customer_code'],
                $itemCode, $itemName, $binLoc, $qty, $qty,
                $uom, "Put-away from " . ($iqc['inward_no'] ?? $iqc['iqc_no'] ?? ''), $currentUser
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
