<?php
/**
 * iEMS - Incoming Quality Control (IQC) API Endpoint
 * Inspects GRNs (Packet/Reel/Box batches) and unlocks/rejects stock for FIFO Requisition
 * File: viros_api/viros_iqc.php
 */

if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

header('Content-Type: application/json; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');

require_once __DIR__ . '/../viros_config/viros_db.php';

$action = $_GET['action'] ?? $_POST['action'] ?? '';
$currentUser = $_SESSION['user_name'] ?? $_SESSION['full_name'] ?? $_SESSION['username'] ?? 'QC Inspector';

// --------------------------------------------------------------------------
// 1. GET: Next IQC No
// --------------------------------------------------------------------------
if ($action === 'next_code') {
    $sql = "SELECT TOP 1 iqc_no FROM [dbo].[ve_iqc_inspections] WHERE iqc_no LIKE 'IQC-%' ORDER BY id DESC";
    $stmt = sqlsrv_query($conn, $sql);
    $nextNum = 1;
    if ($stmt && $row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
        if (preg_match('/IQC-(\d+)/', $row['iqc_no'], $m)) {
            $nextNum = intval($m[1]) + 1;
        }
    }
    echo json_encode(['status' => true, 'next_code' => sprintf('IQC-%03d', $nextNum)]);
    exit;
}

// --------------------------------------------------------------------------
// 2. GET: Fetch GRN Items (grouped from ve_grn_packets) for IQC Inspection
// --------------------------------------------------------------------------
if ($action === 'grn_items') {
    $grnId = intval($_GET['grn_id'] ?? 0);
    $grnNo = trim($_GET['grn_no'] ?? '');
    if ($grnId <= 0 && $grnNo === '') {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'GRN ID or GRN No is required.']);
        exit;
    }

    $whereCol = $grnId > 0 ? 'g.id = ?' : 'UPPER(g.grn_no) = UPPER(?)';
    $whereVal = $grnId > 0 ? $grnId : $grnNo;

    $hSql = "
        SELECT g.id, g.grn_no, g.inward_id, g.inward_no, g.customer_code, g.challan_no, g.po_number, g.grn_status,
               CONVERT(VARCHAR(10), g.grn_date, 120) AS grn_date_str, c.customer_name
        FROM [dbo].[ve_grns] g
        LEFT JOIN [dbo].[ve_customers] c ON g.customer_code = c.customer_code
        WHERE {$whereCol}
    ";
    $hStmt = sqlsrv_query($conn, $hSql, [$whereVal]);
    $header = $hStmt ? sqlsrv_fetch_array($hStmt, SQLSRV_FETCH_ASSOC) : null;
    if (!$header) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => 'GRN not found.']);
        exit;
    }

    $chkStmt = sqlsrv_query($conn, "SELECT TOP 1 iqc_no FROM [dbo].[ve_iqc_inspections] WHERE grn_id = ?", [(int)$header['id']]);
    $chkRow = $chkStmt ? sqlsrv_fetch_array($chkStmt, SQLSRV_FETCH_ASSOC) : null;
    if ($chkRow) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => "IQC ({$chkRow['iqc_no']}) already completed for {$header['grn_no']}."]);
        exit;
    }

    $iStmt = sqlsrv_query($conn, "
        SELECT MIN(p.id) AS grn_item_id,
               p.item_code,
               p.item_name,
               ISNULL(p.mpn, '') AS mpn,
               ISNULL(p.batch_code, '') AS lot_batch_no,
               COUNT(*) AS reel_count,
               SUM(p.packet_qty) AS received_qty,
               p.uom
        FROM [dbo].[ve_grn_packets] p
        WHERE p.grn_id = ?
        GROUP BY p.item_code, p.item_name, ISNULL(p.mpn, ''), ISNULL(p.batch_code, ''), p.uom
        ORDER BY MIN(p.line_no) ASC, MIN(p.id) ASC
    ", [(int)$header['id']]);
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
// 3. GET: List IQC Inspections
// --------------------------------------------------------------------------
if ($action === 'list') {
    $sql = "
        SELECT 
            q.id, q.iqc_no,
            CONVERT(VARCHAR(10), q.iqc_date, 120) AS iqc_date,
            q.grn_id, q.grn_no, g.inward_no, g.challan_no, q.customer_code,
            q.overall_decision, q.inspector_name, q.remarks,
            c.customer_name,
            (SELECT COUNT(*) FROM [dbo].[ve_iqc_items] qi WHERE qi.iqc_id = q.id) AS line_count,
            ISNULL((SELECT SUM(accepted_qty) FROM [dbo].[ve_iqc_items] qi WHERE qi.iqc_id = q.id), 0) AS total_accepted,
            ISNULL((SELECT SUM(rejected_qty) FROM [dbo].[ve_iqc_items] qi WHERE qi.iqc_id = q.id), 0) AS total_rejected
        FROM [dbo].[ve_iqc_inspections] q
        LEFT JOIN [dbo].[ve_grns] g ON q.grn_id = g.id
        LEFT JOIN [dbo].[ve_customers] c ON q.customer_code = c.customer_code
        ORDER BY q.id DESC
    ";
    $stmt = sqlsrv_query($conn, $sql);
    if ($stmt === false) {
        http_response_code(500);
        echo json_encode(['status' => false, 'message' => 'Failed to fetch IQC inspections.']);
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
// 4. GET: Single IQC Details
// --------------------------------------------------------------------------
if ($action === 'get') {
    $id = intval($_GET['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'IQC ID is required.']);
        exit;
    }

    $sql = "
        SELECT 
            q.*,
            CONVERT(VARCHAR(10), q.iqc_date, 120) AS iqc_date_str,
            g.inward_id, g.inward_no, g.challan_no,
            c.customer_name
        FROM [dbo].[ve_iqc_inspections] q
        LEFT JOIN [dbo].[ve_grns] g ON q.grn_id = g.id
        LEFT JOIN [dbo].[ve_customers] c ON q.customer_code = c.customer_code
        WHERE q.id = ?
    ";
    $stmt = sqlsrv_query($conn, $sql, [$id]);
    $iqc = $stmt ? sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC) : null;
    if (!$iqc) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => 'IQC record not found.']);
        exit;
    }

    $itemSql = "
        SELECT qi.*,
               ISNULL((
                   SELECT SUM(b.initial_qty - b.available_qty)
                   FROM [dbo].[ve_stock_batches] b
                   WHERE b.iqc_id = qi.iqc_id AND b.item_code = qi.item_code AND ISNULL(b.lot_batch_no, '') = ISNULL(qi.lot_batch_no, '') AND b.batch_status = 'in_stock'
               ), 0) AS already_issued_qty
        FROM [dbo].[ve_iqc_items] qi
        WHERE qi.iqc_id = ?
        ORDER BY qi.id ASC
    ";
    $iStmt = sqlsrv_query($conn, $itemSql, [$id]);
    $lines = [];
    if ($iStmt) {
        while ($lr = sqlsrv_fetch_array($iStmt, SQLSRV_FETCH_ASSOC)) {
            $lines[] = $lr;
        }
    }
    $iqc['items'] = $lines;

    echo json_encode(['status' => true, 'data' => $iqc]);
    exit;
}

// Helper: Sync GRN Stock Batches after IQC decision (Strict QC Gate)
function syncStockBatchesForIqcItem($conn, $grnId, $iqcId, $iqcNo, $customerCode, $itemCode, $itemName, $lotBatch, $accQty, $rejQty, $dec, $uom, $user) {
    $bStmt = sqlsrv_query($conn, "
        SELECT id, batch_barcode, bin_location, initial_qty, available_qty
        FROM [dbo].[ve_stock_batches]
        WHERE grn_id = ? AND item_code = ? AND ISNULL(lot_batch_no, '') = ISNULL(?, '')
        ORDER BY id DESC
    ", [$grnId, $itemCode, $lotBatch]);

    $batches = [];
    while ($bStmt && $br = sqlsrv_fetch_array($bStmt, SQLSRV_FETCH_ASSOC)) {
        $batches[] = $br;
    }
    if (empty($batches)) return;

    if ($dec === 'hold') {
        foreach ($batches as $b) {
            sqlsrv_query($conn, "UPDATE [dbo].[ve_stock_batches] SET iqc_id = ?, iqc_no = ?, batch_status = 'iqc_hold' WHERE id = ?", [$iqcId, $iqcNo, (int)$b['id']]);
        }
        return;
    }

    if ($dec === 'fail' || $accQty <= 0) {
        foreach ($batches as $b) {
            $init = floatval($b['initial_qty']);
            sqlsrv_query($conn, "UPDATE [dbo].[ve_stock_batches] SET iqc_id = ?, iqc_no = ?, available_qty = 0, batch_status = 'rejected' WHERE id = ?", [$iqcId, $iqcNo, (int)$b['id']]);
            sqlsrv_query($conn, "
                INSERT INTO [dbo].[ve_stock_ledger]
                    (txn_ref, txn_type, batch_barcode, customer_code, item_code, item_name, bin_location, qty_in, qty_out, balance_qty, uom, remarks, created_by)
                VALUES (?, 'IQC_REJ', ?, ?, ?, ?, ?, 0, ?, 0, ?, 'IQC Failed / Rejected', ?)
            ", [$iqcNo, $b['batch_barcode'], $customerCode, $itemCode, $itemName, $b['bin_location'], $init, $uom, $user]);
        }
        return;
    }

    // Pass / Partial: deduct rejected_qty from the last batches, unlock remaining as in_stock
    $remRej = max(0.0, floatval($rejQty));
    foreach ($batches as $b) {
        $init = floatval($b['initial_qty']);
        $deduct = min($init, $remRej);
        $newAvail = max(0.0, round($init - $deduct, 4));
        $remRej = max(0.0, round($remRej - $deduct, 4));
        $newStatus = ($newAvail > 0) ? 'in_stock' : 'rejected';

        sqlsrv_query($conn, "
            UPDATE [dbo].[ve_stock_batches]
            SET iqc_id = ?, iqc_no = ?, available_qty = ?, batch_status = ?
            WHERE id = ?
        ", [$iqcId, $iqcNo, $newAvail, $newStatus, (int)$b['id']]);

        if ($deduct > 0) {
            sqlsrv_query($conn, "
                INSERT INTO [dbo].[ve_stock_ledger]
                    (txn_ref, txn_type, batch_barcode, customer_code, item_code, item_name, bin_location, qty_in, qty_out, balance_qty, uom, remarks, created_by)
                VALUES (?, 'IQC_REJ', ?, ?, ?, ?, ?, 0, ?, ?, ?, 'IQC Partial Rejection', ?)
            ", [$iqcNo, $b['batch_barcode'], $customerCode, $itemCode, $itemName, $b['bin_location'], $deduct, $newAvail, $uom, $user]);
        }
    }
}

// --------------------------------------------------------------------------
// 5. POST: Save IQC Inspection on GRN
// --------------------------------------------------------------------------
if ($action === 'save' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $iqcId     = intval($_POST['iqcId'] ?? 0);
    $iqcNo     = trim($_POST['iqcNo'] ?? '');
    $iqcDate   = trim($_POST['iqcDate'] ?? date('Y-m-d'));
    $grnId     = intval($_POST['iqcGrnId'] ?? 0);
    $inspector = trim($_POST['iqcInspector'] ?? $currentUser);
    $remarks   = trim($_POST['iqcRemarks'] ?? '');
    $itemsRaw  = $_POST['items'] ?? '[]';
    $itemsList = is_array($itemsRaw) ? $itemsRaw : json_decode($itemsRaw, true);
    if (!is_array($itemsList)) $itemsList = [];

    $existingIqc = null;
    if ($iqcId > 0) {
        $exStmt = sqlsrv_query($conn, "SELECT * FROM [dbo].[ve_iqc_inspections] WHERE id = ?", [$iqcId]);
        $existingIqc = $exStmt ? sqlsrv_fetch_array($exStmt, SQLSRV_FETCH_ASSOC) : null;
        if (!$existingIqc) {
            http_response_code(404);
            echo json_encode(['status' => false, 'message' => 'IQC inspection record not found.']);
            exit;
        }
        $grnId = intval($existingIqc['grn_id'] ?? $grnId);
        $iqcNo = $existingIqc['iqc_no'];
    }

    if ($grnId <= 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Please select a Pending GRN to inspect.']);
        exit;
    }
    if (empty($itemsList)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'No line items found for IQC.']);
        exit;
    }

    $grnStmt = sqlsrv_query($conn, "SELECT * FROM [dbo].[ve_grns] WHERE id = ?", [$grnId]);
    $grn = $grnStmt ? sqlsrv_fetch_array($grnStmt, SQLSRV_FETCH_ASSOC) : null;
    if (!$grn) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => 'Selected GRN not found.']);
        exit;
    }

    if ($iqcId === 0) {
        $dupGrn = sqlsrv_query($conn, "SELECT TOP 1 iqc_no FROM [dbo].[ve_iqc_inspections] WHERE grn_id = ?", [$grnId]);
        if ($dupGrn && ($dr = sqlsrv_fetch_array($dupGrn, SQLSRV_FETCH_ASSOC))) {
            http_response_code(400);
            echo json_encode(['status' => false, 'message' => "IQC ({$dr['iqc_no']}) already completed for {$grn['grn_no']}."]);
            exit;
        }
    }

    if (empty($iqcNo)) {
        $stmt = sqlsrv_query($conn, "SELECT TOP 1 iqc_no FROM [dbo].[ve_iqc_inspections] WHERE iqc_no LIKE 'IQC-%' ORDER BY id DESC");
        $nextNum = 1;
        if ($stmt && $r = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
            if (preg_match('/IQC-(\d+)/', $r['iqc_no'], $m)) $nextNum = intval($m[1]) + 1;
        }
        $iqcNo = sprintf('IQC-%03d', $nextNum);
    }

    $decisions = array_map(fn($x) => strtolower(trim($x['decision'] ?? 'pass')), $itemsList);
    $uniqueDec = array_values(array_unique($decisions));
    if (count($uniqueDec) === 1) {
        $overall = $uniqueDec[0];
    } elseif (in_array('hold', $uniqueDec)) {
        $overall = 'hold';
    } else {
        $overall = 'partial';
    }

    sqlsrv_begin_transaction($conn);
    try {
        if ($iqcId > 0) {
            $updItemSql = "
                UPDATE [dbo].[ve_iqc_items]
                SET sample_checked_qty = ?, accepted_qty = ?, rejected_qty = ?,
                    decision = ?, rejection_reason = ?, visual_check = ?, solderability_check = ?
                WHERE id = ? AND iqc_id = ?
            ";
            foreach ($itemsList as $it) {
                $iqcItemId = intval($it['iqc_item_id'] ?? 0);
                $recQty    = floatval($it['received_qty'] ?? 0);
                $sampleQty = floatval($it['sample_checked_qty'] ?? 0);
                $accQty    = floatval($it['accepted_qty'] ?? $recQty);
                $rejQty    = floatval($it['rejected_qty'] ?? max(0, $recQty - $accQty));
                $dec       = strtolower(trim($it['decision'] ?? 'pass'));
                $itemCode  = trim($it['item_code'] ?? '');
                $itemName  = trim($it['item_name'] ?? $itemCode);
                $lotBatch  = trim($it['lot_batch_no'] ?? '');
                $uom       = trim($it['uom'] ?? 'Nos');

                $uStmt = sqlsrv_query($conn, $updItemSql, [
                    $sampleQty, $accQty, $rejQty, $dec,
                    trim($it['rejection_reason'] ?? ''),
                    trim($it['visual_check'] ?? 'OK'),
                    trim($it['solderability_check'] ?? 'OK'),
                    $iqcItemId, $iqcId
                ]);
                if ($uStmt === false) throw new Exception('Failed to update IQC line item.');

                syncStockBatchesForIqcItem($conn, $grnId, $iqcId, $iqcNo, $grn['customer_code'], $itemCode, $itemName, $lotBatch, $accQty, $rejQty, $dec, $uom, $inspector ?: $currentUser);
            }

            $allDecStmt = sqlsrv_query($conn, "SELECT LOWER(decision) AS dec FROM [dbo].[ve_iqc_items] WHERE iqc_id = ?", [$iqcId]);
            $allDecs = [];
            while ($allDecStmt && $dr = sqlsrv_fetch_array($allDecStmt, SQLSRV_FETCH_ASSOC)) {
                $allDecs[] = trim($dr['dec']);
            }
            $uniqAll = array_values(array_unique($allDecs));
            if (count($uniqAll) === 1) {
                $overall = $uniqAll[0];
            } elseif (in_array('hold', $uniqAll)) {
                $overall = 'hold';
            } else {
                $overall = 'partial';
            }

            $updStmt = sqlsrv_query($conn, "UPDATE [dbo].[ve_iqc_inspections] SET iqc_date = ?, overall_decision = ?, inspector_name = ?, remarks = ? WHERE id = ?", [
                $iqcDate, $overall, $inspector ?: $currentUser, $remarks, $iqcId
            ]);
            if ($updStmt === false) throw new Exception('Failed to update IQC Inspection.');
        } else {
            $dupStmt = sqlsrv_query($conn, "SELECT id FROM [dbo].[ve_iqc_inspections] WHERE iqc_no = ?", [$iqcNo]);
            if ($dupStmt && sqlsrv_has_rows($dupStmt)) {
                throw new Exception("Duplicate IQC No: {$iqcNo} already exists.");
            }

            $insSql = "
                INSERT INTO [dbo].[ve_iqc_inspections] (
                    iqc_no, iqc_date, grn_id, grn_no, customer_code,
                    overall_decision, inspector_name, remarks
                ) OUTPUT INSERTED.id
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ";
            $insStmt = sqlsrv_query($conn, $insSql, [
                $iqcNo, $iqcDate, $grnId, $grn['grn_no'], $grn['customer_code'],
                $overall, $inspector ?: $currentUser, $remarks
            ]);
            if ($insStmt === false || !($iqcRow = sqlsrv_fetch_array($insStmt, SQLSRV_FETCH_ASSOC))) {
                throw new Exception('Failed to save IQC Inspection.');
            }
            $iqcId = (int)$iqcRow['id'];

            $itemSql = "
                INSERT INTO [dbo].[ve_iqc_items] (
                    iqc_id, grn_item_id, item_code, item_name, lot_batch_no,
                    received_qty, sample_checked_qty, accepted_qty, rejected_qty,
                    uom, decision, rejection_reason, visual_check, solderability_check
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ";
            foreach ($itemsList as $it) {
                $grnItemId = !empty($it['grn_item_id']) ? intval($it['grn_item_id']) : null;
                $recQty    = floatval($it['received_qty'] ?? 0);
                $sampleQty = floatval($it['sample_checked_qty'] ?? 0);
                $accQty    = floatval($it['accepted_qty'] ?? $recQty);
                $rejQty    = floatval($it['rejected_qty'] ?? max(0, $recQty - $accQty));
                $dec       = strtolower(trim($it['decision'] ?? 'pass'));
                $itemCode  = trim($it['item_code'] ?? '');
                $itemName  = trim($it['item_name'] ?? $itemCode);
                $lotBatch  = trim($it['lot_batch_no'] ?? '');
                $uom       = trim($it['uom'] ?? 'Nos');

                $iStmt = sqlsrv_query($conn, $itemSql, [
                    $iqcId, $grnItemId, $itemCode, $itemName, $lotBatch,
                    $recQty, $sampleQty, $accQty, $rejQty,
                    $uom, $dec, trim($it['rejection_reason'] ?? ''),
                    trim($it['visual_check'] ?? 'OK'), trim($it['solderability_check'] ?? 'OK')
                ]);
                if ($iStmt === false) throw new Exception('Failed to save IQC line item.');

                syncStockBatchesForIqcItem($conn, $grnId, $iqcId, $iqcNo, $grn['customer_code'], $itemCode, $itemName, $lotBatch, $accQty, $rejQty, $dec, $uom, $inspector ?: $currentUser);
            }
        }

        // Update GRN & Inward statuses
        $newGrnStatus = ($overall === 'fail') ? 'iqc_failed' : (($overall === 'hold') ? 'iqc_hold' : 'iqc_passed');
        sqlsrv_query($conn, "UPDATE [dbo].[ve_grns] SET grn_status = ?, updated_at = GETDATE() WHERE id = ?", [$newGrnStatus, $grnId]);

        $newInwStatus = ($overall === 'fail') ? 'iqc_failed' : (($overall === 'hold') ? 'pending_iqc' : 'iqc_completed');
        if (!empty($grn['inward_id'])) {
            sqlsrv_query($conn, "UPDATE [dbo].[ve_inwards] SET inward_status = ?, updated_at = GETDATE() WHERE id = ?", [$newInwStatus, (int)$grn['inward_id']]);
        }

        sqlsrv_commit($conn);
        $msg = ($overall === 'fail')
            ? "IQC {$iqcNo} marked FAILED. {$grn['grn_no']} stock is blocked from FIFO Requisition."
            : (($overall === 'hold')
                ? "IQC {$iqcNo} placed on HOLD. Resolve hold to unlock {$grn['grn_no']} for FIFO Requisition."
                : "IQC {$iqcNo} PASSED! {$grn['grn_no']} stock is now unlocked for FIFO Material Requisition!");
        echo json_encode(['status' => true, 'message' => $msg, 'id' => $iqcId]);
    } catch (Exception $e) {
        sqlsrv_rollback($conn);
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// --------------------------------------------------------------------------
// 6. POST: Delete IQC Inspection (Only if stock hasn't been issued yet)
// --------------------------------------------------------------------------
if ($action === 'delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = intval($_POST['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'IQC ID is required.']);
        exit;
    }

    $chk = sqlsrv_query($conn, "SELECT iqc_no, grn_id FROM [dbo].[ve_iqc_inspections] WHERE id = ?", [$id]);
    $row = $chk ? sqlsrv_fetch_array($chk, SQLSRV_FETCH_ASSOC) : null;
    if (!$row) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => 'IQC record not found.']);
        exit;
    }

    $issuedChk = sqlsrv_query($conn, "SELECT id FROM [dbo].[ve_stock_batches] WHERE iqc_id = ? AND batch_status = 'in_stock' AND available_qty < initial_qty", [$id]);
    if ($issuedChk && sqlsrv_has_rows($issuedChk)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Cannot delete IQC because material has already been issued via Requisition.']);
        exit;
    }

    sqlsrv_query($conn, "DELETE FROM [dbo].[ve_stock_ledger] WHERE txn_ref = ? AND txn_type = 'IQC_REJ'", [$row['iqc_no']]);
    sqlsrv_query($conn, "UPDATE [dbo].[ve_stock_batches] SET iqc_id = NULL, iqc_no = NULL, available_qty = initial_qty, batch_status = 'pending_iqc' WHERE iqc_id = ?", [$id]);
    sqlsrv_query($conn, "DELETE FROM [dbo].[ve_iqc_items] WHERE iqc_id = ?", [$id]);
    sqlsrv_query($conn, "DELETE FROM [dbo].[ve_iqc_inspections] WHERE id = ?", [$id]);

    if (!empty($row['grn_id'])) {
        sqlsrv_query($conn, "UPDATE [dbo].[ve_grns] SET grn_status = 'generated', updated_at = GETDATE() WHERE id = ?", [(int)$row['grn_id']]);
    }

    echo json_encode(['status' => true, 'message' => "IQC {$row['iqc_no']} deleted and GRN reopened for IQC."]);
    exit;
}

echo json_encode(['status' => false, 'message' => 'Invalid API action.']);
