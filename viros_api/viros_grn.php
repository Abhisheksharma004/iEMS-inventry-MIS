<?php
/**
 * iEMS - GRN (Goods Receipt Note) & Packet Label API
 * File: viros_api/viros_grn.php
 */
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../viros_config/viros_db.php';

sqlsrv_query($conn, "
IF COL_LENGTH('dbo.ve_grns', 'wh_location') IS NULL
    ALTER TABLE [dbo].[ve_grns] ADD [wh_location] VARCHAR(50) NULL DEFAULT 'RM-STORE';
IF COL_LENGTH('dbo.ve_grn_packets', 'bin_location') IS NULL
    ALTER TABLE [dbo].[ve_grn_packets] ADD [bin_location] VARCHAR(50) NULL;
IF COL_LENGTH('dbo.ve_grn_packets', 'msl') IS NULL
    ALTER TABLE [dbo].[ve_grn_packets] ADD [msl] VARCHAR(20) NULL DEFAULT 'N/A';
");

$action      = trim($_GET['action'] ?? $_POST['action'] ?? '');
$currentUser = $_SESSION['viros_user_name'] ?? $_SESSION['username'] ?? 'Admin';

function generateNextGrnNo($conn) {
    $year = date('Y');
    $prefix = "GRN-{$year}-";
    $q = sqlsrv_query($conn, "SELECT grn_no FROM [dbo].[ve_grns] WHERE grn_no LIKE ?", ["{$prefix}%"]);
    $max = 0;
    if ($q) {
        while ($r = sqlsrv_fetch_array($q, SQLSRV_FETCH_ASSOC)) {
            if (preg_match('/^GRN-\d{4}-(\d+)$/i', trim($r['grn_no'] ?? ''), $m)) {
                $n = intval($m[1]);
                if ($n > $max) $max = $n;
            }
        }
    }
    return sprintf('%s%03d', $prefix, $max + 1);
}

// 1. GET: Next GRN No
if ($action === 'next_grn_no') {
    echo json_encode(['status' => true, 'next_grn_no' => generateNextGrnNo($conn)]);
    exit;
}

// 2. GET: Fetch Inward Header + Line Items for GRN Splitting
if ($action === 'get_inward_items') {
    $inwardId = intval($_GET['inward_id'] ?? 0);
    if ($inwardId <= 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Invalid Inward ID.']);
        exit;
    }

    $hStmt = sqlsrv_query($conn, "
        SELECT i.id, i.inward_no, i.customer_code, i.challan_no,
               CONVERT(VARCHAR(10), i.challan_date, 120) AS challan_date,
               CONVERT(VARCHAR(10), i.inward_date, 120) AS inward_date,
               c.customer_name
        FROM [dbo].[ve_inwards] i
        LEFT JOIN [dbo].[ve_customers] c ON i.customer_code = c.customer_code
        WHERE i.id = ?
    ", [$inwardId]);
    $header = $hStmt ? sqlsrv_fetch_array($hStmt, SQLSRV_FETCH_ASSOC) : null;
    if (!$header) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => 'Inward record not found.']);
        exit;
    }

    $iStmt = sqlsrv_query($conn, "
        SELECT ii.id, ii.line_no, ii.item_code, ii.item_name, ii.item_category,
               COALESCE(NULLIF(ii.mpn, ''), cm.mpn, cm.make_model, '') AS mpn,
               ISNULL(cm.cpn, '') AS cpn,
               ii.lot_batch_no, ii.reel_count, ii.challan_qty, ii.received_qty, ii.uom,
               CONVERT(VARCHAR(10), ii.expiry_date, 120) AS expiry_date
        FROM [dbo].[ve_inward_items] ii
        LEFT JOIN [dbo].[ve_consumables] cm ON ii.item_code = cm.consumable_code
        WHERE ii.inward_id = ?
        ORDER BY ii.line_no ASC, ii.id ASC
    ", [$inwardId]);
    $items = [];
    if ($iStmt) {
        while ($ir = sqlsrv_fetch_array($iStmt, SQLSRV_FETCH_ASSOC)) {
            $items[] = $ir;
        }
    }

    echo json_encode(['status' => true, 'header' => $header, 'items' => $items]);
    exit;
}

// 3. GET: Fetch Single GRN + All Packets
if ($action === 'get') {
    $id = intval($_GET['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Invalid GRN ID.']);
        exit;
    }

    $hStmt = sqlsrv_query($conn, "
        SELECT g.*, CONVERT(VARCHAR(10), g.grn_date, 120) AS grn_date_str,
               CONVERT(VARCHAR(19), g.created_at, 120) AS created_at_str,
               COALESCE(NULLIF(g.po_number, ''), i.po_number, '') AS po_number,
               CONVERT(VARCHAR(10), i.challan_date, 120) AS challan_date_str,
               c.customer_name
        FROM [dbo].[ve_grns] g
        LEFT JOIN [dbo].[ve_inwards] i ON g.inward_id = i.id
        LEFT JOIN [dbo].[ve_customers] c ON g.customer_code = c.customer_code
        WHERE g.id = ?
    ", [$id]);
    $grn = $hStmt ? sqlsrv_fetch_array($hStmt, SQLSRV_FETCH_ASSOC) : null;
    if (!$grn) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => 'GRN not found.']);
        exit;
    }

    $pStmt = sqlsrv_query($conn, "
        SELECT id, grn_id, inward_item_id, line_no, packet_no, unique_reel_id,
               item_code, item_name, mpn, cpn, batch_code,
               ISNULL(bin_location, '') AS bin_location,
               ISNULL(msl, '') AS msl,
               CONVERT(VARCHAR(10), mfg_date, 120) AS mfg_date_str,
               CONVERT(VARCHAR(10), expiry_date, 120) AS expiry_date_str,
               packet_qty, uom, qr_payload, printed_count
        FROM [dbo].[ve_grn_packets]
        WHERE grn_id = ?
        ORDER BY line_no ASC, packet_no ASC, id ASC
    ", [$id]);
    $packets = [];
    if ($pStmt) {
        while ($pr = sqlsrv_fetch_array($pStmt, SQLSRV_FETCH_ASSOC)) {
            $packets[] = $pr;
        }
    }
    $grn['packets'] = $packets;

    echo json_encode(['status' => true, 'data' => $grn]);
    exit;
}

// 4. POST: Save GRN & Generate Packet Unique Reel IDs + Store QR Payloads
if ($action === 'save' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $inwardId   = intval($_POST['grnInwardId'] ?? 0);
    $grnDate    = trim($_POST['grnDate'] ?? date('Y-m-d'));
    $whLocation = trim($_POST['grnWhLocation'] ?? 'RM-STORE') ?: 'RM-STORE';
    $remarks    = trim($_POST['grnRemarks'] ?? '');
    $packetsRaw = $_POST['packets'] ?? '[]';
    $packets  = is_array($packetsRaw) ? $packetsRaw : json_decode($packetsRaw, true);
    if (!is_array($packets)) $packets = [];

    if ($inwardId <= 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Please select an Inward / Challan.']);
        exit;
    }
    if (empty($packets)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Please generate at least one Packet/Reel/Box row.']);
        exit;
    }

    $inwStmt = sqlsrv_query($conn, "SELECT id, inward_no, customer_code, po_number, challan_no FROM [dbo].[ve_inwards] WHERE id = ?", [$inwardId]);
    $inw = $inwStmt ? sqlsrv_fetch_array($inwStmt, SQLSRV_FETCH_ASSOC) : null;
    if (!$inw) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => 'Selected Inward not found.']);
        exit;
    }

    $dupGrnStmt = sqlsrv_query($conn, "SELECT TOP 1 grn_no FROM [dbo].[ve_grns] WHERE inward_id = ?", [$inwardId]);
    $dupGrnRow = $dupGrnStmt ? sqlsrv_fetch_array($dupGrnStmt, SQLSRV_FETCH_ASSOC) : null;
    if ($dupGrnRow) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => "GRN ({$dupGrnRow['grn_no']}) already generated for {$inw['inward_no']}."]);
        exit;
    }

    $grnNo = generateNextGrnNo($conn);
    $datePrefix = date('dmy'); // e.g. 131226
    $seqStmt = sqlsrv_query($conn, "SELECT unique_reel_id FROM [dbo].[ve_grn_packets] WHERE unique_reel_id LIKE ?", ["{$datePrefix}%"]);
    $maxSeq = 0;
    if ($seqStmt) {
        while ($sr = sqlsrv_fetch_array($seqStmt, SQLSRV_FETCH_ASSOC)) {
            $tail = substr(trim($sr['unique_reel_id'] ?? ''), strlen($datePrefix));
            if (ctype_digit($tail)) {
                $n = intval($tail);
                if ($n > $maxSeq) $maxSeq = $n;
            }
        }
    }

    $uniqueItems = [];
    $totalQty = 0.0;
    $validPackets = [];
    foreach ($packets as $p) {
        $qty = floatval($p['packet_qty'] ?? 0);
        $itemCode = trim($p['item_code'] ?? '');
        if ($itemCode === '' || $qty <= 0) continue;
        $uniqueItems[$itemCode] = true;
        $totalQty += $qty;
        $validPackets[] = $p;
    }
    if (empty($validPackets)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'All Packet/Reel/Box rows must have valid Item Code and Qty > 0.']);
        exit;
    }

    $custStmt = sqlsrv_query($conn, "SELECT TOP 1 inventory_locked, ISNULL(party_type, 'Customer') AS party_type FROM [dbo].[ve_customers] WHERE customer_code = ?", [$inw['customer_code']]);
    $custRow  = $custStmt ? sqlsrv_fetch_array($custStmt, SQLSRV_FETCH_ASSOC) : null;
    $invLocked = ($custRow && strcasecmp($custRow['party_type'] ?? '', 'Supplier') === 0)
        ? 0
        : ($custRow ? (int)($custRow['inventory_locked'] ?? 1) : 1);

    sqlsrv_begin_transaction($conn);
    try {
        $insGrn = sqlsrv_query(
            $conn,
            "INSERT INTO [dbo].[ve_grns] (grn_no, inward_id, inward_no, customer_code, po_number, challan_no, grn_date, wh_location, total_items, total_packets, total_qty, remarks, created_by)
             OUTPUT INSERTED.id
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [$grnNo, $inwardId, $inw['inward_no'], $inw['customer_code'], $inw['po_number'] ?? null, $inw['challan_no'], $grnDate, $whLocation, count($uniqueItems), count($validPackets), $totalQty, $remarks, $currentUser]
        );
        if ($insGrn === false || !($grnRow = sqlsrv_fetch_array($insGrn, SQLSRV_FETCH_ASSOC))) {
            throw new Exception('Failed to create GRN header.');
        }
        $grnId = (int)$grnRow['id'];

        $pktSql = "
            INSERT INTO [dbo].[ve_grn_packets]
                (grn_id, inward_item_id, line_no, packet_no, unique_reel_id, item_code, item_name, mpn, cpn, batch_code, bin_location, msl, mfg_date, expiry_date, packet_qty, uom, qr_payload)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ";
        $batchSql = "
            INSERT INTO [dbo].[ve_stock_batches]
                (batch_barcode, iqc_id, iqc_no, grn_id, grn_no, customer_code, inventory_locked, item_code, item_name, lot_batch_no, bin_location, initial_qty, available_qty, uom, fifo_date, expiry_date, batch_status, created_by)
            VALUES (?, NULL, NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending_iqc', ?)
        ";
        $ledgerSql = "
            INSERT INTO [dbo].[ve_stock_ledger]
                (txn_ref, txn_type, batch_barcode, customer_code, item_code, item_name, bin_location, qty_in, qty_out, balance_qty, uom, remarks, created_by)
            VALUES (?, 'GRN_IN', ?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?)
        ";

        foreach ($validPackets as $idx => $p) {
            $maxSeq++;
            $reelId    = $datePrefix . sprintf('%04d', $maxSeq);
            $itemCode  = trim($p['item_code']);
            $itemName  = trim($p['item_name'] ?? $itemCode);
            $mpn       = trim($p['mpn'] ?? '');
            $cpn       = trim($p['cpn'] ?? '');
            $batchCode = trim($p['batch_code'] ?? '');
            $binLoc    = trim($p['bin_location'] ?? '');
            $stockBin  = $binLoc !== '' ? $binLoc : 'RM-BIN';
            $msl       = trim($p['msl'] ?? '');
            $mfgDate   = trim($p['mfg_date'] ?? '') !== '' ? trim($p['mfg_date']) : null;
            $expDate   = trim($p['expiry_date'] ?? '') !== '' ? trim($p['expiry_date']) : null;
            $qty       = floatval($p['packet_qty']);
            $uom       = trim($p['uom'] ?? 'Nos') ?: 'Nos';
            $inwItemId = !empty($p['inward_item_id']) ? intval($p['inward_item_id']) : null;
            $lineNo    = intval($p['line_no'] ?? 1);
            $pktNo     = intval($p['packet_no'] ?? ($idx + 1));

            // Store QR Code format from Barcoding & Labelling - Logic.docx:
            // <UNIQUE REEL ID> <INTERNAL PART NUMBER/ITEM CODE> <BATCH CODE> <MANUFACTURING DATE> <EXPIRY DATE> <QUANTITY>
            $qrPayload = implode(' ', [
                $reelId,
                $cpn !== '' ? $cpn : $itemCode,
                $batchCode !== '' ? $batchCode : '-',
                $mfgDate !== null ? $mfgDate : '-',
                $expDate !== null ? $expDate : '-',
                number_format($qty, 2, '.', '')
            ]);

            $pStmt = sqlsrv_query($conn, $pktSql, [
                $grnId, $inwItemId, $lineNo, $pktNo, $reelId,
                $itemCode, $itemName, $mpn, $cpn, $batchCode, $binLoc, $msl,
                $mfgDate, $expDate, $qty, $uom, $qrPayload
            ]);
            if ($pStmt === false) {
                throw new Exception("Failed to save Packet/Reel/Box #{$pktNo} for {$itemCode}.");
            }

            $bStmt = sqlsrv_query($conn, $batchSql, [
                $reelId, $grnId, $grnNo, $inw['customer_code'], $invLocked,
                $itemCode, $itemName, $batchCode, $stockBin, $qty, $qty,
                $uom, $grnDate, $expDate, $currentUser
            ]);
            if ($bStmt === false) {
                throw new Exception("Failed to sync stock batch #{$pktNo} for {$itemCode}.");
            }

            sqlsrv_query($conn, $ledgerSql, [
                $grnNo, $reelId, $inw['customer_code'], $itemCode, $itemName,
                $stockBin, $qty, $qty, $uom, "Direct GRN Stock In ({$whLocation})", $currentUser
            ]);
        }

        sqlsrv_commit($conn);
        echo json_encode([
            'status'  => true,
            'grn_id'  => $grnId,
            'grn_no'  => $grnNo,
            'packets' => count($validPackets),
            'message' => "GRN {$grnNo} generated with " . count($validPackets) . " Packet/Reel/Box labels!"
        ]);
    } catch (Exception $e) {
        sqlsrv_rollback($conn);
        http_response_code(500);
        echo json_encode(['status' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// 5. POST: Mark GRN Packets Printed
if ($action === 'mark_printed' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = intval($_POST['id'] ?? 0);
    if ($id > 0) {
        sqlsrv_query($conn, "UPDATE [dbo].[ve_grn_packets] SET printed_count = printed_count + 1 WHERE grn_id = ?", [$id]);
    }
    echo json_encode(['status' => true]);
    exit;
}

// 6. POST: Delete GRN
if ($action === 'delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = intval($_POST['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Invalid GRN ID.']);
        exit;
    }
    $gRowStmt = sqlsrv_query($conn, "SELECT grn_no FROM [dbo].[ve_grns] WHERE id = ?", [$id]);
    $gRow = $gRowStmt ? sqlsrv_fetch_array($gRowStmt, SQLSRV_FETCH_ASSOC) : null;
    if ($gRow) {
        sqlsrv_query($conn, "DELETE FROM [dbo].[ve_stock_ledger] WHERE txn_ref = ? AND txn_type = 'GRN_IN'", [$gRow['grn_no']]);
    }
    sqlsrv_query($conn, "DELETE FROM [dbo].[ve_stock_batches] WHERE grn_id = ?", [$id]);
    $del = sqlsrv_query($conn, "DELETE FROM [dbo].[ve_grns] WHERE id = ?", [$id]);
    if ($del === false) {
        http_response_code(500);
        echo json_encode(['status' => false, 'message' => 'Failed to delete GRN.']);
        exit;
    }
    echo json_encode(['status' => true, 'message' => 'GRN deleted successfully.']);
    exit;
}

echo json_encode(['status' => false, 'message' => 'Invalid API action.']);
