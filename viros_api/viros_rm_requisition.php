<?php
/**
 * iEMS - RM Requisition & FIFO Material Issue API
 * File: viros_api/viros_rm_requisition.php
 */

if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

header('Content-Type: application/json; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');

require_once __DIR__ . '/../viros_config/viros_db.php';

sqlsrv_query($conn, "
IF COL_LENGTH('dbo.ve_bom_items', 'item_kind') IS NULL
    ALTER TABLE [dbo].[ve_bom_items] ADD [item_kind] VARCHAR(20) NOT NULL DEFAULT 'bom';
IF COL_LENGTH('dbo.ve_rm_requisition_items', 'item_kind') IS NULL
    ALTER TABLE [dbo].[ve_rm_requisition_items] ADD [item_kind] VARCHAR(20) NOT NULL DEFAULT 'bom';
");

$action = $_GET['action'] ?? $_POST['action'] ?? '';
$currentUser = $_SESSION['user_name'] ?? $_SESSION['full_name'] ?? $_SESSION['username'] ?? 'Store';

// 1. GET: Next Requisition No
if ($action === 'next_code') {
    $sql = "SELECT TOP 1 req_no FROM [dbo].[ve_rm_requisitions] WHERE req_no LIKE 'REQ-%' ORDER BY id DESC";
    $stmt = sqlsrv_query($conn, $sql);
    $nextNum = 1;
    if ($stmt && $row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
        if (preg_match('/REQ-(\d+)/', $row['req_no'], $m)) {
            $nextNum = intval($m[1]) + 1;
        }
    }
    echo json_encode(['status' => true, 'next_code' => sprintf('REQ-%03d', $nextNum)]);
    exit;
}

// Helper: Fetch available store stock & in-production qty for an item
function getItemStockAndProd($conn, $itemCode, $customerCode) {
    $avStmt = sqlsrv_query($conn, "
        SELECT ISNULL(SUM(available_qty), 0) AS avail
        FROM [dbo].[ve_stock_batches]
        WHERE item_code = ? AND available_qty > 0 AND batch_status = 'in_stock'
          AND ISNULL(bin_location, '') <> '' AND UPPER(bin_location) <> 'UNASSIGNED'
          AND (inventory_locked = 0 OR customer_code = ?)
    ", [$itemCode, $customerCode]);
    $avail = ($avStmt && $ar = sqlsrv_fetch_array($avStmt, SQLSRV_FETCH_ASSOC)) ? floatval($ar['avail']) : 0;

    $prStmt = sqlsrv_query($conn, "
        SELECT ISNULL(SUM(ri.issued_qty), 0) AS in_prod
        FROM [dbo].[ve_rm_requisition_items] ri
        INNER JOIN [dbo].[ve_rm_requisitions] r2 ON ri.req_id = r2.id
        WHERE r2.customer_code = ? AND ri.item_code = ? AND ri.issued_qty > 0
          AND r2.req_status IN ('issued', 'partial_issued')
    ", [$customerCode, $itemCode]);
    $inProd = ($prStmt && $prRow = sqlsrv_fetch_array($prStmt, SQLSRV_FETCH_ASSOC)) ? floatval($prRow['in_prod']) : 0;

    return [$avail, $inProd];
}

// Helper: Compute BOM Requisition Items (Full BOM or ECN Delta Extra Material Only)
function computeBomRequisitionItems($conn, $bom, $pcbQty, $mode = 'full') {
    $bomId = (int)$bom['id'];
    $items = [];
    $mrnHints = [];
    $prevBom = null;

    $iStmt = sqlsrv_query($conn, "SELECT item_code, item_name, qty_per_pcb, uom, ISNULL(item_kind, 'bom') AS item_kind, alt_item_1, alt_item_2, alt_item_3, alt_item_4, alt_item_5, alt_item_6, alt_item_7, alt_mpn_1, alt_mpn_2, alt_mpn_3, alt_mpn_4, alt_mpn_5, alt_mpn_6, alt_mpn_7 FROM [dbo].[ve_bom_items] WHERE bom_id = ? ORDER BY line_no ASC, id ASC", [$bomId]);
    $curItems = [];
    while ($iStmt && $r = sqlsrv_fetch_array($iStmt, SQLSRV_FETCH_ASSOC)) {
        $curItems[] = $r;
    }

    if ($mode === 'ecn_delta') {
        $prevStmt = sqlsrv_query(
            $conn,
            "SELECT TOP 1 id, bom_code, ecn_version FROM [dbo].[ve_boms] WHERE part_id = ? AND customer_code = ? AND id < ? ORDER BY id DESC",
            [$bom['part_id'], $bom['customer_code'], $bomId]
        );
        $prevBom = $prevStmt ? sqlsrv_fetch_array($prevStmt, SQLSRV_FETCH_ASSOC) : null;
        if (!$prevBom) {
            return ['error' => 'No previous BOM revision found for ECN Delta. Use Full BOM Kitting mode.'];
        }

        $pStmt = sqlsrv_query($conn, "SELECT item_code, item_name, qty_per_pcb, uom, ISNULL(item_kind, 'bom') AS item_kind FROM [dbo].[ve_bom_items] WHERE bom_id = ?", [(int)$prevBom['id']]);
        $prevMap = [];
        while ($pStmt && $pr = sqlsrv_fetch_array($pStmt, SQLSRV_FETCH_ASSOC)) {
            $prevMap[$pr['item_code']] = $pr;
        }

        $curCodes = [];
        foreach ($curItems as $r) {
            $curCodes[$r['item_code']] = true;
            $newPer = floatval($r['qty_per_pcb']);
            $oldPer = isset($prevMap[$r['item_code']]) ? floatval($prevMap[$r['item_code']]['qty_per_pcb']) : 0.0;
            $deltaPer = $newPer - $oldPer;

            if ($deltaPer > 0.00001) {
                $r['qty_per_pcb'] = $deltaPer;
                $r['delta_tag'] = ($oldPer <= 0.00001) ? 'NEW' : 'EXTRA';
                $items[] = $r;
            } elseif ($deltaPer < -0.00001) {
                $mrnHints[] = [
                    'item_code'  => $r['item_code'],
                    'item_name'  => $r['item_name'],
                    'return_qty' => round(abs($deltaPer) * $pcbQty, 4),
                    'uom'        => $r['uom']
                ];
            }
        }
        foreach ($prevMap as $code => $pr) {
            if (!isset($curCodes[$code])) {
                $mrnHints[] = [
                    'item_code'  => $code,
                    'item_name'  => $pr['item_name'],
                    'return_qty' => round(floatval($pr['qty_per_pcb']) * $pcbQty, 4),
                    'uom'        => $pr['uom']
                ];
            }
        }
    } else {
        foreach ($curItems as $r) {
            $r['delta_tag'] = '';
            $items[] = $r;
        }
    }

    $itemNameMap = [];
    $cnStmt = sqlsrv_query($conn, "SELECT consumable_code, consumable_name, uom FROM [dbo].[ve_consumables]");
    if ($cnStmt) {
        while ($cn = sqlsrv_fetch_array($cnStmt, SQLSRV_FETCH_ASSOC)) {
            $itemNameMap[strtolower(trim($cn['consumable_code'] ?? ''))] = $cn;
        }
    }

    $result = [];
    foreach ($items as $r) {
        $reqQ = floatval($r['qty_per_pcb']) * $pcbQty;
        [$avail, $inProd] = getItemStockAndProd($conn, $r['item_code'], $bom['customer_code']);

        $alternates = [];
        for ($a = 1; $a <= 7; $a++) {
            $altCode = trim($r["alt_item_{$a}"] ?? '');
            if ($altCode === '') continue;
            $altInfo = $itemNameMap[strtolower($altCode)] ?? null;
            $altName = $altInfo ? trim($altInfo['consumable_name']) : $altCode;
            $altUom  = ($altInfo && !empty($altInfo['uom'])) ? $altInfo['uom'] : $r['uom'];
            [$altAvail, $altInProd] = getItemStockAndProd($conn, $altCode, $bom['customer_code']);
            $alternates[] = [
                'slot'        => $a,
                'item_code'   => $altCode,
                'item_name'   => $altName,
                'mpn'         => trim($r["alt_mpn_{$a}"] ?? ''),
                'uom'         => $altUom,
                'avail_qty'   => $altAvail,
                'in_prod_qty' => $altInProd
            ];
        }

        $result[] = [
            'item_code'    => $r['item_code'],
            'item_name'    => $r['item_name'],
            'item_kind'    => $r['item_kind'] ?? 'bom',
            'qty_per_pcb'  => floatval($r['qty_per_pcb']),
            'required_qty' => $reqQ,
            'avail_qty'    => $avail,
            'in_prod_qty'  => $inProd,
            'uom'          => $r['uom'],
            'delta_tag'    => $r['delta_tag'] ?? '',
            'alternates'   => $alternates
        ];
    }

    return ['items' => $result, 'prev_bom' => $prevBom, 'mrn_hints' => $mrnHints];
}

// 2. GET: BOM Preview (for PO Item or BOM ID)
if ($action === 'bom_preview') {
    $bomId = intval($_GET['bom_id'] ?? 0);
    $qty   = max(1, floatval($_GET['pcb_qty'] ?? 1));
    $mode  = ($_GET['mode'] ?? 'full') === 'ecn_delta' ? 'ecn_delta' : 'full';
    if ($bomId <= 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'BOM ID is required.']);
        exit;
    }

    $bStmt = sqlsrv_query($conn, "SELECT b.*, c.customer_name FROM [dbo].[ve_boms] b LEFT JOIN [dbo].[ve_customers] c ON b.customer_code = c.customer_code WHERE b.id = ?", [$bomId]);
    $bom = $bStmt ? sqlsrv_fetch_array($bStmt, SQLSRV_FETCH_ASSOC) : null;
    if (!$bom) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => 'BOM not found.']);
        exit;
    }

    $calc = computeBomRequisitionItems($conn, $bom, $qty, $mode);
    if (!empty($calc['error'])) {
        echo json_encode(['status' => false, 'message' => $calc['error']]);
        exit;
    }

    echo json_encode([
        'status' => true,
        'data' => [
            'bom'       => $bom,
            'items'     => $calc['items'],
            'prev_bom'  => $calc['prev_bom'],
            'mrn_hints' => $calc['mrn_hints']
        ]
    ]);
    exit;
}

// 3. GET: Single Requisition + Suggested FIFO Batches (by id or req_no)
if ($action === 'get') {
    $id = intval($_GET['id'] ?? 0);
    $reqNoParam = trim($_GET['req_no'] ?? '');
    if ($id <= 0 && $reqNoParam === '') {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Requisition ID or Req No required.']);
        exit;
    }

    $whereField = ($id > 0) ? 'r.id = ?' : 'UPPER(r.req_no) = UPPER(?)';
    $whereVal   = ($id > 0) ? $id : $reqNoParam;

    $rStmt = sqlsrv_query($conn, "
        SELECT r.*, CONVERT(VARCHAR(10), r.req_date, 120) AS req_date_str, c.customer_name,
               b.part_id, b.status AS bom_status, b.ecn_version, p.part_name,
               nb.bom_code AS newer_bom_code, nb.ecn_version AS newer_ecn_version
        FROM [dbo].[ve_rm_requisitions] r
        LEFT JOIN [dbo].[ve_customers] c ON r.customer_code = c.customer_code
        LEFT JOIN [dbo].[ve_boms] b ON r.bom_id = b.id
        LEFT JOIN [dbo].[ve_parts] p ON b.part_id = p.id
        OUTER APPLY (
            SELECT TOP 1 b2.bom_code, b2.ecn_version
            FROM [dbo].[ve_boms] b2
            WHERE b.status = 'inactive' AND b2.part_id = b.part_id AND b2.customer_code = b.customer_code
              AND b2.status = 'active' AND b2.qc_status = 'approved' AND b2.id > b.id
            ORDER BY b2.id DESC
        ) nb
        WHERE {$whereField}
    ", [$whereVal]);
    $req = $rStmt ? sqlsrv_fetch_array($rStmt, SQLSRV_FETCH_ASSOC) : null;
    if (!$req) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => 'Requisition not found.']);
        exit;
    }
    $id = (int)$req['id'];

    // Fetch actual issued batches from Stock Ledger for multi-batch traceability
    $lStmt = sqlsrv_query($conn, "
        SELECT item_code, batch_barcode, bin_location, qty_out, uom
        FROM [dbo].[ve_stock_ledger]
        WHERE txn_ref = ? AND txn_type = 'RM_ISSUE'
        ORDER BY id ASC
    ", [$req['req_no']]);
    $issuedByItem = [];
    while ($lStmt && $lr = sqlsrv_fetch_array($lStmt, SQLSRV_FETCH_ASSOC)) {
        $ic = $lr['item_code'];
        if (!isset($issuedByItem[$ic])) $issuedByItem[$ic] = [];
        $issuedByItem[$ic][] = [
            'batch_barcode' => $lr['batch_barcode'],
            'bin_location'  => $lr['bin_location'],
            'qty_out'       => floatval($lr['qty_out']),
            'uom'           => $lr['uom']
        ];
    }

    $iStmt = sqlsrv_query($conn, "SELECT * FROM [dbo].[ve_rm_requisition_items] WHERE req_id = ? ORDER BY id ASC", [$id]);
    $items = [];
    while ($iStmt && $ir = sqlsrv_fetch_array($iStmt, SQLSRV_FETCH_ASSOC)) {
        // Suggest oldest FIFO batch in store for this item & customer (placed in a rack)
        $fStmt = sqlsrv_query($conn, "
            SELECT TOP 1 batch_barcode, bin_location, available_qty
            FROM [dbo].[ve_stock_batches]
            WHERE item_code = ? AND available_qty > 0 AND batch_status = 'in_stock'
              AND ISNULL(bin_location, '') <> '' AND UPPER(bin_location) <> 'UNASSIGNED'
              AND (inventory_locked = 0 OR customer_code = ?)
            ORDER BY fifo_date ASC, id ASC
        ", [$ir['item_code'], $req['customer_code']]);
        $fifo = $fStmt ? sqlsrv_fetch_array($fStmt, SQLSRV_FETCH_ASSOC) : null;
        $ir['fifo_batch'] = $fifo ? $fifo['batch_barcode'] : '';
        $ir['fifo_bin']   = $fifo ? $fifo['bin_location'] : '';
        $ir['fifo_avail'] = $fifo ? floatval($fifo['available_qty']) : 0;
        $ir['issued_batches'] = $issuedByItem[$ir['item_code']] ?? [];
        $items[] = $ir;
    }
    $req['items'] = $items;

    // Fetch Part Process Routing for Production Floor Job Card
    $processes = [];
    $partId = intval($req['part_id'] ?? 0);
    if ($partId > 0) {
        $pStmt = sqlsrv_query($conn, "
            SELECT sequence_order, stage, process_code, process_name, is_mandatory, requires_scan
            FROM [dbo].[ve_part_processes]
            WHERE part_id = ?
            ORDER BY sequence_order ASC, id ASC
        ", [$partId]);
        while ($pStmt && $pr = sqlsrv_fetch_array($pStmt, SQLSRV_FETCH_ASSOC)) {
            $processes[] = $pr;
        }
    }
    $req['processes'] = $processes;

    echo json_encode(['status' => true, 'data' => $req]);
    exit;
}

// 4. POST: Create RM Requisition
if ($action === 'save') {
    $reqNo       = trim($_POST['reqNo'] ?? '');
    $reqDate     = trim($_POST['reqDate'] ?? date('Y-m-d'));
    $poItemId    = intval($_POST['poItemId'] ?? 0);
    $bomId       = intval($_POST['bomId'] ?? 0);
    $pcbQty      = floatval($_POST['targetPcbQty'] ?? 0);
    $targetFloor = trim($_POST['targetFloor'] ?? 'SMT Floor 1');
    $reqMode     = ($_POST['reqMode'] ?? 'full') === 'ecn_delta' ? 'ecn_delta' : 'full';
    $remarks     = trim($_POST['remarks'] ?? '');

    if ($pcbQty <= 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Target PCB Qty must be greater than 0.']);
        exit;
    }

    $poId = null;
    $poNumber = null;
    if ($poItemId > 0) {
        $pStmt = sqlsrv_query($conn, "
            SELECT pi.bom_id, p.id AS po_id, p.po_number
            FROM [dbo].[ve_customer_po_items] pi
            INNER JOIN [dbo].[ve_customer_pos] p ON pi.po_id = p.id
            WHERE pi.id = ?
        ", [$poItemId]);
        $poRow = $pStmt ? sqlsrv_fetch_array($pStmt, SQLSRV_FETCH_ASSOC) : null;
        if ($poRow) {
            $poId = (int)$poRow['po_id'];
            $poNumber = $poRow['po_number'];
            if ($bomId <= 0) $bomId = (int)$poRow['bom_id'];
        }
    }

    if ($bomId <= 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Please select a PO / Approved BOM.']);
        exit;
    }

    $bStmt = sqlsrv_query($conn, "SELECT * FROM [dbo].[ve_boms] WHERE id = ?", [$bomId]);
    $bom = $bStmt ? sqlsrv_fetch_array($bStmt, SQLSRV_FETCH_ASSOC) : null;
    if (!$bom) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => 'Selected BOM not found.']);
        exit;
    }
    if (strtolower($bom['qc_status'] ?? '') !== 'approved') {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => "BOM {$bom['bom_code']} must be QC Approved before RM Requisition."]);
        exit;
    }

    if ($reqNo === '') {
        $stmt = sqlsrv_query($conn, "SELECT TOP 1 req_no FROM [dbo].[ve_rm_requisitions] WHERE req_no LIKE 'REQ-%' ORDER BY id DESC");
        $nextNum = 1;
        if ($stmt && $r = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
            if (preg_match('/REQ-(\d+)/', $r['req_no'], $m)) $nextNum = intval($m[1]) + 1;
        }
        $reqNo = sprintf('REQ-%03d', $nextNum);
    }

    $calc = computeBomRequisitionItems($conn, $bom, $pcbQty, $reqMode);
    if (!empty($calc['error'])) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => $calc['error']]);
        exit;
    }
    $calcItems = $calc['items'] ?? [];
    if (isset($_POST['selected_items'])) {
        $selArr = json_decode($_POST['selected_items'], true);
        if (is_array($selArr)) {
            $selMap = [];
            foreach ($selArr as $si) {
                $orig = $si['orig_code'] ?? $si['item_code'] ?? '';
                $k = $orig . '|' . ($si['item_kind'] ?? 'bom');
                $selMap[$k] = [
                    'chosen_code'  => $si['item_code'] ?? $orig,
                    'required_qty' => isset($si['required_qty']) ? floatval($si['required_qty']) : null
                ];
            }
            $filtered = [];
            foreach ($calcItems as $ci) {
                $k = ($ci['item_code'] ?? '') . '|' . ($ci['item_kind'] ?? 'bom');
                if (array_key_exists($k, $selMap)) {
                    $pick = $selMap[$k];
                    if ($pick['chosen_code'] !== '' && $pick['chosen_code'] !== $ci['item_code']) {
                        foreach (($ci['alternates'] ?? []) as $alt) {
                            if ($alt['item_code'] === $pick['chosen_code']) {
                                $ci['item_code'] = $alt['item_code'];
                                $ci['item_name'] = $alt['item_name'] . ' (Alt ' . $alt['slot'] . ')';
                                $ci['uom']       = $alt['uom'] ?: $ci['uom'];
                                break;
                            }
                        }
                    }
                    if ($pick['required_qty'] !== null && $pick['required_qty'] > 0) {
                        $ci['required_qty'] = $pick['required_qty'];
                    }
                    $filtered[] = $ci;
                }
            }
            $calcItems = $filtered;
        }
    }
    if (empty($calcItems)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => $reqMode === 'ecn_delta'
            ? 'No extra or newly added components required for ECN Delta (use MRN for decreased items).'
            : 'Please select at least one component or related item for requisition.']);
        exit;
    }
    if ($reqMode === 'ecn_delta' && !empty($calc['prev_bom'])) {
        $tag = "[ECN DELTA vs {$calc['prev_bom']['ecn_version']}]";
        if (stripos($remarks, '[ECN DELTA') === false) {
            $remarks = trim($tag . ' ' . $remarks);
        }
    }

    sqlsrv_begin_transaction($conn);
    try {
        $dup = sqlsrv_query($conn, "SELECT id FROM [dbo].[ve_rm_requisitions] WHERE req_no = ?", [$reqNo]);
        if ($dup && sqlsrv_has_rows($dup)) {
            throw new Exception("Duplicate Requisition No: {$reqNo}.");
        }

        $insSql = "
            INSERT INTO [dbo].[ve_rm_requisitions] (
                req_no, req_date, po_id, po_number, bom_id, bom_code, part_number,
                customer_code, target_pcb_qty, target_floor, req_status, remarks, created_by
            ) OUTPUT INSERTED.id
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending_issue', ?, ?)
        ";
        $st = sqlsrv_query($conn, $insSql, [
            $reqNo, $reqDate, $poId, $poNumber, $bomId, $bom['bom_code'], $bom['part_number'],
            $bom['customer_code'], $pcbQty, $targetFloor, $remarks, $currentUser
        ]);
        if ($st === false || !($row = sqlsrv_fetch_array($st, SQLSRV_FETCH_ASSOC))) {
            throw new Exception('Failed to create RM Requisition.');
        }
        $reqId = (int)$row['id'];

        foreach ($calcItems as $ci) {
            sqlsrv_query(
                $conn,
                "INSERT INTO [dbo].[ve_rm_requisition_items] (req_id, item_code, item_name, item_kind, uom, qty_per_pcb, required_qty, issued_qty) VALUES (?, ?, ?, ?, ?, ?, ?, 0)",
                [$reqId, $ci['item_code'], $ci['item_name'], $ci['item_kind'] ?? 'bom', $ci['uom'], $ci['qty_per_pcb'], $ci['required_qty']]
            );
        }

        sqlsrv_commit($conn);
        echo json_encode(['status' => true, 'message' => "RM Requisition {$reqNo} created for {$pcbQty} PCBs.", 'id' => $reqId]);
    } catch (Exception $e) {
        sqlsrv_rollback($conn);
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// 5. GET: Lookup Batch Barcode against a Requisition
if ($action === 'lookup_issue_batch') {
    $reqId = intval($_GET['req_id'] ?? 0);
    $code  = trim($_GET['code'] ?? '');
    if ($reqId <= 0 || $code === '') {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Requisition ID and Batch Barcode are required.']);
        exit;
    }

    $rStmt = sqlsrv_query($conn, "SELECT * FROM [dbo].[ve_rm_requisitions] WHERE id = ?", [$reqId]);
    $req = $rStmt ? sqlsrv_fetch_array($rStmt, SQLSRV_FETCH_ASSOC) : null;
    if (!$req) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => 'Requisition not found.']);
        exit;
    }

    // Support full Store QR Code ("<REEL_ID> <P/N> ...") or Mounter QR ("<MPN> <REEL_ID> <QTY>") or direct Reel ID
    $tokens = preg_split('/\s+/', $code);
    $lookupCode = $tokens[0] ?? $code;

    $bStmt = sqlsrv_query($conn, "
        SELECT b.*, c.customer_name
        FROM [dbo].[ve_stock_batches] b
        LEFT JOIN [dbo].[ve_customers] c ON b.customer_code = c.customer_code
        WHERE UPPER(b.batch_barcode) = UPPER(?)
    ", [$lookupCode]);
    $batch = $bStmt ? sqlsrv_fetch_array($bStmt, SQLSRV_FETCH_ASSOC) : null;
    if (!$batch && count($tokens) >= 2) {
        $bStmt2 = sqlsrv_query($conn, "
            SELECT b.*, c.customer_name
            FROM [dbo].[ve_stock_batches] b
            LEFT JOIN [dbo].[ve_customers] c ON b.customer_code = c.customer_code
            WHERE UPPER(b.batch_barcode) = UPPER(?)
        ", [$tokens[1]]);
        $batch = $bStmt2 ? sqlsrv_fetch_array($bStmt2, SQLSRV_FETCH_ASSOC) : null;
    }
    if (!$batch) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => "Batch Barcode '{$code}' not found."]);
        exit;
    }
    if (floatval($batch['available_qty']) <= 0 || $batch['batch_status'] !== 'in_stock') {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => "Batch {$batch['batch_barcode']} has 0 available stock."]);
        exit;
    }
    $binLoc = trim((string)($batch['bin_location'] ?? ''));
    if ($binLoc === '' || strcasecmp($binLoc, 'UNASSIGNED') === 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => "Put-away Pending: Batch {$batch['batch_barcode']} is not placed in any Rack yet. Complete Rack Put-away first."]);
        exit;
    }
    if ((int)$batch['inventory_locked'] === 1 && strcasecmp($batch['customer_code'], $req['customer_code']) !== 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => "Customer Lock Error: Batch {$batch['batch_barcode']} belongs to {$batch['customer_code']}, cannot issue to {$req['customer_code']}!"]);
        exit;
    }

    $riStmt = sqlsrv_query($conn, "SELECT * FROM [dbo].[ve_rm_requisition_items] WHERE req_id = ? AND item_code = ?", [$reqId, $batch['item_code']]);
    $reqItem = $riStmt ? sqlsrv_fetch_array($riStmt, SQLSRV_FETCH_ASSOC) : null;
    if (!$reqItem) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => "Item {$batch['item_code']} ({$batch['item_name']}) is not in Requisition {$req['req_no']}."]);
        exit;
    }

    $remReq = max(0, floatval($reqItem['required_qty']) - floatval($reqItem['issued_qty']));
    if ($remReq <= 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => "Item {$batch['item_code']} is already 100% issued for {$req['req_no']}."]);
        exit;
    }

    // Check strict FIFO: warn if an older racked batch exists
    $fifoWarning = '';
    $oStmt = sqlsrv_query($conn, "
        SELECT TOP 1 id, batch_barcode, bin_location, available_qty
        FROM [dbo].[ve_stock_batches]
        WHERE item_code = ? AND available_qty > 0 AND batch_status = 'in_stock'
          AND ISNULL(bin_location, '') <> '' AND UPPER(bin_location) <> 'UNASSIGNED'
          AND (inventory_locked = 0 OR customer_code = ?)
        ORDER BY fifo_date ASC, id ASC
    ", [$batch['item_code'], $req['customer_code']]);
    $oldest = $oStmt ? sqlsrv_fetch_array($oStmt, SQLSRV_FETCH_ASSOC) : null;
    if ($oldest && (int)$oldest['id'] !== (int)$batch['id']) {
        $fifoWarning = "FIFO Alert: Older batch {$oldest['batch_barcode']} @ {$oldest['bin_location']} (Avail: " . floatval($oldest['available_qty']) . " {$batch['uom']}) should be issued first.";
    }

    $suggestedQty = min($remReq, floatval($batch['available_qty']));
    echo json_encode([
        'status' => true,
        'data' => [
            'batch'         => $batch,
            'req_item'      => $reqItem,
            'remaining_req' => $remReq,
            'suggested_qty' => $suggestedQty,
            'fifo_warning'  => $fifoWarning
        ]
    ]);
    exit;
}

// 6. POST: Issue Batch Quantity to Production Floor + Deduct Stock + Ledger RM_ISSUE
if ($action === 'issue_batch') {
    $reqId    = intval($_POST['req_id'] ?? 0);
    $batchId  = intval($_POST['batch_id'] ?? 0);
    $issueQty = floatval($_POST['issue_qty'] ?? 0);

    if ($reqId <= 0 || $batchId <= 0 || $issueQty <= 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Requisition, Batch, and Issue Qty > 0 are required.']);
        exit;
    }

    sqlsrv_begin_transaction($conn);
    try {
        $rStmt = sqlsrv_query($conn, "SELECT * FROM [dbo].[ve_rm_requisitions] WHERE id = ?", [$reqId]);
        $req = $rStmt ? sqlsrv_fetch_array($rStmt, SQLSRV_FETCH_ASSOC) : null;
        if (!$req) throw new Exception('Requisition not found.');

        $bStmt = sqlsrv_query($conn, "SELECT * FROM [dbo].[ve_stock_batches] WHERE id = ?", [$batchId]);
        $batch = $bStmt ? sqlsrv_fetch_array($bStmt, SQLSRV_FETCH_ASSOC) : null;
        if (!$batch) throw new Exception('Batch not found.');

        if ($batch['batch_status'] !== 'in_stock') {
            throw new Exception("Batch {$batch['batch_barcode']} is not in stock (Status: {$batch['batch_status']}).");
        }
        $binLoc = trim((string)($batch['bin_location'] ?? ''));
        if ($binLoc === '' || strcasecmp($binLoc, 'UNASSIGNED') === 0) {
            throw new Exception("Put-away Pending: Batch {$batch['batch_barcode']} is not placed in any Rack yet.");
        }
        if ((int)$batch['inventory_locked'] === 1 && strcasecmp($batch['customer_code'], $req['customer_code']) !== 0) {
            throw new Exception("Customer Lock violation for {$batch['batch_barcode']}.");
        }
        $avail = floatval($batch['available_qty']);
        if ($issueQty > $avail + 0.0001) {
            throw new Exception("Insufficient stock in {$batch['batch_barcode']} (Available: {$avail}).");
        }

        $riStmt = sqlsrv_query($conn, "SELECT * FROM [dbo].[ve_rm_requisition_items] WHERE req_id = ? AND item_code = ?", [$reqId, $batch['item_code']]);
        $reqItem = $riStmt ? sqlsrv_fetch_array($riStmt, SQLSRV_FETCH_ASSOC) : null;
        if (!$reqItem) throw new Exception("Item {$batch['item_code']} not in Requisition.");

        $remReq = max(0, floatval($reqItem['required_qty']) - floatval($reqItem['issued_qty']));
        if ($remReq <= 0.0001) {
            throw new Exception("Item {$batch['item_code']} is already 100% issued for {$req['req_no']}.");
        }
        if ($issueQty > $remReq + 0.0001) {
            throw new Exception("Over-Issue Error: Only {$remReq} {$batch['uom']} remaining for {$batch['item_code']}.");
        }

        $newAvail = max(0, $avail - $issueQty);
        $newBatchStatus = $newAvail <= 0.0001 ? 'exhausted' : 'in_stock';
        sqlsrv_query(
            $conn,
            "UPDATE [dbo].[ve_stock_batches] SET available_qty = ?, batch_status = ? WHERE id = ?",
            [$newAvail, $newBatchStatus, $batchId]
        );

        sqlsrv_query(
            $conn,
            "UPDATE [dbo].[ve_rm_requisition_items] SET issued_qty = issued_qty + ?, batch_id = ?, batch_barcode = ?, bin_location = ? WHERE id = ?",
            [$issueQty, $batchId, $batch['batch_barcode'], $batch['bin_location'], (int)$reqItem['id']]
        );

        // Write RM_ISSUE to Stock Ledger
        sqlsrv_query(
            $conn,
            "INSERT INTO [dbo].[ve_stock_ledger] (txn_ref, txn_type, batch_barcode, customer_code, item_code, item_name, bin_location, qty_in, qty_out, balance_qty, uom, remarks, created_by) VALUES (?, 'RM_ISSUE', ?, ?, ?, ?, ?, 0, ?, ?, ?, ?, ?)",
            [
                $req['req_no'], $batch['batch_barcode'], $batch['customer_code'],
                $batch['item_code'], $batch['item_name'], $batch['bin_location'],
                $issueQty, $newAvail, $batch['uom'],
                "Issued to {$req['target_floor']} for {$req['part_number']}", $currentUser
            ]
        );

        // Recompute Requisition status
        $chkStmt = sqlsrv_query($conn, "SELECT SUM(CASE WHEN issued_qty < required_qty - 0.0001 THEN 1 ELSE 0 END) AS rem_cnt FROM [dbo].[ve_rm_requisition_items] WHERE req_id = ?", [$reqId]);
        $remCnt = ($chkStmt && $cr = sqlsrv_fetch_array($chkStmt, SQLSRV_FETCH_ASSOC)) ? intval($cr['rem_cnt']) : 1;
        $newReqStatus = ($remCnt === 0) ? 'issued' : 'partial_issued';
        sqlsrv_query(
            $conn,
            "UPDATE [dbo].[ve_rm_requisitions] SET req_status = ?, issued_by = ?, updated_at = GETDATE() WHERE id = ?",
            [$newReqStatus, $currentUser, $reqId]
        );

        sqlsrv_commit($conn);
        echo json_encode([
            'status'  => true,
            'message' => "Issued {$issueQty} {$batch['uom']} from {$batch['batch_barcode']} to {$req['target_floor']}."
        ]);
    } catch (Exception $e) {
        sqlsrv_rollback($conn);
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// 7. POST: Delete Requisition (Only if nothing issued yet)
if ($action === 'delete') {
    $id = intval($_POST['id'] ?? 0);
    $rStmt = sqlsrv_query($conn, "SELECT req_no, req_status FROM [dbo].[ve_rm_requisitions] WHERE id = ?", [$id]);
    $row = $rStmt ? sqlsrv_fetch_array($rStmt, SQLSRV_FETCH_ASSOC) : null;
    if (!$row) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => 'Requisition not found.']);
        exit;
    }
    if ($row['req_status'] !== 'pending_issue') {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Cannot delete Requisition after material has been issued.']);
        exit;
    }
    sqlsrv_query($conn, "DELETE FROM [dbo].[ve_rm_requisition_items] WHERE req_id = ?", [$id]);
    sqlsrv_query($conn, "DELETE FROM [dbo].[ve_rm_requisitions] WHERE id = ?", [$id]);
    echo json_encode(['status' => true, 'message' => "Requisition {$row['req_no']} deleted."]);
    exit;
}

echo json_encode(['status' => false, 'message' => 'Invalid API action.']);
