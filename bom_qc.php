<?php
$page_title = "BOM QC Approval";
$extra_css  = ['viros_css/viros_customers.css'];
$extra_js   = ['viros_js/viros_bom_qc.js'];

require_once 'viros_config/viros_db.php';

if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}
$userRole = strtolower(trim($_SESSION['user_role'] ?? ''));
$canApproveQc = ($userRole === '' || strpos($userRole, 'qc') !== false || strpos($userRole, 'quality') !== false || strpos($userRole, 'admin') !== false);

// 1. Fetch KPI Statistics
$statSql = "
    SELECT 
        COUNT(*) AS total_boms,
        SUM(CASE WHEN qc_status = 'pending' THEN 1 ELSE 0 END) AS pending_boms,
        SUM(CASE WHEN qc_status = 'approved' THEN 1 ELSE 0 END) AS approved_boms,
        SUM(CASE WHEN qc_status = 'rejected' THEN 1 ELSE 0 END) AS rejected_boms
    FROM [dbo].[ve_boms]
";
$statStmt = sqlsrv_query($conn, $statSql);
$stats = ($statStmt && $r = sqlsrv_fetch_array($statStmt, SQLSRV_FETCH_ASSOC)) ? $r : [
    'total_boms' => 0, 'pending_boms' => 0, 'approved_boms' => 0, 'rejected_boms' => 0
];

$totalBoms    = (int)($stats['total_boms'] ?? 0);
$pendingBoms  = (int)($stats['pending_boms'] ?? 0);
$approvedBoms = (int)($stats['approved_boms'] ?? 0);
$rejectedBoms = (int)($stats['rejected_boms'] ?? 0);

// 2. Fetch BOMs (Pending QC first)
$bomSql = "
    SELECT 
        b.id, b.bom_code, b.part_id, b.part_number, b.customer_code,
        b.ecn_version, b.ecn_reason, b.qc_status, b.approved_by,
        CONVERT(VARCHAR(19), b.approved_at, 120) AS approved_at,
        b.is_locked, b.status, b.remarks,
        CONVERT(VARCHAR(10), b.created_at, 120) AS created_date,
        p.part_name,
        c.customer_name,
        COALESCE(NULLIF(b.approved_by, ''), (SELECT TOP 1 action_by FROM [dbo].[ve_bom_ecn_logs] l WHERE l.bom_id = b.id AND l.action_type IN ('QC_APPROVED', 'QC_REJECTED') ORDER BY l.id DESC)) AS reviewed_by,
        (SELECT COUNT(*) FROM [dbo].[ve_bom_items] bi WHERE bi.bom_id = b.id) AS item_count
    FROM [dbo].[ve_boms] b
    LEFT JOIN [dbo].[ve_parts] p ON b.part_id = p.id
    LEFT JOIN [dbo].[ve_customers] c ON b.customer_code = c.customer_code
    ORDER BY CASE WHEN b.qc_status = 'pending' THEN 0 ELSE 1 END, b.id DESC
";
$bomStmt = sqlsrv_query($conn, $bomSql);
$boms = [];
if ($bomStmt) {
    while ($row = sqlsrv_fetch_array($bomStmt, SQLSRV_FETCH_ASSOC)) {
        $boms[] = $row;
    }
}

// 3. Fetch Active Customers for Filter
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
                    <span class="cust-breadcrumb-link">BOM &amp; Orders</span>
                    <span class="cust-breadcrumb-separator">/</span>
                    <span class="cust-breadcrumb-current">BOM QC Approval</span>
                    <span class="cust-badge-count"><?= number_format($pendingBoms) ?> Pending</span>
                </div>

                <div class="cust-action-buttons">
                    <button type="button" class="cust-btn cust-btn-secondary" title="Refresh list" onclick="location.reload();">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="23 4 23 10 17 10"></polyline>
                            <polyline points="1 20 1 14 7 14"></polyline>
                            <path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"></path>
                        </svg>
                        <span>Refresh</span>
                    </button>

                    <button type="button" class="cust-btn cust-btn-secondary" id="exportBtn" title="Export BOM QC List to CSV">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                            <polyline points="7 10 12 15 17 10"></polyline>
                            <line x1="12" y1="15" x2="12" y2="3"></line>
                        </svg>
                        <span>Export CSV</span>
                    </button>

                    <a href="bom.php" class="cust-btn cust-btn-secondary" style="text-decoration: none;">
                        <span>Engineering BOM List</span>
                    </a>
                </div>
            </div>

            <!-- 2. KPI Summary Ribbon -->
            <div class="cust-stats-grid" style="grid-template-columns: repeat(4, 1fr);">
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Pending QC Review</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($pendingBoms) ?></span>
                            <span class="cust-stat-badge badge-neutral">Action Needed</span>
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
                        <span class="cust-stat-label">QC Approved &amp; Locked</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($approvedBoms) ?></span>
                            <span class="cust-stat-badge badge-up">Production Ready</span>
                        </div>
                    </div>
                    <div class="cust-stat-icon-wrap">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
                            <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                        </svg>
                    </div>
                </div>

                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">QC Rejected</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($rejectedBoms) ?></span>
                            <span class="cust-stat-badge badge-neutral">Returned to Engg</span>
                        </div>
                    </div>
                    <div class="cust-stat-icon-wrap">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="12" cy="12" r="10"></circle>
                            <line x1="15" y1="9" x2="9" y2="15"></line>
                            <line x1="9" y1="9" x2="15" y2="15"></line>
                        </svg>
                    </div>
                </div>

                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Total BOM Revisions</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($totalBoms) ?></span>
                            <span class="cust-stat-badge badge-up">All Parts</span>
                        </div>
                    </div>
                    <div class="cust-stat-icon-wrap">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                            <polyline points="14 2 14 8 20 8"></polyline>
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
                        <input type="text" class="cust-search-input" id="bomSearchInput" placeholder="Search BOM code, part number, customer, ECN...">
                    </div>

                    <select class="cust-filter-select" id="customerFilter" aria-label="Filter by Customer">
                        <option value="">All Customers</option>
                        <?php foreach ($customersList as $c): ?>
                            <option value="<?= strtolower(htmlspecialchars($c['customer_code'])) ?>"><?= htmlspecialchars($c['customer_name']) ?> (<?= htmlspecialchars($c['customer_code']) ?>)</option>
                        <?php endforeach; ?>
                    </select>

                    <select class="cust-filter-select" id="qcFilter" aria-label="Filter by QC Status">
                        <option value="">All QC Status</option>
                        <option value="pending">Pending QC</option>
                        <option value="approved">QC Approved</option>
                        <option value="rejected">QC Rejected</option>
                    </select>
                </div>

                <div class="cust-filter-right">
                    <button type="button" class="cust-btn cust-btn-secondary" id="resetFiltersBtn" title="Reset Filters">
                        <span>Reset</span>
                    </button>
                </div>
            </div>

            <!-- 4. BOM QC Table -->
            <div class="cust-table-card">
                <div class="cust-table-wrap">
                    <table class="cust-table" id="bomQcTable">
                        <thead>
                            <tr>
                                <th>BOM Code</th>
                                <th>Part Number &amp; Name</th>
                                <th>Customer</th>
                                <th>ECN Ver</th>
                                <th>Items</th>
                                <th>QC Status</th>
                                <th>Approved / Rejected By</th>
                                <th class="col-actions">Review</th>
                            </tr>
                        </thead>
                        <tbody id="bomQcTableBody">
                            <?php if (empty($boms)): ?>
                                <tr class="empty-state-row">
                                    <td colspan="8" style="text-align: center; padding: 36px 20px; color: #64748b;">
                                        No BOM records found for QC review.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($boms as $b):
                                    $qc = strtolower($b['qc_status'] ?? 'pending');
                                    $rowJson = htmlspecialchars(json_encode($b), ENT_QUOTES, 'UTF-8');
                                    $qcBadgeClass = $qc === 'approved' ? 'badge-active' : ($qc === 'rejected' ? 'badge-inactive' : 'badge-on-hold');
                                    $qcLabel = $qc === 'approved' ? 'QC Approved' : ($qc === 'rejected' ? 'QC Rejected' : 'Pending QC');
                                ?>
                                <tr data-customer="<?= strtolower(htmlspecialchars($b['customer_code'])) ?>" data-qc="<?= htmlspecialchars($qc) ?>" data-bom='<?= $rowJson ?>'>
                                    <td><span class="cust-badge" style="background: #f8fafc; border: 1px solid #cbd5e1; font-family: monospace; font-size: 10.5px; padding: 1px 6px; font-weight: 700;"><?= htmlspecialchars($b['bom_code']) ?></span></td>
                                    <td>
                                        <div style="font-weight: 600; color: #0f172a;"><?= htmlspecialchars($b['part_number']) ?></div>
                                        <div style="font-size: 10.5px; color: #64748b;"><?= htmlspecialchars($b['part_name'] ?? '-') ?></div>
                                    </td>
                                    <td>
                                        <div style="font-weight: 500;"><?= htmlspecialchars($b['customer_name'] ?? $b['customer_code']) ?></div>
                                        <div style="font-size: 10px; color: #94a3b8; font-family: monospace;"><?= htmlspecialchars($b['customer_code']) ?></div>
                                    </td>
                                    <td><span class="cust-badge" style="background: #f8fafc; border: 1px solid #cbd5e1; font-family: monospace; font-size: 10.5px; padding: 1px 6px;"><?= htmlspecialchars($b['ecn_version']) ?></span></td>
                                    <td><strong><?= (int)($b['item_count'] ?? 0) ?></strong> items</td>
                                    <td><span class="cust-badge <?= $qcBadgeClass ?>"><span class="cust-badge-dot"></span> <?= $qcLabel ?></span></td>
                                    <td style="font-size: 10.5px; color: #475569;"><?= htmlspecialchars($b['reviewed_by'] ?: '-') ?></td>
                                    <td style="text-align: right;">
                                        <div class="cust-actions-cell" style="justify-content: flex-end;">
                                            <?php if ($qc === 'approved' || $qc === 'rejected'): ?>
                                            <button type="button" class="cust-row-btn btn-print-cert" title="<?= $qc === 'rejected' ? 'Print A4 Rejection Certificate' : 'Print A4 QC Certificate' ?>">
                                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <polyline points="6 9 6 2 18 2 18 9"></polyline>
                                                    <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path>
                                                    <rect x="6" y="14" width="12" height="8"></rect>
                                                </svg>
                                            </button>
                                            <?php endif; ?>
                                            <button type="button" class="cust-btn <?= $qc === 'pending' ? 'cust-btn-primary' : 'cust-btn-secondary' ?> btn-review-qc" style="height: 24px; font-size: 10.5px; padding: 2px 10px;">
                                                <?= $qc === 'pending' ? 'Review &amp; Approve' : 'View' ?>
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
                        Showing <strong><?= count($boms) ?></strong> of <strong><?= count($boms) ?></strong> BOMs
                    </span>
                    <div class="cust-page-controls" id="paginationControls"></div>
                </div>
            </div>

        </div>
    </main>

    <!-- ====================================================================== -->
    <!-- Slide-Over Drawer: Quality Review & Approval                           -->
    <!-- ====================================================================== -->
    <div class="cust-drawer-overlay" id="viewBomDrawerOverlay">
        <div class="cust-drawer" style="max-width: 740px; width: 95%;">
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <polyline points="9 11 12 14 22 4"></polyline>
                        <path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"></path>
                    </svg>
                    <span class="cust-drawer-title">Quality Control — BOM Inspection &amp; Sign-Off</span>
                </div>
                <button type="button" class="cust-drawer-close" id="closeViewDrawerBtn">&times;</button>
            </div>

            <div class="cust-drawer-body cust-view-simple-body">
                <!-- QC Action Strip -->
                <div style="display: flex; gap: 8px; padding: 10px 12px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; margin-bottom: 12px; align-items: center; justify-content: space-between; flex-wrap: wrap;">
                    <div style="font-size: 11px; color: #475569;" id="qcInfoText">
                        Verify BOM components, MPN/Spec, Designators &amp; Qty/PCB before locking.
                    </div>
                    <div style="display: flex; gap: 6px;">
                        <?php if ($canApproveQc): ?>
                        <button type="button" class="cust-btn cust-btn-primary" id="btnQcApprove" style="display: none; height: 26px; font-size: 11px;">
                            &#10003; QC Approve &amp; Lock
                        </button>
                        <button type="button" class="cust-btn cust-btn-secondary" id="btnQcReject" style="display: none; height: 26px; font-size: 11px; color: #b91c1c;">
                            &#10005; QC Reject
                        </button>
                        <?php else: ?>
                        <span class="cust-badge badge-on-hold">Read-Only (Quality Role Required)</span>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- General Info -->
                <div class="cust-view-block">
                    <div class="cust-view-block-header">BOM &amp; ECN Metadata</div>
                    <div class="cust-view-grid">
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">BOM Code</span>
                            <span class="cust-view-txt" id="prevBomCode" style="font-family: monospace; font-weight: 700;">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">ECN Revision</span>
                            <span class="cust-view-txt" id="prevEcnVer" style="font-family: monospace; font-weight: 600;">-</span>
                        </div>
                        <div class="cust-view-cell full-span">
                            <span class="cust-view-lbl">Part Number &amp; Description</span>
                            <span class="cust-view-txt" id="prevPartTitle" style="font-weight: 600;">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Customer</span>
                            <span class="cust-view-txt" id="prevCustomer">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">QC Status &amp; Lock</span>
                            <span class="cust-view-txt"><span class="cust-badge" id="prevQcBadge">-</span> <span id="prevLockBadge" style="font-size: 11px; font-weight: 600; margin-left: 6px;"></span></span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Approved By</span>
                            <span class="cust-view-txt" id="prevApprovedBy">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Approved At</span>
                            <span class="cust-view-txt" id="prevApprovedAt">-</span>
                        </div>
                        <div class="cust-view-cell full-span">
                            <span class="cust-view-lbl">ECN Change Reason</span>
                            <span class="cust-view-txt" id="prevEcnReason">-</span>
                        </div>
                    </div>
                </div>

                <!-- ECN Diff vs Previous Revision -->
                <div class="cust-view-block" id="prevEcnDiffBox" style="display: none;"></div>

                <!-- Line Items -->
                <div class="cust-view-block">
                    <div class="cust-view-block-header">BOM Line Items (<span id="prevItemsCount">0</span>)</div>
                    <div class="cust-table-wrap" style="max-height: 240px; overflow-y: auto;">
                        <table class="cust-table" style="font-size: 10.5px;">
                            <thead>
                                <tr style="background: #f8fafc;">
                                    <th>#</th>
                                    <th>Item Code &amp; Name</th>
                                    <th>MPN / Spec</th>
                                    <th>CPN</th>
                                    <th>Designators</th>
                                    <th>Qty/PCB</th>
                                    <th>Side</th>
                                </tr>
                            </thead>
                            <tbody id="prevItemsTableBody"></tbody>
                        </table>
                    </div>
                </div>

                <!-- ECN History -->
                <div class="cust-view-block">
                    <div class="cust-view-block-header">ECN Audit History</div>
                    <div id="prevEcnLogs" style="font-size: 11px; color: #475569; max-height: 140px; overflow-y: auto;"></div>
                </div>
            </div>

            <div class="cust-drawer-footer">
                <button type="button" class="cust-btn cust-btn-secondary" id="closeViewDrawerFooterBtn">Close</button>
                <button type="button" class="cust-btn cust-btn-primary" id="btnPrintQcCert" style="display: none;">
                    &#128424; Print QC Certificate (A4)
                </button>
            </div>
        </div>
    </div>

<?php include_once 'viros_includes/viros_footer.php'; ?>
