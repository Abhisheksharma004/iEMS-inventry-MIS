<?php
/**
 * iEMS - Material Inward (Customer Shipment & Excel Manifest) API
 * File: viros_api/viros_inward.php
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
// 1. GET: Next Inward No
// --------------------------------------------------------------------------
function getNextIemsInwardNo($conn) {
    $stmt = sqlsrv_query($conn, "SELECT inward_no FROM [dbo].[ve_inwards] WHERE inward_no LIKE 'IEMS-INW-%'");
    $maxNum = 0;
    if ($stmt) {
        while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
            if (preg_match('/^IEMS-INW-(\d+)/i', trim($row['inward_no'] ?? ''), $m)) {
                $n = intval($m[1]);
                if ($n > $maxNum) $maxNum = $n;
            }
        }
    }
    return sprintf('IEMS-INW-%03d', $maxNum + 1);
}

if ($action === 'next_code') {
    echo json_encode(['status' => true, 'next_code' => getNextIemsInwardNo($conn)]);
    exit;
}

// --------------------------------------------------------------------------
// 2. GET: List Inwards
// --------------------------------------------------------------------------
if ($action === 'list') {
    $sql = "
        SELECT 
            i.id, i.inward_no, i.customer_code, i.po_id, i.po_number,
            i.challan_no,
            CONVERT(VARCHAR(10), i.challan_date, 120) AS challan_date,
            CONVERT(VARCHAR(10), i.inward_date, 120) AS inward_date,
            i.vehicle_no, i.transporter, i.inventory_locked, i.inward_status, i.remarks, i.created_by,
            c.customer_name,
            (SELECT COUNT(*) FROM [dbo].[ve_inward_items] ii WHERE ii.inward_id = i.id) AS line_count,
            ISNULL((SELECT SUM(reel_count) FROM [dbo].[ve_inward_items] ii WHERE ii.inward_id = i.id), 0) AS total_reels,
            ISNULL((SELECT SUM(received_qty) FROM [dbo].[ve_inward_items] ii WHERE ii.inward_id = i.id), 0) AS total_received_qty,
            q.iqc_no,
            q.overall_decision AS iqc_decision,
            ISNULL((SELECT SUM(accepted_qty) FROM [dbo].[ve_iqc_items] qi WHERE qi.iqc_id = q.id), 0) AS iqc_accepted_qty,
            ISNULL((SELECT SUM(rejected_qty) FROM [dbo].[ve_iqc_items] qi WHERE qi.iqc_id = q.id), 0) AS iqc_rejected_qty
        FROM [dbo].[ve_inwards] i
        LEFT JOIN [dbo].[ve_customers] c ON i.customer_code = c.customer_code
        OUTER APPLY (
            SELECT TOP 1 iq.id, iq.iqc_no, iq.overall_decision
            FROM [dbo].[ve_iqc_inspections] iq
            INNER JOIN [dbo].[ve_grns] g ON iq.grn_id = g.id
            WHERE g.inward_id = i.id
            ORDER BY iq.id DESC
        ) q
        ORDER BY i.id DESC
    ";
    $stmt = sqlsrv_query($conn, $sql);
    if ($stmt === false) {
        http_response_code(500);
        echo json_encode(['status' => false, 'message' => 'Failed to fetch inward records.', 'errors' => sqlsrv_errors()]);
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
// 3. GET: Single Inward Details
// --------------------------------------------------------------------------
if ($action === 'get') {
    $id = intval($_GET['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Inward ID is required.']);
        exit;
    }

    $sql = "
        SELECT 
            i.*,
            CONVERT(VARCHAR(10), i.challan_date, 120) AS challan_date_str,
            CONVERT(VARCHAR(10), i.inward_date, 120) AS inward_date_str,
            CONVERT(VARCHAR(19), i.created_at, 120) AS created_at_str,
            c.customer_name,
            q.id AS iqc_id,
            q.iqc_no,
            q.overall_decision AS iqc_decision,
            CONVERT(VARCHAR(10), q.iqc_date, 120) AS iqc_date_str,
            q.inspector_name AS iqc_inspector
        FROM [dbo].[ve_inwards] i
        LEFT JOIN [dbo].[ve_customers] c ON i.customer_code = c.customer_code
        OUTER APPLY (
            SELECT TOP 1 iq.id, iq.iqc_no, iq.overall_decision, iq.iqc_date, iq.inspector_name
            FROM [dbo].[ve_iqc_inspections] iq
            INNER JOIN [dbo].[ve_grns] g ON iq.grn_id = g.id
            WHERE g.inward_id = i.id
            ORDER BY iq.id DESC
        ) q
        WHERE i.id = ?
    ";
    $stmt = sqlsrv_query($conn, $sql, [$id]);
    $inward = $stmt ? sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC) : null;
    if (!$inward) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => 'Inward record not found.']);
        exit;
    }

    $iqcId = intval($inward['iqc_id'] ?? 0);
    $itemSql = "
        SELECT ii.*, CONVERT(VARCHAR(10), ii.expiry_date, 120) AS expiry_date_str,
               qi.decision AS iqc_decision,
               qi.accepted_qty AS iqc_accepted_qty,
               qi.rejected_qty AS iqc_rejected_qty,
               qi.rejection_reason AS iqc_rejection_reason
        FROM [dbo].[ve_inward_items] ii
        OUTER APPLY (
            SELECT TOP 1 qi.decision, qi.accepted_qty, qi.rejected_qty, qi.rejection_reason
            FROM [dbo].[ve_grn_items] gi
            INNER JOIN [dbo].[ve_iqc_items] qi ON qi.grn_item_id = gi.id
            WHERE gi.inward_item_id = ii.id AND qi.iqc_id = ?
            ORDER BY qi.id DESC
        ) qi
        WHERE ii.inward_id = ?
        ORDER BY ii.line_no ASC, ii.id ASC
    ";
    $itemStmt = sqlsrv_query($conn, $itemSql, [$iqcId, $id]);
    $lines = [];
    if ($itemStmt) {
        while ($lr = sqlsrv_fetch_array($itemStmt, SQLSRV_FETCH_ASSOC)) {
            $lines[] = $lr;
        }
    }
    $inward['items'] = $lines;

    echo json_encode(['status' => true, 'data' => $inward]);
    exit;
}

// --------------------------------------------------------------------------
// 4. POST: Save Material Inward
// --------------------------------------------------------------------------
if ($action === 'save') {
    $id           = intval($_POST['id'] ?? $_POST['inwardId'] ?? 0);
    $inwardNo     = trim($_POST['inwardNo'] ?? '');
    $customerCode = trim($_POST['inwCustomerCode'] ?? '');
    $poId         = !empty($_POST['inwPoId']) ? intval($_POST['inwPoId']) : null;
    $challanNo    = trim($_POST['inwChallanNo'] ?? '');
    $challanDate  = trim($_POST['inwChallanDate'] ?? date('Y-m-d'));
    $inwardDate   = trim($_POST['inwDate'] ?? date('Y-m-d'));
    $vehicleNo    = trim($_POST['inwVehicleNo'] ?? '');
    $transporter  = trim($_POST['inwTransporter'] ?? '');
    $remarks      = trim($_POST['inwRemarks'] ?? '');
    $itemsRaw     = $_POST['items'] ?? '[]';
    $itemsList    = is_array($itemsRaw) ? $itemsRaw : json_decode($itemsRaw, true);
    if (!is_array($itemsList)) $itemsList = [];

    if (empty($customerCode)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Please select a Customer.']);
        exit;
    }
    if (empty($challanNo)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Customer Challan / Invoice No. is required.']);
        exit;
    }
    if (empty($itemsList)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Please add at least one inward item row.']);
        exit;
    }

    if (empty($inwardNo)) {
        $inwardNo = getNextIemsInwardNo($conn);
    }

    // Lookup customer inventory_locked policy (Supplier stock is always shared: 0)
    $cStmt = sqlsrv_query($conn, "SELECT inventory_locked, ISNULL(party_type, 'Customer') AS party_type FROM [dbo].[ve_customers] WHERE customer_code = ?", [$customerCode]);
    $cRow = $cStmt ? sqlsrv_fetch_array($cStmt, SQLSRV_FETCH_ASSOC) : null;
    $invLocked = ($cRow && strcasecmp($cRow['party_type'] ?? '', 'Supplier') === 0)
        ? 0
        : ($cRow ? (int)($cRow['inventory_locked'] ?? 1) : 1);

    // Lookup PO Number if poId set
    $poNumber = null;
    if ($poId) {
        $pStmt = sqlsrv_query($conn, "SELECT po_number FROM [dbo].[ve_customer_pos] WHERE id = ?", [$poId]);
        $pRow = $pStmt ? sqlsrv_fetch_array($pStmt, SQLSRV_FETCH_ASSOC) : null;
        if ($pRow) $poNumber = $pRow['po_number'];
    }

    sqlsrv_begin_transaction($conn);
    try {
        if ($id > 0) {
            $chk = sqlsrv_query($conn, "SELECT inward_status FROM [dbo].[ve_inwards] WHERE id = ?", [$id]);
            $ex = $chk ? sqlsrv_fetch_array($chk, SQLSRV_FETCH_ASSOC) : null;
            if (!$ex) throw new Exception('Inward record not found.');
            if (in_array($ex['inward_status'], ['iqc_completed', 'grn_generated'])) {
                throw new Exception('IQC / GRN already processed for this Inward. Cannot modify.');
            }

            $dupStmt = sqlsrv_query($conn, "SELECT id FROM [dbo].[ve_inwards] WHERE inward_no = ? AND id <> ?", [$inwardNo, $id]);
            if ($dupStmt && sqlsrv_has_rows($dupStmt)) {
                throw new Exception("Duplicate Inward No: {$inwardNo} already exists.");
            }

            $upSql = "
                UPDATE [dbo].[ve_inwards] SET
                    inward_no = ?, customer_code = ?, po_id = ?, po_number = ?,
                    challan_no = ?, challan_date = ?, inward_date = ?,
                    vehicle_no = ?, transporter = ?, inventory_locked = ?,
                    remarks = ?, updated_at = GETDATE()
                WHERE id = ?
            ";
            $upStmt = sqlsrv_query($conn, $upSql, [
                $inwardNo, $customerCode, $poId, $poNumber,
                $challanNo, $challanDate, $inwardDate,
                $vehicleNo, $transporter, $invLocked,
                $remarks, $id
            ]);
            if ($upStmt === false) throw new Exception('Failed to update Material Inward.');

            sqlsrv_query($conn, "DELETE FROM [dbo].[ve_inward_items] WHERE inward_id = ?", [$id]);
            $inwardId = $id;
        } else {
            $dupStmt = sqlsrv_query($conn, "SELECT id FROM [dbo].[ve_inwards] WHERE inward_no = ?", [$inwardNo]);
            if ($dupStmt && sqlsrv_has_rows($dupStmt)) {
                throw new Exception("Duplicate Inward No: {$inwardNo} already exists.");
            }

            $insSql = "
                INSERT INTO [dbo].[ve_inwards] (
                    inward_no, customer_code, po_id, po_number,
                    challan_no, challan_date, inward_date,
                    vehicle_no, transporter, inventory_locked, inward_status, remarks, created_by
                ) OUTPUT INSERTED.id
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending_iqc', ?, ?)
            ";
            $insStmt = sqlsrv_query($conn, $insSql, [
                $inwardNo, $customerCode, $poId, $poNumber,
                $challanNo, $challanDate, $inwardDate,
                $vehicleNo, $transporter, $invLocked, $remarks, $currentUser
            ]);
            if ($insStmt === false || !($insRow = sqlsrv_fetch_array($insStmt, SQLSRV_FETCH_ASSOC))) {
                throw new Exception('Failed to create Material Inward.');
            }
            $inwardId = (int)$insRow['id'];
        }

        $itemSql = "
            INSERT INTO [dbo].[ve_inward_items] (
                inward_id, line_no, item_code, item_name, item_category,
                mpn, lot_batch_no, reel_count, challan_qty, received_qty,
                uom, expiry_date, remarks
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ";
        foreach ($itemsList as $idx => $it) {
            $itemCode = trim($it['item_code'] ?? '');
            $itemName = trim($it['item_name'] ?? '');
            if (empty($itemCode) && empty($itemName)) continue;
            if (empty($itemName)) $itemName = $itemCode;

            $cat    = trim($it['item_category'] ?? 'Component');
            $mpn    = trim($it['mpn'] ?? '');
            $lot    = trim($it['lot_batch_no'] ?? '');
            $reels  = max(1, intval($it['reel_count'] ?? 1));
            $chQty  = floatval($it['challan_qty'] ?? 0);
            $rcQty  = floatval($it['received_qty'] ?? $chQty);
            $uom    = trim($it['uom'] ?? 'Nos');
            $exp    = !empty($it['expiry_date']) ? trim($it['expiry_date']) : null;
            $itRem  = trim($it['remarks'] ?? '');

            $iStmt = sqlsrv_query($conn, $itemSql, [
                $inwardId, $idx + 1, $itemCode, $itemName, $cat,
                $mpn, $lot, $reels, $chQty, $rcQty,
                $uom, $exp, $itRem
            ]);
            if ($iStmt === false) throw new Exception('Failed to save Inward item #' . ($idx + 1));
        }

        sqlsrv_commit($conn);
        echo json_encode([
            'status' => true,
            'message' => "Material Inward {$inwardNo} saved successfully.",
            'id' => $inwardId
        ]);
    } catch (Exception $e) {
        sqlsrv_rollback($conn);
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// --------------------------------------------------------------------------
// 5. POST: Delete Inward
// --------------------------------------------------------------------------
if ($action === 'delete') {
    $id = intval($_POST['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Inward ID is required.']);
        exit;
    }

    $chk = sqlsrv_query($conn, "SELECT inward_status, inward_no FROM [dbo].[ve_inwards] WHERE id = ?", [$id]);
    $row = $chk ? sqlsrv_fetch_array($chk, SQLSRV_FETCH_ASSOC) : null;
    if (!$row) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => 'Inward record not found.']);
        exit;
    }
    if (in_array($row['inward_status'], ['iqc_completed', 'grn_generated'])) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Cannot delete Inward after IQC or GRN has been processed.']);
        exit;
    }

    sqlsrv_query($conn, "DELETE FROM [dbo].[ve_inward_items] WHERE inward_id = ?", [$id]);
    sqlsrv_query($conn, "DELETE FROM [dbo].[ve_inwards] WHERE id = ?", [$id]);
    echo json_encode(['status' => true, 'message' => "Inward {$row['inward_no']} deleted."]);
    exit;
}

// --------------------------------------------------------------------------
// 6. GET: Sample Manifest CSV
// --------------------------------------------------------------------------
if ($action === 'sample_csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="viros_material_inward_template.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Item Code', 'Item Name', 'Category', 'MPN', 'Lot Batch No', 'Challan Qty', 'Received Qty', 'UOM', 'Remarks']);
    fputcsv($out, ['CMP-001', 'SMD Resistor 10K Ohm 0603', 'Component', 'RC0603FR-0710KL', 'LOT-2026-881', '1000', '1000', 'Nos', '5 x 200 Nos']);
    fputcsv($out, ['CNS-001', 'SAC305 Solder Paste', 'Consumable', 'Type 4', 'PASTE-992', '1.0', '1.0', 'Kg', 'Cold pack intact']);
    fclose($out);
    exit;
}

// --------------------------------------------------------------------------
// 7. POST: Parse Uploaded CSV Manifest
// --------------------------------------------------------------------------
if ($action === 'parse_csv') {
    if (!isset($_FILES['csv_file']) || $_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Please upload a valid CSV file.']);
        exit;
    }

    $handle = fopen($_FILES['csv_file']['tmp_name'], 'r');
    $headers = $handle ? fgetcsv($handle) : false;
    if (!$headers) {
        if ($handle) fclose($handle);
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'CSV file is empty.']);
        exit;
    }

    $colMap = [];
    foreach ($headers as $idx => $h) {
        $clean = strtolower(trim(preg_replace('/[\x{FEFF}]/u', '', $h)));
        if (in_array($clean, ['item code', 'code'])) $colMap['code'] = $idx;
        elseif (in_array($clean, ['item name', 'name', 'description'])) $colMap['name'] = $idx;
        elseif (in_array($clean, ['category', 'type'])) $colMap['cat'] = $idx;
        elseif (in_array($clean, ['mpn', 'spec'])) $colMap['mpn'] = $idx;
        elseif (in_array($clean, ['lot batch no', 'lot no', 'batch no', 'lot'])) $colMap['lot'] = $idx;
        elseif (in_array($clean, ['challan qty', 'qty', 'sent qty'])) $colMap['ch_qty'] = $idx;
        elseif (in_array($clean, ['received qty', 'rec qty'])) $colMap['rc_qty'] = $idx;
        elseif (in_array($clean, ['uom', 'unit'])) $colMap['uom'] = $idx;
        elseif (in_array($clean, ['remarks', 'notes'])) $colMap['rem'] = $idx;
    }

    $parsed = [];
    while (($row = fgetcsv($handle)) !== false) {
        if (count(array_filter($row)) === 0) continue;
        $code = isset($colMap['code']) ? trim($row[$colMap['code']] ?? '') : '';
        $name = isset($colMap['name']) ? trim($row[$colMap['name']] ?? '') : '';
        if (empty($code) && empty($name)) continue;

        $chQty = isset($colMap['ch_qty']) ? floatval($row[$colMap['ch_qty']] ?? 0) : 0;
        $rcQty = isset($colMap['rc_qty']) ? floatval($row[$colMap['rc_qty']] ?? $chQty) : $chQty;

        $parsed[] = [
            'item_code'     => $code,
            'item_name'     => $name ?: $code,
            'item_category' => isset($colMap['cat']) ? (trim($row[$colMap['cat']] ?? '') ?: 'Component') : 'Component',
            'mpn'           => isset($colMap['mpn']) ? trim($row[$colMap['mpn']] ?? '') : '',
            'lot_batch_no'  => isset($colMap['lot']) ? trim($row[$colMap['lot']] ?? '') : '',
            'challan_qty'   => $chQty,
            'received_qty'  => $rcQty,
            'uom'           => isset($colMap['uom']) ? (trim($row[$colMap['uom']] ?? '') ?: 'Nos') : 'Nos',
            'remarks'       => isset($colMap['rem']) ? trim($row[$colMap['rem']] ?? '') : ''
        ];
    }
    fclose($handle);

    echo json_encode(['status' => true, 'items' => $parsed, 'count' => count($parsed)]);
    exit;
}

// --------------------------------------------------------------------------
// 8. GET: Download Sample Material Inward Import CSV
// --------------------------------------------------------------------------
if ($action === 'import_sample_csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="inward_import_sample.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Inward No', 'Customer Code', 'Challan No', 'Challan Date', 'Inward Date', 'PO Number', 'Vehicle No', 'Transporter', 'Item Code', 'Item Name', 'Category', 'MPN / Spec', 'Lot / Batch No', 'Reels', 'Challan Qty', 'Received Qty', 'UOM', 'Expiry Date', 'Remarks']);
    fputcsv($out, ['', 'CUST-001', 'CH-2026-101', date('Y-m-d'), date('Y-m-d'), '', 'MH12AB1234', 'BlueDart', '001', 'SMD Resistor 10K 0603', 'Component', 'RC0603FR-0710KL', 'LOT-2601', '2', '2000', '2000', 'Nos', '', 'Sealed reels']);
    fputcsv($out, ['', 'CUST-001', 'CH-2026-101', date('Y-m-d'), date('Y-m-d'), '', 'MH12AB1234', 'BlueDart', '002', 'SMD Capacitor 100nF', 'Component', 'CC0603KRX7R9BB104', 'LOT-2602', '1', '1000', '1000', 'Nos', '', '']);
    fclose($out);
    exit;
}

// --------------------------------------------------------------------------
// 9. POST: Bulk Import Material Inwards from CSV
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
        if (in_array($clean, ['inward no', 'inward number', 'inward'])) $colMap['inw_no'] = $idx;
        elseif (in_array($clean, ['customer code', 'customer', 'cust code'])) $colMap['cust'] = $idx;
        elseif (in_array($clean, ['challan no', 'challan', 'invoice no'])) $colMap['challan'] = $idx;
        elseif (in_array($clean, ['challan date'])) $colMap['challan_date'] = $idx;
        elseif (in_array($clean, ['inward date', 'date'])) $colMap['inw_date'] = $idx;
        elseif (in_array($clean, ['po number', 'po no', 'po'])) $colMap['po'] = $idx;
        elseif (in_array($clean, ['vehicle no', 'vehicle'])) $colMap['vehicle'] = $idx;
        elseif (in_array($clean, ['transporter'])) $colMap['transporter'] = $idx;
        elseif (in_array($clean, ['item code', 'code'])) $colMap['code'] = $idx;
        elseif (in_array($clean, ['item name', 'name', 'description'])) $colMap['name'] = $idx;
        elseif (in_array($clean, ['category', 'type'])) $colMap['cat'] = $idx;
        elseif (in_array($clean, ['mpn', 'mpn / spec', 'spec'])) $colMap['mpn'] = $idx;
        elseif (in_array($clean, ['cpn', 'customer part no', 'customer part number'])) $colMap['cpn'] = $idx;
        elseif (in_array($clean, ['lot', 'lot / batch no', 'lot no', 'batch', 'batch no'])) $colMap['lot'] = $idx;
        elseif (in_array($clean, ['reels', 'reel count', 'boxes'])) $colMap['reels'] = $idx;
        elseif (in_array($clean, ['challan qty', 'doc qty'])) $colMap['ch_qty'] = $idx;
        elseif (in_array($clean, ['received qty', 'rec qty', 'qty', 'quantity'])) $colMap['rc_qty'] = $idx;
        elseif (in_array($clean, ['uom', 'unit'])) $colMap['uom'] = $idx;
        elseif (in_array($clean, ['expiry date', 'expiry'])) $colMap['expiry'] = $idx;
        elseif (in_array($clean, ['remarks', 'notes'])) $colMap['rem'] = $idx;
    }

    if (!isset($colMap['cust']) || !isset($colMap['challan'])) {
        fclose($handle);
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'CSV must contain "Customer Code" and "Challan No" columns.']);
        exit;
    }

    // Preload Items Master lookup for Code / Name / MPN / CPN auto-fill
    $itemByCode = []; $itemByName = []; $itemByMpn = []; $itemByCpn = [];
    $imQ = sqlsrv_query($conn, "SELECT consumable_code, consumable_name, item_category, category, uom, make_model, mpn, cpn FROM [dbo].[ve_consumables]");
    if ($imQ) {
        while ($ir = sqlsrv_fetch_array($imQ, SQLSRV_FETCH_ASSOC)) {
            $ck = strtolower(trim($ir['consumable_code'] ?? ''));
            $nk = preg_replace('/\s+/', ' ', strtolower(trim($ir['consumable_name'] ?? '')));
            $mk = strtolower(trim($ir['mpn'] ?? '') ?: trim($ir['make_model'] ?? ''));
            $pk = strtolower(trim($ir['cpn'] ?? ''));
            if ($ck !== '') $itemByCode[$ck] = $ir;
            if ($nk !== '') $itemByName[$nk] = $ir;
            if ($mk !== '' && !isset($itemByMpn[$mk])) $itemByMpn[$mk] = $ir;
            if ($pk !== '' && !isset($itemByCpn[$pk])) $itemByCpn[$pk] = $ir;
        }
    }

    $groups = [];
    while (($row = fgetcsv($handle)) !== false) {
        if (count(array_filter($row, fn($v) => trim((string)$v) !== '')) === 0) continue;
        $inwNo     = isset($colMap['inw_no']) ? trim($row[$colMap['inw_no']] ?? '') : '';
        $custCode  = trim($row[$colMap['cust']] ?? '');
        $challanNo = trim($row[$colMap['challan']] ?? '');
        $code      = isset($colMap['code']) ? trim($row[$colMap['code']] ?? '') : '';
        $name      = isset($colMap['name']) ? trim($row[$colMap['name']] ?? '') : '';
        $mpnCell   = isset($colMap['mpn']) ? trim($row[$colMap['mpn']] ?? '') : '';
        $cpnCell   = isset($colMap['cpn']) ? trim($row[$colMap['cpn']] ?? '') : '';
        if ($custCode === '' || $challanNo === '' || ($code === '' && $name === '' && $mpnCell === '' && $cpnCell === '')) continue;

        $mItem = null;
        if ($code !== '' && isset($itemByCode[strtolower($code)])) $mItem = $itemByCode[strtolower($code)];
        elseif ($name !== '' && isset($itemByCode[strtolower($name)])) $mItem = $itemByCode[strtolower($name)];
        elseif ($name !== '' && isset($itemByName[preg_replace('/\s+/', ' ', strtolower($name))])) $mItem = $itemByName[preg_replace('/\s+/', ' ', strtolower($name))];
        elseif ($mpnCell !== '' && isset($itemByMpn[strtolower($mpnCell)])) $mItem = $itemByMpn[strtolower($mpnCell)];
        elseif ($cpnCell !== '' && isset($itemByCpn[strtolower($cpnCell)])) $mItem = $itemByCpn[strtolower($cpnCell)];

        if ($mItem) {
            if ($code === '') $code = trim($mItem['consumable_code'] ?? '');
            if ($name === '') $name = trim($mItem['consumable_name'] ?? '');
        }
        $catVal = isset($colMap['cat']) && trim($row[$colMap['cat']] ?? '') !== '' ? trim($row[$colMap['cat']]) : ($mItem ? (trim($mItem['item_category'] ?? '') ?: trim($mItem['category'] ?? 'Component')) : 'Component');
        $mpnVal = $mpnCell !== '' ? $mpnCell : ($mItem ? (trim($mItem['mpn'] ?? '') ?: trim($mItem['make_model'] ?? '')) : '');
        $uomVal = isset($colMap['uom']) && trim($row[$colMap['uom']] ?? '') !== '' ? trim($row[$colMap['uom']]) : ($mItem && !empty($mItem['uom']) ? trim($mItem['uom']) : 'Nos');

        $gKey = $inwNo !== '' ? ('NO::' . $inwNo) : ('CH::' . $custCode . '||' . $challanNo);
        if (!isset($groups[$gKey])) {
            $groups[$gKey] = [
                'inward_no'     => $inwNo,
                'customer_code' => $custCode,
                'challan_no'    => $challanNo,
                'challan_date'  => isset($colMap['challan_date']) && trim($row[$colMap['challan_date']] ?? '') !== '' ? trim($row[$colMap['challan_date']]) : date('Y-m-d'),
                'inward_date'   => isset($colMap['inw_date']) && trim($row[$colMap['inw_date']] ?? '') !== '' ? trim($row[$colMap['inw_date']]) : date('Y-m-d'),
                'po_number'     => isset($colMap['po']) ? trim($row[$colMap['po']] ?? '') : '',
                'vehicle_no'    => isset($colMap['vehicle']) ? trim($row[$colMap['vehicle']] ?? '') : '',
                'transporter'   => isset($colMap['transporter']) ? trim($row[$colMap['transporter']] ?? '') : '',
                'items'         => []
            ];
        }

        $chQty = isset($colMap['ch_qty']) && is_numeric($row[$colMap['ch_qty']] ?? '') ? floatval($row[$colMap['ch_qty']]) : 0;
        $rcQty = isset($colMap['rc_qty']) && is_numeric($row[$colMap['rc_qty']] ?? '') ? floatval($row[$colMap['rc_qty']]) : $chQty;
        $groups[$gKey]['items'][] = [
            'item_code'     => $code,
            'item_name'     => $name ?: $code,
            'item_category' => $catVal,
            'mpn'           => $mpnVal,
            'lot_batch_no'  => isset($colMap['lot']) ? trim($row[$colMap['lot']] ?? '') : '',
            'reel_count'    => isset($colMap['reels']) && is_numeric($row[$colMap['reels']] ?? '') ? max(1, intval($row[$colMap['reels']])) : 1,
            'challan_qty'   => $chQty,
            'received_qty'  => $rcQty,
            'uom'           => $uomVal,
            'expiry_date'   => isset($colMap['expiry']) && trim($row[$colMap['expiry']] ?? '') !== '' ? trim($row[$colMap['expiry']]) : null,
            'remarks'       => isset($colMap['rem']) ? trim($row[$colMap['rem']] ?? '') : ''
        ];
    }
    fclose($handle);

    if (empty($groups)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'No valid inward rows found in CSV.']);
        exit;
    }

    $imported = 0;
    $updated  = 0;
    $skipped  = 0;
    $errors   = [];

    sqlsrv_begin_transaction($conn);
    try {
        foreach ($groups as $g) {
            $cStmt = sqlsrv_query($conn, "SELECT TOP 1 customer_code, inventory_locked, ISNULL(party_type, 'Customer') AS party_type FROM [dbo].[ve_customers] WHERE customer_code = ? OR customer_name = ?", [$g['customer_code'], $g['customer_code']]);
            $cRow = $cStmt ? sqlsrv_fetch_array($cStmt, SQLSRV_FETCH_ASSOC) : null;
            if (!$cRow) {
                $skipped++;
                $errors[] = "Challan {$g['challan_no']}: Customer not found ({$g['customer_code']}).";
                continue;
            }
            $custCode  = $cRow['customer_code'];
            $invLocked = (strcasecmp($cRow['party_type'] ?? '', 'Supplier') === 0)
                ? 0
                : (int)($cRow['inventory_locked'] ?? 1);

            $poId = null; $poNumber = null;
            if ($g['po_number'] !== '') {
                $pStmt = sqlsrv_query($conn, "SELECT TOP 1 id, po_number FROM [dbo].[ve_customer_pos] WHERE po_number = ?", [$g['po_number']]);
                $pRow = $pStmt ? sqlsrv_fetch_array($pStmt, SQLSRV_FETCH_ASSOC) : null;
                if ($pRow) {
                    $poId = (int)$pRow['id'];
                    $poNumber = $pRow['po_number'];
                }
            }

            $inwardNo = $g['inward_no'];
            $existing = null;
            if ($inwardNo !== '') {
                $eStmt = sqlsrv_query($conn, "SELECT id, inward_no, inward_status FROM [dbo].[ve_inwards] WHERE inward_no = ?", [$inwardNo]);
                $existing = $eStmt ? sqlsrv_fetch_array($eStmt, SQLSRV_FETCH_ASSOC) : null;
            }

            if ($existing) {
                if (in_array($existing['inward_status'], ['iqc_completed', 'grn_generated'])) {
                    $skipped++;
                    $errors[] = "Inward {$existing['inward_no']}: Skipped (IQC/GRN already processed).";
                    continue;
                }
                $inwardId = (int)$existing['id'];
                sqlsrv_query(
                    $conn,
                    "UPDATE [dbo].[ve_inwards] SET customer_code = ?, po_id = ?, po_number = ?, challan_no = ?, challan_date = ?, inward_date = ?, vehicle_no = ?, transporter = ?, inventory_locked = ?, updated_at = GETDATE() WHERE id = ?",
                    [$custCode, $poId, $poNumber, $g['challan_no'], $g['challan_date'], $g['inward_date'], $g['vehicle_no'], $g['transporter'], $invLocked, $inwardId]
                );
                sqlsrv_query($conn, "DELETE FROM [dbo].[ve_inward_items] WHERE inward_id = ?", [$inwardId]);
                $updated++;
            } else {
                if ($inwardNo === '') {
                    $inwardNo = getNextIemsInwardNo($conn);
                }
                $insStmt = sqlsrv_query(
                    $conn,
                    "INSERT INTO [dbo].[ve_inwards] (inward_no, customer_code, po_id, po_number, challan_no, challan_date, inward_date, vehicle_no, transporter, inventory_locked, inward_status, remarks, created_by) OUTPUT INSERTED.id VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending_iqc', 'CSV Import', ?)",
                    [$inwardNo, $custCode, $poId, $poNumber, $g['challan_no'], $g['challan_date'], $g['inward_date'], $g['vehicle_no'], $g['transporter'], $invLocked, $currentUser]
                );
                if ($insStmt === false || !($insRow = sqlsrv_fetch_array($insStmt, SQLSRV_FETCH_ASSOC))) {
                    throw new Exception("Failed to insert Inward {$inwardNo}.");
                }
                $inwardId = (int)$insRow['id'];
                $imported++;
            }

            $itemSql = "INSERT INTO [dbo].[ve_inward_items] (inward_id, line_no, item_code, item_name, item_category, mpn, lot_batch_no, reel_count, challan_qty, received_qty, uom, expiry_date, remarks) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            foreach ($g['items'] as $idx => $it) {
                $iStmt = sqlsrv_query($conn, $itemSql, [
                    $inwardId, $idx + 1, $it['item_code'], $it['item_name'], $it['item_category'],
                    $it['mpn'], $it['lot_batch_no'], $it['reel_count'], $it['challan_qty'],
                    $it['received_qty'], $it['uom'], $it['expiry_date'], $it['remarks']
                ]);
                if ($iStmt === false) {
                    throw new Exception("Failed to insert item {$it['item_code']} for Inward {$inwardNo}.");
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
