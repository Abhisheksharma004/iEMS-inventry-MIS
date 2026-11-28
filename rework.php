<?php
$page_title = "Rework & Rejection";
$extra_css  = ['viros_css/viros_customers.css'];

require_once 'viros_config/viros_db.php';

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

// 1. KPI Summary
$totRej = 0; $totRwOk = 0; $totScrap = 0; $directScrap = 0;
$k1 = sqlsrv_query($conn, "SELECT ISNULL(SUM(rework_qty), 0) AS rw, ISNULL(SUM(rej_qty), 0) AS rj FROM [dbo].[ve_production_logs]");
if ($k1 && $r = sqlsrv_fetch_array($k1, SQLSRV_FETCH_ASSOC)) {
    $totRej      = (float)$r['rw'];
    $directScrap = (float)$r['rj'];
}

$k2 = sqlsrv_query($conn, "SELECT ISNULL(SUM(rework_ok_qty), 0) AS okq, ISNULL(SUM(scrap_qty), 0) AS scq FROM [dbo].[ve_rework_logs]");
if ($k2 && $r = sqlsrv_fetch_array($k2, SQLSRV_FETCH_ASSOC)) {
    $totRwOk  = (float)$r['okq'];
    $totScrap = $directScrap + (float)$r['scq'];
}
$pendRework = max(0, $totRej - $totRwOk - ($totScrap - $directScrap));

// 2. Pending Rework Queue (Stages with Rework Qty > Reworked + Scrapped)
$qSql = "
    SELECT
        pl.req_id, pl.req_no, pl.part_number, pl.customer_code, c.customer_name,
        pl.stage, pl.process_code, pl.process_name,
        SUM(pl.rework_qty) AS total_rej,
        ISNULL((SELECT SUM(rw.rework_ok_qty + rw.scrap_qty) FROM [dbo].[ve_rework_logs] rw WHERE rw.req_id = pl.req_id AND rw.process_code = pl.process_code), 0) AS done_rw
    FROM [dbo].[ve_production_logs] pl
    LEFT JOIN [dbo].[ve_customers] c ON pl.customer_code = c.customer_code
    GROUP BY pl.req_id, pl.req_no, pl.part_number, pl.customer_code, c.customer_name, pl.stage, pl.process_code, pl.process_name
    HAVING SUM(pl.rework_qty) > ISNULL((SELECT SUM(rw.rework_ok_qty + rw.scrap_qty) FROM [dbo].[ve_rework_logs] rw WHERE rw.req_id = pl.req_id AND rw.process_code = pl.process_code), 0)
    ORDER BY pl.req_id DESC
";
$qStmt = sqlsrv_query($conn, $qSql);
$pendingQueue = [];
while ($qStmt && $row = sqlsrv_fetch_array($qStmt, SQLSRV_FETCH_ASSOC)) {
    $row['pending_qty'] = max(0, floatval($row['total_rej']) - floatval($row['done_rw']));
    $pendingQueue[] = $row;
}

// 3. Recent Rework & Scrap History
$hSql = "
    SELECT TOP 100 rw.*, CONVERT(VARCHAR(16), rw.created_at, 120) AS logged_at_str, c.customer_name
    FROM [dbo].[ve_rework_logs] rw
    LEFT JOIN [dbo].[ve_customers] c ON rw.customer_code = c.customer_code
    ORDER BY rw.id DESC
";
$hStmt = sqlsrv_query($conn, $hSql);
$historyList = [];
while ($hStmt && $row = sqlsrv_fetch_array($hStmt, SQLSRV_FETCH_ASSOC)) {
    $historyList[] = $row;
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
                    <span class="cust-breadcrumb-link">Production (MES)</span>
                    <span class="cust-breadcrumb-separator">/</span>
                    <span class="cust-breadcrumb-current">Rework &amp; Rejections</span>
                    <span class="cust-badge-count"><?= count($pendingQueue) ?> Pending</span>
                </div>

                <div class="cust-action-buttons">
                    <button type="button" class="cust-btn cust-btn-secondary" onclick="location.reload();">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="23 4 23 10 17 10"></polyline>
                            <polyline points="1 20 1 14 7 14"></polyline>
                            <path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"></path>
                        </svg>
                        <span>Refresh</span>
                    </button>
                </div>
            </div>

            <!-- 2. KPI Summary Ribbon -->
            <div class="cust-stats-grid" style="grid-template-columns: repeat(4, 1fr);">
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Total Rejected</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= rtrim(rtrim(number_format($totRej, 2, '.', ''), '0'), '.') ?></span>
                            <span class="cust-stat-badge badge-neutral">Floor Rej</span>
                        </div>
                    </div>
                </div>
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Pending Rework</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value" style="color:<?= $pendRework > 0 ? '#d97706' : '#16a34a' ?>;"><?= rtrim(rtrim(number_format($pendRework, 2, '.', ''), '0'), '.') ?></span>
                            <span class="cust-stat-badge badge-neutral">Queue</span>
                        </div>
                    </div>
                </div>
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Rework Passed (OK)</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value" style="color:#16a34a;"><?= rtrim(rtrim(number_format($totRwOk, 2, '.', ''), '0'), '.') ?></span>
                            <span class="cust-stat-badge badge-up">Recovered</span>
                        </div>
                    </div>
                </div>
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Final Scrap</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value" style="color:<?= $totScrap > 0 ? '#dc2626' : '#0f172a' ?>;"><?= rtrim(rtrim(number_format($totScrap, 2, '.', ''), '0'), '.') ?></span>
                            <span class="cust-stat-badge badge-neutral">Scrapped</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 3. Pending Rework Queue -->
            <div class="cust-table-card" style="margin-bottom: 16px;">
                <div style="padding:10px 14px;border-bottom:1px solid #e2e8f0;font-weight:700;font-size:12px;color:#0f172a;">
                    Pending Rework Queue
                </div>
                <div class="cust-table-wrap">
                    <table class="cust-table">
                        <thead>
                            <tr>
                                <th>Job Card / Req No</th>
                                <th>Part &amp; Customer</th>
                                <th>Stage &amp; Process</th>
                                <th>Total Rejected</th>
                                <th>Pending Rework</th>
                                <th class="col-actions">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($pendingQueue)): ?>
                                <tr><td colspan="6" style="text-align:center;padding:24px;color:#64748b;">No rejected PCBs pending rework.</td></tr>
                            <?php else: ?>
                                <?php foreach ($pendingQueue as $pq): ?>
                                <tr>
                                    <td><span class="cust-badge" style="background:#f8fafc;border:1px solid #cbd5e1;font-family:monospace;font-weight:700;"><?= htmlspecialchars($pq['req_no']) ?></span></td>
                                    <td>
                                        <div style="font-family:monospace;font-weight:600;"><?= htmlspecialchars($pq['part_number']) ?></div>
                                        <div style="font-size:10px;color:#64748b;"><?= htmlspecialchars($pq['customer_name'] ?? $pq['customer_code']) ?></div>
                                    </td>
                                    <td>
                                        <span class="cust-badge" style="background:#eff6ff;border:1px solid #bfdbfe;color:#1e40af;font-size:9.5px;padding:1px 5px;"><?= htmlspecialchars($pq['stage']) ?></span>
                                        <strong style="margin-left:4px;"><?= htmlspecialchars($pq['process_name']) ?></strong>
                                    </td>
                                    <td><?= (float)$pq['total_rej'] ?></td>
                                    <td style="color:#d97706;font-weight:700;"><?= (float)$pq['pending_qty'] ?></td>
                                    <td style="text-align:right;">
                                        <button type="button" class="cust-btn cust-btn-primary btn-open-rw"
                                                data-req-id="<?= (int)$pq['req_id'] ?>"
                                                data-req-no="<?= htmlspecialchars($pq['req_no']) ?>"
                                                data-proc-code="<?= htmlspecialchars($pq['process_code']) ?>"
                                                data-proc-name="<?= htmlspecialchars($pq['process_name']) ?>"
                                                data-pending="<?= (float)$pq['pending_qty'] ?>"
                                                style="height:24px;font-size:10.5px;padding:0 10px;">
                                            Process Rework
                                        </button>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- 4. Rework & Scrap History -->
            <div class="cust-table-card">
                <div style="padding:10px 14px;border-bottom:1px solid #e2e8f0;font-weight:700;font-size:12px;color:#0f172a;">
                    Rework &amp; Scrap History
                </div>
                <div class="cust-table-wrap">
                    <table class="cust-table">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Job Card</th>
                                <th>Part &amp; Customer</th>
                                <th>Stage &amp; Process</th>
                                <th>Rework OK</th>
                                <th>Scrap</th>
                                <th>Technician / Notes</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($historyList)): ?>
                                <tr><td colspan="7" style="text-align:center;padding:24px;color:#64748b;">No rework or scrap history yet.</td></tr>
                            <?php else: ?>
                                <?php foreach ($historyList as $hl): ?>
                                <tr>
                                    <td style="font-family:monospace;font-size:10.5px;"><?= htmlspecialchars($hl['logged_at_str']) ?></td>
                                    <td><span class="cust-badge" style="background:#f8fafc;border:1px solid #cbd5e1;font-family:monospace;font-weight:700;"><?= htmlspecialchars($hl['req_no']) ?></span></td>
                                    <td>
                                        <div style="font-family:monospace;font-weight:600;"><?= htmlspecialchars($hl['part_number']) ?></div>
                                        <div style="font-size:10px;color:#64748b;"><?= htmlspecialchars($hl['customer_name'] ?? $hl['customer_code']) ?></div>
                                    </td>
                                    <td><?= htmlspecialchars($hl['stage']) ?> &bull; <strong><?= htmlspecialchars($hl['process_name']) ?></strong></td>
                                    <td style="color:#16a34a;font-weight:700;"><?= (float)$hl['rework_ok_qty'] ?></td>
                                    <td style="color:<?= (float)$hl['scrap_qty'] > 0 ? '#dc2626' : '#64748b' ?>;font-weight:700;"><?= (float)$hl['scrap_qty'] ?></td>
                                    <td>
                                        <div><?= htmlspecialchars($hl['operator_name'] ?: $hl['logged_by'] ?: '-') ?></div>
                                        <?php if (!empty($hl['action_notes'])): ?>
                                            <div style="font-size:10px;color:#64748b;"><?= htmlspecialchars($hl['action_notes']) ?></div>
                                        <?php endif; ?>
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

    <!-- Rework Drawer -->
    <div class="cust-drawer-overlay" id="rwDrawerOverlay">
        <div class="cust-drawer" style="max-width: 520px; width: 95%;">
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group">
                    <span class="cust-drawer-title" id="rwDrawerTitle">Process Rework / Scrap</span>
                </div>
                <button type="button" class="cust-drawer-close" id="closeRwDrawerBtn">&times;</button>
            </div>
            <form id="rwPageForm" class="cust-drawer-body cust-form-simple-body">
                <input type="hidden" id="rwReqId" name="req_id" value="">
                <input type="hidden" id="rwProcCode" name="process_code" value="">
                <div class="cust-form-block">
                    <div class="cust-form-block-header" id="rwContextInfo">Job Card Stage</div>
                    <div class="cust-form-row" style="margin-bottom:10px;">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="rwPageOk">Rework Passed (OK) Qty <span class="req">*</span></label>
                            <input type="number" step="1" min="0" class="cust-form-input" id="rwPageOk" name="rework_ok_qty" required>
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="rwPageScrap">Final Scrap Qty</label>
                            <input type="number" step="1" min="0" class="cust-form-input" id="rwPageScrap" name="scrap_qty" value="0">
                        </div>
                    </div>
                    <div class="cust-form-row" style="margin-bottom:10px;">
                        <div class="cust-form-group full-width">
                            <label class="cust-form-label" for="rwPageOp">Technician / Operator</label>
                            <input type="text" class="cust-form-input" id="rwPageOp" name="operator_name" placeholder="Technician name...">
                        </div>
                    </div>
                    <div class="cust-form-row">
                        <div class="cust-form-group full-width">
                            <label class="cust-form-label" for="rwPageNotes">Rework / Scrap Notes</label>
                            <textarea class="cust-form-textarea" id="rwPageNotes" name="action_notes" rows="2" placeholder="Repair details or scrap reason..."></textarea>
                        </div>
                    </div>
                </div>
            </form>
            <div class="cust-drawer-footer">
                <button type="button" class="cust-btn cust-btn-secondary" id="cancelRwDrawerBtn">Cancel</button>
                <button type="submit" form="rwPageForm" class="cust-btn cust-btn-primary" id="submitRwPageBtn">Save Rework</button>
            </div>
        </div>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function () {
        const overlay = document.getElementById('rwDrawerOverlay');
        const form = document.getElementById('rwPageForm');
        const okIn = document.getElementById('rwPageOk');
        const scIn = document.getElementById('rwPageScrap');
        let maxPend = 0;

        document.querySelectorAll('.btn-open-rw').forEach(btn => {
            btn.addEventListener('click', function () {
                maxPend = parseFloat(this.dataset.pending || 0);
                document.getElementById('rwReqId').value = this.dataset.reqId;
                document.getElementById('rwProcCode').value = this.dataset.procCode;
                document.getElementById('rwDrawerTitle').textContent = `Rework — ${this.dataset.reqNo}`;
                document.getElementById('rwContextInfo').textContent = `${this.dataset.procName} (Pending: ${maxPend})`;
                okIn.value = maxPend; okIn.max = maxPend;
                scIn.value = 0; scIn.max = maxPend;
                overlay.classList.add('open');
                document.body.style.overflow = 'hidden';
            });
        });

        scIn?.addEventListener('input', function () {
            const s = Math.min(maxPend, Math.max(0, parseFloat(this.value || 0)));
            okIn.value = Math.max(0, parseFloat((maxPend - s).toFixed(4)));
        });
        okIn?.addEventListener('input', function () {
            const o = Math.min(maxPend, Math.max(0, parseFloat(this.value || 0)));
            if (o + parseFloat(scIn.value || 0) > maxPend) scIn.value = Math.max(0, parseFloat((maxPend - o).toFixed(4)));
        });

        function closeRw() { overlay.classList.remove('open'); document.body.style.overflow = ''; }
        document.getElementById('closeRwDrawerBtn')?.addEventListener('click', closeRw);
        document.getElementById('cancelRwDrawerBtn')?.addEventListener('click', closeRw);
        overlay?.addEventListener('click', e => { if (e.target === overlay) closeRw(); });

        form?.addEventListener('submit', function (e) {
            e.preventDefault();
            fetch('viros_api/viros_mes.php?action=log_rework', { method: 'POST', body: new FormData(form) })
                .then(r => r.json())
                .then(res => {
                    if (res.status) {
                        if (typeof showToast === 'function') showToast(res.message, 'success');
                        closeRw();
                        setTimeout(() => location.reload(), 550);
                    } else {
                        if (typeof showToast === 'function') showToast(res.message || 'Error', 'error');
                    }
                });
        });
    });
    </script>

<?php include_once 'viros_includes/viros_footer.php'; ?>
