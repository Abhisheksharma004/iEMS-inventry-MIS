<?php
/**
 * iEMS - Part Master & BOM Routing API Endpoint
 * File: viros_api/viros_parts.php
 */

if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

header('Content-Type: application/json; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');

require_once __DIR__ . '/../viros_config/viros_db.php';

$action = $_GET['action'] ?? $_POST['action'] ?? '';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

// --------------------------------------------------------------------------
// 1. GET: List Parts & Statistics
// --------------------------------------------------------------------------
if ($action === 'list') {
    $custFilter = trim($_GET['customer_code'] ?? '');
    $where = "";
    $params = [];
    if (!empty($custFilter) && $custFilter !== 'all') {
        $where = "WHERE p.customer_code = ?";
        $params[] = $custFilter;
    }

    $sql = "
        SELECT 
            p.id, p.customer_code, p.part_number, p.part_name, p.motherboard_name,
            p.bom_version, p.process_count, p.approval_required, p.smt_required,
            p.mi_required, p.packing_type, p.pack_size, p.status, p.remarks,
            CONVERT(VARCHAR(19), p.created_at, 120) AS created_at,
            CONVERT(VARCHAR(19), p.updated_at, 120) AS updated_at,
            c.customer_name,
            (SELECT COUNT(*) FROM [dbo].[ve_part_processes] pp WHERE pp.part_id = p.id) AS actual_process_count,
            (SELECT COUNT(*) FROM [dbo].[ve_part_consumables] pc WHERE pc.part_id = p.id) AS consumable_count
        FROM [dbo].[ve_parts] p
        LEFT JOIN [dbo].[ve_customers] c ON p.customer_code = c.customer_code
        {$where}
        ORDER BY p.id DESC
    ";
    $stmt = sqlsrv_query($conn, $sql, $params);
    if ($stmt === false) {
        http_response_code(500);
        echo json_encode(['status' => false, 'message' => 'Database query failed.', 'errors' => sqlsrv_errors()]);
        exit;
    }

    $items = [];
    while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
        $items[] = $row;
    }

    // KPI Summary
    $statSql = "
        SELECT 
            COUNT(*) AS total_count,
            SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) AS active_count,
            SUM(CASE WHEN smt_required = 1 THEN 1 ELSE 0 END) AS smt_count,
            SUM(CASE WHEN mi_required = 1 THEN 1 ELSE 0 END) AS mi_count
        FROM [dbo].[ve_parts]
    ";
    $statStmt = sqlsrv_query($conn, $statSql);
    $stats = ($statStmt && $r = sqlsrv_fetch_array($statStmt, SQLSRV_FETCH_ASSOC)) ? $r : [];

    echo json_encode([
        'status' => true,
        'count'  => count($items),
        'stats'  => [
            'total'  => intval($stats['total_count'] ?? count($items)),
            'active' => intval($stats['active_count'] ?? 0),
            'smt'    => intval($stats['smt_count'] ?? 0),
            'mi'     => intval($stats['mi_count'] ?? 0)
        ],
        'data'   => $items
    ]);
    exit;
}

// --------------------------------------------------------------------------
// 2. GET: Get Single Part with Mapped Processes & Consumables
// --------------------------------------------------------------------------
if ($action === 'get') {
    $id = intval($_GET['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Valid part ID is required.']);
        exit;
    }

    $sql = "
        SELECT 
            p.*,
            c.customer_name,
            CONVERT(VARCHAR(19), p.created_at, 120) AS created_at_fmt,
            CONVERT(VARCHAR(19), p.updated_at, 120) AS updated_at_fmt
        FROM [dbo].[ve_parts] p
        LEFT JOIN [dbo].[ve_customers] c ON p.customer_code = c.customer_code
        WHERE p.id = ?
    ";
    $stmt = sqlsrv_query($conn, $sql, [$id]);
    if (!$stmt || !($part = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC))) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => 'Part not found.']);
        exit;
    }

    // Fetch mapped processes
    $procSql = "SELECT * FROM [dbo].[ve_part_processes] WHERE part_id = ? ORDER BY sequence_order ASC, id ASC";
    $procStmt = sqlsrv_query($conn, $procSql, [$id]);
    $processes = [];
    while ($procStmt && $pr = sqlsrv_fetch_array($procStmt, SQLSRV_FETCH_ASSOC)) {
        $processes[] = $pr;
    }

    // Fetch mapped consumables
    $cnsSql = "
        SELECT 
            pc.*,
            cn.consumable_name, cn.category
        FROM [dbo].[ve_part_consumables] pc
        LEFT JOIN [dbo].[ve_consumables] cn ON pc.consumable_code = cn.consumable_code
        WHERE pc.part_id = ?
        ORDER BY pc.id ASC
    ";
    $cnsStmt = sqlsrv_query($conn, $cnsSql, [$id]);
    $consumables = [];
    while ($cnsStmt && $cr = sqlsrv_fetch_array($cnsStmt, SQLSRV_FETCH_ASSOC)) {
        $consumables[] = $cr;
    }

    $part['processes'] = $processes;
    $part['consumables'] = $consumables;

    echo json_encode(['status' => true, 'data' => $part]);
    exit;
}

// --------------------------------------------------------------------------
// 3. POST: Save Part (Insert / Update with Processes & Consumables)
// --------------------------------------------------------------------------
if ($action === 'save') {
    $id = intval($_POST['part_id'] ?? $_POST['id'] ?? 0);
    $customerCode = trim($_POST['customer_code'] ?? '');
    $partNumber   = trim($_POST['part_number'] ?? '');
    $partName     = trim($_POST['part_name'] ?? '');
    $motherboard  = trim($_POST['motherboard_name'] ?? '');
    $bomVersion   = trim($_POST['bom_version'] ?? 'V1.0');
    $packingType  = trim($_POST['packing_type'] ?? 'Customer BIN');
    $packSize     = intval($_POST['pack_size'] ?? 50);
    $status       = strtolower(trim($_POST['status'] ?? 'active'));
    $remarks      = trim($_POST['remarks'] ?? '');

    $approvalReq  = isset($_POST['approval_required']) ? 1 : 0;
    $smtReq       = isset($_POST['smt_required']) ? 1 : 0;
    $miReq        = isset($_POST['mi_required']) ? 1 : 0;

    if (empty($customerCode)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Customer selection is required.']);
        exit;
    }
    if (empty($partNumber)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Part Number is required.']);
        exit;
    }
    if (empty($partName)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Part Name / Description is required.']);
        exit;
    }
    if (empty($motherboard)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Motherboard Name is required.']);
        exit;
    }

    // Decode processes & consumables JSON
    $processesRaw   = $_POST['processes'] ?? '[]';
    $consumablesRaw = $_POST['consumables'] ?? '[]';
    $processesList  = is_array($processesRaw) ? $processesRaw : json_decode($processesRaw, true);
    $consumablesList= is_array($consumablesRaw) ? $consumablesRaw : json_decode($consumablesRaw, true);

    if (!is_array($processesList)) $processesList = [];
    if (!is_array($consumablesList)) $consumablesList = [];

    $processCount = count($processesList);
    if ($processCount < 2) {
        $processCount = max(2, $processCount);
    }

    // Begin transaction
    sqlsrv_begin_transaction($conn);

    try {
        if ($id > 0) {
            // Update
            $upSql = "
                UPDATE [dbo].[ve_parts] SET
                    customer_code = ?, part_number = ?, part_name = ?,
                    motherboard_name = ?, bom_version = ?, process_count = ?,
                    approval_required = ?, smt_required = ?, mi_required = ?,
                    packing_type = ?, pack_size = ?, status = ?, remarks = ?,
                    updated_at = GETDATE()
                WHERE id = ?
            ";
            $upParams = [
                $customerCode, $partNumber, $partName,
                $motherboard, $bomVersion, $processCount,
                $approvalReq, $smtReq, $miReq,
                $packingType, $packSize, $status, $remarks,
                $id
            ];
            $stmt = sqlsrv_query($conn, $upSql, $upParams);
            if ($stmt === false) {
                throw new Exception("Failed to update part: " . print_r(sqlsrv_errors(), true));
            }
            $partId = $id;

            // Delete old mapped processes and consumables for fresh rewrite
            sqlsrv_query($conn, "DELETE FROM [dbo].[ve_part_processes] WHERE part_id = ?", [$partId]);
            sqlsrv_query($conn, "DELETE FROM [dbo].[ve_part_consumables] WHERE part_id = ?", [$partId]);

        } else {
            // Insert
            $inSql = "
                INSERT INTO [dbo].[ve_parts]
                    (customer_code, part_number, part_name, motherboard_name, bom_version, process_count,
                     approval_required, smt_required, mi_required, packing_type, pack_size, status, remarks, created_at, updated_at)
                VALUES
                    (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, GETDATE(), GETDATE())
            ";
            $inParams = [
                $customerCode, $partNumber, $partName, $motherboard, $bomVersion, $processCount,
                $approvalReq, $smtReq, $miReq, $packingType, $packSize, $status, $remarks
            ];
            $stmt = sqlsrv_query($conn, $inSql, $inParams);
            if ($stmt === false) {
                throw new Exception("Failed to insert part: " . print_r(sqlsrv_errors(), true));
            }

            // Retrieve inserted ID
            $idStmt = sqlsrv_query($conn, "SELECT @@IDENTITY AS id");
            if ($idStmt && $idRow = sqlsrv_fetch_array($idStmt, SQLSRV_FETCH_ASSOC)) {
                $partId = (int)$idRow['id'];
            } else {
                throw new Exception("Could not retrieve new part ID.");
            }
        }

        // Insert processes
        if (!empty($processesList)) {
            $inProcSql = "INSERT INTO [dbo].[ve_part_processes] (part_id, process_code, sequence_order, stage, process_name, is_mandatory, requires_scan) VALUES (?, ?, ?, ?, ?, ?, ?)";
            foreach ($processesList as $seqIdx => $p) {
                $pCode = trim($p['process_code'] ?? '');
                $pName = trim($p['process_name'] ?? '');
                $pStage= trim($p['stage'] ?? 'MI');
                $pSeq  = intval($p['sequence_order'] ?? ($seqIdx + 1));
                $pMand = !empty($p['is_mandatory']) ? 1 : 0;
                $pScan = !empty($p['requires_scan']) ? 1 : 0;

                if (!empty($pCode) && !empty($pName)) {
                    sqlsrv_query($conn, $inProcSql, [$partId, $pCode, $pSeq, $pStage, $pName, $pMand, $pScan]);
                }
            }
        }

        // Insert consumables
        if (!empty($consumablesList)) {
            $inCnsSql = "INSERT INTO [dbo].[ve_part_consumables] (part_id, consumable_code, required_qty_per_pcb, uom, remarks) VALUES (?, ?, ?, ?, ?)";
            foreach ($consumablesList as $c) {
                $cCode = trim($c['consumable_code'] ?? '');
                $cQty  = floatval($c['required_qty_per_pcb'] ?? 0);
                $cUom  = trim($c['uom'] ?? 'Kg');
                $cRem  = trim($c['remarks'] ?? '');

                if (!empty($cCode) && $cQty > 0) {
                    sqlsrv_query($conn, $inCnsSql, [$partId, $cCode, $cQty, $cUom, $cRem]);
                }
            }
        }

        // Commit transaction
        sqlsrv_commit($conn);

        echo json_encode([
            'status'  => true,
            'message' => ($id > 0) ? "Part {$partNumber} updated successfully." : "Part {$partNumber} created successfully with routing & formulas.",
            'part_id' => $partId
        ]);
        exit;

    } catch (Exception $ex) {
        sqlsrv_rollback($conn);
        http_response_code(500);
        echo json_encode(['status' => false, 'message' => $ex->getMessage()]);
        exit;
    }
}

// --------------------------------------------------------------------------
// 4. POST: Delete Part
// --------------------------------------------------------------------------
if ($action === 'delete') {
    $id = intval($_POST['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Valid part ID is required.']);
        exit;
    }

    $delSql = "DELETE FROM [dbo].[ve_parts] WHERE id = ?";
    $delStmt = sqlsrv_query($conn, $delSql, [$id]);
    if ($delStmt === false) {
        http_response_code(500);
        echo json_encode(['status' => false, 'message' => 'Failed to delete part.', 'errors' => sqlsrv_errors()]);
        exit;
    }
    echo json_encode(['status' => true, 'message' => "Part record deleted successfully."]);
    exit;
}

// --------------------------------------------------------------------------
// 5. POST: Bulk Status Update
// --------------------------------------------------------------------------
if ($action === 'bulk_status') {
    $idsJson = $_POST['ids'] ?? '[]';
    $ids = json_decode($idsJson, true);
    $status = strtolower(trim($_POST['status'] ?? 'active'));

    if (empty($ids) || !is_array($ids)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'No part IDs provided.']);
        exit;
    }

    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $params = array_merge([$status], $ids);
    $sql = "UPDATE [dbo].[ve_parts] SET status = ?, updated_at = GETDATE() WHERE id IN ($placeholders)";
    $stmt = sqlsrv_query($conn, $sql, $params);

    if ($stmt === false) {
        http_response_code(500);
        echo json_encode(['status' => false, 'message' => 'Bulk update failed.', 'errors' => sqlsrv_errors()]);
        exit;
    }
    echo json_encode(['status' => true, 'message' => count($ids) . " parts updated to {$status}."]);
    exit;
}

// --------------------------------------------------------------------------
// 6. POST: Bulk Delete
// --------------------------------------------------------------------------
if ($action === 'bulk_delete') {
    $idsJson = $_POST['ids'] ?? '[]';
    $ids = json_decode($idsJson, true);

    if (empty($ids) || !is_array($ids)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'No part IDs provided.']);
        exit;
    }

    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $sql = "DELETE FROM [dbo].[ve_parts] WHERE id IN ($placeholders)";
    $stmt = sqlsrv_query($conn, $sql, $ids);

    if ($stmt === false) {
        http_response_code(500);
        echo json_encode(['status' => false, 'message' => 'Bulk delete failed.', 'errors' => sqlsrv_errors()]);
        exit;
    }
    echo json_encode(['status' => true, 'message' => count($ids) . " parts deleted successfully."]);
    exit;
}

// --------------------------------------------------------------------------
// 7. GET: Download Sample CSV Template
// --------------------------------------------------------------------------
if ($action === 'sample_csv') {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="parts_master_sample.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Customer Code', 'Part Number', 'Part Name', 'Motherboard Name', 'BOM Version', 'Process Count', 'SMT Required', 'MI Required', 'Packing Type', 'Pack Size', 'Status', 'Remarks']);
    fputcsv($out, ['CUST-001', 'PCB-CTRL-V1', 'Motor Controller Board', 'CTRL_MB_REV1', 'V1.0', '6', 'Yes', 'Yes', 'Customer BIN', '50', 'active', 'Sample board import']);
    fclose($out);
    exit;
}

// --------------------------------------------------------------------------
// 8. POST: CSV Import
// --------------------------------------------------------------------------
if ($action === 'import') {
    if (!isset($_FILES['csv_file']) || $_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Please upload a valid CSV file.']);
        exit;
    }

    $file = $_FILES['csv_file']['tmp_name'];
    $handle = fopen($file, 'r');
    if (!$handle) {
        http_response_code(500);
        echo json_encode(['status' => false, 'message' => 'Failed to read uploaded file.']);
        exit;
    }

    $header = fgetcsv($handle);
    if (!$header) {
        fclose($handle);
        echo json_encode(['status' => false, 'message' => 'Empty CSV file.']);
        exit;
    }

    $map = [];
    foreach ($header as $idx => $col) {
        $clean = strtolower(trim(preg_replace('/[^a-zA-Z0-9]/', '', $col)));
        if (strpos($clean, 'cust') !== false) $map['cust'] = $idx;
        elseif (strpos($clean, 'partnum') !== false || (strpos($clean, 'part') !== false && strpos($clean, 'num') !== false)) $map['part_num'] = $idx;
        elseif (strpos($clean, 'partname') !== false || strpos($clean, 'desc') !== false) $map['part_name'] = $idx;
        elseif (strpos($clean, 'mother') !== false || strpos($clean, 'board') !== false) $map['motherboard'] = $idx;
        elseif (strpos($clean, 'bom') !== false || strpos($clean, 'ver') !== false) $map['bom_ver'] = $idx;
        elseif (strpos($clean, 'process') !== false || strpos($clean, 'count') !== false) $map['proc_count'] = $idx;
        elseif (strpos($clean, 'smt') !== false) $map['smt'] = $idx;
        elseif (strpos($clean, 'mi') !== false) $map['mi'] = $idx;
        elseif (strpos($clean, 'packtype') !== false) $map['packing_type'] = $idx;
        elseif (strpos($clean, 'packsize') !== false) $map['pack_size'] = $idx;
        elseif (strpos($clean, 'stat') !== false) $map['status'] = $idx;
        elseif (strpos($clean, 'rem') !== false) $map['remarks'] = $idx;
    }

    if (!isset($map['part_num'])) {
        fclose($handle);
        echo json_encode(['status' => false, 'message' => 'CSV must have a "Part Number" column.']);
        exit;
    }

    $imported = 0;
    $updated = 0;

    while (($row = fgetcsv($handle)) !== false) {
        if (empty(array_filter($row))) continue;

        $pNum = trim($row[$map['part_num']] ?? '');
        if (empty($pNum)) continue;

        $cCode = isset($map['cust']) ? trim($row[$map['cust']]) : 'CUST-001';
        $pName = isset($map['part_name']) ? trim($row[$map['part_name']]) : $pNum;
        $mb    = isset($map['motherboard']) ? trim($row[$map['motherboard']]) : $pNum . '_MB';
        $bVer  = isset($map['bom_ver']) ? trim($row[$map['bom_ver']]) : 'V1.0';
        $pCnt  = isset($map['proc_count']) ? intval($row[$map['proc_count']]) : 6;
        $smt   = (isset($map['smt']) && in_array(strtolower(trim($row[$map['smt']])), ['0', 'no', 'false', 'n'])) ? 0 : 1;
        $mi    = (isset($map['mi']) && in_array(strtolower(trim($row[$map['mi']])), ['0', 'no', 'false', 'n'])) ? 0 : 1;
        $pType = isset($map['packing_type']) ? trim($row[$map['packing_type']]) : 'Customer BIN';
        $pSize = isset($map['pack_size']) ? intval($row[$map['pack_size']]) : 50;
        $stat  = isset($map['status']) ? strtolower(trim($row[$map['status']])) : 'active';
        $rem   = isset($map['remarks']) ? trim($row[$map['remarks']]) : '';

        // Check if exists
        $chSql = "SELECT id FROM [dbo].[ve_parts] WHERE customer_code = ? AND part_number = ? AND bom_version = ?";
        $chStmt = sqlsrv_query($conn, $chSql, [$cCode, $pNum, $bVer]);

        if ($chStmt && sqlsrv_has_rows($chStmt)) {
            $upSql = "
                UPDATE [dbo].[ve_parts] SET
                    part_name = ?, motherboard_name = ?, process_count = ?,
                    smt_required = ?, mi_required = ?, packing_type = ?,
                    pack_size = ?, status = ?, remarks = ?, updated_at = GETDATE()
                WHERE customer_code = ? AND part_number = ? AND bom_version = ?
            ";
            sqlsrv_query($conn, $upSql, [$pName, $mb, $pCnt, $smt, $mi, $pType, $pSize, $stat, $rem, $cCode, $pNum, $bVer]);
            $updated++;
        } else {
            $inSql = "
                INSERT INTO [dbo].[ve_parts]
                    (customer_code, part_number, part_name, motherboard_name, bom_version, process_count,
                     approval_required, smt_required, mi_required, packing_type, pack_size, status, remarks, created_at, updated_at)
                VALUES
                    (?, ?, ?, ?, ?, ?, 1, ?, ?, ?, ?, ?, ?, GETDATE(), GETDATE())
            ";
            sqlsrv_query($conn, $inSql, [$cCode, $pNum, $pName, $mb, $bVer, $pCnt, $smt, $mi, $pType, $pSize, $stat, $rem]);
            $imported++;
        }
    }
    fclose($handle);

    echo json_encode([
        'status'   => true,
        'message'  => "Import completed: {$imported} parts created, {$updated} updated.",
        'imported' => $imported,
        'updated'  => $updated
    ]);
    exit;
}

echo json_encode(['status' => false, 'message' => 'Invalid action or method.']);
exit;
