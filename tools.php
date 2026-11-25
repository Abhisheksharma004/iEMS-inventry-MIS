<?php
$page_title = "Tools & Jigs";
$extra_css  = ['viros_css/viros_customers.css'];
$extra_js   = ['viros_js/viros_tools.js'];

// Include database connection
require_once 'viros_config/viros_db.php';

// 1. Fetch real KPI statistics from MSSQL
$statSql = "
    SELECT 
        COUNT(*) AS total_count,
        SUM(CASE WHEN tool_type LIKE '%Stencil%' THEN 1 ELSE 0 END) AS stencil_count,
        SUM(CASE WHEN tool_type LIKE '%Pallet%' THEN 1 ELSE 0 END) AS pallet_count,
        SUM(CASE WHEN tool_type LIKE '%Jig%' OR tool_type LIKE '%Fixture%' THEN 1 ELSE 0 END) AS jig_count
    FROM [dbo].[ve_tools_jigs]
";
$statStmt = sqlsrv_query($conn, $statSql);
$stats = ($statStmt && $r = sqlsrv_fetch_array($statStmt, SQLSRV_FETCH_ASSOC)) ? $r : [
    'total_count'   => 0,
    'stencil_count' => 0,
    'pallet_count'  => 0,
    'jig_count'     => 0
];

$totalTools    = (int)($stats['total_count'] ?? 0);
$stencilCount  = (int)($stats['stencil_count'] ?? 0);
$palletCount   = (int)($stats['pallet_count'] ?? 0);
$jigCount      = (int)($stats['jig_count'] ?? 0);

// 2. Fetch all real tools from MSSQL
$itemsSql = "
    SELECT 
        t.id, t.tool_code, t.tool_name, t.tool_type, t.customer_code,
        t.part_number, t.rack_location, t.stroke_count, t.max_cycles,
        t.ownership, t.maintenance_due_cycles, t.status, t.remarks,
        CONVERT(VARCHAR(10), t.created_at, 120) AS created_date,
        CASE WHEN t.customer_code = 'ALL' THEN 'Company Owned / General' ELSE cust.customer_name END AS customer_display
    FROM [dbo].[ve_tools_jigs] t
    LEFT JOIN [dbo].[ve_customers] cust ON t.customer_code = cust.customer_code
    ORDER BY t.id DESC
";
$itemStmt = sqlsrv_query($conn, $itemsSql);
$tools = [];
if ($itemStmt) {
    while ($row = sqlsrv_fetch_array($itemStmt, SQLSRV_FETCH_ASSOC)) {
        $tools[] = $row;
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

// 4. Fetch part numbers for part mapping dropdown
$partSql = "SELECT part_number, part_name, customer_code FROM [dbo].[ve_parts] WHERE status = 'active' ORDER BY part_number ASC";
$partStmt = sqlsrv_query($conn, $partSql);
$partList = [];
if ($partStmt) {
    while ($prow = sqlsrv_fetch_array($partStmt, SQLSRV_FETCH_ASSOC)) {
        $partList[] = $prow;
    }
}

// 5. Default next code
$nextCode = sprintf("STN-%03d", $totalTools + 1);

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
                    <span class="cust-breadcrumb-current">Tools, Jigs &amp; Stencils Master</span>
                    <span class="cust-badge-count" id="headerCountBadge"><?= number_format($totalTools) ?> Assets</span>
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

                    <button type="button" class="cust-btn cust-btn-secondary" id="exportBtn" title="Export Tools">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                            <polyline points="7 10 12 15 17 10"></polyline>
                            <line x1="12" y1="15" x2="12" y2="3"></line>
                        </svg>
                        <span>Export CSV</span>
                    </button>

                    <button type="button" class="cust-btn cust-btn-secondary" id="openImportBtn" title="Import Tools">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                            <polyline points="17 8 12 3 7 8"></polyline>
                            <line x1="12" y1="3" x2="12" y2="15"></line>
                        </svg>
                        <span>Import</span>
                    </button>

                    <button type="button" class="cust-btn cust-btn-primary" id="openAddToolBtn">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                            <line x1="12" y1="5" x2="12" y2="19"></line>
                            <line x1="5" y1="12" x2="19" y2="12"></line>
                        </svg>
                        <span>Add Tool / Jig</span>
                    </button>
                </div>
            </div>

            <!-- 2. KPI Summary Ribbon -->
            <div class="cust-stats-grid" style="grid-template-columns: repeat(4, 1fr);">
                <!-- Total Assets -->
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Total Tooling Fleet</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value" id="kpiTotal"><?= number_format($totalTools) ?></span>
                            <span class="cust-stat-badge badge-neutral">Assets</span>
                        </div>
                    </div>
                    <div class="cust-stat-icon-wrap">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"></path>
                        </svg>
                    </div>
                </div>

                <!-- SMT Stencils -->
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">SMT Laser Stencils</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($stencilCount) ?></span>
                            <span class="cust-stat-badge badge-up">Top &amp; Bottom</span>
                        </div>
                    </div>
                    <div class="cust-stat-icon-wrap">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect>
                            <circle cx="8.5" cy="8.5" r="1.5"></circle>
                            <polyline points="21 15 16 10 5 21"></polyline>
                        </svg>
                    </div>
                </div>

                <!-- Wave Pallets -->
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Wave Solder Pallets</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($palletCount) ?></span>
                            <span class="cust-stat-badge badge-neutral">Durostone / Titanium</span>
                        </div>
                    </div>
                    <div class="cust-stat-icon-wrap">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <rect x="2" y="2" width="20" height="8" rx="2" ry="2"></rect>
                            <rect x="2" y="14" width="20" height="8" rx="2" ry="2"></rect>
                        </svg>
                    </div>
                </div>

                <!-- Testing Fixtures -->
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Testing Jigs (FCT / ICT)</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($jigCount) ?></span>
                            <span class="cust-stat-badge badge-up">Bed-of-Nails</span>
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
                        <input type="text" class="cust-search-input" id="toolSearchInput" placeholder="Search tool code, name, rack location, part number...">
                    </div>

                    <select class="cust-filter-select" id="toolTypeFilter" aria-label="Filter by Tool Type">
                        <option value="">All Tool Types</option>
                        <option value="SMT Stencil">SMT Stencil</option>
                        <option value="Wave Solder Pallet">Wave Solder Pallet</option>
                        <option value="Testing Jig (FCT)">Testing Jig (FCT)</option>
                        <option value="ICT Fixture">ICT Fixture</option>
                    </select>

                    <select class="cust-filter-select" id="toolOwnershipFilter" aria-label="Filter by Ownership">
                        <option value="">All Ownership</option>
                        <option value="Customer Owned">Customer Owned</option>
                        <option value="Company Owned">Company Owned</option>
                    </select>

                    <select class="cust-filter-select" id="toolCustomerFilter" aria-label="Filter by Customer">
                        <option value="">All Customers</option>
                        <option value="ALL">Company / General</option>
                        <?php foreach ($customerList as $cust): ?>
                            <option value="<?= htmlspecialchars($cust['customer_code']) ?>"><?= htmlspecialchars($cust['customer_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="cust-filter-right">
                    <select class="cust-filter-select no-search" id="pageSizeSelect" aria-label="Entries to show">
                        <option value="10" selected>Show 10</option>
                        <option value="25">Show 25</option>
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
                    <span id="bulkFilterMsg">tool(s) selected</span>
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

            <!-- 5. Tools Table Container -->
            <div class="cust-table-card">
                <div class="cust-table-wrap">
                    <table class="cust-table" id="toolsTable">
                        <thead>
                            <tr>
                                <th style="width: 36px; text-align: center;">
                                    <input type="checkbox" class="cust-checkbox" id="selectAllTools" aria-label="Select all rows">
                                </th>
                                <th style="width: 38px; text-align: center;">#</th>
                                <th>Tool Code</th>
                                <th>Tool / Fixture Name</th>
                                <th>Tool Type</th>
                                <th>Dedicated Part</th>
                                <th>Ownership</th>
                                <th>Rack Location</th>
                                <th>Cycle Usage / Max Life</th>
                                <th>Status</th>
                                <th style="text-align: right; width: 80px;">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="toolsTableBody">
                            <?php if (empty($tools)): ?>
                                <tr id="emptyToolRow">
                                    <td colspan="11" style="text-align: center; padding: 32px 14px; color: #64748b; font-size: 11.5px;">
                                        No tool assets found. Click <strong>"Add Tool / Jig"</strong> to register stencils and testing fixtures.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($tools as $index => $item): 
                                    $st = strtolower($item['status'] ?? 'active');
                                    $badgeClass = ($st === 'active') ? 'badge-active' : 'badge-inactive';
                                    $strokes = (int)($item['stroke_count'] ?? 0);
                                    $maxC = (int)($item['max_cycles'] ?? 50000);
                                    $pct = $maxC > 0 ? min(100, round(($strokes / $maxC) * 100)) : 0;
                                    $itemJson = htmlspecialchars(json_encode($item), ENT_QUOTES, 'UTF-8');
                                ?>
                                    <tr data-status="<?= htmlspecialchars($st) ?>" data-type="<?= htmlspecialchars($item['tool_type']) ?>" data-owner="<?= htmlspecialchars($item['ownership']) ?>" data-customer="<?= htmlspecialchars($item['customer_code']) ?>" data-tool='<?= $itemJson ?>'>
                                        <td style="text-align: center;">
                                            <input type="checkbox" class="cust-checkbox tool-row-checkbox" value="<?= htmlspecialchars($item['tool_code']) ?>">
                                        </td>
                                        <td style="text-align: center; color: #64748b; font-size: 11px; font-weight: 500;"><?= $index + 1 ?></td>
                                        <td>
                                            <a href="#view" class="tool-item-code" style="font-family: monospace; font-weight: 700; color: #0f172a; text-decoration: none; font-size: 11.5px;"><?= htmlspecialchars($item['tool_code']) ?></a>
                                        </td>
                                        <td>
                                            <span style="font-weight: 600; color: #0f172a; font-size: 11px;"><?= htmlspecialchars($item['tool_name']) ?></span>
                                            <?php if (!empty($item['remarks'])): ?>
                                                <div style="font-size: 10px; color: #64748b; max-width: 220px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;"><?= htmlspecialchars($item['remarks']) ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="cust-badge" style="background: #f1f5f9; color: #0f172a; border: 1px solid #cbd5e1; font-size: 10px; padding: 2px 6px;">
                                                <?= htmlspecialchars($item['tool_type']) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php if (!empty($item['part_number'])): ?>
                                                <span style="font-family: monospace; font-size: 10.5px; font-weight: 600; color: #2563eb;"><?= htmlspecialchars($item['part_number']) ?></span>
                                            <?php else: ?>
                                                <span style="font-size: 10.5px; color: #94a3b8;">General</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span style="font-size: 10.5px; color: #334155;">
                                                <?= htmlspecialchars($item['ownership']) ?>
                                                <?php if ($item['customer_code'] !== 'ALL'): ?>
                                                    <div style="font-size: 9.5px; color: #64748b;"><?= htmlspecialchars($item['customer_display']) ?></div>
                                                <?php endif; ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span style="font-size: 11px; color: #0f172a; font-weight: 500;"><?= htmlspecialchars($item['rack_location']) ?></span>
                                        </td>
                                        <td>
                                            <div style="display: flex; align-items: center; gap: 6px;">
                                                <span style="font-family: monospace; font-size: 10.5px;"><?= number_format($strokes) ?> / <?= number_format($maxC) ?></span>
                                                <span style="font-size: 9.5px; color: #64748b;">(<?= $pct ?>%)</span>
                                            </div>
                                            <div style="width: 100%; height: 3px; background: #e2e8f0; border-radius: 2px; margin-top: 3px; overflow: hidden;">
                                                <div style="height: 100%; width: <?= $pct ?>%; background: <?= $pct > 80 ? '#dc2626' : '#0f172a' ?>;"></div>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="cust-badge <?= $badgeClass ?>">
                                                <span class="cust-badge-dot"></span> <?= ucfirst($st) ?>
                                            </span>
                                        </td>
                                        <td style="text-align: right;">
                                            <div class="cust-actions-cell" style="justify-content: flex-end;">
                                                <button type="button" class="cust-row-btn btn-view-tool" title="Quick View">
                                                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                                                </button>
                                                <button type="button" class="cust-row-btn btn-edit-tool" title="Edit Tool">
                                                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg>
                                                </button>
                                                <button type="button" class="cust-row-btn btn-delete btn-delete-tool" title="Delete">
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
                    <span class="cust-page-info" id="toolPaginationInfo">Showing 1 to <?= count($tools) ?> of <?= $totalTools ?> tools</span>
                    <div class="cust-page-controls" id="toolPaginationControls"></div>
                </div>
            </div>

        </div> <!-- End .cust-page-container -->
    </main>

    <!-- ========================================================================
         7. Slide-over Drawer Modal (Add / Edit Tool)
         ======================================================================== -->
    <div class="cust-drawer-overlay" id="toolDrawerOverlay">
        <div class="cust-drawer">
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"></path>
                    </svg>
                    <span class="cust-drawer-title" id="drawerTitle">New Tool / Fixture</span>
                </div>
                <button type="button" class="cust-drawer-close" id="closeDrawerBtn" aria-label="Close Drawer">&times;</button>
            </div>

            <form id="toolForm" class="cust-drawer-body cust-form-simple-body">
                <!-- 1. Identification & Type -->
                <div class="cust-form-block">
                    <div class="cust-form-block-header">Tool Identification &amp; Classification</div>
                    <div class="cust-form-row">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="toolType">Tool / Fixture Type <span class="req">*</span></label>
                            <select class="cust-form-select" id="toolType" name="tool_type">
                                <option value="SMT Stencil">SMT Laser Stencil</option>
                                <option value="Wave Solder Pallet">Wave Solder Pallet Carrier</option>
                                <option value="Testing Jig (FCT)">Functional Testing Jig (FCT)</option>
                                <option value="ICT Fixture">ICT Bed-of-Nails Fixture</option>
                                <option value="Component Former">Component Former / Lead Bender</option>
                            </select>
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="toolCode">Tool Code <span class="req">*</span></label>
                            <input type="text" class="cust-form-input" id="toolCode" name="tool_code" value="<?= htmlspecialchars($nextCode) ?>" placeholder="e.g. STN-001" required>
                        </div>
                    </div>

                    <div class="cust-form-group full-width">
                        <label class="cust-form-label" for="toolName">Tool Description / Identifier <span class="req">*</span></label>
                        <input type="text" class="cust-form-input" id="toolName" name="tool_name" placeholder="e.g. Laser Cut SMT Stencil - Top Side 120um" required>
                    </div>

                    <div class="cust-form-row">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="toolCustomerCode">Customer Ownership</label>
                            <select class="cust-form-select" id="toolCustomerCode" name="customer_code">
                                <option value="ALL">Company Owned / General</option>
                                <?php foreach ($customerList as $cust): ?>
                                    <option value="<?= htmlspecialchars($cust['customer_code']) ?>"><?= htmlspecialchars($cust['customer_name']) ?> (<?= htmlspecialchars($cust['customer_code']) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="toolPartNumber">Dedicated Part Number</label>
                            <select class="cust-form-select" id="toolPartNumber" name="part_number">
                                <option value="">-- General / Multi-Part --</option>
                                <?php foreach ($partList as $pt): ?>
                                    <option value="<?= htmlspecialchars($pt['part_number']) ?>"><?= htmlspecialchars($pt['part_number']) ?> - <?= htmlspecialchars($pt['part_name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- 2. Placement & Cycle Lifespan Tracking -->
                <div class="cust-form-block">
                    <div class="cust-form-block-header">Storage Rack &amp; Lifespan Controls</div>
                    <div class="cust-form-row">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="toolRackLocation">Storage Rack / Slot Location</label>
                            <input type="text" class="cust-form-input" id="toolRackLocation" name="rack_location" value="Stencil Rack A-01" placeholder="e.g. Stencil Rack A-01, Pallet Stand B-04">
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="toolOwnership">Ownership Type</label>
                            <select class="cust-form-select" id="toolOwnership" name="ownership">
                                <option value="Customer Owned">Customer Owned (RGP Returnable)</option>
                                <option value="Company Owned">Company Owned (Factory Property)</option>
                            </select>
                        </div>
                    </div>

                    <div class="cust-form-row">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="toolStrokeCount">Current Stroke / Cycle Count</label>
                            <input type="number" class="cust-form-input" id="toolStrokeCount" name="stroke_count" value="0" min="0">
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="toolMaxCycles">Max Lifespan Cycles</label>
                            <input type="number" class="cust-form-input" id="toolMaxCycles" name="max_cycles" value="50000" min="100">
                        </div>
                    </div>

                    <div class="cust-form-row">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="toolMaintCycles">Maintenance / Tension Due Every (Cycles)</label>
                            <input type="number" class="cust-form-input" id="toolMaintCycles" name="maintenance_due_cycles" value="10000" min="100">
                        </div>
                        <div class="cust-form-group" id="toolStatusGroup" style="display: none;">
                            <label class="cust-form-label" for="toolStatus">Status</label>
                            <select class="cust-form-select" id="toolStatus" name="status">
                                <option value="active">Active</option>
                                <option value="maintenance">Under Maintenance</option>
                                <option value="scrapped">Scrapped</option>
                                <option value="returned">Returned to Customer</option>
                            </select>
                        </div>
                    </div>

                    <div class="cust-form-group full-width">
                        <label class="cust-form-label" for="toolRemarks">Remarks &amp; Technical Specifications</label>
                        <textarea class="cust-form-textarea" id="toolRemarks" name="remarks" placeholder="Thickness (um), fiducial marks, durostone titanium clamps, calibration notes..."></textarea>
                    </div>
                </div>
            </form>

            <div class="cust-drawer-footer">
                <button type="button" class="cust-btn cust-btn-secondary" id="cancelDrawerBtn">Cancel</button>
                <button type="submit" form="toolForm" class="cust-btn cust-btn-primary">Save Tool Asset</button>
            </div>
        </div>
    </div>

    <!-- ========================================================================
         8. Slide-over Drawer (View Tool Details - Unified Layout)
         ======================================================================== -->
    <div class="cust-drawer-overlay" id="toolViewDrawerOverlay">
        <div class="cust-drawer">
            <!-- Drawer Header -->
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"></path>
                    </svg>
                    <span class="cust-drawer-title" id="viewDrawerTitle">Tool Asset Details</span>
                </div>
                <button type="button" class="cust-drawer-close" id="closeViewDrawerBtn" aria-label="Close Drawer">&times;</button>
            </div>

            <!-- Drawer Body (All Details in Single Clean View matching Customer design) -->
            <div class="cust-drawer-body cust-view-simple-body">
                <!-- 1. General Information -->
                <div class="cust-view-block">
                    <div class="cust-view-block-header">General Information</div>
                    <div class="cust-view-grid">
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Tool Code</span>
                            <span class="cust-view-txt" id="prevCode" style="font-family: monospace; font-weight: 700;">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Status</span>
                            <span class="cust-view-txt" id="prevStatus">-</span>
                        </div>
                        <div class="cust-view-cell full-span">
                            <span class="cust-view-lbl">Tool / Fixture Description</span>
                            <span class="cust-view-txt" id="prevName" style="font-weight: 600;">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Tool Type</span>
                            <span class="cust-view-txt" id="prevType">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Dedicated Part Number</span>
                            <span class="cust-view-txt" id="prevPart" style="font-family: monospace; font-weight: 600; color: #2563eb;">-</span>
                        </div>
                    </div>
                </div>

                <!-- 2. Mapping & Location -->
                <div class="cust-view-block">
                    <div class="cust-view-block-header">Ownership &amp; Location</div>
                    <div class="cust-view-grid">
                        <div class="cust-view-cell full-span">
                            <span class="cust-view-lbl">Ownership Details</span>
                            <span class="cust-view-txt" id="prevOwnership">-</span>
                        </div>
                        <div class="cust-view-cell full-span">
                            <span class="cust-view-lbl">Storage Rack / Slot Location</span>
                            <span class="cust-view-txt" id="prevRack">-</span>
                        </div>
                    </div>
                </div>

                <!-- 3. Lifecycle & Wear Tracking -->
                <div class="cust-view-block">
                    <div class="cust-view-block-header">Lifecycle &amp; Wear Tracking</div>
                    <div class="cust-view-grid">
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Current Stroke Count</span>
                            <span class="cust-view-txt" id="prevStrokes" style="font-family: monospace; font-weight: 700;">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Max Lifespan Rating</span>
                            <span class="cust-view-txt" id="prevMaxCycles" style="font-family: monospace;">-</span>
                        </div>
                        <div class="cust-view-cell full-span">
                            <span class="cust-view-lbl">Calibration &amp; Maintenance Policy</span>
                            <span class="cust-view-txt" id="prevMaint">-</span>
                        </div>
                    </div>
                </div>

                <!-- 4. Technical Specifications -->
                <div class="cust-view-block">
                    <div class="cust-view-block-header">Technical Specifications</div>
                    <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 4px; padding: 8px 10px; font-size: 11px; color: #475569;" id="prevRemarks">
                        Standard PCB assembly fixture.
                    </div>
                </div>
            </div>

            <!-- Drawer Footer Actions -->
            <div class="cust-drawer-footer">
                <button type="button" class="cust-btn cust-btn-secondary" id="closeViewDrawerFooterBtn">Close</button>
                <button type="button" class="cust-btn cust-btn-primary" id="editFromViewBtn">
                    <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path>
                        <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path>
                    </svg>
                    <span>Edit Tool Asset</span>
                </button>
            </div>
        </div>
    </div>

    <!-- ========================================================================
         9. Slide-over Drawer (Import Tools Modal)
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
                    <span class="cust-drawer-title">Import Tools &amp; Jigs CSV</span>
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
                        <input type="file" id="toolImportFileInput" accept=".csv, text/csv" style="display: none;">
                    </div>
                    <div id="importStatusBox" style="display: none; margin-top: 12px; padding: 10px 12px; border-radius: 4px; font-size: 11.5px; line-height: 1.4;"></div>
                </div>

                <div class="cust-form-block">
                    <div class="cust-form-block-header">Template &amp; Instructions</div>
                    <div style="font-size: 11px; color: #475569; line-height: 1.4;">
                        Download sample CSV template with columns (Tool Code, Tool Name, Tool Type, Customer Code, Part Number, Rack Location, Max Cycles, Ownership).
                    </div>
                    <div style="margin-top: 8px;">
                        <a href="viros_api/viros_tools.php?action=sample_csv" class="cust-btn cust-btn-secondary" id="downloadSampleCsvBtn" download="tools_jigs_sample.csv">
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

<?php
// Include standard footer component
include_once 'viros_includes/viros_footer.php';
?>
