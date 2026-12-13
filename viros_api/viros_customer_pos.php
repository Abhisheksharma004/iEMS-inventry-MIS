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
            p.part_name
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
                order_qty, produced_qty, dispatched_qty, schedule_date
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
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

            $iStmt = sqlsrv_query($conn, $itemSql, [
                $poId, $idx + 1, $partId, $partNumber, $bomId, $bomCode, $ecnVer,
                $qty, $produced, $dispatched, $schedDate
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

// --------------------------------------------------------------------------
// 6. GET: Download Sample Customer PO Import CSV
// --------------------------------------------------------------------------
if ($action === 'import_sample_csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="customer_pos_import_sample.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['PO Number', 'Customer Code', 'PO Date', 'Due Date', 'Priority', 'Part Number', 'Motherboard Name', 'BOM Code', 'Order Qty', 'Schedule Date', 'Remarks']);
    fputcsv($out, ['PO-2026-001', 'CUST-001', date('Y-m-d'), date('Y-m-d', strtotime('+14 days')), 'Normal', 'PCB-1001', 'DCDC Ver D M3', '', '100', date('Y-m-d', strtotime('+10 days')), 'First batch']);
    fputcsv($out, ['PO-2026-001', 'CUST-001', date('Y-m-d'), date('Y-m-d', strtotime('+14 days')), 'Normal', 'PCB-1002', '', '', '50', date('Y-m-d', strtotime('+12 days')), 'Second item in same PO']);
    fclose($out);
    exit;
}

// --------------------------------------------------------------------------
// 7. POST: Bulk Import Customer POs from CSV
// --------------------------------------------------------------------------
if ($action === 'import') {
    if (!isset($_FILES['csv_file']) || $_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Please upload a valid CSV file.']);
        exit;
    }

    $handle = fopen($_FILES['csv_file']['tmp_name'], 'r');
    if (!$handle) {
        http_response_code(500);
        echo json_encode(['status' => false, 'message' => 'Unable to read CSV file.']);
        exit;
    }

    $headers = fgetcsv($handle);
    if (!$headers) {
        fclose($handle);
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'CSV file is empty.']);
        exit;
    }

    $colMap = [];
    foreach ($headers as $idx => $h) {
        $clean = strtolower(trim(preg_replace('/[\x{FEFF}]/u', '', $h)));
        if (in_array($clean, ['po number', 'po no', 'po'])) $colMap['po'] = $idx;
        elseif (in_array($clean, ['customer code', 'customer', 'cust code'])) $colMap['cust'] = $idx;
        elseif (in_array($clean, ['po date', 'order date', 'date'])) $colMap['po_date'] = $idx;
        elseif (in_array($clean, ['due date', 'delivery due date', 'delivery date'])) $colMap['due_date'] = $idx;
        elseif (in_array($clean, ['priority'])) $colMap['priority'] = $idx;
        elseif (in_array($clean, ['part number', 'part no', 'part'])) $colMap['part'] = $idx;
        elseif (in_array($clean, ['motherboard name', 'motherboard', 'board name', 'board'])) $colMap['motherboard'] = $idx;
        elseif (in_array($clean, ['bom code', 'bom'])) $colMap['bom'] = $idx;
        elseif (in_array($clean, ['order qty', 'qty', 'quantity'])) $colMap['qty'] = $idx;
        elseif (in_array($clean, ['schedule date', 'sched date'])) $colMap['sched'] = $idx;
        elseif (in_array($clean, ['remarks', 'notes'])) $colMap['rem'] = $idx;
    }

    if (!isset($colMap['po']) || !isset($colMap['part'])) {
        fclose($handle);
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'CSV must contain "PO Number" and "Part Number" columns.']);
        exit;
    }

    $groups = [];
    while (($row = fgetcsv($handle)) !== false) {
        if (count(array_filter($row)) === 0) continue;
        $poNum   = trim($row[$colMap['po']] ?? '');
        $partNum = trim($row[$colMap['part']] ?? '');
        $qty     = isset($colMap['qty']) ? intval($row[$colMap['qty']] ?? 0) : 0;
        if ($poNum === '' || $partNum === '' || $qty <= 0) continue;

        if (!isset($groups[$poNum])) {
            $groups[$poNum] = [
                'po_number'     => $poNum,
                'customer_code' => isset($colMap['cust']) ? trim($row[$colMap['cust']] ?? '') : '',
                'po_date'       => isset($colMap['po_date']) && trim($row[$colMap['po_date']] ?? '') !== '' ? trim($row[$colMap['po_date']]) : date('Y-m-d'),
                'due_date'      => isset($colMap['due_date']) && trim($row[$colMap['due_date']] ?? '') !== '' ? trim($row[$colMap['due_date']]) : null,
                'priority'      => isset($colMap['priority']) && trim($row[$colMap['priority']] ?? '') !== '' ? trim($row[$colMap['priority']]) : 'Normal',
                'remarks'       => isset($colMap['rem']) ? trim($row[$colMap['rem']] ?? '') : '',
                'items'         => []
            ];
        }
        $groups[$poNum]['items'][] = [
            'part_number'      => $partNum,
            'motherboard_name' => isset($colMap['motherboard']) ? trim($row[$colMap['motherboard']] ?? '') : '',
            'bom_code'         => isset($colMap['bom']) ? trim($row[$colMap['bom']] ?? '') : '',
            'order_qty'        => $qty,
            'schedule_date'    => isset($colMap['sched']) && trim($row[$colMap['sched']] ?? '') !== '' ? trim($row[$colMap['sched']]) : null
        ];
    }
    fclose($handle);

    if (empty($groups)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'No valid PO rows found in CSV (ensure PO Number, Part Number, and Order Qty > 0).']);
        exit;
    }

    $imported = 0;
    $updated  = 0;
    $skipped  = 0;
    $errors   = [];

    sqlsrv_begin_transaction($conn);
    try {
        foreach ($groups as $g) {
            $poNumber = $g['po_number'];
            $resolvedItems = [];
            $fallbackCustomer = '';

            foreach ($g['items'] as $it) {
                $mbName = $it['motherboard_name'] ?? '';
                if ($mbName !== '') {
                    $pStmt = sqlsrv_query(
                        $conn,
                        "SELECT TOP 1 id, part_number, customer_code FROM [dbo].[ve_parts] WHERE part_number = ? AND LOWER(LTRIM(RTRIM(ISNULL(motherboard_name, '')))) = LOWER(?)",
                        [$it['part_number'], $mbName]
                    );
                    $pRow = $pStmt ? sqlsrv_fetch_array($pStmt, SQLSRV_FETCH_ASSOC) : null;
                    if (!$pRow) {
                        $errors[] = "PO {$poNumber}: Part + Motherboard not found ({$it['part_number']} [{$mbName}])";
                        continue;
                    }
                } else {
                    $pStmt = sqlsrv_query($conn, "SELECT id, part_number, customer_code FROM [dbo].[ve_parts] WHERE part_number = ?", [$it['part_number']]);
                    $matchedParts = [];
                    if ($pStmt) {
                        while ($pr = sqlsrv_fetch_array($pStmt, SQLSRV_FETCH_ASSOC)) $matchedParts[] = $pr;
                    }
                    if (count($matchedParts) === 0) {
                        $errors[] = "PO {$poNumber}: Part not found ({$it['part_number']})";
                        continue;
                    }
                    if (count($matchedParts) > 1) {
                        $errors[] = "PO {$poNumber}: Multiple boards exist for {$it['part_number']}; specify Motherboard Name.";
                        continue;
                    }
                    $pRow = $matchedParts[0];
                }
                if ($fallbackCustomer === '' && !empty($pRow['customer_code'])) {
                    $fallbackCustomer = $pRow['customer_code'];
                }

                $bomId = null; $bomCode = null; $ecnVer = null;
                if ($it['bom_code'] !== '') {
                    $bStmt = sqlsrv_query($conn, "SELECT TOP 1 id, bom_code, ecn_version FROM [dbo].[ve_boms] WHERE bom_code = ?", [$it['bom_code']]);
                    $bRow = $bStmt ? sqlsrv_fetch_array($bStmt, SQLSRV_FETCH_ASSOC) : null;
                    if ($bRow) {
                        $bomId = (int)$bRow['id'];
                        $bomCode = $bRow['bom_code'];
                        $ecnVer = $bRow['ecn_version'];
                    }
                } else {
                    $bStmt = sqlsrv_query($conn, "SELECT TOP 1 id, bom_code, ecn_version FROM [dbo].[ve_boms] WHERE part_id = ? AND status = 'active' ORDER BY id DESC", [(int)$pRow['id']]);
                    $bRow = $bStmt ? sqlsrv_fetch_array($bStmt, SQLSRV_FETCH_ASSOC) : null;
                    if ($bRow) {
                        $bomId = (int)$bRow['id'];
                        $bomCode = $bRow['bom_code'];
                        $ecnVer = $bRow['ecn_version'];
                    }
                }

                $resolvedItems[] = [
                    'part_id'       => (int)$pRow['id'],
                    'part_number'   => $pRow['part_number'],
                    'bom_id'        => $bomId,
                    'bom_code'      => $bomCode,
                    'ecn_version'   => $ecnVer,
                    'order_qty'     => $it['order_qty'],
                    'schedule_date' => $it['schedule_date']
                ];
            }

            if (empty($resolvedItems)) {
                $skipped++;
                continue;
            }

            $custCode = $g['customer_code'] !== '' ? $g['customer_code'] : $fallbackCustomer;
            if ($custCode !== '') {
                $cStmt = sqlsrv_query($conn, "SELECT TOP 1 customer_code FROM [dbo].[ve_customers] WHERE customer_code = ? OR customer_name = ?", [$custCode, $custCode]);
                $cRow = $cStmt ? sqlsrv_fetch_array($cStmt, SQLSRV_FETCH_ASSOC) : null;
                if ($cRow) $custCode = $cRow['customer_code'];
            }
            if ($custCode === '') {
                $skipped++;
                $errors[] = "PO {$poNumber}: Customer could not be resolved.";
                continue;
            }

            $exStmt = sqlsrv_query($conn, "SELECT id FROM [dbo].[ve_customer_pos] WHERE po_number = ?", [$poNumber]);
            $exRow = $exStmt ? sqlsrv_fetch_array($exStmt, SQLSRV_FETCH_ASSOC) : null;

            if ($exRow) {
                $poId = (int)$exRow['id'];
                $chk = sqlsrv_query($conn, "SELECT ISNULL(SUM(produced_qty),0) AS prod, ISNULL(SUM(dispatched_qty),0) AS disp FROM [dbo].[ve_customer_po_items] WHERE po_id = ?", [$poId]);
                $chkRow = $chk ? sqlsrv_fetch_array($chk, SQLSRV_FETCH_ASSOC) : null;
                if ($chkRow && ((int)$chkRow['prod'] > 0 || (int)$chkRow['disp'] > 0)) {
                    $skipped++;
                    $errors[] = "PO {$poNumber}: Skipped (production/dispatch already recorded).";
                    continue;
                }
                sqlsrv_query(
                    $conn,
                    "UPDATE [dbo].[ve_customer_pos] SET customer_code = ?, po_date = ?, delivery_due_date = ?, priority = ?, remarks = ?, updated_at = GETDATE() WHERE id = ?",
                    [$custCode, $g['po_date'], $g['due_date'], $g['priority'], $g['remarks'], $poId]
                );
                sqlsrv_query($conn, "DELETE FROM [dbo].[ve_customer_po_items] WHERE po_id = ?", [$poId]);
                $updated++;
            } else {
                $insStmt = sqlsrv_query(
                    $conn,
                    "INSERT INTO [dbo].[ve_customer_pos] (po_number, customer_code, po_date, delivery_due_date, priority, po_status, remarks, created_by) OUTPUT INSERTED.id VALUES (?, ?, ?, ?, ?, 'open', ?, ?)",
                    [$poNumber, $custCode, $g['po_date'], $g['due_date'], $g['priority'], $g['remarks'], $currentUser]
                );
                if ($insStmt === false || !($insRow = sqlsrv_fetch_array($insStmt, SQLSRV_FETCH_ASSOC))) {
                    throw new Exception("Failed to insert PO {$poNumber}.");
                }
                $poId = (int)$insRow['id'];
                $imported++;
            }

            $itemSql = "INSERT INTO [dbo].[ve_customer_po_items] (po_id, line_no, part_id, part_number, bom_id, bom_code, ecn_version, order_qty, produced_qty, dispatched_qty, schedule_date) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, 0, ?)";
            foreach ($resolvedItems as $idx => $ri) {
                $iStmt = sqlsrv_query($conn, $itemSql, [
                    $poId, $idx + 1, $ri['part_id'], $ri['part_number'],
                    $ri['bom_id'], $ri['bom_code'], $ri['ecn_version'],
                    $ri['order_qty'], $ri['schedule_date']
                ]);
                if ($iStmt === false) {
                    throw new Exception("Failed to insert item {$ri['part_number']} for PO {$poNumber}.");
                }
            }
        }

        sqlsrv_commit($conn);
        echo json_encode([
            'status'   => true,
            'imported' => $imported,
            'updated'  => $updated,
            'skipped'  => $skipped,
            'errors'   => $errors,
            'message'  => "Import complete: {$imported} created, {$updated} updated" . ($skipped > 0 ? ", {$skipped} skipped." : ".")
        ]);
    } catch (Exception $e) {
        sqlsrv_rollback($conn);
        http_response_code(500);
        echo json_encode(['status' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

echo json_encode(['status' => false, 'message' => 'Invalid API action.']);
