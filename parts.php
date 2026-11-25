<?php
$page_title = "Part Master";
$extra_css  = ['viros_css/viros_customers.css'];
$extra_js   = ['viros_js/viros_parts.js'];

// Include database connection
require_once 'viros_config/viros_db.php';

// 1. Fetch real KPI statistics from MSSQL
$statSql = "
    SELECT 
        COUNT(*) AS total_count,
        SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) AS active_count,
        SUM(CASE WHEN smt_required = 1 THEN 1 ELSE 0 END) AS smt_count,
        SUM(CASE WHEN mi_required = 1 THEN 1 ELSE 0 END) AS mi_count
    FROM [dbo].[ve_parts]
";
$statStmt = sqlsrv_query($conn, $statSql);
$stats = ($statStmt && $r = sqlsrv_fetch_array($statStmt, SQLSRV_FETCH_ASSOC)) ? $r : [
    'total_count'  => 0,
    'active_count' => 0,
    'smt_count'    => 0,
    'mi_count'     => 0
];

$totalParts  = (int)($stats['total_count'] ?? 0);
$activeParts = (int)($stats['active_count'] ?? 0);
$smtParts    = (int)($stats['smt_count'] ?? 0);
$miParts     = (int)($stats['mi_count'] ?? 0);
$activePct   = $totalParts > 0 ? round(($activeParts / $totalParts) * 100) : 0;

// 2. Fetch all real parts from MSSQL
$itemsSql = "
    SELECT 
        p.id, p.customer_code, p.part_number, p.part_name, p.motherboard_name,
        p.bom_version, p.process_count, p.approval_required, p.smt_required,
        p.mi_required, p.packing_type, p.pack_size, p.status, p.remarks,
        CONVERT(VARCHAR(10), p.created_at, 120) AS created_date,
        c.customer_name,
        (SELECT COUNT(*) FROM [dbo].[ve_part_processes] pp WHERE pp.part_id = p.id) AS actual_process_count,
        (SELECT COUNT(*) FROM [dbo].[ve_part_consumables] pc WHERE pc.part_id = p.id) AS consumable_count
    FROM [dbo].[ve_parts] p
    LEFT JOIN [dbo].[ve_customers] c ON p.customer_code = c.customer_code
    ORDER BY p.id DESC
";
$itemStmt = sqlsrv_query($conn, $itemsSql);
$parts = [];
if ($itemStmt) {
    while ($row = sqlsrv_fetch_array($itemStmt, SQLSRV_FETCH_ASSOC)) {
        $parts[] = $row;
    }
}

// 3. Fetch active customers for dropdown
$custSql = "SELECT customer_code, customer_name FROM [dbo].[ve_customers] WHERE account_status = 'active' ORDER BY customer_name ASC";
$custStmt = sqlsrv_query($conn, $custSql);
$customerList = [];
if ($custStmt) {
    while ($crow = sqlsrv_fetch_array($custStmt, SQLSRV_FETCH_ASSOC)) {
        $customerList[] = $crow;
    }
}

// 4. Fetch standard processes for routing builder
$prcSql = "SELECT process_code, process_name, stage, standard_sequence, is_mandatory_default, requires_scan FROM [dbo].[ve_processes] WHERE status = 'active' ORDER BY standard_sequence ASC";
$prcStmt = sqlsrv_query($conn, $prcSql);
$processLibrary = [];
if ($prcStmt) {
    while ($prow = sqlsrv_fetch_array($prcStmt, SQLSRV_FETCH_ASSOC)) {
        $processLibrary[] = $prow;
    }
}

// 5. Fetch active consumables for mapping
$cnsSql = "SELECT consumable_code, consumable_name, category, uom FROM [dbo].[ve_consumables] WHERE status = 'active' ORDER BY consumable_name ASC";
$cnsStmt = sqlsrv_query($conn, $cnsSql);
$consumableLibrary = [];
if ($cnsStmt) {
    while ($cnrow = sqlsrv_fetch_array($cnsStmt, SQLSRV_FETCH_ASSOC)) {
        $consumableLibrary[] = $cnrow;
    }
}

// Include standard header component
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
                    <span class="cust-breadcrumb-link">Masters</span>
                    <span class="cust-breadcrumb-separator">/</span>
                    <span class="cust-breadcrumb-current">Part Master (BOM &amp; Routing)</span>
                    <span class="cust-badge-count" id="headerCountBadge"><?= number_format($totalParts) ?> Parts</span>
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

                    <button type="button" class="cust-btn cust-btn-secondary" id="exportBtn" title="Export parts">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                            <polyline points="7 10 12 15 17 10"></polyline>
                            <line x1="12" y1="15" x2="12" y2="3"></line>
                        </svg>
                        <span>Export CSV</span>
                    </button>

                    <button type="button" class="cust-btn cust-btn-secondary" id="openImportBtn" title="Import parts">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                            <polyline points="17 8 12 3 7 8"></polyline>
                            <line x1="12" y1="3" x2="12" y2="15"></line>
                        </svg>
                        <span>Import</span>
                    </button>

                    <button type="button" class="cust-btn cust-btn-primary" id="openAddPartBtn">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                            <line x1="12" y1="5" x2="12" y2="19"></line>
                            <line x1="5" y1="12" x2="19" y2="12"></line>
                        </svg>
                        <span>Add Part Master</span>
                    </button>
                </div>
            </div>

            <!-- 2. KPI Summary Ribbon -->
            <div class="cust-stats-grid" style="grid-template-columns: repeat(4, 1fr);">
                <!-- Total Parts -->
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Total Part Models</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value" id="kpiTotal"><?= number_format($totalParts) ?></span>
                            <span class="cust-stat-badge badge-neutral">Part Masters</span>
                        </div>
                    </div>
                    <div class="cust-stat-icon-wrap">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <rect x="2" y="3" width="20" height="14" rx="2" ry="2"></rect>
                            <line x1="8" y1="21" x2="16" y2="21"></line>
                            <line x1="12" y1="17" x2="12" y2="21"></line>
                        </svg>
                    </div>
                </div>

                <!-- Active Parts -->
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Active Part Numbers</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value" id="kpiActive"><?= number_format($activeParts) ?></span>
                            <span class="cust-stat-badge badge-up" id="kpiActivePct"><?= $activePct ?>% Active</span>
                        </div>
                    </div>
                    <div class="cust-stat-icon-wrap">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="20 6 9 17 4 12"></polyline>
                        </svg>
                    </div>
                </div>

                <!-- SMT Ready Boards -->
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">SMT Floor Routing</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($smtParts) ?></span>
                            <span class="cust-stat-badge badge-up">SMT Required</span>
                        </div>
                    </div>
                    <div class="cust-stat-icon-wrap">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <rect x="2" y="2" width="20" height="8" rx="2" ry="2"></rect>
                            <rect x="2" y="14" width="20" height="8" rx="2" ry="2"></rect>
                        </svg>
                    </div>
                </div>

                <!-- MI Assembly Boards -->
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">MI Assembly Routing</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($miParts) ?></span>
                            <span class="cust-stat-badge badge-neutral">Through-Hole</span>
                        </div>
                    </div>
                    <div class="cust-stat-icon-wrap">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="12" cy="12" r="10"></circle>
                            <polyline points="12 6 12 12 14 10"></polyline>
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
                        <input type="text" class="cust-search-input" id="partSearchInput" placeholder="Search part number, description, motherboard...">
                    </div>

                    <select class="cust-filter-select" id="partCustomerFilter" aria-label="Filter by Customer">
                        <option value="">All Customers</option>
                        <?php foreach ($customerList as $c): ?>
                            <option value="<?= htmlspecialchars($c['customer_code']) ?>"><?= htmlspecialchars($c['customer_name']) ?></option>
                        <?php endforeach; ?>
                    </select>

                    <select class="cust-filter-select" id="partStatusFilter" aria-label="Filter by Status">
                        <option value="">All Statuses</option>
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                    </select>
                </div>

                <div class="cust-filter-right">
                    <select class="cust-filter-select no-search" id="pageSizeSelect" aria-label="Entries to show">
                        <option value="10" selected>Show 10</option>
                        <option value="25">Show 25</option>
                        <option value="50">Show 50</option>
                        <option value="all">Show All</option>
                    </select>

                    <button type="button" class="cust-btn cust-btn-secondary" id="resetFiltersBtn" title="Reset Filters">
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <line x1="18" y1="6" x2="6" y2="18"></line>
                            <line x1="6" y1="6" x2="18" y2="18"></line>
                        </svg>
                        <span>Reset</span>
                    </button>
                </div>
            </div>

            <!-- 4. Bulk Actions Toolbar -->
            <div class="cust-bulk-bar" id="bulkActionBar">
                <div class="cust-bulk-content">
                    <span class="cust-bulk-count-badge" id="selectedCount">0</span>
                    <span id="bulkFilterMsg">part(s) selected</span>
                </div>
                <div class="cust-bulk-actions">
                    <button type="button" class="cust-bulk-btn" id="bulkMarkActiveBtn" title="Mark selected as active">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"></polyline></svg>
                        <span>Mark Active</span>
                    </button>
                    <button type="button" class="cust-bulk-btn btn-danger" id="bulkDeleteBtn" title="Delete selected">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg>
                        <span>Delete Selected</span>
                    </button>
                    <button type="button" class="cust-bulk-btn" id="clearBulkBtn" title="Clear selection">Clear</button>
                </div>
            </div>

            <!-- 5. Parts Table Container -->
            <div class="cust-table-card">
                <div class="cust-table-wrap">
                    <table class="cust-table" id="partsTable">
                        <thead>
                            <tr>
                                <th style="width: 36px; text-align: center;">
                                    <input type="checkbox" class="cust-checkbox" id="selectAllParts" aria-label="Select all rows">
                                </th>
                                <th style="width: 38px; text-align: center;">#</th>
                                <th>Part Number &amp; Motherboard</th>
                                <th>Description / Model</th>
                                <th>Customer</th>
                                <th>BOM Ver</th>
                                <th>SMT / MI</th>
                                <th>Process Routing</th>
                                <th>Consumables</th>
                                <th>Packing &amp; Pack Size</th>
                                <th>Status</th>
                                <th style="text-align: right; width: 80px;">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="partsTableBody">
                            <?php if (empty($parts)): ?>
                                <tr id="emptyPartRow">
                                    <td colspan="12" style="text-align: center; padding: 32px 14px; color: #64748b; font-size: 11.5px;">
                                        No part records found. Click <strong>"Add Part Master"</strong> to configure customer PCB assemblies.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($parts as $index => $item): 
                                    $st = strtolower($item['status'] ?? 'active');
                                    $badgeClass = ($st === 'active') ? 'badge-active' : 'badge-inactive';
                                    $procCount = $item['actual_process_count'] ?: $item['process_count'];
                                    $cnsCount  = (int)($item['consumable_count'] ?? 0);
                                    $itemJson  = htmlspecialchars(json_encode($item), ENT_QUOTES, 'UTF-8');
                                ?>
                                    <tr data-id="<?= $item['id'] ?>" data-status="<?= htmlspecialchars($st) ?>" data-customer="<?= htmlspecialchars($item['customer_code']) ?>" data-part='<?= $itemJson ?>'>
                                        <td style="text-align: center;">
                                            <input type="checkbox" class="cust-checkbox part-row-checkbox" value="<?= $item['id'] ?>">
                                        </td>
                                        <td style="text-align: center; color: #64748b; font-size: 11px; font-weight: 500;"><?= $index + 1 ?></td>
                                        <td>
                                            <a href="#view" class="part-item-number" style="font-family: monospace; font-weight: 700; color: #0f172a; text-decoration: none; font-size: 11.5px;"><?= htmlspecialchars($item['part_number']) ?></a>
                                            <div style="font-size: 10px; color: #64748b; font-family: monospace;">MB: <?= htmlspecialchars($item['motherboard_name']) ?></div>
                                        </td>
                                        <td>
                                            <span style="font-weight: 600; color: #0f172a; font-size: 11px;"><?= htmlspecialchars($item['part_name']) ?></span>
                                            <?php if (!empty($item['remarks'])): ?>
                                                <div style="font-size: 10px; color: #64748b; max-width: 200px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;"><?= htmlspecialchars($item['remarks']) ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span style="font-size: 11px; color: #0f172a; font-weight: 500;"><?= htmlspecialchars($item['customer_name'] ?? $item['customer_code']) ?></span>
                                        </td>
                                        <td>
                                            <span class="cust-badge" style="background: #f8fafc; border: 1px solid #cbd5e1; font-family: monospace; font-size: 10.5px; padding: 1px 6px;">
                                                <?= htmlspecialchars($item['bom_version']) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div style="display: flex; gap: 4px;">
                                                <?php if (!empty($item['smt_required'])): ?>
                                                    <span style="font-size: 9.5px; font-weight: 700; background: #0f172a; color: #fff; padding: 1px 4px; border-radius: 2px;">SMT</span>
                                                <?php endif; ?>
                                                <?php if (!empty($item['mi_required'])): ?>
                                                    <span style="font-size: 9.5px; font-weight: 700; background: #475569; color: #fff; padding: 1px 4px; border-radius: 2px;">MI</span>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="cust-badge" style="background: #eff6ff; color: #1e40af; border: 1px solid #bfdbfe; font-size: 10.5px; padding: 2px 7px; font-weight: 600;">
                                                <?= $procCount ?> Stages
                                            </span>
                                        </td>
                                        <td>
                                            <span class="cust-badge" style="background: #f0fdf4; color: #166534; border: 1px solid #bbf7d0; font-size: 10.5px; padding: 2px 7px;">
                                                <?= $cnsCount ?> Formula<?= $cnsCount !== 1 ? 's' : '' ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div style="font-size: 11px; color: #334155;"><?= htmlspecialchars($item['packing_type']) ?></div>
                                            <div style="font-size: 10px; color: #64748b; font-family: monospace;"><?= htmlspecialchars($item['pack_size']) ?> / BIN</div>
                                        </td>
                                        <td>
                                            <span class="cust-badge <?= $badgeClass ?>">
                                                <span class="cust-badge-dot"></span> <?= ucfirst($st) ?>
                                            </span>
                                        </td>
                                        <td style="text-align: right;">
                                            <div class="cust-actions-cell" style="justify-content: flex-end;">
                                                <button type="button" class="cust-row-btn btn-view-part" title="Quick View">
                                                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                                                </button>
                                                <button type="button" class="cust-row-btn btn-edit-part" title="Edit Part Master">
                                                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg>
                                                </button>
                                                <button type="button" class="cust-row-btn btn-delete btn-delete-part" title="Delete">
                                                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <!-- 6. Table Footer Pagination -->
                <div class="cust-pagination-bar">
                    <span class="cust-page-info" id="partPaginationInfo">Showing 1 to <?= count($parts) ?> of <?= $totalParts ?> parts</span>
                    <div class="cust-page-controls" id="partPaginationControls"></div>
                </div>
            </div>

        </div> <!-- End .cust-page-container -->
    </main>

    <!-- ========================================================================
         7. Slide-over Drawer Modal (Add / Edit Part Master)
         ======================================================================== -->
    <div class="cust-drawer-overlay" id="partDrawerOverlay">
        <div class="cust-drawer" style="max-width: 680px; width: 680px;">
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <rect x="2" y="3" width="20" height="14" rx="2" ry="2"></rect>
                        <line x1="8" y1="21" x2="16" y2="21"></line>
                        <line x1="12" y1="17" x2="12" y2="21"></line>
                    </svg>
                    <span class="cust-drawer-title" id="drawerTitle">New Part Master</span>
                </div>
                <button type="button" class="cust-drawer-close" id="closeDrawerBtn" aria-label="Close Drawer">&times;</button>
            </div>

            <form id="partForm" class="cust-drawer-body cust-form-simple-body" style="padding-bottom: 30px;">
                <input type="hidden" id="partId" name="part_id" value="0">

                <!-- Block 1: Customer & Part Identification -->
                <div class="cust-form-block">
                    <div class="cust-form-block-header">Part &amp; Customer Master Identification</div>
                    
                    <div class="cust-form-row">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="partCustomerCode">Customer <span class="req">*</span></label>
                            <select class="cust-form-select" id="partCustomerCode" name="customer_code" required>
                                <option value="">-- Select Customer --</option>
                                <?php foreach ($customerList as $cust): ?>
                                    <option value="<?= htmlspecialchars($cust['customer_code']) ?>"><?= htmlspecialchars($cust['customer_name']) ?> (<?= htmlspecialchars($cust['customer_code']) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="partNumber">Customer Part Number <span class="req">*</span></label>
                            <input type="text" class="cust-form-input" id="partNumber" name="part_number" placeholder="e.g. PCB-SOLAR-INV-V2" required>
                        </div>
                    </div>

                    <div class="cust-form-group full-width">
                        <label class="cust-form-label" for="partName">Part Description / Model Name <span class="req">*</span></label>
                        <input type="text" class="cust-form-input" id="partName" name="part_name" placeholder="e.g. 5kW Solar Inverter Main Control Board" required>
                    </div>

                    <div class="cust-form-row">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="partMotherboard">Motherboard Name <span class="req">*</span></label>
                            <input type="text" class="cust-form-input" id="partMotherboard" name="motherboard_name" placeholder="e.g. INVERTER_MB_REV2" required>
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="partBomVersion">BOM Version <span class="req">*</span></label>
                            <input type="text" class="cust-form-input" id="partBomVersion" name="bom_version" value="V1.0" placeholder="e.g. V1.0" required>
                        </div>
                    </div>

                    <div class="cust-form-row">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="partPackingType">Packing Type</label>
                            <select class="cust-form-select" id="partPackingType" name="packing_type">
                                <option value="Customer BIN">Customer BIN (Dedicated Tray)</option>
                                <option value="Own BIN">Own BIN (Company Tray)</option>
                                <option value="ESD Carton Box">ESD Shielding Carton Box</option>
                                <option value="Vacuum Sealed Bag">Vacuum Sealed Moisture Barrier</option>
                            </select>
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="partPackSize">Pack Size (Qty / BIN) <span class="req">*</span></label>
                            <input type="number" class="cust-form-input" id="partPackSize" name="pack_size" value="50" min="1" max="1000" required>
                        </div>
                    </div>

                    <!-- Manufacturing Flags -->
                    <div style="display: flex; gap: 20px; margin-top: 8px; padding-top: 8px; border-top: 1px dashed #e2e8f0;">
                        <label style="display: flex; align-items: center; gap: 6px; font-size: 11px; cursor: pointer; color: #0f172a;">
                            <input type="checkbox" id="partSmtReq" name="smt_required" value="1" checked>
                            <strong>SMT Required</strong>
                        </label>
                        <label style="display: flex; align-items: center; gap: 6px; font-size: 11px; cursor: pointer; color: #0f172a;">
                            <input type="checkbox" id="partMiReq" name="mi_required" value="1" checked>
                            <strong>MI Required</strong>
                        </label>
                        <label style="display: flex; align-items: center; gap: 6px; font-size: 11px; cursor: pointer; color: #0f172a;">
                            <input type="checkbox" id="partApprovalReq" name="approval_required" value="1" checked>
                            <strong>QC Approval Required</strong>
                        </label>
                        <div id="partStatusGroup" style="display: none; margin-left: auto; align-items: center;">
                            <select class="cust-form-select no-search" id="partStatus" name="status" data-no-search="true" style="height: 24px; font-size: 11px; padding: 2px 6px;">
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- Block 2: Process Routing Configurator (2 to 20 Processes) -->
                <div class="cust-form-block">
                    <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 8px;">
                        <div class="cust-form-block-header" style="margin-bottom: 0;">Manufacturing Process Routing (2–20 Stages)</div>
                        <button type="button" class="cust-btn cust-btn-secondary" id="addProcessRowBtn" style="font-size: 10.5px; padding: 2px 8px; height: 24px;">
                            + Add Process Stage
                        </button>
                    </div>
                    <div style="font-size: 10px; color: #64748b; margin-bottom: 8px;">
                        Configure the exact sequential stages for this part. MES barcode scanner will strictly validate this sequence.
                    </div>

                    <table class="cust-table" style="font-size: 11px; margin-bottom: 6px;" id="routingConfigTable">
                        <thead>
                            <tr style="background: #f8fafc;">
                                <th style="width: 38px; text-align: center;">Seq</th>
                                <th style="width: 70px;">Stage</th>
                                <th>Process Name</th>
                                <th style="width: 80px; text-align: center;">Mandatory</th>
                                <th style="width: 80px; text-align: center;">Scan Req</th>
                                <th style="width: 36px;"></th>
                            </tr>
                        </thead>
                        <tbody id="routingConfigTableBody">
                            <!-- Injected dynamically by JS -->
                        </tbody>
                    </table>
                </div>

                <!-- Block 3: Consumables Formula Mapping -->
                <div class="cust-form-block">
                    <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 8px;">
                        <div class="cust-form-block-header" style="margin-bottom: 0;">Consumables Formula Mapping (Per PCB)</div>
                        <button type="button" class="cust-btn cust-btn-secondary" id="addConsumableRowBtn" style="font-size: 10.5px; padding: 2px 8px; height: 24px;">
                            + Add Consumable Formula
                        </button>
                    </div>
                    <div style="font-size: 10px; color: #64748b; margin-bottom: 8px;">
                        Specify per-PCB consumption (e.g. Solder Paste 0.0025 Kg/PCB, Flux 0.001 Ltr/PCB). The RM Request module will automatically calculate bulk needs!
                    </div>

                    <table class="cust-table" style="font-size: 11px; margin-bottom: 6px;" id="consumablesConfigTable">
                        <thead>
                            <tr style="background: #f8fafc;">
                                <th>Consumable / Chemical</th>
                                <th style="width: 100px;">Req Qty / PCB</th>
                                <th style="width: 60px;">UOM</th>
                                <th>Application Remarks</th>
                                <th style="width: 36px;"></th>
                            </tr>
                        </thead>
                        <tbody id="consumablesConfigTableBody">
                            <!-- Injected dynamically by JS -->
                        </tbody>
                    </table>
                </div>

                <!-- Block 4: Remarks / Engineering Notes -->
                <div class="cust-form-block">
                    <div class="cust-form-block-header">ECN &amp; Engineering Instructions</div>
                    <textarea class="cust-form-textarea" id="partRemarks" name="remarks" placeholder="Customer special requirements, temperature profiles, IPC classification criteria..."></textarea>
                </div>
            </form>

            <div class="cust-drawer-footer">
                <button type="button" class="cust-btn cust-btn-secondary" id="cancelDrawerBtn">Cancel</button>
                <button type="submit" form="partForm" class="cust-btn cust-btn-primary">Save Part Master</button>
            </div>
        </div>
    </div>

    <!-- ========================================================================
         8. Slide-over Drawer (View Part Master Details)
         ======================================================================== -->
    <div class="cust-drawer-overlay" id="partViewDrawerOverlay">
        <div class="cust-drawer" style="max-width: 600px; width: 600px;">
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <rect x="2" y="3" width="20" height="14" rx="2" ry="2"></rect>
                        <line x1="8" y1="21" x2="16" y2="21"></line>
                        <line x1="12" y1="17" x2="12" y2="21"></line>
                    </svg>
                    <span class="cust-drawer-title" id="viewDrawerTitle">Part Master Details</span>
                </div>
                <button type="button" class="cust-drawer-close" id="closeViewDrawerBtn" aria-label="Close Drawer">&times;</button>
            </div>

            <div class="cust-drawer-body cust-view-simple-body">
                <div class="cust-view-block">
                    <div class="cust-view-block-header">General Information</div>
                    <div class="cust-view-grid">
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Part Number</span>
                            <span class="cust-view-txt" id="prevPartNum" style="font-family: monospace; font-weight: 700;">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Status</span>
                            <span class="cust-view-txt" id="prevStatus">-</span>
                        </div>
                        <div class="cust-view-cell full-span">
                            <span class="cust-view-lbl">Part Description / Model</span>
                            <span class="cust-view-txt" id="prevPartName" style="font-weight: 600;">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Customer</span>
                            <span class="cust-view-txt" id="prevCustomer">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Motherboard Identifier</span>
                            <span class="cust-view-txt" id="prevMotherboard" style="font-family: monospace;">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">BOM Version</span>
                            <span class="cust-view-txt" id="prevBomVer" style="font-family: monospace; font-weight: 600;">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Packing Details</span>
                            <span class="cust-view-txt" id="prevPacking">-</span>
                        </div>
                        <div class="cust-view-cell full-span">
                            <span class="cust-view-lbl">Manufacturing Routing Flags</span>
                            <div style="display: flex; gap: 8px; margin-top: 2px;" id="prevFlags">
                                <!-- Populated dynamically -->
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Process Sequence Table -->
                <div class="cust-view-block">
                    <div class="cust-view-block-header">Configured Process Routing (<span id="prevProcCount">0</span> Stages)</div>
                    <div class="cust-table-wrap" style="max-height: 200px; overflow-y: auto;">
                        <table class="cust-table" style="font-size: 10.5px;">
                            <thead>
                                <tr style="background: #f8fafc;">
                                    <th style="width: 30px;">#</th>
                                    <th>Stage</th>
                                    <th>Process Name</th>
                                    <th>Mandatory</th>
                                    <th>Scan Req</th>
                                </tr>
                            </thead>
                            <tbody id="prevProcTableBody">
                                <!-- Populated dynamically -->
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Consumables Mapping Table -->
                <div class="cust-view-block">
                    <div class="cust-view-block-header">Consumable Formulations (<span id="prevCnsCount">0</span> Formulations)</div>
                    <div class="cust-table-wrap" style="max-height: 180px; overflow-y: auto;">
                        <table class="cust-table" style="font-size: 10.5px;">
                            <thead>
                                <tr style="background: #f8fafc;">
                                    <th>Consumable Item</th>
                                    <th>Consumption / PCB</th>
                                    <th>Remarks</th>
                                </tr>
                            </thead>
                            <tbody id="prevCnsTableBody">
                                <!-- Populated dynamically -->
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Remarks -->
                <div class="cust-view-block">
                    <div class="cust-view-block-header">Engineering Notes</div>
                    <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 4px; padding: 8px 10px; font-size: 11px; color: #475569;" id="prevRemarks">
                        Standard PCB production routing.
                    </div>
                </div>
            </div>

            <div class="cust-drawer-footer">
                <button type="button" class="cust-btn cust-btn-secondary" id="closeViewDrawerFooterBtn">Close</button>
                <button type="button" class="cust-btn cust-btn-primary" id="editFromViewBtn">
                    <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path>
                        <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path>
                    </svg>
                    <span>Edit Part Master</span>
                </button>
            </div>
        </div>
    </div>

    <!-- ========================================================================
         9. Slide-over Drawer (Import Parts Modal)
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
                    <span class="cust-drawer-title">Import Part Master Excel / CSV</span>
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
                        <input type="file" id="partImportFileInput" accept=".csv, text/csv" style="display: none;">
                    </div>
                    <div id="importStatusBox" style="display: none; margin-top: 12px; padding: 10px 12px; border-radius: 4px; font-size: 11.5px; line-height: 1.4;"></div>
                </div>

                <div class="cust-form-block">
                    <div class="cust-form-block-header">Template &amp; Instructions</div>
                    <div style="font-size: 11px; color: #475569; line-height: 1.4;">
                        Download sample CSV template with standard columns (Customer Code, Part Number, Part Name, Motherboard Name, BOM Version, Process Count, SMT, MI, Packing).
                    </div>
                    <div style="margin-top: 8px;">
                        <a href="viros_api/viros_parts.php?action=sample_csv" class="cust-btn cust-btn-secondary" id="downloadSampleCsvBtn" download="parts_master_sample.csv">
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

    <!-- Pass JSON options to JavaScript -->
    <script>
        window.VIROS_PROCESS_LIBRARY = <?= json_encode($processLibrary) ?>;
        window.VIROS_CONSUMABLE_LIBRARY = <?= json_encode($consumableLibrary) ?>;
    </script>

<?php
// Include standard footer component
include_once 'viros_includes/viros_footer.php';
?>
