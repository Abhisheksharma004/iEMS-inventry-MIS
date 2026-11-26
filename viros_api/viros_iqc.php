<?php
/**
 * iEMS - Incoming Quality Control (IQC) API Endpoint
 * Inspects Material Inwards BEFORE GRN generation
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
// 2. GET: Fetch Material Inward Items for IQC Inspection
// --------------------------------------------------------------------------
if ($action === 'inward_items') {
    $inwardId = intval($_GET['inward_id'] ?? 0);
    $inwardNo = trim($_GET['inward_no'] ?? '');
    if ($inwardId <= 0 && $inwardNo === '') {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Inward ID or Inward No is required.']);
        exit;
    }

    $whereCol = $inwardId > 0 ? 'i.id = ?' : 'UPPER(i.inward_no) = UPPER(?)';
    $whereVal = $inwardId > 0 ? $inwardId : $inwardNo;

    $hSql = "
        SELECT i.id, i.inward_no, i.customer_code, i.challan_no, i.po_number, i.inward_status,
               CONVERT(VARCHAR(10), i.inward_date, 120) AS inward_date_str, c.customer_name
        FROM [dbo].[ve_inwards] i
        LEFT JOIN [dbo].[ve_customers] c ON i.customer_code = c.customer_code
        WHERE {$whereCol}
    ";
    $hStmt = sqlsrv_query($conn, $hSql, [$whereVal]);
    $header = $hStmt ? sqlsrv_fetch_array($hStmt, SQLSRV_FETCH_ASSOC) : null;
    if (!$header) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => 'Material Inward not found.']);
        exit;
    }
    if (in_array($header['inward_status'], ['iqc_completed', 'partial_grn', 'grn_generated'])) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => "IQC already completed for {$header['inward_no']}."]);
        exit;
    }

    $iStmt = sqlsrv_query($conn, "SELECT * FROM [dbo].[ve_inward_items] WHERE inward_id = ? ORDER BY line_no ASC, id ASC", [(int)$header['id']]);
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
            q.inward_id, q.inward_no, q.grn_id, q.grn_no, q.customer_code,
            q.overall_decision, q.inspector_name, q.remarks,
            c.customer_name,
            (SELECT COUNT(*) FROM [dbo].[ve_iqc_items] qi WHERE qi.iqc_id = q.id) AS line_count,
            ISNULL((SELECT SUM(accepted_qty) FROM [dbo].[ve_iqc_items] qi WHERE qi.iqc_id = q.id), 0) AS total_accepted,
            ISNULL((SELECT SUM(rejected_qty) FROM [dbo].[ve_iqc_items] qi WHERE qi.iqc_id = q.id), 0) AS total_rejected
        FROM [dbo].[ve_iqc_inspections] q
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
            c.customer_name
        FROM [dbo].[ve_iqc_inspections] q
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

    $inwIdForGrn = intval($iqc['inward_id'] ?? 0);
    $itemSql = "
        SELECT qi.*,
               ISNULL((
                   SELECT SUM(gi.received_qty)
                   FROM [dbo].[ve_grn_items] gi
                   INNER JOIN [dbo].[ve_grns] g ON gi.grn_id = g.id
                   WHERE g.inward_id = ? AND gi.inward_item_id = qi.inward_item_id
               ), 0) AS already_grned_qty
        FROM [dbo].[ve_iqc_items] qi
        WHERE qi.iqc_id = ?
        ORDER BY qi.id ASC
    ";
    $iStmt = sqlsrv_query($conn, $itemSql, [$inwIdForGrn, $id]);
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

// --------------------------------------------------------------------------
// 5. POST: Save IQC Inspection on Material Inward
// --------------------------------------------------------------------------
if ($action === 'save') {
    $iqcId     = intval($_POST['iqcId'] ?? 0);
    $iqcNo     = trim($_POST['iqcNo'] ?? '');
    $iqcDate   = trim($_POST['iqcDate'] ?? date('Y-m-d'));
    $inwardId  = intval($_POST['iqcInwardId'] ?? 0);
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
        $inwardId = intval($existingIqc['inward_id'] ?? $inwardId);
        $iqcNo = $existingIqc['iqc_no'];
    }

    if ($inwardId <= 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Please select a Material Inward to inspect.']);
        exit;
    }
    if (empty($itemsList)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'No line items found for IQC.']);
        exit;
    }

    $inwStmt = sqlsrv_query($conn, "SELECT * FROM [dbo].[ve_inwards] WHERE id = ?", [$inwardId]);
    $inw = $inwStmt ? sqlsrv_fetch_array($inwStmt, SQLSRV_FETCH_ASSOC) : null;
    if (!$inw) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => 'Selected Material Inward not found.']);
        exit;
    }
    if ($iqcId === 0 && in_array($inw['inward_status'], ['iqc_completed', 'partial_grn', 'grn_generated'])) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => "IQC already completed for {$inw['inward_no']}."]);
        exit;
    }

    if (empty($iqcNo)) {
        $stmt = sqlsrv_query($conn, "SELECT TOP 1 iqc_no FROM [dbo].[ve_iqc_inspections] WHERE iqc_no LIKE 'IQC-%' ORDER BY id DESC");
        $nextNum = 1;
        if ($stmt && $r = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
            if (preg_match('/IQC-(\d+)/', $r['iqc_no'], $m)) $nextNum = intval($m[1]) + 1;
        }
        $iqcNo = sprintf('IQC-%03d', $nextNum);
    }

    // Compute overall decision
    $decisions = array_map(fn($x) => strtolower(trim($x['decision'] ?? 'pass')), $itemsList);
    $uniqueDec = array_unique($decisions);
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
            // Update / Resolve Hold on submitted IQC items first
            $updItemSql = "
                UPDATE [dbo].[ve_iqc_items]
                SET sample_checked_qty = ?, accepted_qty = ?, rejected_qty = ?,
                    decision = ?, rejection_reason = ?, visual_check = ?, solderability_check = ?
                WHERE id = ? AND iqc_id = ?
            ";
            foreach ($itemsList as $it) {
                $iqcItemId = intval($it['iqc_item_id'] ?? 0);
                $inwItemId = intval($it['inward_item_id'] ?? 0);
                $recQty    = floatval($it['received_qty'] ?? 0);
                $sampleQty = floatval($it['sample_checked_qty'] ?? 0);
                $accQty    = floatval($it['accepted_qty'] ?? $recQty);
                $rejQty    = floatval($it['rejected_qty'] ?? max(0, $recQty - $accQty));
                $dec       = strtolower(trim($it['decision'] ?? 'pass'));

                // Protect already GRN'd quantity
                $gStmt = sqlsrv_query($conn, "
                    SELECT ISNULL(SUM(gi.received_qty), 0) AS grned
                    FROM [dbo].[ve_grn_items] gi
                    INNER JOIN [dbo].[ve_grns] g ON gi.grn_id = g.id
                    WHERE g.inward_id = ? AND gi.inward_item_id = ?
                ", [$inwardId, $inwItemId]);
                $grned = ($gStmt && $gr = sqlsrv_fetch_array($gStmt, SQLSRV_FETCH_ASSOC)) ? floatval($gr['grned']) : 0;
                if ($grned > 0 && $accQty < $grned) {
                    throw new Exception("Item {$it['item_code']} already has {$grned} qty in GRN; accepted qty cannot be less than {$grned}.");
                }

                $uStmt = sqlsrv_query($conn, $updItemSql, [
                    $sampleQty, $accQty, $rejQty, $dec,
                    trim($it['rejection_reason'] ?? ''),
                    trim($it['visual_check'] ?? 'OK'),
                    trim($it['solderability_check'] ?? 'OK'),
                    $iqcItemId, $iqcId
                ]);
                if ($uStmt === false) throw new Exception('Failed to update IQC line item.');
            }

            // Recompute overall_decision across ALL items in this IQC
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

            $updSql = "
                UPDATE [dbo].[ve_iqc_inspections]
                SET iqc_date = ?, overall_decision = ?, inspector_name = ?, remarks = ?
                WHERE id = ?
            ";
            $updStmt = sqlsrv_query($conn, $updSql, [
                $iqcDate, $overall, $inspector ?: $currentUser, $remarks, $iqcId
            ]);
            if ($updStmt === false) {
                throw new Exception('Failed to update IQC Inspection.');
            }
        } else {
            $dupStmt = sqlsrv_query($conn, "SELECT id FROM [dbo].[ve_iqc_inspections] WHERE iqc_no = ?", [$iqcNo]);
            if ($dupStmt && sqlsrv_has_rows($dupStmt)) {
                throw new Exception("Duplicate IQC No: {$iqcNo} already exists.");
            }

            $insSql = "
                INSERT INTO [dbo].[ve_iqc_inspections] (
                    iqc_no, iqc_date, inward_id, inward_no, customer_code,
                    overall_decision, inspector_name, remarks
                ) OUTPUT INSERTED.id
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ";
            $insStmt = sqlsrv_query($conn, $insSql, [
                $iqcNo, $iqcDate, $inwardId, $inw['inward_no'], $inw['customer_code'],
                $overall, $inspector ?: $currentUser, $remarks
            ]);
            if ($insStmt === false || !($iqcRow = sqlsrv_fetch_array($insStmt, SQLSRV_FETCH_ASSOC))) {
                throw new Exception('Failed to save IQC Inspection.');
            }
            $iqcId = (int)$iqcRow['id'];

            $itemSql = "
                INSERT INTO [dbo].[ve_iqc_items] (
                    iqc_id, inward_item_id, item_code, item_name, item_category, mpn,
                    lot_batch_no, reel_count, received_qty, sample_checked_qty, accepted_qty, rejected_qty,
                    uom, decision, rejection_reason, visual_check, solderability_check
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ";
            foreach ($itemsList as $it) {
                $inwItemId = intval($it['inward_item_id'] ?? 0);
                $recQty    = floatval($it['received_qty'] ?? 0);
                $sampleQty = floatval($it['sample_checked_qty'] ?? 0);
                $accQty    = floatval($it['accepted_qty'] ?? $recQty);
                $rejQty    = floatval($it['rejected_qty'] ?? max(0, $recQty - $accQty));
                $dec       = strtolower(trim($it['decision'] ?? 'pass'));

                $iStmt = sqlsrv_query($conn, $itemSql, [
                    $iqcId,
                    $inwItemId,
                    trim($it['item_code'] ?? ''),
                    trim($it['item_name'] ?? ''),
                    trim($it['item_category'] ?? 'Component'),
                    trim($it['mpn'] ?? ''),
                    trim($it['lot_batch_no'] ?? ''),
                    max(1, intval($it['reel_count'] ?? 1)),
                    $recQty,
                    $sampleQty,
                    $accQty,
                    $rejQty,
                    trim($it['uom'] ?? 'Nos'),
                    $dec,
                    trim($it['rejection_reason'] ?? ''),
                    trim($it['visual_check'] ?? 'OK'),
                    trim($it['solderability_check'] ?? 'OK')
                ]);
                if ($iStmt === false) throw new Exception('Failed to save IQC line item.');
            }
        }

        // Recompute Inward status based on IQC decisions & any already-generated GRNs
        $sumStmt = sqlsrv_query($conn, "
            SELECT
                ISNULL(SUM(CASE WHEN decision IN ('pass', 'hold') THEN accepted_qty ELSE 0 END), 0) AS total_acc,
                ISNULL(SUM(CASE WHEN decision = 'hold' THEN 1 ELSE 0 END), 0) AS hold_cnt,
                ISNULL(SUM(CASE WHEN decision <> 'fail' THEN 1 ELSE 0 END), 0) AS non_fail_cnt
            FROM [dbo].[ve_iqc_items] WHERE iqc_id = ?
        ", [$iqcId]);
        $sumRow = ($sumStmt && $sr = sqlsrv_fetch_array($sumStmt, SQLSRV_FETCH_ASSOC)) ? $sr : ['total_acc' => 0, 'hold_cnt' => 0, 'non_fail_cnt' => 0];

        $grnSumStmt = sqlsrv_query($conn, "
            SELECT ISNULL(SUM(gi.received_qty), 0) AS grned_qty
            FROM [dbo].[ve_grn_items] gi
            INNER JOIN [dbo].[ve_grns] g ON gi.grn_id = g.id
            WHERE g.inward_id = ?
        ", [$inwardId]);
        $grnedQty = ($grnSumStmt && $gr = sqlsrv_fetch_array($grnSumStmt, SQLSRV_FETCH_ASSOC)) ? floatval($gr['grned_qty']) : 0;

        $totalAcc = floatval($sumRow['total_acc']);
        $holdCnt  = intval($sumRow['hold_cnt']);
        $nonFail  = intval($sumRow['non_fail_cnt']);

        if ($nonFail === 0 && $grnedQty <= 0.0001) {
            $newInwStatus = 'iqc_failed';
        } elseif ($holdCnt === 0 && ($totalAcc - $grnedQty) <= 0.0001) {
            $newInwStatus = 'grn_generated';
        } elseif ($grnedQty > 0.0001) {
            $newInwStatus = 'partial_grn';
        } else {
            $newInwStatus = 'iqc_completed';
        }
        sqlsrv_query($conn, "UPDATE [dbo].[ve_inwards] SET inward_status = ?, updated_at = GETDATE() WHERE id = ?", [$newInwStatus, $inwardId]);

        sqlsrv_commit($conn);
        $msg = ($newInwStatus === 'iqc_failed')
            ? "IQC {$iqcNo} marked FAILED. {$inw['inward_no']} is blocked from GRN."
            : ($newInwStatus === 'grn_generated'
                ? "IQC {$iqcNo} updated ({$overall}). {$inw['inward_no']} is now fully completed."
                : "IQC {$iqcNo} saved ({$overall}). {$inw['inward_no']} is ready for GRN!");
        echo json_encode(['status' => true, 'message' => $msg, 'id' => $iqcId]);
    } catch (Exception $e) {
        sqlsrv_rollback($conn);
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// --------------------------------------------------------------------------
// 6. POST: Delete IQC Inspection (Only if GRN not generated yet)
// --------------------------------------------------------------------------
if ($action === 'delete') {
    $id = intval($_POST['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'IQC ID is required.']);
        exit;
    }

    $chk = sqlsrv_query($conn, "SELECT iqc_no, inward_id FROM [dbo].[ve_iqc_inspections] WHERE id = ?", [$id]);
    $row = $chk ? sqlsrv_fetch_array($chk, SQLSRV_FETCH_ASSOC) : null;
    if (!$row) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => 'IQC record not found.']);
        exit;
    }

    if ($row['inward_id']) {
        $gChk = sqlsrv_query($conn, "SELECT id FROM [dbo].[ve_grns] WHERE inward_id = ?", [$row['inward_id']]);
        if ($gChk && sqlsrv_has_rows($gChk)) {
            http_response_code(400);
            echo json_encode(['status' => false, 'message' => 'Cannot delete IQC after GRN has been generated.']);
            exit;
        }
    }

    sqlsrv_query($conn, "DELETE FROM [dbo].[ve_iqc_items] WHERE iqc_id = ?", [$id]);
    sqlsrv_query($conn, "DELETE FROM [dbo].[ve_iqc_inspections] WHERE id = ?", [$id]);
    if ($row['inward_id']) {
        sqlsrv_query($conn, "UPDATE [dbo].[ve_inwards] SET inward_status = 'pending_iqc', updated_at = GETDATE() WHERE id = ?", [$row['inward_id']]);
    }

    echo json_encode(['status' => true, 'message' => "IQC {$row['iqc_no']} deleted and Inward reopened for IQC."]);
    exit;
}

echo json_encode(['status' => false, 'message' => 'Invalid API action.']);
