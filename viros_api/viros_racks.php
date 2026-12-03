<?php
/**
 * iEMS - RM Store Rack Master API
 * File: viros_api/viros_racks.php
 */

if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

header('Content-Type: application/json; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');

require_once __DIR__ . '/../viros_config/viros_db.php';

$action = $_GET['action'] ?? $_POST['action'] ?? '';

// 1. GET: List Racks with live stock batch occupancy
if ($action === 'list') {
    $sql = "
        SELECT r.*,
               (SELECT COUNT(*) FROM [dbo].[ve_stock_batches] b WHERE b.bin_location = r.rack_code AND b.available_qty > 0 AND b.batch_status = 'in_stock') AS live_batches,
               ISNULL((SELECT SUM(b.available_qty) FROM [dbo].[ve_stock_batches] b WHERE b.bin_location = r.rack_code AND b.available_qty > 0 AND b.batch_status = 'in_stock'), 0) AS live_qty
        FROM [dbo].[ve_racks] r
        ORDER BY r.rack_code ASC
    ";
    $stmt = sqlsrv_query($conn, $sql);
    if ($stmt === false) {
        http_response_code(500);
        echo json_encode(['status' => false, 'message' => 'Failed to fetch racks.']);
        exit;
    }
    $rows = [];
    while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
        $rows[] = $row;
    }
    echo json_encode(['status' => true, 'data' => $rows]);
    exit;
}

// 2. GET: Single Rack
if ($action === 'get') {
    $id = intval($_GET['id'] ?? 0);
    $stmt = sqlsrv_query($conn, "SELECT * FROM [dbo].[ve_racks] WHERE id = ?", [$id]);
    $row = $stmt ? sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC) : null;
    if (!$row) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => 'Rack not found.']);
        exit;
    }
    echo json_encode(['status' => true, 'data' => $row]);
    exit;
}

// 3. POST: Save / Update Rack
if ($action === 'save') {
    $id         = intval($_POST['rackId'] ?? 0);
    $rackCode   = strtoupper(trim($_POST['rackCode'] ?? ''));
    $rackName   = trim($_POST['rackName'] ?? '');
    $zoneName   = trim($_POST['zoneName'] ?? '');
    $shelfCount = max(1, intval($_POST['shelfCount'] ?? 4));
    $remarks    = trim($_POST['remarks'] ?? '');
    $status     = strtolower(trim($_POST['status'] ?? 'active')) === 'inactive' ? 'inactive' : 'active';

    if ($rackCode === '' || $rackName === '') {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Rack Code and Rack Name are required.']);
        exit;
    }

    if ($id > 0) {
        $dup = sqlsrv_query($conn, "SELECT id FROM [dbo].[ve_racks] WHERE rack_code = ? AND id <> ?", [$rackCode, $id]);
        if ($dup && sqlsrv_has_rows($dup)) {
            http_response_code(400);
            echo json_encode(['status' => false, 'message' => "Rack Code '{$rackCode}' already exists."]);
            exit;
        }
        $uSql = "
            UPDATE [dbo].[ve_racks]
            SET rack_code = ?, rack_name = ?, zone_name = ?, shelf_count = ?, remarks = ?, status = ?, updated_at = GETDATE()
            WHERE id = ?
        ";
        $st = sqlsrv_query($conn, $uSql, [$rackCode, $rackName, $zoneName, $shelfCount, $remarks, $status, $id]);
        if ($st === false) {
            http_response_code(400);
            echo json_encode(['status' => false, 'message' => 'Failed to update rack.']);
            exit;
        }
        echo json_encode(['status' => true, 'message' => "Rack '{$rackCode}' updated.", 'id' => $id]);
    } else {
        $dup = sqlsrv_query($conn, "SELECT id FROM [dbo].[ve_racks] WHERE rack_code = ?", [$rackCode]);
        if ($dup && sqlsrv_has_rows($dup)) {
            http_response_code(400);
            echo json_encode(['status' => false, 'message' => "Rack Code '{$rackCode}' already exists."]);
            exit;
        }
        $iSql = "
            INSERT INTO [dbo].[ve_racks] (rack_code, rack_name, zone_name, shelf_count, remarks, status)
            OUTPUT INSERTED.id
            VALUES (?, ?, ?, ?, ?, ?)
        ";
        $st = sqlsrv_query($conn, $iSql, [$rackCode, $rackName, $zoneName, $shelfCount, $remarks, $status]);
        if ($st === false || !($r = sqlsrv_fetch_array($st, SQLSRV_FETCH_ASSOC))) {
            http_response_code(400);
            echo json_encode(['status' => false, 'message' => 'Failed to create rack.']);
            exit;
        }
        echo json_encode(['status' => true, 'message' => "Rack '{$rackCode}' created.", 'id' => (int)$r['id']]);
    }
    exit;
}

// 4. POST: Delete Rack (Blocked if live stock batches exist in it)
if ($action === 'delete') {
    $id = intval($_POST['id'] ?? 0);
    $rStmt = sqlsrv_query($conn, "SELECT rack_code FROM [dbo].[ve_racks] WHERE id = ?", [$id]);
    $rack = $rStmt ? sqlsrv_fetch_array($rStmt, SQLSRV_FETCH_ASSOC) : null;
    if (!$rack) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => 'Rack not found.']);
        exit;
    }

    $bChk = sqlsrv_query($conn, "SELECT id FROM [dbo].[ve_stock_batches] WHERE bin_location = ? AND available_qty > 0 AND batch_status = 'in_stock'", [$rack['rack_code']]);
    if ($bChk && sqlsrv_has_rows($bChk)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => "Cannot delete '{$rack['rack_code']}' because it currently holds live stock batches."]);
        exit;
    }

    sqlsrv_query($conn, "DELETE FROM [dbo].[ve_racks] WHERE id = ?", [$id]);
    echo json_encode(['status' => true, 'message' => "Rack '{$rack['rack_code']}' deleted."]);
    exit;
}

if ($action === 'bulk_status') {
    $data = json_decode(file_get_contents('php://input'), true);
    $ids = array_values(array_filter(array_map('intval', $data['ids'] ?? [])));
    $status = strtolower(trim($data['status'] ?? 'active'));
    if (empty($ids)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'No racks selected.']);
        exit;
    }
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $stmt = sqlsrv_query($conn, "UPDATE [dbo].[ve_racks] SET status = ?, updated_at = GETDATE() WHERE id IN ($ph)", array_merge([$status], $ids));
    if ($stmt === false) {
        http_response_code(500);
        echo json_encode(['status' => false, 'message' => 'Bulk status update failed.']);
        exit;
    }
    echo json_encode(['status' => true, 'message' => count($ids) . " rack(s) marked as {$status}."]);
    exit;
}

if ($action === 'bulk_delete') {
    $data = json_decode(file_get_contents('php://input'), true);
    $ids = array_values(array_filter(array_map('intval', $data['ids'] ?? [])));
    if (empty($ids)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'No racks selected.']);
        exit;
    }
    $deleted = 0; $skipped = 0;
    foreach ($ids as $id) {
        $rStmt = sqlsrv_query($conn, "SELECT rack_code FROM [dbo].[ve_racks] WHERE id = ?", [$id]);
        $rack = $rStmt ? sqlsrv_fetch_array($rStmt, SQLSRV_FETCH_ASSOC) : null;
        if (!$rack) continue;
        $bChk = sqlsrv_query($conn, "SELECT id FROM [dbo].[ve_stock_batches] WHERE bin_location = ? AND available_qty > 0 AND batch_status = 'in_stock'", [$rack['rack_code']]);
        if ($bChk && sqlsrv_has_rows($bChk)) { $skipped++; continue; }
        sqlsrv_query($conn, "DELETE FROM [dbo].[ve_racks] WHERE id = ?", [$id]);
        $deleted++;
    }
    echo json_encode(['status' => true, 'message' => "{$deleted} rack(s) deleted" . ($skipped > 0 ? ", {$skipped} skipped (live stock)." : ".")]);
    exit;
}

echo json_encode(['status' => false, 'message' => 'Invalid API action.']);
