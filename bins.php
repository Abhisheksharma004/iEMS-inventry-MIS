<?php
$page_title = "BIN Master";
$extra_css  = ['viros_css/viros_customers.css'];
$extra_js   = ['viros_js/viros_qr.js', 'viros_js/viros_bins.js'];

// Include database connection
require_once 'viros_config/viros_db.php';

// 1. Fetch real KPI statistics from MSSQL
$statSql = "
    SELECT 
        COUNT(*) AS total_count,
        SUM(CASE WHEN current_status = 'Available' THEN 1 ELSE 0 END) AS available_count,
        SUM(CASE WHEN current_status = 'Occupied' THEN 1 ELSE 0 END) AS occupied_count,
        SUM(CASE WHEN current_status IN ('In-Transit', 'Customer Premises') THEN 1 ELSE 0 END) AS transit_count
    FROM [dbo].[ve_bins]
";
$statStmt = sqlsrv_query($conn, $statSql);
$stats = ($statStmt && $r = sqlsrv_fetch_array($statStmt, SQLSRV_FETCH_ASSOC)) ? $r : [
    'total_count'     => 0,
    'available_count' => 0,
    'occupied_count'  => 0,
    'transit_count'   => 0
];

$totalBins     = (int)($stats['total_count'] ?? 0);
$availableBins = (int)($stats['available_count'] ?? 0);
$occupiedBins  = (int)($stats['occupied_count'] ?? 0);
$transitBins   = (int)($stats['transit_count'] ?? 0);
$availablePct  = $totalBins > 0 ? round(($availableBins / $totalBins) * 100) : 0;

// 2. Fetch all real bins from MSSQL
$itemsSql = "
    SELECT 
        b.id, b.bin_code, b.bin_name, b.bin_type, ISNULL(b.store_type, 'FG Store') AS store_type, b.customer_code,
        b.capacity_pcs, b.current_status, b.current_location,
        b.current_part_number, b.current_qty,
        b.status, b.remarks,
        CONVERT(VARCHAR(10), b.created_at, 120) AS created_date,
        CASE WHEN b.customer_code = 'ALL' THEN 'Company Owned / General' ELSE cust.customer_name END AS customer_display
    FROM [dbo].[ve_bins] b
    LEFT JOIN [dbo].[ve_customers] cust ON b.customer_code = cust.customer_code
    ORDER BY b.id DESC
";
$itemStmt = sqlsrv_query($conn, $itemsSql);
$bins = [];
if ($itemStmt) {
    while ($row = sqlsrv_fetch_array($itemStmt, SQLSRV_FETCH_ASSOC)) {
        $bins[] = $row;
    }
}

// 3. Fetch active customers for customer ownership dropdown
$custSql = "SELECT customer_code, customer_name FROM [dbo].[ve_customers] WHERE account_status = 'active' ORDER BY customer_name ASC";
$custStmt = sqlsrv_query($conn, $custSql);
$customerList = [];
if ($custStmt) {
    while ($crow = sqlsrv_fetch_array($custStmt, SQLSRV_FETCH_ASSOC)) {
        $customerList[] = $crow;
    }
}

// 4. Default next code
$nextCode = sprintf("BIN-OWN-%03d", $totalBins + 1);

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
                    <span class="cust-breadcrumb-current">BIN &amp; Pallet Master (QR Tracked)</span>
                    <span class="cust-badge-count" id="headerCountBadge"><?= number_format($totalBins) ?> Bins</span>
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

                    <button type="button" class="cust-btn cust-btn-secondary" id="exportBtn" title="Export Bins">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                            <polyline points="7 10 12 15 17 10"></polyline>
                            <line x1="12" y1="15" x2="12" y2="3"></line>
                        </svg>
                        <span>Export CSV</span>
                    </button>

                    <button type="button" class="cust-btn cust-btn-secondary" id="openImportBtn" title="Import Bins">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                            <polyline points="17 8 12 3 7 8"></polyline>
                            <line x1="12" y1="3" x2="12" y2="15"></line>
                        </svg>
                        <span>Import</span>
                    </button>

                    <button type="button" class="cust-btn cust-btn-primary" id="openAddBinBtn">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                            <line x1="12" y1="5" x2="12" y2="19"></line>
                            <line x1="5" y1="12" x2="19" y2="12"></line>
                        </svg>
                        <span>Add BIN / Tray</span>
                    </button>
                </div>
            </div>

            <!-- 2. KPI Summary Ribbon -->
            <div class="cust-stats-grid" style="grid-template-columns: repeat(4, 1fr);">
                <!-- Total Bins -->
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Total BIN Asset Fleet</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value" id="kpiTotal"><?= number_format($totalBins) ?></span>
                            <span class="cust-stat-badge badge-neutral">Trays &amp; Bins</span>
                        </div>
                    </div>
                    <div class="cust-stat-icon-wrap">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <rect x="2" y="7" width="20" height="14" rx="2"></rect>
                            <path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"></path>
                        </svg>
                    </div>
                </div>

                <!-- Available Bins -->
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Available / Empty Bins</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value" id="kpiAvailable"><?= number_format($availableBins) ?></span>
                            <span class="cust-stat-badge badge-up"><?= $availablePct ?>% Ready</span>
                        </div>
                    </div>
                    <div class="cust-stat-icon-wrap">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="20 6 9 17 4 12"></polyline>
                        </svg>
                    </div>
                </div>

                <!-- Occupied Bins -->
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Occupied (WIP / FG Loaded)</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($occupiedBins) ?></span>
                            <span class="cust-stat-badge badge-up">In Floor / Store</span>
                        </div>
                    </div>
                    <div class="cust-stat-icon-wrap">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect>
                            <line x1="9" y1="3" x2="9" y2="21"></line>
                        </svg>
                    </div>
                </div>

                <!-- In-Transit / Customer Premises -->
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">In-Transit / RGP Returnable</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($transitBins) ?></span>
                            <span class="cust-stat-badge badge-neutral">Customer Premises</span>
                        </div>
                    </div>
                    <div class="cust-stat-icon-wrap">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <rect x="1" y="3" width="15" height="13"></rect>
                            <polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon>
                            <circle cx="5.5" cy="18.5" r="2.5"></circle>
                            <circle cx="18.5" cy="18.5" r="2.5"></circle>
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
                        <input type="text" class="cust-search-input" id="binSearchInput" placeholder="Search bin code, name, location, part loaded...">
                    </div>

                    <select class="cust-filter-select" id="binTypeFilter" aria-label="Filter by Type">
                        <option value="">All BIN Types</option>
                        <option value="Own BIN">Own BIN (Company QR)</option>
                        <option value="Customer BIN">Customer BIN (Dedicated)</option>
                        <option value="ESD Tray">ESD Tray / Magazine Rack</option>
                    </select>

                    <select class="cust-filter-select" id="binStoreFilter" aria-label="Filter by Store Type">
                        <option value="">All Stores (RM &amp; FG)</option>
                        <option value="FG Store">FG Store</option>
                        <option value="RM Store">RM Store</option>
                        <option value="Both">Both (RM &amp; FG)</option>
                    </select>

                    <select class="cust-filter-select" id="binStatusFilter" aria-label="Filter by Operational Status">
                        <option value="">All Operational Statuses</option>
                        <option value="Available">Available (Empty)</option>
                        <option value="Occupied">Occupied (Loaded)</option>
                        <option value="In-Transit">In-Transit / Customer</option>
                    </select>

                    <select class="cust-filter-select" id="binCustomerFilter" aria-label="Filter by Customer">
                        <option value="">All Ownership</option>
                        <option value="ALL">Company Owned</option>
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
                    <span id="bulkFilterMsg">bin(s) selected</span>
                </div>
                <div class="cust-bulk-actions">
                    <button type="button" class="cust-bulk-btn" id="bulkPrintQrBtn" title="Print QR Labels for selected BINs">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7"></rect><rect x="14" y="3" width="7" height="7"></rect><rect x="3" y="14" width="7" height="7"></rect><path d="M14 14h3v3h-3zM18 14h3v7h-7v-3"></path></svg>
                        <span>Print QR Labels</span>
                    </button>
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

            <!-- 5. Bins Table Container -->
            <div class="cust-table-card">
                <div class="cust-table-wrap">
                    <table class="cust-table" id="binsTable">
                        <thead>
                            <tr>
                                <th style="width: 36px; text-align: center;">
                                    <input type="checkbox" class="cust-checkbox" id="selectAllBins" aria-label="Select all rows">
                                </th>
                                <th style="width: 38px; text-align: center;">#</th>
                                <th>BIN Code &amp; QR Identifier</th>
                                <th>BIN / Pallet Description</th>
                                <th>Store Type</th>
                                <th>Type</th>
                                <th>Capacity</th>
                                <th>Operational Status</th>
                                <th>Current Location &amp; Load</th>
                                <th>Ownership</th>
                                <th>Status</th>
                                <th style="text-align: right; width: 80px;">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="binsTableBody">
                            <?php if (empty($bins)): ?>
                                <tr id="emptyBinRow">
                                    <td colspan="12" style="text-align: center; padding: 32px 14px; color: #64748b; font-size: 11.5px;">
                                        No BIN records found. Click <strong>"Add BIN / Tray"</strong> to register factory transport containers.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($bins as $index => $item): 
                                    $st = strtolower($item['status'] ?? 'active');
                                    $cStatus = $item['current_status'] ?? 'Available';
                                    $storeType = $item['store_type'] ?? 'FG Store';
                                    $badgeClass = ($st === 'active') ? 'badge-active' : 'badge-inactive';
                                    $itemJson = htmlspecialchars(json_encode($item), ENT_QUOTES, 'UTF-8');
                                ?>
                                    <tr data-status="<?= htmlspecialchars($st) ?>" data-type="<?= htmlspecialchars($item['bin_type']) ?>" data-store="<?= htmlspecialchars(strtolower($storeType)) ?>" data-cstatus="<?= htmlspecialchars($cStatus) ?>" data-customer="<?= htmlspecialchars($item['customer_code']) ?>" data-bin='<?= $itemJson ?>'>
                                        <td style="text-align: center;">
                                            <input type="checkbox" class="cust-checkbox bin-row-checkbox" value="<?= htmlspecialchars($item['bin_code']) ?>">
                                        </td>
                                        <td style="text-align: center; color: #64748b; font-size: 11px; font-weight: 500;"><?= $index + 1 ?></td>
                                        <td>
                                            <a href="#view" class="bin-item-code" style="font-family: monospace; font-weight: 700; color: #0f172a; text-decoration: none; font-size: 11.5px;"><?= htmlspecialchars($item['bin_code']) ?></a>
                                            <div style="font-size: 9.5px; color: #64748b; font-family: monospace;">BIN: <?= htmlspecialchars($item['bin_code']) ?></div>
                                        </td>
                                        <td>
                                            <span style="font-weight: 600; color: #0f172a; font-size: 11px;"><?= htmlspecialchars($item['bin_name']) ?></span>
                                            <?php if (!empty($item['remarks'])): ?>
                                                <div style="font-size: 10px; color: #64748b; max-width: 220px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;"><?= htmlspecialchars($item['remarks']) ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php
                                            $stBadgeStyle = $storeType === 'RM Store' ? 'background: #fff7ed; color: #c2410c; border: 1px solid #fed7aa;' : ($storeType === 'Both' ? 'background: #f5f3ff; color: #6d28d9; border: 1px solid #ddd6fe;' : 'background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0;');
                                            ?>
                                            <span class="cust-badge" style="<?= $stBadgeStyle ?> font-size: 10px; padding: 1px 6px;">
                                                <?= htmlspecialchars($storeType) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="cust-badge" style="background: #f1f5f9; color: #334155; border: 1px solid #cbd5e1; font-size: 10px; padding: 2px 6px;">
                                                <?= htmlspecialchars($item['bin_type']) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span style="font-family: monospace; font-weight: 600; font-size: 11px;"><?= htmlspecialchars($item['capacity_pcs']) ?> Pcs</span>
                                        </td>
                                        <td>
                                            <?php 
                                            $stgStyle = 'background: #f0fdf4; color: #166534; border: 1px solid #bbf7d0;';
                                            if ($cStatus === 'Occupied') $stgStyle = 'background: #eff6ff; color: #1e40af; border: 1px solid #bfdbfe; font-weight: 600;';
                                            elseif ($cStatus === 'In-Transit' || $cStatus === 'Customer Premises') $stgStyle = 'background: #fffbeb; color: #b45309; border: 1px solid #fde68a; font-weight: 600;';
                                            ?>
                                            <span class="cust-badge" style="<?= $stgStyle ?> font-size: 10px; padding: 2px 7px;">
                                                <?= htmlspecialchars($cStatus) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div style="font-size: 11px; color: #0f172a; font-weight: 500;"><?= htmlspecialchars($item['current_location']) ?></div>
                                            <?php if (!empty($item['current_part_number'])): ?>
                                                <div style="font-size: 10px; color: #2563eb; font-family: monospace;">Loaded: <?= htmlspecialchars($item['current_part_number']) ?> (<?= $item['current_qty'] ?> pcs)</div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($item['customer_code'] === 'ALL'): ?>
                                                <span style="font-size: 10.5px; color: #047857; font-weight: 500;">Company Owned</span>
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
                                                <button type="button" class="cust-row-btn btn-print-bin-qr" title="Print BIN QR Label">
                                                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7"></rect><rect x="14" y="3" width="7" height="7"></rect><rect x="3" y="14" width="7" height="7"></rect><path d="M14 14h3v3h-3zM18 14h3v7h-7v-3"></path></svg>
                                                </button>
                                                <button type="button" class="cust-row-btn btn-view-bin" title="Quick View">
                                                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                                                </button>
                                                <button type="button" class="cust-row-btn btn-edit-bin" title="Edit BIN">
                                                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg>
                                                </button>
                                                <button type="button" class="cust-row-btn btn-delete btn-delete-bin" title="Delete">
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
                    <span class="cust-page-info" id="binPaginationInfo">Showing 1 to <?= count($bins) ?> of <?= $totalBins ?> bins</span>
                    <div class="cust-page-controls" id="binPaginationControls"></div>
                </div>
            </div>

        </div> <!-- End .cust-page-container -->
    </main>

    <!-- ========================================================================
         7. Slide-over Drawer Modal (Add / Edit BIN)
         ======================================================================== -->
    <div class="cust-drawer-overlay" id="binDrawerOverlay">
        <div class="cust-drawer">
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <rect x="2" y="7" width="20" height="14" rx="2"></rect>
                        <path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"></path>
                    </svg>
                    <span class="cust-drawer-title" id="drawerTitle">New BIN Asset</span>
                </div>
                <button type="button" class="cust-drawer-close" id="closeDrawerBtn" aria-label="Close Drawer">&times;</button>
            </div>

            <form id="binForm" class="cust-drawer-body cust-form-simple-body">
                <!-- 1. Identification & Type -->
                <div class="cust-form-block">
                    <div class="cust-form-block-header">Container Identification &amp; Type</div>
                    <div class="cust-form-row">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="binType">BIN / Container Type <span class="req">*</span></label>
                            <select class="cust-form-select" id="binType" name="bin_type">
                                <option value="Own BIN">Own BIN (Company Reusable Tray)</option>
                                <option value="Customer BIN">Customer BIN (Dedicated Tray)</option>
                                <option value="ESD Tray">ESD Magazine Tray / Reel Bin</option>
                            </select>
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="binStoreType">Store Allocation <span class="req">*</span></label>
                            <select class="cust-form-select" id="binStoreType" name="store_type">
                                <option value="FG Store">FG Store (Finished Goods)</option>
                                <option value="RM Store">RM Store (Raw Material)</option>
                                <option value="Both">Both (RM &amp; FG Store)</option>
                            </select>
                        </div>
                    </div>

                    <div class="cust-form-group full-width">
                        <label class="cust-form-label" for="binCode">BIN Code <span class="req">*</span></label>
                        <input type="text" class="cust-form-input" id="binCode" name="bin_code" value="<?= htmlspecialchars($nextCode) ?>" placeholder="e.g. BIN-OWN-001" required>
                    </div>

                    <div class="cust-form-group full-width">
                        <label class="cust-form-label" for="binName">Container Name / Description <span class="req">*</span></label>
                        <input type="text" class="cust-form-input" id="binName" name="bin_name" placeholder="e.g. Blue ESD Conductive Partitioned Bin #01" required>
                    </div>

                    <div class="cust-form-row">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="binCustomerCode">Customer Ownership</label>
                            <select class="cust-form-select" id="binCustomerCode" name="customer_code">
                                <option value="ALL">Company Owned / General</option>
                                <?php foreach ($customerList as $cust): ?>
                                    <option value="<?= htmlspecialchars($cust['customer_code']) ?>"><?= htmlspecialchars($cust['customer_name']) ?> (<?= htmlspecialchars($cust['customer_code']) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="binCapacity">Capacity (Max PCB Units) <span class="req">*</span></label>
                            <input type="number" class="cust-form-input" id="binCapacity" name="capacity_pcs" value="50" min="1" max="1000" required>
                        </div>
                    </div>
                </div>

                <!-- 2. Additional Details -->
                <div class="cust-form-block">
                    <div class="cust-form-block-header">Additional Details</div>
                    <input type="hidden" id="binCurrentStatus" name="current_status" value="Available">
                    <input type="hidden" id="binCurrentLocation" name="current_location" value="FG Store">

                    <div class="cust-form-row">
                        <div class="cust-form-group" id="binStatusGroup" style="display: none;">
                            <label class="cust-form-label" for="binStatus">Status</label>
                            <select class="cust-form-select" id="binStatus" name="status">
                                <option value="active">Active</option>
                                <option value="inactive">Inactive / Scrapped</option>
                            </select>
                        </div>
                    </div>

                    <div class="cust-form-group full-width">
                        <label class="cust-form-label" for="binRemarks">Remarks / Specifications</label>
                        <textarea class="cust-form-textarea" id="binRemarks" name="remarks" placeholder="ESD surface resistance, divider dimensions, special customer handling..."></textarea>
                    </div>
                </div>
            </form>

            <div class="cust-drawer-footer">
                <button type="button" class="cust-btn cust-btn-secondary" id="cancelDrawerBtn">Cancel</button>
                <button type="submit" form="binForm" class="cust-btn cust-btn-primary">Save BIN Asset</button>
            </div>
        </div>
    </div>

    <!-- ========================================================================
         8. Slide-over Drawer (View BIN Details - Unified Layout)
         ======================================================================== -->
    <div class="cust-drawer-overlay" id="binViewDrawerOverlay">
        <div class="cust-drawer">
            <!-- Drawer Header -->
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <rect x="2" y="7" width="20" height="14" rx="2"></rect>
                        <path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"></path>
                    </svg>
                    <span class="cust-drawer-title" id="viewDrawerTitle">BIN Asset Details</span>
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
                            <span class="cust-view-lbl">BIN Code</span>
                            <span class="cust-view-txt" id="prevCode" style="font-family: monospace; font-weight: 700;">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Operational State</span>
                            <span class="cust-view-txt" id="prevOperationalState">-</span>
                        </div>
                        <div class="cust-view-cell full-span">
                            <span class="cust-view-lbl">BIN Description</span>
                            <span class="cust-view-txt" id="prevName" style="font-weight: 600;">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Container Type</span>
                            <span class="cust-view-txt" id="prevType">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Store Allocation</span>
                            <span class="cust-view-txt" id="prevStoreType" style="font-weight: 600;">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Pack Capacity</span>
                            <span class="cust-view-txt" id="prevCapacity" style="font-family: monospace; font-weight: 600;">-</span>
                        </div>
                    </div>
                </div>

                <!-- 2. Placement & Ownership -->
                <div class="cust-view-block">
                    <div class="cust-view-block-header">Placement &amp; Ownership</div>
                    <div class="cust-view-grid">
                        <div class="cust-view-cell full-span">
                            <span class="cust-view-lbl">Current Location &amp; Load</span>
                            <span class="cust-view-txt" id="prevLocation">-</span>
                        </div>
                        <div class="cust-view-cell full-span">
                            <span class="cust-view-lbl">Customer Ownership</span>
                            <span class="cust-view-txt" id="prevOwnership">-</span>
                        </div>
                    </div>
                </div>

                <!-- 3. QR / Barcode Tracking -->
                <div class="cust-view-block">
                    <div class="cust-view-block-header">QR / Barcode Tracking &amp; Scanner Integration</div>
                    <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 4px; padding: 10px; font-size: 11px; display: flex; align-items: center; justify-content: space-between;">
                        <div>
                            <div style="font-size: 9.5px; color: #64748b;">Physical Scannable Value:</div>
                            <div style="font-family: monospace; font-weight: 700; font-size: 12px; color: #0f172a;" id="prevQrVal">-</div>
                        </div>
                        <span class="cust-badge" style="background: #0f172a; color: #fff; font-size: 10px; padding: 2px 7px;">Zebra ZD421 Ready</span>
                    </div>
                </div>

                <!-- 4. Technical Specifications -->
                <div class="cust-view-block">
                    <div class="cust-view-block-header">Technical Specifications &amp; Notes</div>
                    <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 4px; padding: 8px 10px; font-size: 11px; color: #475569;" id="prevRemarks">
                        Standard PCB plant bin.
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
                    <span>Edit BIN Asset</span>
                </button>
            </div>
        </div>
    </div>

    <!-- ========================================================================
         9. Slide-over Drawer (Import Bins Modal)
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
                    <span class="cust-drawer-title">Import BIN Master CSV</span>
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
                        <input type="file" id="binImportFileInput" accept=".csv, text/csv" style="display: none;">
                    </div>
                    <div id="importStatusBox" style="display: none; margin-top: 12px; padding: 10px 12px; border-radius: 4px; font-size: 11.5px; line-height: 1.4;"></div>
                </div>

                <div class="cust-form-block">
                    <div class="cust-form-block-header">Template &amp; Instructions</div>
                    <div style="font-size: 11px; color: #475569; line-height: 1.4;">
                        Download sample CSV template with columns (BIN Code, BIN Name, BIN Type, Customer Code, Capacity Pcs, Current Status, Current Location).
                    </div>
                    <div style="margin-top: 8px;">
                        <a href="viros_api/viros_bins.php?action=sample_csv" class="cust-btn cust-btn-secondary" id="downloadSampleCsvBtn" download="bin_master_sample.csv">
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
