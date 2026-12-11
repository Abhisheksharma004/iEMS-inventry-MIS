<?php
$page_title = "Items";
$extra_css  = ['viros_css/viros_customers.css'];
$extra_js   = ['viros_js/viros_consumables.js'];

// Include database connection
require_once 'viros_config/viros_db.php';

// 1. Fetch real KPI statistics from MSSQL
$statSql = "
    SELECT 
        COUNT(*) AS total_count,
        SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) AS active_count,
        SUM(CASE WHEN category = 'Consumable' THEN 1 ELSE 0 END) AS solder_flux_count
    FROM [dbo].[ve_consumables]
";
$statStmt = sqlsrv_query($conn, $statSql);
$stats = ($statStmt && $r = sqlsrv_fetch_array($statStmt, SQLSRV_FETCH_ASSOC)) ? $r : [
    'total_count'       => 0,
    'active_count'      => 0,
    'solder_flux_count' => 0
];

$totalItems     = (int)($stats['total_count'] ?? 0);
$activeItems    = (int)($stats['active_count'] ?? 0);
$solderFlux     = (int)($stats['solder_flux_count'] ?? 0);
$activePct      = $totalItems > 0 ? round(($activeItems / $totalItems) * 100) : 0;

// 2. Fetch all real consumables from MSSQL
$itemsSql = "
    SELECT 
        c.id, c.consumable_code, c.consumable_name, c.item_category, c.category, c.uom,
        ISNULL(c.min_reorder_level, 0) AS min_reorder_level,
        c.supplier, c.make_model, c.mpn,
        c.customer_code, c.status, c.remarks,
        CONVERT(VARCHAR(10), c.created_at, 120) AS created_date,
        CASE WHEN c.customer_code = 'ALL' THEN 'Company Owned / General' ELSE cust.customer_name END AS customer_display
    FROM [dbo].[ve_consumables] c
    LEFT JOIN [dbo].[ve_customers] cust ON c.customer_code = cust.customer_code
    ORDER BY c.id DESC
";
$itemStmt = sqlsrv_query($conn, $itemsSql);
$consumables = [];
if ($itemStmt) {
    while ($row = sqlsrv_fetch_array($itemStmt, SQLSRV_FETCH_ASSOC)) {
        $consumables[] = $row;
    }
}

// 3. Fetch active customers & suppliers from Customer/Supplier Master
$custSql = "SELECT customer_code, customer_name FROM [dbo].[ve_customers] WHERE account_status = 'active' AND ISNULL(party_type, 'Customer') IN ('Customer', 'Both') ORDER BY customer_name ASC";
$custStmt = sqlsrv_query($conn, $custSql);
$customerList = [];
if ($custStmt) {
    while ($crow = sqlsrv_fetch_array($custStmt, SQLSRV_FETCH_ASSOC)) {
        $customerList[] = $crow;
    }
}

$suppSql = "SELECT customer_code, customer_name FROM [dbo].[ve_customers] WHERE account_status = 'active' AND ISNULL(party_type, 'Customer') IN ('Supplier', 'Both') ORDER BY customer_name ASC";
$suppStmt = sqlsrv_query($conn, $suppSql);
$supplierList = [];
if ($suppStmt) {
    while ($srow = sqlsrv_fetch_array($suppStmt, SQLSRV_FETCH_ASSOC)) {
        $supplierList[] = $srow;
    }
}

// 4. Default next code
$nextCode = sprintf("CNS-%03d", $totalItems + 1);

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
                    <span class="cust-breadcrumb-current">Consumables &amp; Components</span>
                    <span class="cust-badge-count" id="headerCountBadge"><?= number_format($totalItems) ?> Items</span>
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

                    <button type="button" class="cust-btn cust-btn-secondary" id="exportBtn" title="Export consumables & components">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                            <polyline points="7 10 12 15 17 10"></polyline>
                            <line x1="12" y1="15" x2="12" y2="3"></line>
                        </svg>
                        <span>Export CSV</span>
                    </button>

                    <button type="button" class="cust-btn cust-btn-secondary" id="openImportBtn" title="Import consumables & Components">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                            <polyline points="17 8 12 3 7 8"></polyline>
                            <line x1="12" y1="3" x2="12" y2="15"></line>
                        </svg>
                        <span>Import</span>
                    </button>

                    <button type="button" class="cust-btn cust-btn-primary" id="openAddConsumableBtn">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                            <line x1="12" y1="5" x2="12" y2="19"></line>
                            <line x1="5" y1="12" x2="19" y2="12"></line>
                        </svg>
                        <span>Add Consumable / Components</span>
                    </button>
                </div>
            </div>

            <!-- 2. KPI Summary Ribbon -->
            <div class="cust-stats-grid">
                <!-- Total Consumables -->
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Total Consumables & Components</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value" id="kpiTotal"><?= number_format($totalItems) ?></span>
                            <span class="cust-stat-badge badge-neutral">Items</span>
                        </div>
                    </div>
                    <div class="cust-stat-icon-wrap">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M10 2v7.31"></path>
                            <path d="M14 9.3V2"></path>
                            <path d="M8.5 2h7"></path>
                            <path d="M14 9.3a6.5 6.5 0 1 1-4 0"></path>
                        </svg>
                    </div>
                </div>

                <!-- Active Consumables -->
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Active Items</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value" id="kpiActive"><?= number_format($activeItems) ?></span>
                            <span class="cust-stat-badge badge-up" id="kpiActivePct"><?= $activePct ?>% Active</span>
                        </div>
                    </div>
                    <div class="cust-stat-icon-wrap">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="20 6 9 17 4 12"></polyline>
                        </svg>
                    </div>
                </div>

                <!-- Solder Paste & Bar & Flux -->
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Solder &amp; Flux Formulations</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($solderFlux) ?></span>
                            <span class="cust-stat-badge badge-up">Critical Assembly</span>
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
                        <input type="text" class="cust-search-input" id="cnsSearchInput" placeholder="Search code, name, UOM, storage...">
                    </div>

                    <select class="cust-filter-select" id="categoryFilter" aria-label="Filter by Category">
                        <option value="">All Categories</option>
                        <option value="consumable">Consumable</option>
                        <option value="component">Component</option>
                    </select>

                    <select class="cust-filter-select" id="uomFilter" aria-label="Filter by UOM">
                        <option value="">All UOM</option>
                        <option value="kg">Kg (Kilograms)</option>
                        <option value="ltr">Ltr (Liters)</option>
                        <option value="nos">Nos (Units)</option>
                        <option value="tube">Tube</option>
                        <option value="grams">Grams</option>
                    </select>

                    <select class="cust-filter-select" id="statusFilter" aria-label="Filter by Status">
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
                    <span id="bulkFilterMsg">item(s) selected</span>
                </div>
                <div class="cust-bulk-actions">
                    <button type="button" class="cust-bulk-btn" id="bulkMarkActiveBtn" title="Mark selected as active">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"></polyline></svg>
                        <span>Mark Active</span>
                    </button>
                    <button type="button" class="cust-bulk-btn" id="bulkExportBtn" title="Export selected">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                        <span>Export Selected</span>
                    </button>
                    <button type="button" class="cust-bulk-btn btn-danger" id="bulkDeleteBtn" title="Delete selected">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg>
                        <span>Delete Selected</span>
                    </button>
                    <button type="button" class="cust-bulk-btn" id="clearBulkBtn" title="Clear selection">Clear</button>
                </div>
            </div>

            <!-- 5. Consumables Table Container -->
            <div class="cust-table-card">
                <div class="cust-table-wrap">
                    <table class="cust-table" id="consumablesTable">
                        <thead>
                            <tr>
                                <th style="width: 36px; text-align: center;">
                                    <input type="checkbox" class="cust-checkbox" id="selectAllConsumables" aria-label="Select all rows">
                                </th>
                                <th style="width: 38px; text-align: center;">#</th>
                                <th>Item ID</th>
                                <th>Item Name</th>
                                <th>Item Category</th>
                                <th>Category</th>
                                <th>UOM</th>
                                <th>Min Level</th>
                                <th>Supplier</th>
                                <th>Make/Model</th>
                                <th>MPN</th>
                                <th>Customer Link</th>
                                <th>Status</th>
                                <th style="text-align: right; width: 80px;">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="consumablesTableBody">
                            <?php if (empty($consumables)): ?>
                                <tr id="emptyConsumableRow">
                                    <td colspan="14" style="text-align: center; padding: 32px 14px; color: #64748b; font-size: 11.5px;">
                                        No consumable records found. Click <strong>"Add Consumable / Components"</strong> to register consumables, components, solder paste, or flux.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($consumables as $index => $item): 
                                    $st = strtolower($item['status'] ?? 'active');
                                    $badgeClass = ($st === 'active') ? 'badge-active' : 'badge-inactive';
                                    $itemJson = htmlspecialchars(json_encode($item), ENT_QUOTES, 'UTF-8');
                                ?>
                                    <tr data-status="<?= htmlspecialchars($st) ?>" data-category="<?= strtolower(htmlspecialchars($item['category'])) ?>" data-uom="<?= strtolower(htmlspecialchars($item['uom'])) ?>" data-consumable='<?= $itemJson ?>'>
                                        <td style="text-align: center;">
                                            <input type="checkbox" class="cust-checkbox cns-row-checkbox" value="<?= htmlspecialchars($item['consumable_code']) ?>">
                                        </td>
                                        <td class="cust-row-num" style="text-align: center; color: #64748b; font-size: 11px; font-weight: 500;"><?= $index + 1 ?></td>
                                        <td><span class="cust-code-text" style="font-family: monospace; font-size: 11px;"><?= htmlspecialchars($item['consumable_code']) ?></span></td>
                                        <td>
                                            <a href="#view" class="cns-item-name" style="font-weight: 600; color: #0f172a; text-decoration: none;"><?= htmlspecialchars($item['consumable_name']) ?></a>
                                        </td>
                                        <td>
                                            <span style="font-size: 11px; color: #334155;"><?= htmlspecialchars($item['item_category'] ?? '-') ?: '-' ?></span>
                                        </td>
                                        <td>
                                            <span class="cust-badge" style="background: #f1f5f9; color: #334155; border: 1px solid #cbd5e1; font-size: 10px; padding: 1px 6px;">
                                                <?= htmlspecialchars($item['category']) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span style="font-weight: 600; font-family: monospace; font-size: 11.5px;"><?= htmlspecialchars($item['uom']) ?></span>
                                        </td>
                                        <td>
                                            <span style="font-family: monospace; font-size: 11px; color: #0f172a; font-weight: 600;"><?= rtrim(rtrim(number_format((float)($item['min_reorder_level'] ?? 0), 2, '.', ''), '0'), '.') ?></span>
                                        </td>
                                        <td>
                                            <span style="font-size: 11px; color: #334155;"><?= htmlspecialchars($item['supplier'] ?? '-') ?: '-' ?></span>
                                        </td>
                                        <td>
                                            <span style="font-size: 11px; color: #334155; font-family: monospace;"><?= htmlspecialchars($item['make_model'] ?? '-') ?: '-' ?></span>
                                        </td>
                                        <td>
                                            <span style="font-size: 11px; color: #334155; font-family: monospace;"><?= htmlspecialchars($item['mpn'] ?? '-') ?: '-' ?></span>
                                        </td>
                                        <td>
                                            <?php if ($item['customer_code'] === 'ALL'): ?>
                                                <span style="font-size: 10.5px; color: #047857; font-weight: 500;">General / Company</span>
                                            <?php else: ?>
                                                <span style="font-size: 10.5px; color: #0f172a; font-weight: 500;"><?= htmlspecialchars($item['customer_display']) ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="cust-badge <?= $badgeClass ?>">
                                                <span class="cust-badge-dot"></span> <?= ucfirst($st) ?>
                                            </span>
                                        </td>
                                        <td style="text-align: right;">
                                            <div class="cust-actions-cell" style="justify-content: flex-end;">
                                                <button type="button" class="cust-row-btn btn-view-cns" title="Quick View">
                                                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                                                </button>
                                                <button type="button" class="cust-row-btn btn-edit-cns" title="Edit Consumable">
                                                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg>
                                                </button>
                                                <button type="button" class="cust-row-btn btn-delete btn-delete-cns" title="Delete">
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
                    <span class="cust-page-info" id="cnsPaginationInfo">Showing 1 to <?= count($consumables) ?> of <?= $totalItems ?> entries</span>
                    <div class="cust-page-controls" id="cnsPaginationControls"></div>
                </div>
            </div>

        </div> <!-- End .cust-page-container -->
    </main>

    <!-- ========================================================================
         7. Slide-over Drawer Modal (Add / Edit Consumable)
         ======================================================================== -->
    <div class="cust-drawer-overlay" id="consumableDrawerOverlay">
        <div class="cust-drawer">
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M10 2v7.31"></path>
                        <path d="M14 9.3V2"></path>
                        <path d="M8.5 2h7"></path>
                        <path d="M14 9.3a6.5 6.5 0 1 1-4 0"></path>
                    </svg>
                    <span class="cust-drawer-title" id="drawerTitle">New Consumable / Components</span>
                </div>
                <button type="button" class="cust-drawer-close" id="closeDrawerBtn" aria-label="Close Drawer">&times;</button>
            </div>

            <form id="consumableForm" class="cust-drawer-body cust-form-simple-body">
                <input type="hidden" id="cnsId" name="cnsId" value="">
                <!-- 1. General Chemical Info -->
                <div class="cust-form-block">
                    <div class="cust-form-block-header">General Consumable / Components Information</div>
                    <div class="cust-form-row">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="cnsCode">Item ID</label>
                            <input type="text" class="cust-form-input" id="cnsCode" name="cnsCode" value="<?= htmlspecialchars($nextCode) ?>" placeholder="e.g. CNS-SLP-001">
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="cnsCategory">Category <span class="req">*</span></label>
                            <select class="cust-form-select" id="cnsCategory" name="cnsCategory" required>
                                <option value="">-- Select Category --</option>
                                <option value="Consumable">Consumable</option>
                                <option value="Component">Component</option>
                            </select>
                        </div>
                    </div>

                    <div class="cust-form-group full-width">
                        <label class="cust-form-label" for="cnsName">Item Name <span class="req">*</span></label>
                        <input type="text" class="cust-form-input" id="cnsName" name="cnsName" placeholder="e.g. Solder Paste SAC305 Lead-Free Type 4" required>
                    </div>

                    <div class="cust-form-group full-width">
                        <label class="cust-form-label" for="cnsItemCategory">Item Category</label>
                        <input type="text" class="cust-form-input" id="cnsItemCategory" name="cnsItemCategory" list="cnsItemCategoryList" placeholder="e.g. Resistor, Capacitor, IC, Solder Paste, Flux, IPA">
                        <datalist id="cnsItemCategoryList">
                            <option value="Resistor">
                            <option value="Capacitor">
                            <option value="Inductor">
                            <option value="Diode / Transistor">
                            <option value="IC / Microcontroller">
                            <option value="Connector">
                            <option value="PCB">
                            <option value="Solder Paste">
                            <option value="Solder Wire / Bar">
                            <option value="Flux & Activators">
                            <option value="Adhesive / Epoxy">
                            <option value="Cleaning / IPA">
                            <option value="Stencil / Tooling">
                            <option value="Packaging / ESD">
                        </datalist>
                    </div>

                    <div class="cust-form-row">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="cnsUom">Unit of Measure (UOM) <span class="req">*</span></label>
                            <select class="cust-form-select" id="cnsUom" name="cnsUom">
                                <option value="Nos">Nos (Numbers / Units)</option>
                                <option value="Pcs">Pcs (Pieces)</option>
                                <option value="Set">Set</option>
                                <option value="Pair">Pair</option>
                                <option value="Kg">Kg (Kilograms)</option>
                                <option value="Grams">Grams (g)</option>
                                <option value="Mg">Mg (Milligrams)</option>
                                <option value="Ltr">Ltr (Liters)</option>
                                <option value="Ml">Ml (Milliliters)</option>
                                <option value="Mtr">Mtr (Meters)</option>
                                <option value="Cm">Cm (Centimeters)</option>
                                <option value="Mm">Mm (Millimeters)</option>
                                <option value="Ft">Ft (Feet)</option>
                                <option value="Roll">Roll</option>
                                <option value="Reel">Reel</option>
                                <option value="Tube">Tube (Syringe)</option>
                                <option value="Spool">Spool</option>
                                <option value="Bottle">Bottle</option>
                                <option value="Jar">Jar</option>
                                <option value="Can">Can / Tin</option>
                                <option value="Drum">Drum</option>
                                <option value="Box">Box</option>
                                <option value="Pack">Pack / Packet</option>
                                <option value="Pouch">Pouch</option>
                                <option value="Bag">Bag</option>
                                <option value="Carton">Carton</option>
                                <option value="Tray">Tray</option>
                                <option value="Strip">Strip</option>
                                <option value="Sheet">Sheet</option>
                                <option value="Sqm">Sqm (Square Meters)</option>
                                <option value="Sqft">Sqft (Square Feet)</option>
                                <option value="Dozen">Dozen</option>
                            </select>
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="cnsMinLevel">Min Level (Reorder Point)</label>
                            <input type="number" step="0.01" min="0" class="cust-form-input" id="cnsMinLevel" name="cnsMinLevel" value="0" placeholder="e.g. 10">
                        </div>
                    </div>

                    <div class="cust-form-row">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="cnsSupplier">Supplier</label>
                            <select class="cust-form-select" id="cnsSupplier" name="cnsSupplier">
                                <option value="">-- Select Supplier --</option>
                                <?php foreach ($supplierList as $supp): ?>
                                    <option value="<?= htmlspecialchars($supp['customer_name']) ?>"><?= htmlspecialchars($supp['customer_name']) ?> (<?= htmlspecialchars($supp['customer_code']) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="cnsMakeModel">Make / Model</label>
                            <input type="text" class="cust-form-input" id="cnsMakeModel" name="cnsMakeModel" placeholder="e.g. Yageo RC0603 / OM-338">
                        </div>
                    </div>

                    <div class="cust-form-row">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="cnsMpn">MPN <span style="color: #64748b; font-weight: 400;">(Optional)</span></label>
                            <input type="text" class="cust-form-input" id="cnsMpn" name="cnsMpn" placeholder="e.g. RC0603FR-0710KL">
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="cnsCustomerCode">Customer Ownership</label>
                            <select class="cust-form-select" id="cnsCustomerCode" name="cnsCustomerCode">
                                <option value="ALL">Company Owned / General (All Customers)</option>
                                <?php foreach ($customerList as $cust): ?>
                                    <option value="<?= htmlspecialchars($cust['customer_code']) ?>"><?= htmlspecialchars($cust['customer_name']) ?> (<?= htmlspecialchars($cust['customer_code']) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- 2. Status & Instructions -->
                <div class="cust-form-block">
                    
                    <div class="cust-form-group" id="cnsStatusGroup" style="display: none; margin-bottom: 10px;">
                        <label class="cust-form-label" for="cnsStatus">Status</label>
                        <select class="cust-form-select" id="cnsStatus" name="cnsStatus">
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    </div>

                    <div class="cust-form-group full-width">
                        <label class="cust-form-label" for="cnsRemarks">Description</label>
                        <textarea class="cust-form-textarea" id="cnsRemarks" name="cnsRemarks" placeholder="Enter item description, specifications, or handling guidelines..."></textarea>
                    </div>
                </div>
            </form>

            <div class="cust-drawer-footer">
                <button type="button" class="cust-btn cust-btn-secondary" id="cancelDrawerBtn">Cancel</button>
                <button type="submit" form="consumableForm" class="cust-btn cust-btn-primary">Save Consumable / Components </button>
            </div>
        </div>
    </div>

    <!-- ========================================================================
         8. Slide-over Drawer (View Consumable Details - Unified Layout)
         ======================================================================== -->
    <div class="cust-drawer-overlay" id="consumableViewDrawerOverlay">
        <div class="cust-drawer">
            <!-- Drawer Header -->
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M10 2v7.31"></path>
                        <path d="M14 9.3V2"></path>
                        <path d="M8.5 2h7"></path>
                        <path d="M14 9.3a6.5 6.5 0 1 1-4 0"></path>
                    </svg>
                    <span class="cust-drawer-title" id="viewDrawerTitle">Consumable Details</span>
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
                            <span class="cust-view-lbl">Item ID</span>
                            <span class="cust-view-txt" id="prevCode" style="font-family: monospace; font-weight: 600;">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Status</span>
                            <span class="cust-view-txt" id="prevStatus">-</span>
                        </div>
                        <div class="cust-view-cell full-span">
                            <span class="cust-view-lbl">Item Name</span>
                            <span class="cust-view-txt" id="prevName" style="font-weight: 600;">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Item Category</span>
                            <span class="cust-view-txt" id="prevItemCategory">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Category</span>
                            <span class="cust-view-txt" id="prevCategory">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Unit of Measure (UOM)</span>
                            <span class="cust-view-txt" id="prevUom" style="font-family: monospace; font-weight: 600;">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Min Level (Reorder Point)</span>
                            <span class="cust-view-txt" id="prevMinLevel" style="font-family: monospace; font-weight: 600;">0</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Supplier</span>
                            <span class="cust-view-txt" id="prevSupplier">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Make / Model</span>
                            <span class="cust-view-txt" id="prevMakeModel" style="font-family: monospace;">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">MPN</span>
                            <span class="cust-view-txt" id="prevMpn" style="font-family: monospace;">-</span>
                        </div>
                    </div>
                </div>

                <!-- 2. Ownership & Inventory Policy -->
                <div class="cust-view-block">
                    <div class="cust-view-block-header">Ownership &amp; Inventory Policy</div>
                    <div class="cust-view-grid">
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Customer Ownership</span>
                            <span class="cust-view-txt" id="prevCustomer">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Stock Requisition</span>
                            <span class="cust-view-txt" style="color: #047857; font-weight: 500;">Auto-Calculated in RM Request</span>
                        </div>
                    </div>
                </div>

                <!-- 3. Technical Instructions & Specifications -->
                <div class="cust-view-block">
                    <div class="cust-view-block-header">Technical Instructions &amp; Specifications</div>
                    <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 4px; padding: 8px 10px; font-size: 11px; color: #475569;" id="prevSummary">
                        Standard PCB assembly consumable.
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
                    <span>Edit Consumable</span>
                </button>
            </div>
        </div>
    </div>

    <!-- ========================================================================
         9. Slide-over Drawer (Import Consumables Modal)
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
                    <span class="cust-drawer-title">Import Consumables & Components</span>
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
                        <input type="file" id="consumableImportFileInput" accept=".csv, text/csv" style="display: none;">
                    </div>
                    <div id="importStatusBox" style="display: none; margin-top: 12px; padding: 10px 12px; border-radius: 4px; font-size: 11.5px; line-height: 1.4;"></div>
                </div>

                <div class="cust-form-block">
                    <div class="cust-form-block-header">Template &amp; Field Value Guide</div>
                    <div style="font-size: 11px; color: #475569; line-height: 1.4;">
                        Download the sample CSV template and match exact spellings below to avoid validation or mapping mistakes:
                    </div>
                    <div style="margin-top: 8px; border: 1px solid #e2e8f0; border-radius: 4px; overflow: hidden;">
                        <table class="cust-table" style="font-size: 10px; margin: 0;">
                            <thead>
                                <tr style="background: #f8fafc;">
                                    <th style="padding: 5px 6px;">CSV Column</th>
                                    <th style="padding: 5px 6px;">Allowed Values / Example</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr><td style="padding: 4px 6px; font-weight: 600;">Item ID</td><td style="padding: 4px 6px; font-family: monospace;">CNS-001, CMP-001 (Unique; auto-generated if blank)</td></tr>
                                <tr><td style="padding: 4px 6px; font-weight: 600;">Item Name *</td><td style="padding: 4px 6px;">e.g. Solder Paste SAC305 / SMD Resistor 10K 0603</td></tr>
                                <tr><td style="padding: 4px 6px; font-weight: 600;">Item Category</td><td style="padding: 4px 6px;">e.g. Resistor, Capacitor, IC, Connector, Solder Paste, Flux</td></tr>
                                <tr><td style="padding: 4px 6px; font-weight: 600;">Category *</td><td style="padding: 4px 6px; font-family: monospace;">Consumable | Component</td></tr>
                                <tr><td style="padding: 4px 6px; font-weight: 600;">UOM *</td><td style="padding: 4px 6px; font-family: monospace;">Nos, Pcs, Set, Pair, Dozen, Kg, Grams, Mg, Ltr, Ml, Mtr, Cm, Mm, Ft, Roll, Reel, Tube, Spool, Bottle, Jar, Can, Drum, Box, Pack, Pouch, Bag, Carton, Tray, Strip, Sheet, Sqm, Sqft</td></tr>
                                <tr><td style="padding: 4px 6px; font-weight: 600;">Min Level (reorder point)</td><td style="padding: 4px 6px; font-family: monospace;">Number (e.g. 10, 500, 2.5)</td></tr>
                                <tr><td style="padding: 4px 6px; font-weight: 600;">Supplier</td><td style="padding: 4px 6px;">e.g. Alpha Assembly / Mouser / DigiKey</td></tr>
                                <tr><td style="padding: 4px 6px; font-weight: 600;">Make/Model</td><td style="padding: 4px 6px; font-family: monospace;">e.g. OM-338 / Yageo</td></tr>
                                <tr><td style="padding: 4px 6px; font-weight: 600;">MPN</td><td style="padding: 4px 6px; font-family: monospace;">Optional Manufacturer Part Number (e.g. RC0603FR-0710KL)</td></tr>
                                <tr><td style="padding: 4px 6px; font-weight: 600;">Customer Code</td><td style="padding: 4px 6px; font-family: monospace;">ALL (General) or Customer Code (e.g. CUST-001)</td></tr>
                                <tr><td style="padding: 4px 6px; font-weight: 600;">Status</td><td style="padding: 4px 6px; font-family: monospace;">active | inactive</td></tr>
                                <tr><td style="padding: 4px 6px; font-weight: 600;">Description</td><td style="padding: 4px 6px;">Optional item description / storage instructions</td></tr>
                            </tbody>
                        </table>
                    </div>
                    <div style="margin-top: 10px;">
                        <a href="viros_api/viros_consumables.php?action=sample_csv" class="cust-btn cust-btn-secondary" id="downloadSampleCsvBtn" download="consumables_import_sample.csv">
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
