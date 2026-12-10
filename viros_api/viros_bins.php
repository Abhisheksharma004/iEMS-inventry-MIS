<?php
/**
 * iEMS - BIN Master API Endpoint
 * File: viros_api/viros_bins.php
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
// 1. GET: Next Bin Code
// --------------------------------------------------------------------------
if ($action === 'next_code') {
    $type = trim($_GET['bin_type'] ?? 'Own BIN');
    $prefix = (stripos($type, 'cust') !== false) ? 'BIN-CUST' : 'BIN-OWN';

    $sql = "SELECT TOP 1 bin_code FROM [dbo].[ve_bins] WHERE bin_code LIKE ? ORDER BY bin_code DESC";
    $stmt = sqlsrv_query($conn, $sql, ["{$prefix}-%"]);
    $nextNum = 1;
    if ($stmt && $row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
        $parts = explode('-', $row['bin_code']);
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
// 2. GET: List Bins & Statistics
// --------------------------------------------------------------------------
if ($action === 'list') {
    $sql = "
        SELECT 
            b.id, b.bin_code, b.bin_name, b.bin_type, ISNULL(b.store_type, 'FG Store') AS store_type, b.customer_code,
            b.capacity_pcs, b.current_status, b.current_location,
            b.current_part_number, b.current_qty,
            b.status, b.remarks,
            CONVERT(VARCHAR(19), b.created_at, 120) AS created_at,
            CONVERT(VARCHAR(19), b.updated_at, 120) AS updated_at,
            CASE WHEN b.customer_code = 'ALL' THEN 'Company Owned / General' ELSE cust.customer_name END AS customer_display
        FROM [dbo].[ve_bins] b
        LEFT JOIN [dbo].[ve_customers] cust ON b.customer_code = cust.customer_code
        ORDER BY b.id DESC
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
            SUM(CASE WHEN current_status = 'Available' THEN 1 ELSE 0 END) AS available_count,
            SUM(CASE WHEN current_status = 'Occupied' THEN 1 ELSE 0 END) AS occupied_count,
            SUM(CASE WHEN current_status IN ('In-Transit', 'Customer Premises') THEN 1 ELSE 0 END) AS transit_count
        FROM [dbo].[ve_bins]
    ";
    $statStmt = sqlsrv_query($conn, $statSql);
    $stats = ($statStmt && $r = sqlsrv_fetch_array($statStmt, SQLSRV_FETCH_ASSOC)) ? $r : [];

    echo json_encode([
        'status' => true,
        'count'  => count($items),
        'stats'  => [
            'total'     => intval($stats['total_count'] ?? count($items)),
            'available' => intval($stats['available_count'] ?? 0),
            'occupied'  => intval($stats['occupied_count'] ?? 0),
            'transit'   => intval($stats['transit_count'] ?? 0)
        ],
        'data'   => $items
    ]);
    exit;
}

// --------------------------------------------------------------------------
// 3. POST: Save Bin (Insert / Update)
// --------------------------------------------------------------------------
if ($action === 'save') {
    $name = trim($_POST['bin_name'] ?? '');
    if (empty($name)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'BIN Name is required.']);
        exit;
    }

    $code = trim($_POST['bin_code'] ?? '');
    $type = trim($_POST['bin_type'] ?? 'Own BIN');

    if (empty($code)) {
        $prefix = (stripos($type, 'cust') !== false) ? 'BIN-CUST' : 'BIN-OWN';
        $sql = "SELECT TOP 1 bin_code FROM [dbo].[ve_bins] WHERE bin_code LIKE ? ORDER BY bin_code DESC";
        $stmt = sqlsrv_query($conn, $sql, ["{$prefix}-%"]);
        $nextNum = 1;
        if ($stmt && $row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
            $parts = explode('-', $row['bin_code']);
            $lastPart = end($parts);
            if (is_numeric($lastPart)) $nextNum = intval($lastPart) + 1;
        }
        $code = sprintf("%s-%03d", $prefix, $nextNum);
    }

    $customerCode   = trim($_POST['customer_code'] ?? 'ALL');
    $storeType      = trim($_POST['store_type'] ?? 'FG Store');
    if (!in_array($storeType, ['FG Store', 'RM Store', 'Both'])) $storeType = 'FG Store';
    $capacity       = intval($_POST['capacity_pcs'] ?? 50);
    $currentStatus  = trim($_POST['current_status'] ?? 'Available');
    $location       = trim($_POST['current_location'] ?? 'FG Store Bay 1');
    $partNumber     = trim($_POST['current_part_number'] ?? '');
    $currentQty     = intval($_POST['current_qty'] ?? 0);
    $status         = strtolower(trim($_POST['status'] ?? 'active'));
    $remarks        = trim($_POST['remarks'] ?? '');

    // Check if exists
    $checkSql = "SELECT id FROM [dbo].[ve_bins] WHERE bin_code = ?";
    $checkStmt = sqlsrv_query($conn, $checkSql, [$code]);
    $exists = ($checkStmt && sqlsrv_has_rows($checkStmt));

    if ($exists) {
        $upSql = "
            UPDATE [dbo].[ve_bins] SET
                bin_name = ?, bin_type = ?, store_type = ?, customer_code = ?,
                capacity_pcs = ?, current_status = ?, current_location = ?,
                current_part_number = ?, current_qty = ?,
                status = ?, remarks = ?, updated_at = GETDATE()
            WHERE bin_code = ?
        ";
        $upParams = [
            $name, $type, $storeType, $customerCode, $capacity, $currentStatus,
            $location, $partNumber ?: null, $currentQty, $status, $remarks, $code
        ];
        $stmt = sqlsrv_query($conn, $upSql, $upParams);
        if ($stmt === false) {
            http_response_code(500);
            echo json_encode(['status' => false, 'message' => 'Failed to update BIN.', 'errors' => sqlsrv_errors()]);
            exit;
        }
        echo json_encode(['status' => true, 'action' => 'update', 'message' => "BIN {$code} updated successfully.", 'bin_code' => $code]);
    } else {
        $inSql = "
            INSERT INTO [dbo].[ve_bins]
                (bin_code, bin_name, bin_type, store_type, customer_code, capacity_pcs, current_status, current_location, current_part_number, current_qty, status, remarks, created_at, updated_at)
            VALUES
                (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, GETDATE(), GETDATE())
        ";
        $inParams = [
            $code, $name, $type, $storeType, $customerCode, $capacity, $currentStatus,
            $location, $partNumber ?: null, $currentQty, $status, $remarks
        ];
        $stmt = sqlsrv_query($conn, $inSql, $inParams);
        if ($stmt === false) {
            http_response_code(500);
            echo json_encode(['status' => false, 'message' => 'Failed to register BIN.', 'errors' => sqlsrv_errors()]);
            exit;
        }
        echo json_encode(['status' => true, 'action' => 'create', 'message' => "BIN {$code} registered successfully.", 'bin_code' => $code]);
    }
    exit;
}

// --------------------------------------------------------------------------
// 4. POST: Delete Bin
// --------------------------------------------------------------------------
if ($action === 'delete') {
    $code = trim($_POST['bin_code'] ?? '');
    if (empty($code)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'BIN Code is required.']);
        exit;
    }

    $delSql = "DELETE FROM [dbo].[ve_bins] WHERE bin_code = ?";
    $delStmt = sqlsrv_query($conn, $delSql, [$code]);
    if ($delStmt === false) {
        http_response_code(500);
        echo json_encode(['status' => false, 'message' => 'Failed to delete BIN.', 'errors' => sqlsrv_errors()]);
        exit;
    }
    echo json_encode(['status' => true, 'message' => "BIN {$code} deleted successfully."]);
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
        echo json_encode(['status' => false, 'message' => 'No BIN codes provided.']);
        exit;
    }

    $placeholders = implode(',', array_fill(0, count($codes), '?'));
    $params = array_merge([$status], $codes);
    $sql = "UPDATE [dbo].[ve_bins] SET status = ?, updated_at = GETDATE() WHERE bin_code IN ($placeholders)";
    $stmt = sqlsrv_query($conn, $sql, $params);

    if ($stmt === false) {
        http_response_code(500);
        echo json_encode(['status' => false, 'message' => 'Bulk update failed.', 'errors' => sqlsrv_errors()]);
        exit;
    }
    echo json_encode(['status' => true, 'message' => count($codes) . " Bins updated to {$status}."]);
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
        echo json_encode(['status' => false, 'message' => 'No BIN codes provided.']);
        exit;
    }

    $placeholders = implode(',', array_fill(0, count($codes), '?'));
    $sql = "DELETE FROM [dbo].[ve_bins] WHERE bin_code IN ($placeholders)";
    $stmt = sqlsrv_query($conn, $sql, $codes);

    if ($stmt === false) {
        http_response_code(500);
        echo json_encode(['status' => false, 'message' => 'Bulk delete failed.', 'errors' => sqlsrv_errors()]);
        exit;
    }
    echo json_encode(['status' => true, 'message' => count($codes) . " Bins deleted successfully."]);
    exit;
}

// --------------------------------------------------------------------------
// 7. GET: Download Sample CSV Template
// --------------------------------------------------------------------------
if ($action === 'sample_csv') {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="bin_master_sample.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['BIN Code', 'BIN Name', 'BIN Type', 'Store Type', 'Customer Code', 'Capacity Pcs', 'Status', 'Remarks']);
    fputcsv($out, ['BIN-OWN-010', 'Antistatic ESD Bin Blue #10', 'Own BIN', 'FG Store', 'ALL', '50', 'active', 'Sample FG bin']);
    fputcsv($out, ['BIN-RM-010', 'RM ESD Reel Bin #10', 'Own BIN', 'RM Store', 'ALL', '100', 'active', 'Sample RM bin']);
    fputcsv($out, ['BIN-CUST-010', 'Delta Dedicated Tray #10', 'Customer BIN', 'FG Store', 'CUST-001', '40', 'active', 'Customer owned tray']);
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
        if (in_array($clean, ['bincode', 'code', 'binid'])) $map['code'] = $idx;
        elseif (in_array($clean, ['binname', 'name', 'description'])) $map['name'] = $idx;
        elseif (in_array($clean, ['storetype', 'store', 'storeallocation'])) $map['store'] = $idx;
        elseif (in_array($clean, ['bintype', 'type', 'containertype'])) $map['type'] = $idx;
        elseif (in_array($clean, ['customercode', 'customer', 'custcode', 'ownership'])) $map['customer'] = $idx;
        elseif (strpos($clean, 'cap') !== false) $map['capacity'] = $idx;
        elseif (strpos($clean, 'currstat') !== false || (strpos($clean, 'current') !== false && strpos($clean, 'stat') !== false)) $map['current_status'] = $idx;
        elseif (strpos($clean, 'loc') !== false) $map['location'] = $idx;
        elseif ($clean === 'status') $map['status'] = $idx;
        elseif (strpos($clean, 'rem') !== false) $map['remarks'] = $idx;
    }

    if (!isset($map['name'])) {
        fclose($handle);
        echo json_encode(['status' => false, 'message' => 'CSV must have a "BIN Name" column.']);
        exit;
    }

    $imported = 0;
    $updated = 0;

    while (($row = fgetcsv($handle)) !== false) {
        if (empty(array_filter($row))) continue;

        $name = trim($row[$map['name']] ?? '');
        if (empty($name)) continue;

        $type  = isset($map['type']) ? trim($row[$map['type']]) : 'Own BIN';
        $storeRaw = isset($map['store']) ? strtolower(trim($row[$map['store']] ?? '')) : '';
        $store = ($storeRaw === 'rm store' || $storeRaw === 'rm') ? 'RM Store' : (($storeRaw === 'both') ? 'Both' : 'FG Store');
        $code = isset($map['code']) ? trim($row[$map['code']]) : '';
        if (empty($code)) {
            $prefix = (stripos($type, 'cust') !== false) ? 'BIN-CUST' : 'BIN-OWN';
            $sqlC = "SELECT TOP 1 bin_code FROM [dbo].[ve_bins] WHERE bin_code LIKE ? ORDER BY bin_code DESC";
            $stmtC = sqlsrv_query($conn, $sqlC, ["{$prefix}-%"]);
            $nextNum = 1;
            if ($stmtC && $rc = sqlsrv_fetch_array($stmtC, SQLSRV_FETCH_ASSOC)) {
                $p = explode('-', $rc['bin_code']);
                $lp = end($p);
                if (is_numeric($lp)) $nextNum = intval($lp) + 1;
            }
            $code = sprintf("%s-%03d", $prefix, $nextNum);
        }

        $cust = isset($map['customer']) ? trim($row[$map['customer']]) : 'ALL';
        $cap  = isset($map['capacity']) ? intval($row[$map['capacity']]) : 50;
        $cst  = isset($map['current_status']) && trim($row[$map['current_status']] ?? '') !== '' ? trim($row[$map['current_status']]) : 'Available';
        $loc  = isset($map['location']) && trim($row[$map['location']] ?? '') !== '' ? trim($row[$map['location']]) : ($store === 'RM Store' ? 'RM Store Bay 1' : 'FG Store Bay 1');
        $stat = isset($map['status']) ? strtolower(trim($row[$map['status']])) : 'active';
        $rem  = isset($map['remarks']) ? trim($row[$map['remarks']]) : '';

        $chSql = "SELECT id FROM [dbo].[ve_bins] WHERE bin_code = ?";
        $chStmt = sqlsrv_query($conn, $chSql, [$code]);
        if ($chStmt && sqlsrv_has_rows($chStmt)) {
            $up = "UPDATE [dbo].[ve_bins] SET bin_name = ?, bin_type = ?, store_type = ?, customer_code = ?, capacity_pcs = ?, current_status = ?, current_location = ?, status = ?, remarks = ?, updated_at = GETDATE() WHERE bin_code = ?";
            sqlsrv_query($conn, $up, [$name, $type, $store, $cust, $cap, $cst, $loc, $stat, $rem, $code]);
            $updated++;
        } else {
            $in = "INSERT INTO [dbo].[ve_bins] (bin_code, bin_name, bin_type, store_type, customer_code, capacity_pcs, current_status, current_location, status, remarks, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, GETDATE(), GETDATE())";
            sqlsrv_query($conn, $in, [$code, $name, $type, $store, $cust, $cap, $cst, $loc, $stat, $rem]);
            $imported++;
        }
    }
    fclose($handle);

    echo json_encode([
        'status'   => true,
        'message'  => "Import completed: {$imported} bins added, {$updated} updated.",
        'imported' => $imported,
        'updated'  => $updated
    ]);
    exit;
}

echo json_encode(['status' => false, 'message' => 'Invalid action or method.']);
exit;
