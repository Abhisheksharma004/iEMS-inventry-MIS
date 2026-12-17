<?php
/**
 * iEMS - Customer BOM & ECN Management API Endpoint
 * File: viros_api/viros_bom.php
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
IF COL_LENGTH('dbo.ve_bom_items', 'designators') IS NOT NULL AND COL_LENGTH('dbo.ve_bom_items', 'designators') <> -1
    ALTER TABLE [dbo].[ve_bom_items] ALTER COLUMN [designators] NVARCHAR(MAX) NULL;
IF COL_LENGTH('dbo.ve_bom_items', 'item_name') < 1000
    ALTER TABLE [dbo].[ve_bom_items] ALTER COLUMN [item_name] NVARCHAR(500) NULL;
IF COL_LENGTH('dbo.ve_bom_items', 'item_code') < 100
    ALTER TABLE [dbo].[ve_bom_items] ALTER COLUMN [item_code] VARCHAR(100) NULL;
IF COL_LENGTH('dbo.ve_bom_items', 'item_category') < 100
    ALTER TABLE [dbo].[ve_bom_items] ALTER COLUMN [item_category] VARCHAR(100) NULL;
IF COL_LENGTH('dbo.ve_bom_items', 'uom') < 50
    ALTER TABLE [dbo].[ve_bom_items] ALTER COLUMN [uom] VARCHAR(50) NULL;
IF COL_LENGTH('dbo.ve_bom_items', 'mount_side') < 50
    ALTER TABLE [dbo].[ve_bom_items] ALTER COLUMN [mount_side] VARCHAR(50) NULL;
IF COL_LENGTH('dbo.ve_bom_items', 'mpn') < 510
    ALTER TABLE [dbo].[ve_bom_items] ALTER COLUMN [mpn] NVARCHAR(255) NULL;
IF COL_LENGTH('dbo.ve_bom_items', 'cpn') < 510
    ALTER TABLE [dbo].[ve_bom_items] ALTER COLUMN [cpn] NVARCHAR(255) NULL;
IF COL_LENGTH('dbo.ve_bom_items', 'remarks') < 1000
    ALTER TABLE [dbo].[ve_bom_items] ALTER COLUMN [remarks] NVARCHAR(500) NULL;
");

$action = $_GET['action'] ?? $_POST['action'] ?? '';
$currentUser = $_SESSION['user_name'] ?? $_SESSION['full_name'] ?? $_SESSION['username'] ?? $_SESSION['user'] ?? 'QC / Admin';

function isQcAuthorized() {
    $role = strtolower(trim($_SESSION['user_role'] ?? ''));
    if ($role === '') return true; // fallback if role not configured
    return (strpos($role, 'qc') !== false || strpos($role, 'quality') !== false || strpos($role, 'admin') !== false);
}

// --------------------------------------------------------------------------
// 1. GET: Next BOM Code
// --------------------------------------------------------------------------
function getNextIemsBomCode($conn) {
    $stmt = sqlsrv_query($conn, "SELECT bom_code FROM [dbo].[ve_boms] WHERE bom_code LIKE 'IEMS-BOM-%'");
    $maxNum = 0;
    if ($stmt) {
        while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
            if (preg_match('/^IEMS-BOM-(\d+)/i', trim($row['bom_code'] ?? ''), $m)) {
                $n = intval($m[1]);
                if ($n > $maxNum) $maxNum = $n;
            }
        }
    }
    return sprintf('IEMS-BOM-%03d', $maxNum + 1);
}

if ($action === 'next_code') {
    echo json_encode(['status' => true, 'next_code' => getNextIemsBomCode($conn)]);
    exit;
}

// --------------------------------------------------------------------------
// 2. GET: List BOMs
// --------------------------------------------------------------------------
if ($action === 'list') {
    $sql = "
        SELECT 
            b.id, b.bom_code, b.part_id, b.part_number, b.customer_code,
            b.ecn_version, b.ecn_reason, b.qc_status, b.approved_by,
            CONVERT(VARCHAR(19), b.approved_at, 120) AS approved_at,
            b.is_locked, b.status, b.remarks,
            CONVERT(VARCHAR(10), b.created_at, 120) AS created_date,
            p.part_name,
            p.motherboard_name,
            c.customer_name,
            (SELECT COUNT(*) FROM [dbo].[ve_bom_items] bi WHERE bi.bom_id = b.id) AS item_count
        FROM [dbo].[ve_boms] b
        LEFT JOIN [dbo].[ve_parts] p ON b.part_id = p.id
        LEFT JOIN [dbo].[ve_customers] c ON b.customer_code = c.customer_code
        ORDER BY b.id DESC
    ";
    $stmt = sqlsrv_query($conn, $sql);
    if ($stmt === false) {
        http_response_code(500);
        echo json_encode(['status' => false, 'message' => 'Failed to fetch BOMs.', 'errors' => sqlsrv_errors()]);
        exit;
    }

    $items = [];
    while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
        $items[] = $row;
    }
    echo json_encode(['status' => true, 'data' => $items]);
    exit;
}

// --------------------------------------------------------------------------
// 3. GET: Single BOM Details (with Items & ECN History)
// --------------------------------------------------------------------------
if ($action === 'get') {
    $id = intval($_GET['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'BOM ID is required.']);
        exit;
    }

    $sql = "
        SELECT 
            b.*, 
            CONVERT(VARCHAR(19), b.approved_at, 120) AS approved_at_str,
            CONVERT(VARCHAR(19), b.created_at, 120) AS created_at_str,
            p.part_name,
            p.motherboard_name,
            c.customer_name
        FROM [dbo].[ve_boms] b
        LEFT JOIN [dbo].[ve_parts] p ON b.part_id = p.id
        LEFT JOIN [dbo].[ve_customers] c ON b.customer_code = c.customer_code
        WHERE b.id = ?
    ";
    $stmt = sqlsrv_query($conn, $sql, [$id]);
    $bom = $stmt ? sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC) : null;
    if (!$bom) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => 'BOM record not found.']);
        exit;
    }

    // Items (enriched with Alternate Item Name / Category / UOM from ve_consumables)
    [$itemByCode] = loadConsumablesLookup($conn);
    $itemStmt = sqlsrv_query($conn, "SELECT * FROM [dbo].[ve_bom_items] WHERE bom_id = ? ORDER BY line_no ASC, id ASC", [$id]);
    $bomItems = [];
    if ($itemStmt) {
        while ($ir = sqlsrv_fetch_array($itemStmt, SQLSRV_FETCH_ASSOC)) {
            for ($a = 1; $a <= 7; $a++) {
                $ac = trim($ir["alt_item_{$a}"] ?? '');
                if ($ac !== '' && isset($itemByCode[strtolower($ac)])) {
                    $m = $itemByCode[strtolower($ac)];
                    $ir["alt_name_{$a}"] = $m['consumable_name'] ?? $ac;
                    $ir["alt_cat_{$a}"]  = $m['item_category'] ?: ($m['category'] ?? 'Component');
                    $ir["alt_uom_{$a}"]  = $m['uom'] ?? ($ir['uom'] ?? 'Nos');
                } else {
                    $ir["alt_name_{$a}"] = $ac;
                    $ir["alt_cat_{$a}"]  = 'Alternate';
                    $ir["alt_uom_{$a}"]  = $ir['uom'] ?? 'Nos';
                }
            }
            $bomItems[] = $ir;
        }
    }
    $bom['items'] = $bomItems;

    // ECN Logs
    $logStmt = sqlsrv_query($conn, "SELECT *, CONVERT(VARCHAR(19), created_at, 120) AS created_at_str FROM [dbo].[ve_bom_ecn_logs] WHERE bom_id = ? ORDER BY id DESC", [$id]);
    $logs = [];
    if ($logStmt) {
        while ($lr = sqlsrv_fetch_array($logStmt, SQLSRV_FETCH_ASSOC)) {
            $logs[] = $lr;
        }
    }
    $bom['ecn_logs'] = $logs;

    // ECN Diff vs previous revision of same part & customer
    $ecnDiff = null;
    $prevStmt = sqlsrv_query(
        $conn,
        "SELECT TOP 1 id, bom_code, ecn_version FROM [dbo].[ve_boms] WHERE part_id = ? AND customer_code = ? AND id < ? ORDER BY id DESC",
        [$bom['part_id'], $bom['customer_code'], $id]
    );
    $prevBom = $prevStmt ? sqlsrv_fetch_array($prevStmt, SQLSRV_FETCH_ASSOC) : null;
    if ($prevBom) {
        $pItemsStmt = sqlsrv_query($conn, "SELECT item_code, item_name, qty_per_pcb, uom FROM [dbo].[ve_bom_items] WHERE bom_id = ?", [(int)$prevBom['id']]);
        $prevMap = [];
        while ($pItemsStmt && $pr = sqlsrv_fetch_array($pItemsStmt, SQLSRV_FETCH_ASSOC)) {
            $prevMap[$pr['item_code']] = $pr;
        }
        $curMap = [];
        foreach ($bomItems as $ci) {
            $curMap[$ci['item_code']] = $ci;
        }
        $changes = [];
        foreach ($curMap as $code => $ci) {
            if (!isset($prevMap[$code])) {
                $changes[] = ['type' => 'added', 'item_code' => $code, 'item_name' => $ci['item_name'], 'new_qty' => floatval($ci['qty_per_pcb']), 'uom' => $ci['uom']];
            } else {
                $oldQ = floatval($prevMap[$code]['qty_per_pcb']);
                $newQ = floatval($ci['qty_per_pcb']);
                if (abs($oldQ - $newQ) > 0.00001) {
                    $changes[] = ['type' => 'changed', 'item_code' => $code, 'item_name' => $ci['item_name'], 'old_qty' => $oldQ, 'new_qty' => $newQ, 'uom' => $ci['uom']];
                }
            }
        }
        foreach ($prevMap as $code => $pi) {
            if (!isset($curMap[$code])) {
                $changes[] = ['type' => 'removed', 'item_code' => $code, 'item_name' => $pi['item_name'], 'old_qty' => floatval($pi['qty_per_pcb']), 'uom' => $pi['uom']];
            }
        }
        $ecnDiff = [
            'prev_bom_code'    => $prevBom['bom_code'],
            'prev_ecn_version' => $prevBom['ecn_version'],
            'changes'          => $changes
        ];
    }
    $bom['ecn_diff'] = $ecnDiff;

    echo json_encode(['status' => true, 'data' => $bom]);
    exit;
}

// --------------------------------------------------------------------------
// 4. POST: Save BOM (Create or Update if Unlocked)
// --------------------------------------------------------------------------
if ($action === 'save') {
    $id           = intval($_POST['id'] ?? $_POST['bomId'] ?? 0);
    $bomCode      = trim($_POST['bomCode'] ?? '');
    $partId       = intval($_POST['bomPartId'] ?? 0);
    $ecnVersion   = trim($_POST['bomEcnVersion'] ?? '');
    if ($ecnVersion === '') $ecnVersion = 'R0';
    $ecnReason    = trim($_POST['bomEcnReason'] ?? '');
    $status       = strtolower(trim($_POST['bomStatus'] ?? 'active'));
    $remarks      = trim($_POST['bomRemarks'] ?? '');
    $itemsRaw     = $_POST['items'] ?? '[]';
    $itemsList    = is_array($itemsRaw) ? $itemsRaw : json_decode($itemsRaw, true);
    if (!is_array($itemsList)) $itemsList = [];

    if ($partId <= 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Please select a Part Number.']);
        exit;
    }
    if (empty($itemsList)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Please add at least one BOM line item.']);
        exit;
    }

    // Lookup part info
    $pStmt = sqlsrv_query($conn, "SELECT id, part_number, customer_code FROM [dbo].[ve_parts] WHERE id = ?", [$partId]);
    $partRow = $pStmt ? sqlsrv_fetch_array($pStmt, SQLSRV_FETCH_ASSOC) : null;
    if (!$partRow) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Selected Part not found.']);
        exit;
    }
    $partNumber   = $partRow['part_number'];
    $customerCode = $partRow['customer_code'];

    if (empty($bomCode)) {
        $bomCode = getNextIemsBomCode($conn);
    }

    sqlsrv_begin_transaction($conn);
    try {
        if ($id > 0) {
            // Check lock status
            $chkStmt = sqlsrv_query($conn, "SELECT is_locked, qc_status FROM [dbo].[ve_boms] WHERE id = ?", [$id]);
            $existing = $chkStmt ? sqlsrv_fetch_array($chkStmt, SQLSRV_FETCH_ASSOC) : null;
            if (!$existing) {
                throw new Exception('BOM record not found.');
            }
            if ((int)$existing['is_locked'] === 1) {
                throw new Exception('This BOM is QC Approved & Locked. Create a New ECN Revision to modify quantities or components.');
            }

            // Duplicate code check
            $dupStmt = sqlsrv_query($conn, "SELECT id FROM [dbo].[ve_boms] WHERE bom_code = ? AND id <> ?", [$bomCode, $id]);
            if ($dupStmt && sqlsrv_has_rows($dupStmt)) {
                throw new Exception("Duplicate BOM Code: {$bomCode} already exists.");
            }

            $upSql = "
                UPDATE [dbo].[ve_boms] SET
                    bom_code = ?, part_id = ?, part_number = ?, customer_code = ?,
                    ecn_version = ?, ecn_reason = ?, status = ?, remarks = ?,
                    qc_status = 'pending', updated_at = GETDATE()
                WHERE id = ?
            ";
            $upStmt = sqlsrv_query($conn, $upSql, [
                $bomCode, $partId, $partNumber, $customerCode,
                $ecnVersion, $ecnReason, $status, $remarks, $id
            ]);
            if ($upStmt === false) throw new Exception('Failed to update BOM header.');

            sqlsrv_query($conn, "DELETE FROM [dbo].[ve_bom_items] WHERE bom_id = ?", [$id]);
            $bomId = $id;
            $logAction = 'UPDATED';
            $logSummary = "BOM updated with " . count($itemsList) . " line items ({$ecnVersion}).";
        } else {
            // Duplicate code check
            $dupStmt = sqlsrv_query($conn, "SELECT id FROM [dbo].[ve_boms] WHERE bom_code = ?", [$bomCode]);
            if ($dupStmt && sqlsrv_has_rows($dupStmt)) {
                throw new Exception("Duplicate BOM Code: {$bomCode} already exists.");
            }

            $insSql = "
                INSERT INTO [dbo].[ve_boms] (
                    bom_code, part_id, part_number, customer_code,
                    ecn_version, ecn_reason, qc_status, is_locked, status, remarks
                ) OUTPUT INSERTED.id
                VALUES (?, ?, ?, ?, ?, ?, 'pending', 0, ?, ?)
            ";
            $insStmt = sqlsrv_query($conn, $insSql, [
                $bomCode, $partId, $partNumber, $customerCode,
                $ecnVersion, $ecnReason, $status, $remarks
            ]);
            if ($insStmt === false || !($insRow = sqlsrv_fetch_array($insStmt, SQLSRV_FETCH_ASSOC))) {
                throw new Exception('Failed to create BOM header.');
            }
            $bomId = (int)$insRow['id'];
            $logAction = 'CREATED';
            $logSummary = "BOM created for {$partNumber} ({$ecnVersion}) with " . count($itemsList) . " items.";
        }

        // Insert line items
        $itemSql = "
            INSERT INTO [dbo].[ve_bom_items] (
                bom_id, line_no, item_code, item_name, item_category, item_kind,
                mpn, cpn, designators, qty_per_pcb, uom, mount_side, remarks,
                alt_item_1, alt_item_2, alt_item_3, alt_item_4, alt_item_5, alt_item_6, alt_item_7,
                alt_mpn_1, alt_mpn_2, alt_mpn_3, alt_mpn_4, alt_mpn_5, alt_mpn_6, alt_mpn_7,
                alt_cpn_1, alt_cpn_2, alt_cpn_3, alt_cpn_4, alt_cpn_5, alt_cpn_6, alt_cpn_7
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ";
        foreach ($itemsList as $idx => $it) {
            $lineNo   = intval($it['line_no'] ?? ($idx + 1));
            $itemCode = trim($it['item_code'] ?? '');
            $itemName = trim($it['item_name'] ?? '');
            $itemCat  = trim($it['item_category'] ?? 'Component');
            $itemKind = (trim($it['item_kind'] ?? 'bom') === 'related') ? 'related' : 'bom';
            $mpn      = trim($it['mpn'] ?? '');
            $cpn      = trim($it['cpn'] ?? '');
            $desig    = trim($it['designators'] ?? '');
            $qty      = floatval($it['qty_per_pcb'] ?? 1);
            $uom      = trim($it['uom'] ?? 'Nos');
            $side     = trim($it['mount_side'] ?? 'TOP');
            $itRem    = trim($it['remarks'] ?? '');
            $alts     = [];
            $altMpns  = [];
            $altCpns  = [];
            for ($a = 1; $a <= 7; $a++) {
                $alts[]    = trim($it["alt_item_{$a}"] ?? '');
                $altMpns[] = trim($it["alt_mpn_{$a}"] ?? '');
                $altCpns[] = trim($it["alt_cpn_{$a}"] ?? '');
            }

            if (empty($itemCode) && empty($itemName)) continue;
            if (empty($itemName)) $itemName = $itemCode;

            $iStmt = sqlsrv_query($conn, $itemSql, array_merge([
                $bomId, $lineNo, $itemCode, $itemName, $itemCat, $itemKind,
                $mpn, $cpn, $desig, $qty, $uom, $side, $itRem
            ], $alts, $altMpns, $altCpns));
            if ($iStmt === false) {
                $errs = sqlsrv_errors(SQLSRV_ERR_ERRORS);
                $errDetail = (!empty($errs) && !empty($errs[0]['message'])) ? (' — ' . $errs[0]['message']) : '';
                throw new Exception('Failed to insert BOM line item #' . $lineNo . $errDetail);
            }
        }

        // Log ECN history
        sqlsrv_query(
            $conn,
            "INSERT INTO [dbo].[ve_bom_ecn_logs] (bom_id, bom_code, ecn_version, action_type, change_summary, action_by) VALUES (?, ?, ?, ?, ?, ?)",
            [$bomId, $bomCode, $ecnVersion, $logAction, $logSummary, $currentUser]
        );

        sqlsrv_commit($conn);
        echo json_encode([
            'status' => true,
            'message' => "BOM {$bomCode} saved successfully.",
            'id' => $bomId,
            'bom_code' => $bomCode
        ]);
    } catch (Exception $e) {
        sqlsrv_rollback($conn);
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// --------------------------------------------------------------------------
// 5. POST: QC Approve & Lock BOM
// --------------------------------------------------------------------------
if ($action === 'qc_approve') {
    if (!isQcAuthorized()) {
        http_response_code(403);
        echo json_encode(['status' => false, 'message' => 'Access Denied: Only Quality / QC or Admin users can approve BOMs.']);
        exit;
    }
    $id = intval($_POST['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'BOM ID required.']);
        exit;
    }

    $stmt = sqlsrv_query($conn, "SELECT id, bom_code, part_id, customer_code, ecn_version FROM [dbo].[ve_boms] WHERE id = ?", [$id]);
    $bom = $stmt ? sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC) : null;
    if (!$bom) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => 'BOM not found.']);
        exit;
    }

    sqlsrv_begin_transaction($conn);
    try {
        $up = sqlsrv_query(
            $conn,
            "UPDATE [dbo].[ve_boms] SET qc_status = 'approved', is_locked = 1, approved_by = ?, approved_at = GETDATE(), updated_at = GETDATE() WHERE id = ?",
            [$currentUser, $id]
        );
        if ($up === false) throw new Exception('Failed to approve BOM.');

        // Log ECN
        sqlsrv_query(
            $conn,
            "INSERT INTO [dbo].[ve_bom_ecn_logs] (bom_id, bom_code, ecn_version, action_type, change_summary, action_by) VALUES (?, ?, ?, 'QC_APPROVED', 'QC Verified and Locked for Production.', ?)",
            [$id, $bom['bom_code'], $bom['ecn_version'], $currentUser]
        );

        sqlsrv_commit($conn);

        // Count open POs still pointing to older BOM revisions for this part & customer
        $poCntStmt = sqlsrv_query($conn, "
            SELECT COUNT(DISTINCT po.id) AS cnt
            FROM [dbo].[ve_customer_po_items] pi
            INNER JOIN [dbo].[ve_customer_pos] po ON pi.po_id = po.id
            INNER JOIN [dbo].[ve_boms] ob ON pi.bom_id = ob.id
            WHERE po.po_status IN ('open', 'in_progress')
              AND ob.part_id = ? AND ob.customer_code = ? AND ob.id <> ?
        ", [$bom['part_id'], $bom['customer_code'], $id]);
        $oldPoCount = ($poCntStmt && $cr = sqlsrv_fetch_array($poCntStmt, SQLSRV_FETCH_ASSOC)) ? (int)$cr['cnt'] : 0;

        echo json_encode([
            'status'       => true,
            'message'      => "BOM {$bom['bom_code']} ({$bom['ecn_version']}) QC Approved & Locked.",
            'bom_id'       => $id,
            'old_po_count' => $oldPoCount
        ]);
    } catch (Exception $e) {
        sqlsrv_rollback($conn);
        http_response_code(500);
        echo json_encode(['status' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// --------------------------------------------------------------------------
// 7B. POST: Upgrade Open POs to Latest Approved BOM (or specific BOM ID)
// --------------------------------------------------------------------------
if ($action === 'upgrade_open_pos') {
    $bomId = intval($_POST['bom_id'] ?? 0);
    $poId  = intval($_POST['po_id'] ?? 0);

    if ($bomId > 0) {
        $bStmt = sqlsrv_query($conn, "SELECT id, bom_code, part_id, customer_code, ecn_version FROM [dbo].[ve_boms] WHERE id = ? AND qc_status = 'approved' AND status = 'active'", [$bomId]);
        $bom = $bStmt ? sqlsrv_fetch_array($bStmt, SQLSRV_FETCH_ASSOC) : null;
        if (!$bom) {
            http_response_code(400);
            echo json_encode(['status' => false, 'message' => 'Active Approved BOM not found.']);
            exit;
        }
        $upStmt = sqlsrv_query($conn, "
            UPDATE pi
            SET pi.bom_id = ?, pi.bom_code = ?
            FROM [dbo].[ve_customer_po_items] pi
            INNER JOIN [dbo].[ve_customer_pos] po ON pi.po_id = po.id
            INNER JOIN [dbo].[ve_boms] ob ON pi.bom_id = ob.id
            WHERE po.po_status IN ('open', 'in_progress')
              AND ob.part_id = ? AND ob.customer_code = ? AND ob.id <> ?
        ", [$bom['id'], $bom['bom_code'], $bom['part_id'], $bom['customer_code'], $bom['id']]);
        $rows = $upStmt ? sqlsrv_rows_affected($upStmt) : 0;
        echo json_encode(['status' => true, 'message' => "Upgraded {$rows} Open PO line(s) to {$bom['bom_code']} ({$bom['ecn_version']}).", 'updated_count' => $rows]);
        exit;
    }

    if ($poId > 0) {
        $upStmt = sqlsrv_query($conn, "
            UPDATE pi
            SET pi.bom_id = nb.id, pi.bom_code = nb.bom_code
            FROM [dbo].[ve_customer_po_items] pi
            INNER JOIN [dbo].[ve_boms] ob ON pi.bom_id = ob.id
            CROSS APPLY (
                SELECT TOP 1 b2.id, b2.bom_code
                FROM [dbo].[ve_boms] b2
                WHERE b2.part_id = ob.part_id AND b2.customer_code = ob.customer_code
                  AND b2.status = 'active' AND b2.qc_status = 'approved'
                ORDER BY b2.id DESC
            ) nb
            WHERE pi.po_id = ? AND ob.id <> nb.id
        ", [$poId]);
        $rows = $upStmt ? sqlsrv_rows_affected($upStmt) : 0;
        echo json_encode(['status' => true, 'message' => "Upgraded {$rows} PO line(s) to latest Approved BOM.", 'updated_count' => $rows]);
        exit;
    }

    http_response_code(400);
    echo json_encode(['status' => false, 'message' => 'BOM ID or PO ID required.']);
    exit;
}

// --------------------------------------------------------------------------
// 6. POST: QC Reject BOM
// --------------------------------------------------------------------------
if ($action === 'qc_reject') {
    if (!isQcAuthorized()) {
        http_response_code(403);
        echo json_encode(['status' => false, 'message' => 'Access Denied: Only Quality / QC or Admin users can reject BOMs.']);
        exit;
    }
    $id     = intval($_POST['id'] ?? 0);
    $reason = trim($_POST['reason'] ?? 'Rejected during QC review.');
    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'BOM ID required.']);
        exit;
    }

    $stmt = sqlsrv_query($conn, "SELECT id, bom_code, ecn_version FROM [dbo].[ve_boms] WHERE id = ?", [$id]);
    $bom = $stmt ? sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC) : null;
    if (!$bom) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => 'BOM not found.']);
        exit;
    }

    sqlsrv_query($conn, "UPDATE [dbo].[ve_boms] SET qc_status = 'rejected', is_locked = 0, approved_by = ?, approved_at = GETDATE(), updated_at = GETDATE() WHERE id = ?", [$currentUser, $id]);
    sqlsrv_query(
        $conn,
        "INSERT INTO [dbo].[ve_bom_ecn_logs] (bom_id, bom_code, ecn_version, action_type, change_summary, action_by) VALUES (?, ?, ?, 'QC_REJECTED', ?, ?)",
        [$id, $bom['bom_code'], $bom['ecn_version'], $reason, $currentUser]
    );

    echo json_encode(['status' => true, 'message' => "BOM {$bom['bom_code']} marked as QC Rejected (Unlocked for revision)."]);
    exit;
}

// --------------------------------------------------------------------------
// 7. POST: Create New ECN Revision from Locked BOM
// --------------------------------------------------------------------------
if ($action === 'new_ecn') {
    $sourceId = intval($_POST['id'] ?? 0);
    $reason   = trim($_POST['reason'] ?? 'Engineering Change Notice (ECN)');
    if ($sourceId <= 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Source BOM ID required.']);
        exit;
    }

    $srcStmt = sqlsrv_query($conn, "SELECT * FROM [dbo].[ve_boms] WHERE id = ?", [$sourceId]);
    $src = $srcStmt ? sqlsrv_fetch_array($srcStmt, SQLSRV_FETCH_ASSOC) : null;
    if (!$src) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => 'Source BOM not found.']);
        exit;
    }

    // Compute next ECN version (R0 -> R1 -> R2 -> R3, etc.)
    $curVer = $src['ecn_version'];
    if (preg_match('/R(\d+)/i', $curVer, $m)) {
        $nextVer = 'R' . (intval($m[1]) + 1);
    } else {
        $nextVer = $curVer . '-R1';
    }

    // Base code without -Rxx suffix
    $baseCode = preg_replace('/-R\d+$/i', '', $src['bom_code']);
    $newCode  = $baseCode . '-' . $nextVer;

    // Ensure unique code
    $chk = sqlsrv_query($conn, "SELECT id FROM [dbo].[ve_boms] WHERE bom_code = ?", [$newCode]);
    if ($chk && sqlsrv_has_rows($chk)) {
        $newCode .= '-' . date('His');
    }

    sqlsrv_begin_transaction($conn);
    try {
        $insSql = "
            INSERT INTO [dbo].[ve_boms] (
                bom_code, part_id, part_number, customer_code,
                ecn_version, ecn_reason, qc_status, is_locked, status, remarks
            ) OUTPUT INSERTED.id
            VALUES (?, ?, ?, ?, ?, ?, 'pending', 0, 'active', ?)
        ";
        $insStmt = sqlsrv_query($conn, $insSql, [
            $newCode, $src['part_id'], $src['part_number'], $src['customer_code'],
            $nextVer, $reason, $src['remarks']
        ]);
        if ($insStmt === false || !($newRow = sqlsrv_fetch_array($insStmt, SQLSRV_FETCH_ASSOC))) {
            throw new Exception('Failed to create ECN revision.');
        }
        $newBomId = (int)$newRow['id'];

        // Copy line items
        $copySql = "
            INSERT INTO [dbo].[ve_bom_items] (
                bom_id, line_no, item_code, item_name, item_category,
                mpn, cpn, designators, qty_per_pcb, uom, mount_side, remarks,
                alt_item_1, alt_item_2, alt_item_3, alt_item_4, alt_item_5, alt_item_6, alt_item_7,
                alt_mpn_1, alt_mpn_2, alt_mpn_3, alt_mpn_4, alt_mpn_5, alt_mpn_6, alt_mpn_7,
                alt_cpn_1, alt_cpn_2, alt_cpn_3, alt_cpn_4, alt_cpn_5, alt_cpn_6, alt_cpn_7
            )
            SELECT ?, line_no, item_code, item_name, item_category,
                   mpn, cpn, designators, qty_per_pcb, uom, mount_side, remarks,
                   alt_item_1, alt_item_2, alt_item_3, alt_item_4, alt_item_5, alt_item_6, alt_item_7,
                   alt_mpn_1, alt_mpn_2, alt_mpn_3, alt_mpn_4, alt_mpn_5, alt_mpn_6, alt_mpn_7,
                   alt_cpn_1, alt_cpn_2, alt_cpn_3, alt_cpn_4, alt_cpn_5, alt_cpn_6, alt_cpn_7
            FROM [dbo].[ve_bom_items]
            WHERE bom_id = ?
        ";
        sqlsrv_query($conn, $copySql, [$newBomId, $sourceId]);

        // Mark old BOM as superseded
        sqlsrv_query($conn, "UPDATE [dbo].[ve_boms] SET status = 'inactive', updated_at = GETDATE() WHERE id = ?", [$sourceId]);

        // Log on new BOM
        sqlsrv_query(
            $conn,
            "INSERT INTO [dbo].[ve_bom_ecn_logs] (bom_id, bom_code, ecn_version, action_type, change_summary, action_by) VALUES (?, ?, ?, 'NEW_ECN_REVISION', ?, ?)",
            [$newBomId, $newCode, $nextVer, "Branched from {$src['bom_code']} ({$src['ecn_version']}): {$reason}", $currentUser]
        );

        sqlsrv_commit($conn);
        echo json_encode([
            'status' => true,
            'message' => "New ECN Revision {$newCode} ({$nextVer}) created and unlocked for editing.",
            'new_id' => $newBomId
        ]);
    } catch (Exception $e) {
        sqlsrv_rollback($conn);
        http_response_code(500);
        echo json_encode(['status' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// --------------------------------------------------------------------------
// 8. POST: Delete BOM (Only if Unlocked)
// --------------------------------------------------------------------------
if ($action === 'delete') {
    $id = intval($_POST['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'BOM ID is required.']);
        exit;
    }

    $chk = sqlsrv_query($conn, "SELECT is_locked, bom_code FROM [dbo].[ve_boms] WHERE id = ?", [$id]);
    $row = $chk ? sqlsrv_fetch_array($chk, SQLSRV_FETCH_ASSOC) : null;
    if (!$row) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => 'BOM not found.']);
        exit;
    }
    if ((int)$row['is_locked'] === 1) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Cannot delete a QC Approved & Locked BOM.']);
        exit;
    }

    sqlsrv_query($conn, "DELETE FROM [dbo].[ve_bom_items] WHERE bom_id = ?", [$id]);
    sqlsrv_query($conn, "DELETE FROM [dbo].[ve_bom_ecn_logs] WHERE bom_id = ?", [$id]);
    sqlsrv_query($conn, "DELETE FROM [dbo].[ve_boms] WHERE id = ?", [$id]);

    echo json_encode(['status' => true, 'message' => "BOM {$row['bom_code']} deleted."]);
    exit;
}

// --------------------------------------------------------------------------
// 9. GET: Download Sample BOM Items CSV
// --------------------------------------------------------------------------
if ($action === 'sample_csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="viros_bom_items_template.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, [
        'Item Name', 'Designators', 'Qty Per PCB', 'Mount Side',
        'Alternate 1', 'Alternate 2', 'Alternate 3', 'Alternate 4', 'Alternate 5', 'Alternate 6', 'Alternate 7'
    ]);
    fputcsv($out, [
        'CMP-005', 'R1, R2, R5', '3', 'TOP',
        'CMP-001', '', '', '', '', '', ''
    ]);
    fputcsv($out, [
        'SAC305 Lead-Free Solder Paste Type 4', 'SMT Stencil', '0.0025', 'TOP',
        'SAC305 Lead-Free Solder Paste Type 4', '', '', '', '', '', ''
    ]);
    fclose($out);
    exit;
}

// Helper: Preload Item Master (ve_consumables) lookup maps
function loadConsumablesLookup($conn) {
    $byCode = [];
    $byName = [];
    $byMpn  = [];
    $byCpn  = [];
    $q = sqlsrv_query($conn, "SELECT consumable_code, consumable_name, item_category, category, uom, make_model, mpn, cpn FROM [dbo].[ve_consumables]");
    if ($q) {
        while ($ir = sqlsrv_fetch_array($q, SQLSRV_FETCH_ASSOC)) {
            $cKey   = strtolower(trim($ir['consumable_code'] ?? ''));
            $nKey   = preg_replace('/\s+/', ' ', strtolower(trim($ir['consumable_name'] ?? '')));
            $mpnKey = strtolower(trim($ir['mpn'] ?? ''));
            $mmKey  = strtolower(trim($ir['make_model'] ?? ''));
            $cpnKey = strtolower(trim($ir['cpn'] ?? ''));
            if ($cKey !== '') $byCode[$cKey] = $ir;
            if ($nKey !== '') $byName[$nKey] = $ir;
            if ($mpnKey !== '') $byMpn[$mpnKey] = $ir;
            if ($mmKey !== '' && !isset($byMpn[$mmKey])) $byMpn[$mmKey] = $ir;
            if ($cpnKey !== '') $byCpn[$cpnKey] = $ir;
        }
    }
    return [$byCode, $byName, $byMpn, $byCpn];
}

function resolveConsumableMaster($raw, $byCode, $byName, $byMpn, $byCpn) {
    $val = trim((string)$raw);
    if ($val === '') return null;
    $low  = strtolower($val);
    $norm = preg_replace('/\s+/', ' ', $low);
    if (isset($byCode[$low])) return $byCode[$low];
    if (isset($byMpn[$low]))  return $byMpn[$low];
    if (isset($byCpn[$low]))  return $byCpn[$low];
    if (isset($byName[$norm])) return $byName[$norm];
    return null;
}

// --------------------------------------------------------------------------
// 10. POST: Parse Uploaded CSV into BOM Line Items JSON
// --------------------------------------------------------------------------
if ($action === 'parse_csv') {
    if (!isset($_FILES['csv_file']) || $_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Please upload a valid CSV file.']);
        exit;
    }

    $handle = fopen($_FILES['csv_file']['tmp_name'], 'r');
    if (!$handle) {
        http_response_code(500);
        echo json_encode(['status' => false, 'message' => 'Unable to read CSV file.']);
        exit;
    }

    $headers = fgetcsv($handle);
    if (!$headers) {
        fclose($handle);
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'CSV file is empty.']);
        exit;
    }

    $colMap = [];
    foreach ($headers as $idx => $h) {
        $clean = strtolower(trim(preg_replace('/[\x{FEFF}]/u', '', $h)));
        if (in_array($clean, ['line', 'line no', 'sr', 'sr no'])) $colMap['line'] = $idx;
        elseif (in_array($clean, ['item code', 'item id', 'code', 'part code'])) $colMap['code'] = $idx;
        elseif (in_array($clean, ['item name', 'name', 'description', 'item description'])) $colMap['name'] = $idx;
        elseif (in_array($clean, ['category', 'type', 'item category'])) $colMap['cat'] = $idx;
        elseif (in_array($clean, ['mpn', 'mpn / spec', 'mpn/spec', 'spec', 'value', 'make/model', 'make / model'])) $colMap['mpn'] = $idx;
        elseif (in_array($clean, ['cpn', 'customerpartnumber', 'custpartno', 'customer part no', 'customer part number'])) $colMap['cpn'] = $idx;
        elseif (in_array($clean, ['designators', 'ref', 'refdes'])) $colMap['desig'] = $idx;
        elseif (in_array($clean, ['qty', 'qty per pcb', 'quantity'])) $colMap['qty'] = $idx;
        elseif (in_array($clean, ['uom', 'unit'])) $colMap['uom'] = $idx;
        elseif (in_array($clean, ['side', 'mount side'])) $colMap['side'] = $idx;
        elseif (in_array($clean, ['remarks', 'notes'])) $colMap['rem'] = $idx;
        elseif (preg_match('/^(?:alternate|alt)\s*([1-7])(?:\s*(?:code|id))?$/', $clean, $am)) $colMap['alt_' . $am[1]] = $idx;
        elseif (preg_match('/^(?:alternate|alt)\s*([1-7])\s*name$/', $clean, $amn)) $colMap['alt_name_' . $amn[1]] = $idx;
        elseif (preg_match('/^(?:alternate|alt)\s*([1-7])\s*(?:mpn|spec|make\/model|make)$/', $clean, $amm)) $colMap['alt_mpn_' . $amm[1]] = $idx;
        elseif (preg_match('/^(?:alternate|alt)\s*([1-7])\s*cpn$/', $clean, $amc)) $colMap['alt_cpn_' . $amc[1]] = $idx;
    }

    [$itemByCode, $itemByName, $itemByMpn, $itemByCpn] = loadConsumablesLookup($conn);

    $parsed = [];
    $lineCounter = 1;
    while (($row = fgetcsv($handle)) !== false) {
        if (count(array_filter($row, fn($v) => trim((string)$v) !== '')) === 0) continue;
        $code    = isset($colMap['code']) ? trim($row[$colMap['code']] ?? '') : '';
        $name    = isset($colMap['name']) ? trim($row[$colMap['name']] ?? '') : '';
        $mpnCell = isset($colMap['mpn']) ? trim($row[$colMap['mpn']] ?? '') : '';
        $cpnCell = isset($colMap['cpn']) ? trim($row[$colMap['cpn']] ?? '') : '';
        if ($code === '' && $name === '' && $mpnCell === '' && $cpnCell === '') continue;

        $masterItem = resolveConsumableMaster($code, $itemByCode, $itemByName, $itemByMpn, $itemByCpn)
            ?? resolveConsumableMaster($name, $itemByCode, $itemByName, $itemByMpn, $itemByCpn)
            ?? resolveConsumableMaster($mpnCell, $itemByCode, $itemByName, $itemByMpn, $itemByCpn)
            ?? resolveConsumableMaster($cpnCell, $itemByCode, $itemByName, $itemByMpn, $itemByCpn);

        if ($masterItem) {
            $code = trim($masterItem['consumable_code'] ?? $code);
            $name = trim($masterItem['consumable_name'] ?? $name);
        }
        $rawLabel = $name !== '' ? $name : ($code !== '' ? $code : ($mpnCell !== '' ? $mpnCell : $cpnCell));
        $itemError = $masterItem ? '' : ('Not found in Items Master: ' . $rawLabel);

        $catVal = isset($colMap['cat']) ? trim($row[$colMap['cat']] ?? '') : '';
        if ($catVal === '' && $masterItem) {
            $catVal = trim($masterItem['item_category'] ?? '') ?: trim($masterItem['category'] ?? '');
        }
        $mpnVal = isset($colMap['mpn']) ? trim($row[$colMap['mpn']] ?? '') : '';
        if ($mpnVal === '' && $masterItem) {
            $mpnVal = trim($masterItem['mpn'] ?? '') ?: trim($masterItem['make_model'] ?? '');
        }
        $cpnVal = isset($colMap['cpn']) ? trim($row[$colMap['cpn']] ?? '') : '';
        if ($cpnVal === '' && $masterItem) {
            $cpnVal = trim($masterItem['cpn'] ?? '');
        }
        $uomVal = isset($colMap['uom']) ? trim($row[$colMap['uom']] ?? '') : '';
        if ($uomVal === '' && $masterItem) {
            $uomVal = trim($masterItem['uom'] ?? '');
        }

        $sideRaw = isset($colMap['side']) && trim($row[$colMap['side']] ?? '') !== '' ? strtoupper(trim($row[$colMap['side']])) : 'TOP';
        if ($sideRaw === 'BOT') $sideRaw = 'BOTTOM';
        elseif ($sideRaw === 'TH' || $sideRaw === 'THT' || $sideRaw === 'MI') $sideRaw = 'MI / THT';

        $rowItem = [
            'line_no'       => isset($colMap['line']) && is_numeric($row[$colMap['line']] ?? '') ? intval($row[$colMap['line']]) : $lineCounter,
            'item_code'     => $code,
            'item_name'     => $name ?: $code,
            'item_error'    => $itemError,
            'item_category' => $catVal !== '' ? $catVal : 'Component',
            'mpn'           => $mpnVal,
            'cpn'           => $cpnVal,
            'designators'   => isset($colMap['desig']) ? trim($row[$colMap['desig']] ?? '') : '',
            'qty_per_pcb'   => isset($colMap['qty']) && is_numeric($row[$colMap['qty']] ?? '') ? floatval($row[$colMap['qty']]) : 1,
            'uom'           => $uomVal !== '' ? $uomVal : 'Nos',
            'mount_side'    => $sideRaw,
            'remarks'       => isset($colMap['rem']) ? trim($row[$colMap['rem']] ?? '') : ''
        ];
        for ($a = 1; $a <= 7; $a++) {
            $altRaw     = isset($colMap["alt_{$a}"]) ? trim($row[$colMap["alt_{$a}"]] ?? '') : '';
            $altNameRaw = isset($colMap["alt_name_{$a}"]) ? trim($row[$colMap["alt_name_{$a}"]] ?? '') : '';
            $altMpnVal  = isset($colMap["alt_mpn_{$a}"]) ? trim($row[$colMap["alt_mpn_{$a}"]] ?? '') : '';
            $altCpnVal  = isset($colMap["alt_cpn_{$a}"]) ? trim($row[$colMap["alt_cpn_{$a}"]] ?? '') : '';
            if ($altRaw === '' && $altNameRaw !== '') $altRaw = $altNameRaw;
            $altErr = '';

            $mAlt = resolveConsumableMaster($altRaw, $itemByCode, $itemByName, $itemByMpn, $itemByCpn)
                ?? resolveConsumableMaster($altMpnVal, $itemByCode, $itemByName, $itemByMpn, $itemByCpn)
                ?? resolveConsumableMaster($altCpnVal, $itemByCode, $itemByName, $itemByMpn, $itemByCpn);

            if ($mAlt) {
                $altRaw = trim($mAlt['consumable_code'] ?? $altRaw);
                if ($altMpnVal === '') $altMpnVal = trim($mAlt['mpn'] ?? '') ?: trim($mAlt['make_model'] ?? '');
                if ($altCpnVal === '') $altCpnVal = trim($mAlt['cpn'] ?? '');
            } elseif ($altRaw !== '' || $altMpnVal !== '' || $altCpnVal !== '') {
                $altErr = 'Not found in Items Master: ' . ($altRaw !== '' ? $altRaw : ($altMpnVal !== '' ? $altMpnVal : $altCpnVal));
            }
            $rowItem["alt_item_{$a}"]  = $altRaw;
            $rowItem["alt_mpn_{$a}"]   = $altMpnVal;
            $rowItem["alt_cpn_{$a}"]   = $altCpnVal;
            $rowItem["alt_error_{$a}"] = $altErr;
        }
        $parsed[] = $rowItem;
        $lineCounter++;
    }
    fclose($handle);

    if (empty($parsed)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'No valid BOM line items found in CSV.']);
        exit;
    }

    echo json_encode(['status' => true, 'items' => $parsed, 'count' => count($parsed)]);
    exit;
}

// --------------------------------------------------------------------------
// 11. GET: Download Sample BOM Master Import CSV
// --------------------------------------------------------------------------
if ($action === 'import_sample_csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="bom_import_sample.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, [
        'BOM Code', 'Part Number', 'Motherboard Name', 'Item Code', 'Item Name', 'Category',
        'MPN / Spec', 'Designators', 'Qty Per PCB', 'UOM', 'Mount Side',
        'Alternate 1', 'Alternate 1 MPN', 'Alternate 2', 'Alternate 2 MPN',
        'Alternate 3', 'Alternate 3 MPN', 'Alternate 4', 'Alternate 4 MPN',
        'Alternate 5', 'Alternate 5 MPN', 'Alternate 6', 'Alternate 6 MPN',
        'Alternate 7', 'Alternate 7 MPN', 'Remarks'
    ]);
    fputcsv($out, [
        '', 'SLDC6-106SA-00', 'DCDC Ver D M3', 'CMP-001', '', '',
        '', 'R1, R2', '2', '', 'TOP',
        'CMP-002', '', '', '',
        '', '', '', '',
        '', '', '', '',
        '', '', 'Auto-fills Name/Category/UOM/MPN from Item Code'
    ]);
    fputcsv($out, [
        '', 'SLDC6-106SA-00', 'DCDC Ver D M3', 'CNS-001', 'Solder Paste SAC305', 'Consumable',
        'OM-338', 'SMT Stencil', '0.0025', 'Kg', 'TOP',
        '', '', '', '',
        '', '', '', '',
        '', '', '', '',
        '', '', 'Second line item of same BOM'
    ]);
    fclose($out);
    exit;
}

// --------------------------------------------------------------------------
// 12. POST: Bulk Import BOMs from CSV
// --------------------------------------------------------------------------
if ($action === 'import') {
    if (!isset($_FILES['csv_file']) || $_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Please upload a valid CSV file.']);
        exit;
    }

    $handle = fopen($_FILES['csv_file']['tmp_name'], 'r');
    if (!$handle) {
        http_response_code(500);
        echo json_encode(['status' => false, 'message' => 'Unable to read CSV file.']);
        exit;
    }

    $headers = fgetcsv($handle);
    if (!$headers) {
        fclose($handle);
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'CSV file is empty.']);
        exit;
    }

    $colMap = [];
    foreach ($headers as $idx => $h) {
        $clean = strtolower(trim(preg_replace('/[\x{FEFF}]/u', '', $h)));
        if (in_array($clean, ['part number', 'part no', 'part', 'part id'])) $colMap['part'] = $idx;
        elseif (in_array($clean, ['motherboard name', 'motherboard', 'board name', 'board'])) $colMap['motherboard'] = $idx;
        elseif (in_array($clean, ['bom code', 'bom'])) $colMap['bom_code'] = $idx;
        elseif (in_array($clean, ['ecn version', 'ecn', 'version', 'rev'])) $colMap['ecn'] = $idx;
        elseif (in_array($clean, ['item type', 'kind', 'item kind'])) $colMap['kind'] = $idx;
        elseif (in_array($clean, ['item code', 'item id', 'code'])) $colMap['code'] = $idx;
        elseif (in_array($clean, ['item name', 'name', 'description', 'item description'])) $colMap['name'] = $idx;
        elseif (in_array($clean, ['category', 'type', 'item category'])) $colMap['cat'] = $idx;
        elseif (in_array($clean, ['mpn', 'mpn / spec', 'mpn/spec', 'spec', 'value', 'make/model', 'make / model'])) $colMap['mpn'] = $idx;
        elseif (in_array($clean, ['cpn', 'customerpartnumber', 'custpartno', 'customer part no', 'customer part number'])) $colMap['cpn'] = $idx;
        elseif (in_array($clean, ['designators', 'ref', 'refdes'])) $colMap['desig'] = $idx;
        elseif (in_array($clean, ['qty', 'qty per pcb', 'quantity'])) $colMap['qty'] = $idx;
        elseif (in_array($clean, ['uom', 'unit'])) $colMap['uom'] = $idx;
        elseif (in_array($clean, ['side', 'mount side'])) $colMap['side'] = $idx;
        elseif (in_array($clean, ['remarks', 'notes'])) $colMap['rem'] = $idx;
        elseif (preg_match('/^(?:alternate|alt)\s*([1-7])(?:\s*(?:code|id))?$/', $clean, $am)) $colMap['alt_' . $am[1]] = $idx;
        elseif (preg_match('/^(?:alternate|alt)\s*([1-7])\s*name$/', $clean, $amn)) $colMap['alt_name_' . $amn[1]] = $idx;
        elseif (preg_match('/^(?:alternate|alt)\s*([1-7])\s*(?:mpn|spec|make\/model|make)$/', $clean, $amm)) $colMap['alt_mpn_' . $amm[1]] = $idx;
    }

    if (!isset($colMap['part'])) {
        fclose($handle);
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'CSV must contain a "Part Number" column.']);
        exit;
    }

    // Preload Item Master (ve_consumables) for auto-filling blank Item Name / Category / MPN / CPN / UOM
    [$itemByCode, $itemByName, $itemByMpn, $itemByCpn] = loadConsumablesLookup($conn);

    $groups = [];
    while (($row = fgetcsv($handle)) !== false) {
        if (count(array_filter($row, fn($v) => trim((string)$v) !== '')) === 0) continue;
        $partNum = trim($row[$colMap['part']] ?? '');
        $mbName  = isset($colMap['motherboard']) ? trim($row[$colMap['motherboard']] ?? '') : '';
        $code    = isset($colMap['code']) ? trim($row[$colMap['code']] ?? '') : '';
        $name    = isset($colMap['name']) ? trim($row[$colMap['name']] ?? '') : '';
        $mpnCell = isset($colMap['mpn']) ? trim($row[$colMap['mpn']] ?? '') : '';
        $cpnCell = isset($colMap['cpn']) ? trim($row[$colMap['cpn']] ?? '') : '';
        if ($partNum === '' || ($code === '' && $name === '' && $mpnCell === '' && $cpnCell === '')) continue;

        $masterItem = resolveConsumableMaster($code, $itemByCode, $itemByName, $itemByMpn, $itemByCpn)
            ?? resolveConsumableMaster($name, $itemByCode, $itemByName, $itemByMpn, $itemByCpn)
            ?? resolveConsumableMaster($mpnCell, $itemByCode, $itemByName, $itemByMpn, $itemByCpn)
            ?? resolveConsumableMaster($cpnCell, $itemByCode, $itemByName, $itemByMpn, $itemByCpn);

        if ($masterItem) {
            $code = trim($masterItem['consumable_code'] ?? $code);
            $name = trim($masterItem['consumable_name'] ?? $name);
        }

        $catVal = isset($colMap['cat']) ? trim($row[$colMap['cat']] ?? '') : '';
        if ($catVal === '' && $masterItem) {
            $catVal = trim($masterItem['item_category'] ?? '') ?: trim($masterItem['category'] ?? '');
        }
        $mpnVal = isset($colMap['mpn']) ? trim($row[$colMap['mpn']] ?? '') : '';
        if ($mpnVal === '' && $masterItem) {
            $mpnVal = trim($masterItem['mpn'] ?? '') ?: trim($masterItem['make_model'] ?? '');
        }
        $cpnVal = isset($colMap['cpn']) ? trim($row[$colMap['cpn']] ?? '') : '';
        if ($cpnVal === '' && $masterItem) {
            $cpnVal = trim($masterItem['cpn'] ?? '');
        }
        $uomVal = isset($colMap['uom']) ? trim($row[$colMap['uom']] ?? '') : '';
        if ($uomVal === '' && $masterItem) {
            $uomVal = trim($masterItem['uom'] ?? '');
        }

        $bomCode = isset($colMap['bom_code']) ? trim($row[$colMap['bom_code']] ?? '') : '';
        $ecn     = isset($colMap['ecn']) && trim($row[$colMap['ecn']] ?? '') !== '' ? trim($row[$colMap['ecn']]) : 'R0';
        $kindRaw = isset($colMap['kind']) ? strtolower(trim($row[$colMap['kind']] ?? '')) : 'bom';
        $kind    = ($kindRaw === 'related') ? 'related' : 'bom';

        $gKey = $partNum . '||' . strtolower($mbName) . '||' . $ecn . '||' . $bomCode;
        if (!isset($groups[$gKey])) {
            $groups[$gKey] = [
                'part_number'      => $partNum,
                'motherboard_name' => $mbName,
                'bom_code'         => $bomCode,
                'ecn_version'      => $ecn,
                'items'            => []
            ];
        }
        $sideRaw = isset($colMap['side']) && trim($row[$colMap['side']] ?? '') !== '' ? strtoupper(trim($row[$colMap['side']])) : 'TOP';
        if ($sideRaw === 'BOT') $sideRaw = 'BOTTOM';
        elseif ($sideRaw === 'TH' || $sideRaw === 'THT' || $sideRaw === 'MI') $sideRaw = 'MI / THT';
        $itemData = [
            'item_code'     => $code,
            'item_name'     => $name ?: $code,
            'item_category' => $catVal !== '' ? $catVal : 'Component',
            'item_kind'     => $kind,
            'mpn'           => $mpnVal,
            'cpn'           => $cpnVal,
            'designators'   => isset($colMap['desig']) ? trim($row[$colMap['desig']] ?? '') : '',
            'qty_per_pcb'   => isset($colMap['qty']) && is_numeric($row[$colMap['qty']] ?? '') ? floatval($row[$colMap['qty']]) : 1,
            'uom'           => $uomVal !== '' ? $uomVal : 'Nos',
            'mount_side'    => $sideRaw,
            'remarks'       => isset($colMap['rem']) ? trim($row[$colMap['rem']] ?? '') : ''
        ];
        for ($a = 1; $a <= 7; $a++) {
            $altRaw    = isset($colMap["alt_{$a}"]) ? trim($row[$colMap["alt_{$a}"]] ?? '') : '';
            $altMpnVal = isset($colMap["alt_mpn_{$a}"]) ? trim($row[$colMap["alt_mpn_{$a}"]] ?? '') : '';
            $altCpnVal = '';
            $mAlt = resolveConsumableMaster($altRaw, $itemByCode, $itemByName, $itemByMpn, $itemByCpn)
                ?? resolveConsumableMaster($altMpnVal, $itemByCode, $itemByName, $itemByMpn, $itemByCpn);
            if ($mAlt) {
                $altRaw = trim($mAlt['consumable_code'] ?? $altRaw);
                if ($altMpnVal === '') $altMpnVal = trim($mAlt['mpn'] ?? '') ?: trim($mAlt['make_model'] ?? '');
                $altCpnVal = trim($mAlt['cpn'] ?? '');
            }
            $itemData["alt_item_{$a}"] = $altRaw;
            $itemData["alt_mpn_{$a}"]  = $altMpnVal;
            $itemData["alt_cpn_{$a}"]  = $altCpnVal;
        }
        $groups[$gKey]['items'][] = $itemData;
    }
    fclose($handle);

    if (empty($groups)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'No valid BOM rows found in CSV.']);
        exit;
    }

    $imported = 0;
    $updated  = 0;
    $skipped  = 0;
    $errors   = [];

    $usedBomCodes = [];
    $maxBomNum = 0;
    $bcQ = sqlsrv_query($conn, "SELECT bom_code FROM [dbo].[ve_boms]");
    if ($bcQ) {
        while ($bcr = sqlsrv_fetch_array($bcQ, SQLSRV_FETCH_ASSOC)) {
            $bc = trim($bcr['bom_code'] ?? '');
            if ($bc !== '') {
                $usedBomCodes[strtolower($bc)] = true;
                if (preg_match('/^IEMS-BOM-(\d+)$/i', $bc, $bm)) {
                    $num = intval($bm[1]);
                    if ($num > $maxBomNum) $maxBomNum = $num;
                }
            }
        }
    }
    $csvAssignedBomCodes = [];

    sqlsrv_begin_transaction($conn);
    try {
        foreach ($groups as $g) {
            if ($g['motherboard_name'] !== '') {
                $pStmt = sqlsrv_query(
                    $conn,
                    "SELECT TOP 1 id, part_number, customer_code FROM [dbo].[ve_parts] WHERE part_number = ? AND LOWER(LTRIM(RTRIM(ISNULL(motherboard_name, '')))) = LOWER(?)",
                    [$g['part_number'], $g['motherboard_name']]
                );
                $partRow = $pStmt ? sqlsrv_fetch_array($pStmt, SQLSRV_FETCH_ASSOC) : null;
                if (!$partRow) {
                    $skipped++;
                    $errors[] = "Part + Motherboard not found: {$g['part_number']} ({$g['motherboard_name']})";
                    continue;
                }
            } else {
                $pStmt = sqlsrv_query($conn, "SELECT id, part_number, customer_code, motherboard_name FROM [dbo].[ve_parts] WHERE part_number = ?", [$g['part_number']]);
                $matchedParts = [];
                if ($pStmt) {
                    while ($pr = sqlsrv_fetch_array($pStmt, SQLSRV_FETCH_ASSOC)) {
                        $matchedParts[] = $pr;
                    }
                }
                if (count($matchedParts) === 0) {
                    $skipped++;
                    $errors[] = "Part not found: {$g['part_number']}";
                    continue;
                }
                if (count($matchedParts) > 1) {
                    $skipped++;
                    $errors[] = "Multiple boards exist for {$g['part_number']}; please specify Motherboard Name in CSV.";
                    continue;
                }
                $partRow = $matchedParts[0];
            }
            $partId       = (int)$partRow['id'];
            $partNumber   = $partRow['part_number'];
            $customerCode = $partRow['customer_code'];
            $ecnVersion   = $g['ecn_version'];
            $bomCode      = $g['bom_code'];

            $existing = null;
            if ($bomCode !== '') {
                $bcKey = strtolower($bomCode);
                if (isset($csvAssignedBomCodes[$bcKey])) {
                    $skipped++;
                    $errors[] = "Duplicate BOM Code in CSV: {$bomCode} (already used for {$csvAssignedBomCodes[$bcKey]}).";
                    continue;
                }
                $eStmt = sqlsrv_query($conn, "SELECT id, bom_code, part_id, part_number, is_locked FROM [dbo].[ve_boms] WHERE bom_code = ?", [$bomCode]);
                $existing = $eStmt ? sqlsrv_fetch_array($eStmt, SQLSRV_FETCH_ASSOC) : null;
                if ($existing && (int)$existing['part_id'] !== $partId) {
                    $skipped++;
                    $errors[] = "Duplicate BOM Code: {$bomCode} already exists for part {$existing['part_number']}.";
                    continue;
                }
                $csvAssignedBomCodes[$bcKey] = $partNumber . ($g['motherboard_name'] !== '' ? " ({$g['motherboard_name']})" : '');
            } else {
                $eStmt = sqlsrv_query($conn, "SELECT TOP 1 id, bom_code, is_locked FROM [dbo].[ve_boms] WHERE part_id = ? AND ecn_version = ?", [$partId, $ecnVersion]);
                $existing = $eStmt ? sqlsrv_fetch_array($eStmt, SQLSRV_FETCH_ASSOC) : null;
            }

            if ($existing) {
                if ((int)$existing['is_locked'] === 1) {
                    $skipped++;
                    $errors[] = "Locked BOM skipped: {$existing['bom_code']}";
                    continue;
                }
                $bomId   = (int)$existing['id'];
                $bomCode = $existing['bom_code'];
                sqlsrv_query($conn, "UPDATE [dbo].[ve_boms] SET qc_status = 'pending', updated_at = GETDATE() WHERE id = ?", [$bomId]);
                sqlsrv_query($conn, "DELETE FROM [dbo].[ve_bom_items] WHERE bom_id = ?", [$bomId]);
                $logAction  = 'UPDATED';
                $logSummary = "BOM updated via CSV import (" . count($g['items']) . " items).";
                $updated++;
            } else {
                if ($bomCode === '') {
                    do {
                        $maxBomNum++;
                        $bomCode = sprintf('IEMS-BOM-%03d', $maxBomNum);
                    } while (isset($usedBomCodes[strtolower($bomCode)]));
                }
                $usedBomCodes[strtolower($bomCode)] = true;
                $insStmt = sqlsrv_query(
                    $conn,
                    "INSERT INTO [dbo].[ve_boms] (bom_code, part_id, part_number, customer_code, ecn_version, ecn_reason, qc_status, is_locked, status, remarks) OUTPUT INSERTED.id VALUES (?, ?, ?, ?, ?, 'CSV Import', 'pending', 0, 'active', '')",
                    [$bomCode, $partId, $partNumber, $customerCode, $ecnVersion]
                );
                if ($insStmt === false || !($insRow = sqlsrv_fetch_array($insStmt, SQLSRV_FETCH_ASSOC))) {
                    throw new Exception("Failed to insert BOM {$bomCode}.");
                }
                $bomId      = (int)$insRow['id'];
                $logAction  = 'CREATED';
                $logSummary = "BOM created via CSV import (" . count($g['items']) . " items).";
                $imported++;
            }

            $itemSql = "INSERT INTO [dbo].[ve_bom_items] (bom_id, line_no, item_code, item_name, item_category, item_kind, mpn, cpn, designators, qty_per_pcb, uom, mount_side, remarks, alt_item_1, alt_item_2, alt_item_3, alt_item_4, alt_item_5, alt_item_6, alt_item_7, alt_mpn_1, alt_mpn_2, alt_mpn_3, alt_mpn_4, alt_mpn_5, alt_mpn_6, alt_mpn_7, alt_cpn_1, alt_cpn_2, alt_cpn_3, alt_cpn_4, alt_cpn_5, alt_cpn_6, alt_cpn_7) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            $lineNo  = 1;
            foreach ($g['items'] as $it) {
                $iStmt = sqlsrv_query($conn, $itemSql, [
                    $bomId, $lineNo++, $it['item_code'], $it['item_name'], $it['item_category'],
                    $it['item_kind'], $it['mpn'], $it['cpn'] ?? '', $it['designators'], $it['qty_per_pcb'],
                    $it['uom'], $it['mount_side'], $it['remarks'],
                    $it['alt_item_1'] ?? '', $it['alt_item_2'] ?? '', $it['alt_item_3'] ?? '',
                    $it['alt_item_4'] ?? '', $it['alt_item_5'] ?? '', $it['alt_item_6'] ?? '',
                    $it['alt_item_7'] ?? '',
                    $it['alt_mpn_1'] ?? '', $it['alt_mpn_2'] ?? '', $it['alt_mpn_3'] ?? '',
                    $it['alt_mpn_4'] ?? '', $it['alt_mpn_5'] ?? '', $it['alt_mpn_6'] ?? '',
                    $it['alt_mpn_7'] ?? '',
                    $it['alt_cpn_1'] ?? '', $it['alt_cpn_2'] ?? '', $it['alt_cpn_3'] ?? '',
                    $it['alt_cpn_4'] ?? '', $it['alt_cpn_5'] ?? '', $it['alt_cpn_6'] ?? '',
                    $it['alt_cpn_7'] ?? ''
                ]);
                if ($iStmt === false) {
                    throw new Exception("Failed to insert item {$it['item_code']} for {$bomCode}.");
                }
            }

            sqlsrv_query(
                $conn,
                "INSERT INTO [dbo].[ve_bom_ecn_logs] (bom_id, bom_code, ecn_version, action_type, change_summary, action_by) VALUES (?, ?, ?, ?, ?, ?)",
                [$bomId, $bomCode, $ecnVersion, $logAction, $logSummary, $currentUser]
            );
        }

        sqlsrv_commit($conn);
        echo json_encode([
            'status'   => true,
            'imported' => $imported,
            'updated'  => $updated,
            'skipped'  => $skipped,
            'errors'   => $errors,
            'message'  => "Import complete: {$imported} created, {$updated} updated" . ($skipped > 0 ? ", {$skipped} skipped." : ".")
        ]);
    } catch (Exception $e) {
        sqlsrv_rollback($conn);
        http_response_code(500);
        echo json_encode(['status' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// --------------------------------------------------------------------------
// 13. GET: Export BOMs with Full Line Items & Alternates CSV
// --------------------------------------------------------------------------
if ($action === 'export_csv') {
    $idsParam = trim($_GET['ids'] ?? '');
    $idList = [];
    if ($idsParam !== '') {
        foreach (explode(',', $idsParam) as $rawId) {
            $nid = intval(trim($rawId));
            if ($nid > 0) $idList[] = $nid;
        }
    }

    $whereSql = '';
    $params = [];
    if (!empty($idList)) {
        $placeholders = implode(',', array_fill(0, count($idList), '?'));
        $whereSql = "WHERE b.id IN ($placeholders)";
        $params = $idList;
    }

    $sql = "
        SELECT
            b.bom_code, b.part_number, ISNULL(p.motherboard_name, '') AS motherboard_name,
            ISNULL(p.part_name, '') AS part_name, ISNULL(c.customer_name, b.customer_code) AS customer_name,
            b.ecn_version, b.qc_status, b.status,
            bi.line_no, bi.item_code, bi.item_name, bi.item_category, bi.mpn, bi.cpn,
            bi.designators, bi.qty_per_pcb, bi.uom, bi.mount_side,
            bi.alt_item_1, bi.alt_mpn_1, bi.alt_cpn_1,
            bi.alt_item_2, bi.alt_mpn_2, bi.alt_cpn_2,
            bi.alt_item_3, bi.alt_mpn_3, bi.alt_cpn_3,
            bi.alt_item_4, bi.alt_mpn_4, bi.alt_cpn_4,
            bi.alt_item_5, bi.alt_mpn_5, bi.alt_cpn_5,
            bi.alt_item_6, bi.alt_mpn_6, bi.alt_cpn_6,
            bi.alt_item_7, bi.alt_mpn_7, bi.alt_cpn_7
        FROM [dbo].[ve_boms] b
        LEFT JOIN [dbo].[ve_parts] p ON b.part_id = p.id
        LEFT JOIN [dbo].[ve_customers] c ON b.customer_code = c.customer_code
        LEFT JOIN [dbo].[ve_bom_items] bi ON b.id = bi.bom_id
        {$whereSql}
        ORDER BY b.id DESC, bi.line_no ASC, bi.id ASC
    ";
    $stmt = sqlsrv_query($conn, $sql, $params);
    $rows = [];
    if ($stmt) {
        while ($r = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
            $rows[] = $r;
        }
    }

    $isSingleBom = (count($idList) === 1);
    $fileName = 'viros_boms_export_' . date('Y-m-d') . '.csv';
    if ($isSingleBom && !empty($rows[0]['bom_code'])) {
        $safeCode = preg_replace('/[^A-Za-z0-9_-]/', '_', $rows[0]['bom_code']);
        $fileName = $safeCode . '_' . date('Y-m-d') . '.csv';
    }

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $fileName . '"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");

    $itemHeaders = [
        'Line No', 'Item Code', 'Item Name', 'Category', 'MPN / Spec', 'CPN', 'Designators', 'Qty Per PCB', 'UOM', 'Mount Side',
        'Alternate 1', 'Alt 1 MPN', 'Alt 1 CPN',
        'Alternate 2', 'Alt 2 MPN', 'Alt 2 CPN',
        'Alternate 3', 'Alt 3 MPN', 'Alt 3 CPN',
        'Alternate 4', 'Alt 4 MPN', 'Alt 4 CPN',
        'Alternate 5', 'Alt 5 MPN', 'Alt 5 CPN',
        'Alternate 6', 'Alt 6 MPN', 'Alt 6 CPN',
        'Alternate 7', 'Alt 7 MPN', 'Alt 7 CPN'
    ];

    if ($isSingleBom) {
        if (!empty($rows)) {
            $first = $rows[0];
            fputcsv($out, ['BOM Code', 'Part Number', 'Motherboard Name', 'Part Name', 'Customer', 'ECN Version', 'QC Status', 'Status']);
            fputcsv($out, [
                $first['bom_code'], $first['part_number'], $first['motherboard_name'], $first['part_name'],
                $first['customer_name'], $first['ecn_version'], $first['qc_status'], $first['status']
            ]);
            fputcsv($out, []);
        }
        fputcsv($out, $itemHeaders);
        foreach ($rows as $r) {
            if (empty($r['line_no']) && empty($r['item_code']) && empty($r['item_name'])) continue;
            fputcsv($out, [
                $r['line_no'] ?? '', $r['item_code'] ?? '', $r['item_name'] ?? '', $r['item_category'] ?? '',
                $r['mpn'] ?? '', $r['cpn'] ?? '', $r['designators'] ?? '', $r['qty_per_pcb'] ?? '',
                $r['uom'] ?? '', $r['mount_side'] ?? '',
                $r['alt_item_1'] ?? '', $r['alt_mpn_1'] ?? '', $r['alt_cpn_1'] ?? '',
                $r['alt_item_2'] ?? '', $r['alt_mpn_2'] ?? '', $r['alt_cpn_2'] ?? '',
                $r['alt_item_3'] ?? '', $r['alt_mpn_3'] ?? '', $r['alt_cpn_3'] ?? '',
                $r['alt_item_4'] ?? '', $r['alt_mpn_4'] ?? '', $r['alt_cpn_4'] ?? '',
                $r['alt_item_5'] ?? '', $r['alt_mpn_5'] ?? '', $r['alt_cpn_5'] ?? '',
                $r['alt_item_6'] ?? '', $r['alt_mpn_6'] ?? '', $r['alt_cpn_6'] ?? '',
                $r['alt_item_7'] ?? '', $r['alt_mpn_7'] ?? '', $r['alt_cpn_7'] ?? ''
            ]);
        }
    } else {
        fputcsv($out, array_merge(
            ['BOM Code', 'Part Number', 'Motherboard Name', 'Part Name', 'Customer', 'ECN Version', 'QC Status', 'Status'],
            $itemHeaders
        ));
        foreach ($rows as $r) {
            fputcsv($out, [
                $r['bom_code'], $r['part_number'], $r['motherboard_name'], $r['part_name'], $r['customer_name'],
                $r['ecn_version'], $r['qc_status'], $r['status'],
                $r['line_no'] ?? '', $r['item_code'] ?? '', $r['item_name'] ?? '', $r['item_category'] ?? '',
                $r['mpn'] ?? '', $r['cpn'] ?? '', $r['designators'] ?? '', $r['qty_per_pcb'] ?? '',
                $r['uom'] ?? '', $r['mount_side'] ?? '',
                $r['alt_item_1'] ?? '', $r['alt_mpn_1'] ?? '', $r['alt_cpn_1'] ?? '',
                $r['alt_item_2'] ?? '', $r['alt_mpn_2'] ?? '', $r['alt_cpn_2'] ?? '',
                $r['alt_item_3'] ?? '', $r['alt_mpn_3'] ?? '', $r['alt_cpn_3'] ?? '',
                $r['alt_item_4'] ?? '', $r['alt_mpn_4'] ?? '', $r['alt_cpn_4'] ?? '',
                $r['alt_item_5'] ?? '', $r['alt_mpn_5'] ?? '', $r['alt_cpn_5'] ?? '',
                $r['alt_item_6'] ?? '', $r['alt_mpn_6'] ?? '', $r['alt_cpn_6'] ?? '',
                $r['alt_item_7'] ?? '', $r['alt_mpn_7'] ?? '', $r['alt_cpn_7'] ?? ''
            ]);
        }
    }
    fclose($out);
    exit;
}

echo json_encode(['status' => false, 'message' => 'Invalid API action.']);
