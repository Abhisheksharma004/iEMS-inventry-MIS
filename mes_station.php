<?php
$page_title = "Production Station";
$extra_css  = ['viros_css/viros_customers.css'];
$extra_js   = ['viros_js/viros_mes.js'];

require_once 'viros_config/viros_db.php';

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

// 1. KPI Statistics
$statSql = "
    SELECT 
        COUNT(*) AS total_logs,
        ISNULL(SUM(ok_qty), 0) AS total_ok,
        ISNULL(SUM(rej_qty), 0) AS total_rej
    FROM [dbo].[ve_production_logs]
";
$statStmt = sqlsrv_query($conn, $statSql);
$stats = ($statStmt && $r = sqlsrv_fetch_array($statStmt, SQLSRV_FETCH_ASSOC)) ? $r : [
    'total_logs' => 0, 'total_ok' => 0, 'total_rej' => 0
];
$totalLogs = (int)($stats['total_logs'] ?? 0);
$totalOk   = (float)($stats['total_ok'] ?? 0);
$totalRej  = (float)($stats['total_rej'] ?? 0);
$yieldPct  = ($totalOk + $totalRej) > 0 ? round(($totalOk / ($totalOk + $totalRej)) * 100, 1) : 100.0;

// 2. Fetch Job Card-wise Production Summary
$jobsSql = "
    SELECT r.id, r.req_no, CONVERT(VARCHAR(10), r.req_date, 120) AS req_date_str,
           r.po_number, r.part_number, r.customer_code, r.target_pcb_qty, r.target_floor, r.req_status,
           c.customer_name, b.part_id
    FROM [dbo].[ve_rm_requisitions] r
    LEFT JOIN [dbo].[ve_customers] c ON r.customer_code = c.customer_code
    LEFT JOIN [dbo].[ve_boms] b ON r.bom_id = b.id
    WHERE EXISTS (SELECT 1 FROM [dbo].[ve_production_logs] pl WHERE pl.req_id = r.id)
    ORDER BY r.id DESC
";
$jobsStmt = sqlsrv_query($conn, $jobsSql);
$jobsList = [];
while ($jobsStmt && $jr = sqlsrv_fetch_array($jobsStmt, SQLSRV_FETCH_ASSOC)) {
    $reqId = (int)$jr['id'];
    $partId = intval($jr['part_id'] ?? 0);

    // Raw production logs per process
    $plStmt = sqlsrv_query($conn, "
        SELECT process_code, ISNULL(SUM(ok_qty), 0) AS okq, ISNULL(SUM(rework_qty), 0) AS rwq, ISNULL(SUM(rej_qty), 0) AS rjq
        FROM [dbo].[ve_production_logs] WHERE req_id = ? GROUP BY process_code
    ", [$reqId]);
    $plMap = [];
    while ($plStmt && $pr = sqlsrv_fetch_array($plStmt, SQLSRV_FETCH_ASSOC)) {
        $plMap[$pr['process_code']] = ['ok' => (float)$pr['okq'], 'rw' => (float)$pr['rwq'], 'rej' => (float)$pr['rjq']];
    }

    // Rework logs per process
    $rwStmt = sqlsrv_query($conn, "
        SELECT process_code, ISNULL(SUM(rework_ok_qty), 0) AS rw_ok, ISNULL(SUM(scrap_qty), 0) AS rw_sc
        FROM [dbo].[ve_rework_logs] WHERE req_id = ? GROUP BY process_code
    ", [$reqId]);
    $rwMap = [];
    while ($rwStmt && $rr = sqlsrv_fetch_array($rwStmt, SQLSRV_FETCH_ASSOC)) {
        $rwMap[$rr['process_code']] = ['rw_ok' => (float)$rr['rw_ok'], 'rw_sc' => (float)$rr['rw_sc']];
    }

    $stages = [];
    if ($partId > 0) {
        $stStmt = sqlsrv_query($conn, "SELECT sequence_order, stage, process_code, process_name FROM [dbo].[ve_part_processes] WHERE part_id = ? ORDER BY sequence_order ASC, id ASC", [$partId]);
        while ($stStmt && $sr = sqlsrv_fetch_array($stStmt, SQLSRV_FETCH_ASSOC)) {
            $pc = $sr['process_code'];
            $rawOk = $plMap[$pc]['ok'] ?? 0;
            $rawRw = $plMap[$pc]['rw'] ?? 0;
            $rawRj = $plMap[$pc]['rej'] ?? 0;
            $rwOk  = $rwMap[$pc]['rw_ok'] ?? 0;
            $rwSc  = $rwMap[$pc]['rw_sc'] ?? 0;
            $stages[] = [
                'stage'        => $sr['stage'],
                'process_code' => $pc,
                'process_name' => $sr['process_name'],
                'ok'           => $rawOk + $rwOk,
                'pending_rw'   => max(0, $rawRw - $rwOk - $rwSc),
                'scrap'        => $rawRj + $rwSc,
                'done_raw'     => $rawOk + $rawRw + $rawRj
            ];
        }
    }

    $lastStage = !empty($stages) ? end($stages) : null;
    $firstStage = !empty($stages) ? $stages[0] : null;
    $finalOk = $lastStage ? $lastStage['ok'] : 0;
    $totalPendRw = array_sum(array_column($stages, 'pending_rw'));
    $totalScrap = array_sum(array_column($stages, 'scrap'));
    $anyLogged = array_sum(array_column($stages, 'done_raw')) > 0;
    $allDone = $lastStage && ($finalOk + $totalScrap >= (float)$jr['target_pcb_qty'] - 0.0001) && $totalPendRw <= 0;

    $jr['stages'] = $stages;
    $jr['final_ok'] = $finalOk;
    $jr['pending_rw'] = $totalPendRw;
    $jr['total_scrap'] = $totalScrap;
    $jr['prod_status'] = $allDone ? 'completed' : ($anyLogged ? 'in_progress' : 'not_started');
    $jobsList[] = $jr;
}

// 3. Fetch Active Customers
$custSql = "SELECT customer_code, customer_name FROM [dbo].[ve_customers] WHERE account_status = 'active' ORDER BY customer_name ASC";
$custStmt = sqlsrv_query($conn, $custSql);
$customersList = [];
if ($custStmt) {
    while ($cr = sqlsrv_fetch_array($custStmt, SQLSRV_FETCH_ASSOC)) {
        $customersList[] = $cr;
    }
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
                    <span class="cust-breadcrumb-current">Production Station</span>
                    <span class="cust-badge-count"><?= number_format($totalLogs) ?> Stage Logs</span>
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

                    <button type="button" class="cust-btn cust-btn-secondary" id="exportBtn" title="Export MES Jobs to CSV">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                            <polyline points="7 10 12 15 17 10"></polyline>
                            <line x1="12" y1="15" x2="12" y2="3"></line>
                        </svg>
                        <span>Export CSV</span>
                    </button>

                    <button type="button" class="cust-btn cust-btn-primary" id="scanJobCardBtn">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                            <path d="M3 7V5a2 2 0 0 1 2-2h2"></path>
                            <path d="M17 3h2a2 2 0 0 1 2 2v2"></path>
                            <path d="M21 17v2a2 2 0 0 1-2 2h-2"></path>
                            <path d="M7 21H5a2 2 0 0 1-2-2v-2"></path>
                            <line x1="7" y1="12" x2="17" y2="12"></line>
                        </svg>
                        <span>Scan Job Card</span>
                    </button>
                </div>
            </div>

            <!-- 2. KPI Summary Ribbon -->
            <div class="cust-stats-grid" style="grid-template-columns: repeat(4, 1fr);">
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Stage Entries</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($totalLogs) ?></span>
                            <span class="cust-stat-badge badge-neutral">MES Logs</span>
                        </div>
                    </div>
                </div>
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Total OK Qty</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value" style="color:#16a34a;"><?= rtrim(rtrim(number_format($totalOk, 2, '.', ','), '0'), '.') ?></span>
                            <span class="cust-stat-badge badge-up">Passed</span>
                        </div>
                    </div>
                </div>
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Total Rejected</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value" style="color:<?= $totalRej > 0 ? '#dc2626' : '#0f172a' ?>;"><?= rtrim(rtrim(number_format($totalRej, 2, '.', ','), '0'), '.') ?></span>
                            <span class="cust-stat-badge badge-neutral">Rework / Scrap</span>
                        </div>
                    </div>
                </div>
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Stage Yield %</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= $yieldPct ?>%</span>
                            <span class="cust-stat-badge badge-up">Quality</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 3. Filter Bar -->
            <div class="cust-filter-card">
                <div class="cust-filter-left">
                    <div class="cust-search-box">
                        <span class="cust-search-icon">
                            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <circle cx="11" cy="11" r="8"></circle>
                                <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                            </svg>
                        </span>
                        <input type="text" class="cust-search-input" id="mesSearchInput" placeholder="Search Job Card, part, process, operator...">
                    </div>

                    <select class="cust-filter-select" id="customerFilter">
                        <option value="">All Customers</option>
                        <?php foreach ($customersList as $c): ?>
                            <option value="<?= strtolower(htmlspecialchars($c['customer_code'])) ?>"><?= htmlspecialchars($c['customer_name']) ?></option>
                        <?php endforeach; ?>
                    </select>

                    <select class="cust-filter-select" id="stageFilter">
                        <option value="">All Statuses</option>
                        <option value="not_started">Not Started</option>
                        <option value="in_progress">In Progress</option>
                        <option value="completed">Completed</option>
                    </select>
                </div>
                <div class="cust-filter-right">
                    <button type="button" class="cust-btn cust-btn-secondary" id="resetFiltersBtn">Reset</button>
                </div>
            </div>

            <!-- 4. Job Card-wise Production Progress Table -->
            <div class="cust-table-card">
                <div class="cust-table-wrap">
                    <table class="cust-table" id="mesTable">
                        <thead>
                            <tr>
                                <th>Job Card / Req No</th>
                                <th>Part &amp; Customer</th>
                                <th>Target</th>
                                <th>Stage-by-Stage Production Flow</th>
                                <th>Final Output</th>
                                <th>Status</th>
                                <th class="col-actions">Action</th>
                            </tr>
                        </thead>
                        <tbody id="mesTableBody">
                            <?php if (empty($jobsList)): ?>
                                <tr class="empty-state-row">
                                    <td colspan="7" style="text-align:center;padding:36px;color:#64748b;">
                                        No MES production recorded yet. Click <strong>"Scan Job Card"</strong> above and scan a Job Card barcode to log stage output.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($jobsList as $jb):
                                    $pst = $jb['prod_status'];
                                    $pstBadge = $pst === 'completed' ? 'badge-active' : ($pst === 'in_progress' ? 'badge-on-hold' : 'badge-inactive');
                                    $pstLabel = $pst === 'completed' ? 'Completed' : ($pst === 'in_progress' ? 'In Progress' : 'Not Started');
                                    $stageSummary = implode(' -> ', array_map(function($s) {
                                        $txt = $s['process_code'] . ': ' . $s['ok'] . ' OK';
                                        if ($s['pending_rw'] > 0) $txt .= ' / ' . $s['pending_rw'] . ' Rw';
                                        if ($s['scrap'] > 0) $txt .= ' / ' . $s['scrap'] . ' Rej';
                                        return $txt;
                                    }, $jb['stages']));
                                    $jobJson = htmlspecialchars(json_encode([
                                        'req_no'         => $jb['req_no'],
                                        'req_date_str'   => $jb['req_date_str'],
                                        'target_floor'   => $jb['target_floor'],
                                        'part_number'    => $jb['part_number'],
                                        'customer'       => $jb['customer_name'] ?? $jb['customer_code'],
                                        'po_number'      => $jb['po_number'] ?: '',
                                        'target_pcb_qty' => $jb['target_pcb_qty'],
                                        'stages_summary' => $stageSummary,
                                        'final_ok'       => $jb['final_ok'],
                                        'pending_rw'     => $jb['pending_rw'],
                                        'total_scrap'    => $jb['total_scrap'],
                                        'status'         => $pstLabel
                                    ]), ENT_QUOTES, 'UTF-8');
                                ?>
                                <tr data-customer="<?= strtolower(htmlspecialchars($jb['customer_code'])) ?>" data-stage="<?= htmlspecialchars($pst) ?>" data-job='<?= $jobJson ?>'>
                                    <td>
                                        <span class="cust-badge" style="background:#f8fafc;border:1px solid #cbd5e1;font-family:monospace;font-size:10.5px;padding:1px 6px;font-weight:700;"><?= htmlspecialchars($jb['req_no']) ?></span>
                                        <div style="font-size:10px;color:#64748b;margin-top:2px;"><?= htmlspecialchars($jb['target_floor']) ?> &bull; <?= htmlspecialchars($jb['req_date_str']) ?></div>
                                    </td>
                                    <td>
                                        <div style="font-family:monospace;font-weight:600;"><?= htmlspecialchars($jb['part_number']) ?></div>
                                        <div style="font-size:10px;color:#64748b;"><?= htmlspecialchars($jb['customer_name'] ?? $jb['customer_code']) ?><?= $jb['po_number'] ? ' &bull; ' . htmlspecialchars($jb['po_number']) : '' ?></div>
                                    </td>
                                    <td><strong><?= rtrim(rtrim(number_format((float)$jb['target_pcb_qty'], 4, '.', ','), '0'), '.') ?></strong> PCBs</td>
                                    <td>
                                        <div style="display:flex;flex-wrap:wrap;gap:4px;align-items:center;">
                                            <?php foreach ($jb['stages'] as $sIdx => $st): ?>
                                                <?php if ($sIdx > 0): ?><span style="color:#94a3b8;font-size:10px;">&rarr;</span><?php endif; ?>
                                                <span title="<?= htmlspecialchars($st['process_name']) ?>" style="display:inline-flex;align-items:center;gap:3px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:4px;padding:2px 6px;font-size:10px;">
                                                    <strong style="color:#0f172a;font-family:monospace;"><?= htmlspecialchars($st['process_code']) ?>:</strong>
                                                    <span style="color:#16a34a;font-weight:700;"><?= $st['ok'] ?> OK</span>
                                                    <?php if ($st['pending_rw'] > 0): ?>
                                                        <span style="color:#d97706;font-weight:700;">/ <?= $st['pending_rw'] ?> Rw</span>
                                                    <?php endif; ?>
                                                    <?php if ($st['scrap'] > 0): ?>
                                                        <span style="color:#dc2626;font-weight:700;">/ <?= $st['scrap'] ?> Rej</span>
                                                    <?php endif; ?>
                                                </span>
                                            <?php endforeach; ?>
                                        </div>
                                    </td>
                                    <td>
                                        <span style="color:#16a34a;font-weight:700;"><?= $jb['final_ok'] ?> OK</span>
                                        <?php if ($jb['pending_rw'] > 0): ?>
                                            <div style="font-size:10px;color:#d97706;font-weight:600;"><?= $jb['pending_rw'] ?> In Rework</div>
                                        <?php endif; ?>
                                        <?php if ($jb['total_scrap'] > 0): ?>
                                            <div style="font-size:10px;color:#dc2626;font-weight:600;"><?= $jb['total_scrap'] ?> Rejected</div>
                                        <?php endif; ?>
                                    </td>
                                    <td><span class="cust-badge <?= $pstBadge ?>"><span class="cust-badge-dot"></span> <?= $pstLabel ?></span></td>
                                    <td style="text-align:right;">
                                        <div class="cust-actions-cell" style="justify-content:flex-end;">
                                            <button type="button" class="cust-row-btn btn-view-job" data-req-no="<?= htmlspecialchars($jb['req_no']) ?>" title="View Production Details">
                                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                                    <circle cx="12" cy="12" r="3"></circle>
                                                </svg>
                                            </button>
                                            <button type="button" class="cust-row-btn btn-print-mes" data-req-no="<?= htmlspecialchars($jb['req_no']) ?>" title="Print MES Production Report">
                                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <polyline points="6 9 6 2 18 2 18 9"></polyline>
                                                    <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path>
                                                    <rect x="6" y="14" width="12" height="8"></rect>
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

                <div class="cust-pagination-bar">
                    <span class="cust-page-info" id="paginationInfo">
                        Showing <strong><?= count($jobsList) ?></strong> of <strong><?= count($jobsList) ?></strong> Job Cards
                    </span>
                </div>
            </div>

        </div>
    </main>

    <!-- Drawer: Scan Job Card & Log Stage Production -->
    <div class="cust-drawer-overlay" id="mesDrawerOverlay">
        <div class="cust-drawer" style="max-width: 860px; width: 96%;">
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group">
                    <span class="cust-drawer-title" id="mesDrawerTitle">Production Station — Scan Job Card</span>
                </div>
                <button type="button" class="cust-drawer-close" id="closeMesDrawerBtn">&times;</button>
            </div>

            <div class="cust-drawer-body cust-view-simple-body">
                <div class="cust-form-block" id="mesScanLookupBlock">
                    <div class="cust-form-block-header">Step 1: Scan Job Card Barcode</div>
                    <div style="display:flex;gap:8px;align-items:center;">
                        <input type="text" class="cust-form-input" id="mesJobScanInput" placeholder="Scan Job Card / Req No (e.g. REQ-001) and press Enter..." autocomplete="off" style="font-family:monospace;font-weight:600;flex:1;">
                        <button type="button" class="cust-btn cust-btn-primary" id="lookupJobBtn" style="height:32px;padding:0 14px;">Lookup</button>
                    </div>
                    <div id="mesScanBanner" style="display:none;margin-top:8px;padding:8px 10px;border-radius:4px;font-size:11px;border:1px solid #fecaca;background:#fef2f2;color:#b91c1c;"></div>
                </div>

                <div id="mesJobDetailsArea" style="display:none;">
                    <input type="hidden" id="mesReqId" value="">
                    <div class="cust-view-block">
                        <div class="cust-view-block-header">Job Card Summary</div>
                        <div id="mesJobSummary" style="font-size:11.5px;color:#0f172a;"></div>
                    </div>

                    <div class="cust-view-block">
                        <div class="cust-view-block-header">Process Routing Progress (Click "Log Entry" on a Stage)</div>
                        <div class="cust-table-wrap" style="max-height:220px;overflow-y:auto;">
                            <table class="cust-table" style="font-size:10.5px;">
                                <thead>
                                    <tr style="background:#f8fafc;">
                                        <th style="width:40px;">Seq</th>
                                        <th style="width:55px;">Stage</th>
                                        <th>Process / Operation</th>
                                        <th style="width:60px;">OK Qty</th>
                                        <th style="width:72px;">Rework</th>
                                        <th style="width:68px;">Rej / Scrap</th>
                                        <th style="width:72px;">Remaining</th>
                                        <th style="width:90px;text-align:right;">Action</th>
                                    </tr>
                                </thead>
                                <tbody id="mesStagesBody"></tbody>
                            </table>
                        </div>
                    </div>

                    <form id="mesStageForm" class="cust-form-block" style="display:none;background:#f8fafc;border:1px solid #cbd5e1;border-radius:6px;padding:14px;">
                        <input type="hidden" id="mesProcessCode" name="process_code" value="">
                        <div class="cust-form-block-header" id="mesStageFormTitle" style="margin-bottom:10px;">Log Stage Output</div>
                        <div class="cust-form-row" style="margin-bottom:10px;grid-template-columns:repeat(3,1fr);">
                            <div class="cust-form-group">
                                <label class="cust-form-label" for="mesOkQty">OK Qty <span class="req">*</span></label>
                                <input type="number" step="1" min="0" class="cust-form-input" id="mesOkQty" name="ok_qty" value="0" required>
                            </div>
                            <div class="cust-form-group">
                                <label class="cust-form-label" for="mesReworkQty">Rework Qty</label>
                                <input type="number" step="1" min="0" class="cust-form-input" id="mesReworkQty" name="rework_qty" value="0">
                            </div>
                            <div class="cust-form-group">
                                <label class="cust-form-label" for="mesRejQty">Rejected (Scrap) Qty</label>
                                <input type="number" step="1" min="0" class="cust-form-input" id="mesRejQty" name="rej_qty" value="0">
                            </div>
                        </div>
                        <div class="cust-form-row" style="margin-bottom:10px;">
                            <div class="cust-form-group">
                                <label class="cust-form-label" for="mesShiftName">Shift</label>
                                <select class="cust-form-select" id="mesShiftName" name="shift_name">
                                    <option value="Shift A">Shift A (Day)</option>
                                    <option value="Shift B">Shift B (Evening)</option>
                                    <option value="Shift C">Shift C (Night)</option>
                                </select>
                            </div>
                            <div class="cust-form-group">
                                <label class="cust-form-label" for="mesOperatorName">Operator Name</label>
                                <input type="text" class="cust-form-input" id="mesOperatorName" name="operator_name" placeholder="Operator name...">
                            </div>
                        </div>
                        <div class="cust-form-row" style="margin-bottom:12px;">
                            <div class="cust-form-group full-width">
                                <label class="cust-form-label" for="mesRejReason">Rejection Reason (if Rej &gt; 0)</label>
                                <input type="text" class="cust-form-input" id="mesRejReason" name="rej_reason" placeholder="e.g. Solder bridge, tombstoning, missing component...">
                            </div>
                        </div>
                        <div style="display:flex;justify-content:flex-end;">
                            <button type="submit" class="cust-btn cust-btn-primary" id="saveMesStageBtn" style="height:32px;padding:0 18px;">Save Stage Production</button>
                        </div>
                    </form>

                    <form id="mesReworkForm" class="cust-form-block" style="display:none;background:#fffbeb;border:1px solid #fde68a;border-radius:6px;padding:14px;">
                        <input type="hidden" id="rwProcessCode" name="process_code" value="">
                        <div class="cust-form-block-header" id="mesReworkFormTitle" style="margin-bottom:10px;color:#92400e;">Rework / Scrap Rejected PCBs</div>
                        <div class="cust-form-row" style="margin-bottom:10px;">
                            <div class="cust-form-group">
                                <label class="cust-form-label" for="rwOkQty">Rework Passed (OK) Qty <span class="req">*</span></label>
                                <input type="number" step="1" min="0" class="cust-form-input" id="rwOkQty" name="rework_ok_qty" value="0" required>
                            </div>
                            <div class="cust-form-group">
                                <label class="cust-form-label" for="rwScrapQty">Final Scrap Qty</label>
                                <input type="number" step="1" min="0" class="cust-form-input" id="rwScrapQty" name="scrap_qty" value="0">
                            </div>
                        </div>
                        <div class="cust-form-row" style="margin-bottom:12px;">
                            <div class="cust-form-group">
                                <label class="cust-form-label" for="rwOperatorName">Technician / Operator</label>
                                <input type="text" class="cust-form-input" id="rwOperatorName" name="operator_name" placeholder="Technician name...">
                            </div>
                            <div class="cust-form-group">
                                <label class="cust-form-label" for="rwNotes">Rework / Scrap Notes</label>
                                <input type="text" class="cust-form-input" id="rwNotes" name="action_notes" placeholder="e.g. Touch-up done, IC replaced...">
                            </div>
                        </div>
                        <div style="display:flex;justify-content:flex-end;gap:8px;">
                            <button type="button" class="cust-btn cust-btn-secondary" id="cancelRwBtn" style="height:32px;">Cancel</button>
                            <button type="submit" class="cust-btn cust-btn-primary" id="saveRwBtn" style="height:32px;padding:0 18px;">Save Rework</button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="cust-drawer-footer">
                <button type="button" class="cust-btn cust-btn-secondary" id="printMesReportBtn" style="display:none;">
                    <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <polyline points="6 9 6 2 18 2 18 9"></polyline>
                        <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path>
                        <rect x="6" y="14" width="12" height="8"></rect>
                    </svg>
                    <span>Print Production Report</span>
                </button>
                <button type="button" class="cust-btn cust-btn-secondary" id="closeMesFooterBtn">Close</button>
            </div>
        </div>
    </div>

<?php include_once 'viros_includes/viros_footer.php'; ?>
