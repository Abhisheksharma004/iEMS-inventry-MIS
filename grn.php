<?php
$page_title = "GRN";
$extra_css  = ['viros_css/viros_customers.css'];
$extra_js   = ['viros_js/viros_grn.js'];

require_once 'viros_config/viros_db.php';

// 1. Fetch KPI Statistics
$statSql = "
    SELECT 
        COUNT(*) AS total_grns,
        SUM(CASE WHEN grn_status = 'pending_iqc' THEN 1 ELSE 0 END) AS pending_iqc,
        SUM(CASE WHEN grn_status = 'iqc_completed' THEN 1 ELSE 0 END) AS iqc_done,
        (SELECT COUNT(*) FROM [dbo].[ve_inwards] WHERE inward_status = 'received') AS awaiting_grn
    FROM [dbo].[ve_grns]
";
$statStmt = sqlsrv_query($conn, $statSql);
$stats = ($statStmt && $r = sqlsrv_fetch_array($statStmt, SQLSRV_FETCH_ASSOC)) ? $r : [
    'total_grns' => 0, 'pending_iqc' => 0, 'iqc_done' => 0, 'awaiting_grn' => 0
];

$totalGrns   = (int)($stats['total_grns'] ?? 0);
$pendingIqc  = (int)($stats['pending_iqc'] ?? 0);
$iqcDone     = (int)($stats['iqc_done'] ?? 0);
$awaitingGrn = (int)($stats['awaiting_grn'] ?? 0);

// 2. Fetch GRN List
$grnSql = "
    SELECT 
        g.id, g.grn_no,
        CONVERT(VARCHAR(10), g.grn_date, 120) AS grn_date,
        g.inward_id, g.inward_no, g.customer_code, g.po_number, g.challan_no,
        g.grn_status, g.received_by, g.remarks,
        c.customer_name,
        (SELECT COUNT(*) FROM [dbo].[ve_grn_items] gi WHERE gi.grn_id = g.id) AS line_count,
        ISNULL((SELECT SUM(reel_count) FROM [dbo].[ve_grn_items] gi WHERE gi.grn_id = g.id), 0) AS total_reels,
        ISNULL((SELECT SUM(received_qty) FROM [dbo].[ve_grn_items] gi WHERE gi.grn_id = g.id), 0) AS total_received_qty
    FROM [dbo].[ve_grns] g
    LEFT JOIN [dbo].[ve_customers] c ON g.customer_code = c.customer_code
    ORDER BY g.id DESC
";
$grnStmt = sqlsrv_query($conn, $grnSql);
$grns = [];
if ($grnStmt) {
    while ($row = sqlsrv_fetch_array($grnStmt, SQLSRV_FETCH_ASSOC)) {
        $grns[] = $row;
    }
}

// 3. Fetch Pending Inwards (ready for GRN)
$inwSql = "
    SELECT i.id, i.inward_no, i.customer_code, i.challan_no, c.customer_name
    FROM [dbo].[ve_inwards] i
    LEFT JOIN [dbo].[ve_customers] c ON i.customer_code = c.customer_code
    WHERE i.inward_status = 'received'
    ORDER BY i.id DESC
";
$inwStmt = sqlsrv_query($conn, $inwSql);
$pendingInwards = [];
if ($inwStmt) {
    while ($ir = sqlsrv_fetch_array($inwStmt, SQLSRV_FETCH_ASSOC)) {
        $pendingInwards[] = $ir;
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
                    <span class="cust-breadcrumb-current">Goods Receipt Note (GRN)</span>
                    <span class="cust-badge-count" id="headerCountBadge"><?= number_format($totalGrns) ?> GRNs</span>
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

                    <button type="button" class="cust-btn cust-btn-secondary" id="exportBtn" title="Export GRNs to CSV">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                            <polyline points="7 10 12 15 17 10"></polyline>
                            <line x1="12" y1="15" x2="12" y2="3"></line>
                        </svg>
                        <span>Export CSV</span>
                    </button>

                    <button type="button" class="cust-btn cust-btn-primary" id="addGrnBtn">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                            <line x1="12" y1="5" x2="12" y2="19"></line>
                            <line x1="5" y1="12" x2="19" y2="12"></line>
                        </svg>
                        <span>Generate GRN</span>
                    </button>
                </div>
            </div>

            <!-- 2. KPI Summary Ribbon -->
            <div class="cust-stats-grid" style="grid-template-columns: repeat(4, 1fr);">
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Total GRNs</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($totalGrns) ?></span>
                            <span class="cust-stat-badge badge-neutral">Receipts</span>
                        </div>
                    </div>
                    <div class="cust-stat-icon-wrap">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                            <polyline points="14 2 14 8 20 8"></polyline>
                        </svg>
                    </div>
                </div>

                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Pending IQC</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($pendingIqc) ?></span>
                            <span class="cust-stat-badge badge-neutral">QC Queue</span>
                        </div>
                    </div>
                    <div class="cust-stat-icon-wrap">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="12" cy="12" r="10"></circle>
                            <polyline points="12 6 12 12 16 14"></polyline>
                        </svg>
                    </div>
                </div>

                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">IQC Completed</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($iqcDone) ?></span>
                            <span class="cust-stat-badge badge-up">Verified</span>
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
                        <span class="cust-stat-label">Inwards Awaiting GRN</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($awaitingGrn) ?></span>
                            <span class="cust-stat-badge badge-up">Ready to Receive</span>
                        </div>
                    </div>
                    <div class="cust-stat-icon-wrap">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                            <polyline points="17 8 12 3 7 8"></polyline>
                            <line x1="12" y1="3" x2="12" y2="15"></line>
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
                        <input type="text" class="cust-search-input" id="grnSearchInput" placeholder="Search GRN no, inward no, challan, customer...">
                    </div>

                    <select class="cust-filter-select" id="customerFilter" aria-label="Filter by Customer">
                        <option value="">All Customers</option>
                        <?php foreach ($customersList as $c): ?>
                            <option value="<?= strtolower(htmlspecialchars($c['customer_code'])) ?>"><?= htmlspecialchars($c['customer_name']) ?> (<?= htmlspecialchars($c['customer_code']) ?>)</option>
                        <?php endforeach; ?>
                    </select>

                    <select class="cust-filter-select" id="statusFilter" aria-label="Filter by Status">
                        <option value="">All Statuses</option>
                        <option value="pending_iqc">Pending IQC</option>
                        <option value="iqc_in_progress">IQC In Progress</option>
                        <option value="iqc_completed">IQC Completed</option>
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

            <!-- 4. GRN Table -->
            <div class="cust-table-card">
                <div class="cust-table-wrap">
                    <table class="cust-table" id="grnTable">
                        <thead>
                            <tr>
                                <th>GRN No &amp; Date</th>
                                <th>Inward Ref</th>
                                <th>Customer</th>
                                <th>Challan &amp; PO</th>
                                <th>Lines &amp; Reels</th>
                                <th>Verified Qty</th>
                                <th>GRN Status</th>
                                <th class="col-actions">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="grnTableBody">
                            <?php if (empty($grns)): ?>
                                <tr class="empty-state-row">
                                    <td colspan="8" style="text-align: center; padding: 36px 20px; color: #64748b;">
                                        No GRN records found. Click <strong>"Generate GRN"</strong> to receive a pending Material Inward.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($grns as $g):
                                    $st = strtolower($g['grn_status'] ?? 'pending_iqc');
                                    $rowJson = htmlspecialchars(json_encode($g), ENT_QUOTES, 'UTF-8');
                                    $stClass = $st === 'iqc_completed' ? 'badge-active' : 'badge-on-hold';
                                    $stLabel = $st === 'iqc_completed' ? 'IQC Completed' : ($st === 'iqc_in_progress' ? 'IQC In Progress' : 'Pending IQC');
                                ?>
                                <tr data-customer="<?= strtolower(htmlspecialchars($g['customer_code'])) ?>" data-status="<?= htmlspecialchars($st) ?>" data-grn='<?= $rowJson ?>'>
                                    <td>
                                        <span class="cust-badge" style="background: #f8fafc; border: 1px solid #cbd5e1; font-family: monospace; font-size: 10.5px; padding: 1px 6px; font-weight: 700;"><?= htmlspecialchars($g['grn_no']) ?></span>
                                        <div style="font-size: 10px; color: #64748b; margin-top: 2px;"><?= htmlspecialchars($g['grn_date']) ?></div>
                                    </td>
                                    <td>
                                        <span class="cust-badge" style="background: #f8fafc; border: 1px solid #cbd5e1; font-family: monospace; font-size: 10px; padding: 1px 5px;"><?= htmlspecialchars($g['inward_no']) ?></span>
                                    </td>
                                    <td>
                                        <div style="font-weight: 600; color: #0f172a;"><?= htmlspecialchars($g['customer_name'] ?? $g['customer_code']) ?></div>
                                        <div style="font-size: 10px; color: #94a3b8; font-family: monospace;"><?= htmlspecialchars($g['customer_code']) ?></div>
                                    </td>
                                    <td>
                                        <div style="font-size: 11px;"><strong>DC:</strong> <?= htmlspecialchars($g['challan_no'] ?: '-') ?></div>
                                        <div style="font-size: 10px; color: #64748b;"><strong>PO:</strong> <?= htmlspecialchars($g['po_number'] ?: '-') ?></div>
                                    </td>
                                    <td>
                                        <strong><?= (int)$g['line_count'] ?></strong> item(s)
                                        <div style="font-size: 10px; color: #64748b;"><?= number_format((int)$g['total_reels']) ?> Reels/Packs</div>
                                    </td>
                                    <td>
                                        <strong><?= number_format((float)$g['total_received_qty'], 2) ?></strong>
                                    </td>
                                    <td>
                                        <span class="cust-badge <?= $stClass ?>"><span class="cust-badge-dot"></span> <?= $stLabel ?></span>
                                    </td>
                                    <td style="text-align: right;">
                                        <div class="cust-actions-cell" style="justify-content: flex-end;">
                                            <button type="button" class="cust-row-btn btn-view" title="Quick View GRN">
                                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                                    <circle cx="12" cy="12" r="3"></circle>
                                                </svg>
                                            </button>
                                            <?php if ($st === 'pending_iqc'): ?>
                                            <button type="button" class="cust-row-btn btn-delete" title="Delete GRN">
                                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <polyline points="3 6 5 6 21 6"></polyline>
                                                    <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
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
                        Showing <strong><?= count($grns) ?></strong> of <strong><?= count($grns) ?></strong> GRNs
                    </span>
                    <div class="cust-page-controls" id="paginationControls"></div>
                </div>
            </div>

        </div>
    </main>

    <!-- ====================================================================== -->
    <!-- Slide-Over Drawer: Generate GRN from Material Inward                   -->
    <!-- ====================================================================== -->
    <div class="cust-drawer-overlay" id="grnDrawerOverlay">
        <div class="cust-drawer" style="max-width: 860px; width: 95%;">
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                        <polyline points="14 2 14 8 20 8"></polyline>
                    </svg>
                    <span class="cust-drawer-title">Generate Goods Receipt Note (GRN)</span>
                </div>
                <button type="button" class="cust-drawer-close" id="closeDrawerBtn">&times;</button>
            </div>

            <form id="grnForm" class="cust-drawer-body cust-form-simple-body" style="padding-bottom: 30px;">
                <!-- Block 1: GRN Header -->
                <div class="cust-form-block">
                    <div class="cust-form-block-header">GRN &amp; Inward Selection</div>
                    <div class="cust-form-row">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="grnNo">GRN Number</label>
                            <input type="text" class="cust-form-input" id="grnNo" name="grnNo" placeholder="e.g. GRN-001">
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="grnDate">GRN Date <span class="req">*</span></label>
                            <input type="date" class="cust-form-input" id="grnDate" name="grnDate" value="<?= date('Y-m-d') ?>" required>
                        </div>
                    </div>

                    <div class="cust-form-group full-width">
                        <label class="cust-form-label" for="grnInwardId">Select Pending Material Inward <span class="req">*</span></label>
                        <select class="cust-form-select" id="grnInwardId" name="grnInwardId" required>
                            <option value="">-- Select Material Inward --</option>
                            <?php foreach ($pendingInwards as $inw): ?>
                                <option value="<?= (int)$inw['id'] ?>"><?= htmlspecialchars($inw['inward_no']) ?> — <?= htmlspecialchars($inw['customer_name'] ?? $inw['customer_code']) ?> (Challan: <?= htmlspecialchars($inw['challan_no']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <!-- Block 2: Physical Verification Table -->
                <div class="cust-form-block">
                    <div class="cust-form-block-header">Physical Quantity Verification (Short / Excess Check)</div>
                    <div style="border: 1px solid #e2e8f0; border-radius: 4px; overflow: visible;">
                        <table class="cust-table" style="font-size: 10.5px;">
                            <thead>
                                <tr style="background: #f8fafc;">
                                    <th style="width: 28px;">#</th>
                                    <th>Item Code &amp; Name</th>
                                    <th style="width: 105px;">Lot / Batch</th>
                                    <th style="width: 55px;">Reels</th>
                                    <th style="width: 80px;">Challan Qty</th>
                                    <th style="width: 90px;">Verified Qty</th>
                                    <th style="width: 75px;">Diff</th>
                                    <th style="width: 120px;">Remarks</th>
                                </tr>
                            </thead>
                            <tbody id="grnItemsTableBody">
                                <tr>
                                    <td colspan="8" style="text-align: center; padding: 20px; color: #94a3b8;">
                                        Select a Material Inward above to load items for GRN verification.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Block 3: Remarks -->
                <div class="cust-form-block">
                    <div class="cust-form-group full-width">
                        <label class="cust-form-label" for="grnRemarks">GRN Notes / Discrepancy Remarks</label>
                        <textarea class="cust-form-textarea" id="grnRemarks" name="grnRemarks" rows="2" placeholder="Optional store verification remarks..."></textarea>
                    </div>
                </div>
            </form>

            <div class="cust-drawer-footer">
                <button type="button" class="cust-btn cust-btn-secondary" id="cancelDrawerBtn">Cancel</button>
                <button type="submit" form="grnForm" class="cust-btn cust-btn-primary" id="saveGrnBtn">Generate GRN</button>
            </div>
        </div>
    </div>

    <!-- ====================================================================== -->
    <!-- Slide-Over Drawer: Quick View GRN                                      -->
    <!-- ====================================================================== -->
    <div class="cust-drawer-overlay" id="viewGrnDrawerOverlay">
        <div class="cust-drawer" style="max-width: 720px; width: 95%;">
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                        <circle cx="12" cy="12" r="3"></circle>
                    </svg>
                    <span class="cust-drawer-title">GRN Details</span>
                </div>
                <button type="button" class="cust-drawer-close" id="closeViewDrawerBtn">&times;</button>
            </div>

            <div class="cust-drawer-body cust-view-simple-body">
                <div class="cust-view-block">
                    <div class="cust-view-block-header">Receipt Metadata</div>
                    <div class="cust-view-grid">
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">GRN Number</span>
                            <span class="cust-view-txt" id="prevGrnNo" style="font-family: monospace; font-weight: 700;">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Status</span>
                            <span class="cust-view-txt" id="prevGrnStatus">-</span>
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
                            <span class="cust-view-lbl">GRN Date</span>
                            <span class="cust-view-txt" id="prevGrnDate">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Challan / PO</span>
                            <span class="cust-view-txt" id="prevChallanPo">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Received By</span>
                            <span class="cust-view-txt" id="prevRecBy">-</span>
                        </div>
                        <div class="cust-view-cell full-span">
                            <span class="cust-view-lbl">Remarks</span>
                            <span class="cust-view-txt" id="prevRemarks">-</span>
                        </div>
                    </div>
                </div>

                <div class="cust-view-block">
                    <div class="cust-view-block-header">GRN Line Items (<span id="prevLinesCount">0</span>)</div>
                    <div class="cust-table-wrap" style="max-height: 240px; overflow-y: auto;">
                        <table class="cust-table" style="font-size: 10.5px;">
                            <thead>
                                <tr style="background: #f8fafc;">
                                    <th>#</th>
                                    <th>Item Code &amp; Name</th>
                                    <th>Lot / Batch</th>
                                    <th>Challan</th>
                                    <th>Received</th>
                                    <th>Short/Excess</th>
                                    <th>IQC Status</th>
                                </tr>
                            </thead>
                            <tbody id="prevLinesTableBody"></tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="cust-drawer-footer">
                <button type="button" class="cust-btn cust-btn-secondary" id="closeViewDrawerFooterBtn">Close</button>
            </div>
        </div>
    </div>

<?php include_once 'viros_includes/viros_footer.php'; ?>
