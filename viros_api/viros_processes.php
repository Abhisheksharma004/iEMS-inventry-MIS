<?php
/**
 * iEMS - Process Library API Endpoint
 * File: viros_api/viros_processes.php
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
// 1. GET: Next Process Code
// --------------------------------------------------------------------------
if ($action === 'next_code') {
    $stage = strtoupper(trim($_GET['stage'] ?? 'MI'));
    $prefix = 'PRC-MI';
    if ($stage === 'SMT') {
        $prefix = 'PRC-SMT';
    } elseif ($stage === 'QC' || $stage === 'TESTING') {
        $prefix = 'PRC-QC';
    } elseif ($stage === 'PACKING') {
        $prefix = 'PRC-PKG';
    }

    $sql = "SELECT TOP 1 process_code FROM [dbo].[ve_processes] WHERE process_code LIKE ? ORDER BY process_code DESC";
    $stmt = sqlsrv_query($conn, $sql, ["{$prefix}-%"]);
    $nextNum = 1;
    if ($stmt && $row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
        $parts = explode('-', $row['process_code']);
        $lastPart = end($parts);
        if (is_numeric($lastPart)) {
            $nextNum = intval($lastPart) + 1;
        }
    }
    $nextCode = sprintf("%s-%03d", $prefix, $nextNum);
    echo json_encode(['status' => true, 'next_code' => $nextCode]);
    exit;
}

// --------------------------------------------------------------------------
// 2. GET: List Processes & Statistics
// --------------------------------------------------------------------------
if ($action === 'list') {
    $stageFilter = trim($_GET['stage'] ?? '');
    $params = [];
    $where = "";
    if (!empty($stageFilter) && $stageFilter !== 'all') {
        $where = "WHERE stage = ?";
        $params[] = $stageFilter;
    }

    $sql = "
        SELECT 
            id, process_code, process_name, stage, standard_sequence,
            is_mandatory_default, requires_machine, requires_scan,
            status, description,
            CONVERT(VARCHAR(19), created_at, 120) AS created_at,
            CONVERT(VARCHAR(19), updated_at, 120) AS updated_at
        FROM [dbo].[ve_processes]
        {$where}
        ORDER BY standard_sequence ASC, id ASC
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
            SUM(CASE WHEN stage = 'SMT' THEN 1 ELSE 0 END) AS smt_count,
            SUM(CASE WHEN stage = 'MI' THEN 1 ELSE 0 END) AS mi_count,
            SUM(CASE WHEN stage = 'QC' THEN 1 ELSE 0 END) AS qc_count,
            SUM(CASE WHEN stage = 'Packing' THEN 1 ELSE 0 END) AS pkg_count
        FROM [dbo].[ve_processes]
    ";
    $statStmt = sqlsrv_query($conn, $statSql);
    $stats = ($statStmt && $r = sqlsrv_fetch_array($statStmt, SQLSRV_FETCH_ASSOC)) ? $r : [];

    echo json_encode([
        'status' => true,
        'count'  => count($items),
        'stats'  => [
            'total'   => intval($stats['total_count'] ?? count($items)),
            'active'  => intval($stats['active_count'] ?? 0),
            'smt'     => intval($stats['smt_count'] ?? 0),
            'mi'      => intval($stats['mi_count'] ?? 0),
            'qc'      => intval($stats['qc_count'] ?? 0),
            'packing' => intval($stats['pkg_count'] ?? 0)
        ],
        'data'   => $items
    ]);
    exit;
}

// --------------------------------------------------------------------------
// 3. POST: Save Process (Insert / Update)
// --------------------------------------------------------------------------
if ($action === 'save') {
    $name = trim($_POST['process_name'] ?? $_POST['prcName'] ?? '');
    if (empty($name)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Process Name is required.']);
        exit;
    }

    $code = trim($_POST['process_code'] ?? $_POST['prcCode'] ?? '');
    $stage = trim($_POST['stage'] ?? $_POST['prcStage'] ?? 'MI');

    if (empty($code)) {
        $prefix = 'PRC-' . strtoupper($stage);
        $sql = "SELECT TOP 1 process_code FROM [dbo].[ve_processes] WHERE process_code LIKE ? ORDER BY process_code DESC";
        $stmt = sqlsrv_query($conn, $sql, ["{$prefix}-%"]);
        $nextNum = 1;
        if ($stmt && $row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
            $parts = explode('-', $row['process_code']);
            $lastPart = end($parts);
            if (is_numeric($lastPart)) $nextNum = intval($lastPart) + 1;
        }
        $code = sprintf("%s-%03d", $prefix, $nextNum);
    }

    $sequence   = intval($_POST['standard_sequence'] ?? $_POST['prcSequence'] ?? 1);
    $mandatory  = isset($_POST['is_mandatory_default']) || isset($_POST['prcMandatory']) ? 1 : 0;
    $requiresMachine = isset($_POST['requires_machine']) || isset($_POST['prcRequiresMachine']) ? 1 : 0;
    $requiresScan    = isset($_POST['requires_scan']) || isset($_POST['prcRequiresScan']) ? 1 : 0;
    $status     = strtolower(trim($_POST['status'] ?? $_POST['prcStatus'] ?? 'active'));
    $desc       = trim($_POST['description'] ?? $_POST['prcDesc'] ?? '');

    // Check if exists
    $checkSql = "SELECT id FROM [dbo].[ve_processes] WHERE process_code = ?";
    $checkStmt = sqlsrv_query($conn, $checkSql, [$code]);
    $exists = ($checkStmt && sqlsrv_has_rows($checkStmt));

    if ($exists) {
        $upSql = "
            UPDATE [dbo].[ve_processes] SET
                process_name = ?, stage = ?, standard_sequence = ?,
                is_mandatory_default = ?, requires_machine = ?, requires_scan = ?,
                status = ?, description = ?, updated_at = GETDATE()
            WHERE process_code = ?
        ";
        $upParams = [$name, $stage, $sequence, $mandatory, $requiresMachine, $requiresScan, $status, $desc, $code];
        $stmt = sqlsrv_query($conn, $upSql, $upParams);
        if ($stmt === false) {
            http_response_code(500);
            echo json_encode(['status' => false, 'message' => 'Failed to update process.', 'errors' => sqlsrv_errors()]);
            exit;
        }
        echo json_encode(['status' => true, 'action' => 'update', 'message' => "Process {$code} updated successfully.", 'process_code' => $code]);
    } else {
        $inSql = "
            INSERT INTO [dbo].[ve_processes]
                (process_code, process_name, stage, standard_sequence, is_mandatory_default, requires_machine, requires_scan, status, description, created_at, updated_at)
            VALUES
                (?, ?, ?, ?, ?, ?, ?, ?, ?, GETDATE(), GETDATE())
        ";
        $inParams = [$code, $name, $stage, $sequence, $mandatory, $requiresMachine, $requiresScan, $status, $desc];
        $stmt = sqlsrv_query($conn, $inSql, $inParams);
        if ($stmt === false) {
            http_response_code(500);
            echo json_encode(['status' => false, 'message' => 'Failed to create process.', 'errors' => sqlsrv_errors()]);
            exit;
        }
        echo json_encode(['status' => true, 'action' => 'create', 'message' => "Process {$code} created successfully.", 'process_code' => $code]);
    }
    exit;
}

// --------------------------------------------------------------------------
// 4. POST: Delete Process
// --------------------------------------------------------------------------
if ($action === 'delete') {
    $code = trim($_POST['process_code'] ?? $_POST['prcCode'] ?? '');
    if (empty($code)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Process Code is required.']);
        exit;
    }

    $delSql = "DELETE FROM [dbo].[ve_processes] WHERE process_code = ?";
    $delStmt = sqlsrv_query($conn, $delSql, [$code]);
    if ($delStmt === false) {
        http_response_code(500);
        echo json_encode(['status' => false, 'message' => 'Failed to delete process.', 'errors' => sqlsrv_errors()]);
        exit;
    }
    echo json_encode(['status' => true, 'message' => "Process {$code} deleted successfully."]);
    exit;
}

// --------------------------------------------------------------------------
// 5. POST: Bulk Status Update
// --------------------------------------------------------------------------
if ($action === 'bulk_status') {
    $codesJson = $_POST['codes'] ?? '[]';
    $codes = json_decode($codesJson, true);
    $status = strtolower(trim($_POST['status'] ?? 'active'));

    if (empty($codes) || !is_array($codes)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'No process codes provided.']);
        exit;
    }

    $placeholders = implode(',', array_fill(0, count($codes), '?'));
    $params = array_merge([$status], $codes);
    $sql = "UPDATE [dbo].[ve_processes] SET status = ?, updated_at = GETDATE() WHERE process_code IN ($placeholders)";
    $stmt = sqlsrv_query($conn, $sql, $params);

    if ($stmt === false) {
        http_response_code(500);
        echo json_encode(['status' => false, 'message' => 'Bulk update failed.', 'errors' => sqlsrv_errors()]);
        exit;
    }
    echo json_encode(['status' => true, 'message' => count($codes) . " processes updated to {$status}."]);
    exit;
}

// --------------------------------------------------------------------------
// 6. POST: Bulk Delete
// --------------------------------------------------------------------------
if ($action === 'bulk_delete') {
    $codesJson = $_POST['codes'] ?? '[]';
    $codes = json_decode($codesJson, true);

    if (empty($codes) || !is_array($codes)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'No process codes provided.']);
        exit;
    }

    $placeholders = implode(',', array_fill(0, count($codes), '?'));
    $sql = "DELETE FROM [dbo].[ve_processes] WHERE process_code IN ($placeholders)";
    $stmt = sqlsrv_query($conn, $sql, $codes);

    if ($stmt === false) {
        http_response_code(500);
        echo json_encode(['status' => false, 'message' => 'Bulk delete failed.', 'errors' => sqlsrv_errors()]);
        exit;
    }
    echo json_encode(['status' => true, 'message' => count($codes) . " processes deleted successfully."]);
    exit;
}

// --------------------------------------------------------------------------
// 7. GET: Download Sample CSV Template
// --------------------------------------------------------------------------
if ($action === 'sample_csv') {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="process_library_sample.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Process Code', 'Process Name', 'Stage', 'Standard Sequence', 'Is Mandatory', 'Requires Machine', 'Requires Scan', 'Status', 'Description']);
    fputcsv($out, ['PRC-SMT-001', 'SMT Solder Paste Printing & Pick & Place', 'SMT', '1', 'Yes', 'Yes', 'Yes', 'active', 'High speed surface mount assembly']);
    fputcsv($out, ['PRC-MI-001', 'Through-Hole Component Insertion', 'MI', '6', 'Yes', 'No', 'Yes', 'active', 'Manual insertion on conveyor lines']);
    fputcsv($out, ['PRC-QC-001', 'Visual Quality Inspection', 'QC', '10', 'Yes', 'No', 'Yes', 'active', 'Microscopic check IPC-A-610']);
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

    // Map headers
    $map = [];
    foreach ($header as $idx => $col) {
        $clean = strtolower(trim(preg_replace('/[^a-zA-Z0-9]/', '', $col)));
        if (strpos($clean, 'code') !== false) $map['code'] = $idx;
        elseif (strpos($clean, 'name') !== false) $map['name'] = $idx;
        elseif (strpos($clean, 'stage') !== false) $map['stage'] = $idx;
        elseif (strpos($clean, 'seq') !== false) $map['seq'] = $idx;
        elseif (strpos($clean, 'mandat') !== false) $map['mandatory'] = $idx;
        elseif (strpos($clean, 'mach') !== false) $map['machine'] = $idx;
        elseif (strpos($clean, 'scan') !== false) $map['scan'] = $idx;
        elseif (strpos($clean, 'stat') !== false) $map['status'] = $idx;
        elseif (strpos($clean, 'desc') !== false) $map['desc'] = $idx;
    }

    if (!isset($map['name'])) {
        fclose($handle);
        echo json_encode(['status' => false, 'message' => 'CSV must have a "Process Name" column.']);
        exit;
    }

    $imported = 0;
    $updated = 0;
    $rowNum = 1;

    while (($row = fgetcsv($handle)) !== false) {
        $rowNum++;
        if (empty(array_filter($row))) continue;

        $name = trim($row[$map['name']] ?? '');
        if (empty($name)) continue;

        $stage = isset($map['stage']) ? trim($row[$map['stage']]) : 'MI';
        if (empty($stage)) $stage = 'MI';

        $code = isset($map['code']) ? trim($row[$map['code']]) : '';
        if (empty($code)) {
            $prefix = 'PRC-' . strtoupper($stage);
            $sqlC = "SELECT TOP 1 process_code FROM [dbo].[ve_processes] WHERE process_code LIKE ? ORDER BY process_code DESC";
            $stmtC = sqlsrv_query($conn, $sqlC, ["{$prefix}-%"]);
            $nextNum = 1;
            if ($stmtC && $rc = sqlsrv_fetch_array($stmtC, SQLSRV_FETCH_ASSOC)) {
                $p = explode('-', $rc['process_code']);
                $lp = end($p);
                if (is_numeric($lp)) $nextNum = intval($lp) + 1;
            }
            $code = sprintf("%s-%03d", $prefix, $nextNum);
        }

        $seq = isset($map['seq']) ? intval($row[$map['seq']]) : 1;
        $mandStr = isset($map['mandatory']) ? strtolower(trim($row[$map['mandatory']])) : '1';
        $mand = in_array($mandStr, ['1', 'yes', 'true', 'y']) ? 1 : 0;

        $machStr = isset($map['machine']) ? strtolower(trim($row[$map['machine']])) : '0';
        $mach = in_array($machStr, ['1', 'yes', 'true', 'y']) ? 1 : 0;

        $scanStr = isset($map['scan']) ? strtolower(trim($row[$map['scan']])) : '1';
        $scan = in_array($scanStr, ['1', 'yes', 'true', 'y']) ? 1 : 0;

        $status = isset($map['status']) ? strtolower(trim($row[$map['status']])) : 'active';
        if (!in_array($status, ['active', 'inactive'])) $status = 'active';

        $desc = isset($map['desc']) ? trim($row[$map['desc']]) : '';

        // Check if exists
        $chSql = "SELECT id FROM [dbo].[ve_processes] WHERE process_code = ?";
        $chStmt = sqlsrv_query($conn, $chSql, [$code]);
        if ($chStmt && sqlsrv_has_rows($chStmt)) {
            $up = "UPDATE [dbo].[ve_processes] SET process_name = ?, stage = ?, standard_sequence = ?, is_mandatory_default = ?, requires_machine = ?, requires_scan = ?, status = ?, description = ?, updated_at = GETDATE() WHERE process_code = ?";
            sqlsrv_query($conn, $up, [$name, $stage, $seq, $mand, $mach, $scan, $status, $desc, $code]);
            $updated++;
        } else {
            $in = "INSERT INTO [dbo].[ve_processes] (process_code, process_name, stage, standard_sequence, is_mandatory_default, requires_machine, requires_scan, status, description, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, GETDATE(), GETDATE())";
            sqlsrv_query($conn, $in, [$code, $name, $stage, $seq, $mand, $mach, $scan, $status, $desc]);
            $imported++;
        }
    }
    fclose($handle);

    echo json_encode([
        'status'   => true,
        'message'  => "Import completed: {$imported} new processes added, {$updated} updated.",
        'imported' => $imported,
        'updated'  => $updated
    ]);
    exit;
}

// Invalid action
echo json_encode(['status' => false, 'message' => 'Invalid action or request method.']);
exit;
