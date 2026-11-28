<?php
/**
 * iEMS - Pre-Dispatch Inspection (PDI) API
 * File: viros_api/viros_pdi.php
 */

if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

header('Content-Type: application/json; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');

require_once __DIR__ . '/../viros_config/viros_db.php';

// Ensure ve_pdi_inspections table exists
sqlsrv_query($conn, "
IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 've_pdi_inspections')
BEGIN
    CREATE TABLE [dbo].[ve_pdi_inspections] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [pdi_no] VARCHAR(40) NOT NULL,
        [pdi_date] DATE NOT NULL,
        [req_id] INT NOT NULL,
        [req_no] VARCHAR(40) NOT NULL,
        [po_id] INT NULL,
        [po_number] VARCHAR(50) NULL,
        [part_number] VARCHAR(100) NOT NULL,
        [customer_code] VARCHAR(50) NOT NULL,
        [available_qty] DECIMAL(12,4) NOT NULL DEFAULT 0,
        [passed_qty] DECIMAL(12,4) NOT NULL DEFAULT 0,
        [rejected_qty] DECIMAL(12,4) NOT NULL DEFAULT 0,
        [visual_check] VARCHAR(30) DEFAULT 'OK',
        [functional_check] VARCHAR(30) DEFAULT 'OK',
        [solder_joint_check] VARCHAR(30) DEFAULT 'OK',
        [inspector_name] VARCHAR(100) NULL,
        [rej_reason] VARCHAR(255) NULL,
        [remarks] NVARCHAR(500) NULL,
        [created_by] VARCHAR(100) NULL,
        [created_at] DATETIME DEFAULT GETDATE()
    )
END
");

$action = $_GET['action'] ?? $_POST['action'] ?? '';
$currentUser = $_SESSION['user_name'] ?? $_SESSION['full_name'] ?? $_SESSION['username'] ?? 'QC Inspector';

function getJobPdiEligibility($conn, $reqId) {
    $rStmt = sqlsrv_query($conn, "
        SELECT r.*, CONVERT(VARCHAR(10), r.req_date, 120) AS req_date_str,
               c.customer_name, b.part_id, p.part_name
        FROM [dbo].[ve_rm_requisitions] r
        LEFT JOIN [dbo].[ve_customers] c ON r.customer_code = c.customer_code
        LEFT JOIN [dbo].[ve_boms] b ON r.bom_id = b.id
        LEFT JOIN [dbo].[ve_parts] p ON b.part_id = p.id
        WHERE r.id = ?
    ", [$reqId]);
    $job = $rStmt ? sqlsrv_fetch_array($rStmt, SQLSRV_FETCH_ASSOC) : null;
    if (!$job) return null;

    $partId = intval($job['part_id'] ?? 0);
    $mesFinalOk = 0.0;
    if ($partId > 0) {
        $lastStmt = sqlsrv_query($conn, "SELECT TOP 1 process_code FROM [dbo].[ve_part_processes] WHERE part_id = ? ORDER BY sequence_order DESC, id DESC", [$partId]);
        $lastProc = $lastStmt ? sqlsrv_fetch_array($lastStmt, SQLSRV_FETCH_ASSOC) : null;
        if ($lastProc) {
            $pc = $lastProc['process_code'];
            $sumStmt = sqlsrv_query($conn, "
                SELECT
                    ISNULL((SELECT SUM(ok_qty) FROM [dbo].[ve_production_logs] WHERE req_id = ? AND process_code = ?), 0)
                    + ISNULL((SELECT SUM(rework_ok_qty) FROM [dbo].[ve_rework_logs] WHERE req_id = ? AND process_code = ?), 0) AS final_ok
            ", [$reqId, $pc, $reqId, $pc]);
            if ($sumStmt && $sr = sqlsrv_fetch_array($sumStmt, SQLSRV_FETCH_ASSOC)) {
                $mesFinalOk = floatval($sr['final_ok']);
            }
        }
    }

    $pdiStmt = sqlsrv_query($conn, "SELECT ISNULL(SUM(passed_qty + rejected_qty), 0) AS done_pdi FROM [dbo].[ve_pdi_inspections] WHERE req_id = ?", [$reqId]);
    $donePdi = ($pdiStmt && $pr = sqlsrv_fetch_array($pdiStmt, SQLSRV_FETCH_ASSOC)) ? floatval($pr['done_pdi']) : 0.0;

    $rwStmt = sqlsrv_query($conn, "
        SELECT
            ISNULL((SELECT SUM(rework_qty) FROM [dbo].[ve_production_logs] WHERE req_id = ?), 0)
            - ISNULL((SELECT SUM(rework_ok_qty + scrap_qty) FROM [dbo].[ve_rework_logs] WHERE req_id = ?), 0) AS pending_rw
    ", [$reqId, $reqId]);
    $pendingRw = ($rwStmt && $rr = sqlsrv_fetch_array($rwStmt, SQLSRV_FETCH_ASSOC)) ? max(0.0, floatval($rr['pending_rw'])) : 0.0;

    return [
        'job'             => $job,
        'mes_final_ok'    => $mesFinalOk,
        'already_pdi_qty' => $donePdi,
        'pending_pdi_qty' => max(0.0, $mesFinalOk - $donePdi),
        'pending_rework'  => $pendingRw
    ];
}

// 1. GET: Next PDI No
if ($action === 'next_code') {
    $stmt = sqlsrv_query($conn, "SELECT TOP 1 pdi_no FROM [dbo].[ve_pdi_inspections] WHERE pdi_no LIKE 'PDI-%' ORDER BY id DESC");
    $nextNum = 1;
    if ($stmt && $r = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
        if (preg_match('/PDI-(\d+)/', $r['pdi_no'], $m)) $nextNum = intval($m[1]) + 1;
    }
    echo json_encode(['status' => true, 'next_code' => sprintf('PDI-%03d', $nextNum)]);
    exit;
}

// 2. GET: Lookup Job Card for PDI Inspection
if ($action === 'lookup_jobcard') {
    $code = trim($_GET['code'] ?? '');
    if ($code === '') {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Please scan or enter Job Card / Req No.']);
        exit;
    }

    $rStmt = sqlsrv_query($conn, "SELECT id FROM [dbo].[ve_rm_requisitions] WHERE UPPER(req_no) = UPPER(?)", [$code]);
    $row = $rStmt ? sqlsrv_fetch_array($rStmt, SQLSRV_FETCH_ASSOC) : null;
    if (!$row) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => "Job Card '{$code}' not found."]);
        exit;
    }

    $elig = getJobPdiEligibility($conn, (int)$row['id']);
    if ($elig['pending_rework'] > 0.0001) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => "PDI Blocked: {$elig['pending_rework']} PCB(s) are still pending Rework for {$elig['job']['req_no']}. Complete Rework/Scrap first."]);
        exit;
    }
    if ($elig['mes_final_ok'] <= 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => "No completed MES final-stage OK PCBs found for {$code}."]);
        exit;
    }
    if ($elig['pending_pdi_qty'] <= 0.0001) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => "All {$elig['mes_final_ok']} MES OK PCBs for {$code} are already PDI inspected."]);
        exit;
    }

    echo json_encode(['status' => true, 'data' => $elig]);
    exit;
}

// 3. GET: Single PDI Inspection Record (for View & Certificate Print)
if ($action === 'get') {
    $id = intval($_GET['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'PDI ID required.']);
        exit;
    }
    $stmt = sqlsrv_query($conn, "
        SELECT q.*, CONVERT(VARCHAR(10), q.pdi_date, 120) AS pdi_date_str,
               c.customer_name, p.part_name
        FROM [dbo].[ve_pdi_inspections] q
        LEFT JOIN [dbo].[ve_customers] c ON q.customer_code = c.customer_code
        LEFT JOIN [dbo].[ve_rm_requisitions] r ON q.req_id = r.id
        LEFT JOIN [dbo].[ve_boms] b ON r.bom_id = b.id
        LEFT JOIN [dbo].[ve_parts] p ON b.part_id = p.id
        WHERE q.id = ?
    ", [$id]);
    $row = $stmt ? sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC) : null;
    if (!$row) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => 'PDI record not found.']);
        exit;
    }
    echo json_encode(['status' => true, 'data' => $row]);
    exit;
}

// 4. POST: Save PDI Inspection
if ($action === 'save') {
    $pdiNo           = trim($_POST['pdiNo'] ?? '');
    $pdiDate         = trim($_POST['pdiDate'] ?? date('Y-m-d'));
    $reqId           = intval($_POST['req_id'] ?? 0);
    $passedQty       = floatval($_POST['passed_qty'] ?? 0);
    $rejectedQty     = floatval($_POST['rejected_qty'] ?? 0);
    $visualCheck     = trim($_POST['visual_check'] ?? 'OK');
    $functionalCheck = trim($_POST['functional_check'] ?? 'OK');
    $solderCheck     = trim($_POST['solder_joint_check'] ?? 'OK');
    $inspectorName   = trim($_POST['inspector_name'] ?? $currentUser);
    $rejReason       = trim($_POST['rej_reason'] ?? '');
    $remarks         = trim($_POST['remarks'] ?? '');

    if ($reqId <= 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Job Card is required.']);
        exit;
    }
    if ($passedQty < 0 || $rejectedQty < 0 || ($passedQty + $rejectedQty) <= 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Enter valid PDI Passed or Rejected Qty (> 0).']);
        exit;
    }

    if ($pdiNo === '') {
        $stmt = sqlsrv_query($conn, "SELECT TOP 1 pdi_no FROM [dbo].[ve_pdi_inspections] WHERE pdi_no LIKE 'PDI-%' ORDER BY id DESC");
        $nextNum = 1;
        if ($stmt && $r = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
            if (preg_match('/PDI-(\d+)/', $r['pdi_no'], $m)) $nextNum = intval($m[1]) + 1;
        }
        $pdiNo = sprintf('PDI-%03d', $nextNum);
    }

    sqlsrv_begin_transaction($conn);
    try {
        $dup = sqlsrv_query($conn, "SELECT id FROM [dbo].[ve_pdi_inspections] WHERE pdi_no = ?", [$pdiNo]);
        if ($dup && sqlsrv_has_rows($dup)) {
            throw new Exception("Duplicate PDI No: {$pdiNo}.");
        }

        $elig = getJobPdiEligibility($conn, $reqId);
        if (!$elig) throw new Exception('Job Card not found.');
        if ($elig['pending_rework'] > 0.0001) {
            throw new Exception("PDI Blocked: {$elig['pending_rework']} PCB(s) are still pending Rework for {$elig['job']['req_no']}. Complete Rework/Scrap first.");
        }
        $pending = $elig['pending_pdi_qty'];
        if ($passedQty + $rejectedQty > $pending + 0.0001) {
            throw new Exception("Over-Inspection Error: Only {$pending} PCBs pending PDI for {$elig['job']['req_no']}.");
        }

        $job = $elig['job'];
        $ins = sqlsrv_query($conn, "
            INSERT INTO [dbo].[ve_pdi_inspections] (
                pdi_no, pdi_date, req_id, req_no, po_id, po_number,
                part_number, customer_code, available_qty, passed_qty, rejected_qty,
                visual_check, functional_check, solder_joint_check,
                inspector_name, rej_reason, remarks, created_by
            ) OUTPUT INSERTED.id
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ", [
            $pdiNo, $pdiDate, $reqId, $job['req_no'], $job['po_id'], $job['po_number'],
            $job['part_number'], $job['customer_code'], $pending, $passedQty, $rejectedQty,
            $visualCheck, $functionalCheck, $solderCheck,
            $inspectorName, $rejReason, $remarks, $currentUser
        ]);
        if ($ins === false || !($newRow = sqlsrv_fetch_array($ins, SQLSRV_FETCH_ASSOC))) {
            throw new Exception('Failed to save PDI Inspection.');
        }

        sqlsrv_commit($conn);
        echo json_encode([
            'status'  => true,
            'message' => "PDI {$pdiNo} saved: {$passedQty} Passed, {$rejectedQty} Rejected.",
            'id'      => (int)$newRow['id']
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
