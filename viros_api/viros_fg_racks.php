<?php
/**
 * iEMS - FG Store Rack Master API
 * File: viros_api/viros_fg_racks.php
 */

if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

header('Content-Type: application/json; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');

require_once __DIR__ . '/../viros_config/viros_db.php';

// Ensure ve_fg_racks table exists
sqlsrv_query($conn, "
IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 've_fg_racks')
BEGIN
    CREATE TABLE [dbo].[ve_fg_racks] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [rack_code] VARCHAR(50) NOT NULL UNIQUE,
        [rack_name] VARCHAR(150) NOT NULL,
        [zone_name] VARCHAR(100) NULL,
        [shelf_count] INT NOT NULL DEFAULT 4,
        [remarks] NVARCHAR(500) NULL,
        [status] VARCHAR(20) NOT NULL DEFAULT 'active',
        [created_at] DATETIME DEFAULT GETDATE(),
        [updated_at] DATETIME DEFAULT GETDATE()
    )
END
");

$action = $_GET['action'] ?? $_POST['action'] ?? '';

// 1. GET: Single FG Rack
if ($action === 'get') {
    $id = intval($_GET['id'] ?? 0);
    $stmt = sqlsrv_query($conn, "SELECT * FROM [dbo].[ve_fg_racks] WHERE id = ?", [$id]);
    $row = $stmt ? sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC) : null;
    if (!$row) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => 'FG Rack not found.']);
        exit;
    }
    echo json_encode(['status' => true, 'data' => $row]);
    exit;
}

// 2. POST: Save / Update FG Rack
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
        echo json_encode(['status' => false, 'message' => 'FG Rack Code and Rack Name are required.']);
        exit;
    }

    if ($id > 0) {
        $dup = sqlsrv_query($conn, "SELECT id FROM [dbo].[ve_fg_racks] WHERE rack_code = ? AND id <> ?", [$rackCode, $id]);
        if ($dup && sqlsrv_has_rows($dup)) {
            http_response_code(400);
            echo json_encode(['status' => false, 'message' => "FG Rack Code '{$rackCode}' already exists."]);
            exit;
        }
        $st = sqlsrv_query($conn, "
            UPDATE [dbo].[ve_fg_racks]
            SET rack_code = ?, rack_name = ?, zone_name = ?, shelf_count = ?, remarks = ?, status = ?, updated_at = GETDATE()
            WHERE id = ?
        ", [$rackCode, $rackName, $zoneName, $shelfCount, $remarks, $status, $id]);
        if ($st === false) {
            http_response_code(400);
            echo json_encode(['status' => false, 'message' => 'Failed to update FG Rack.']);
            exit;
        }
        echo json_encode(['status' => true, 'message' => "FG Rack '{$rackCode}' updated.", 'id' => $id]);
    } else {
        $dup = sqlsrv_query($conn, "SELECT id FROM [dbo].[ve_fg_racks] WHERE rack_code = ?", [$rackCode]);
        if ($dup && sqlsrv_has_rows($dup)) {
            http_response_code(400);
            echo json_encode(['status' => false, 'message' => "FG Rack Code '{$rackCode}' already exists."]);
            exit;
        }
        $st = sqlsrv_query($conn, "
            INSERT INTO [dbo].[ve_fg_racks] (rack_code, rack_name, zone_name, shelf_count, remarks, status)
            OUTPUT INSERTED.id
            VALUES (?, ?, ?, ?, ?, ?)
        ", [$rackCode, $rackName, $zoneName, $shelfCount, $remarks, $status]);
        if ($st === false || !($row = sqlsrv_fetch_array($st, SQLSRV_FETCH_ASSOC))) {
            http_response_code(400);
            echo json_encode(['status' => false, 'message' => 'Failed to create FG Rack.']);
            exit;
        }
        echo json_encode(['status' => true, 'message' => "FG Rack '{$rackCode}' created.", 'id' => (int)$row['id']]);
    }
    exit;
}

// 3. POST: Delete FG Rack (Only if no live FG stock)
if ($action === 'delete') {
    $id = intval($_POST['id'] ?? 0);
    $rStmt = sqlsrv_query($conn, "SELECT rack_code FROM [dbo].[ve_fg_racks] WHERE id = ?", [$id]);
    $rack = $rStmt ? sqlsrv_fetch_array($rStmt, SQLSRV_FETCH_ASSOC) : null;
    if (!$rack) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => 'FG Rack not found.']);
        exit;
    }

    $bChk = sqlsrv_query($conn, "SELECT id FROM [dbo].[ve_packing_lots] WHERE rack_code = ? AND fg_status IN ('in_fg_store', 'partial_dispatched')", [$rack['rack_code']]);
    if ($bChk && sqlsrv_has_rows($bChk)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => "Cannot delete '{$rack['rack_code']}' because it has live FG stock."]);
        exit;
    }

    sqlsrv_query($conn, "DELETE FROM [dbo].[ve_fg_racks] WHERE id = ?", [$id]);
    echo json_encode(['status' => true, 'message' => "FG Rack '{$rack['rack_code']}' deleted."]);
    exit;
}

if ($action === 'bulk_status') {
    $data = json_decode(file_get_contents('php://input'), true);
    $ids = array_values(array_filter(array_map('intval', $data['ids'] ?? [])));
    $status = strtolower(trim($data['status'] ?? 'active'));
    if (empty($ids)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'No FG racks selected.']);
        exit;
    }
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $stmt = sqlsrv_query($conn, "UPDATE [dbo].[ve_fg_racks] SET status = ?, updated_at = GETDATE() WHERE id IN ($ph)", array_merge([$status], $ids));
    if ($stmt === false) {
        http_response_code(500);
        echo json_encode(['status' => false, 'message' => 'Bulk status update failed.']);
        exit;
    }
    echo json_encode(['status' => true, 'message' => count($ids) . " FG rack(s) marked as {$status}."]);
    exit;
}

if ($action === 'bulk_delete') {
    $data = json_decode(file_get_contents('php://input'), true);
    $ids = array_values(array_filter(array_map('intval', $data['ids'] ?? [])));
    if (empty($ids)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'No FG racks selected.']);
        exit;
    }
    $deleted = 0; $skipped = 0;
    foreach ($ids as $id) {
        $rStmt = sqlsrv_query($conn, "SELECT rack_code FROM [dbo].[ve_fg_racks] WHERE id = ?", [$id]);
        $rack = $rStmt ? sqlsrv_fetch_array($rStmt, SQLSRV_FETCH_ASSOC) : null;
        if (!$rack) continue;
        $bChk = sqlsrv_query($conn, "SELECT id FROM [dbo].[ve_packing_lots] WHERE rack_code = ? AND fg_status IN ('in_fg_store', 'partial_dispatched')", [$rack['rack_code']]);
        if ($bChk && sqlsrv_has_rows($bChk)) { $skipped++; continue; }
        sqlsrv_query($conn, "DELETE FROM [dbo].[ve_fg_racks] WHERE id = ?", [$id]);
        $deleted++;
    }
    echo json_encode(['status' => true, 'message' => "{$deleted} FG rack(s) deleted" . ($skipped > 0 ? ", {$skipped} skipped (live FG stock)." : ".")]);
    exit;
}

http_response_code(400);
echo json_encode(['status' => false, 'message' => 'Invalid action.']);
