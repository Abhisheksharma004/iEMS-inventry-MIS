<?php
require_once 'viros_config/viros_db.php';

// Ensure ve_pcb_serials & ve_pcb_serial_items tables exist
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
    [label_size] VARCHAR(30) NOT NULL DEFAULT '7x7',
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
");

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

    if ($action === 'save' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $reqId      = !empty($_POST['req_id']) ? intval($_POST['req_id']) : null;
        $reqNo      = trim($_POST['req_no'] ?? '');
        $partNumber = trim($_POST['part_number'] ?? '');
        $custCode   = trim($_POST['customer_code'] ?? '');
        $prefix     = trim($_POST['serial_prefix'] ?? '');
        $startSeq   = max(1, intval($_POST['start_seq'] ?? 1));
        $qty        = max(1, min(2000, intval($_POST['qty'] ?? 1)));
        $labelSize  = trim($_POST['label_size'] ?? '7x7');
        $codeType   = trim($_POST['code_type'] ?? 'qr');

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
            }

            sqlsrv_commit($conn);
            echo json_encode([
                'status' => true,
                'id' => $batchId,
                'batch_ref' => $batchRef,
                'start_seq' => $startSeq,
                'end_seq' => $endSeq,
                'message' => "Saved & generated {$qty} serial QR rows ({$prefix}" . sprintf('%06d', $startSeq) . " - {$prefix}" . sprintf('%06d', $endSeq) . ")."
            ]);
        } catch (Exception $e) {
            sqlsrv_rollback($conn);
            http_response_code(400);
            echo json_encode(['status' => false, 'message' => $e->getMessage()]);
        }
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
$extra_js   = ['viros_js/viros_qr.js'];

// Stats
$stRow = sqlsrv_fetch_array(sqlsrv_query($conn, "
    SELECT COUNT(*) AS total_batches,
           ISNULL(SUM(qty), 0) AS total_serials,
           ISNULL(SUM(CASE WHEN CAST(created_at AS DATE) = CAST(GETDATE() AS DATE) THEN qty ELSE 0 END), 0) AS today_serials
    FROM [dbo].[ve_pcb_serials]
"), SQLSRV_FETCH_ASSOC) ?: ['total_batches' => 0, 'total_serials' => 0, 'today_serials' => 0];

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
                    <span class="cust-breadcrumb-current">PCB Serial Number Print</span>
                    <span class="cust-badge-count"><?= number_format((int)$stRow['total_serials']) ?> Serials</span>
                </div>
                <div class="cust-action-buttons">
                    <button type="button" class="cust-btn cust-btn-secondary" onclick="location.reload();">Refresh</button>
                    <button type="button" class="cust-btn cust-btn-primary" id="openSerialDrawerBtn">+ Print New Serials</button>
                </div>
            </div>

            <!-- 2. KPI Summary Ribbon -->
            <div class="cust-stats-grid" style="grid-template-columns: repeat(3, 1fr);">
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
                                        No serial numbers printed yet. Click <strong>"+ Print New Serials"</strong> to generate &amp; print PCB serial labels.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($history as $h):
                                    $sFrom = $h['serial_prefix'] . sprintf('%06d', (int)$h['start_seq']);
                                    $sTo   = $h['serial_prefix'] . sprintf('%06d', (int)$h['end_seq']);
                                    $rowJson = htmlspecialchars(json_encode($h), ENT_QUOTES, 'UTF-8');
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
                                    <td><span class="cust-badge badge-neutral"><?= strtoupper(htmlspecialchars($h['code_type'])) ?> &bull; <?= htmlspecialchars($h['label_size']) ?>mm</span></td>
                                    <td style="font-size:10.5px;">
                                        <div><?= htmlspecialchars($h['printed_by'] ?: 'Admin') ?></div>
                                        <div style="color:#64748b;font-size:9.5px;"><?= htmlspecialchars($h['created_str']) ?></div>
                                    </td>
                                    <td style="text-align:right;">
                                        <div class="cust-actions-cell" style="justify-content:flex-end;">
                                            <button type="button" class="cust-row-btn btn-reprint" title="Reprint Labels">
                                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <polyline points="6 9 6 2 18 2 18 9"></polyline>
                                                    <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path>
                                                    <rect x="6" y="14" width="12" height="8"></rect>
                                                </svg>
                                            </button>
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

    <!-- Slide-Over Drawer: Generate & Print Serials -->
    <div class="cust-drawer-overlay" id="serialDrawerOverlay">
        <div class="cust-drawer" style="max-width: 680px; width: 95%;">
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group">
                    <span class="cust-drawer-title">Generate &amp; Print PCB Serial Labels</span>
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
                            <label class="cust-form-label" for="serLabelSize">Label Size (Only QR Code)</label>
                            <select class="cust-form-select" id="serLabelSize" name="label_size">
                                <option value="7x7">7mm &times; 7mm (QR Only)</option>
                                <option value="9x9">9mm &times; 9mm (QR Only)</option>
                            </select>
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label">Preview 13-Digit Range</label>
                            <input type="text" class="cust-form-input" id="serRangePreview" readonly style="background: #f8fafc; font-family: monospace; font-weight: 700; color: #1e40af;">
                        </div>
                    </div>
                    <input type="hidden" id="serCodeType" name="code_type" value="qr">
                </div>
            </form>

            <div class="cust-drawer-footer">
                <button type="button" class="cust-btn cust-btn-secondary" id="cancelSerialDrawerBtn">Cancel</button>
                <button type="submit" form="serialForm" class="cust-btn cust-btn-primary" id="saveSerialBtn">Save &amp; Print Serials</button>
            </div>
        </div>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function () {
        const overlay = document.getElementById('serialDrawerOverlay');
        const form = document.getElementById('serialForm');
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

        function escHtml(s) {
            return String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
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

        function renderCode128Svg(text, height = 26) {
            const patterns = ['11011001100','11001101100','11001100110','10010011000','10010001100','10001001100','10011001000','10011000100','10001100100','11001001000','11001000100','11000100100','10110011100','10011011100','10011001110','10111001100','10011101100','10011100110','11001110010','11001011100','11001001110','11011100100','11001110100','11101101110','11101001100','11100101100','11100100110','11101100100','11100110100','11100110010','11011011000','11011000110','11000110110','10100011000','10001011000','10001000110','10110001000','10001101000','10001100010','11010001000','11000101000','11000100010','10110111000','10110001110','10001101110','10111011000','10111000110','10001110110','11101110110','11010001110','11000101110','11011101000','11011100010','11011101110','11101011000','11101000110','11100010110','11101101000','11101100010','11100011010','11101111010','11001000010','11110001010','10100110000','10100001100','10010110000','10010000110','10000101100','10000100110','10110010000','10110000100','10011010000','10011000010','10000110100','10000110010','11000010010','11001010000','11110111010','11000010100','10001111010','10100111100','10010111100','10010011110','10111100100','10011110100','10011110010','11110100100','11110010100','11110010010','11011011110','11011110110','11110110110','10101111000','10100011110','10001011110','10111101000','10111100010','11110101000','11110100010','10111011110','10111101110','11101011110','11110101110','11010000100','11010010000','11010011100','1100011101011'];
            const str = String(text || 'IEMS');
            let codes = [104], sum = 104;
            for (let i = 0; i < str.length; i++) {
                const c = Math.max(0, Math.min(95, str.charCodeAt(i) - 32));
                codes.push(c); sum += c * (i + 1);
            }
            codes.push(sum % 103); codes.push(106);
            const bits = codes.map(c => patterns[c]).join('');
            const totalW = bits.length + 16;
            let bars = '';
            for (let i = 0; i < bits.length; i++) {
                if (bits[i] === '1') bars += `<rect x="${8 + i}" y="0" width="1" height="${height}" fill="#000"/>`;
            }
            return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${totalW} ${height}" width="100%" height="${height}" shape-rendering="crispEdges">${bars}</svg>`;
        }

        function printSerialBatch(cfg) {
            const [wMm, hMm] = (cfg.label_size || '7x7').split('x').map(n => parseInt(n) || 7);
            const start = parseInt(cfg.start_seq || 1);
            const qty = parseInt(cfg.qty || 1);
            let html = '';
            for (let i = 0; i < qty; i++) {
                const sn = `${cfg.serial_prefix}${pad6(start + i)}`;
                const qrSvg = typeof window.virosRenderQrSvg === 'function'
                    ? window.virosRenderQrSvg(sn, 120)
                    : '';
                html += `<div class="s-lbl">${qrSvg}</div>`;
            }
            const win = window.open('', '_blank', 'width=520,height=420');
            if (!win) { alert('Popup blocked! Allow popups to print.'); return; }
            win.document.write(`<!DOCTYPE html><html><head><title>QR Serial Labels (${wMm}x${hMm}mm)</title><style>
                @page { size: ${wMm}mm ${hMm}mm; margin: 0; }
                * { box-sizing: border-box; }
                body { margin: 0; padding: 0; background: #fff; }
                .s-lbl { width: ${wMm}mm; height: ${hMm}mm; padding: 0.35mm; display: flex; align-items: center; justify-content: center; page-break-after: always; overflow: hidden; }
                .s-lbl:last-child { page-break-after: auto; }
                .s-lbl svg { width: 100%; height: 100%; display: block; shape-rendering: crispEdges; }
            </style></head><body>${html}<script>window.onload=function(){window.print();};<\/script></body></html>`);
            win.document.close();
        }

        document.getElementById('openSerialDrawerBtn')?.addEventListener('click', () => {
            if (!overlay) return;
            overlay.classList.add('open');
            document.body.style.overflow = 'hidden';
            fetchNextStart();
            updatePreview();
        });
        function closeDrawer() {
            overlay?.classList.remove('open');
            document.body.style.overflow = '';
        }
        document.getElementById('closeSerialDrawerBtn')?.addEventListener('click', closeDrawer);
        document.getElementById('cancelSerialDrawerBtn')?.addEventListener('click', closeDrawer);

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
            const fd = new FormData(form);
            fetch('serial_print.php?ajax=1&action=save', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(res => {
                    if (res.status) {
                        closeDrawer();
                        printSerialBatch({
                            serial_prefix: prefixIn.value.trim(),
                            start_seq: res.start_seq,
                            qty: parseInt(qtyIn.value || 1),
                            part_number: partSel.value,
                            req_no: document.getElementById('serReqNo').value,
                            label_size: document.getElementById('serLabelSize').value,
                            code_type: document.getElementById('serCodeType').value
                        });
                        setTimeout(() => location.reload(), 800);
                    } else {
                        alert(res.message || 'Failed to save serials.');
                    }
                });
        });

        document.getElementById('serialTableBody')?.addEventListener('click', function (e) {
            const tr = e.target.closest('tr');
            if (!tr || tr.classList.contains('empty-state-row')) return;
            const b = JSON.parse(tr.dataset.batch || '{}');
            if (e.target.closest('.btn-reprint')) {
                printSerialBatch(b);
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
