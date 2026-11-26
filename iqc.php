<?php
$page_title = "IQC Inspection";
$extra_css  = ['viros_css/viros_customers.css'];
$extra_js   = ['viros_js/viros_iqc.js'];

require_once 'viros_config/viros_db.php';

// 1. Fetch KPI Statistics
$statSql = "
    SELECT 
        COUNT(*) AS total_iqc,
        SUM(CASE WHEN overall_decision = 'pass' THEN 1 ELSE 0 END) AS passed_iqc,
        SUM(CASE WHEN overall_decision IN ('hold', 'partial', 'fail') THEN 1 ELSE 0 END) AS flagged_iqc,
        (SELECT COUNT(*) FROM [dbo].[ve_inwards] WHERE inward_status IN ('pending_iqc', 'received')) AS pending_inwards
    FROM [dbo].[ve_iqc_inspections]
";
$statStmt = sqlsrv_query($conn, $statSql);
$stats = ($statStmt && $r = sqlsrv_fetch_array($statStmt, SQLSRV_FETCH_ASSOC)) ? $r : [
    'total_iqc' => 0, 'passed_iqc' => 0, 'flagged_iqc' => 0, 'pending_inwards' => 0
];

$totalIqc       = (int)($stats['total_iqc'] ?? 0);
$passedIqc      = (int)($stats['passed_iqc'] ?? 0);
$flaggedIqc     = (int)($stats['flagged_iqc'] ?? 0);
$pendingInwards = (int)($stats['pending_inwards'] ?? 0);

// 2. Fetch IQC List
$iqcSql = "
    SELECT 
        q.id, q.iqc_no,
        CONVERT(VARCHAR(10), q.iqc_date, 120) AS iqc_date,
        q.inward_id, q.inward_no, q.grn_id, q.grn_no, q.customer_code, q.overall_decision, q.inspector_name, q.remarks,
        c.customer_name,
        (SELECT COUNT(*) FROM [dbo].[ve_iqc_items] qi WHERE qi.iqc_id = q.id) AS line_count,
        ISNULL((SELECT SUM(accepted_qty) FROM [dbo].[ve_iqc_items] qi WHERE qi.iqc_id = q.id), 0) AS total_accepted,
        ISNULL((SELECT SUM(rejected_qty) FROM [dbo].[ve_iqc_items] qi WHERE qi.iqc_id = q.id), 0) AS total_rejected
    FROM [dbo].[ve_iqc_inspections] q
    LEFT JOIN [dbo].[ve_customers] c ON q.customer_code = c.customer_code
    ORDER BY q.id DESC
";
$iqcStmt = sqlsrv_query($conn, $iqcSql);
$iqcList = [];
if ($iqcStmt) {
    while ($row = sqlsrv_fetch_array($iqcStmt, SQLSRV_FETCH_ASSOC)) {
        $iqcList[] = $row;
    }
}

// 3. Fetch Material Inwards Pending IQC
$inwSql = "
    SELECT i.id, i.inward_no, i.customer_code, i.challan_no, c.customer_name
    FROM [dbo].[ve_inwards] i
    LEFT JOIN [dbo].[ve_customers] c ON i.customer_code = c.customer_code
    WHERE i.inward_status IN ('pending_iqc', 'received')
    ORDER BY i.id DESC
";
$inwStmt = sqlsrv_query($conn, $inwSql);
$pendingInwardList = [];
if ($inwStmt) {
    while ($ir = sqlsrv_fetch_array($inwStmt, SQLSRV_FETCH_ASSOC)) {
        $pendingInwardList[] = $ir;
    }
}

// 4. Fetch Active Customers for Filter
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

    <!-- Page Content Body -->
    <main class="erp-body">
        <div class="cust-page-container">

            <!-- 1. Top Action & Breadcrumb Bar -->
            <div class="cust-action-bar">
                <div class="cust-breadcrumb-wrap">
                    <a href="dashboard.php" class="cust-breadcrumb-link">Home</a>
                    <span class="cust-breadcrumb-separator">/</span>
                    <span class="cust-breadcrumb-link">Inventory (RM)</span>
                    <span class="cust-breadcrumb-separator">/</span>
                    <span class="cust-breadcrumb-current">IQC Inspection</span>
                    <span class="cust-badge-count" id="headerCountBadge"><?= number_format($totalIqc) ?> Inspections</span>
                </div>

                <div class="cust-action-buttons">
                    <button type="button" class="cust-btn cust-btn-secondary" id="refreshBtn" title="Refresh list" onclick="location.reload();">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="23 4 23 10 17 10"></polyline>
                            <polyline points="1 20 1 14 7 14"></polyline>
                            <path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"></path>
                        </svg>
                        <span>Refresh</span>
                    </button>

                    <button type="button" class="cust-btn cust-btn-secondary" id="exportBtn" title="Export IQC report">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                            <polyline points="7 10 12 15 17 10"></polyline>
                            <line x1="12" y1="15" x2="12" y2="3"></line>
                        </svg>
                        <span>Export CSV</span>
                    </button>

                    <button type="button" class="cust-btn cust-btn-primary" id="addIqcBtn">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                            <polyline points="9 11 12 14 22 4"></polyline>
                            <path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"></path>
                        </svg>
                        <span>Perform IQC</span>
                    </button>
                </div>
            </div>

            <!-- 2. KPI Summary Ribbon -->
            <div class="cust-stats-grid" style="grid-template-columns: repeat(4, 1fr);">
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Total IQC Inspections</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($totalIqc) ?></span>
                            <span class="cust-stat-badge badge-neutral">Completed</span>
                        </div>
                    </div>
                    <div class="cust-stat-icon-wrap">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="9 11 12 14 22 4"></polyline>
                            <path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"></path>
                        </svg>
                    </div>
                </div>

                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Fully Passed Lots</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($passedIqc) ?></span>
                            <span class="cust-stat-badge badge-up">Approved</span>
                        </div>
                    </div>
                    <div class="cust-stat-icon-wrap">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="20 6 9 17 4 12"></polyline>
                        </svg>
                    </div>
                </div>

                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Hold / Partial / Failed</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($flaggedIqc) ?></span>
                            <span class="cust-stat-badge badge-neutral">Deviations</span>
                        </div>
                    </div>
                    <div class="cust-stat-icon-wrap">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="12" cy="12" r="10"></circle>
                            <line x1="12" y1="8" x2="12" y2="12"></line>
                            <line x1="12" y1="16" x2="12.01" y2="16"></line>
                        </svg>
                    </div>
                </div>

                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Inwards Pending IQC</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($pendingInwards) ?></span>
                            <span class="cust-stat-badge badge-up">In Queue</span>
                        </div>
                    </div>
                    <div class="cust-stat-icon-wrap">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="12" cy="12" r="10"></circle>
                            <polyline points="12 6 12 12 16 14"></polyline>
                        </svg>
                    </div>
                </div>
            </div>

            <!-- 3. Search & Filter Bar -->
            <div class="cust-filter-card">
                <div class="cust-filter-left">
                    <div class="cust-search-box">
                        <span class="cust-search-icon">
                            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <circle cx="11" cy="11" r="8"></circle>
                                <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                            </svg>
                        </span>
                        <input type="text" class="cust-search-input" id="iqcSearchInput" placeholder="Search IQC no, GRN no, customer, inspector...">
                    </div>

                    <select class="cust-filter-select" id="customerFilter" aria-label="Filter by Customer">
                        <option value="">All Customers</option>
                        <?php foreach ($customersList as $c): ?>
                            <option value="<?= strtolower(htmlspecialchars($c['customer_code'])) ?>"><?= htmlspecialchars($c['customer_name']) ?> (<?= htmlspecialchars($c['customer_code']) ?>)</option>
                        <?php endforeach; ?>
                    </select>

                    <select class="cust-filter-select" id="decisionFilter" aria-label="Filter by Decision">
                        <option value="">All Decisions</option>
                        <option value="pass">Pass</option>
                        <option value="partial">Partial</option>
                        <option value="hold">Hold</option>
                        <option value="fail">Fail</option>
                    </select>
                </div>

                <div class="cust-filter-right">
                    <button type="button" class="cust-btn cust-btn-secondary" id="resetFiltersBtn" title="Reset Filters">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"></path>
                            <path d="M3 3v5h5"></path>
                        </svg>
                        <span>Reset</span>
                    </button>
                </div>
            </div>

            <!-- 4. IQC Table -->
            <div class="cust-table-card">
                <div class="cust-table-wrap">
                    <table class="cust-table" id="iqcTable">
                        <thead>
                            <tr>
                                <th>IQC No &amp; Date</th>
                                <th>Inward Ref</th>
                                <th>Customer</th>
                                <th>Inspector</th>
                                <th>Accepted / Rejected</th>
                                <th>Overall Decision</th>
                                <th class="col-actions">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="iqcTableBody">
                            <?php if (empty($iqcList)): ?>
                                <tr class="empty-state-row">
                                    <td colspan="7" style="text-align: center; padding: 36px 20px; color: #64748b;">
                                        No IQC records found. Click <strong>"Perform IQC"</strong> to inspect a pending GRN.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($iqcList as $q):
                                    $dec = strtolower($q['overall_decision'] ?? 'pass');
                                    $rowJson = htmlspecialchars(json_encode($q), ENT_QUOTES, 'UTF-8');
                                    $badgeClass = $dec === 'pass' ? 'badge-active' : ($dec === 'fail' ? 'badge-inactive' : 'badge-on-hold');
                                ?>
                                <tr data-customer="<?= strtolower(htmlspecialchars($q['customer_code'])) ?>" data-decision="<?= htmlspecialchars($dec) ?>" data-iqc='<?= $rowJson ?>'>
                                    <td>
                                        <span class="cust-badge" style="background: #f8fafc; border: 1px solid #cbd5e1; font-family: monospace; font-size: 10.5px; padding: 1px 6px; font-weight: 700;"><?= htmlspecialchars($q['iqc_no']) ?></span>
                                        <div style="font-size: 10px; color: #64748b; margin-top: 2px;"><?= htmlspecialchars($q['iqc_date']) ?></div>
                                    </td>
                                    <td>
                                        <span class="cust-badge" style="background: #f8fafc; border: 1px solid #cbd5e1; font-family: monospace; font-size: 10px; padding: 1px 5px;"><?= htmlspecialchars($q['inward_no'] ?: $q['grn_no'] ?: '-') ?></span>
                                    </td>
                                    <td>
                                        <div style="font-weight: 600; color: #0f172a;"><?= htmlspecialchars($q['customer_name'] ?? $q['customer_code']) ?></div>
                                        <div style="font-size: 10px; color: #94a3b8; font-family: monospace;"><?= htmlspecialchars($q['customer_code']) ?></div>
                                    </td>
                                    <td><?= htmlspecialchars($q['inspector_name']) ?></td>
                                    <td>
                                        <span style="color:#16a34a;font-weight:600;">Acc: <?= number_format((float)$q['total_accepted'], 2) ?></span>
                                        <?php if ((float)$q['total_rejected'] > 0): ?>
                                            <span style="color:#dc2626;font-weight:600;margin-left:6px;">Rej: <?= number_format((float)$q['total_rejected'], 2) ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="cust-badge <?= $badgeClass ?>"><span class="cust-badge-dot"></span> <?= strtoupper($dec) ?></span>
                                    </td>
                                    <td style="text-align: right;">
                                        <div class="cust-actions-cell" style="justify-content: flex-end;">
                                            <button type="button" class="cust-row-btn btn-view" title="View IQC Report">
                                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                                    <circle cx="12" cy="12" r="3"></circle>
                                                </svg>
                                            </button>
                                            <button type="button" class="cust-row-btn btn-print-iqc" title="Print A4 IQC Certificate">
                                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <polyline points="6 9 6 2 18 2 18 9"></polyline>
                                                    <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path>
                                                    <rect x="6" y="14" width="12" height="8"></rect>
                                                </svg>
                                            </button>
                                            <?php if ($dec === 'hold' || $dec === 'partial'): ?>
                                            <button type="button" class="cust-row-btn btn-resolve-hold" title="Resolve Hold / Re-Inspect" style="color: #d97706;">
                                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <polyline points="23 4 23 10 17 10"></polyline>
                                                    <path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"></path>
                                                </svg>
                                            </button>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <!-- 5. Table Footer Pagination -->
                <div class="cust-pagination-bar">
                    <span class="cust-page-info" id="paginationInfo">
                        Showing <strong><?= count($iqcList) ?></strong> of <strong><?= count($iqcList) ?></strong> IQC Inspections
                    </span>
                    <div class="cust-page-controls" id="paginationControls"></div>
                </div>
            </div>

        </div>
    </main>

    <!-- ====================================================================== -->
    <!-- Slide-Over Drawer: Perform IQC Inspection                              -->
    <!-- ====================================================================== -->
    <div class="cust-drawer-overlay" id="iqcDrawerOverlay">
        <div class="cust-drawer" style="max-width: 980px; width: 96%;">
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <polyline points="9 11 12 14 22 4"></polyline>
                        <path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"></path>
                    </svg>
                    <span class="cust-drawer-title">Incoming Quality Control (IQC) Inspection</span>
                </div>
                <button type="button" class="cust-drawer-close" id="closeDrawerBtn">&times;</button>
            </div>

            <form id="iqcForm" class="cust-drawer-body cust-form-simple-body" style="padding-bottom: 30px;">
                <input type="hidden" id="iqcId" name="iqcId" value="">
                <input type="hidden" id="iqcInwardId" name="iqcInwardId" value="">

                <div class="cust-form-block">
                    <div class="cust-form-block-header">Scan Material Inward Barcode</div>
                    <div class="cust-form-group full-width">
                        <label class="cust-form-label" for="iqcInwardScan">Scan Inward No <span class="req">*</span></label>
                        <div style="display: flex; gap: 8px; align-items: center;">
                            <input type="text" class="cust-form-input" id="iqcInwardScan" placeholder="Scan barcode and press Enter..." autocomplete="off" style="font-family: monospace; font-weight: 600; flex: 1;">
                            <button type="button" class="cust-btn cust-btn-primary" id="loadInwardScanBtn" style="height: 32px; padding: 0 14px;">Lookup</button>
                        </div>
                    </div>
                    <div id="iqcScannedInfo" style="display: none; margin-top: 8px; padding: 8px 10px; background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 4px; font-size: 11px; color: #166534;"></div>
                </div>

                <div id="iqcDetailsSection" style="display: none;">
                    <div class="cust-form-block">
                        <div class="cust-form-block-header">Inspection Header</div>
                        <div class="cust-form-row">
                            <div class="cust-form-group">
                                <label class="cust-form-label" for="iqcNo">IQC Number</label>
                                <input type="text" class="cust-form-input" id="iqcNo" name="iqcNo" placeholder="e.g. IQC-001">
                            </div>
                            <div class="cust-form-group">
                                <label class="cust-form-label" for="iqcDate">Inspection Date <span class="req">*</span></label>
                                <input type="date" class="cust-form-input" id="iqcDate" name="iqcDate" value="<?= date('Y-m-d') ?>" required>
                            </div>
                        </div>
                        <div class="cust-form-group full-width">
                            <label class="cust-form-label" for="iqcInspector">QC Inspector Name</label>
                            <input type="text" class="cust-form-input" id="iqcInspector" name="iqcInspector" value="<?= htmlspecialchars($_SESSION['full_name'] ?? 'QC Inspector') ?>">
                        </div>
                    </div>

                    <div class="cust-form-block">
                        <div class="cust-form-block-header">Item-Wise Quality Checks (AQL / Qty / Decision)</div>
                        <div style="border: 1px solid #e2e8f0; border-radius: 4px; overflow: visible;">
                            <table class="cust-table" style="font-size: 10.5px;">
                                <thead>
                                    <tr style="background: #f8fafc;">
                                        <th>Item &amp; Lot</th>
                                        <th style="width: 82px;">Rec Qty</th>
                                        <th style="width: 88px;">Sample</th>
                                        <th style="width: 95px;">Accepted</th>
                                        <th style="width: 92px;">Rejected</th>
                                        <th style="width: 105px;">Decision</th>
                                        <th style="width: 165px;">Reason</th>
                                    </tr>
                                </thead>
                                <tbody id="iqcItemsTableBody"></tbody>
                            </table>
                        </div>
                    </div>

                    <div class="cust-form-block">
                        <div class="cust-form-group full-width">
                            <label class="cust-form-label" for="iqcRemarks">Overall IQC Notes</label>
                            <textarea class="cust-form-textarea" id="iqcRemarks" name="iqcRemarks" rows="2" placeholder="Optional CoA / RoHS / MSL observations..."></textarea>
                        </div>
                    </div>
                </div>
            </form>

            <div class="cust-drawer-footer">
                <button type="button" class="cust-btn cust-btn-secondary" id="cancelDrawerBtn">Cancel</button>
                <button type="submit" form="iqcForm" class="cust-btn cust-btn-primary" id="saveIqcBtn" style="display: none;">Submit IQC Decision</button>
            </div>
        </div>
    </div>

    <!-- ====================================================================== -->
    <!-- Slide-Over Drawer: Quick View IQC Report                               -->
    <!-- ====================================================================== -->
    <div class="cust-drawer-overlay" id="viewIqcDrawerOverlay">
        <div class="cust-drawer" style="max-width: 760px; width: 95%;">
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                        <circle cx="12" cy="12" r="3"></circle>
                    </svg>
                    <span class="cust-drawer-title">IQC Inspection Report</span>
                </div>
                <button type="button" class="cust-drawer-close" id="closeViewDrawerBtn">&times;</button>
            </div>

            <div class="cust-drawer-body cust-view-simple-body">
                <div class="cust-view-block">
                    <div class="cust-view-block-header">Inspection Summary</div>
                    <div class="cust-view-grid">
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">IQC Number</span>
                            <span class="cust-view-txt" id="prevIqcNo" style="font-family: monospace; font-weight: 700;">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Overall Decision</span>
                            <span class="cust-view-txt" id="prevDecision">-</span>
                        </div>
                        <div class="cust-view-cell full-span">
                            <span class="cust-view-lbl">Customer</span>
                            <span class="cust-view-txt" id="prevCustomer" style="font-weight: 600;">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Inward Ref</span>
                            <span class="cust-view-txt" id="prevInwNo" style="font-family: monospace;">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Inspection Date</span>
                            <span class="cust-view-txt" id="prevIqcDate">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Inspector</span>
                            <span class="cust-view-txt" id="prevInspector">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Remarks</span>
                            <span class="cust-view-txt" id="prevRemarks">-</span>
                        </div>
                    </div>
                </div>

                <div class="cust-view-block">
                    <div class="cust-view-block-header">Inspected Line Items (<span id="prevLinesCount">0</span>)</div>
                    <div class="cust-table-wrap" style="max-height: 240px; overflow-y: auto;">
                        <table class="cust-table" style="font-size: 10.5px;">
                            <thead>
                                <tr style="background: #f8fafc;">
                                    <th>Item &amp; Lot</th>
                                    <th>Rec</th>
                                    <th>Acc</th>
                                    <th>Rej</th>
                                    <th>Decision</th>
                                    <th>Reason</th>
                                </tr>
                            </thead>
                            <tbody id="prevLinesTableBody"></tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="cust-drawer-footer">
                <button type="button" class="cust-btn cust-btn-secondary" id="closeViewDrawerFooterBtn">Close</button>
                <button type="button" class="cust-btn cust-btn-secondary" id="printIqcCertBtn">&#128424; Print IQC Certificate (A4)</button>
                <button type="button" class="cust-btn cust-btn-primary" id="resolveHoldFromViewBtn" style="display: none;">Resolve Hold / Re-Inspect</button>
            </div>
        </div>
    </div>

<?php include_once 'viros_includes/viros_footer.php'; ?>
