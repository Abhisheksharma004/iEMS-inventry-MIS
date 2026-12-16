<?php
$page_title = "Material Inward";
$extra_css  = ['viros_css/viros_customers.css'];
$extra_js   = ['viros_js/viros_inward.js'];

require_once 'viros_config/viros_db.php';

// 1. Fetch KPI Statistics
$statSql = "
    SELECT 
        COUNT(*) AS total_inwards,
        SUM(CASE WHEN inward_status IN ('pending_iqc', 'received') THEN 1 ELSE 0 END) AS pending_iqc,
        SUM(CASE WHEN inward_status IN ('iqc_completed', 'partial_grn', 'grn_generated') THEN 1 ELSE 0 END) AS grn_done,
        ISNULL((SELECT SUM(received_qty) FROM [dbo].[ve_inward_items]), 0) AS total_qty
    FROM [dbo].[ve_inwards]
";
$statStmt = sqlsrv_query($conn, $statSql);
$stats = ($statStmt && $r = sqlsrv_fetch_array($statStmt, SQLSRV_FETCH_ASSOC)) ? $r : [
    'total_inwards' => 0, 'pending_iqc' => 0, 'grn_done' => 0, 'total_qty' => 0
];

$totalInwards = (int)($stats['total_inwards'] ?? 0);
$pendingIqc   = (int)($stats['pending_iqc'] ?? 0);
$grnDone      = (int)($stats['grn_done'] ?? 0);
$totalQty     = (float)($stats['total_qty'] ?? 0);

// 2. Fetch Inwards List
$inwSql = "
    SELECT 
        i.id, i.inward_no, i.customer_code, i.po_id, i.po_number,
        i.challan_no,
        CONVERT(VARCHAR(10), i.challan_date, 120) AS challan_date,
        CONVERT(VARCHAR(10), i.inward_date, 120) AS inward_date,
        i.vehicle_no, i.transporter, i.inventory_locked, i.inward_status, i.remarks, i.created_by,
        c.customer_name,
        (SELECT COUNT(*) FROM [dbo].[ve_inward_items] ii WHERE ii.inward_id = i.id) AS line_count,
        ISNULL((SELECT SUM(reel_count) FROM [dbo].[ve_inward_items] ii WHERE ii.inward_id = i.id), 0) AS total_reels,
        ISNULL((SELECT SUM(received_qty) FROM [dbo].[ve_inward_items] ii WHERE ii.inward_id = i.id), 0) AS total_received_qty,
        q.iqc_no,
        q.overall_decision AS iqc_decision,
        ISNULL((SELECT SUM(accepted_qty) FROM [dbo].[ve_iqc_items] qi WHERE qi.iqc_id = q.id), 0) AS iqc_accepted_qty,
        ISNULL((SELECT SUM(rejected_qty) FROM [dbo].[ve_iqc_items] qi WHERE qi.iqc_id = q.id), 0) AS iqc_rejected_qty
    FROM [dbo].[ve_inwards] i
    LEFT JOIN [dbo].[ve_customers] c ON i.customer_code = c.customer_code
    OUTER APPLY (
        SELECT TOP 1 iq.id, iq.iqc_no, iq.overall_decision
        FROM [dbo].[ve_iqc_inspections] iq
        INNER JOIN [dbo].[ve_grns] g ON iq.grn_id = g.id
        WHERE g.inward_id = i.id
        ORDER BY iq.id DESC
    ) q
    ORDER BY i.id DESC
";
$inwStmt = sqlsrv_query($conn, $inwSql);
$inwards = [];
if ($inwStmt) {
    while ($row = sqlsrv_fetch_array($inwStmt, SQLSRV_FETCH_ASSOC)) {
        $inwards[] = $row;
    }
}

// 3. Fetch Active Customers
$custSql = "SELECT customer_code, customer_name, inventory_locked FROM [dbo].[ve_customers] WHERE account_status = 'active' ORDER BY customer_name ASC";
$custStmt = sqlsrv_query($conn, $custSql);
$customersList = [];
if ($custStmt) {
    while ($cr = sqlsrv_fetch_array($custStmt, SQLSRV_FETCH_ASSOC)) {
        $customersList[] = $cr;
    }
}

// 4. Fetch Open / In-Progress Customer POs
$poSql = "SELECT id, po_number, customer_code FROM [dbo].[ve_customer_pos] WHERE po_status IN ('open', 'in_progress') ORDER BY id DESC";
$poStmt = sqlsrv_query($conn, $poSql);
$poList = [];
if ($poStmt) {
    while ($pr = sqlsrv_fetch_array($poStmt, SQLSRV_FETCH_ASSOC)) {
        $poList[] = $pr;
    }
}

// 5. Fetch Active Components & Consumables Library
$itemSql = "SELECT consumable_code, consumable_name, category, uom, make_model, mpn, cpn FROM [dbo].[ve_consumables] WHERE status = 'active' ORDER BY category ASC, consumable_name ASC";
$itemStmt = sqlsrv_query($conn, $itemSql);
$itemLibrary = [];
if ($itemStmt) {
    while ($ir = sqlsrv_fetch_array($itemStmt, SQLSRV_FETCH_ASSOC)) {
        $itemLibrary[] = $ir;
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
                    <span class="cust-breadcrumb-current">Material Inward (Excel / Challan)</span>
                    <span class="cust-badge-count" id="headerCountBadge"><?= number_format($totalInwards) ?> Inwards</span>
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

                    <button type="button" class="cust-btn cust-btn-secondary" id="exportBtn" title="Export Inwards to CSV">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                            <polyline points="7 10 12 15 17 10"></polyline>
                            <line x1="12" y1="15" x2="12" y2="3"></line>
                        </svg>
                        <span>Export CSV</span>
                    </button>

                    <button type="button" class="cust-btn cust-btn-secondary" id="openImportBtn" title="Import Material Inwards from CSV">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                            <polyline points="17 8 12 3 7 8"></polyline>
                            <line x1="12" y1="3" x2="12" y2="15"></line>
                        </svg>
                        <span>Import</span>
                    </button>

                    <button type="button" class="cust-btn cust-btn-primary" id="addInwBtn">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                            <line x1="12" y1="5" x2="12" y2="19"></line>
                            <line x1="5" y1="12" x2="19" y2="12"></line>
                        </svg>
                        <span>New Material Inward</span>
                    </button>
                </div>
            </div>

            <!-- 2. KPI Summary Ribbon -->
            <div class="cust-stats-grid" style="grid-template-columns: repeat(4, 1fr);">
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Total Inward Receipts</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($totalInwards) ?></span>
                            <span class="cust-stat-badge badge-neutral">Shipments</span>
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
                        <span class="cust-stat-label">IQC Done / GRN</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($grnDone) ?></span>
                            <span class="cust-stat-badge badge-up">Processed</span>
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
                        <span class="cust-stat-label">Total Received Qty</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($totalQty, 0) ?></span>
                            <span class="cust-stat-badge badge-up">Inwarded</span>
                        </div>
                    </div>
                    <div class="cust-stat-icon-wrap">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <rect x="2" y="7" width="20" height="14" rx="2"></rect>
                            <path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"></path>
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
                        <input type="text" class="cust-search-input" id="inwSearchInput" placeholder="Search inward no, challan no, customer, PO...">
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
                        <option value="iqc_completed">IQC Completed</option>
                        <option value="iqc_failed">IQC Failed</option>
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

            <!-- 4. Inward Table -->
            <div class="cust-table-card">
                <div class="cust-table-wrap">
                    <table class="cust-table" id="inwTable">
                        <thead>
                            <tr>
                                <th>Inward No</th>
                                <th>Customer &amp; Lock</th>
                                <th>Challan / Invoice</th>
                                <th>Linked PO</th>
                                <th>Line Items</th>
                                <th>Total Qty</th>
                                <th>Status</th>
                                <th class="col-actions">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="inwTableBody">
                            <?php if (empty($inwards)): ?>
                                <tr class="empty-state-row">
                                    <td colspan="8" style="text-align: center; padding: 36px 20px; color: #64748b;">
                                        No Material Inward records found. Click <strong>"New Material Inward"</strong> to log a customer shipment or import an Excel/CSV manifest.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($inwards as $inw):
                                    $st = strtolower($inw['inward_status'] ?? 'pending_iqc');
                                    $isEditable = ($st === 'pending_iqc' || $st === 'received');
                                    $isLocked = (int)($inw['inventory_locked'] ?? 1) === 1;
                                    $rowJson = htmlspecialchars(json_encode($inw), ENT_QUOTES, 'UTF-8');
                                    $stClass = ($st === 'grn_generated' || $st === 'iqc_completed') ? 'badge-active' : ($st === 'iqc_failed' ? 'badge-inactive' : 'badge-on-hold');
                                    $stLabel = ($st === 'grn_generated' || $st === 'iqc_completed' || $st === 'partial_grn') ? 'IQC Completed' : ($st === 'iqc_failed' ? 'IQC Failed' : 'Pending IQC');
                                ?>
                                <tr data-customer="<?= strtolower(htmlspecialchars($inw['customer_code'])) ?>" data-status="<?= htmlspecialchars($st) ?>" data-inward='<?= $rowJson ?>'>
                                    <td>
                                        <span class="cust-badge" style="background: #f8fafc; border: 1px solid #cbd5e1; font-family: monospace; font-size: 10.5px; padding: 1px 6px; font-weight: 700;"><?= htmlspecialchars($inw['inward_no']) ?></span>
                                        <div style="font-size: 10px; color: #64748b; margin-top: 2px;"><?= htmlspecialchars($inw['inward_date']) ?></div>
                                    </td>
                                    <td>
                                        <div style="font-weight: 600; color: #0f172a;"><?= htmlspecialchars($inw['customer_name'] ?? $inw['customer_code']) ?></div>
                                        <div style="font-size: 10px; color: #64748b;">
                                            <span style="font-family: monospace;"><?= htmlspecialchars($inw['customer_code']) ?></span>
                                            <?= $isLocked ? ' &bull; &#128274; Locked' : ' &bull; Shared' ?>
                                        </div>
                                    </td>
                                    <td>
                                        <div style="font-weight: 500;"><?= htmlspecialchars($inw['challan_no']) ?></div>
                                        <div style="font-size: 10px; color: #64748b;"><?= htmlspecialchars($inw['challan_date']) ?></div>
                                    </td>
                                    <td>
                                        <?= $inw['po_number'] ? '<span class="cust-badge" style="background:#f8fafc;border:1px solid #cbd5e1;font-family:monospace;font-size:10px;padding:1px 5px;">' . htmlspecialchars($inw['po_number']) . '</span>' : '<span style="color:#94a3b8;">-</span>' ?>
                                    </td>
                                    <td>
                                        <strong><?= (int)$inw['line_count'] ?></strong> item(s)
                                    </td>
                                    <td>
                                        <?php
                                            $totRec = (float)$inw['total_received_qty'];
                                            $totRecFmt = strpos((string)$totRec, '.') !== false
                                                ? rtrim(rtrim(number_format($totRec, 4, '.', ','), '0'), '.')
                                                : number_format($totRec, 0, '.', ',');
                                        ?>
                                        <strong><?= $totRecFmt ?></strong>
                                        <?php if (!empty($inw['iqc_no'])): ?>
                                            <div style="font-size: 10px; margin-top: 2px;">
                                                <span style="color: #16a34a; font-weight: 600;">Acc: <?= rtrim(rtrim(number_format((float)$inw['iqc_accepted_qty'], 4, '.', ','), '0'), '.') ?></span>
                                                <span style="color: #cbd5e1;">|</span>
                                                <span style="color: <?= (float)$inw['iqc_rejected_qty'] > 0 ? '#dc2626' : '#64748b' ?>; font-weight: 600;">Rej: <?= rtrim(rtrim(number_format((float)$inw['iqc_rejected_qty'], 4, '.', ','), '0'), '.') ?></span>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="cust-badge <?= $stClass ?>"><span class="cust-badge-dot"></span> <?= $stLabel ?></span>
                                        <?php if (!empty($inw['iqc_no'])):
                                            $iqcDec = strtolower($inw['iqc_decision'] ?? 'pass');
                                            $iqcBadgeCls = $iqcDec === 'pass' ? 'badge-active' : ($iqcDec === 'fail' ? 'badge-inactive' : 'badge-on-hold');
                                        ?>
                                            <div style="margin-top: 3px; font-size: 10px; display: flex; align-items: center; gap: 4px;">
                                                <span style="font-family: monospace; color: #475569;"><?= htmlspecialchars($inw['iqc_no']) ?></span>
                                                <span class="cust-badge <?= $iqcBadgeCls ?>" style="padding: 0 5px; font-size: 9.5px;"><?= strtoupper(htmlspecialchars($iqcDec)) ?></span>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td style="text-align: right;">
                                        <div class="cust-actions-cell" style="justify-content: flex-end;">
                                            <button type="button" class="cust-row-btn btn-view" title="Quick View Inward">
                                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                                    <circle cx="12" cy="12" r="3"></circle>
                                                </svg>
                                            </button>
                                            <button type="button" class="cust-row-btn btn-print-inw" title="Print A4 Inward Receipt">
                                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <polyline points="6 9 6 2 18 2 18 9"></polyline>
                                                    <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path>
                                                    <rect x="6" y="14" width="12" height="8"></rect>
                                                </svg>
                                            </button>
                                            <?php if ($isEditable): ?>
                                            <button type="button" class="cust-row-btn btn-edit" title="Edit Inward">
                                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path>
                                                    <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path>
                                                </svg>
                                            </button>
                                            <button type="button" class="cust-row-btn btn-delete" title="Delete Inward">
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
                        Showing <strong><?= count($inwards) ?></strong> of <strong><?= count($inwards) ?></strong> Inwards
                    </span>
                    <div class="cust-page-controls" id="paginationControls"></div>
                </div>
            </div>

        </div>
    </main>

    <!-- ====================================================================== -->
    <!-- Slide-Over Drawer: Add / Edit Material Inward                          -->
    <!-- ====================================================================== -->
    <div class="cust-drawer-overlay" id="inwDrawerOverlay">
        <div class="cust-drawer" style="max-width: 920px; width: 96%;">
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                        <polyline points="17 8 12 3 7 8"></polyline>
                        <line x1="12" y1="3" x2="12" y2="15"></line>
                    </svg>
                    <span class="cust-drawer-title" id="drawerTitle">New Material Inward</span>
                </div>
                <button type="button" class="cust-drawer-close" id="closeDrawerBtn">&times;</button>
            </div>

            <form id="inwForm" class="cust-drawer-body cust-form-simple-body" style="padding-bottom: 30px;">
                <input type="hidden" id="inwardId" name="inwardId" value="">

                <!-- Block 1: Shipment & Challan Details -->
                <div class="cust-form-block">
                    <div class="cust-form-block-header">Customer Shipment &amp; Challan Header</div>
                    <div style="display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px 12px;">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="inwardNo">Inward Number</label>
                            <input type="text" class="cust-form-input" id="inwardNo" name="inwardNo" placeholder="Auto-generated (e.g. IEMS-INW-001)" readonly style="background: #f8fafc; cursor: not-allowed; font-weight: 600; font-family: monospace;">
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="inwDate">Inward Date <span class="req">*</span></label>
                            <input type="date" class="cust-form-input" id="inwDate" name="inwDate" value="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="inwCustomerCode">Customer / Suplier (Inventory Owner) <span class="req">*</span></label>
                            <select class="cust-form-select" id="inwCustomerCode" name="inwCustomerCode" required>
                                <option value="">-- Select Customer --</option>
                                <?php foreach ($customersList as $c): ?>
                                    <option value="<?= htmlspecialchars($c['customer_code']) ?>"><?= htmlspecialchars($c['customer_name']) ?> (<?= htmlspecialchars($c['customer_code']) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="inwPoId">Linked Customer PO</label>
                            <select class="cust-form-select" id="inwPoId" name="inwPoId">
                                <option value="">-- Optional / General Stock --</option>
                                <?php foreach ($poList as $po): ?>
                                    <option value="<?= (int)$po['id'] ?>" data-cust="<?= htmlspecialchars($po['customer_code']) ?>"><?= htmlspecialchars($po['po_number']) ?> (<?= htmlspecialchars($po['customer_code']) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="inwChallanNo">Challan / Invoice No. <span class="req">*</span></label>
                            <input type="text" class="cust-form-input" id="inwChallanNo" name="inwChallanNo" placeholder="e.g. DC-2026-8821" required>
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="inwChallanDate">Challan / Invoice Date <span class="req">*</span></label>
                            <input type="date" class="cust-form-input" id="inwChallanDate" name="inwChallanDate" value="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="inwVehicleNo">Vehicle No.</label>
                            <input type="text" class="cust-form-input" id="inwVehicleNo" name="inwVehicleNo" placeholder="e.g. MH-12-AB-1234">
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="inwTransporter">Transporter / Courier</label>
                            <input type="text" class="cust-form-input" id="inwTransporter" name="inwTransporter" placeholder="e.g. BlueDart / Hand Delivery">
                        </div>
                    </div>
                </div>

                <!-- Block 2: Inward Line Items (Excel/CSV Import + Manual) -->
                <div class="cust-form-block">
                    <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 8px; flex-wrap: wrap; gap: 6px;">
                        <div class="cust-form-block-header" style="margin-bottom: 0;">Received Material Manifest (Components / Consumables)</div>
                        <div style="display: flex; align-items: center; gap: 6px;">
                            <a href="viros_api/viros_inward.php?action=sample_csv" class="cust-btn cust-btn-secondary" style="font-size: 10px; padding: 2px 8px; height: 24px; text-decoration: none;">
                                Sample CSV
                            </a>
                            <label class="cust-btn cust-btn-secondary" style="font-size: 10px; padding: 2px 8px; height: 24px; cursor: pointer; margin: 0;">
                                Import CSV Manifest
                                <input type="file" id="inwCsvInput" accept=".csv" style="display: none;">
                            </label>
                            <button type="button" class="cust-btn cust-btn-primary" id="addInwRowBtn" style="font-size: 10.5px; padding: 2px 10px; height: 24px;">
                                + Add Item Row
                            </button>
                        </div>
                    </div>

                    <style>
                        .inw-manifest-table th, .inw-manifest-table td { padding: 5px 5px !important; }
                        .inw-manifest-table input, .inw-manifest-table select { box-sizing: border-box; width: 100%; }
                    </style>
                    <div style="border: 1px solid #e2e8f0; border-radius: 4px; overflow: visible;">
                        <table class="cust-table inw-manifest-table" style="font-size: 10.5px; table-layout: fixed; width: 100%;">
                            <thead>
                                <tr style="background: #f8fafc;">
                                    <th style="width: 26px;">#</th>
                                    <th>Item (Component/Consumable)</th>
                                    <th style="width: 138px;">MPN</th>
                                    <th style="width: 92px;">Lot / Batch No</th>
                                    <th style="width: 72px;">Challan Qty</th>
                                    <th style="width: 72px;">Rec Qty</th>
                                    <th style="width: 60px;">UOM</th>
                                    <th style="width: 24px;"></th>
                                </tr>
                            </thead>
                            <tbody id="inwItemsTableBody">
                                <!-- Dynamic rows -->
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Block 3: Remarks -->
                <div class="cust-form-block">
                    <div class="cust-form-group full-width">
                        <label class="cust-form-label" for="inwRemarks">Receiving Notes / Packaging Condition</label>
                        <textarea class="cust-form-textarea" id="inwRemarks" name="inwRemarks" rows="2" placeholder="e.g. ESD seal intact, humidity indicator card OK..."></textarea>
                    </div>
                </div>
            </form>

            <div class="cust-drawer-footer">
                <button type="button" class="cust-btn cust-btn-secondary" id="cancelDrawerBtn">Cancel</button>
                <button type="submit" form="inwForm" class="cust-btn cust-btn-primary" id="saveInwBtn">Save Material Inward</button>
            </div>
        </div>
    </div>

    <!-- ====================================================================== -->
    <!-- Slide-Over Drawer: Quick View Material Inward                          -->
    <!-- ====================================================================== -->
    <div class="cust-drawer-overlay" id="viewInwDrawerOverlay">
        <div class="cust-drawer" style="max-width: 720px; width: 95%;">
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                        <circle cx="12" cy="12" r="3"></circle>
                    </svg>
                    <span class="cust-drawer-title">Material Inward Details</span>
                </div>
                <button type="button" class="cust-drawer-close" id="closeViewDrawerBtn">&times;</button>
            </div>

            <div class="cust-drawer-body cust-view-simple-body">
                <div class="cust-view-block">
                    <div class="cust-view-block-header">Shipment &amp; Isolation Info</div>
                    <div class="cust-view-grid">
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Inward No</span>
                            <span class="cust-view-txt" id="prevInwNo" style="font-family: monospace; font-weight: 700;">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Status</span>
                            <span class="cust-view-txt" id="prevInwStatus">-</span>
                        </div>
                        <div class="cust-view-cell full-span">
                            <span class="cust-view-lbl">Customer (Inventory Owner)</span>
                            <span class="cust-view-txt" id="prevCustomer" style="font-weight: 600;">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Challan No &amp; Date</span>
                            <span class="cust-view-txt" id="prevChallan">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Linked Customer PO</span>
                            <span class="cust-view-txt" id="prevPoNum">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Vehicle / Transporter</span>
                            <span class="cust-view-txt" id="prevTransport">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Inward Date</span>
                            <span class="cust-view-txt" id="prevInwDate">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">IQC Inspection</span>
                            <span class="cust-view-txt" id="prevIqcInfo">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Remarks</span>
                            <span class="cust-view-txt" id="prevRemarks">-</span>
                        </div>
                    </div>
                </div>

                <div class="cust-view-block">
                    <div class="cust-view-block-header">Inwarded Items (<span id="prevLinesCount">0</span>)</div>
                    <div class="cust-table-wrap" style="max-height: 240px; overflow-y: auto;">
                        <table class="cust-table" style="font-size: 10.5px;">
                            <thead>
                                <tr style="background: #f8fafc;">
                                    <th>#</th>
                                    <th>Item Code &amp; Name</th>
                                    <th>Lot / Batch</th>
                                    <th>Challan Qty</th>
                                    <th>Rec Qty</th>
                                    <th>IQC Result</th>
                                </tr>
                            </thead>
                            <tbody id="prevLinesTableBody"></tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="cust-drawer-footer">
                <button type="button" class="cust-btn cust-btn-secondary" id="closeViewDrawerFooterBtn">Close</button>
                <button type="button" class="cust-btn cust-btn-secondary" id="printInwReceiptBtn">&#128424; Print Receipt (A4)</button>
                <button type="button" class="cust-btn cust-btn-primary" id="editFromViewBtn" style="display: none;">Edit Inward</button>
            </div>
        </div>
    </div>

    <!-- ========================================================================
         10. Slide-over Drawer (Import Material Inwards Modal)
         ======================================================================== -->
    <div class="cust-drawer-overlay" id="importDrawerOverlay">
        <div class="cust-drawer">
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                        <polyline points="17 8 12 3 7 8"></polyline>
                        <line x1="12" y1="3" x2="12" y2="15"></line>
                    </svg>
                    <span class="cust-drawer-title">Import Material Inwards from CSV</span>
                </div>
                <button type="button" class="cust-drawer-close" id="closeImportDrawerBtn" aria-label="Close Drawer">&times;</button>
            </div>

            <div class="cust-drawer-body cust-form-simple-body">
                <div class="cust-form-block">
                    <div class="cust-form-block-header">Upload CSV File</div>
                    <div class="cust-import-dropzone" id="importDropzone">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                            <polyline points="17 8 12 3 7 8"></polyline>
                            <line x1="12" y1="3" x2="12" y2="15"></line>
                        </svg>
                        <div style="font-weight: 500; font-size: 11.5px; color: #0f172a;" id="importFileNameText">Click or Drag CSV file here to upload</div>
                        <div style="font-size: 10px; color: #64748b; margin-top: 4px;">Supports standard comma-separated .csv files (Max 10MB)</div>
                        <input type="file" id="inwImportFileInput" accept=".csv, text/csv" style="display: none;">
                    </div>
                    <div id="importStatusBox" style="display: none; margin-top: 12px; padding: 10px 12px; border-radius: 4px; font-size: 11.5px; line-height: 1.4;"></div>
                </div>

                <div class="cust-form-block">
                    <div class="cust-form-block-header">Template &amp; Instructions</div>
                    <div style="font-size: 11px; color: #475569; line-height: 1.4;">
                        Download sample CSV template to ensure column headers match system expectations (Inward No, Customer Code, Challan No, Challan Date, Inward Date, PO Number, Vehicle No, Transporter, Item Code, Item Name, Category, MPN / Spec, Lot / Batch No, Reels, Challan Qty, Received Qty, UOM, Expiry Date, Remarks).
                    </div>
                    <div style="margin-top: 8px;">
                        <a href="viros_api/viros_inward.php?action=import_sample_csv" class="cust-btn cust-btn-secondary" id="downloadSampleCsvBtn" download="inward_import_sample.csv">
                            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="3" x2="12" y2="15"></line></svg>
                            <span>Download Sample CSV Template</span>
                        </a>
                    </div>
                </div>
            </div>

            <div class="cust-drawer-footer">
                <button type="button" class="cust-btn cust-btn-secondary" id="cancelImportDrawerBtn">Cancel</button>
                <button type="button" class="cust-btn cust-btn-primary" id="submitImportDrawerBtn">Upload &amp; Import</button>
            </div>
        </div>
    </div>

    <script>
        window.VIROS_ITEM_LIBRARY = <?= json_encode($itemLibrary) ?>;
    </script>

<?php include_once 'viros_includes/viros_footer.php'; ?>
