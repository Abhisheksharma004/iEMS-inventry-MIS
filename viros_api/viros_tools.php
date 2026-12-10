<?php
/**
 * iEMS - Tools, Jigs & Stencils Master API Endpoint
 * File: viros_api/viros_tools.php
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
// 1. GET: Next Tool Code
// --------------------------------------------------------------------------
if ($action === 'next_code') {
    $type = trim($_GET['tool_type'] ?? 'SMT Stencil');
    $prefix = 'JIG';
    if (stripos($type, 'stencil') !== false) {
        $prefix = 'STN';
    } elseif (stripos($type, 'pallet') !== false || stripos($type, 'wave') !== false) {
        $prefix = 'PAL';
    }

    $sql = "SELECT TOP 1 tool_code FROM [dbo].[ve_tools_jigs] WHERE tool_code LIKE ? ORDER BY tool_code DESC";
    $stmt = sqlsrv_query($conn, $sql, ["{$prefix}-%"]);
    $nextNum = 1;
    if ($stmt && $row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
        $parts = explode('-', $row['tool_code']);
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
// 2. GET: List Tools & Statistics
// --------------------------------------------------------------------------
if ($action === 'list') {
    $sql = "
        SELECT 
            t.id, t.tool_code, t.tool_name, t.tool_type, t.customer_code,
            t.part_number, t.rack_location, t.stroke_count, t.max_cycles,
            t.ownership, t.maintenance_due_cycles, t.status, t.remarks,
            CONVERT(VARCHAR(19), t.created_at, 120) AS created_at,
            CONVERT(VARCHAR(19), t.updated_at, 120) AS updated_at,
            CASE WHEN t.customer_code = 'ALL' THEN 'Company Owned / General' ELSE cust.customer_name END AS customer_display
        FROM [dbo].[ve_tools_jigs] t
        LEFT JOIN [dbo].[ve_customers] cust ON t.customer_code = cust.customer_code
        ORDER BY t.id DESC
    ";
    $stmt = sqlsrv_query($conn, $sql);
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
            SUM(CASE WHEN tool_type LIKE '%Stencil%' THEN 1 ELSE 0 END) AS stencil_count,
            SUM(CASE WHEN tool_type LIKE '%Pallet%' THEN 1 ELSE 0 END) AS pallet_count,
            SUM(CASE WHEN tool_type LIKE '%Jig%' OR tool_type LIKE '%Fixture%' THEN 1 ELSE 0 END) AS jig_count
        FROM [dbo].[ve_tools_jigs]
    ";
    $statStmt = sqlsrv_query($conn, $statSql);
    $stats = ($statStmt && $r = sqlsrv_fetch_array($statStmt, SQLSRV_FETCH_ASSOC)) ? $r : [];

    echo json_encode([
        'status' => true,
        'count'  => count($items),
        'stats'  => [
            'total'    => intval($stats['total_count'] ?? count($items)),
            'stencils' => intval($stats['stencil_count'] ?? 0),
            'pallets'  => intval($stats['pallet_count'] ?? 0),
            'jigs'     => intval($stats['jig_count'] ?? 0)
        ],
        'data'   => $items
    ]);
    exit;
}

// --------------------------------------------------------------------------
// 3. POST: Save Tool (Insert / Update)
// --------------------------------------------------------------------------
if ($action === 'save') {
    $name = trim($_POST['tool_name'] ?? '');
    if (empty($name)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Tool / Fixture Name is required.']);
        exit;
    }

    $code = trim($_POST['tool_code'] ?? '');
    $type = trim($_POST['tool_type'] ?? 'SMT Stencil');

    if (empty($code)) {
        $prefix = (stripos($type, 'stencil') !== false) ? 'STN' : ((stripos($type, 'pallet') !== false) ? 'PAL' : 'JIG');
        $sql = "SELECT TOP 1 tool_code FROM [dbo].[ve_tools_jigs] WHERE tool_code LIKE ? ORDER BY tool_code DESC";
        $stmt = sqlsrv_query($conn, $sql, ["{$prefix}-%"]);
        $nextNum = 1;
        if ($stmt && $row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
            $parts = explode('-', $row['tool_code']);
            $lastPart = end($parts);
            if (is_numeric($lastPart)) $nextNum = intval($lastPart) + 1;
        }
        $code = sprintf("%s-%03d", $prefix, $nextNum);
    }

    $customerCode = trim($_POST['customer_code'] ?? 'ALL');
    $partNumber   = trim($_POST['part_number'] ?? '');
    $rackLocation = trim($_POST['rack_location'] ?? 'Tool Cabinet A-1');
    $strokeCount  = intval($_POST['stroke_count'] ?? 0);
    $maxCycles    = intval($_POST['max_cycles'] ?? 50000);
    $ownership    = trim($_POST['ownership'] ?? 'Customer Owned');
    $maintCycles  = intval($_POST['maintenance_due_cycles'] ?? 10000);
    $status       = strtolower(trim($_POST['status'] ?? 'active'));
    $remarks      = trim($_POST['remarks'] ?? '');

    // Check if exists
    $checkSql = "SELECT id FROM [dbo].[ve_tools_jigs] WHERE tool_code = ?";
    $checkStmt = sqlsrv_query($conn, $checkSql, [$code]);
    $exists = ($checkStmt && sqlsrv_has_rows($checkStmt));

    if ($exists) {
        $upSql = "
            UPDATE [dbo].[ve_tools_jigs] SET
                tool_name = ?, tool_type = ?, customer_code = ?,
                part_number = ?, rack_location = ?, stroke_count = ?,
                max_cycles = ?, ownership = ?, maintenance_due_cycles = ?,
                status = ?, remarks = ?, updated_at = GETDATE()
            WHERE tool_code = ?
        ";
        $upParams = [
            $name, $type, $customerCode, $partNumber ?: null,
            $rackLocation, $strokeCount, $maxCycles, $ownership,
            $maintCycles, $status, $remarks, $code
        ];
        $stmt = sqlsrv_query($conn, $upSql, $upParams);
        if ($stmt === false) {
            http_response_code(500);
            echo json_encode(['status' => false, 'message' => 'Failed to update tool asset.', 'errors' => sqlsrv_errors()]);
            exit;
        }
        echo json_encode(['status' => true, 'action' => 'update', 'message' => "Tool {$code} updated successfully.", 'tool_code' => $code]);
    } else {
        $inSql = "
            INSERT INTO [dbo].[ve_tools_jigs]
                (tool_code, tool_name, tool_type, customer_code, part_number, rack_location, stroke_count, max_cycles, ownership, maintenance_due_cycles, status, remarks, created_at, updated_at)
            VALUES
                (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, GETDATE(), GETDATE())
        ";
        $inParams = [
            $code, $name, $type, $customerCode, $partNumber ?: null,
            $rackLocation, $strokeCount, $maxCycles, $ownership,
            $maintCycles, $status, $remarks
        ];
        $stmt = sqlsrv_query($conn, $inSql, $inParams);
        if ($stmt === false) {
            http_response_code(500);
            echo json_encode(['status' => false, 'message' => 'Failed to register tool asset.', 'errors' => sqlsrv_errors()]);
            exit;
        }
        echo json_encode(['status' => true, 'action' => 'create', 'message' => "Tool {$code} registered successfully.", 'tool_code' => $code]);
    }
    exit;
}

// --------------------------------------------------------------------------
// 4. POST: Delete Tool
// --------------------------------------------------------------------------
if ($action === 'delete') {
    $code = trim($_POST['tool_code'] ?? '');
    if (empty($code)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Tool Code is required.']);
        exit;
    }

    $delSql = "DELETE FROM [dbo].[ve_tools_jigs] WHERE tool_code = ?";
    $delStmt = sqlsrv_query($conn, $delSql, [$code]);
    if ($delStmt === false) {
        http_response_code(500);
        echo json_encode(['status' => false, 'message' => 'Failed to delete tool.', 'errors' => sqlsrv_errors()]);
        exit;
    }
    echo json_encode(['status' => true, 'message' => "Tool {$code} deleted successfully."]);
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
        echo json_encode(['status' => false, 'message' => 'No Tool codes provided.']);
        exit;
    }

    $placeholders = implode(',', array_fill(0, count($codes), '?'));
    $params = array_merge([$status], $codes);
    $sql = "UPDATE [dbo].[ve_tools_jigs] SET status = ?, updated_at = GETDATE() WHERE tool_code IN ($placeholders)";
    $stmt = sqlsrv_query($conn, $sql, $params);

    if ($stmt === false) {
        http_response_code(500);
        echo json_encode(['status' => false, 'message' => 'Bulk update failed.', 'errors' => sqlsrv_errors()]);
        exit;
    }
    echo json_encode(['status' => true, 'message' => count($codes) . " Tools updated to {$status}."]);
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
        echo json_encode(['status' => false, 'message' => 'No Tool codes provided.']);
        exit;
    }

    $placeholders = implode(',', array_fill(0, count($codes), '?'));
    $sql = "DELETE FROM [dbo].[ve_tools_jigs] WHERE tool_code IN ($placeholders)";
    $stmt = sqlsrv_query($conn, $sql, $codes);

    if ($stmt === false) {
        http_response_code(500);
        echo json_encode(['status' => false, 'message' => 'Bulk delete failed.', 'errors' => sqlsrv_errors()]);
        exit;
    }
    echo json_encode(['status' => true, 'message' => count($codes) . " Tools deleted successfully."]);
    exit;
}

// --------------------------------------------------------------------------
// 7. GET: Download Sample CSV Template
// --------------------------------------------------------------------------
if ($action === 'sample_csv') {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="tools_jigs_sample.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Tool Code', 'Tool Name', 'Tool Type', 'Customer Code', 'Part Number', 'Rack Location', 'Max Cycles', 'Ownership', 'Status', 'Remarks']);
    fputcsv($out, ['STN-SOL-001', 'Laser Stencil Top Side', 'SMT Stencil', 'CUST-001', 'PCB-INVERTER-V2.1', 'Rack A-05', '50000', 'Customer Owned', 'active', 'Stainless steel 120um']);
    fputcsv($out, ['PAL-WAV-002', 'Wave Pallet Carrier #2', 'Wave Solder Pallet', 'CUST-001', 'PCB-INVERTER-V2.1', 'Stand B-01', '30000', 'Company Owned', 'active', 'Durostone titanium clamps']);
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

    $map = [];
    foreach ($header as $idx => $col) {
        $clean = strtolower(trim(preg_replace('/[^a-zA-Z0-9]/', '', $col)));
        if (in_array($clean, ['toolcode', 'code', 'toolid'])) $map['code'] = $idx;
        elseif (in_array($clean, ['toolname', 'name', 'description'])) $map['name'] = $idx;
        elseif (in_array($clean, ['tooltype', 'type', 'category'])) $map['type'] = $idx;
        elseif (in_array($clean, ['customercode', 'customer', 'custcode'])) $map['customer'] = $idx;
        elseif (strpos($clean, 'part') !== false) $map['part'] = $idx;
        elseif (strpos($clean, 'rack') !== false || strpos($clean, 'loc') !== false) $map['location'] = $idx;
        elseif (strpos($clean, 'cycle') !== false || strpos($clean, 'max') !== false) $map['max_cycles'] = $idx;
        elseif (strpos($clean, 'owner') !== false) $map['ownership'] = $idx;
        elseif ($clean === 'status') $map['status'] = $idx;
        elseif (strpos($clean, 'rem') !== false) $map['remarks'] = $idx;
    }

    if (!isset($map['name'])) {
        fclose($handle);
        echo json_encode(['status' => false, 'message' => 'CSV must have a "Tool Name" column.']);
        exit;
    }

    $imported = 0;
    $updated = 0;

    while (($row = fgetcsv($handle)) !== false) {
        if (empty(array_filter($row))) continue;

        $name = trim($row[$map['name']] ?? '');
        if (empty($name)) continue;

        $type = isset($map['type']) ? trim($row[$map['type']]) : 'SMT Stencil';
        $code = isset($map['code']) ? trim($row[$map['code']]) : '';
        if (empty($code)) {
            $prefix = (stripos($type, 'stencil') !== false) ? 'STN' : ((stripos($type, 'pallet') !== false) ? 'PAL' : 'JIG');
            $sqlC = "SELECT TOP 1 tool_code FROM [dbo].[ve_tools_jigs] WHERE tool_code LIKE ? ORDER BY tool_code DESC";
            $stmtC = sqlsrv_query($conn, $sqlC, ["{$prefix}-%"]);
            $nextNum = 1;
            if ($stmtC && $rc = sqlsrv_fetch_array($stmtC, SQLSRV_FETCH_ASSOC)) {
                $p = explode('-', $rc['tool_code']);
                $lp = end($p);
                if (is_numeric($lp)) $nextNum = intval($lp) + 1;
            }
            $code = sprintf("%s-%03d", $prefix, $nextNum);
        }

        $cust = isset($map['customer']) ? trim($row[$map['customer']]) : 'ALL';
        $part = isset($map['part']) ? trim($row[$map['part']]) : null;
        $rack = isset($map['location']) ? trim($row[$map['location']]) : 'Tool Cabinet A-1';
        $maxC = isset($map['max_cycles']) ? intval($row[$map['max_cycles']]) : 50000;
        $own  = isset($map['ownership']) ? trim($row[$map['ownership']]) : 'Customer Owned';
        $stat = isset($map['status']) ? strtolower(trim($row[$map['status']])) : 'active';
        $rem  = isset($map['remarks']) ? trim($row[$map['remarks']]) : '';

        $chSql = "SELECT id FROM [dbo].[ve_tools_jigs] WHERE tool_code = ?";
        $chStmt = sqlsrv_query($conn, $chSql, [$code]);
        if ($chStmt && sqlsrv_has_rows($chStmt)) {
            $up = "UPDATE [dbo].[ve_tools_jigs] SET tool_name = ?, tool_type = ?, customer_code = ?, part_number = ?, rack_location = ?, max_cycles = ?, ownership = ?, status = ?, remarks = ?, updated_at = GETDATE() WHERE tool_code = ?";
            sqlsrv_query($conn, $up, [$name, $type, $cust, $part, $rack, $maxC, $own, $stat, $rem, $code]);
            $updated++;
        } else {
            $in = "INSERT INTO [dbo].[ve_tools_jigs] (tool_code, tool_name, tool_type, customer_code, part_number, rack_location, stroke_count, max_cycles, ownership, maintenance_due_cycles, status, remarks, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, 0, ?, ?, 10000, ?, ?, GETDATE(), GETDATE())";
            sqlsrv_query($conn, $in, [$code, $name, $type, $cust, $part, $rack, $maxC, $own, $stat, $rem]);
            $imported++;
        }
    }
    fclose($handle);

    echo json_encode([
        'status'   => true,
        'message'  => "Import completed: {$imported} tools registered, {$updated} updated.",
        'imported' => $imported,
        'updated'  => $updated
    ]);
    exit;
}

echo json_encode(['status' => false, 'message' => 'Invalid action or method.']);
exit;
