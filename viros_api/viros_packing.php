<?php
/**
 * iEMS - Packing Station & FG BIN Packing API
 * File: viros_api/viros_packing.php
 */

if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

header('Content-Type: application/json; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');

require_once __DIR__ . '/../viros_config/viros_db.php';

// Ensure ve_packing_lots table exists
sqlsrv_query($conn, "
IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 've_packing_lots')
BEGIN
    CREATE TABLE [dbo].[ve_packing_lots] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [pack_no] VARCHAR(40) NOT NULL,
        [pack_date] DATE NOT NULL,
        [pdi_id] INT NOT NULL,
        [pdi_no] VARCHAR(40) NOT NULL,
        [req_id] INT NOT NULL,
        [req_no] VARCHAR(40) NOT NULL,
        [po_id] INT NULL,
        [po_number] VARCHAR(50) NULL,
        [part_number] VARCHAR(100) NOT NULL,
        [customer_code] VARCHAR(50) NOT NULL,
        [bin_code] VARCHAR(50) NOT NULL,
        [rack_code] VARCHAR(50) NULL,
        [packed_qty] DECIMAL(12,4) NOT NULL DEFAULT 0,
        [dispatched_qty] DECIMAL(12,4) NOT NULL DEFAULT 0,
        [fg_status] VARCHAR(30) DEFAULT 'in_fg_store',
        [remarks] NVARCHAR(500) NULL,
        [packed_by] VARCHAR(100) NULL,
        [created_at] DATETIME DEFAULT GETDATE()
    )
END
");

$action = $_GET['action'] ?? $_POST['action'] ?? '';
$currentUser = $_SESSION['user_name'] ?? $_SESSION['full_name'] ?? $_SESSION['username'] ?? 'Packing';

// 1. GET: Next Packing No
if ($action === 'next_code') {
    $stmt = sqlsrv_query($conn, "SELECT TOP 1 pack_no FROM [dbo].[ve_packing_lots] WHERE pack_no LIKE 'PKG-%' ORDER BY id DESC");
    $nextNum = 1;
    if ($stmt && $r = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
        if (preg_match('/PKG-(\d+)/', $r['pack_no'], $m)) $nextNum = intval($m[1]) + 1;
    }
    echo json_encode(['status' => true, 'next_code' => sprintf('PKG-%03d', $nextNum)]);
    exit;
}

// 2. GET: Lookup PDI Certificate (or Job Card Req No) for Packing
if ($action === 'lookup_pdi') {
    $code = trim($_GET['code'] ?? '');
    if ($code === '') {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Please scan or enter PDI No (e.g. PDI-001).']);
        exit;
    }

    $pStmt = sqlsrv_query($conn, "
        SELECT TOP 1 q.*, CONVERT(VARCHAR(10), q.pdi_date, 120) AS pdi_date_str,
               c.customer_name, p.part_name
        FROM [dbo].[ve_pdi_inspections] q
        LEFT JOIN [dbo].[ve_customers] c ON q.customer_code = c.customer_code
        LEFT JOIN [dbo].[ve_rm_requisitions] r ON q.req_id = r.id
        LEFT JOIN [dbo].[ve_boms] b ON r.bom_id = b.id
        LEFT JOIN [dbo].[ve_parts] p ON b.part_id = p.id
        WHERE UPPER(q.pdi_no) = UPPER(?) OR UPPER(q.req_no) = UPPER(?)
        ORDER BY q.id DESC
    ", [$code, $code]);
    $pdi = $pStmt ? sqlsrv_fetch_array($pStmt, SQLSRV_FETCH_ASSOC) : null;

    if (!$pdi) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => "PDI record '{$code}' not found. Complete PDI Inspection first."]);
        exit;
    }

    $passed = floatval($pdi['passed_qty'] ?? 0);
    if ($passed <= 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => "{$pdi['pdi_no']} has 0 PDI Passed PCBs."]);
        exit;
    }

    $pkStmt = sqlsrv_query($conn, "SELECT ISNULL(SUM(packed_qty), 0) AS packed FROM [dbo].[ve_packing_lots] WHERE pdi_id = ?", [(int)$pdi['id']]);
    $alreadyPacked = ($pkStmt && $pr = sqlsrv_fetch_array($pkStmt, SQLSRV_FETCH_ASSOC)) ? floatval($pr['packed']) : 0.0;
    $pendingPack = max(0.0, $passed - $alreadyPacked);

    if ($pendingPack <= 0.0001) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => "All {$passed} PDI Passed PCBs for {$pdi['pdi_no']} are already packed."]);
        exit;
    }

    // Eligible active FG BINs (Own/General 'ALL' or Customer-owned)
    $bStmt = sqlsrv_query($conn, "
        SELECT bin_code, bin_name, bin_type, ISNULL(store_type, 'FG Store') AS store_type, customer_code, capacity_pcs, current_qty
        FROM [dbo].[ve_bins]
        WHERE status = 'active'
          AND ISNULL(store_type, 'FG Store') IN ('FG Store', 'Both')
          AND (customer_code = 'ALL' OR customer_code = ?)
        ORDER BY bin_code ASC
    ", [$pdi['customer_code']]);
    $bins = [];
    while ($bStmt && $br = sqlsrv_fetch_array($bStmt, SQLSRV_FETCH_ASSOC)) {
        $bins[] = $br;
    }

    echo json_encode([
        'status' => true,
        'data'   => [
            'pdi'            => $pdi,
            'already_packed' => $alreadyPacked,
            'pending_pack'   => $pendingPack,
            'bins'           => $bins
        ]
    ]);
    exit;
}

// 3. GET: Single Packing Lot Details
if ($action === 'get') {
    $id = intval($_GET['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Packing ID required.']);
        exit;
    }
    $stmt = sqlsrv_query($conn, "
        SELECT pk.*, CONVERT(VARCHAR(10), pk.pack_date, 120) AS pack_date_str,
               c.customer_name, p.part_name, bn.bin_type
        FROM [dbo].[ve_packing_lots] pk
        LEFT JOIN [dbo].[ve_customers] c ON pk.customer_code = c.customer_code
        LEFT JOIN [dbo].[ve_rm_requisitions] r ON pk.req_id = r.id
        LEFT JOIN [dbo].[ve_boms] b ON r.bom_id = b.id
        LEFT JOIN [dbo].[ve_parts] p ON b.part_id = p.id
        LEFT JOIN [dbo].[ve_bins] bn ON pk.bin_code = bn.bin_code
        WHERE pk.id = ?
    ", [$id]);
    $row = $stmt ? sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC) : null;
    if (!$row) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => 'Packing record not found.']);
        exit;
    }
    echo json_encode(['status' => true, 'data' => $row]);
    exit;
}

// 3B. GET: All Packing Lots for a PDI (for grouped View Drawer)
if ($action === 'get_by_pdi') {
    $pdiId = intval($_GET['pdi_id'] ?? 0);
    if ($pdiId <= 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'PDI ID required.']);
        exit;
    }
    $pStmt = sqlsrv_query($conn, "
        SELECT q.*, CONVERT(VARCHAR(10), q.pdi_date, 120) AS pdi_date_str, c.customer_name, p.part_name
        FROM [dbo].[ve_pdi_inspections] q
        LEFT JOIN [dbo].[ve_customers] c ON q.customer_code = c.customer_code
        LEFT JOIN [dbo].[ve_rm_requisitions] r ON q.req_id = r.id
        LEFT JOIN [dbo].[ve_boms] b ON r.bom_id = b.id
        LEFT JOIN [dbo].[ve_parts] p ON b.part_id = p.id
        WHERE q.id = ?
    ", [$pdiId]);
    $pdi = $pStmt ? sqlsrv_fetch_array($pStmt, SQLSRV_FETCH_ASSOC) : null;
    if (!$pdi) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => 'PDI record not found.']);
        exit;
    }

    $lStmt = sqlsrv_query($conn, "
        SELECT pk.*, CONVERT(VARCHAR(10), pk.pack_date, 120) AS pack_date_str, bn.bin_type
        FROM [dbo].[ve_packing_lots] pk
        LEFT JOIN [dbo].[ve_bins] bn ON pk.bin_code = bn.bin_code
        WHERE pk.pdi_id = ?
        ORDER BY pk.id ASC
    ", [$pdiId]);
    $lots = [];
    while ($lStmt && $lr = sqlsrv_fetch_array($lStmt, SQLSRV_FETCH_ASSOC)) {
        $lots[] = $lr;
    }
    echo json_encode(['status' => true, 'data' => ['pdi' => $pdi, 'lots' => $lots]]);
    exit;
}

// 4. POST: Save FG Packing Lot(s) (Single or Multi-BIN Split) + Update BIN Occupancy
if ($action === 'save') {
    $packNo   = trim($_POST['packNo'] ?? '');
    $packDate = trim($_POST['packDate'] ?? date('Y-m-d'));
    $pdiId    = intval($_POST['pdi_id'] ?? 0);
    $remarks  = trim($_POST['remarks'] ?? '');

    $allocRaw = $_POST['allocations'] ?? '';
    $allocations = $allocRaw !== '' ? json_decode($allocRaw, true) : null;
    if (!is_array($allocations) || empty($allocations)) {
        $binCode   = trim($_POST['bin_code'] ?? '');
        $rackCode  = trim($_POST['rack_code'] ?? '');
        $packedQty = floatval($_POST['packed_qty'] ?? 0);
        if ($binCode !== '' && $packedQty > 0) {
            $allocations = [['bin_code' => $binCode, 'rack_code' => $rackCode, 'packed_qty' => $packedQty]];
        } else {
            $allocations = [];
        }
    }

    if ($pdiId <= 0 || empty($allocations)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'PDI and at least one BIN + Qty > 0 are required.']);
        exit;
    }

    $totalRequested = 0.0;
    foreach ($allocations as $al) {
        $b = trim($al['bin_code'] ?? '');
        $q = floatval($al['packed_qty'] ?? 0);
        if ($b === '' || $q <= 0) {
            http_response_code(400);
            echo json_encode(['status' => false, 'message' => 'Every row must have a BIN selected and Qty > 0.']);
            exit;
        }
        $totalRequested += $q;
    }

    sqlsrv_begin_transaction($conn);
    try {
        $pStmt = sqlsrv_query($conn, "SELECT * FROM [dbo].[ve_pdi_inspections] WHERE id = ?", [$pdiId]);
        $pdi = $pStmt ? sqlsrv_fetch_array($pStmt, SQLSRV_FETCH_ASSOC) : null;
        if (!$pdi) throw new Exception('PDI record not found.');

        $pkStmt = sqlsrv_query($conn, "SELECT ISNULL(SUM(packed_qty), 0) AS packed FROM [dbo].[ve_packing_lots] WHERE pdi_id = ?", [$pdiId]);
        $alreadyPacked = ($pkStmt && $pr = sqlsrv_fetch_array($pkStmt, SQLSRV_FETCH_ASSOC)) ? floatval($pr['packed']) : 0.0;
        $pending = max(0.0, floatval($pdi['passed_qty']) - $alreadyPacked);

        if ($totalRequested > $pending + 0.0001) {
            throw new Exception("Over-Packing Error: Total {$totalRequested} exceeds pending {$pending} PCBs for {$pdi['pdi_no']}.");
        }

        // Determine starting PKG sequence
        $nextNum = 1;
        $seqStmt = sqlsrv_query($conn, "SELECT TOP 1 pack_no FROM [dbo].[ve_packing_lots] WHERE pack_no LIKE 'PKG-%' ORDER BY id DESC");
        if ($seqStmt && $sr = sqlsrv_fetch_array($seqStmt, SQLSRV_FETCH_ASSOC)) {
            if (preg_match('/PKG-(\d+)/', $sr['pack_no'], $m)) $nextNum = intval($m[1]) + 1;
        }

        $createdNos = [];
        foreach ($allocations as $idx => $al) {
            $curPackNo = ($idx === 0 && $packNo !== '') ? $packNo : sprintf('PKG-%03d', $nextNum++);
            $dup = sqlsrv_query($conn, "SELECT id FROM [dbo].[ve_packing_lots] WHERE pack_no = ?", [$curPackNo]);
            if ($dup && sqlsrv_has_rows($dup)) {
                $curPackNo = sprintf('PKG-%03d-%d', $nextNum++, $idx + 1);
            }

            $binCode   = trim($al['bin_code']);
            $rackCode  = trim($al['rack_code'] ?? '');
            $packedQty = floatval($al['packed_qty']);

            $ins = sqlsrv_query($conn, "
                INSERT INTO [dbo].[ve_packing_lots] (
                    pack_no, pack_date, pdi_id, pdi_no, req_id, req_no, po_id, po_number,
                    part_number, customer_code, bin_code, rack_code, packed_qty, dispatched_qty,
                    fg_status, remarks, packed_by
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 'in_fg_store', ?, ?)
            ", [
                $curPackNo, $packDate, $pdiId, $pdi['pdi_no'], (int)$pdi['req_id'], $pdi['req_no'],
                $pdi['po_id'], $pdi['po_number'], $pdi['part_number'], $pdi['customer_code'],
                $binCode, $rackCode, $packedQty, $remarks, $currentUser
            ]);
            if ($ins === false) throw new Exception("Failed to save Packing Lot {$curPackNo}.");

            sqlsrv_query($conn, "
                UPDATE [dbo].[ve_bins]
                SET current_status = 'Occupied',
                    current_location = CASE WHEN ? <> '' THEN ? ELSE current_location END,
                    current_part_number = ?,
                    current_qty = ISNULL(current_qty, 0) + ?,
                    updated_at = GETDATE()
                WHERE bin_code = ?
            ", [$rackCode, $rackCode, $pdi['part_number'], $packedQty, $binCode]);

            $createdNos[] = $curPackNo;
        }

        sqlsrv_commit($conn);
        echo json_encode([
            'status'  => true,
            'message' => "Packed {$totalRequested} PCBs across " . count($createdNos) . " BIN(s): " . implode(', ', $createdNos) . "."
        ]);
    } catch (Exception $e) {
        sqlsrv_rollback($conn);
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

http_response_code(400);
echo json_encode(['status' => false, 'message' => 'Invalid action.']);
