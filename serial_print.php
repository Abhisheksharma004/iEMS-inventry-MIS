<?php
require_once 'viros_config/viros_db.php';

// Ensure ve_pcb_serials, ve_pcb_serial_items, and ve_printers tables exist
sqlsrv_query($conn, "
IF OBJECT_ID('dbo.ve_pcb_serials', 'U') IS NULL
CREATE TABLE [dbo].[ve_pcb_serials] (
    [id] INT IDENTITY(1,1) PRIMARY KEY,
    [batch_ref] VARCHAR(50) NOT NULL,
    [req_id] INT NULL,
    [req_no] VARCHAR(50) NULL,
    [part_number] VARCHAR(100) NOT NULL,
    [customer_code] VARCHAR(50) NULL,
    [serial_prefix] VARCHAR(60) NOT NULL,
    [start_seq] INT NOT NULL,
    [end_seq] INT NOT NULL,
    [qty] INT NOT NULL,
    [label_size] VARCHAR(30) NOT NULL DEFAULT '9x9',
    [code_type] VARCHAR(20) NOT NULL DEFAULT 'qr',
    [printed_by] NVARCHAR(100) NULL,
    [created_at] DATETIME NOT NULL DEFAULT GETDATE()
);
IF OBJECT_ID('dbo.ve_pcb_serial_items', 'U') IS NULL
CREATE TABLE [dbo].[ve_pcb_serial_items] (
    [id] INT IDENTITY(1,1) PRIMARY KEY,
    [batch_id] INT NOT NULL,
    [batch_ref] VARCHAR(50) NOT NULL,
    [req_id] INT NULL,
    [req_no] VARCHAR(50) NULL,
    [part_number] VARCHAR(100) NOT NULL,
    [customer_code] VARCHAR(50) NULL,
    [serial_no] VARCHAR(50) NOT NULL UNIQUE,
    [qr_payload] NVARCHAR(150) NOT NULL,
    [status] VARCHAR(30) NOT NULL DEFAULT 'printed',
    [printed_by] NVARCHAR(100) NULL,
    [created_at] DATETIME NOT NULL DEFAULT GETDATE()
);
IF OBJECT_ID('dbo.ve_printers', 'U') IS NULL
CREATE TABLE [dbo].[ve_printers] (
    [id] INT IDENTITY(1,1) PRIMARY KEY,
    [printer_name] NVARCHAR(100) NOT NULL,
    [printer_ip] VARCHAR(60) NOT NULL,
    [printer_port] INT NOT NULL DEFAULT 9100,
    [printer_lang] VARCHAR(20) NOT NULL DEFAULT 'ZPL',
    [dpi] INT NOT NULL DEFAULT 203,
    [is_default] BIT NOT NULL DEFAULT 1,
    [status] VARCHAR(20) NOT NULL DEFAULT 'active',
    [created_at] DATETIME NOT NULL DEFAULT GETDATE()
);
");

function buildSerialPrnPayload(array $serials, string $lang = 'ZPL', int $dpi = 203): string {
    $lang = strtoupper(trim($lang));
    $tplPath = __DIR__ . '/viros_labels/viros_pcblabel.txt';

    if ($lang === 'ZPL' && file_exists($tplPath)) {
        $tplRaw = trim((string)file_get_contents($tplPath));
        if ($tplRaw !== '' && strpos($tplRaw, '#QR_1#') !== false) {
            $lines = preg_split("/\r\n|\n|\r/", $tplRaw);
            $out = '';
            foreach (array_chunk($serials, 6) as $chunk) {
                $chunkLines = [];
                $skipNext = false;
                $totalLines = count($lines);
                for ($i = 0; $i < $totalLines; $i++) {
                    if ($skipNext) { $skipNext = false; continue; }
                    $line = $lines[$i];

                    // Check if this is a ^FT...^BQN line whose next line is an unused #QR_k#
                    if ($i + 1 < $totalLines && preg_match('/#QR_([1-6])#/', $lines[$i + 1], $qm)) {
                        $slot = intval($qm[1]);
                        if ($slot > count($chunk)) {
                            $skipNext = true;
                            continue;
                        }
                    }

                    // Skip unused #TEXT_k# or #QR_k# lines
                    if (preg_match('/#(?:TEXT|QR)_([1-6])#/', $line, $tm)) {
                        $slot = intval($tm[1]);
                        if ($slot > count($chunk)) continue;
                    }

                    // Replace active placeholders
                    for ($s = 1; $s <= count($chunk); $s++) {
                        $sn = trim((string)$chunk[$s - 1]);
                        $shortTxt = substr($sn, -4);
                        $line = str_replace(["#TEXT_{$s}#", "#QR_{$s}#"], [$shortTxt, $sn], $line);
                    }
                    $chunkLines[] = $line;
                }
                $out .= implode("\r\n", $chunkLines) . "\r\n";
            }
            return $out;
        }
    }

    // Fallback (TSPL or if ZPL template missing)
    if ($dpi >= 600) {
        $dots = 216; $mag = 8; $offset = 24;
    } elseif ($dpi >= 300) {
        $dots = 108; $mag = 4; $offset = 12;
    } else {
        $dots = 72; $mag = 3; $offset = 4;
    }

    $out = '';
    foreach ($serials as $sn) {
        $sn = trim((string)$sn);
        if ($sn === '') continue;
        if ($lang === 'TSPL') {
            $out .= "SIZE 9 mm,9 mm\r\n"
                  . "GAP 2 mm,0 mm\r\n"
                  . "DIRECTION 1\r\n"
                  . "CLS\r\n"
                  . "QRCODE {$offset},{$offset},M,{$mag},A,0,\"{$sn}\"\r\n"
                  . "PRINT 1,1\r\n";
        } else {
            $out .= "^XA\r\n"
                  . "^PW{$dots}\r\n"
                  . "^LL{$dots}\r\n"
                  . "^LH0,0\r\n"
                  . "^FO{$offset},{$offset}^BQN,2,{$mag}^FDQA,{$sn}^FS\r\n"
                  . "^XZ\r\n";
        }
    }
    return $out;
}

function sendRawToPrinterIp(string $ip, int $port, string $payload): array {
    $ip = trim($ip);
    if ($ip === '') return ['ok' => false, 'error' => 'Printer IP is empty.'];
    if ($port <= 0 || $port > 65535) $port = 9100;

    $fp = @fsockopen($ip, $port, $errno, $errstr, 4);
    if (!$fp) {
        return ['ok' => false, 'error' => "Cannot connect to {$ip}:{$port} ({$errstr} #{$errno})"];
    }
    stream_set_timeout($fp, 4);
    $total = strlen($payload);
    $written = 0;
    while ($written < $total) {
        $w = @fwrite($fp, substr($payload, $written));
        if ($w === false || $w === 0) break;
        $written += $w;
    }
    @fclose($fp);
    if ($written < $total) {
        return ['ok' => false, 'error' => "Incomplete write to {$ip}:{$port} ({$written}/{$total} bytes)."];
    }
    return ['ok' => true];
}

function getBatchSerialList($conn, int $batchId): array {
    $serials = [];
    $st = sqlsrv_query($conn, "SELECT serial_no FROM [dbo].[ve_pcb_serial_items] WHERE batch_id = ? ORDER BY id ASC", [$batchId]);
    while ($st && ($r = sqlsrv_fetch_array($st, SQLSRV_FETCH_ASSOC))) {
        $serials[] = $r['serial_no'];
    }
    if (empty($serials)) {
        $bSt = sqlsrv_query($conn, "SELECT serial_prefix, start_seq, end_seq FROM [dbo].[ve_pcb_serials] WHERE id = ?", [$batchId]);
        if ($bSt && ($br = sqlsrv_fetch_array($bSt, SQLSRV_FETCH_ASSOC))) {
            for ($s = (int)$br['start_seq']; $s <= (int)$br['end_seq']; $s++) {
                $serials[] = $br['serial_prefix'] . sprintf('%06d', $s);
            }
        }
    }
    return $serials;
}

// Download .PRN / .ZPL file endpoint
if (isset($_GET['download_prn']) && intval($_GET['batch_id'] ?? 0) > 0) {
    $batchId = intval($_GET['batch_id']);
    $lang = strtoupper(trim($_GET['lang'] ?? 'ZPL'));
    $dpi = intval($_GET['dpi'] ?? 203);
    $bSt = sqlsrv_query($conn, "SELECT batch_ref FROM [dbo].[ve_pcb_serials] WHERE id = ?", [$batchId]);
    $bRow = $bSt ? sqlsrv_fetch_array($bSt, SQLSRV_FETCH_ASSOC) : null;
    $batchRef = $bRow ? $bRow['batch_ref'] : ("SER-{$batchId}");
    $serials = getBatchSerialList($conn, $batchId);
    $prn = buildSerialPrnPayload($serials, $lang, $dpi);

    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . $batchRef . '_' . strtolower($lang) . '.prn"');
    echo $prn;
    exit;
}

// Handle AJAX API requests
if (isset($_GET['ajax']) && $_GET['ajax'] === '1') {
    if (session_status() === PHP_SESSION_NONE) @session_start();
    header('Content-Type: application/json; charset=UTF-8');
    $action = $_GET['action'] ?? $_POST['action'] ?? '';
    $currentUser = $_SESSION['user_name'] ?? $_SESSION['full_name'] ?? $_SESSION['username'] ?? 'Admin';

    if ($action === 'next_start') {
        $prefix = trim($_GET['prefix'] ?? '');
        $maxEnd = 0;
        if ($prefix !== '') {
            $st = sqlsrv_query($conn, "SELECT ISNULL(MAX(end_seq), 0) AS mx FROM [dbo].[ve_pcb_serials] WHERE serial_prefix = ?", [$prefix]);
            if ($st && ($r = sqlsrv_fetch_array($st, SQLSRV_FETCH_ASSOC))) {
                $maxEnd = (int)$r['mx'];
            }
        }
        echo json_encode(['status' => true, 'next_start' => $maxEnd + 1]);
        exit;
    }

    if ($action === 'save_printer' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $pId   = intval($_POST['printer_id'] ?? 0);
        $pName = trim($_POST['printer_name'] ?? '');
        $pIp   = trim($_POST['printer_ip'] ?? '');
        $pPort = intval($_POST['printer_port'] ?? 9100) ?: 9100;
        $pLang = strtoupper(trim($_POST['printer_lang'] ?? 'ZPL')) === 'TSPL' ? 'TSPL' : 'ZPL';
        $pDpi  = in_array(intval($_POST['dpi'] ?? 203), [203, 300, 600], true) ? intval($_POST['dpi']) : 203;
        $isDef = !empty($_POST['is_default']) ? 1 : 0;

        if ($pName === '' || $pIp === '') {
            http_response_code(400);
            echo json_encode(['status' => false, 'message' => 'Printer Name and IP Address are required.']);
            exit;
        }
        if ($isDef === 1) {
            sqlsrv_query($conn, "UPDATE [dbo].[ve_printers] SET is_default = 0");
        }
        if ($pId > 0) {
            sqlsrv_query($conn, "UPDATE [dbo].[ve_printers] SET printer_name=?, printer_ip=?, printer_port=?, printer_lang=?, dpi=?, is_default=? WHERE id=?", [
                $pName, $pIp, $pPort, $pLang, $pDpi, $isDef, $pId
            ]);
        } else {
            sqlsrv_query($conn, "INSERT INTO [dbo].[ve_printers] (printer_name, printer_ip, printer_port, printer_lang, dpi, is_default) VALUES (?, ?, ?, ?, ?, ?)", [
                $pName, $pIp, $pPort, $pLang, $pDpi, $isDef
            ]);
        }
        echo json_encode(['status' => true, 'message' => "Printer '{$pName}' ({$pIp}:{$pPort}) saved!"]);
        exit;
    }

    if ($action === 'delete_printer' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $pId = intval($_POST['id'] ?? 0);
        if ($pId > 0) sqlsrv_query($conn, "DELETE FROM [dbo].[ve_printers] WHERE id = ?", [$pId]);
        echo json_encode(['status' => true, 'message' => 'Printer removed.']);
        exit;
    }

    if ($action === 'get_items') {
        $batchId = intval($_GET['batch_id'] ?? 0);
        $items = [];
        if ($batchId > 0) {
            $st = sqlsrv_query($conn, "SELECT id, serial_no, qr_payload, status, CONVERT(VARCHAR(16), created_at, 120) AS created_str FROM [dbo].[ve_pcb_serial_items] WHERE batch_id = ? ORDER BY id ASC", [$batchId]);
            while ($st && ($r = sqlsrv_fetch_array($st, SQLSRV_FETCH_ASSOC))) {
                $items[] = $r;
            }
        }
        echo json_encode(['status' => true, 'data' => $items]);
        exit;
    }

    if ($action === 'reprint_ip' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $batchId   = intval($_POST['batch_id'] ?? 0);
        $printerId = intval($_POST['printer_id'] ?? 0);
        if ($batchId <= 0) {
            http_response_code(400);
            echo json_encode(['status' => false, 'message' => 'Invalid batch ID.']);
            exit;
        }
        $pSql = $printerId > 0
            ? "SELECT TOP 1 * FROM [dbo].[ve_printers] WHERE id = ?"
            : "SELECT TOP 1 * FROM [dbo].[ve_printers] WHERE status = 'active' ORDER BY is_default DESC, id DESC";
        $pSt = $printerId > 0 ? sqlsrv_query($conn, $pSql, [$printerId]) : sqlsrv_query($conn, $pSql);
        $printer = $pSt ? sqlsrv_fetch_array($pSt, SQLSRV_FETCH_ASSOC) : null;
        if (!$printer) {
            http_response_code(400);
            echo json_encode(['status' => false, 'message' => 'No Printer IP configured. Click "Printer IP Setup" first.']);
            exit;
        }
        $serials = getBatchSerialList($conn, $batchId);
        if (empty($serials)) {
            http_response_code(404);
            echo json_encode(['status' => false, 'message' => 'No serials found in this batch.']);
            exit;
        }
        $prn = buildSerialPrnPayload($serials, $printer['printer_lang'] ?? 'ZPL', intval($printer['dpi'] ?? 203));
        $send = sendRawToPrinterIp($printer['printer_ip'], intval($printer['printer_port']), $prn);
        if (!$send['ok']) {
            http_response_code(502);
            echo json_encode(['status' => false, 'message' => $send['error']]);
            exit;
        }
        echo json_encode(['status' => true, 'message' => count($serials) . " labels sent to {$printer['printer_name']} ({$printer['printer_ip']}:{$printer['printer_port']})!"]);
        exit;
    }

    if ($action === 'save' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $reqId      = !empty($_POST['req_id']) ? intval($_POST['req_id']) : null;
        $reqNo      = trim($_POST['req_no'] ?? '');
        $partNumber = trim($_POST['part_number'] ?? '');
        $custCode   = trim($_POST['customer_code'] ?? '');
        $prefix     = trim($_POST['serial_prefix'] ?? '');
        $startSeq   = max(1, intval($_POST['start_seq'] ?? 1));
        $qty        = max(1, min(2000, intval($_POST['qty'] ?? 1)));
        $labelSize  = trim($_POST['label_size'] ?? '9x9') ?: '9x9';
        $codeType   = trim($_POST['code_type'] ?? 'qr');
        $printerId  = intval($_POST['printer_id'] ?? 0);

        if ($partNumber === '' || $prefix === '') {
            http_response_code(400);
            echo json_encode(['status' => false, 'message' => 'Part Number and Serial Prefix are required.']);
            exit;
        }

        $endSeq = $startSeq + $qty - 1;
        $batchRef = 'SER-' . date('dmy') . '-001';
        $cntSt = sqlsrv_query($conn, "SELECT COUNT(*) AS c FROM [dbo].[ve_pcb_serials]");
        if ($cntSt && ($cr = sqlsrv_fetch_array($cntSt, SQLSRV_FETCH_ASSOC))) {
            $batchRef = 'SER-' . date('dmy') . '-' . sprintf('%03d', ((int)$cr['c']) + 1);
        }

        $generatedSerials = [];
        sqlsrv_begin_transaction($conn);
        try {
            $ins = sqlsrv_query($conn, "
                INSERT INTO [dbo].[ve_pcb_serials]
                    (batch_ref, req_id, req_no, part_number, customer_code, serial_prefix, start_seq, end_seq, qty, label_size, code_type, printed_by)
                OUTPUT INSERTED.id
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ", [$batchRef, $reqId, $reqNo ?: null, $partNumber, $custCode ?: null, $prefix, $startSeq, $endSeq, $qty, $labelSize, $codeType, $currentUser]);

            if ($ins === false || !($row = sqlsrv_fetch_array($ins, SQLSRV_FETCH_ASSOC))) {
                throw new Exception('Failed to save serial print batch.');
            }
            $batchId = (int)$row['id'];

            $itemSql = "
                INSERT INTO [dbo].[ve_pcb_serial_items]
                    (batch_id, batch_ref, req_id, req_no, part_number, customer_code, serial_no, qr_payload, status, printed_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'printed', ?)
            ";
            for ($i = 0; $i < $qty; $i++) {
                $sn = $prefix . sprintf('%06d', $startSeq + $i);
                $iSt = sqlsrv_query($conn, $itemSql, [
                    $batchId, $batchRef, $reqId, $reqNo ?: null, $partNumber, $custCode ?: null, $sn, $sn, $currentUser
                ]);
                if ($iSt === false) {
                    throw new Exception("Duplicate or invalid serial number: {$sn}");
                }
                $generatedSerials[] = $sn;
            }

            sqlsrv_commit($conn);
        } catch (Exception $e) {
            sqlsrv_rollback($conn);
            http_response_code(400);
            echo json_encode(['status' => false, 'message' => $e->getMessage()]);
            exit;
        }

        // Send directly to Printer IP if selected
        $printNote = "Saved {$qty} serials ({$prefix}" . sprintf('%06d', $startSeq) . " - {$prefix}" . sprintf('%06d', $endSeq) . ").";
        $printOk = true;
        if ($printerId > 0) {
            $pSt = sqlsrv_query($conn, "SELECT * FROM [dbo].[ve_printers] WHERE id = ?", [$printerId]);
            $printer = $pSt ? sqlsrv_fetch_array($pSt, SQLSRV_FETCH_ASSOC) : null;
            if ($printer) {
                $prn = buildSerialPrnPayload($generatedSerials, $printer['printer_lang'] ?? 'ZPL', intval($printer['dpi'] ?? 203));
                $send = sendRawToPrinterIp($printer['printer_ip'], intval($printer['printer_port']), $prn);
                if ($send['ok']) {
                    $printNote .= " Sent directly to {$printer['printer_name']} ({$printer['printer_ip']}:{$printer['printer_port']})!";
                } else {
                    $printOk = false;
                    $printNote .= " Printer error: {$send['error']} (Saved in DB — you can download .PRN or Reprint later.)";
                }
            }
        }

        echo json_encode([
            'status' => true,
            'print_ok' => $printOk,
            'id' => $batchId,
            'batch_ref' => $batchRef,
            'start_seq' => $startSeq,
            'end_seq' => $endSeq,
            'message' => $printNote
        ]);
        exit;
    }

    if ($action === 'delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $id = intval($_POST['id'] ?? 0);
        if ($id > 0) {
            sqlsrv_query($conn, "DELETE FROM [dbo].[ve_pcb_serial_items] WHERE batch_id = ?", [$id]);
            sqlsrv_query($conn, "DELETE FROM [dbo].[ve_pcb_serials] WHERE id = ?", [$id]);
        }
        echo json_encode(['status' => true, 'message' => 'Serial batch and all its QR rows deleted.']);
        exit;
    }

    echo json_encode(['status' => false, 'message' => 'Invalid action.']);
    exit;
}

$page_title = "Serial Print";
$extra_css  = ['viros_css/viros_customers.css'];

// Stats
$stRow = sqlsrv_fetch_array(sqlsrv_query($conn, "
    SELECT COUNT(*) AS total_batches,
           ISNULL(SUM(qty), 0) AS total_serials,
           ISNULL(SUM(CASE WHEN CAST(created_at AS DATE) = CAST(GETDATE() AS DATE) THEN qty ELSE 0 END), 0) AS today_serials
    FROM [dbo].[ve_pcb_serials]
"), SQLSRV_FETCH_ASSOC) ?: ['total_batches' => 0, 'total_serials' => 0, 'today_serials' => 0];

// Saved Printers
$printerStmt = sqlsrv_query($conn, "SELECT * FROM [dbo].[ve_printers] WHERE status = 'active' ORDER BY is_default DESC, id DESC");
$printersList = [];
while ($printerStmt && ($pr = sqlsrv_fetch_array($printerStmt, SQLSRV_FETCH_ASSOC))) {
    $printersList[] = $pr;
}

// History
$histStmt = sqlsrv_query($conn, "
    SELECT s.*, CONVERT(VARCHAR(16), s.created_at, 120) AS created_str, c.customer_name
    FROM [dbo].[ve_pcb_serials] s
    LEFT JOIN [dbo].[ve_customers] c ON s.customer_code = c.customer_code
    ORDER BY s.id DESC
");
$history = [];
while ($histStmt && ($r = sqlsrv_fetch_array($histStmt, SQLSRV_FETCH_ASSOC))) {
    $history[] = $r;
}

// Requisitions for quick select
$reqStmt = sqlsrv_query($conn, "
    SELECT r.id, r.req_no, r.part_number, r.customer_code, r.target_pcb_qty, c.customer_name
    FROM [dbo].[ve_rm_requisitions] r
    LEFT JOIN [dbo].[ve_customers] c ON r.customer_code = c.customer_code
    ORDER BY r.id DESC
");
$reqList = [];
while ($reqStmt && ($rr = sqlsrv_fetch_array($reqStmt, SQLSRV_FETCH_ASSOC))) {
    $reqList[] = $rr;
}

// Active Parts for manual select
$partStmt = sqlsrv_query($conn, "SELECT part_number, part_name, customer_code FROM [dbo].[ve_parts] WHERE status = 'active' ORDER BY part_number ASC");
$partsList = [];
while ($partStmt && ($pr = sqlsrv_fetch_array($partStmt, SQLSRV_FETCH_ASSOC))) {
    $partsList[] = $pr;
}

include_once 'viros_includes/viros_header.php';
?>
    <main class="erp-body">
        <div class="cust-page-container">

            <!-- 1. Top Action Bar -->
            <div class="cust-action-bar">
                <div class="cust-breadcrumb-wrap">
                    <a href="dashboard.php" class="cust-breadcrumb-link">Home</a>
                    <span class="cust-breadcrumb-separator">/</span>
                    <span class="cust-breadcrumb-link">Production</span>
                    <span class="cust-breadcrumb-separator">/</span>
                    <span class="cust-breadcrumb-current">PCB Serial Number Print (ZPL / PRN)</span>
                    <span class="cust-badge-count"><?= number_format((int)$stRow['total_serials']) ?> Serials</span>
                </div>
                <div class="cust-action-buttons">
                    <button type="button" class="cust-btn cust-btn-secondary" id="openPrinterModalBtn">Printer IP Setup (<?= count($printersList) ?>)</button>
                    <button type="button" class="cust-btn cust-btn-secondary" onclick="location.reload();">Refresh</button>
                    <button type="button" class="cust-btn cust-btn-primary" id="openSerialDrawerBtn">+ Print New Serials</button>
                </div>
            </div>

            <!-- 2. KPI Summary Ribbon -->
            <div class="cust-stats-grid" style="grid-template-columns: repeat(4, 1fr);">
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Total Serials Printed</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format((int)$stRow['total_serials']) ?></span>
                            <span class="cust-stat-badge badge-up">All Time</span>
                        </div>
                    </div>
                </div>
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Printed Today</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value" style="color: #1e40af;"><?= number_format((int)$stRow['today_serials']) ?></span>
                            <span class="cust-stat-badge badge-neutral">Today</span>
                        </div>
                    </div>
                </div>
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Print Batches</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format((int)$stRow['total_batches']) ?></span>
                            <span class="cust-stat-badge badge-neutral">Logs</span>
                        </div>
                    </div>
                </div>
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Default Printer IP</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value" style="font-size: 13px; font-family: monospace; color: <?= empty($printersList) ? '#dc2626' : '#16a34a' ?>;">
                                <?= !empty($printersList) ? htmlspecialchars($printersList[0]['printer_ip'] . ':' . $printersList[0]['printer_port']) : 'Not Set' ?>
                            </span>
                            <span class="cust-stat-badge badge-neutral"><?= !empty($printersList) ? htmlspecialchars($printersList[0]['printer_lang']) : 'Setup' ?></span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 3. History Table -->
            <div class="cust-table-card">
                <div class="cust-table-wrap">
                    <table class="cust-table" id="serialTable">
                        <thead>
                            <tr>
                                <th>Batch Ref</th>
                                <th>Job / Req No</th>
                                <th>Part Number</th>
                                <th>Serial Range</th>
                                <th>Qty</th>
                                <th>Format</th>
                                <th>Printed By / Date</th>
                                <th class="col-actions">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="serialTableBody">
                            <?php if (empty($history)): ?>
                                <tr class="empty-state-row">
                                    <td colspan="8" style="text-align: center; padding: 36px 20px; color: #64748b;">
                                        No serial numbers printed yet. Click <strong>"Printer IP Setup"</strong> to add your printer IP, then click <strong>"+ Print New Serials"</strong>.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($history as $h):
                                    $sFrom = $h['serial_prefix'] . sprintf('%06d', (int)$h['start_seq']);
                                    $sTo   = $h['serial_prefix'] . sprintf('%06d', (int)$h['end_seq']);
                                    $rowJson = htmlspecialchars(json_encode($h), ENT_QUOTES, 'UTF-8');
                                    $defLang = !empty($printersList) ? $printersList[0]['printer_lang'] : 'ZPL';
                                    $defDpi  = !empty($printersList) ? (int)$printersList[0]['dpi'] : 203;
                                ?>
                                <tr data-batch='<?= $rowJson ?>'>
                                    <td><span class="cust-badge" style="font-family:monospace;font-weight:700;"><?= htmlspecialchars($h['batch_ref']) ?></span></td>
                                    <td style="font-family:monospace;"><?= htmlspecialchars($h['req_no'] ?: '-') ?></td>
                                    <td>
                                        <div style="font-weight:600;color:#0f172a;font-family:monospace;"><?= htmlspecialchars($h['part_number']) ?></div>
                                        <div style="font-size:10px;color:#64748b;"><?= htmlspecialchars($h['customer_name'] ?? $h['customer_code'] ?? '-') ?></div>
                                    </td>
                                    <td style="font-family:monospace;font-size:11px;font-weight:600;color:#1e40af;"><?= htmlspecialchars($sFrom) ?> &rarr; <?= htmlspecialchars($sTo) ?></td>
                                    <td><strong><?= (int)$h['qty'] ?></strong></td>
                                    <td><span class="cust-badge badge-neutral">QR &bull; 9&times;9mm</span></td>
                                    <td style="font-size:10.5px;">
                                        <div><?= htmlspecialchars($h['printed_by'] ?: 'Admin') ?></div>
                                        <div style="color:#64748b;font-size:9.5px;"><?= htmlspecialchars($h['created_str']) ?></div>
                                    </td>
                                    <td style="text-align:right;">
                                        <div class="cust-actions-cell" style="justify-content:flex-end;">
                                            <button type="button" class="cust-row-btn btn-reprint-ip" title="Send ZPL/PRN to Printer IP">
                                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <polyline points="6 9 6 2 18 2 18 9"></polyline>
                                                    <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path>
                                                    <rect x="6" y="14" width="12" height="8"></rect>
                                                </svg>
                                            </button>
                                            <a href="serial_print.php?download_prn=1&batch_id=<?= (int)$h['id'] ?>&lang=<?= urlencode($defLang) ?>&dpi=<?= $defDpi ?>" class="cust-row-btn" title="Download .PRN / ZPL File">
                                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                                                    <polyline points="7 10 12 15 17 10"></polyline>
                                                    <line x1="12" y1="15" x2="12" y2="3"></line>
                                                </svg>
                                            </a>
                                            <button type="button" class="cust-row-btn btn-delete" title="Delete Log">
                                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <polyline points="3 6 5 6 21 6"></polyline>
                                                    <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
                                                </svg>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </main>

    <!-- Slide-Over Drawer 1: Generate & Send to Printer IP -->
    <div class="cust-drawer-overlay" id="serialDrawerOverlay">
        <div class="cust-drawer" style="max-width: 680px; width: 95%;">
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group">
                    <span class="cust-drawer-title">Generate &amp; Send 9&times;9mm QR to Printer IP</span>
                </div>
                <button type="button" class="cust-drawer-close" id="closeSerialDrawerBtn">&times;</button>
            </div>

            <form id="serialForm" class="cust-drawer-body cust-form-simple-body" style="padding-bottom: 24px;">
                <input type="hidden" id="serReqNo" name="req_no" value="">
                <input type="hidden" id="serCustCode" name="customer_code" value="">

                <div class="cust-form-block">
                    <div class="cust-form-block-header">1. Job Card &amp; Part Selection</div>
                    <div class="cust-form-row">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="serReqId">RM Requisition / Job Card (Optional)</label>
                            <select class="cust-form-select" id="serReqId" name="req_id">
                                <option value="">-- Direct Part Selection --</option>
                                <?php foreach ($reqList as $rq): ?>
                                    <option value="<?= (int)$rq['id'] ?>"
                                            data-reqno="<?= htmlspecialchars($rq['req_no']) ?>"
                                            data-part="<?= htmlspecialchars($rq['part_number']) ?>"
                                            data-cust="<?= htmlspecialchars($rq['customer_code']) ?>"
                                            data-qty="<?= (int)$rq['target_pcb_qty'] ?>">
                                        <?= htmlspecialchars($rq['req_no']) ?> &mdash; <?= htmlspecialchars($rq['part_number']) ?> (Qty: <?= (int)$rq['target_pcb_qty'] ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="serPartNumber">Part Number <span class="req">*</span></label>
                            <select class="cust-form-select" id="serPartNumber" name="part_number" required>
                                <option value="">-- Select Part Number --</option>
                                <?php foreach ($partsList as $pt): ?>
                                    <option value="<?= htmlspecialchars($pt['part_number']) ?>" data-cust="<?= htmlspecialchars($pt['customer_code']) ?>">
                                        <?= htmlspecialchars($pt['part_number']) ?> &mdash; <?= htmlspecialchars($pt['part_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="cust-form-block">
                    <div class="cust-form-block-header">2. Serial Logic (EMS + Product + Year + Week + 6-Digit Sr. No.)</div>
                    <input type="hidden" id="serPrefix" name="serial_prefix" value="801<?= date('yW') ?>">
                    <div class="cust-form-row">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="serEmsCode">EMS Code (1 Char) <span class="req">*</span></label>
                            <input type="text" maxlength="1" class="cust-form-input" id="serEmsCode" value="8" placeholder="e.g. 8" required style="font-family: monospace; font-weight: 700;">
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="serProdCode">Product Code (2 Chars) <span class="req">*</span></label>
                            <input type="text" maxlength="2" class="cust-form-input" id="serProdCode" value="01" placeholder="e.g. 01" required style="font-family: monospace; font-weight: 700;">
                        </div>
                    </div>
                    <div class="cust-form-row">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="serYear">Year (2 Digit) <span class="req">*</span></label>
                            <input type="text" maxlength="2" class="cust-form-input" id="serYear" value="<?= date('y') ?>" required style="font-family: monospace; font-weight: 700;">
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="serWeek">Week (2 Digit) <span class="req">*</span></label>
                            <input type="text" maxlength="2" class="cust-form-input" id="serWeek" value="<?= date('W') ?>" required style="font-family: monospace; font-weight: 700;">
                        </div>
                    </div>
                    <div class="cust-form-row">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="serStartSeq">Start Sr. No. (6 Digit) <span class="req">*</span></label>
                            <input type="number" min="1" max="999999" class="cust-form-input" id="serStartSeq" name="start_seq" value="1" required>
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="serQty">Qty to Print <span class="req">*</span></label>
                            <input type="number" min="1" max="2000" class="cust-form-input" id="serQty" name="qty" value="10" required>
                        </div>
                    </div>
                    <div class="cust-form-row">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="serPrinterId">Target Thermal Printer (IP)</label>
                            <select class="cust-form-select" id="serPrinterId" name="printer_id">
                                <?php if (empty($printersList)): ?>
                                    <option value="0">-- No Printer IP Saved (Save in DB Only) --</option>
                                <?php else: ?>
                                    <?php foreach ($printersList as $idx => $pr): ?>
                                        <option value="<?= (int)$pr['id'] ?>" <?= $idx === 0 ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($pr['printer_name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                    <option value="0">-- Save Only (Don't Send to Printer) --</option>
                                <?php endif; ?>
                            </select>
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label">Preview 13-Digit Range (9&times;9mm QR)</label>
                            <input type="text" class="cust-form-input" id="serRangePreview" readonly style="background: #f8fafc; font-family: monospace; font-weight: 700; color: #1e40af;">
                        </div>
                    </div>
                    <input type="hidden" id="serLabelSize" name="label_size" value="9x9">
                    <input type="hidden" id="serCodeType" name="code_type" value="qr">
                </div>
            </form>

            <div class="cust-drawer-footer">
                <button type="button" class="cust-btn cust-btn-secondary" id="cancelSerialDrawerBtn">Cancel</button>
                <button type="submit" form="serialForm" class="cust-btn cust-btn-primary" id="saveSerialBtn">Save &amp; Send to Printer</button>
            </div>
        </div>
    </div>

    <!-- Slide-Over Drawer 2: Printer IP Setup -->
    <div class="cust-drawer-overlay" id="printerDrawerOverlay">
        <div class="cust-drawer" style="max-width: 620px; width: 95%;">
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group">
                    <span class="cust-drawer-title">Thermal Printer IP Setup (ZPL / TSPL PRN)</span>
                </div>
                <button type="button" class="cust-drawer-close" id="closePrinterDrawerBtn">&times;</button>
            </div>

            <div class="cust-drawer-body cust-form-simple-body" style="padding-bottom: 24px;">
                <form id="printerForm" class="cust-form-block">
                    <div class="cust-form-block-header">Add / Update Network Printer</div>
                    <input type="hidden" id="pId" name="printer_id" value="0">
                    <div class="cust-form-row">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="pName">Printer Name <span class="req">*</span></label>
                            <input type="text" class="cust-form-input" id="pName" name="printer_name" placeholder="e.g. SMT 9x9 Zebra" required>
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="pIp">Printer IP Address <span class="req">*</span></label>
                            <input type="text" class="cust-form-input" id="pIp" name="printer_ip" placeholder="e.g. 192.168.1.50" required style="font-family: monospace;">
                        </div>
                    </div>
                    <div class="cust-form-row">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="pPort">Port</label>
                            <input type="number" class="cust-form-input" id="pPort" name="printer_port" value="9100" required>
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="pLang">Command Language</label>
                            <select class="cust-form-select" id="pLang" name="printer_lang">
                                <option value="ZPL">ZPL (Zebra / Compatible)</option>
                                <option value="TSPL">TSPL / PRN (TSC)</option>
                            </select>
                        </div>
                    </div>
                    <div class="cust-form-row">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="pDpi">Printer DPI</label>
                            <select class="cust-form-select" id="pDpi" name="dpi">
                                <option value="203">203 DPI</option>
                                <option value="300">300 DPI</option>
                                <option value="600">600 DPI</option>
                            </select>
                        </div>
                        <div class="cust-form-group" style="display: flex; align-items: center; gap: 8px; padding-top: 18px;">
                            <input type="checkbox" id="pDefault" name="is_default" value="1" checked>
                            <label for="pDefault" style="font-size: 11.5px; font-weight: 600; cursor: pointer;">Set as Default Printer</label>
                        </div>
                    </div>
                    <div style="margin-top: 10px; display: flex; justify-content: flex-end; gap: 8px;">
                        <button type="submit" class="cust-btn cust-btn-primary">Save Printer IP</button>
                    </div>
                </form>

                <div class="cust-form-block">
                    <div class="cust-form-block-header">Saved Printers</div>
                    <table class="cust-table" style="font-size: 11px;">
                        <thead>
                            <tr style="background: #f8fafc;">
                                <th>Name</th>
                                <th>IP : Port</th>
                                <th>Format</th>
                                <th style="text-align: right;">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($printersList)): ?>
                                <tr><td colspan="4" style="text-align: center; color: #94a3b8; padding: 14px;">No printer IP saved yet.</td></tr>
                            <?php else: ?>
                                <?php foreach ($printersList as $pr): ?>
                                    <tr>
                                        <td><strong><?= htmlspecialchars($pr['printer_name']) ?></strong> <?= $pr['is_default'] ? '<span class="cust-badge badge-active">Default</span>' : '' ?></td>
                                        <td style="font-family: monospace;"><?= htmlspecialchars($pr['printer_ip']) ?>:<?= (int)$pr['printer_port'] ?></td>
                                        <td><?= htmlspecialchars($pr['printer_lang']) ?> (<?= (int)$pr['dpi'] ?> DPI)</td>
                                        <td style="text-align: right;">
                                            <button type="button" class="cust-row-btn btn-del-printer" data-id="<?= (int)$pr['id'] ?>" title="Delete Printer" style="color: #dc2626;">&times;</button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function () {
        const overlay = document.getElementById('serialDrawerOverlay');
        const printerOverlay = document.getElementById('printerDrawerOverlay');
        const form = document.getElementById('serialForm');
        const printerForm = document.getElementById('printerForm');
        const reqSel = document.getElementById('serReqId');
        const partSel = document.getElementById('serPartNumber');
        const emsSel = document.getElementById('serEmsCode');
        const prodSel = document.getElementById('serProdCode');
        const yearIn = document.getElementById('serYear');
        const weekIn = document.getElementById('serWeek');
        const prefixIn = document.getElementById('serPrefix');
        const startIn = document.getElementById('serStartSeq');
        const qtyIn = document.getElementById('serQty');
        const rangePrev = document.getElementById('serRangePreview');

        function toast(msg, type = 'success') {
            if (typeof showToast === 'function') showToast(msg, type);
            else alert(msg);
        }
        function pad6(n) { return String(Math.max(1, parseInt(n || 1))).padStart(6, '0'); }

        function buildPrefix() {
            const ems = (emsSel?.value || '8').trim();
            const prd = (prodSel?.value || '01').trim().padStart(2, '0');
            const yr  = (yearIn?.value || '').trim().padStart(2, '0').slice(-2);
            const wk  = (weekIn?.value || '').trim().padStart(2, '0').slice(-2);
            const p   = `${ems}${prd}${yr}${wk}`;
            if (prefixIn) prefixIn.value = p;
            return p;
        }

        function updatePreview() {
            const p = buildPrefix();
            const s = Math.max(1, parseInt(startIn?.value || 1));
            const q = Math.max(1, parseInt(qtyIn?.value || 1));
            if (rangePrev) rangePrev.value = `${p}${pad6(s)} -> ${p}${pad6(s + q - 1)}`;
        }

        function fetchNextStart() {
            const p = buildPrefix();
            if (!p) return;
            fetch(`serial_print.php?ajax=1&action=next_start&prefix=${encodeURIComponent(p)}`)
                .then(r => r.json())
                .then(d => {
                    if (d.status && d.next_start && startIn) {
                        startIn.value = d.next_start;
                        updatePreview();
                    }
                }).catch(() => {});
        }

        document.getElementById('openSerialDrawerBtn')?.addEventListener('click', () => {
            overlay?.classList.add('open');
            document.body.style.overflow = 'hidden';
            fetchNextStart();
            updatePreview();
        });
        function closeDrawer() { overlay?.classList.remove('open'); document.body.style.overflow = ''; }
        document.getElementById('closeSerialDrawerBtn')?.addEventListener('click', closeDrawer);
        document.getElementById('cancelSerialDrawerBtn')?.addEventListener('click', closeDrawer);

        document.getElementById('openPrinterModalBtn')?.addEventListener('click', () => {
            printerOverlay?.classList.add('open');
            document.body.style.overflow = 'hidden';
        });
        function closePrinterDrawer() { printerOverlay?.classList.remove('open'); document.body.style.overflow = ''; }
        document.getElementById('closePrinterDrawerBtn')?.addEventListener('click', closePrinterDrawer);

        printerForm?.addEventListener('submit', function (e) {
            e.preventDefault();
            fetch('serial_print.php?ajax=1&action=save_printer', { method: 'POST', body: new FormData(printerForm) })
                .then(r => r.json())
                .then(res => {
                    if (res.status) {
                        toast(res.message, 'success');
                        setTimeout(() => location.reload(), 600);
                    } else {
                        toast(res.message || 'Failed to save printer.', 'error');
                    }
                });
        });

        document.querySelectorAll('.btn-del-printer').forEach(btn => {
            btn.addEventListener('click', function () {
                if (!confirm('Remove this printer IP?')) return;
                const fd = new FormData();
                fd.append('id', this.dataset.id);
                fetch('serial_print.php?ajax=1&action=delete_printer', { method: 'POST', body: fd })
                    .then(r => r.json())
                    .then(res => { if (res.status) location.reload(); });
            });
        });

        reqSel?.addEventListener('change', function () {
            const opt = this.options[this.selectedIndex];
            document.getElementById('serReqNo').value = opt?.dataset.reqno || '';
            if (opt?.dataset.part && partSel) {
                partSel.value = opt.dataset.part;
                if (window.VirosDropdown) window.VirosDropdown.sync(partSel);
            }
            if (opt?.dataset.cust) document.getElementById('serCustCode').value = opt.dataset.cust;
            if (opt?.dataset.qty && qtyIn) qtyIn.value = opt.dataset.qty;
            updatePreview();
        });
        partSel?.addEventListener('change', function () {
            const opt = this.options[this.selectedIndex];
            if (opt?.dataset.cust) document.getElementById('serCustCode').value = opt.dataset.cust;
        });
        emsSel?.addEventListener('input', fetchNextStart);
        prodSel?.addEventListener('input', fetchNextStart);
        yearIn?.addEventListener('input', fetchNextStart);
        weekIn?.addEventListener('input', fetchNextStart);
        startIn?.addEventListener('input', updatePreview);
        qtyIn?.addEventListener('input', updatePreview);

        form?.addEventListener('submit', function (e) {
            e.preventDefault();
            const btn = document.getElementById('saveSerialBtn');
            if (btn) { btn.disabled = true; btn.textContent = 'Sending...'; }
            fetch('serial_print.php?ajax=1&action=save', { method: 'POST', body: new FormData(form) })
                .then(r => r.json())
                .then(res => {
                    if (res.status) {
                        toast(res.message, res.print_ok === false ? 'warning' : 'success');
                        closeDrawer();
                        setTimeout(() => location.reload(), 900);
                    } else {
                        toast(res.message || 'Failed to save serials.', 'error');
                    }
                })
                .catch(() => toast('Network error.', 'error'))
                .finally(() => { if (btn) { btn.disabled = false; btn.textContent = 'Save & Send to Printer'; } });
        });

        document.getElementById('serialTableBody')?.addEventListener('click', function (e) {
            const tr = e.target.closest('tr');
            if (!tr || tr.classList.contains('empty-state-row')) return;
            const b = JSON.parse(tr.dataset.batch || '{}');
            if (e.target.closest('.btn-reprint-ip')) {
                const fd = new FormData();
                fd.append('batch_id', b.id);
                fetch('serial_print.php?ajax=1&action=reprint_ip', { method: 'POST', body: fd })
                    .then(r => r.json())
                    .then(res => toast(res.message || (res.status ? 'Sent!' : 'Print failed'), res.status ? 'success' : 'error'));
            } else if (e.target.closest('.btn-delete')) {
                if (confirm(`Delete serial log "${b.batch_ref}"?`)) {
                    const fd = new FormData();
                    fd.append('id', b.id);
                    fetch('serial_print.php?ajax=1&action=delete', { method: 'POST', body: fd })
                        .then(r => r.json())
                        .then(res => { if (res.status) tr.remove(); });
                }
            }
        });
    });
    </script>
<?php include_once 'viros_includes/viros_footer.php'; ?>
