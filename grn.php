<?php
$page_title = "GRN";
$extra_css  = ['viros_css/viros_customers.css'];
$extra_js   = ['viros_js/viros_qr.js', 'viros_js/viros_grn.js'];

require_once 'viros_config/viros_db.php';

// 1. Fetch GRN KPI Stats
$statSql = "
    SELECT
        COUNT(*) AS total_grns,
        ISNULL(SUM(total_packets), 0) AS total_packets,
        ISNULL(SUM(total_qty), 0) AS total_qty,
        (SELECT COUNT(*) FROM [dbo].[ve_inwards] i WHERE NOT EXISTS (SELECT 1 FROM [dbo].[ve_grns] g WHERE g.inward_id = i.id)) AS pending_inwards
    FROM [dbo].[ve_grns]
";
$statStmt = sqlsrv_query($conn, $statSql);
$stats = ($statStmt && $r = sqlsrv_fetch_array($statStmt, SQLSRV_FETCH_ASSOC)) ? $r : [
    'total_grns' => 0, 'total_packets' => 0, 'total_qty' => 0, 'pending_inwards' => 0
];

// 2. Fetch GRN List
$grnSql = "
    SELECT g.*, CONVERT(VARCHAR(10), g.grn_date, 120) AS grn_date_str,
           c.customer_name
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

// 3. Fetch Pending Inwards (without GRN) for GRN Generation Dropdown
$inwSql = "
    SELECT i.id, i.inward_no, i.challan_no, i.customer_code, c.customer_name,
           CONVERT(VARCHAR(10), i.inward_date, 120) AS inward_date_str
    FROM [dbo].[ve_inwards] i
    LEFT JOIN [dbo].[ve_customers] c ON i.customer_code = c.customer_code
    WHERE NOT EXISTS (SELECT 1 FROM [dbo].[ve_grns] g WHERE g.inward_id = i.id)
    ORDER BY i.id DESC
";
$inwStmt = sqlsrv_query($conn, $inwSql);
$inwardList = [];
if ($inwStmt) {
    while ($ir = sqlsrv_fetch_array($inwStmt, SQLSRV_FETCH_ASSOC)) {
        $inwardList[] = $ir;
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

// 5. Fetch Storage Bins for GRN Put-away
$binSql = "SELECT bin_code, bin_name FROM [dbo].[ve_bins] ORDER BY bin_code ASC";
$binStmt = sqlsrv_query($conn, $binSql);
$binsList = [];
if ($binStmt) {
    while ($br = sqlsrv_fetch_array($binStmt, SQLSRV_FETCH_ASSOC)) {
        $binsList[] = $br;
    }
}

include_once 'viros_includes/viros_header.php';
?>
<script>window.VIROS_BINS_LIST = <?= json_encode($binsList, JSON_UNESCAPED_UNICODE) ?>;</script>

    <!-- Page Content Body -->
    <main class="erp-body">
        <div class="cust-page-container">

            <!-- 1. Top Action & Breadcrumb Bar -->
            <div class="cust-action-bar">
                <div class="cust-breadcrumb-wrap">
                    <a href="dashboard.php" class="cust-breadcrumb-link">Home</a>
                    <span class="cust-breadcrumb-separator">/</span>
                    <span class="cust-breadcrumb-link">RM Store</span>
                    <span class="cust-breadcrumb-separator">/</span>
                    <span class="cust-breadcrumb-current">GRN (Goods Receipt &amp; Packet/Reel/Box Labels)</span>
                    <span class="cust-badge-count"><?= number_format((int)$stats['total_grns']) ?> GRNs</span>
                </div>

                <div class="cust-action-buttons">
                    <button type="button" class="cust-btn cust-btn-secondary" onclick="location.reload();" title="Refresh">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="23 4 23 10 17 10"></polyline>
                            <polyline points="1 20 1 14 7 14"></polyline>
                            <path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"></path>
                        </svg>
                        <span>Refresh</span>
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
                            <span class="cust-stat-value"><?= number_format((int)($stats['total_grns'] ?? 0)) ?></span>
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
                        <span class="cust-stat-label">Packet/Reel/Box Labels</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format((int)($stats['total_packets'] ?? 0)) ?></span>
                            <span class="cust-stat-badge badge-up">Unique IDs</span>
                        </div>
                    </div>
                    <div class="cust-stat-icon-wrap">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <rect x="3" y="3" width="7" height="7"></rect>
                            <rect x="14" y="3" width="7" height="7"></rect>
                            <rect x="3" y="14" width="7" height="7"></rect>
                            <rect x="14" y="14" width="7" height="7"></rect>
                        </svg>
                    </div>
                </div>
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Total Qty Receipted</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format((float)($stats['total_qty'] ?? 0)) ?></span>
                            <span class="cust-stat-badge badge-neutral">Units</span>
                        </div>
                    </div>
                    <div class="cust-stat-icon-wrap">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path>
                        </svg>
                    </div>
                </div>
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Pending Inwards</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value" style="color: #b45309;"><?= number_format((int)($stats['pending_inwards'] ?? 0)) ?></span>
                            <span class="cust-stat-badge badge-neutral">Awaiting GRN</span>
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

            <!-- 3. Filter Toolbar -->
            <div class="cust-filter-card">
                <div class="cust-filter-left">
                    <div class="cust-search-box">
                        <span class="cust-search-icon">
                            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <circle cx="11" cy="11" r="8"></circle>
                                <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                            </svg>
                        </span>
                        <input type="text" id="grnSearchInput" class="cust-search-input" placeholder="Search GRN no, inward no, challan, customer...">
                    </div>

                    <select id="customerFilter" class="cust-filter-select">
                        <option value="">All Customers</option>
                        <?php foreach ($customersList as $c): ?>
                            <option value="<?= htmlspecialchars(strtolower($c['customer_code'])) ?>"><?= htmlspecialchars($c['customer_name']) ?> (<?= htmlspecialchars($c['customer_code']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="cust-filter-right">
                    <button type="button" id="resetFiltersBtn" class="cust-btn cust-btn-secondary">Reset</button>
                </div>
            </div>

            <!-- 4. GRN Table -->
            <div class="cust-table-card">
                <div class="cust-table-wrap">
                    <table class="cust-table" id="grnTable">
                        <thead>
                            <tr>
                                <th>GRN No</th>
                                <th>Inward &amp; Challan</th>
                                <th>Customer</th>
                                <th>GRN Date</th>
                                <th>Items</th>
                                <th>Packet/Reel/Box / Labels</th>
                                <th>Total Qty</th>
                                <th style="text-align: right;">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="grnTableBody">
                            <?php if (empty($grns)): ?>
                                <tr class="empty-state-row">
                                    <td colspan="8" style="text-align: center; padding: 36px 16px; color: #64748b;">
                                        No GRNs generated yet. Click <strong>"+ Generate GRN"</strong> to split an Inward challan into Packet/Reel/Box labels.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($grns as $g): ?>
                                    <tr data-customer="<?= htmlspecialchars(strtolower($g['customer_code'])) ?>" data-grn='<?= htmlspecialchars(json_encode($g), ENT_QUOTES, "UTF-8") ?>'>
                                        <td>
                                            <span class="cust-code-badge" style="font-family: monospace; font-weight: 700;"><?= htmlspecialchars($g['grn_no']) ?></span>
                                        </td>
                                        <td>
                                            <div style="font-weight: 600; color: #0f172a; font-family: monospace;"><?= htmlspecialchars($g['inward_no']) ?></div>
                                            <div style="font-size: 10px; color: #64748b;">Challan: <?= htmlspecialchars($g['challan_no'] ?: '-') ?></div>
                                        </td>
                                        <td>
                                            <div style="font-weight: 500;"><?= htmlspecialchars($g['customer_name'] ?? $g['customer_code']) ?></div>
                                            <div style="font-size: 10px; color: #94a3b8; font-family: monospace;"><?= htmlspecialchars($g['customer_code']) ?></div>
                                        </td>
                                        <td style="font-family: monospace; font-size: 11px;"><?= htmlspecialchars($g['grn_date_str'] ?: '-') ?></td>
                                        <td><strong><?= (int)($g['total_items'] ?? 0) ?></strong></td>
                                        <td>
                                            <span class="cust-badge badge-active"><span class="cust-badge-dot"></span> <?= (int)($g['total_packets'] ?? 0) ?> Packet/Reel/Box</span>
                                        </td>
                                        <td><strong><?= number_format((float)($g['total_qty'] ?? 0), 2) ?></strong></td>
                                        <td style="text-align: right;">
                                            <div class="cust-actions-cell" style="justify-content: flex-end;">
                                                <button type="button" class="cust-row-btn btn-view" title="View Packet/Reel/Box &amp; QR Codes">
                                                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                        <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                                        <circle cx="12" cy="12" r="3"></circle>
                                                    </svg>
                                                </button>
                                                <button type="button" class="cust-row-btn btn-print" title="Print All Packet/Reel/Box Labels">
                                                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                        <polyline points="6 9 6 2 18 2 18 9"></polyline>
                                                        <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path>
                                                        <rect x="6" y="14" width="12" height="8"></rect>
                                                    </svg>
                                                </button>
                                                <button type="button" class="cust-row-btn btn-delete" title="Delete GRN">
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

    <!-- Slide-Over Drawer 1: Generate GRN & Split into Packets -->
    <div class="cust-drawer-overlay" id="grnDrawerOverlay">
        <div class="cust-drawer" style="max-width: 960px; width: 96%;">
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group">
                    <span class="cust-drawer-title">Generate GRN &amp; Split Packet/Reel/Box</span>
                </div>
                <button type="button" class="cust-drawer-close" id="closeGrnDrawerBtn">&times;</button>
            </div>

            <form id="grnForm" class="cust-drawer-body cust-form-simple-body" style="padding-bottom: 30px;">
                <div class="cust-form-block">
                    <div class="cust-form-block-header">1. Select Material Inward (Challan)</div>
                    <div style="display: grid; grid-template-columns: 135px 135px 125px 1fr; gap: 10px; align-items: end;">
                        <div class="cust-form-group" style="margin-bottom: 0;">
                            <label class="cust-form-label" for="grnNoPreview">GRN No</label>
                            <input type="text" class="cust-form-input" id="grnNoPreview" readonly style="background: #f8fafc; font-family: monospace; font-weight: 700;">
                        </div>
                        <div class="cust-form-group" style="margin-bottom: 0;">
                            <label class="cust-form-label" for="grnDate">GRN Date <span class="req">*</span></label>
                            <input type="date" class="cust-form-input" id="grnDate" name="grnDate" value="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="cust-form-group" style="margin-bottom: 0;">
                            <label class="cust-form-label" for="grnWhLocation">Warehouse (WH)</label>
                            <input type="text" class="cust-form-input" id="grnWhLocation" name="grnWhLocation" value="RM-STORE" placeholder="RM-STORE">
                        </div>
                        <div class="cust-form-group" style="margin-bottom: 0;">
                            <label class="cust-form-label" for="grnInwardId">Inward / Challan No <span class="req">*</span></label>
                            <select class="cust-form-select" id="grnInwardId" name="grnInwardId" required>
                                <option value=""><?= empty($inwardList) ? '-- No Pending Inward Challan --' : '-- Select Pending Inward Challan --' ?></option>
                                <?php foreach ($inwardList as $inw): ?>
                                    <option value="<?= (int)$inw['id'] ?>">
                                        <?= htmlspecialchars($inw['inward_no']) ?> | Challan: <?= htmlspecialchars($inw['challan_no']) ?> — <?= htmlspecialchars($inw['customer_name'] ?? $inw['customer_code']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- Step 2: Inward Items Split Config -->
                <style>
                    .grn-compact-table th, .grn-compact-table td { padding: 5px 4px !important; vertical-align: middle; }
                    .grn-compact-table th:first-child, .grn-compact-table td:first-child { padding-left: 6px !important; }
                    .grn-compact-table th:last-child, .grn-compact-table td:last-child { padding-right: 6px !important; }
                    .grn-compact-table .cust-form-input { padding: 0 5px !important; min-width: 0 !important; }
                </style>
                <div class="cust-form-block" id="grnSplitConfigBlock" style="display: none;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                        <div class="cust-form-block-header" style="margin-bottom: 0;">2. Split Inward Items into Packet/Reel/Box &amp; Assign Bin</div>
                        <span style="font-size: 10.5px; color: #64748b;">Auto-updates labels below as you edit</span>
                    </div>
                    <div style="border: 1px solid #e2e8f0; border-radius: 4px; overflow: visible;">
                        <table class="cust-table grn-compact-table" style="font-size: 10.5px; table-layout: fixed; width: 100%;">
                            <thead>
                                <tr style="background: #f8fafc;">
                                    <th style="width: 24px; text-align: center;">#</th>
                                    <th>Item Code &amp; Name</th>
                                    <th style="width: 68px;">Rec. Qty</th>
                                    <th style="width: 96px;">Pkt/Reel/Box</th>
                                    <th style="width: 82px;">Bin Loc</th>
                                    <th style="width: 56px;">MSL</th>
                                    <th style="width: 96px;">Batch Code</th>
                                    <th style="width: 118px;">Mfg Date</th>
                                    <th style="width: 118px;">Expiry Date</th>
                                </tr>
                            </thead>
                            <tbody id="grnInwardItemsBody"></tbody>
                        </table>
                    </div>
                </div>

                <!-- Step 3: Generated Packet Rows -->
                <div class="cust-form-block" id="grnPacketsBlock" style="display: none;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px; gap: 10px;">
                        <div class="cust-form-block-header" style="margin-bottom: 0;">3. Packet/Reel/Box Breakdown (<span id="grnPacketCount">0</span> Labels to Generate)</div>
                        <div style="display: flex; align-items: center; gap: 10px;">
                            <div style="font-size: 11px; font-weight: 600; color: #0f172a;" id="grnPacketQtySum">Total: 0</div>
                            <button type="button" class="cust-btn cust-btn-secondary" id="toggleGrnPacketsBtn" style="height: 24px; font-size: 10px; padding: 0 8px;">Hide Details</button>
                        </div>
                    </div>
                    <div id="grnPacketsTableWrap" style="border: 1px solid #e2e8f0; border-radius: 4px; overflow-y: auto; overflow-x: visible; min-height: 180px; max-height: 280px;">
                        <table class="cust-table grn-compact-table" style="font-size: 10.5px; table-layout: fixed; width: 100%;">
                            <thead>
                                <tr style="background: #f8fafc;">
                                    <th style="width: 26px; text-align: center;">#</th>
                                    <th>Item Code &amp; Name</th>
                                    <th style="width: 82px;">Bin Loc</th>
                                    <th style="width: 56px;">MSL</th>
                                    <th style="width: 96px;">Batch Code</th>
                                    <th style="width: 118px;">Mfg Date</th>
                                    <th style="width: 118px;">Expiry Date</th>
                                    <th style="width: 72px;">Qty</th>
                                    <th style="width: 42px;">UOM</th>
                                    <th style="width: 24px;"></th>
                                </tr>
                            </thead>
                            <tbody id="grnPacketsBody"></tbody>
                        </table>
                    </div>
                </div>

                <div class="cust-form-block">
                    <div class="cust-form-group full-width">
                        <label class="cust-form-label" for="grnRemarks">Remarks</label>
                        <textarea class="cust-form-textarea" id="grnRemarks" name="grnRemarks" rows="2" placeholder="Optional GRN notes..."></textarea>
                    </div>
                </div>
            </form>

            <div class="cust-drawer-footer">
                <button type="button" class="cust-btn cust-btn-secondary" id="cancelGrnDrawerBtn">Cancel</button>
                <button type="submit" form="grnForm" class="cust-btn cust-btn-primary" id="saveGrnBtn">Save &amp; Generate GRN</button>
            </div>
        </div>
    </div>

    <!-- Slide-Over Drawer 2: View GRN & Packet QR Labels -->
    <div class="cust-drawer-overlay" id="viewGrnDrawerOverlay">
        <div class="cust-drawer" style="max-width: 940px; width: 95%;">
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group">
                    <span class="cust-drawer-title">GRN Details &amp; Packet/Reel/Box Labels</span>
                </div>
                <button type="button" class="cust-drawer-close" id="closeViewGrnBtn">&times;</button>
            </div>

            <div class="cust-drawer-body cust-view-simple-body">
                <div class="cust-view-block">
                    <div class="cust-view-block-header">GRN Summary</div>
                    <div class="cust-view-grid">
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">GRN No</span>
                            <span class="cust-view-txt" id="vGrnNo" style="font-family: monospace; font-weight: 700;">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Inward / Challan</span>
                            <span class="cust-view-txt" id="vGrnInward">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Customer</span>
                            <span class="cust-view-txt" id="vGrnCustomer">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">GRN Date</span>
                            <span class="cust-view-txt" id="vGrnDate">-</span>
                        </div>
                    </div>
                </div>

                <div class="cust-view-block">
                    <div class="cust-view-block-header">Generated Packet/Reel/Box Labels (<span id="vGrnPktCount">0</span>)</div>
                    <div style="border: 1px solid #e2e8f0; border-radius: 4px; overflow-y: auto; overflow-x: hidden; max-height: 360px;">
                        <table class="cust-table" style="font-size: 10.5px; table-layout: fixed; width: 100%;">
                            <thead>
                                <tr style="background: #f8fafc;">
                                    <th style="width: 38px; text-align: center;">#</th>
                                    <th style="width: 104px;">Unique Reel ID</th>
                                    <th>Item Code &amp; Name</th>
                                    <th style="width: 88px;">Bin Loc</th>
                                    <th style="width: 58px;">MSL</th>
                                    <th style="width: 96px;">Batch</th>
                                    <th style="width: 122px;">Mfg / Exp</th>
                                    <th style="width: 82px;">Qty</th>
                                </tr>
                            </thead>
                            <tbody id="vGrnPacketsBody"></tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="cust-drawer-footer">
                <button type="button" class="cust-btn cust-btn-secondary" id="closeViewGrnFooterBtn">Close</button>
                <button type="button" class="cust-btn cust-btn-primary" id="printAllGrnLabelsBtn">Print All Packet/Reel/Box Labels</button>
            </div>
        </div>
    </div>

<?php include_once 'viros_includes/viros_footer.php'; ?>
