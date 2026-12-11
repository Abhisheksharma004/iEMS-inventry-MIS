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
            p.process_count, p.approval_required, p.smt_required,
            p.mi_required, p.status, p.remarks,
            CONVERT(VARCHAR(19), p.created_at, 120) AS created_at,
            CONVERT(VARCHAR(19), p.updated_at, 120) AS updated_at,
            c.customer_name,
            (SELECT COUNT(*) FROM [dbo].[ve_part_processes] pp WHERE pp.part_id = p.id) AS actual_process_count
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

    $part['processes'] = $processes;

    echo json_encode(['status' => true, 'data' => $part]);
    exit;
}

// --------------------------------------------------------------------------
// 3. POST: Save Part (Insert / Update with Processes & Consumables)
// --------------------------------------------------------------------------
if ($action === 'save') {
    $id = intval($_POST['part_id'] ?? $_POST['id'] ?? 0);
    $customerCode = trim($_POST['customer_code'] ?? '');
    $partNumber      = trim($_POST['part_number'] ?? '');
    $partName        = trim($_POST['part_name'] ?? '');
    $motherboardName = trim($_POST['motherboard_name'] ?? '');
    $status          = strtolower(trim($_POST['status'] ?? 'active'));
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

    // Decode processes JSON
    $processesRaw   = $_POST['processes'] ?? '[]';
    $processesList  = is_array($processesRaw) ? $processesRaw : json_decode($processesRaw, true);

    if (!is_array($processesList)) $processesList = [];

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
                    customer_code = ?, part_number = ?, part_name = ?, motherboard_name = ?,
                    process_count = ?, approval_required = ?, smt_required = ?, mi_required = ?,
                    status = ?, remarks = ?, updated_at = GETDATE()
                WHERE id = ?
            ";
            $upParams = [
                $customerCode, $partNumber, $partName, $motherboardName,
                $processCount, $approvalReq, $smtReq, $miReq,
                $status, $remarks, $id
            ];
            $stmt = sqlsrv_query($conn, $upSql, $upParams);
            if ($stmt === false) {
                throw new Exception("Failed to update part: " . print_r(sqlsrv_errors(), true));
            }
            $partId = $id;

            // Delete old mapped processes for fresh rewrite
            sqlsrv_query($conn, "DELETE FROM [dbo].[ve_part_processes] WHERE part_id = ?", [$partId]);

        } else {
            // Insert
            $inSql = "
                INSERT INTO [dbo].[ve_parts]
                    (customer_code, part_number, part_name, motherboard_name, process_count,
                     approval_required, smt_required, mi_required, status, remarks, created_at, updated_at)
                VALUES
                    (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, GETDATE(), GETDATE())
            ";
            $inParams = [
                $customerCode, $partNumber, $partName, $motherboardName, $processCount,
                $approvalReq, $smtReq, $miReq, $status, $remarks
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

        // Commit transaction
        sqlsrv_commit($conn);

        echo json_encode([
            'status'  => true,
            'message' => ($id > 0) ? "Part {$partNumber} updated successfully." : "Part {$partNumber} created successfully with process routing.",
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
    fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));

    $headers = ['Customer Code', 'Part Number', 'Part Name', 'Motherboard Name', 'SMT Required', 'MI Required', 'Remarks'];
    $procFlags = [];
    $pStmt = sqlsrv_query($conn, "SELECT process_code, process_name, is_mandatory_default FROM [dbo].[ve_processes] WHERE status = 'active' ORDER BY standard_sequence ASC, id ASC");
    if ($pStmt) {
        while ($pr = sqlsrv_fetch_array($pStmt, SQLSRV_FETCH_ASSOC)) {
            $headers[] = $pr['process_code'] . ' | ' . $pr['process_name'];
            $procFlags[] = !empty($pr['is_mandatory_default']) ? 'Yes' : 'No';
        }
    }

    fputcsv($out, $headers);
    $sampleRow = array_merge(
        ['CUST-001', 'PCB-CTRL-V1', 'Motor Controller Board', 'CTRL_MB_REV1', 'Yes', 'Yes', 'Sample board import'],
        $procFlags
    );
    fputcsv($out, $sampleRow);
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

    $bom = fread($handle, 3);
    if ($bom !== "\xEF\xBB\xBF") rewind($handle);

    $header = fgetcsv($handle);
    if (!$header) {
        fclose($handle);
        echo json_encode(['status' => false, 'message' => 'Empty CSV file.']);
        exit;
    }

    // Load active processes for dynamic process column matching
    $allProcs = [];
    $procByCode = [];
    $procByName = [];
    $prStmt = sqlsrv_query($conn, "SELECT process_code, process_name, stage, standard_sequence, is_mandatory_default, requires_scan FROM [dbo].[ve_processes] WHERE status = 'active' ORDER BY standard_sequence ASC, id ASC");
    if ($prStmt) {
        while ($pr = sqlsrv_fetch_array($prStmt, SQLSRV_FETCH_ASSOC)) {
            $allProcs[] = $pr;
            $procByCode[strtoupper(trim($pr['process_code']))] = $pr;
            $procByName[strtolower(trim($pr['process_name']))] = $pr;
        }
    }

    $map = [];
    $procColMap = [];
    foreach ($header as $idx => $col) {
        $rawCol = trim($col);
        $clean = strtolower(trim(preg_replace('/[^a-zA-Z0-9]/', '', $rawCol)));
        $upperCol = strtoupper($rawCol);

        // 1. Check dynamic Process columns first (so process names containing 'ver', 'rem', 'stat', etc. never collide)
        $matchedProc = null;
        foreach ($procByCode as $pCode => $pRow) {
            if ($pCode !== '' && strpos($upperCol, $pCode) !== false) {
                $matchedProc = $pRow;
                break;
            }
        }
        if (!$matchedProc && isset($procByName[strtolower($rawCol)])) {
            $matchedProc = $procByName[strtolower($rawCol)];
        }
        if ($matchedProc) {
            $procColMap[$idx] = $matchedProc;
            continue;
        }

        // 2. Standard Part columns (exact / safe matching)
        if (in_array($clean, ['customercode', 'customer', 'custcode', 'partycode', 'party'])) $map['cust'] = $idx;
        elseif (in_array($clean, ['partnumber', 'partno', 'partid', 'partcode'])) $map['part_num'] = $idx;
        elseif (in_array($clean, ['partname', 'partdescription', 'partdescriptionmodel', 'description', 'model'])) $map['part_name'] = $idx;
        elseif (in_array($clean, ['motherboardname', 'motherboard', 'boardname'])) $map['motherboard'] = $idx;
        elseif (in_array($clean, ['bomversion', 'bomver'])) $map['bom_ver'] = $idx;
        elseif (in_array($clean, ['processcount', 'count'])) $map['proc_count'] = $idx;
        elseif (in_array($clean, ['smtrequired', 'smt'])) $map['smt'] = $idx;
        elseif (in_array($clean, ['mirequired', 'mi'])) $map['mi'] = $idx;
        elseif (in_array($clean, ['packingtype', 'packtype'])) $map['packing_type'] = $idx;
        elseif (in_array($clean, ['packsize'])) $map['pack_size'] = $idx;
        elseif ($clean === 'status') $map['status'] = $idx;
        elseif (in_array($clean, ['remarks', 'notes'])) $map['remarks'] = $idx;
    }

    if (!isset($map['part_num'])) {
        fclose($handle);
        echo json_encode(['status' => false, 'message' => 'CSV must have a "Part Number" column.']);
        exit;
    }

    $imported = 0;
    $updated = 0;
    $errors = [];
    $hasProcCols = !empty($procColMap);

    while (($row = fgetcsv($handle)) !== false) {
        if (empty(array_filter($row, fn($v) => trim((string)$v) !== ''))) continue;

        $pNum = trim($row[$map['part_num']] ?? '');
        if (empty($pNum)) continue;

        $cCode = isset($map['cust']) && trim($row[$map['cust']] ?? '') !== '' ? trim($row[$map['cust']]) : 'CUST-001';
        $pName = isset($map['part_name']) && trim($row[$map['part_name']] ?? '') !== '' ? trim($row[$map['part_name']]) : $pNum;
        $mbName = isset($map['motherboard']) ? trim($row[$map['motherboard']] ?? '') : '';
        $smt   = (isset($map['smt']) && in_array(strtolower(trim($row[$map['smt']] ?? '')), ['0', 'no', 'false', 'n'])) ? 0 : 1;
        $mi    = (isset($map['mi']) && in_array(strtolower(trim($row[$map['mi']] ?? '')), ['0', 'no', 'false', 'n'])) ? 0 : 1;
        $stat  = isset($map['status']) && trim($row[$map['status']] ?? '') !== '' ? strtolower(trim($row[$map['status']])) : 'active';
        $rem   = isset($map['remarks']) ? trim($row[$map['remarks']] ?? '') : '';

        // Collect linked processes from Yes/No columns
        $linkedProcs = [];
        if ($hasProcCols) {
            foreach ($procColMap as $cIdx => $pRow) {
                $val = strtolower(trim($row[$cIdx] ?? ''));
                if (in_array($val, ['yes', 'y', '1', 'true'])) {
                    $linkedProcs[] = $pRow;
                }
            }
            usort($linkedProcs, fn($a, $b) => intval($a['standard_sequence']) <=> intval($b['standard_sequence']));
            $pCnt = count($linkedProcs);
        } else {
            $pCnt = isset($map['proc_count']) ? intval($row[$map['proc_count']] ?? 0) : 6;
        }

        // Check if exists (customer_code + part_number + motherboard_name)
        $chSql = "SELECT id FROM [dbo].[ve_parts] WHERE customer_code = ? AND part_number = ? AND ISNULL(motherboard_name, '') = ?";
        $chStmt = sqlsrv_query($conn, $chSql, [$cCode, $pNum, $mbName]);
        $partId = 0;

        if ($chStmt && ($exRow = sqlsrv_fetch_array($chStmt, SQLSRV_FETCH_ASSOC))) {
            $partId = (int)$exRow['id'];
            $upSql = "
                UPDATE [dbo].[ve_parts] SET
                    part_name = ?, motherboard_name = ?, process_count = ?,
                    smt_required = ?, mi_required = ?,
                    status = ?, remarks = ?, updated_at = GETDATE()
                WHERE id = ?
            ";
            $upStmt = sqlsrv_query($conn, $upSql, [$pName, $mbName, $pCnt, $smt, $mi, $stat, $rem, $partId]);
            if ($upStmt !== false) {
                $updated++;
            } else {
                $errors[] = "Update failed for {$pNum}";
                $partId = 0;
            }
        } else {
            $inSql = "
                INSERT INTO [dbo].[ve_parts]
                    (customer_code, part_number, part_name, motherboard_name, process_count,
                     approval_required, smt_required, mi_required, status, remarks, created_at, updated_at)
                OUTPUT INSERTED.id
                VALUES
                    (?, ?, ?, ?, ?, 1, ?, ?, ?, ?, GETDATE(), GETDATE())
            ";
            $inStmt = sqlsrv_query($conn, $inSql, [$cCode, $pNum, $pName, $mbName, $pCnt, $smt, $mi, $stat, $rem]);
            if ($inStmt !== false) {
                if ($insRow = sqlsrv_fetch_array($inStmt, SQLSRV_FETCH_ASSOC)) {
                    $partId = (int)$insRow['id'];
                } else {
                    $fStmt = sqlsrv_query($conn, $chSql, [$cCode, $pNum, $mbName]);
                    if ($fStmt && ($fr = sqlsrv_fetch_array($fStmt, SQLSRV_FETCH_ASSOC))) {
                        $partId = (int)$fr['id'];
                    }
                }
                $imported++;
            } else {
                $errors[] = "Insert failed for {$pNum}";
            }
        }

        // Sync part processes if process columns were provided in CSV
        if ($partId > 0 && $hasProcCols) {
            sqlsrv_query($conn, "DELETE FROM [dbo].[ve_part_processes] WHERE part_id = ?", [$partId]);
            $inProcSql = "INSERT INTO [dbo].[ve_part_processes] (part_id, process_code, sequence_order, stage, process_name, is_mandatory, requires_scan) VALUES (?, ?, ?, ?, ?, ?, ?)";
            foreach ($linkedProcs as $seqIdx => $lp) {
                sqlsrv_query($conn, $inProcSql, [
                    $partId,
                    $lp['process_code'],
                    $seqIdx + 1,
                    $lp['stage'] ?: 'MI',
                    $lp['process_name'],
                    !empty($lp['is_mandatory_default']) ? 1 : 0,
                    !empty($lp['requires_scan']) ? 1 : 0
                ]);
            }
        }
    }
    fclose($handle);

    echo json_encode([
        'status'   => true,
        'message'  => "Import completed: {$imported} parts created, {$updated} updated" . ($hasProcCols ? " (with Process Routing)." : ".") . (!empty($errors) ? ' Errors: ' . implode(', ', $errors) : ''),
        'imported' => $imported,
        'updated'  => $updated,
        'errors'   => $errors
    ]);
    exit;
}

echo json_encode(['status' => false, 'message' => 'Invalid action or method.']);
exit;
