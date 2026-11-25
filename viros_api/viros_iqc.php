<?php
/**
 * iEMS - Incoming Quality Control (IQC) API Endpoint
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
$currentUser = $_SESSION['full_name'] ?? $_SESSION['username'] ?? 'QC Inspector';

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
// 2. GET: Fetch GRN Items for IQC Inspection
// --------------------------------------------------------------------------
if ($action === 'grn_items') {
    $grnId = intval($_GET['grn_id'] ?? 0);
    if ($grnId <= 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'GRN ID is required.']);
        exit;
    }

    $hSql = "
        SELECT g.id, g.grn_no, g.customer_code, g.inward_no, g.challan_no, c.customer_name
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

    $iStmt = sqlsrv_query($conn, "SELECT * FROM [dbo].[ve_grn_items] WHERE grn_id = ? ORDER BY line_no ASC, id ASC", [$grnId]);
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
            q.grn_id, q.grn_no, q.customer_code, q.overall_decision, q.inspector_name, q.remarks,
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

    $iStmt = sqlsrv_query($conn, "SELECT * FROM [dbo].[ve_iqc_items] WHERE iqc_id = ? ORDER BY id ASC", [$id]);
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
// 5. POST: Save IQC Inspection
// --------------------------------------------------------------------------
if ($action === 'save') {
    $iqcNo     = trim($_POST['iqcNo'] ?? '');
    $iqcDate   = trim($_POST['iqcDate'] ?? date('Y-m-d'));
    $grnId     = intval($_POST['iqcGrnId'] ?? 0);
    $inspector = trim($_POST['iqcInspector'] ?? $currentUser);
    $remarks   = trim($_POST['iqcRemarks'] ?? '');
    $itemsRaw  = $_POST['items'] ?? '[]';
    $itemsList = is_array($itemsRaw) ? $itemsRaw : json_decode($itemsRaw, true);
    if (!is_array($itemsList)) $itemsList = [];

    if ($grnId <= 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Please select a GRN to inspect.']);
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
    if ($grn['grn_status'] === 'iqc_completed') {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => "IQC already completed for {$grn['grn_no']}."]);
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
            $grnItemId = intval($it['grn_item_id'] ?? 0);
            $recQty    = floatval($it['received_qty'] ?? 0);
            $sampleQty = floatval($it['sample_checked_qty'] ?? 0);
            $accQty    = floatval($it['accepted_qty'] ?? $recQty);
            $rejQty    = floatval($it['rejected_qty'] ?? max(0, $recQty - $accQty));
            $dec       = strtolower(trim($it['decision'] ?? 'pass'));

            $iStmt = sqlsrv_query($conn, $itemSql, [
                $iqcId,
                $grnItemId,
                trim($it['item_code'] ?? ''),
                trim($it['item_name'] ?? ''),
                trim($it['lot_batch_no'] ?? ''),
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

            if ($grnItemId > 0) {
                sqlsrv_query($conn, "UPDATE [dbo].[ve_grn_items] SET iqc_status = ? WHERE id = ?", [$dec, $grnItemId]);
            }
        }

        // Mark GRN as iqc_completed
        sqlsrv_query($conn, "UPDATE [dbo].[ve_grns] SET grn_status = 'iqc_completed', updated_at = GETDATE() WHERE id = ?", [$grnId]);

        sqlsrv_commit($conn);
        echo json_encode([
            'status' => true,
            'message' => "IQC {$iqcNo} saved ({$overall}). {$grn['grn_no']} is now ready for Batch Barcode & Put-away.",
            'id' => $iqcId
        ]);
    } catch (Exception $e) {
        sqlsrv_rollback($conn);
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// --------------------------------------------------------------------------
// 6. POST: Delete IQC Inspection (Reopens GRN)
// --------------------------------------------------------------------------
if ($action === 'delete') {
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

    sqlsrv_query($conn, "DELETE FROM [dbo].[ve_iqc_items] WHERE iqc_id = ?", [$id]);
    sqlsrv_query($conn, "DELETE FROM [dbo].[ve_iqc_inspections] WHERE id = ?", [$id]);
    sqlsrv_query($conn, "UPDATE [dbo].[ve_grn_items] SET iqc_status = 'pending' WHERE grn_id = ?", [$row['grn_id']]);
    sqlsrv_query($conn, "UPDATE [dbo].[ve_grns] SET grn_status = 'pending_iqc', updated_at = GETDATE() WHERE id = ?", [$row['grn_id']]);

    echo json_encode(['status' => true, 'message' => "IQC {$row['iqc_no']} deleted and GRN reopened for inspection."]);
    exit;
}

echo json_encode(['status' => false, 'message' => 'Invalid API action.']);
