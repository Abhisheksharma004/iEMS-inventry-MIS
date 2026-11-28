<?php
/**
 * iEMS - MES Barcode Station & Floor Production Tracking API
 * File: viros_api/viros_mes.php
 */

if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

header('Content-Type: application/json; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');

require_once __DIR__ . '/../viros_config/viros_db.php';

// Ensure ve_production_logs table exists
sqlsrv_query($conn, "
IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 've_production_logs')
BEGIN
    CREATE TABLE [dbo].[ve_production_logs] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [req_id] INT NOT NULL,
        [req_no] VARCHAR(40) NOT NULL,
        [po_id] INT NULL,
        [part_number] VARCHAR(100) NOT NULL,
        [customer_code] VARCHAR(50) NOT NULL,
        [target_floor] VARCHAR(60) NOT NULL,
        [sequence_order] INT NOT NULL DEFAULT 1,
        [stage] VARCHAR(30) NOT NULL,
        [process_code] VARCHAR(50) NOT NULL,
        [process_name] VARCHAR(150) NOT NULL,
        [ok_qty] DECIMAL(12,4) NOT NULL DEFAULT 0,
        [rej_qty] DECIMAL(12,4) NOT NULL DEFAULT 0,
        [shift_name] VARCHAR(30) DEFAULT 'Shift A',
        [operator_name] VARCHAR(100) NULL,
        [rej_reason] VARCHAR(255) NULL,
        [remarks] NVARCHAR(500) NULL,
        [logged_by] VARCHAR(100) NULL,
        [created_at] DATETIME DEFAULT GETDATE()
    )
END
");

// Ensure rework_qty column exists on ve_production_logs
sqlsrv_query($conn, "
IF COL_LENGTH('dbo.ve_production_logs', 'rework_qty') IS NULL
BEGIN
    ALTER TABLE [dbo].[ve_production_logs] ADD [rework_qty] DECIMAL(12,4) NOT NULL DEFAULT 0
END
");

// Ensure ve_rework_logs table exists
sqlsrv_query($conn, "
IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 've_rework_logs')
BEGIN
    CREATE TABLE [dbo].[ve_rework_logs] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [req_id] INT NOT NULL,
        [req_no] VARCHAR(40) NOT NULL,
        [po_id] INT NULL,
        [part_number] VARCHAR(100) NOT NULL,
        [customer_code] VARCHAR(50) NOT NULL,
        [stage] VARCHAR(30) NOT NULL,
        [process_code] VARCHAR(50) NOT NULL,
        [process_name] VARCHAR(150) NOT NULL,
        [rework_ok_qty] DECIMAL(12,4) NOT NULL DEFAULT 0,
        [scrap_qty] DECIMAL(12,4) NOT NULL DEFAULT 0,
        [action_notes] NVARCHAR(500) NULL,
        [operator_name] VARCHAR(100) NULL,
        [logged_by] VARCHAR(100) NULL,
        [created_at] DATETIME DEFAULT GETDATE()
    )
END
");

// Helper: Sync PO produced_qty from final process stage (OK + Rework OK)
function syncPoProducedQty($conn, $poId, $partId, $partNumber, $processCode) {
    if (empty($poId) || $partId <= 0) return;
    $maxStmt = sqlsrv_query($conn, "SELECT TOP 1 process_code FROM [dbo].[ve_part_processes] WHERE part_id = ? ORDER BY sequence_order DESC, id DESC", [$partId]);
    $lastProc = $maxStmt ? sqlsrv_fetch_array($maxStmt, SQLSRV_FETCH_ASSOC) : null;
    if ($lastProc && $lastProc['process_code'] === $processCode) {
        $poSumStmt = sqlsrv_query($conn, "
            SELECT
                ISNULL((SELECT SUM(ok_qty) FROM [dbo].[ve_production_logs] WHERE po_id = ? AND part_number = ? AND process_code = ?), 0)
                + ISNULL((SELECT SUM(rework_ok_qty) FROM [dbo].[ve_rework_logs] WHERE po_id = ? AND part_number = ? AND process_code = ?), 0) AS total_prod
        ", [(int)$poId, $partNumber, $processCode, (int)$poId, $partNumber, $processCode]);
        $totalProd = ($poSumStmt && $psr = sqlsrv_fetch_array($poSumStmt, SQLSRV_FETCH_ASSOC)) ? floatval($psr['total_prod']) : 0;
        sqlsrv_query($conn, "UPDATE [dbo].[ve_customer_po_items] SET produced_qty = ? WHERE po_id = ? AND part_number = ?", [$totalProd, (int)$poId, $partNumber]);
    }
}

$action = $_GET['action'] ?? $_POST['action'] ?? '';
$currentUser = $_SESSION['user_name'] ?? $_SESSION['full_name'] ?? $_SESSION['username'] ?? 'Operator';

// 1. GET: Lookup Job Card by Req No (or ID) + Process Stages & Logged Progress
if ($action === 'lookup_jobcard') {
    $code = trim($_GET['code'] ?? '');
    if ($code === '') {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Please scan or enter Job Card / Req No.']);
        exit;
    }

    $rStmt = sqlsrv_query($conn, "
        SELECT r.*, CONVERT(VARCHAR(10), r.req_date, 120) AS req_date_str,
               c.customer_name, b.part_id, p.part_name
        FROM [dbo].[ve_rm_requisitions] r
        LEFT JOIN [dbo].[ve_customers] c ON r.customer_code = c.customer_code
        LEFT JOIN [dbo].[ve_boms] b ON r.bom_id = b.id
        LEFT JOIN [dbo].[ve_parts] p ON b.part_id = p.id
        WHERE UPPER(r.req_no) = UPPER(?)
    ", [$code]);
    $job = $rStmt ? sqlsrv_fetch_array($rStmt, SQLSRV_FETCH_ASSOC) : null;

    if (!$job) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => "Job Card '{$code}' not found."]);
        exit;
    }
    if (strtolower($job['req_status'] ?? '') === 'pending_issue') {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => "Material not issued by Store yet for {$job['req_no']}."]);
        exit;
    }

    $reqId = (int)$job['id'];
    $partId = intval($job['part_id'] ?? 0);
    $targetQty = floatval($job['target_pcb_qty'] ?? 0);

    // Fetch cumulative logged OK / Rework / Rej per process_code
    $lStmt = sqlsrv_query($conn, "
        SELECT process_code, ISNULL(SUM(ok_qty), 0) AS total_ok, ISNULL(SUM(rework_qty), 0) AS total_rw, ISNULL(SUM(rej_qty), 0) AS total_rej
        FROM [dbo].[ve_production_logs]
        WHERE req_id = ?
        GROUP BY process_code
    ", [$reqId]);
    $loggedMap = [];
    while ($lStmt && $lr = sqlsrv_fetch_array($lStmt, SQLSRV_FETCH_ASSOC)) {
        $loggedMap[$lr['process_code']] = [
            'ok'  => floatval($lr['total_ok']),
            'rw'  => floatval($lr['total_rw']),
            'rej' => floatval($lr['total_rej'])
        ];
    }

    // Fetch cumulative rework OK / scrap per process_code
    $rwStmt = sqlsrv_query($conn, "
        SELECT process_code, ISNULL(SUM(rework_ok_qty), 0) AS rw_ok, ISNULL(SUM(scrap_qty), 0) AS rw_scrap
        FROM [dbo].[ve_rework_logs]
        WHERE req_id = ?
        GROUP BY process_code
    ", [$reqId]);
    $rwMap = [];
    while ($rwStmt && $rwr = sqlsrv_fetch_array($rwStmt, SQLSRV_FETCH_ASSOC)) {
        $rwMap[$rwr['process_code']] = [
            'rw_ok'    => floatval($rwr['rw_ok']),
            'rw_scrap' => floatval($rwr['rw_scrap'])
        ];
    }

    $stages = [];
    if ($partId > 0) {
        $pStmt = sqlsrv_query($conn, "
            SELECT sequence_order, stage, process_code, process_name, is_mandatory, requires_scan
            FROM [dbo].[ve_part_processes]
            WHERE part_id = ?
            ORDER BY sequence_order ASC, id ASC
        ", [$partId]);
        $prevStageOk = $targetQty;
        $idx = 0;
        while ($pStmt && $pr = sqlsrv_fetch_array($pStmt, SQLSRV_FETCH_ASSOC)) {
            $pc = $pr['process_code'];
            $rawOk   = $loggedMap[$pc]['ok'] ?? 0;
            $rawRw   = $loggedMap[$pc]['rw'] ?? 0;
            $rawRej  = $loggedMap[$pc]['rej'] ?? 0;
            $rwOk    = $rwMap[$pc]['rw_ok'] ?? 0;
            $rwScrap = $rwMap[$pc]['rw_scrap'] ?? 0;

            $effOk      = $rawOk + $rwOk;
            $pendingRew = max(0, $rawRw - $rwOk - $rwScrap);
            $stageInput = ($idx === 0) ? $targetQty : $prevStageOk;
            $doneUnits  = $rawOk + $rawRw + $rawRej;
            $rem        = max(0, $stageInput - $doneUnits);

            $stages[] = [
                'sequence_order' => (int)$pr['sequence_order'],
                'stage'          => $pr['stage'],
                'process_code'   => $pc,
                'process_name'   => $pr['process_name'],
                'stage_input'    => $stageInput,
                'logged_ok'      => $effOk,
                'logged_rw'      => $rawRw,
                'logged_rej'     => $rawRej,
                'pending_rework' => $pendingRew,
                'scrapped_qty'   => $rawRej + $rwScrap,
                'remaining_qty'  => $rem
            ];
            $prevStageOk = $effOk;
            $idx++;
        }
    }

    echo json_encode([
        'status' => true,
        'data'   => ['job' => $job, 'stages' => $stages]
    ]);
    exit;
}

// 2. POST: Log Production Stage OK & Rejection Qty
if ($action === 'log_stage') {
    $reqId        = intval($_POST['req_id'] ?? 0);
    $processCode  = trim($_POST['process_code'] ?? '');
    $okQty        = floatval($_POST['ok_qty'] ?? 0);
    $reworkQty    = floatval($_POST['rework_qty'] ?? 0);
    $rejQty       = floatval($_POST['rej_qty'] ?? 0);
    $shiftName    = trim($_POST['shift_name'] ?? 'Shift A');
    $operatorName = trim($_POST['operator_name'] ?? $currentUser);
    $rejReason    = trim($_POST['rej_reason'] ?? '');
    $remarks      = trim($_POST['remarks'] ?? '');

    if ($reqId <= 0 || $processCode === '') {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Job Card and Process Stage are required.']);
        exit;
    }
    if ($okQty < 0 || $reworkQty < 0 || $rejQty < 0 || ($okQty + $reworkQty + $rejQty) <= 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Enter valid OK, Rework, or Rejected Qty (> 0).']);
        exit;
    }

    sqlsrv_begin_transaction($conn);
    try {
        $rStmt = sqlsrv_query($conn, "
            SELECT r.*, b.part_id
            FROM [dbo].[ve_rm_requisitions] r
            LEFT JOIN [dbo].[ve_boms] b ON r.bom_id = b.id
            WHERE r.id = ?
        ", [$reqId]);
        $job = $rStmt ? sqlsrv_fetch_array($rStmt, SQLSRV_FETCH_ASSOC) : null;
        if (!$job) throw new Exception('Job Card not found.');
        if (strtolower($job['req_status'] ?? '') === 'pending_issue') {
            throw new Exception('Material not issued by Store yet.');
        }

        $partId = intval($job['part_id'] ?? 0);
        $pStmt = sqlsrv_query($conn, "
            SELECT sequence_order, stage, process_code, process_name
            FROM [dbo].[ve_part_processes]
            WHERE part_id = ? AND process_code = ?
        ", [$partId, $processCode]);
        $proc = $pStmt ? sqlsrv_fetch_array($pStmt, SQLSRV_FETCH_ASSOC) : null;
        if (!$proc) throw new Exception("Process '{$processCode}' not found in Part routing.");

        $targetQty = floatval($job['target_pcb_qty']);

        // Determine allowed input for this stage (first stage = targetQty, else previous stage's effective OK qty)
        $allProcsStmt = sqlsrv_query($conn, "SELECT process_code, process_name FROM [dbo].[ve_part_processes] WHERE part_id = ? ORDER BY sequence_order ASC, id ASC", [$partId]);
        $prevProc = null;
        $isFirst = true;
        while ($allProcsStmt && $ap = sqlsrv_fetch_array($allProcsStmt, SQLSRV_FETCH_ASSOC)) {
            if ($ap['process_code'] === $processCode) break;
            $prevProc = $ap;
            $isFirst = false;
        }
        $allowedInput = $targetQty;
        if (!$isFirst && $prevProc) {
            $prevSum = sqlsrv_query($conn, "
                SELECT
                    ISNULL((SELECT SUM(ok_qty) FROM [dbo].[ve_production_logs] WHERE req_id = ? AND process_code = ?), 0)
                    + ISNULL((SELECT SUM(rework_ok_qty) FROM [dbo].[ve_rework_logs] WHERE req_id = ? AND process_code = ?), 0) AS prev_ok
            ", [$reqId, $prevProc['process_code'], $reqId, $prevProc['process_code']]);
            $allowedInput = ($prevSum && $prRow = sqlsrv_fetch_array($prevSum, SQLSRV_FETCH_ASSOC)) ? floatval($prRow['prev_ok']) : 0;
        }

        $sumStmt = sqlsrv_query($conn, "
            SELECT ISNULL(SUM(ok_qty + rework_qty + rej_qty), 0) AS done_qty
            FROM [dbo].[ve_production_logs]
            WHERE req_id = ? AND process_code = ?
        ", [$reqId, $processCode]);
        $doneQty = ($sumStmt && $sr = sqlsrv_fetch_array($sumStmt, SQLSRV_FETCH_ASSOC)) ? floatval($sr['done_qty']) : 0;

        if ($doneQty + $okQty + $reworkQty + $rejQty > $allowedInput + 0.0001) {
            $rem = max(0, $allowedInput - $doneQty);
            throw new Exception("Over-Reporting Error: Only {$rem} PCBs available from previous stage for {$proc['process_name']}.");
        }

        $ins = sqlsrv_query($conn, "
            INSERT INTO [dbo].[ve_production_logs] (
                req_id, req_no, po_id, part_number, customer_code, target_floor,
                sequence_order, stage, process_code, process_name,
                ok_qty, rework_qty, rej_qty, shift_name, operator_name, rej_reason, remarks, logged_by
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ", [
            $reqId, $job['req_no'], $job['po_id'], $job['part_number'], $job['customer_code'], $job['target_floor'],
            (int)$proc['sequence_order'], $proc['stage'], $proc['process_code'], $proc['process_name'],
            $okQty, $reworkQty, $rejQty, $shiftName, $operatorName, $rejReason, $remarks, $currentUser
        ]);
        if ($ins === false) throw new Exception('Failed to save production log.');

        syncPoProducedQty($conn, $job['po_id'], $partId, $job['part_number'], $processCode);

        sqlsrv_commit($conn);
        echo json_encode([
            'status'  => true,
            'message' => "Logged {$okQty} OK / {$reworkQty} Rework / {$rejQty} Rejected at {$proc['process_name']} ({$job['req_no']})."
        ]);
    } catch (Exception $e) {
        sqlsrv_rollback($conn);
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// 3. POST: Log Rework Pass (OK) & Final Scrap for Rejected PCBs
if ($action === 'log_rework') {
    $reqId        = intval($_POST['req_id'] ?? 0);
    $processCode  = trim($_POST['process_code'] ?? '');
    $reworkOkQty  = floatval($_POST['rework_ok_qty'] ?? 0);
    $scrapQty     = floatval($_POST['scrap_qty'] ?? 0);
    $operatorName = trim($_POST['operator_name'] ?? $currentUser);
    $notes        = trim($_POST['action_notes'] ?? '');

    if ($reqId <= 0 || $processCode === '') {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Job Card and Stage are required.']);
        exit;
    }
    if ($reworkOkQty < 0 || $scrapQty < 0 || ($reworkOkQty + $scrapQty) <= 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Enter Rework OK Qty or Scrap Qty > 0.']);
        exit;
    }

    sqlsrv_begin_transaction($conn);
    try {
        $rStmt = sqlsrv_query($conn, "SELECT r.*, b.part_id FROM [dbo].[ve_rm_requisitions] r LEFT JOIN [dbo].[ve_boms] b ON r.bom_id = b.id WHERE r.id = ?", [$reqId]);
        $job = $rStmt ? sqlsrv_fetch_array($rStmt, SQLSRV_FETCH_ASSOC) : null;
        if (!$job) throw new Exception('Job Card not found.');

        $partId = intval($job['part_id'] ?? 0);
        $pStmt = sqlsrv_query($conn, "SELECT stage, process_code, process_name FROM [dbo].[ve_part_processes] WHERE part_id = ? AND process_code = ?", [$partId, $processCode]);
        $proc = $pStmt ? sqlsrv_fetch_array($pStmt, SQLSRV_FETCH_ASSOC) : null;
        if (!$proc) throw new Exception('Process stage not found.');

        $pendStmt = sqlsrv_query($conn, "
            SELECT
                ISNULL((SELECT SUM(rework_qty) FROM [dbo].[ve_production_logs] WHERE req_id = ? AND process_code = ?), 0)
                - ISNULL((SELECT SUM(rework_ok_qty + scrap_qty) FROM [dbo].[ve_rework_logs] WHERE req_id = ? AND process_code = ?), 0) AS pending_rw
        ", [$reqId, $processCode, $reqId, $processCode]);
        $pendingRw = ($pendStmt && $pr = sqlsrv_fetch_array($pendStmt, SQLSRV_FETCH_ASSOC)) ? max(0, floatval($pr['pending_rw'])) : 0;

        if ($reworkOkQty + $scrapQty > $pendingRw + 0.0001) {
            throw new Exception("Only {$pendingRw} rejected PCBs are pending rework at {$proc['process_name']}.");
        }

        $ins = sqlsrv_query($conn, "
            INSERT INTO [dbo].[ve_rework_logs] (
                req_id, req_no, po_id, part_number, customer_code,
                stage, process_code, process_name, rework_ok_qty, scrap_qty,
                action_notes, operator_name, logged_by
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ", [
            $reqId, $job['req_no'], $job['po_id'], $job['part_number'], $job['customer_code'],
            $proc['stage'], $proc['process_code'], $proc['process_name'], $reworkOkQty, $scrapQty,
            $notes, $operatorName, $currentUser
        ]);
        if ($ins === false) throw new Exception('Failed to save rework log.');

        syncPoProducedQty($conn, $job['po_id'], $partId, $job['part_number'], $processCode);

        sqlsrv_commit($conn);
        echo json_encode([
            'status'  => true,
            'message' => "Rework saved for {$proc['process_name']}: {$reworkOkQty} OK, {$scrapQty} Scrap."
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
