<?php
/**
 * iEMS - Goods Receipt Note (GRN) API Endpoint
 * File: viros_api/viros_grn.php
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
// 1. GET: Next GRN No
// --------------------------------------------------------------------------
if ($action === 'next_code') {
    $sql = "SELECT TOP 1 grn_no FROM [dbo].[ve_grns] WHERE grn_no LIKE 'GRN-%' ORDER BY id DESC";
    $stmt = sqlsrv_query($conn, $sql);
    $nextNum = 1;
    if ($stmt && $row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
        if (preg_match('/GRN-(\d+)/', $row['grn_no'], $m)) {
            $nextNum = intval($m[1]) + 1;
        }
    }
    echo json_encode(['status' => true, 'next_code' => sprintf('GRN-%03d', $nextNum)]);
    exit;
}

// --------------------------------------------------------------------------
// 2. GET: Fetch Inward Header + Items for GRN Creation
// --------------------------------------------------------------------------
if ($action === 'inward_items') {
    $inwardId = intval($_GET['inward_id'] ?? 0);
    if ($inwardId <= 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Inward ID is required.']);
        exit;
    }

    $hSql = "
        SELECT i.id, i.inward_no, i.customer_code, i.po_number, i.challan_no, c.customer_name
        FROM [dbo].[ve_inwards] i
        LEFT JOIN [dbo].[ve_customers] c ON i.customer_code = c.customer_code
        WHERE i.id = ?
    ";
    $hStmt = sqlsrv_query($conn, $hSql, [$inwardId]);
    $header = $hStmt ? sqlsrv_fetch_array($hStmt, SQLSRV_FETCH_ASSOC) : null;
    if (!$header) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => 'Inward not found.']);
        exit;
    }

    $iStmt = sqlsrv_query($conn, "SELECT * FROM [dbo].[ve_inward_items] WHERE inward_id = ? ORDER BY line_no ASC, id ASC", [$inwardId]);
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
// 3. GET: List GRNs
// --------------------------------------------------------------------------
if ($action === 'list') {
    $sql = "
        SELECT 
            g.id, g.grn_no,
            CONVERT(VARCHAR(10), g.grn_date, 120) AS grn_date,
            g.inward_id, g.inward_no, g.customer_code, g.po_number, g.challan_no,
            g.grn_status, g.received_by, g.remarks,
            c.customer_name,
            (SELECT COUNT(*) FROM [dbo].[ve_grn_items] gi WHERE gi.grn_id = g.id) AS line_count,
            ISNULL((SELECT SUM(reel_count) FROM [dbo].[ve_grn_items] gi WHERE gi.grn_id = g.id), 0) AS total_reels,
            ISNULL((SELECT SUM(received_qty) FROM [dbo].[ve_grn_items] gi WHERE gi.grn_id = g.id), 0) AS total_received_qty
        FROM [dbo].[ve_grns] g
        LEFT JOIN [dbo].[ve_customers] c ON g.customer_code = c.customer_code
        ORDER BY g.id DESC
    ";
    $stmt = sqlsrv_query($conn, $sql);
    if ($stmt === false) {
        http_response_code(500);
        echo json_encode(['status' => false, 'message' => 'Failed to fetch GRNs.']);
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
// 4. GET: Single GRN Details
// --------------------------------------------------------------------------
if ($action === 'get') {
    $id = intval($_GET['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'GRN ID is required.']);
        exit;
    }

    $sql = "
        SELECT 
            g.*,
            CONVERT(VARCHAR(10), g.grn_date, 120) AS grn_date_str,
            CONVERT(VARCHAR(19), g.created_at, 120) AS created_at_str,
            c.customer_name
        FROM [dbo].[ve_grns] g
        LEFT JOIN [dbo].[ve_customers] c ON g.customer_code = c.customer_code
        WHERE g.id = ?
    ";
    $stmt = sqlsrv_query($conn, $sql, [$id]);
    $grn = $stmt ? sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC) : null;
    if (!$grn) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => 'GRN not found.']);
        exit;
    }

    $iStmt = sqlsrv_query($conn, "SELECT * FROM [dbo].[ve_grn_items] WHERE grn_id = ? ORDER BY line_no ASC, id ASC", [$id]);
    $lines = [];
    if ($iStmt) {
        while ($lr = sqlsrv_fetch_array($iStmt, SQLSRV_FETCH_ASSOC)) {
            $lines[] = $lr;
        }
    }
    $grn['items'] = $lines;

    echo json_encode(['status' => true, 'data' => $grn]);
    exit;
}

// --------------------------------------------------------------------------
// 5. POST: Save / Generate GRN
// --------------------------------------------------------------------------
if ($action === 'save') {
    $grnNo    = trim($_POST['grnNo'] ?? '');
    $grnDate  = trim($_POST['grnDate'] ?? date('Y-m-d'));
    $inwardId = intval($_POST['grnInwardId'] ?? 0);
    $remarks  = trim($_POST['grnRemarks'] ?? '');
    $itemsRaw = $_POST['items'] ?? '[]';
    $itemsList = is_array($itemsRaw) ? $itemsRaw : json_decode($itemsRaw, true);
    if (!is_array($itemsList)) $itemsList = [];

    if ($inwardId <= 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Please select a Material Inward.']);
        exit;
    }
    if (empty($itemsList)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'No line items found for GRN.']);
        exit;
    }

    $inwStmt = sqlsrv_query($conn, "SELECT * FROM [dbo].[ve_inwards] WHERE id = ?", [$inwardId]);
    $inw = $inwStmt ? sqlsrv_fetch_array($inwStmt, SQLSRV_FETCH_ASSOC) : null;
    if (!$inw) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => 'Selected Material Inward not found.']);
        exit;
    }
    if ($inw['inward_status'] === 'grn_generated') {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => "GRN already generated for {$inw['inward_no']}."]);
        exit;
    }

    if (empty($grnNo)) {
        $stmt = sqlsrv_query($conn, "SELECT TOP 1 grn_no FROM [dbo].[ve_grns] WHERE grn_no LIKE 'GRN-%' ORDER BY id DESC");
        $nextNum = 1;
        if ($stmt && $r = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
            if (preg_match('/GRN-(\d+)/', $r['grn_no'], $m)) $nextNum = intval($m[1]) + 1;
        }
        $grnNo = sprintf('GRN-%03d', $nextNum);
    }

    sqlsrv_begin_transaction($conn);
    try {
        $dupStmt = sqlsrv_query($conn, "SELECT id FROM [dbo].[ve_grns] WHERE grn_no = ?", [$grnNo]);
        if ($dupStmt && sqlsrv_has_rows($dupStmt)) {
            throw new Exception("Duplicate GRN No: {$grnNo} already exists.");
        }

        $insSql = "
            INSERT INTO [dbo].[ve_grns] (
                grn_no, grn_date, inward_id, inward_no, customer_code,
                po_number, challan_no, grn_status, received_by, remarks
            ) OUTPUT INSERTED.id
            VALUES (?, ?, ?, ?, ?, ?, ?, 'pending_iqc', ?, ?)
        ";
        $insStmt = sqlsrv_query($conn, $insSql, [
            $grnNo, $grnDate, $inwardId, $inw['inward_no'], $inw['customer_code'],
            $inw['po_number'], $inw['challan_no'], $currentUser, $remarks
        ]);
        if ($insStmt === false || !($grnRow = sqlsrv_fetch_array($insStmt, SQLSRV_FETCH_ASSOC))) {
            throw new Exception('Failed to create GRN.');
        }
        $grnId = (int)$grnRow['id'];

        $itemSql = "
            INSERT INTO [dbo].[ve_grn_items] (
                grn_id, inward_item_id, line_no, item_code, item_name, item_category,
                mpn, lot_batch_no, reel_count, challan_qty, received_qty, short_excess_qty,
                uom, iqc_status, remarks
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?)
        ";
        foreach ($itemsList as $idx => $it) {
            $chQty = floatval($it['challan_qty'] ?? 0);
            $rcQty = floatval($it['received_qty'] ?? $chQty);
            $diff  = $rcQty - $chQty;

            $iStmt = sqlsrv_query($conn, $itemSql, [
                $grnId,
                !empty($it['inward_item_id']) ? intval($it['inward_item_id']) : null,
                $idx + 1,
                trim($it['item_code'] ?? ''),
                trim($it['item_name'] ?? ''),
                trim($it['item_category'] ?? 'Component'),
                trim($it['mpn'] ?? ''),
                trim($it['lot_batch_no'] ?? ''),
                max(1, intval($it['reel_count'] ?? 1)),
                $chQty,
                $rcQty,
                $diff,
                trim($it['uom'] ?? 'Nos'),
                trim($it['remarks'] ?? '')
            ]);
            if ($iStmt === false) throw new Exception('Failed to save GRN item #' . ($idx + 1));
        }

        // Update Inward status to grn_generated
        sqlsrv_query($conn, "UPDATE [dbo].[ve_inwards] SET inward_status = 'grn_generated', updated_at = GETDATE() WHERE id = ?", [$inwardId]);

        sqlsrv_commit($conn);
        echo json_encode([
            'status' => true,
            'message' => "GRN {$grnNo} generated for {$inw['inward_no']} and queued for IQC.",
            'id' => $grnId
        ]);
    } catch (Exception $e) {
        sqlsrv_rollback($conn);
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// --------------------------------------------------------------------------
// 6. POST: Delete GRN (Only if Pending IQC)
// --------------------------------------------------------------------------
if ($action === 'delete') {
    $id = intval($_POST['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'GRN ID is required.']);
        exit;
    }

    $chk = sqlsrv_query($conn, "SELECT grn_no, grn_status, inward_id FROM [dbo].[ve_grns] WHERE id = ?", [$id]);
    $row = $chk ? sqlsrv_fetch_array($chk, SQLSRV_FETCH_ASSOC) : null;
    if (!$row) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => 'GRN not found.']);
        exit;
    }
    if ($row['grn_status'] !== 'pending_iqc') {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Cannot delete GRN after IQC Inspection has started.']);
        exit;
    }

    sqlsrv_query($conn, "DELETE FROM [dbo].[ve_grn_items] WHERE grn_id = ?", [$id]);
    sqlsrv_query($conn, "DELETE FROM [dbo].[ve_grns] WHERE id = ?", [$id]);
    sqlsrv_query($conn, "UPDATE [dbo].[ve_inwards] SET inward_status = 'received', updated_at = GETDATE() WHERE id = ?", [$row['inward_id']]);

    echo json_encode(['status' => true, 'message' => "GRN {$row['grn_no']} deleted and Inward reopened."]);
    exit;
}

echo json_encode(['status' => false, 'message' => 'Invalid API action.']);
