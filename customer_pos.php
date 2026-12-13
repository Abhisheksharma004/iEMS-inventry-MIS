<?php
$page_title = "Customer POs";
$extra_css  = ['viros_css/viros_customers.css'];
$extra_js   = ['viros_js/viros_customer_pos.js'];

require_once 'viros_config/viros_db.php';

// 1. Fetch KPI Statistics
$statSql = "
    SELECT 
        COUNT(*) AS total_pos,
        SUM(CASE WHEN po_status IN ('open', 'in_progress') THEN 1 ELSE 0 END) AS active_pos,
        ISNULL((SELECT SUM(order_qty) FROM [dbo].[ve_customer_po_items]), 0) AS total_ordered,
        ISNULL((SELECT SUM(order_qty - dispatched_qty) FROM [dbo].[ve_customer_po_items]), 0) AS pending_dispatch
    FROM [dbo].[ve_customer_pos]
";
$statStmt = sqlsrv_query($conn, $statSql);
$stats = ($statStmt && $r = sqlsrv_fetch_array($statStmt, SQLSRV_FETCH_ASSOC)) ? $r : [
    'total_pos' => 0, 'active_pos' => 0, 'total_ordered' => 0, 'pending_dispatch' => 0
];

$totalPOs        = (int)($stats['total_pos'] ?? 0);
$activePOs       = (int)($stats['active_pos'] ?? 0);
$totalOrdered    = (int)($stats['total_ordered'] ?? 0);
$pendingDispatch = max(0, (int)($stats['pending_dispatch'] ?? 0));

// 2. Fetch PO List
$poSql = "
    SELECT 
        po.id, po.po_number, po.customer_code,
        CONVERT(VARCHAR(10), po.po_date, 120) AS po_date,
        CONVERT(VARCHAR(10), po.delivery_due_date, 120) AS delivery_due_date,
        po.priority, po.po_status, po.remarks, po.created_by,
        CONVERT(VARCHAR(10), po.created_at, 120) AS created_date,
        c.customer_name,
        (SELECT COUNT(*) FROM [dbo].[ve_customer_po_items] pi WHERE pi.po_id = po.id) AS line_count,
        ISNULL((SELECT SUM(order_qty) FROM [dbo].[ve_customer_po_items] pi WHERE pi.po_id = po.id), 0) AS total_order_qty,
        ISNULL((SELECT SUM(produced_qty) FROM [dbo].[ve_customer_po_items] pi WHERE pi.po_id = po.id), 0) AS total_produced_qty,
        ISNULL((SELECT SUM(dispatched_qty) FROM [dbo].[ve_customer_po_items] pi WHERE pi.po_id = po.id), 0) AS total_dispatched_qty,
        (
            SELECT COUNT(*)
            FROM [dbo].[ve_customer_po_items] pi
            INNER JOIN [dbo].[ve_boms] ob ON pi.bom_id = ob.id
            WHERE pi.po_id = po.id AND po.po_status IN ('open', 'in_progress') AND ob.status = 'inactive'
              AND EXISTS (
                  SELECT 1 FROM [dbo].[ve_boms] nb
                  WHERE nb.part_id = ob.part_id AND nb.customer_code = ob.customer_code
                    AND nb.status = 'active' AND nb.qc_status = 'approved' AND nb.id <> ob.id
              )
        ) AS ecn_outdated_count
    FROM [dbo].[ve_customer_pos] po
    LEFT JOIN [dbo].[ve_customers] c ON po.customer_code = c.customer_code
    ORDER BY po.id DESC
";
$poStmt = sqlsrv_query($conn, $poSql);
$posList = [];
if ($poStmt) {
    while ($row = sqlsrv_fetch_array($poStmt, SQLSRV_FETCH_ASSOC)) {
        $posList[] = $row;
    }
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

// 4. Fetch Active Parts (including Motherboard Name)
$partsSql = "SELECT id, part_number, part_name, motherboard_name, customer_code FROM [dbo].[ve_parts] WHERE status = 'active' ORDER BY part_number ASC, motherboard_name ASC";
$partsStmt = sqlsrv_query($conn, $partsSql);
$partsList = [];
if ($partsStmt) {
    while ($pr = sqlsrv_fetch_array($partsStmt, SQLSRV_FETCH_ASSOC)) {
        $partsList[] = $pr;
    }
}

// 5. Fetch Active BOMs (prioritize QC approved)
$bomsSql = "SELECT id, bom_code, part_id, ecn_version, qc_status FROM [dbo].[ve_boms] WHERE status = 'active' ORDER BY CASE WHEN qc_status = 'approved' THEN 0 ELSE 1 END, id DESC";
$bomsStmt = sqlsrv_query($conn, $bomsSql);
$bomsList = [];
if ($bomsStmt) {
    while ($br = sqlsrv_fetch_array($bomsStmt, SQLSRV_FETCH_ASSOC)) {
        $bomsList[] = $br;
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
                    <span class="cust-breadcrumb-current">Customer Purchase Orders</span>
                    <span class="cust-badge-count" id="headerCountBadge"><?= number_format($totalPOs) ?> POs</span>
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

                    <button type="button" class="cust-btn cust-btn-secondary" id="exportBtn" title="Export POs to CSV">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                            <polyline points="7 10 12 15 17 10"></polyline>
                            <line x1="12" y1="15" x2="12" y2="3"></line>
                        </svg>
                        <span>Export CSV</span>
                    </button>

                    <button type="button" class="cust-btn cust-btn-secondary" id="openImportBtn" title="Import Customer POs from CSV">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                            <polyline points="17 8 12 3 7 8"></polyline>
                            <line x1="12" y1="3" x2="12" y2="15"></line>
                        </svg>
                        <span>Import</span>
                    </button>

                    <button type="button" class="cust-btn cust-btn-primary" id="addPoBtn">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                            <line x1="12" y1="5" x2="12" y2="19"></line>
                            <line x1="5" y1="12" x2="19" y2="12"></line>
                        </svg>
                        <span>New Customer PO</span>
                    </button>
                </div>
            </div>

            <!-- 2. KPI Summary Ribbon -->
            <div class="cust-stats-grid" style="grid-template-columns: repeat(4, 1fr);">
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Total Customer POs</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($totalPOs) ?></span>
                            <span class="cust-stat-badge badge-neutral">Registered</span>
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
                        <span class="cust-stat-label">Open / Active POs</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($activePOs) ?></span>
                            <span class="cust-stat-badge badge-up">In Execution</span>
                        </div>
                    </div>
                    <div class="cust-stat-icon-wrap">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="22 12 18 12 15 21 9 3 6 12 2 12"></polyline>
                        </svg>
                    </div>
                </div>

                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Total Ordered Qty</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($totalOrdered) ?></span>
                            <span class="cust-stat-badge badge-neutral">PCBs</span>
                        </div>
                    </div>
                    <div class="cust-stat-icon-wrap">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <rect x="2" y="7" width="20" height="14" rx="2"></rect>
                            <path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"></path>
                        </svg>
                    </div>
                </div>

                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Pending Dispatch Qty</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($pendingDispatch) ?></span>
                            <span class="cust-stat-badge badge-up">Backlog</span>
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
                        <input type="text" class="cust-search-input" id="poSearchInput" placeholder="Search PO number, customer, date...">
                    </div>

                    <select class="cust-filter-select" id="customerFilter" aria-label="Filter by Customer">
                        <option value="">All Customers</option>
                        <?php foreach ($customersList as $c): ?>
                            <option value="<?= strtolower(htmlspecialchars($c['customer_code'])) ?>"><?= htmlspecialchars($c['customer_name']) ?> (<?= htmlspecialchars($c['customer_code']) ?>)</option>
                        <?php endforeach; ?>
                    </select>

                    <select class="cust-filter-select" id="statusFilter" aria-label="Filter by Status">
                        <option value="">All Statuses</option>
                        <option value="open">Open</option>
                        <option value="in_progress">In Progress</option>
                        <option value="completed">Completed</option>
                        <option value="on_hold">On Hold</option>
                        <option value="cancelled">Cancelled</option>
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

            <!-- 4. PO Table -->
            <div class="cust-table-card">
                <div class="cust-table-wrap">
                    <table class="cust-table" id="poTable">
                        <thead>
                            <tr>
                                <th>PO Number</th>
                                <th>Customer</th>
                                <th>PO Date / Due Date</th>
                                <th>Priority</th>
                                <th>Lines &amp; Order Qty</th>
                                <th>Prod / Dispatch</th>
                                <th>Status</th>
                                <th class="col-actions">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="poTableBody">
                            <?php if (empty($posList)): ?>
                                <tr class="empty-state-row">
                                    <td colspan="8" style="text-align: center; padding: 36px 20px; color: #64748b;">
                                        No Customer PO records found. Click <strong>"New Customer PO"</strong> to register an order.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($posList as $po):
                                    $st = strtolower($po['po_status'] ?? 'open');
                                    $rowJson = htmlspecialchars(json_encode($po), ENT_QUOTES, 'UTF-8');
                                    $stClass = in_array($st, ['open', 'in_progress', 'completed']) ? 'badge-active' : ($st === 'on_hold' ? 'badge-on-hold' : 'badge-inactive');
                                    $stLabel = ucwords(str_replace('_', ' ', $st));
                                ?>
                                <tr data-customer="<?= strtolower(htmlspecialchars($po['customer_code'])) ?>" data-status="<?= htmlspecialchars($st) ?>" data-po='<?= $rowJson ?>'>
                                    <td><span class="cust-badge" style="background: #f8fafc; border: 1px solid #cbd5e1; font-family: monospace; font-size: 10.5px; padding: 1px 6px; font-weight: 700;"><?= htmlspecialchars($po['po_number']) ?></span></td>
                                    <td>
                                        <div style="font-weight: 600; color: #0f172a;"><?= htmlspecialchars($po['customer_name'] ?? $po['customer_code']) ?></div>
                                        <div style="font-size: 10px; color: #94a3b8; font-family: monospace;"><?= htmlspecialchars($po['customer_code']) ?></div>
                                    </td>
                                    <td>
                                        <div style="font-size: 11px;"><strong>PO:</strong> <?= htmlspecialchars($po['po_date']) ?></div>
                                        <div style="font-size: 10.5px; color: #64748b;"><strong>Due:</strong> <?= htmlspecialchars($po['delivery_due_date'] ?: '-') ?></div>
                                    </td>
                                    <td>
                                        <span class="cust-badge" style="background: #f8fafc; border: 1px solid #cbd5e1; font-size: 10.5px; padding: 1px 6px;"><?= htmlspecialchars($po['priority']) ?></span>
                                    </td>
                                    <td>
                                        <strong><?= number_format((int)$po['total_order_qty']) ?></strong> PCBs
                                        <div style="font-size: 10px; color: #64748b;"><?= (int)$po['line_count'] ?> Part(s)</div>
                                    </td>
                                    <td>
                                        <div style="font-size: 10.5px;">Prod: <strong><?= number_format((int)$po['total_produced_qty']) ?></strong></div>
                                        <div style="font-size: 10.5px; color: #64748b;">Disp: <strong><?= number_format((int)$po['total_dispatched_qty']) ?></strong></div>
                                    </td>
                                    <td>
                                        <span class="cust-badge <?= $stClass ?>"><span class="cust-badge-dot"></span> <?= htmlspecialchars($stLabel) ?></span>
                                        <?php if (!empty($po['ecn_outdated_count'])): ?>
                                            <div style="margin-top: 4px;">
                                                <button type="button" class="cust-badge btn-upgrade-po-ecn" style="background:#fffbeb;border:1px solid #fde68a;color:#b45309;font-size:9.5px;padding:1px 6px;cursor:pointer;" title="Click to upgrade PO to latest Approved BOM ECN">
                                                    &#9888; New ECN Available (Upgrade)
                                                </button>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td style="text-align: right;">
                                        <div class="cust-actions-cell" style="justify-content: flex-end;">
                                            <button type="button" class="cust-row-btn btn-view" title="Quick View PO">
                                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                                    <circle cx="12" cy="12" r="3"></circle>
                                                </svg>
                                            </button>
                                            <button type="button" class="cust-row-btn btn-edit" title="Edit PO">
                                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path>
                                                    <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path>
                                                </svg>
                                            </button>
                                            <button type="button" class="cust-row-btn btn-delete" title="Delete PO">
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

                <!-- 5. Table Footer Pagination -->
                <div class="cust-pagination-bar">
                    <span class="cust-page-info" id="paginationInfo">
                        Showing <strong><?= count($posList) ?></strong> of <strong><?= count($posList) ?></strong> POs
                    </span>
                    <div class="cust-page-controls" id="paginationControls"></div>
                </div>
            </div>

        </div>
    </main>

    <!-- ====================================================================== -->
    <!-- Slide-Over Drawer: Add / Edit Customer PO                              -->
    <!-- ====================================================================== -->
    <div class="cust-drawer-overlay" id="poDrawerOverlay">
        <div class="cust-drawer" style="max-width: 820px; width: 95%;">
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                        <polyline points="14 2 14 8 20 8"></polyline>
                    </svg>
                    <span class="cust-drawer-title" id="drawerTitle">New Customer PO</span>
                </div>
                <button type="button" class="cust-drawer-close" id="closeDrawerBtn">&times;</button>
            </div>

            <form id="poForm" class="cust-drawer-body cust-form-simple-body" style="padding-bottom: 30px;">
                <input type="hidden" id="poId" name="poId" value="">

                <!-- Block 1: PO Header -->
                <div class="cust-form-block">
                    <div class="cust-form-block-header">Purchase Order Header</div>
                    <div class="cust-form-row">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="poNumber">Customer PO Number <span class="req">*</span></label>
                            <input type="text" class="cust-form-input" id="poNumber" name="poNumber" placeholder="e.g. PO/2026/0045 or CPO-001" required>
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="poCustomerCode">Customer <span class="req">*</span></label>
                            <select class="cust-form-select" id="poCustomerCode" name="poCustomerCode" required>
                                <option value="">-- Select Customer --</option>
                                <?php foreach ($customersList as $c): ?>
                                    <option value="<?= htmlspecialchars($c['customer_code']) ?>"><?= htmlspecialchars($c['customer_name']) ?> (<?= htmlspecialchars($c['customer_code']) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="cust-form-row">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="poDate">PO Date <span class="req">*</span></label>
                            <input type="date" class="cust-form-input" id="poDate" name="poDate" value="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="poDueDate">Delivery Due Date</label>
                            <input type="date" class="cust-form-input" id="poDueDate" name="poDueDate">
                        </div>
                    </div>

                    <div class="cust-form-row">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="poPriority">Priority</label>
                            <select class="cust-form-select" id="poPriority" name="poPriority">
                                <option value="Normal">Normal</option>
                                <option value="Urgent">Urgent</option>
                                <option value="Critical">Critical</option>
                            </select>
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="poStatus">PO Status</label>
                            <select class="cust-form-select" id="poStatus" name="poStatus">
                                <option value="open">Open</option>
                                <option value="in_progress">In Progress</option>
                                <option value="on_hold">On Hold</option>
                                <option value="completed">Completed</option>
                                <option value="cancelled">Cancelled</option>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- Block 2: Order Line Items -->
                <div class="cust-form-block">
                    <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 8px;">
                        <div class="cust-form-block-header" style="margin-bottom: 0;">Order Line Items (Parts &amp; Approved BOM)</div>
                        <button type="button" class="cust-btn cust-btn-primary" id="addPoRowBtn" style="font-size: 10.5px; padding: 2px 10px; height: 24px;">
                            + Add Part Line
                        </button>
                    </div>

                    <div style="border: 1px solid #e2e8f0; border-radius: 4px; overflow: visible;">
                        <table class="cust-table" style="font-size: 10.5px;">
                            <thead>
                                <tr style="background: #f8fafc;">
                                    <th style="width: 30px;">#</th>
                                    <th style="min-width: 190px;">Part Number</th>
                                    <th style="min-width: 150px;">Linked BOM / ECN</th>
                                    <th style="width: 85px;">Order Qty</th>
                                    <th style="width: 120px;">Schedule Date</th>
                                    <th style="width: 30px;"></th>
                                </tr>
                            </thead>
                            <tbody id="poItemsTableBody">
                                <!-- Dynamic rows -->
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Block 3: Remarks -->
                <div class="cust-form-block">
                    <div class="cust-form-group full-width">
                        <label class="cust-form-label" for="poRemarks">Order Remarks / Special Instructions</label>
                        <textarea class="cust-form-textarea" id="poRemarks" name="poRemarks" rows="2" placeholder="Optional dispatch, packing, or customer instructions..."></textarea>
                    </div>
                </div>
            </form>

            <div class="cust-drawer-footer">
                <button type="button" class="cust-btn cust-btn-secondary" id="cancelDrawerBtn">Cancel</button>
                <button type="submit" form="poForm" class="cust-btn cust-btn-primary" id="savePoBtn">Save Customer PO</button>
            </div>
        </div>
    </div>

    <!-- ====================================================================== -->
    <!-- Slide-Over Drawer: Quick View Customer PO                              -->
    <!-- ====================================================================== -->
    <div class="cust-drawer-overlay" id="viewPoDrawerOverlay">
        <div class="cust-drawer" style="max-width: 680px; width: 95%;">
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                        <circle cx="12" cy="12" r="3"></circle>
                    </svg>
                    <span class="cust-drawer-title">Customer PO Details</span>
                </div>
                <button type="button" class="cust-drawer-close" id="closeViewDrawerBtn">&times;</button>
            </div>

            <div class="cust-drawer-body cust-view-simple-body">
                <div class="cust-view-block">
                    <div class="cust-view-block-header">Order Information</div>
                    <div class="cust-view-grid">
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">PO Number</span>
                            <span class="cust-view-txt" id="prevPoNum" style="font-family: monospace; font-weight: 700;">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Status</span>
                            <span class="cust-view-txt" id="prevPoStatus">-</span>
                        </div>
                        <div class="cust-view-cell full-span">
                            <span class="cust-view-lbl">Customer</span>
                            <span class="cust-view-txt" id="prevCustomer" style="font-weight: 600;">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">PO Date</span>
                            <span class="cust-view-txt" id="prevPoDate">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Delivery Due Date</span>
                            <span class="cust-view-txt" id="prevDueDate">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Priority</span>
                            <span class="cust-view-txt" id="prevPriority">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Created By</span>
                            <span class="cust-view-txt" id="prevCreatedBy">-</span>
                        </div>
                        <div class="cust-view-cell full-span">
                            <span class="cust-view-lbl">Remarks</span>
                            <span class="cust-view-txt" id="prevRemarks">-</span>
                        </div>
                    </div>
                </div>

                <div class="cust-view-block">
                    <div class="cust-view-block-header">Ordered Part Line Items (<span id="prevLinesCount">0</span>)</div>
                    <div class="cust-table-wrap" style="max-height: 240px; overflow-y: auto;">
                        <table class="cust-table" style="font-size: 10.5px;">
                            <thead>
                                <tr style="background: #f8fafc;">
                                    <th>#</th>
                                    <th>Part Number &amp; Name</th>
                                    <th>BOM / ECN</th>
                                    <th>Ordered</th>
                                    <th>Produced</th>
                                    <th>Dispatched</th>
                                    <th>Schedule</th>
                                </tr>
                            </thead>
                            <tbody id="prevLinesTableBody"></tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="cust-drawer-footer">
                <button type="button" class="cust-btn cust-btn-secondary" id="closeViewDrawerFooterBtn">Close</button>
                <button type="button" class="cust-btn cust-btn-primary" id="editFromViewBtn">Edit PO</button>
            </div>
        </div>
    </div>

    <!-- ========================================================================
         10. Slide-over Drawer (Import Customer POs Modal)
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
                    <span class="cust-drawer-title">Import Customer POs from CSV</span>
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
                        <input type="file" id="poImportFileInput" accept=".csv, text/csv" style="display: none;">
                    </div>
                    <div id="importStatusBox" style="display: none; margin-top: 12px; padding: 10px 12px; border-radius: 4px; font-size: 11.5px; line-height: 1.4;"></div>
                </div>

                <div class="cust-form-block">
                    <div class="cust-form-block-header">Template &amp; Instructions</div>
                    <div style="font-size: 11px; color: #475569; line-height: 1.4;">
                        Download sample CSV template to ensure column headers match system expectations (PO Number, Customer Code, PO Date, Due Date, Priority, Part Number, BOM Code, Order Qty, Schedule Date, Remarks).
                    </div>
                    <div style="margin-top: 8px;">
                        <a href="viros_api/viros_customer_pos.php?action=import_sample_csv" class="cust-btn cust-btn-secondary" id="downloadSampleCsvBtn" download="customer_pos_import_sample.csv">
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
        window.VIROS_PARTS_LIBRARY = <?= json_encode($partsList) ?>;
        window.VIROS_BOMS_LIBRARY  = <?= json_encode($bomsList) ?>;
    </script>

<?php include_once 'viros_includes/viros_footer.php'; ?>
