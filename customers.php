<?php
$page_title = "Customers";
$extra_css = ['viros_css/viros_customers.css'];
$extra_js  = ['viros_js/viros_customers.js'];

// Include database connection
require_once 'viros_config/viros_db.php';

// 1. Fetch real KPI statistics from MSSQL database
$statSql = "
    SELECT 
        COUNT(*) AS total_count,
        SUM(CASE WHEN account_status = 'active' THEN 1 ELSE 0 END) AS active_count,
        SUM(CASE WHEN MONTH(created_at) = MONTH(GETDATE()) AND YEAR(created_at) = YEAR(GETDATE()) THEN 1 ELSE 0 END) AS new_this_month
    FROM [dbo].[ve_customers]
";
$statStmt = sqlsrv_query($conn, $statSql);
$stats = ($statStmt && $r = sqlsrv_fetch_array($statStmt, SQLSRV_FETCH_ASSOC)) ? $r : [
    'total_count' => 0,
    'active_count' => 0,
    'new_this_month' => 0
];

$totalCustomers = (int)($stats['total_count'] ?? 0);
$activeCustomers = (int)($stats['active_count'] ?? 0);
$newThisMonth = (int)($stats['new_this_month'] ?? 0);
$activePct = $totalCustomers > 0 ? round(($activeCustomers / $totalCustomers) * 100) : 0;

// 2. Fetch all real customers from MSSQL database
$customersSql = "
    SELECT 
        id, customer_code, customer_name, ISNULL(party_type, 'Customer') AS party_type, customer_group, account_status,
        billing_currency, contact_person, designation, phone, email,
        gstin, pan, tax_category, place_of_supply, address_line1, city, state,
        pincode, country, remarks, inventory_locked,
        CONVERT(VARCHAR(10), created_at, 120) AS created_date
    FROM [dbo].[ve_customers]
    ORDER BY id DESC
";
$custStmt = sqlsrv_query($conn, $customersSql);
$customers = [];
if ($custStmt) {
    while ($row = sqlsrv_fetch_array($custStmt, SQLSRV_FETCH_ASSOC)) {
        $customers[] = $row;
    }
}

// 3. Next sequential customer code
$year = date('Y');
$nextCodeSql = "SELECT TOP 1 customer_code FROM [dbo].[ve_customers] WHERE customer_code LIKE ? ORDER BY customer_code DESC";
$nextCodeStmt = sqlsrv_query($conn, $nextCodeSql, ["CUST{$year}%"]);
$nextNum = 1;
if ($nextCodeStmt && $ncRow = sqlsrv_fetch_array($nextCodeStmt, SQLSRV_FETCH_ASSOC)) {
    $numPart = substr($ncRow['customer_code'], 8);
    if (is_numeric($numPart)) {
        $nextNum = intval($numPart) + 1;
    }
}
$nextCustomerCode = sprintf("CUST%s%03d", $year, $nextNum);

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
                    <span class="cust-breadcrumb-current">Customer / Supplier</span>
                    <span class="cust-badge-count" id="headerCountBadge"><?= number_format($totalCustomers) ?> Records</span>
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

                    <button type="button" class="cust-btn cust-btn-secondary" id="exportBtn" title="Export customer records">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                            <polyline points="7 10 12 15 17 10"></polyline>
                            <line x1="12" y1="15" x2="12" y2="3"></line>
                        </svg>
                        <span>Export</span>
                    </button>

                    <button type="button" class="cust-btn cust-btn-secondary" id="openImportBtn" title="Import customer records">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                            <polyline points="17 8 12 3 7 8"></polyline>
                            <line x1="12" y1="3" x2="12" y2="15"></line>
                        </svg>
                        <span>Import</span>
                    </button>

                    <button type="button" class="cust-btn cust-btn-primary" id="openAddCustomerBtn">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                            <line x1="12" y1="5" x2="12" y2="19"></line>
                            <line x1="5" y1="12" x2="19" y2="12"></line>
                        </svg>
                        <span>Add Customer / Supplier</span>
                    </button>
                </div>
            </div>

            <!-- 2. KPI Summary Ribbon (Live Database Metrics) -->
            <div class="cust-stats-grid">
                <!-- Total Customers -->
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Total Parties</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value" id="kpiTotal"><?= number_format($totalCustomers) ?></span>
                            <span class="cust-stat-badge badge-neutral">Accounts</span>
                        </div>
                    </div>
                    <div class="cust-stat-icon-wrap">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                            <circle cx="9" cy="7" r="4"></circle>
                            <path d="M23 21v-2a4 4 0 0 0-3-3.87"></path>
                            <path d="M16 3.13a4 4 0 0 1 0 7.75"></path>
                        </svg>
                    </div>
                </div>

                <!-- Active Accounts -->
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Active Accounts</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value" id="kpiActive"><?= number_format($activeCustomers) ?></span>
                            <span class="cust-stat-badge badge-up" id="kpiActivePct"><?= $activePct ?>% Active</span>
                        </div>
                    </div>
                    <div class="cust-stat-icon-wrap">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path>
                            <polyline points="22 4 12 14.01 9 11.01"></polyline>
                        </svg>
                    </div>
                </div>

                <!-- New This Month -->
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">New This Month</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value">+<?= number_format($newThisMonth) ?></span>
                            <span class="cust-stat-badge badge-up"><?= date('M Y') ?></span>
                        </div>
                    </div>
                    <div class="cust-stat-icon-wrap">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="23 6 13.5 15.5 8.5 10.5 1 18"></polyline>
                            <polyline points="17 6 23 6 23 12"></polyline>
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
                        <input type="text" class="cust-search-input" id="customerSearchInput" placeholder="Search code, party name, GSTIN, phone...">
                    </div>

                    <select class="cust-filter-select" id="partyTypeFilter" aria-label="Filter by Party Type">
                        <option value="">All Parties (Cust &amp; Supp)</option>
                        <option value="customer">Customer</option>
                        <option value="supplier">Supplier</option>
                        <option value="both">Both</option>
                    </select>

                    <select class="cust-filter-select" id="groupFilter" aria-label="Filter by Group">
                        <option value="">All Groups</option>
                        <option value="commercial">Commercial</option>
                        <option value="enterprise">Enterprise</option>
                        <option value="oem">OEM</option>
                        <option value="wholesale">Wholesale</option>
                        <option value="retail">Retail</option>
                        <option value="export">Export</option>
                        <option value="government">Government</option>
                    </select>

                    <select class="cust-filter-select" id="statusFilter" aria-label="Filter by Status">
                        <option value="">All Statuses</option>
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                        <option value="on-hold">On Hold</option>
                    </select>
                </div>

                <div class="cust-filter-right">
                    <select class="cust-filter-select no-search" id="pageSizeSelect" aria-label="Entries to show">
                        <option value="10" selected>Show 10</option>
                        <option value="25">Show 25</option>
                        <option value="50">Show 50</option>
                        <option value="100">Show 100</option>
                        <option value="500">Show 500</option>
                        <option value="1000">Show 1000</option>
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

            <!-- 4. Filter-based Bulk Actions Toolbar -->
            <div class="cust-bulk-bar" id="bulkActionBar">
                <div class="cust-bulk-content">
                    <span class="cust-bulk-count-badge" id="selectedCount">0</span>
                    <span id="bulkFilterMsg">party(ies) selected</span>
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

            <!-- 5. Customers Table Container (Live Database Data) -->
            <div class="cust-table-card">
                <div class="cust-table-wrap">
                    <table class="cust-table" id="customersTable">
                        <thead>
                            <tr>
                                <th style="width: 36px; text-align: center;">
                                    <input type="checkbox" class="cust-checkbox" id="selectAllCustomers" aria-label="Select all rows">
                                </th>
                                <th style="width: 38px; text-align: center;">#</th>
                                <th class="sortable">Code</th>
                                <th class="sortable">Company / Party Name</th>
                                <th>Party Type</th>
                                <th>Contact Person</th>
                                <th>Phone &amp; Email</th>
                                <th>Territory</th>
                                <th>GSTIN</th>
                                <th>Status</th>
                                <th style="text-align: right; width: 80px;">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="customersTableBody">
                            <?php if (empty($customers)): ?>
                                <tr id="emptyCustomerRow">
                                    <td colspan="11" style="text-align: center; padding: 32px 14px; color: #64748b; font-size: 11.5px;">
                                        No customer/supplier records found in the database. Click <strong>"Add Customer / Supplier"</strong> to create one.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($customers as $index => $c): 
                                    $status = strtolower($c['account_status'] ?? 'active');
                                    $partyType = $c['party_type'] ?? 'Customer';
                                    $partyLow = strtolower($partyType);
                                    $badgeClass = ($status === 'active') ? 'badge-active' : (($status === 'on-hold') ? 'badge-on-hold' : 'badge-inactive');
                                    $statusText = ($status === 'active') ? 'Active' : (($status === 'on-hold') ? 'On Hold' : 'Inactive');
                                    $group = htmlspecialchars($c['customer_group'] ?? 'Commercial');
                                    $territory = trim(($c['city'] ?? '') . (!empty($c['city']) && !empty($c['state']) ? ', ' : '') . ($c['state'] ?? ''));
                                    if (empty($territory)) $territory = '-';
                                    $cJson = htmlspecialchars(json_encode($c), ENT_QUOTES, 'UTF-8');
                                ?>
                                    <tr data-status="<?= htmlspecialchars($status) ?>" data-party-type="<?= htmlspecialchars($partyLow) ?>" data-group="<?= strtolower($group) ?>" data-customer='<?= $cJson ?>'>
                                        <td style="text-align: center;">
                                            <input type="checkbox" class="cust-checkbox cust-row-checkbox" value="<?= htmlspecialchars($c['customer_code']) ?>">
                                        </td>
                                        <td class="cust-row-num" style="text-align: center; color: #64748b; font-size: 11px; font-weight: 500;"><?= $index + 1 ?></td>
                                        <td><span class="cust-code-text"><?= htmlspecialchars($c['customer_code']) ?></span></td>
                                        <td>
                                            <a href="#view" class="cust-company-name"><?= htmlspecialchars($c['customer_name']) ?></a>
                                            <div style="display: flex; align-items: center; gap: 6px; margin-top: 3px;">
                                                <span class="cust-group-text" style="margin: 0;"><?= $group ?></span>
                                                <?php if (!empty($c['inventory_locked'])): ?>
                                                    <span class="cust-badge" style="background: #f1f5f9; color: #0f172a; border: 1px solid #cbd5e1; font-size: 9.5px; padding: 1px 5px;" title="Customer Inventory is Locked (Dedicated)">🔒 Locked</span>
                                                <?php else: ?>
                                                    <span class="cust-badge" style="background: #fffbeb; color: #92400e; border: 1px solid #fde68a; font-size: 9.5px; padding: 1px 5px;" title="Inventory may be shared with approval">🔓 Shared</span>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td>
                                            <?php
                                            $ptStyle = $partyType === 'Supplier' ? 'background: #fff7ed; color: #c2410c; border: 1px solid #fed7aa;' : ($partyType === 'Both' ? 'background: #f5f3ff; color: #6d28d9; border: 1px solid #ddd6fe;' : 'background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe;');
                                            ?>
                                            <span class="cust-badge" style="<?= $ptStyle ?> font-size: 10px; padding: 2px 7px;"><?= htmlspecialchars($partyType) ?></span>
                                        </td>
                                        <td>
                                            <span class="cust-contact-person" style="font-weight: 500;"><?= htmlspecialchars($c['contact_person'] ?: '-') ?></span>
                                            <?php if (!empty($c['designation'])): ?>
                                                <div style="font-size: 11px; color: #64748b;"><?= htmlspecialchars($c['designation']) ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div class="cust-phone" style="font-family: monospace; font-size: 11.5px;"><?= htmlspecialchars($c['phone'] ?: '-') ?></div>
                                            <div class="cust-email" style="font-size: 11px; color: #64748b;"><?= htmlspecialchars($c['email'] ?: '-') ?></div>
                                        </td>
                                        <td><span class="cust-territory"><?= htmlspecialchars($territory) ?></span></td>
                                        <td><span class="cust-gstin" style="font-family: monospace; font-size: 11px;"><?= htmlspecialchars($c['gstin'] ?: '-') ?></span></td>
                                        <td>
                                            <span class="cust-badge <?= $badgeClass ?>">
                                                <span class="cust-badge-dot"></span> <?= $statusText ?>
                                            </span>
                                        </td>
                                        <td style="text-align: right;">
                                            <div class="cust-actions-cell" style="justify-content: flex-end;">
                                                <button type="button" class="cust-row-btn btn-view-customer" title="Quick View">
                                                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                                                </button>
                                                <button type="button" class="cust-row-btn btn-edit-customer" title="Edit Customer">
                                                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg>
                                                </button>
                                                <button type="button" class="cust-row-btn btn-delete btn-delete-customer" title="Delete">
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
                    <span class="cust-page-info" id="custPaginationInfo">Showing 1 to <?= count($customers) ?> of <?= $totalCustomers ?> entries</span>
                    <div class="cust-page-controls" id="custPaginationControls">
                        <!-- Dynamic pagination buttons rendered by viros_customers.js -->
                    </div>
                </div>
            </div>

        </div> <!-- End .cust-page-container -->
    </main>

    <!-- ========================================================================
         7. Slide-over Drawer Modal (Add / Edit Customer - Single Unified Form)
         ======================================================================== -->
    <div class="cust-drawer-overlay" id="customerDrawerOverlay">
        <div class="cust-drawer">
            <!-- Drawer Header -->
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                        <circle cx="9" cy="7" r="4"></circle>
                        <path d="M23 21v-2a4 4 0 0 0-3-3.87"></path>
                        <path d="M16 3.13a4 4 0 0 1 0 7.75"></path>
                    </svg>
                    <span class="cust-drawer-title" id="drawerTitle">New Customer / Supplier</span>
                </div>
                <button type="button" class="cust-drawer-close" id="closeDrawerBtn" aria-label="Close Drawer">&times;</button>
            </div>

            <!-- Drawer Form Body (Single Unified Simple Form) -->
            <form id="customerForm" class="cust-drawer-body cust-form-simple-body">
                <!-- 1. General Info -->
                <div class="cust-form-block">
                    <div class="cust-form-block-header">General Information</div>
                    <div class="cust-form-row">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="custPartyType">Party Type <span class="req">*</span></label>
                            <select class="cust-form-select" id="custPartyType" name="custPartyType">
                                <option value="Customer">Customer</option>
                                <option value="Supplier">Supplier</option>
                                <option value="Both">Both (Customer &amp; Supplier)</option>
                            </select>
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="custCode">Party Code</label>
                            <input type="text" class="cust-form-input" id="custCode" name="custCode" value="<?= htmlspecialchars($nextCustomerCode) ?>" placeholder="e.g. CUST2026001 or SUPP2026001">
                        </div>
                    </div>

                    <div class="cust-form-row">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="custName">Company / Party Name <span class="req">*</span></label>
                            <input type="text" class="cust-form-input" id="custName" name="custName" placeholder="Enter full enterprise, customer, or supplier name" required>
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="custCurrency">Billing Currency</label>
                            <select class="cust-form-select" id="custCurrency" name="custCurrency">
                                <option value="INR">INR (₹) - Indian Rupee</option>
                                <option value="USD">USD ($) - US Dollar</option>
                                <option value="EUR">EUR (€) - Euro</option>
                            </select>
                        </div>
                    </div>

                    <div class="cust-form-row">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="custGroup">Party Group</label>
                            <select class="cust-form-select" id="custGroup" name="custGroup">
                                <option value="Commercial">Commercial</option>
                                <option value="Enterprise">Enterprise</option>
                                <option value="OEM">OEM</option>
                                <option value="Wholesale">Wholesale</option>
                                <option value="Retail">Retail</option>
                                <option value="Export">Export</option>
                                <option value="Government">Government</option>
                            </select>
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="custInventoryLock">Inventory Locking (Job Work)</label>
                            <select class="cust-form-select" id="custInventoryLock" name="custInventoryLock">
                                <option value="1" selected>Locked (Customer Dedicated Stock)</option>
                                <option value="0">Shared (Interchangeable with Approval)</option>
                            </select>
                        </div>
                    </div>

                    <!-- Account Status: Only visible in Edit Form (Hidden by default in Add Form) -->
                    <div class="cust-form-group full-width" id="custStatusFormGroup" style="display: none; margin-top: 6px;">
                        <label class="cust-form-label" for="custStatus">Account Status</label>
                        <select class="cust-form-select" id="custStatus" name="custStatus">
                            <option value="active">Active</option>
                            <option value="on-hold">On Hold</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    </div>
                </div>

                <!-- 2. Contact Details -->
                <div class="cust-form-block">
                    <div class="cust-form-block-header">Contact Information</div>
                    <div class="cust-form-row">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="custContactPerson">Primary Contact Person</label>
                            <input type="text" class="cust-form-input" id="custContactPerson" name="custContactPerson" placeholder="Full name">
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="custDesignation">Designation</label>
                            <input type="text" class="cust-form-input" id="custDesignation" name="custDesignation" placeholder="e.g. Procurement Head">
                        </div>
                    </div>

                    <div class="cust-form-row">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="custPhone">Mobile / Phone</label>
                            <input type="tel" class="cust-form-input" id="custPhone" name="custPhone" placeholder="+91 98000 00000">
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="custEmail">Email Address</label>
                            <input type="email" class="cust-form-input" id="custEmail" name="custEmail" placeholder="contact@company.com">
                        </div>
                    </div>
                </div>

                <!-- 3. Tax & GST Details -->
                <div class="cust-form-block">
                    <div class="cust-form-block-header">Tax &amp; GST Details</div>
                    <div class="cust-form-row">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="custGstin">GSTIN / Tax ID</label>
                            <input type="text" class="cust-form-input" id="custGstin" name="custGstin" placeholder="15-digit GSTIN" maxlength="15">
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="custPan">PAN Number</label>
                            <input type="text" class="cust-form-input" id="custPan" name="custPan" placeholder="10-digit PAN" maxlength="10">
                        </div>
                    </div>

                    <div class="cust-form-row">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="custTaxCategory">Tax Category</label>
                            <select class="cust-form-select" id="custTaxCategory" name="custTaxCategory">
                                <option value="regular">Regular / Registered Business</option>
                                <option value="composition">Composition Scheme</option>
                                <option value="unregistered">Unregistered Consumer</option>
                                <option value="sez">SEZ Unit with Duty</option>
                                <option value="deemed_export">Deemed Export</option>
                            </select>
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="custPos">Place of Supply (State)</label>
                            <input type="text" class="cust-form-input" id="custPos" name="custPos" placeholder="e.g. 27-Maharashtra">
                        </div>
                    </div>
                </div>

                <!-- 4. Address Details -->
                <div class="cust-form-block">
                    <div class="cust-form-block-header">Address Details</div>
                    <div class="cust-form-group full-width">
                        <label class="cust-form-label" for="custAddressLine1">Address Line 1</label>
                        <input type="text" class="cust-form-input" id="custAddressLine1" name="custAddressLine1" placeholder="Street, Building, MIDC Industrial Area">
                    </div>

                    <div class="cust-form-row">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="custCity">City / District</label>
                            <input type="text" class="cust-form-input" id="custCity" name="custCity" placeholder="City">
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="custState">State</label>
                            <input type="text" class="cust-form-input" id="custState" name="custState" placeholder="State">
                        </div>
                    </div>

                    <div class="cust-form-row">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="custPincode">Postal / PIN Code</label>
                            <input type="text" class="cust-form-input" id="custPincode" name="custPincode" placeholder="PIN Code">
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="custCountry">Country</label>
                            <input type="text" class="cust-form-input" id="custCountry" name="custCountry" value="India">
                        </div>
                    </div>
                </div>

                <!-- 5. Internal Notes -->
                <div class="cust-form-block">
                    <div class="cust-form-block-header">Internal Notes &amp; Instructions</div>
                    <div class="cust-form-group full-width">
                        <textarea class="cust-form-textarea" id="custRemarks" name="custRemarks" placeholder="Internal instructions, special PCB requirements, job work instructions..."></textarea>
                    </div>
                </div>
            </form>

            <!-- Drawer Footer Actions -->
            <div class="cust-drawer-footer">
                <button type="button" class="cust-btn cust-btn-secondary" id="cancelDrawerBtn">Cancel</button>
                <button type="submit" form="customerForm" class="cust-btn cust-btn-primary">Save Party</button>
            </div>
        </div>
    </div>

    <!-- ========================================================================
         8. Slide-over Drawer (View Customer Details - Single Unified Layout)
         ======================================================================== -->
    <div class="cust-drawer-overlay" id="customerViewDrawerOverlay">
        <div class="cust-drawer">
            <!-- Drawer Header -->
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                        <circle cx="12" cy="7" r="4"></circle>
                    </svg>
                    <span class="cust-drawer-title" id="viewDrawerTitle">Party Details</span>
                </div>
                <button type="button" class="cust-drawer-close" id="closeViewDrawerBtn" aria-label="Close Drawer">&times;</button>
            </div>

            <!-- Drawer Body (All Details in Single Clean View) -->
            <div class="cust-drawer-body cust-view-simple-body">
                <!-- 1. General Info -->
                <div class="cust-view-block">
                    <div class="cust-view-block-header">General Information</div>
                    <div class="cust-view-grid">
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Party Code</span>
                            <span class="cust-view-txt" id="prevCode">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Account Status</span>
                            <span class="cust-view-txt" id="prevStatus">-</span>
                        </div>
                        <div class="cust-view-cell full-span">
                            <span class="cust-view-lbl">Company / Party Name</span>
                            <span class="cust-view-txt" id="prevName" style="font-weight: 600;">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Party Type</span>
                            <span class="cust-view-txt" id="prevPartyType" style="font-weight: 600;">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Group</span>
                            <span class="cust-view-txt" id="prevGroup">-</span>
                        </div>
                        <div class="cust-view-cell full-span">
                            <span class="cust-view-lbl">Territory</span>
                            <span class="cust-view-txt" id="prevTerritory">-</span>
                        </div>
                    </div>
                </div>

                <!-- 2. Contact Details -->
                <div class="cust-view-block">
                    <div class="cust-view-block-header">Contact Information</div>
                    <div class="cust-view-grid">
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Primary Contact</span>
                            <span class="cust-view-txt" id="prevContact">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Mobile Phone</span>
                            <span class="cust-view-txt" id="prevPhone">-</span>
                        </div>
                        <div class="cust-view-cell full-span">
                            <span class="cust-view-lbl">Email Address</span>
                            <span class="cust-view-txt" id="prevEmail">-</span>
                        </div>
                    </div>
                </div>

                <!-- 3. Tax & Billing Terms -->
                <div class="cust-view-block">
                    <div class="cust-view-block-header">Tax &amp; Billing Terms</div>
                    <div class="cust-view-grid">
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">GSTIN / Tax ID</span>
                            <span class="cust-view-txt" id="prevGstin" style="font-family: monospace;">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Place of Supply</span>
                            <span class="cust-view-txt" id="prevPos">Domestic (Registered)</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Billing Currency</span>
                            <span class="cust-view-txt" id="prevCurrency">INR (₹)</span>
                        </div>
                    </div>
                </div>

                <!-- 4. Inventory Lock & PCB Job Work Policy -->
                <div class="cust-view-block">
                    <div class="cust-view-block-header">PCB Job Work Policy &amp; 360° Hub</div>
                    <div class="cust-view-grid" style="grid-template-columns: repeat(2, 1fr); margin-bottom: 8px;">
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Inventory Locking</span>
                            <span class="cust-view-txt" id="prevInventoryLock">🔒 Locked (Customer Dedicated)</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Cross-Customer Issue</span>
                            <span class="cust-view-txt" style="color: #dc2626; font-weight: 500;">Blocked Without QC Approval</span>
                        </div>
                    </div>

                    <!-- Customer 360 Hub Quick Links -->
                    <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 6px; margin-top: 8px;">
                        <a href="parts.php" class="cust-btn cust-btn-secondary" style="justify-content: center; font-size: 10px; padding: 4px;" title="View Customer Parts">
                            <span>Part Master</span>
                        </a>
                        <a href="#bom" class="cust-btn cust-btn-secondary" style="justify-content: center; font-size: 10px; padding: 4px;" title="View Customer BOMs">
                            <span>BOM &amp; ECN</span>
                        </a>
                        <a href="#stock-ledger" class="cust-btn cust-btn-secondary" style="justify-content: center; font-size: 10px; padding: 4px;" title="View Locked Inventory">
                            <span>RM Stock</span>
                        </a>
                    </div>
                </div>

                <!-- 5. Account Summary -->
                <div class="cust-view-block">
                    <div class="cust-view-block-header">Account Summary</div>
                    <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 4px; padding: 8px 10px; font-size: 11px; color: #475569;" id="prevSummary">
                        Customer account is verified with active GST registration and standard payment terms.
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
                    <span>Edit Party</span>
                </button>
            </div>
        </div>
    </div>

    <!-- ========================================================================
         9. Slide-over Drawer (Import Customers Modal)
         ======================================================================== -->
    <div class="cust-drawer-overlay" id="importDrawerOverlay">
        <div class="cust-drawer">
            <!-- Drawer Header -->
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                        <polyline points="17 8 12 3 7 8"></polyline>
                        <line x1="12" y1="3" x2="12" y2="15"></line>
                    </svg>
                    <span class="cust-drawer-title">Import Customers / Suppliers</span>
                </div>
                <button type="button" class="cust-drawer-close" id="closeImportDrawerBtn" aria-label="Close Drawer">&times;</button>
            </div>

            <!-- Drawer Body -->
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
                        <input type="file" id="customerImportFileInput" accept=".csv, text/csv" style="display: none;">
                    </div>

                    <div style="margin-top: 10px;">
                        <label style="display: flex; align-items: center; gap: 8px; font-size: 11.5px; color: #334155; cursor: pointer; user-select: none;">
                            <input type="checkbox" id="importUpdateExisting" checked style="accent-color: #0f172a; cursor: pointer;">
                            <span>Update existing record if Party Code already exists</span>
                        </label>
                    </div>

                    <div id="importStatusBox" style="display: none; margin-top: 12px; padding: 10px 12px; border-radius: 4px; font-size: 11.5px; line-height: 1.4;"></div>
                </div>

                <div class="cust-form-block">
                    <div class="cust-form-block-header">Template &amp; Instructions</div>
                    <div style="font-size: 11px; color: #475569; line-height: 1.4;">
                        Download the sample import template to ensure column headers match system expectations (Party Code, Company / Party Name, Party Type [Customer/Supplier/Both], Party Group, GSTIN, Address).
                    </div>
                    <div style="margin-top: 8px;">
                        <a href="viros_api/viros_customers.php?action=sample_csv" class="cust-btn cust-btn-secondary" id="downloadSampleCsvBtn" download="party_import_sample.csv">
                            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                            <span>Download Sample CSV Template</span>
                        </a>
                    </div>
                </div>
            </div>

            <!-- Drawer Footer Actions -->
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
