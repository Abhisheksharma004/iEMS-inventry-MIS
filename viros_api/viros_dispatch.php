<?php
/**
 * iEMS - Dispatch & Delivery Challan (DC) API
 * File: viros_api/viros_dispatch.php
 */

if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

header('Content-Type: application/json; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');

require_once __DIR__ . '/../viros_config/viros_db.php';

// Ensure Dispatch tables exist
sqlsrv_query($conn, "
IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 've_delivery_challans')
BEGIN
    CREATE TABLE [dbo].[ve_delivery_challans] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [dc_no] VARCHAR(40) NOT NULL,
        [dc_date] DATE NOT NULL,
        [customer_code] VARCHAR(50) NOT NULL,
        [vehicle_no] VARCHAR(50) NULL,
        [transporter_name] VARCHAR(120) NULL,
        [eway_bill_no] VARCHAR(60) NULL,
        [lr_no] VARCHAR(60) NULL,
        [total_qty] DECIMAL(12,4) NOT NULL DEFAULT 0,
        [total_bins] INT NOT NULL DEFAULT 0,
        [dispatch_status] VARCHAR(30) DEFAULT 'dispatched',
        [remarks] NVARCHAR(500) NULL,
        [dispatched_by] VARCHAR(100) NULL,
        [created_at] DATETIME DEFAULT GETDATE()
    )
END
");

sqlsrv_query($conn, "
IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 've_dc_items')
BEGIN
    CREATE TABLE [dbo].[ve_dc_items] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [dc_id] INT NOT NULL,
        [pack_id] INT NOT NULL,
        [pack_no] VARCHAR(40) NOT NULL,
        [pdi_no] VARCHAR(40) NULL,
        [req_no] VARCHAR(40) NULL,
        [po_number] VARCHAR(50) NULL,
        [part_number] VARCHAR(100) NOT NULL,
        [bin_code] VARCHAR(50) NULL,
        [send_bin_with_goods] TINYINT NOT NULL DEFAULT 1,
        [dispatch_qty] DECIMAL(12,4) NOT NULL DEFAULT 0
    )
END
");

sqlsrv_query($conn, "
IF COL_LENGTH('dbo.ve_delivery_challans', 'invoice_no') IS NULL
    ALTER TABLE [dbo].[ve_delivery_challans] ADD [invoice_no] VARCHAR(60) NULL;
");

$action = $_GET['action'] ?? $_POST['action'] ?? '';
$currentUser = $_SESSION['user_name'] ?? $_SESSION['full_name'] ?? $_SESSION['username'] ?? 'Dispatch';

// 1. GET: Next DC Number
if ($action === 'next_dc_code') {
    $stmt = sqlsrv_query($conn, "SELECT TOP 1 dc_no FROM [dbo].[ve_delivery_challans] WHERE dc_no LIKE 'DC-%' ORDER BY id DESC");
    $nextNum = 1;
    if ($stmt && $r = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
        if (preg_match('/DC-(\d+)/', $r['dc_no'], $m)) {
            $nextNum = intval($m[1]) + 1;
        }
    }
    echo json_encode(['status' => true, 'next_code' => sprintf('DC-%03d', $nextNum)]);
    exit;
}

// 2. GET: Available FG Lots for a Customer (from FG Store)
if ($action === 'get_fg_lots') {
    $cust = trim($_GET['customer_code'] ?? '');
    $sql = "
        SELECT pk.id, pk.pack_no, CONVERT(VARCHAR(10), pk.pack_date, 120) AS pack_date_str,
               pk.pdi_no, pk.req_no, pk.po_number, pk.part_number, pk.customer_code,
               pk.bin_code, pk.rack_code, pk.packed_qty, pk.dispatched_qty,
               (pk.packed_qty - pk.dispatched_qty) AS avail_qty,
               bn.bin_type, p.part_name
        FROM [dbo].[ve_packing_lots] pk
        LEFT JOIN [dbo].[ve_bins] bn ON pk.bin_code = bn.bin_code
        LEFT JOIN [dbo].[ve_parts] p ON pk.part_number = p.part_number
        WHERE pk.fg_status IN ('in_fg_store', 'partial_dispatched')
          AND (pk.packed_qty - pk.dispatched_qty) > 0
    ";
    $params = [];
    if ($cust !== '') {
        $sql .= " AND pk.customer_code = ?";
        $params[] = $cust;
    }
    $sql .= " ORDER BY pk.id ASC";

    $stmt = sqlsrv_query($conn, $sql, $params);
    $lots = [];
    while ($stmt && $row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
        $lots[] = $row;
    }
    echo json_encode(['status' => true, 'data' => $lots]);
    exit;
}

// 3. GET: DC Detail (for View & A4 Print)
if ($action === 'get_dc_detail') {
    $dcId = intval($_GET['dc_id'] ?? 0);
    if ($dcId <= 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Invalid DC ID.']);
        exit;
    }

    $hStmt = sqlsrv_query($conn, "
        SELECT dc.*, CONVERT(VARCHAR(10), dc.dc_date, 120) AS dc_date_str,
               c.customer_name, c.contact_person, c.phone, c.email, c.gstin,
               c.address_line1, c.city, c.state, c.pincode, c.country
        FROM [dbo].[ve_delivery_challans] dc
        LEFT JOIN [dbo].[ve_customers] c ON dc.customer_code = c.customer_code
        WHERE dc.id = ?
    ", [$dcId]);
    $header = $hStmt ? sqlsrv_fetch_array($hStmt, SQLSRV_FETCH_ASSOC) : null;
    if (!$header) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => 'Delivery Challan not found.']);
        exit;
    }

    $iStmt = sqlsrv_query($conn, "
        SELECT di.*, bn.bin_type, p.part_name
        FROM [dbo].[ve_dc_items] di
        LEFT JOIN [dbo].[ve_bins] bn ON di.bin_code = bn.bin_code
        LEFT JOIN [dbo].[ve_parts] p ON di.part_number = p.part_number
        WHERE di.dc_id = ?
        ORDER BY di.id ASC
    ", [$dcId]);
    $items = [];
    while ($iStmt && $row = sqlsrv_fetch_array($iStmt, SQLSRV_FETCH_ASSOC)) {
        $items[] = $row;
    }

    echo json_encode(['status' => true, 'header' => $header, 'items' => $items]);
    exit;
}

// 4. POST: Create / Save Delivery Challan
if ($action === 'save_dc') {
    $dcNo       = strtoupper(trim($_POST['dc_no'] ?? ''));
    $dcDate     = trim($_POST['dc_date'] ?? date('Y-m-d'));
    $invoiceNo  = strtoupper(trim($_POST['invoice_no'] ?? ''));
    $custCode   = trim($_POST['customer_code'] ?? '');
    $vehicleNo  = strtoupper(trim($_POST['vehicle_no'] ?? ''));
    $transp     = trim($_POST['transporter_name'] ?? '');
    $ewayBill   = strtoupper(trim($_POST['eway_bill_no'] ?? ''));
    $lrNo       = strtoupper(trim($_POST['lr_no'] ?? ''));
    $remarks    = trim($_POST['remarks'] ?? '');
    $itemsJson  = $_POST['items_json'] ?? '[]';

    $items = json_decode($itemsJson, true);
    if ($dcNo === '' || $custCode === '' || !is_array($items) || count($items) === 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'DC No, Customer, and at least one FG Lot are required.']);
        exit;
    }

    // Check duplicate DC No
    $dupStmt = sqlsrv_query($conn, "SELECT id FROM [dbo].[ve_delivery_challans] WHERE UPPER(dc_no) = UPPER(?)", [$dcNo]);
    if ($dupStmt && sqlsrv_fetch_array($dupStmt, SQLSRV_FETCH_ASSOC)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => "DC No '{$dcNo}' already exists."]);
        exit;
    }

    // Fetch customer name for BIN location tracking
    $cStmt = sqlsrv_query($conn, "SELECT customer_name FROM [dbo].[ve_customers] WHERE customer_code = ?", [$custCode]);
    $cRow = $cStmt ? sqlsrv_fetch_array($cStmt, SQLSRV_FETCH_ASSOC) : null;
    $custLocationName = $cRow ? ($cRow['customer_name'] . " ({$custCode})") : $custCode;

    sqlsrv_begin_transaction($conn);
    try {
        $totalQty  = 0.0;
        $sentBins  = [];
        $validRows = [];

        foreach ($items as $it) {
            $packId  = intval($it['pack_id'] ?? 0);
            $dispQty = floatval($it['dispatch_qty'] ?? 0);
            $sendBin = !empty($it['send_bin']) ? 1 : 0;
            if ($packId <= 0 || $dispQty <= 0) continue;

            $pkStmt = sqlsrv_query($conn, "SELECT * FROM [dbo].[ve_packing_lots] WHERE id = ?", [$packId]);
            $lot = $pkStmt ? sqlsrv_fetch_array($pkStmt, SQLSRV_FETCH_ASSOC) : null;
            if (!$lot) {
                throw new Exception("Packing Lot ID {$packId} not found.");
            }
            $avail = floatval($lot['packed_qty']) - floatval($lot['dispatched_qty']);
            if ($dispQty > $avail + 0.0001) {
                throw new Exception("Dispatch Qty ({$dispQty}) exceeds available FG Qty ({$avail}) for {$lot['pack_no']}.");
            }

            $totalQty += $dispQty;
            if ($sendBin === 1 && !empty($lot['bin_code'])) {
                $sentBins[$lot['bin_code']] = true;
            }
            $validRows[] = [
                'lot'      => $lot,
                'disp_qty' => $dispQty,
                'send_bin' => $sendBin,
                'new_avail'=> max(0.0, $avail - $dispQty)
            ];
        }

        if (count($validRows) === 0) {
            throw new Exception("No valid FG quantities selected for dispatch.");
        }

        $insDc = sqlsrv_query($conn, "
            INSERT INTO [dbo].[ve_delivery_challans]
            (dc_no, dc_date, invoice_no, customer_code, vehicle_no, transporter_name, eway_bill_no, lr_no, total_qty, total_bins, dispatch_status, remarks, dispatched_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'dispatched', ?, ?);
            SELECT SCOPE_IDENTITY() AS id;
        ", [$dcNo, $dcDate, $invoiceNo ?: null, $custCode, $vehicleNo, $transp, $ewayBill, $lrNo, $totalQty, count($sentBins), $remarks, $currentUser]);

        if (!$insDc) {
            throw new Exception("Failed to save Delivery Challan header.");
        }
        sqlsrv_next_result($insDc);
        $idRow = sqlsrv_fetch_array($insDc, SQLSRV_FETCH_ASSOC);
        $dcId  = intval($idRow['id'] ?? 0);
        if ($dcId <= 0) {
            throw new Exception("Could not retrieve generated DC ID.");
        }

        foreach ($validRows as $vr) {
            $lot      = $vr['lot'];
            $dispQty  = $vr['disp_qty'];
            $sendBin  = $vr['send_bin'];
            $newAvail = $vr['new_avail'];
            $newFgSt  = ($newAvail <= 0.0001) ? 'dispatched' : 'partial_dispatched';

            $insItem = sqlsrv_query($conn, "
                INSERT INTO [dbo].[ve_dc_items]
                (dc_id, pack_id, pack_no, pdi_no, req_no, po_number, part_number, bin_code, send_bin_with_goods, dispatch_qty)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ", [
                $dcId, $lot['id'], $lot['pack_no'], $lot['pdi_no'], $lot['req_no'],
                $lot['po_number'], $lot['part_number'], $lot['bin_code'], $sendBin, $dispQty
            ]);
            if (!$insItem) {
                throw new Exception("Failed to insert DC line item for {$lot['pack_no']}.");
            }

            $updLot = sqlsrv_query($conn, "
                UPDATE [dbo].[ve_packing_lots]
                SET dispatched_qty = dispatched_qty + ?, fg_status = ?
                WHERE id = ?
            ", [$dispQty, $newFgSt, $lot['id']]);
            if (!$updLot) {
                throw new Exception("Failed to update Packing Lot {$lot['pack_no']}.");
            }

            // Update BIN status in ve_bins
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
                    ", [$custLocationName, $lot['part_number'], $dispQty, $lot['bin_code']]);
                } elseif ($newAvail <= 0.0001) {
                    // Goods unpacked from BIN in FG store before dispatch -> BIN becomes Available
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
        }

        sqlsrv_commit($conn);
        echo json_encode([
            'status'  => true,
            'message' => "Delivery Challan {$dcNo} created! Dispatched " . rtrim(rtrim(number_format($totalQty, 4, '.', ''), '0'), '.') . " PCBs.",
            'dc_id'   => $dcId,
            'dc_no'   => $dcNo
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
