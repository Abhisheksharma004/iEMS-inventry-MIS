<?php
/**
 * iEMS - Customer Purchase Orders (PO) API Endpoint
 * File: viros_api/viros_customer_pos.php
 */

if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

header('Content-Type: application/json; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');

require_once __DIR__ . '/../viros_config/viros_db.php';

$action = $_GET['action'] ?? $_POST['action'] ?? '';
$currentUser = $_SESSION['full_name'] ?? $_SESSION['username'] ?? 'Admin';

// --------------------------------------------------------------------------
// 1. GET: Next Suggested PO Reference
// --------------------------------------------------------------------------
if ($action === 'next_code') {
    $sql = "SELECT TOP 1 po_number FROM [dbo].[ve_customer_pos] WHERE po_number LIKE 'CPO-%' ORDER BY id DESC";
    $stmt = sqlsrv_query($conn, $sql);
    $nextNum = 1;
    if ($stmt && $row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
        if (preg_match('/CPO-(\d+)/', $row['po_number'], $m)) {
            $nextNum = intval($m[1]) + 1;
        }
    }
    echo json_encode(['status' => true, 'next_code' => sprintf('CPO-%03d', $nextNum)]);
    exit;
}

// --------------------------------------------------------------------------
// 2. GET: List Customer POs
// --------------------------------------------------------------------------
if ($action === 'list') {
    $sql = "
        SELECT 
            po.id, po.po_number, po.customer_code,
            CONVERT(VARCHAR(10), po.po_date, 120) AS po_date,
            CONVERT(VARCHAR(10), po.delivery_due_date, 120) AS delivery_due_date,
            po.priority, po.po_status, po.remarks, po.created_by,
            CONVERT(VARCHAR(10), po.created_at, 120) AS created_date,
            c.customer_name,
            (SELECT COUNT(*) FROM [dbo].[ve_customer_po_items] pi WHERE pi.po_id = po.id) AS line_count,
            ISNULL((SELECT SUM(order_qty) FROM [dbo].[ve_customer_po_items] pi WHERE pi.po_id = po.id), 0) AS total_order_qty,
            ISNULL((SELECT SUM(produced_qty) FROM [dbo].[ve_customer_po_items] pi WHERE pi.po_id = po.id), 0) AS total_produced_qty,
            ISNULL((SELECT SUM(dispatched_qty) FROM [dbo].[ve_customer_po_items] pi WHERE pi.po_id = po.id), 0) AS total_dispatched_qty
        FROM [dbo].[ve_customer_pos] po
        LEFT JOIN [dbo].[ve_customers] c ON po.customer_code = c.customer_code
        ORDER BY po.id DESC
    ";
    $stmt = sqlsrv_query($conn, $sql);
    if ($stmt === false) {
        http_response_code(500);
        echo json_encode(['status' => false, 'message' => 'Failed to fetch Customer POs.', 'errors' => sqlsrv_errors()]);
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
// 3. GET: Single PO Details with Line Items
// --------------------------------------------------------------------------
if ($action === 'get') {
    $id = intval($_GET['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'PO ID is required.']);
        exit;
    }

    $sql = "
        SELECT 
            po.*,
            CONVERT(VARCHAR(10), po.po_date, 120) AS po_date_str,
            CONVERT(VARCHAR(10), po.delivery_due_date, 120) AS delivery_due_date_str,
            CONVERT(VARCHAR(19), po.created_at, 120) AS created_at_str,
            c.customer_name
        FROM [dbo].[ve_customer_pos] po
        LEFT JOIN [dbo].[ve_customers] c ON po.customer_code = c.customer_code
        WHERE po.id = ?
    ";
    $stmt = sqlsrv_query($conn, $sql, [$id]);
    $po = $stmt ? sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC) : null;
    if (!$po) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => 'Customer PO not found.']);
        exit;
    }

    $itemSql = "
        SELECT 
            pi.*,
            CONVERT(VARCHAR(10), pi.schedule_date, 120) AS schedule_date_str,
            p.part_name, p.motherboard_name
        FROM [dbo].[ve_customer_po_items] pi
        LEFT JOIN [dbo].[ve_parts] p ON pi.part_id = p.id
        WHERE pi.po_id = ?
        ORDER BY pi.line_no ASC, pi.id ASC
    ";
    $itemStmt = sqlsrv_query($conn, $itemSql, [$id]);
    $lines = [];
    if ($itemStmt) {
        while ($lr = sqlsrv_fetch_array($itemStmt, SQLSRV_FETCH_ASSOC)) {
            $lines[] = $lr;
        }
    }
    $po['items'] = $lines;

    echo json_encode(['status' => true, 'data' => $po]);
    exit;
}

// --------------------------------------------------------------------------
// 4. POST: Save Customer PO (Create or Update)
// --------------------------------------------------------------------------
if ($action === 'save') {
    $id           = intval($_POST['id'] ?? $_POST['poId'] ?? 0);
    $poNumber     = trim($_POST['poNumber'] ?? '');
    $customerCode = trim($_POST['poCustomerCode'] ?? '');
    $poDate       = trim($_POST['poDate'] ?? date('Y-m-d'));
    $dueDate      = trim($_POST['poDueDate'] ?? '');
    $priority     = trim($_POST['poPriority'] ?? 'Normal');
    $poStatus     = strtolower(trim($_POST['poStatus'] ?? 'open'));
    $remarks      = trim($_POST['poRemarks'] ?? '');
    $itemsRaw     = $_POST['items'] ?? '[]';
    $itemsList    = is_array($itemsRaw) ? $itemsRaw : json_decode($itemsRaw, true);
    if (!is_array($itemsList)) $itemsList = [];

    if (empty($poNumber)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Customer PO Number is required.']);
        exit;
    }
    if (empty($customerCode)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Please select a Customer.']);
        exit;
    }
    if (empty($poDate)) {
        $poDate = date('Y-m-d');
    }
    if (empty($itemsList)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Please add at least one Part line item to the PO.']);
        exit;
    }

    $dueDateParam = !empty($dueDate) ? $dueDate : null;

    sqlsrv_begin_transaction($conn);
    try {
        if ($id > 0) {
            $dupStmt = sqlsrv_query($conn, "SELECT id FROM [dbo].[ve_customer_pos] WHERE po_number = ? AND id <> ?", [$poNumber, $id]);
            if ($dupStmt && sqlsrv_has_rows($dupStmt)) {
                throw new Exception("Duplicate PO Number: {$poNumber} already exists.");
            }

            $upSql = "
                UPDATE [dbo].[ve_customer_pos] SET
                    po_number = ?, customer_code = ?, po_date = ?, delivery_due_date = ?,
                    priority = ?, po_status = ?, remarks = ?, updated_at = GETDATE()
                WHERE id = ?
            ";
            $upStmt = sqlsrv_query($conn, $upSql, [
                $poNumber, $customerCode, $poDate, $dueDateParam,
                $priority, $poStatus, $remarks, $id
            ]);
            if ($upStmt === false) throw new Exception('Failed to update Customer PO.');

            sqlsrv_query($conn, "DELETE FROM [dbo].[ve_customer_po_items] WHERE po_id = ?", [$id]);
            $poId = $id;
        } else {
            $dupStmt = sqlsrv_query($conn, "SELECT id FROM [dbo].[ve_customer_pos] WHERE po_number = ?", [$poNumber]);
            if ($dupStmt && sqlsrv_has_rows($dupStmt)) {
                throw new Exception("Duplicate PO Number: {$poNumber} already exists.");
            }

            $insSql = "
                INSERT INTO [dbo].[ve_customer_pos] (
                    po_number, customer_code, po_date, delivery_due_date,
                    priority, po_status, remarks, created_by
                ) OUTPUT INSERTED.id
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ";
            $insStmt = sqlsrv_query($conn, $insSql, [
                $poNumber, $customerCode, $poDate, $dueDateParam,
                $priority, $poStatus, $remarks, $currentUser
            ]);
            if ($insStmt === false || !($insRow = sqlsrv_fetch_array($insStmt, SQLSRV_FETCH_ASSOC))) {
                throw new Exception('Failed to create Customer PO.');
            }
            $poId = (int)$insRow['id'];
        }

        // Insert line items
        $itemSql = "
            INSERT INTO [dbo].[ve_customer_po_items] (
                po_id, line_no, part_id, part_number, bom_id, bom_code, ecn_version,
                order_qty, produced_qty, dispatched_qty, schedule_date, line_remarks
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ";

        foreach ($itemsList as $idx => $it) {
            $partId = intval($it['part_id'] ?? 0);
            $qty    = intval($it['order_qty'] ?? 0);
            if ($partId <= 0 || $qty <= 0) continue;

            // Lookup part_number
            $pStmt = sqlsrv_query($conn, "SELECT part_number FROM [dbo].[ve_parts] WHERE id = ?", [$partId]);
            $pRow = $pStmt ? sqlsrv_fetch_array($pStmt, SQLSRV_FETCH_ASSOC) : null;
            $partNumber = $pRow ? $pRow['part_number'] : trim($it['part_number'] ?? '');

            // Lookup BOM if specified
            $bomId = !empty($it['bom_id']) ? intval($it['bom_id']) : null;
            $bomCode = null;
            $ecnVer = null;
            if ($bomId) {
                $bStmt = sqlsrv_query($conn, "SELECT bom_code, ecn_version FROM [dbo].[ve_boms] WHERE id = ?", [$bomId]);
                $bRow = $bStmt ? sqlsrv_fetch_array($bStmt, SQLSRV_FETCH_ASSOC) : null;
                if ($bRow) {
                    $bomCode = $bRow['bom_code'];
                    $ecnVer  = $bRow['ecn_version'];
                }
            }

            $schedDate  = !empty($it['schedule_date']) ? trim($it['schedule_date']) : null;
            $produced   = intval($it['produced_qty'] ?? 0);
            $dispatched = intval($it['dispatched_qty'] ?? 0);
            $lineRem    = trim($it['line_remarks'] ?? '');

            $iStmt = sqlsrv_query($conn, $itemSql, [
                $poId, $idx + 1, $partId, $partNumber, $bomId, $bomCode, $ecnVer,
                $qty, $produced, $dispatched, $schedDate, $lineRem
            ]);
            if ($iStmt === false) throw new Exception('Failed to save PO line item #' . ($idx + 1));
        }

        sqlsrv_commit($conn);
        echo json_encode([
            'status' => true,
            'message' => "Customer PO {$poNumber} saved successfully.",
            'id' => $poId
        ]);
    } catch (Exception $e) {
        sqlsrv_rollback($conn);
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// --------------------------------------------------------------------------
// 5. POST: Quick Update PO Status
// --------------------------------------------------------------------------
if ($action === 'update_status') {
    $id = intval($_POST['id'] ?? 0);
    $status = strtolower(trim($_POST['po_status'] ?? ''));
    if ($id <= 0 || !in_array($status, ['open', 'in_progress', 'completed', 'on_hold', 'cancelled'])) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Valid PO ID and status required.']);
        exit;
    }

    sqlsrv_query($conn, "UPDATE [dbo].[ve_customer_pos] SET po_status = ?, updated_at = GETDATE() WHERE id = ?", [$status, $id]);
    echo json_encode(['status' => true, 'message' => "PO status updated to " . strtoupper($status) . "."]);
    exit;
}

// --------------------------------------------------------------------------
// 6. POST: Delete Customer PO
// --------------------------------------------------------------------------
if ($action === 'delete') {
    $id = intval($_POST['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'PO ID is required.']);
        exit;
    }

    $chk = sqlsrv_query($conn, "SELECT ISNULL(SUM(produced_qty),0) AS prod, ISNULL(SUM(dispatched_qty),0) AS disp FROM [dbo].[ve_customer_po_items] WHERE po_id = ?", [$id]);
    $row = $chk ? sqlsrv_fetch_array($chk, SQLSRV_FETCH_ASSOC) : null;
    if ($row && ((int)$row['prod'] > 0 || (int)$row['disp'] > 0)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Cannot delete PO with production or dispatch quantities recorded.']);
        exit;
    }

    sqlsrv_query($conn, "DELETE FROM [dbo].[ve_customer_po_items] WHERE po_id = ?", [$id]);
    sqlsrv_query($conn, "DELETE FROM [dbo].[ve_customer_pos] WHERE id = ?", [$id]);
    echo json_encode(['status' => true, 'message' => 'Customer PO deleted successfully.']);
    exit;
}

echo json_encode(['status' => false, 'message' => 'Invalid API action.']);
