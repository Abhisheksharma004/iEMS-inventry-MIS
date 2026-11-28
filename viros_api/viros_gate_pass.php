<?php
/**
 * iEMS - Gate Pass API (RGP & NRGP)
 * File: viros_api/viros_gate_pass.php
 */

if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

header('Content-Type: application/json; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');

require_once __DIR__ . '/../viros_config/viros_db.php';

// Ensure Gate Pass tables exist
sqlsrv_query($conn, "
IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 've_gate_passes')
BEGIN
    CREATE TABLE [dbo].[ve_gate_passes] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [gp_type] VARCHAR(10) NOT NULL,
        [gp_no] VARCHAR(40) NOT NULL,
        [gp_date] DATE NOT NULL,
        [expected_return_date] DATE NULL,
        [party_name] NVARCHAR(150) NOT NULL,
        [party_address] NVARCHAR(300) NULL,
        [party_gstin] VARCHAR(30) NULL,
        [purpose] VARCHAR(100) NULL,
        [vehicle_no] VARCHAR(50) NULL,
        [carrier_name] VARCHAR(120) NULL,
        [gp_status] VARCHAR(30) DEFAULT 'out',
        [remarks] NVARCHAR(500) NULL,
        [created_by] VARCHAR(100) NULL,
        [created_at] DATETIME DEFAULT GETDATE()
    )
END
");

sqlsrv_query($conn, "
IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 've_gate_pass_items')
BEGIN
    CREATE TABLE [dbo].[ve_gate_pass_items] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [gp_id] INT NOT NULL,
        [item_name] NVARCHAR(150) NOT NULL,
        [item_code] VARCHAR(60) NULL,
        [uom] VARCHAR(20) DEFAULT 'NOS',
        [out_qty] DECIMAL(12,4) NOT NULL DEFAULT 0,
        [returned_qty] DECIMAL(12,4) NOT NULL DEFAULT 0,
        [remarks] NVARCHAR(250) NULL
    )
END
");

sqlsrv_query($conn, "
IF COL_LENGTH('dbo.ve_gate_passes', 'customer_code') IS NULL
    ALTER TABLE [dbo].[ve_gate_passes] ADD [customer_code] VARCHAR(50) NULL;
IF COL_LENGTH('dbo.ve_gate_pass_items', 'pack_id') IS NULL
    ALTER TABLE [dbo].[ve_gate_pass_items] ADD [pack_id] INT NULL, [pack_no] VARCHAR(40) NULL, [bin_code] VARCHAR(50) NULL, [send_bin_with_goods] TINYINT NOT NULL DEFAULT 0;
");

$action = $_GET['action'] ?? $_POST['action'] ?? '';
$currentUser = $_SESSION['user_name'] ?? $_SESSION['full_name'] ?? $_SESSION['username'] ?? 'GatePass';

// 1. GET: Next Gate Pass No
if ($action === 'next_code') {
    $type = strtoupper(trim($_GET['type'] ?? 'RGP'));
    if (!in_array($type, ['RGP', 'NRGP'], true)) $type = 'RGP';
    $prefix = $type . '-';
    $stmt = sqlsrv_query($conn, "SELECT TOP 1 gp_no FROM [dbo].[ve_gate_passes] WHERE gp_type = ? AND gp_no LIKE ? ORDER BY id DESC", [$type, $prefix . '%']);
    $nextNum = 1;
    if ($stmt && $r = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
        if (preg_match('/-(\d+)/', $r['gp_no'], $m)) {
            $nextNum = intval($m[1]) + 1;
        }
    }
    echo json_encode(['status' => true, 'next_code' => sprintf('%s%03d', $prefix, $nextNum)]);
    exit;
}

// 2. GET: Gate Pass Detail (View / Return / Print)
if ($action === 'get_detail') {
    $gpId = intval($_GET['id'] ?? 0);
    if ($gpId <= 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Invalid Gate Pass ID.']);
        exit;
    }

    $hStmt = sqlsrv_query($conn, "
        SELECT *,
               CONVERT(VARCHAR(10), gp_date, 120) AS gp_date_str,
               CONVERT(VARCHAR(10), expected_return_date, 120) AS exp_ret_str
        FROM [dbo].[ve_gate_passes]
        WHERE id = ?
    ", [$gpId]);
    $header = $hStmt ? sqlsrv_fetch_array($hStmt, SQLSRV_FETCH_ASSOC) : null;
    if (!$header) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => 'Gate Pass not found.']);
        exit;
    }

    $iStmt = sqlsrv_query($conn, "SELECT * FROM [dbo].[ve_gate_pass_items] WHERE gp_id = ? ORDER BY id ASC", [$gpId]);
    $items = [];
    while ($iStmt && $row = sqlsrv_fetch_array($iStmt, SQLSRV_FETCH_ASSOC)) {
        $items[] = $row;
    }

    echo json_encode(['status' => true, 'header' => $header, 'items' => $items]);
    exit;
}

// 3. POST: Save RGP or NRGP
if ($action === 'save_gp') {
    $gpType   = strtoupper(trim($_POST['gp_type'] ?? 'RGP'));
    if (!in_array($gpType, ['RGP', 'NRGP'], true)) $gpType = 'RGP';

    $gpNo     = strtoupper(trim($_POST['gp_no'] ?? ''));
    $gpDate   = trim($_POST['gp_date'] ?? date('Y-m-d'));
    $expRet   = trim($_POST['expected_return_date'] ?? '');
    $custCode = trim($_POST['customer_code'] ?? '');
    $party    = trim($_POST['party_name'] ?? '');
    $addr     = trim($_POST['party_address'] ?? '');
    $gstin    = strtoupper(trim($_POST['party_gstin'] ?? ''));
    $purpose  = trim($_POST['purpose'] ?? '');
    $vehicle  = strtoupper(trim($_POST['vehicle_no'] ?? ''));
    $carrier  = trim($_POST['carrier_name'] ?? '');
    $remarks  = trim($_POST['remarks'] ?? '');
    $items    = json_decode($_POST['items_json'] ?? '[]', true);

    if ($gpNo === '' || $party === '' || !is_array($items) || count($items) === 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Gate Pass No, Customer / Party, and at least one item are required.']);
        exit;
    }

    $dup = sqlsrv_query($conn, "SELECT id FROM [dbo].[ve_gate_passes] WHERE UPPER(gp_no) = UPPER(?)", [$gpNo]);
    if ($dup && sqlsrv_fetch_array($dup, SQLSRV_FETCH_ASSOC)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => "Gate Pass '{$gpNo}' already exists."]);
        exit;
    }

    $initStatus = ($gpType === 'RGP') ? 'out' : 'closed';
    $expRetParam = ($gpType === 'RGP' && $expRet !== '') ? $expRet : null;
    $custLocationName = $custCode !== '' ? "{$party} ({$custCode})" : $party;

    sqlsrv_begin_transaction($conn);
    try {
        $insH = sqlsrv_query($conn, "
            INSERT INTO [dbo].[ve_gate_passes]
            (gp_type, gp_no, gp_date, expected_return_date, customer_code, party_name, party_address, party_gstin, purpose, vehicle_no, carrier_name, gp_status, remarks, created_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?);
            SELECT SCOPE_IDENTITY() AS id;
        ", [$gpType, $gpNo, $gpDate, $expRetParam, $custCode ?: null, $party, $addr, $gstin, $purpose, $vehicle, $carrier, $initStatus, $remarks, $currentUser]);

        if (!$insH) throw new Exception("Failed to create Gate Pass.");
        sqlsrv_next_result($insH);
        $idRow = sqlsrv_fetch_array($insH, SQLSRV_FETCH_ASSOC);
        $gpId = intval($idRow['id'] ?? 0);
        if ($gpId <= 0) throw new Exception("Could not retrieve Gate Pass ID.");

        $added = 0;
        foreach ($items as $it) {
            $packId  = intval($it['pack_id'] ?? 0);
            $sendBin = !empty($it['send_bin']) ? 1 : 0;
            $qty     = floatval($it['out_qty'] ?? $it['dispatch_qty'] ?? 0);
            if ($qty <= 0) continue;

            if ($packId > 0) {
                $pkStmt = sqlsrv_query($conn, "SELECT * FROM [dbo].[ve_packing_lots] WHERE id = ?", [$packId]);
                $lot = $pkStmt ? sqlsrv_fetch_array($pkStmt, SQLSRV_FETCH_ASSOC) : null;
                if (!$lot) throw new Exception("Packing Lot ID {$packId} not found.");
                $avail = floatval($lot['packed_qty']) - floatval($lot['dispatched_qty']);
                if ($qty > $avail + 0.0001) {
                    throw new Exception("Qty ({$qty}) exceeds available FG Qty ({$avail}) for {$lot['pack_no']}.");
                }
                $newAvail = max(0.0, $avail - $qty);
                $newFgSt  = ($newAvail <= 0.0001) ? 'dispatched' : 'partial_dispatched';

                sqlsrv_query($conn, "
                    INSERT INTO [dbo].[ve_gate_pass_items]
                    (gp_id, pack_id, pack_no, item_name, item_code, bin_code, send_bin_with_goods, uom, out_qty, returned_qty, remarks)
                    VALUES (?, ?, ?, ?, ?, ?, ?, 'PCBs', ?, 0, ?)
                ", [$gpId, $lot['id'], $lot['pack_no'], $lot['part_number'], $lot['pack_no'], $lot['bin_code'], $sendBin, $qty, $lot['po_number'] ?: 'FG Lot']);

                sqlsrv_query($conn, "
                    UPDATE [dbo].[ve_packing_lots]
                    SET dispatched_qty = dispatched_qty + ?, fg_status = ?
                    WHERE id = ?
                ", [$qty, $newFgSt, $lot['id']]);

                if (!empty($lot['bin_code'])) {
                    if ($sendBin === 1) {
                        sqlsrv_query($conn, "
                            UPDATE [dbo].[ve_bins]
                            SET current_status = 'At Customer',
                                current_location = ?,
                                current_part_number = ?,
                                current_qty = ?,
                                updated_at = GETDATE()
                            WHERE bin_code = ?
                        ", [$custLocationName, $lot['part_number'], $qty, $lot['bin_code']]);
                    } elseif ($newAvail <= 0.0001) {
                        sqlsrv_query($conn, "
                            UPDATE [dbo].[ve_bins]
                            SET current_status = 'Available',
                                current_location = 'FG Store',
                                current_part_number = NULL,
                                current_qty = 0,
                                updated_at = GETDATE()
                            WHERE bin_code = ?
                        ", [$lot['bin_code']]);
                    }
                }
                $added++;
                continue;
            }

            $name = trim($it['item_name'] ?? '');
            $code = trim($it['item_code'] ?? '');
            $uom  = strtoupper(trim($it['uom'] ?? 'NOS')) ?: 'NOS';
            $rem  = trim($it['remarks'] ?? '');
            if ($name === '') continue;

            $insI = sqlsrv_query($conn, "
                INSERT INTO [dbo].[ve_gate_pass_items] (gp_id, item_name, item_code, uom, out_qty, returned_qty, remarks)
                VALUES (?, ?, ?, ?, ?, 0, ?)
            ", [$gpId, $name, $code, $uom, $qty, $rem]);
            if (!$insI) throw new Exception("Failed to add item '{$name}'.");
            $added++;
        }
        if ($added === 0) throw new Exception("Please add at least one valid item with quantity > 0.");

        sqlsrv_commit($conn);
        echo json_encode(['status' => true, 'message' => "{$gpType} '{$gpNo}' created successfully!", 'id' => $gpId]);
    } catch (Exception $e) {
        sqlsrv_rollback($conn);
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// 4. POST: Receive RGP Return
if ($action === 'receive_return') {
    $gpId = intval($_POST['gp_id'] ?? 0);
    $retItems = json_decode($_POST['items_json'] ?? '[]', true);
    if ($gpId <= 0 || !is_array($retItems) || count($retItems) === 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Invalid return data.']);
        exit;
    }

    sqlsrv_begin_transaction($conn);
    try {
        foreach ($retItems as $ri) {
            $itemId = intval($ri['item_id'] ?? 0);
            $recQty = floatval($ri['receive_qty'] ?? 0);
            if ($itemId <= 0 || $recQty <= 0) continue;

            $q = sqlsrv_query($conn, "SELECT out_qty, returned_qty, item_name FROM [dbo].[ve_gate_pass_items] WHERE id = ? AND gp_id = ?", [$itemId, $gpId]);
            $row = $q ? sqlsrv_fetch_array($q, SQLSRV_FETCH_ASSOC) : null;
            if (!$row) throw new Exception("Item ID {$itemId} not found.");
            $pend = floatval($row['out_qty']) - floatval($row['returned_qty']);
            if ($recQty > $pend + 0.0001) {
                throw new Exception("Return qty ({$recQty}) exceeds pending qty ({$pend}) for {$row['item_name']}.");
            }
            sqlsrv_query($conn, "UPDATE [dbo].[ve_gate_pass_items] SET returned_qty = returned_qty + ? WHERE id = ?", [$recQty, $itemId]);
        }

        // Recompute overall RGP status
        $sStmt = sqlsrv_query($conn, "
            SELECT ISNULL(SUM(out_qty), 0) AS t_out, ISNULL(SUM(returned_qty), 0) AS t_ret
            FROM [dbo].[ve_gate_pass_items] WHERE gp_id = ?
        ", [$gpId]);
        $sr = $sStmt ? sqlsrv_fetch_array($sStmt, SQLSRV_FETCH_ASSOC) : ['t_out' => 0, 't_ret' => 0];
        $newStatus = (floatval($sr['t_ret']) >= floatval($sr['t_out']) - 0.0001) ? 'returned' : (floatval($sr['t_ret']) > 0 ? 'partial_returned' : 'out');
        sqlsrv_query($conn, "UPDATE [dbo].[ve_gate_passes] SET gp_status = ? WHERE id = ?", [$newStatus, $gpId]);

        sqlsrv_commit($conn);
        echo json_encode(['status' => true, 'message' => "RGP return recorded! Status: " . strtoupper(str_replace('_', ' ', $newStatus))]);
    } catch (Exception $e) {
        sqlsrv_rollback($conn);
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

http_response_code(400);
echo json_encode(['status' => false, 'message' => 'Invalid action.']);
