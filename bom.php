<?php
$page_title = "BOM & ECN";
$extra_css  = ['viros_css/viros_customers.css'];
$extra_js   = ['viros_js/viros_bom.js'];

require_once 'viros_config/viros_db.php';

// 1. Fetch KPI Statistics
$statSql = "
    SELECT 
        COUNT(*) AS total_boms,
        SUM(CASE WHEN qc_status = 'approved' THEN 1 ELSE 0 END) AS approved_boms,
        SUM(CASE WHEN qc_status = 'pending' THEN 1 ELSE 0 END) AS pending_boms,
        (SELECT COUNT(*) FROM [dbo].[ve_bom_items]) AS total_lines
    FROM [dbo].[ve_boms]
";
$statStmt = sqlsrv_query($conn, $statSql);
$stats = ($statStmt && $r = sqlsrv_fetch_array($statStmt, SQLSRV_FETCH_ASSOC)) ? $r : [
    'total_boms' => 0, 'approved_boms' => 0, 'pending_boms' => 0, 'total_lines' => 0
];

$totalBoms    = (int)($stats['total_boms'] ?? 0);
$approvedBoms = (int)($stats['approved_boms'] ?? 0);
$pendingBoms  = (int)($stats['pending_boms'] ?? 0);
$totalLines   = (int)($stats['total_lines'] ?? 0);

// 2. Fetch BOM List
$bomSql = "
    SELECT 
        b.id, b.bom_code, b.part_id, b.part_number, b.customer_code,
        b.ecn_version, b.ecn_reason, b.qc_status, b.approved_by,
        CONVERT(VARCHAR(19), b.approved_at, 120) AS approved_at,
        b.is_locked, b.status, b.remarks,
        CONVERT(VARCHAR(10), b.created_at, 120) AS created_date,
        p.part_name,
        c.customer_name,
        (SELECT COUNT(*) FROM [dbo].[ve_bom_items] bi WHERE bi.bom_id = b.id) AS item_count
    FROM [dbo].[ve_boms] b
    LEFT JOIN [dbo].[ve_parts] p ON b.part_id = p.id
    LEFT JOIN [dbo].[ve_customers] c ON b.customer_code = c.customer_code
    ORDER BY b.id DESC
";
$bomStmt = sqlsrv_query($conn, $bomSql);
$boms = [];
if ($bomStmt) {
    while ($row = sqlsrv_fetch_array($bomStmt, SQLSRV_FETCH_ASSOC)) {
        $boms[] = $row;
    }
}

// 3. Fetch Active Parts for Dropdown
$partsSql = "
    SELECT p.id, p.part_number, p.part_name, p.customer_code, c.customer_name
    FROM [dbo].[ve_parts] p
    LEFT JOIN [dbo].[ve_customers] c ON p.customer_code = c.customer_code
    WHERE p.status = 'active'
    ORDER BY p.part_number ASC
";
$partsStmt = sqlsrv_query($conn, $partsSql);
$partsList = [];
if ($partsStmt) {
    while ($pr = sqlsrv_fetch_array($partsStmt, SQLSRV_FETCH_ASSOC)) {
        $partsList[] = $pr;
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

// 5. Fetch Active Components & Consumables Library
$itemSql = "SELECT consumable_code, consumable_name, category, uom, make_model, mpn FROM [dbo].[ve_consumables] WHERE status = 'active' ORDER BY category ASC, consumable_name ASC";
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
                    <span class="cust-breadcrumb-link">BOM &amp; Orders</span>
                    <span class="cust-breadcrumb-separator">/</span>
                    <span class="cust-breadcrumb-current">Customer BOM &amp; ECN</span>
                    <span class="cust-badge-count" id="headerCountBadge"><?= number_format($totalBoms) ?> BOMs</span>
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

                    <button type="button" class="cust-btn cust-btn-secondary" id="exportBtn" title="Export BOMs to CSV">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                            <polyline points="7 10 12 15 17 10"></polyline>
                            <line x1="12" y1="15" x2="12" y2="3"></line>
                        </svg>
                        <span>Export CSV</span>
                    </button>

                    <button type="button" class="cust-btn cust-btn-secondary" id="openImportBtn" title="Import BOMs from CSV">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                            <polyline points="17 8 12 3 7 8"></polyline>
                            <line x1="12" y1="3" x2="12" y2="15"></line>
                        </svg>
                        <span>Import</span>
                    </button>

                    <a href="bom_form.php" class="cust-btn cust-btn-primary" id="addBomBtn">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                            <line x1="12" y1="5" x2="12" y2="19"></line>
                            <line x1="5" y1="12" x2="19" y2="12"></line>
                        </svg>
                        <span>New BOM</span>
                    </a>
                </div>
            </div>

            <!-- 2. KPI Summary Ribbon -->
            <div class="cust-stats-grid" style="grid-template-columns: repeat(4, 1fr);">
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Total BOMs</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($totalBoms) ?></span>
                            <span class="cust-stat-badge badge-neutral">Revisions</span>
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
                        <span class="cust-stat-label">Pending QC Review</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($pendingBoms) ?></span>
                            <span class="cust-stat-badge badge-neutral">Awaiting Sign-off</span>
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
                        <span class="cust-stat-label">Total BOM Line Items</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($totalLines) ?></span>
                            <span class="cust-stat-badge badge-up">Mapped Items</span>
                        </div>
                    </div>
                    <div class="cust-stat-icon-wrap">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <line x1="8" y1="6" x2="21" y2="6"></line>
                            <line x1="8" y1="12" x2="21" y2="12"></line>
                            <line x1="8" y1="18" x2="21" y2="18"></line>
                            <line x1="3" y1="6" x2="3.01" y2="6"></line>
                            <line x1="3" y1="12" x2="3.01" y2="12"></line>
                            <line x1="3" y1="18" x2="3.01" y2="18"></line>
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
                        <option value="approved">QC Approved</option>
                        <option value="pending">Pending QC</option>
                        <option value="rejected">QC Rejected</option>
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

            <!-- 4. BOM Table -->
            <div class="cust-table-card">
                <div class="cust-table-wrap">
                    <table class="cust-table" id="bomTable">
                        <thead>
                            <tr>
                                <th>BOM Code</th>
                                <th>Part Number &amp; Name</th>
                                <th>Customer</th>
                                <th>ECN Ver</th>
                                <th>Line Items</th>
                                <th>QC Status</th>
                                <th>BOM Status</th>
                                <th>Lock State</th>
                                <th class="col-actions">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="bomTableBody">
                            <?php if (empty($boms)): ?>
                                <tr class="empty-state-row">
                                    <td colspan="9" style="text-align: center; padding: 36px 20px; color: #64748b;">
                                        No BOM records found. Click <strong>"New BOM"</strong> to create a customer Bill of Materials.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($boms as $b):
                                    $qc = strtolower($b['qc_status'] ?? 'pending');
                                    $locked = (int)($b['is_locked'] ?? 0) === 1;
                                    $rowJson = htmlspecialchars(json_encode($b), ENT_QUOTES, 'UTF-8');
                                    $qcBadgeClass = $qc === 'approved' ? 'badge-active' : ($qc === 'rejected' ? 'badge-inactive' : 'badge-on-hold');
                                    $qcLabel = $qc === 'approved' ? 'QC Approved' : ($qc === 'rejected' ? 'QC Rejected' : 'Pending QC');
                                    $bomSt = strtolower($b['status'] ?? 'active');
                                    $bomStClass = $bomSt === 'active' ? 'badge-active' : 'badge-inactive';
                                    $bomStLabel = $bomSt === 'active' ? 'Active' : 'Inactive';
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
                                    <td>
                                        <span class="cust-badge" style="background: #f8fafc; border: 1px solid #cbd5e1; font-family: monospace; font-size: 10.5px; padding: 1px 6px;"><?= htmlspecialchars($b['ecn_version']) ?></span>
                                    </td>
                                    <td>
                                        <strong><?= (int)($b['item_count'] ?? 0) ?></strong> items
                                    </td>
                                    <td>
                                        <span class="cust-badge <?= $qcBadgeClass ?>"><span class="cust-badge-dot"></span> <?= $qcLabel ?></span>
                                    </td>
                                    <td>
                                        <span class="cust-badge <?= $bomStClass ?>"><span class="cust-badge-dot"></span> <?= $bomStLabel ?></span>
                                    </td>
                                    <td>
                                        <?php if ($locked): ?>
                                            <span style="font-size: 11px; font-weight: 600; color: #0f172a;">&#128274; Locked</span>
                                        <?php else: ?>
                                            <span style="font-size: 11px; color: #64748b;">&#128275; Editable</span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="text-align: right;">
                                        <div class="cust-actions-cell" style="justify-content: flex-end;">
                                            <button type="button" class="cust-row-btn btn-view" title="Quick View &amp; QC">
                                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                                    <circle cx="12" cy="12" r="3"></circle>
                                                </svg>
                                            </button>
                                            <?php if (!$locked): ?>
                                            <button type="button" class="cust-row-btn btn-edit" title="Edit BOM">
                                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path>
                                                    <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path>
                                                </svg>
                                            </button>
                                            <button type="button" class="cust-row-btn btn-delete" title="Delete BOM">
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
                        Showing <strong><?= count($boms) ?></strong> of <strong><?= count($boms) ?></strong> BOMs
                    </span>
                    <div class="cust-page-controls" id="paginationControls"></div>
                </div>
            </div>

        </div>
    </main>

    <!-- ====================================================================== -->
    <!-- Slide-Over Drawer: Add / Edit BOM                                      -->
    <!-- ====================================================================== -->
    <div class="cust-drawer-overlay" id="bomDrawerOverlay">
        <div class="cust-drawer" style="max-width: 860px; width: 95%;">
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                        <polyline points="14 2 14 8 20 8"></polyline>
                    </svg>
                    <span class="cust-drawer-title" id="drawerTitle">New Customer BOM</span>
                </div>
                <button type="button" class="cust-drawer-close" id="closeDrawerBtn">&times;</button>
            </div>

            <form id="bomForm" class="cust-drawer-body cust-form-simple-body" style="padding-bottom: 30px;">
                <input type="hidden" id="bomId" name="bomId" value="">

                <!-- Block 1: BOM Header -->
                <div class="cust-form-block">
                    <div class="cust-form-block-header">BOM &amp; ECN Header Details</div>
                    <div class="cust-form-row">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="bomCode">BOM Code</label>
                            <input type="text" class="cust-form-input" id="bomCode" name="bomCode" placeholder="Auto-generated (e.g. BOM-001)" readonly style="background: #f8fafc; cursor: not-allowed;">
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="bomEcnVersion">ECN Revision <span class="req">*</span></label>
                            <input type="text" class="cust-form-input" id="bomEcnVersion" name="bomEcnVersion" value="R0" required>
                        </div>
                    </div>

                    <div class="cust-form-row">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="bomPartId">Part Number <span class="req">*</span></label>
                            <select class="cust-form-select" id="bomPartId" name="bomPartId" required>
                                <option value="">-- Select Part Number --</option>
                                <?php foreach ($partsList as $p): ?>
                                    <option value="<?= (int)$p['id'] ?>"><?= htmlspecialchars($p['part_number']) ?> — <?= htmlspecialchars($p['part_name']) ?> (<?= htmlspecialchars($p['customer_name'] ?? $p['customer_code']) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="bomStatus">Status</label>
                            <select class="cust-form-select" id="bomStatus" name="bomStatus">
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </select>
                        </div>
                    </div>

                    <div class="cust-form-group full-width">
                        <label class="cust-form-label" for="bomEcnReason">ECN Change Reason / Reference</label>
                        <input type="text" class="cust-form-input" id="bomEcnReason" name="bomEcnReason" placeholder="e.g. Initial Release R0 or C14 capacitor value updated per customer mail">
                    </div>
                </div>

                <!-- Block 2: BOM Line Items -->
                <div class="cust-form-block">
                    <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 8px; flex-wrap: wrap; gap: 6px;">
                        <div class="cust-form-block-header" style="margin-bottom: 0;">Bill of Materials Line Items</div>
                        <div style="display: flex; align-items: center; gap: 6px;">
                            <button type="button" class="cust-btn cust-btn-primary" id="addBomRowBtn" style="font-size: 10.5px; padding: 2px 10px; height: 24px;">
                                + Add Item Row
                            </button>
                        </div>
                    </div>

                    <div style="border: 1px solid #e2e8f0; border-radius: 4px; overflow-x: auto;">
                        <table class="cust-table" style="font-size: 10.5px;">
                            <thead>
                                <tr style="background: #f8fafc;">
                                    <th style="width: 34px;">#</th>
                                    <th style="min-width: 190px;">Component / Consumable</th>
                                    <th style="width: 120px;">MPN / Spec</th>
                                    <th style="width: 130px;">Designators</th>
                                    <th style="width: 72px;">Qty/PCB</th>
                                    <th style="width: 58px;">UOM</th>
                                    <th style="width: 82px;">Mount Side</th>
                                    <th style="min-width: 165px;">Alternate 1</th>
                                    <th style="min-width: 165px;">Alternate 2</th>
                                    <th style="min-width: 165px;">Alternate 3</th>
                                    <th style="min-width: 165px;">Alternate 4</th>
                                    <th style="min-width: 165px;">Alternate 5</th>
                                    <th style="min-width: 165px;">Alternate 6</th>
                                    <th style="min-width: 165px;">Alternate 7</th>
                                    <th style="width: 30px;"></th>
                                </tr>
                            </thead>
                            <tbody id="bomItemsTableBody">
                                <!-- Dynamic rows -->
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Block 3: Remarks -->
                <div class="cust-form-block">
                    <div class="cust-form-group full-width">
                        <label class="cust-form-label" for="bomRemarks">Engineering Notes / Remarks</label>
                        <textarea class="cust-form-textarea" id="bomRemarks" name="bomRemarks" rows="2" placeholder="Optional mounting or polarity instructions..."></textarea>
                    </div>
                </div>
            </form>

            <div class="cust-drawer-footer">
                <button type="button" class="cust-btn cust-btn-secondary" id="cancelDrawerBtn">Cancel</button>
                <button type="submit" form="bomForm" class="cust-btn cust-btn-primary" id="saveBomBtn">Save BOM</button>
            </div>
        </div>
    </div>

    <!-- ====================================================================== -->
    <!-- Slide-Over Drawer: Quick View, QC Approval & ECN History               -->
    <!-- ====================================================================== -->
    <div class="cust-drawer-overlay" id="viewBomDrawerOverlay">
        <div class="cust-drawer" style="max-width: 720px; width: 95%;">
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                        <circle cx="12" cy="12" r="3"></circle>
                    </svg>
                    <span class="cust-drawer-title">BOM Details &amp; QC Control</span>
                </div>
                <button type="button" class="cust-drawer-close" id="closeViewDrawerBtn">&times;</button>
            </div>

            <div class="cust-drawer-body cust-view-simple-body">
                <!-- ECN Action Strip -->
                <div id="qcActionStrip" style="display: flex; gap: 8px; padding: 10px 12px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; margin-bottom: 12px; align-items: center; justify-content: space-between; flex-wrap: wrap;">
                    <div style="font-size: 11px; color: #475569;" id="qcInfoText">
                        Pending Quality Team verification on BOM QC Approval screen.
                    </div>
                    <div style="display: flex; gap: 6px;">
                        <a href="bom_ecn.php" class="cust-btn cust-btn-secondary" style="height: 26px; font-size: 11px; text-decoration: none;">
                            Manage ECN Revisions &rarr;
                        </a>
                    </div>
                </div>

                <!-- General Information -->
                <div class="cust-view-block">
                    <div class="cust-view-block-header">BOM &amp; ECN Information</div>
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

                <!-- Line Items Preview -->
                <div class="cust-view-block">
                    <div class="cust-view-block-header">BOM Line Items (<span id="prevItemsCount">0</span>)</div>
                    <div class="cust-table-wrap" style="max-height: 220px; overflow-y: auto;">
                        <table class="cust-table" style="font-size: 10.5px;">
                            <thead>
                                <tr style="background: #f8fafc;">
                                    <th>#</th>
                                    <th>Item Code &amp; Name</th>
                                    <th>MPN / Spec</th>
                                    <th>Designators</th>
                                    <th>Qty/PCB</th>
                                    <th>Side</th>
                                </tr>
                            </thead>
                            <tbody id="prevItemsTableBody"></tbody>
                        </table>
                    </div>
                </div>

                <!-- Related Items View -->
                <div class="cust-view-block" id="prevRelatedBlock" style="display: none;">
                    <div class="cust-view-block-header">Related Items (<span id="prevRelatedCount">0</span>)</div>
                    <div style="border: 1px solid #e2e8f0; border-radius: 4px; overflow-x: auto;">
                        <table class="cust-table" style="font-size: 11px;">
                            <thead>
                                <tr style="background: #f8fafc;">
                                    <th>#</th>
                                    <th>Item Code &amp; Name</th>
                                    <th>MPN / Spec</th>
                                    <th>Designators</th>
                                    <th>Qty/PCB</th>
                                    <th>Side</th>
                                </tr>
                            </thead>
                            <tbody id="prevRelatedTableBody"></tbody>
                        </table>
                    </div>
                </div>

                <!-- ECN History -->
                <div class="cust-view-block">
                    <div class="cust-view-block-header">ECN Audit &amp; Revision History</div>
                    <div id="prevEcnLogs" style="font-size: 11px; color: #475569; max-height: 140px; overflow-y: auto;"></div>
                </div>
            </div>

            <div class="cust-drawer-footer">
                <button type="button" class="cust-btn cust-btn-secondary" id="closeViewDrawerFooterBtn">Close</button>
                <button type="button" class="cust-btn cust-btn-primary" id="editFromViewBtn" style="display: none;">Edit BOM</button>
            </div>
        </div>
    </div>

    <!-- ========================================================================
         10. Slide-over Drawer (Import BOMs Modal)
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
                    <span class="cust-drawer-title">Import BOMs from CSV</span>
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
                        <input type="file" id="bomImportFileInput" accept=".csv, text/csv" style="display: none;">
                    </div>
                    <div id="importStatusBox" style="display: none; margin-top: 12px; padding: 10px 12px; border-radius: 4px; font-size: 11.5px; line-height: 1.4;"></div>
                </div>

                <div class="cust-form-block">
                    <div class="cust-form-block-header">Template &amp; Column Guide</div>
                    <div style="font-size: 11px; color: #475569; line-height: 1.5; margin-bottom: 8px;">
                        Enter <strong>Part Number</strong>, <strong>Motherboard Name</strong> (if part has multiple boards), <strong>Item Code</strong> (from Items Master), and <strong>Qty Per PCB</strong>. Fields like Item Name, Category, MPN/Spec, and UOM auto-fill from Items Master if left blank.
                    </div>
                    <div style="border: 1px solid #e2e8f0; border-radius: 4px; overflow: hidden; margin-bottom: 10px;">
                        <table style="width: 100%; border-collapse: collapse; font-size: 10.5px;">
                            <thead>
                                <tr style="background: #f8fafc; color: #334155; text-align: left; border-bottom: 1px solid #e2e8f0;">
                                    <th style="padding: 5px 6px;">Column</th>
                                    <th style="padding: 5px 6px;">Rule / Example</th>
                                </tr>
                            </thead>
                            <tbody style="color: #475569;">
                                <tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 4px 6px; font-weight: 600;">BOM Code</td><td style="padding: 4px 6px;">Optional (auto BOM-xxx; ECN defaults to R0)</td></tr>
                                <tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 4px 6px; font-weight: 600;">Part Number *</td><td style="padding: 4px 6px;">Must exist in Parts Master (e.g. SLDC6-106SA-00)</td></tr>
                                <tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 4px 6px; font-weight: 600;">Motherboard Name</td><td style="padding: 4px 6px;">Required if same Part Number has multiple boards (e.g. DCDC Ver D M3)</td></tr>
                                <tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 4px 6px; font-weight: 600;">Item Code *</td><td style="padding: 4px 6px;">Item ID from Items Master (auto-fills Name, Category, MPN, UOM)</td></tr>
                                <tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 4px 6px; font-weight: 600;">Designators / Qty Per PCB</td><td style="padding: 4px 6px;">e.g. R1, R2 | Numeric qty (default: 1)</td></tr>
                                <tr style="border-bottom: 1px solid #f1f5f9;"><td style="padding: 4px 6px; font-weight: 600;">Mount Side</td><td style="padding: 4px 6px;">TOP / BOTTOM / BOTH / MI / THT (default: TOP)</td></tr>
                                <tr><td style="padding: 4px 6px; font-weight: 600;">Alternate 1..7 / Alt MPN</td><td style="padding: 4px 6px;">Optional alternate Item Codes &amp; MPN (auto-fills MPN from Items Master if blank)</td></tr>
                            </tbody>
                        </table>
                    </div>
                    <div>
                        <a href="viros_api/viros_bom.php?action=import_sample_csv" class="cust-btn cust-btn-secondary" id="downloadSampleCsvBtn" download="bom_import_sample.csv">
                            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="3" x2="12" y2="15"></line></svg>
                            <span>Download Sample CSV Template</span>
                        </a>
                    </div>
                </div>

                <div class="cust-form-block" style="background: #fffbeb; border: 1px solid #fde68a; border-radius: 6px; padding: 10px 12px;">
                    <div class="cust-form-block-header" style="color: #92400e; margin-bottom: 6px;">Important Instructions for BOM CSV Data Entry</div>
                    <p style="font-size: 10.5px; color: #78350f; line-height: 1.45; margin: 0 0 6px 0;">
                        If a BOM contains multiple components or consumables, enter each item in a separate row and save the file as <strong>.csv (CSV UTF-8)</strong> before uploading.
                    </p>
                    <ul style="font-size: 10.5px; color: #78350f; line-height: 1.5; margin: 0; padding-left: 16px;">
                        <li><strong>Consistent BOM Details:</strong> <code>BOM Code</code> (leave blank for auto-generation, or keep identical across all rows of the same BOM), <code>Part Number</code>, and <code>Motherboard Name</code> (required if the same Part Number has multiple boards) must remain <strong>exactly the same</strong> across all rows of that BOM.</li>
                        <li><strong>Separate Component Entries:</strong> Enter each component/consumable in a separate row with its <code>Designators</code>, <code>Qty Per PCB</code>, and <code>Mount Side</code>.</li>
                        <li><strong>Use Registered Item Code (Recommended):</strong> Search the item in <strong>Items Master</strong> and enter its exact <code>Item Code</code>. When valid, <code>Item Name</code>, <code>Category</code>, <code>MPN / Spec</code>, and <code>UOM</code> auto-fill if left blank.</li>
                        <li><strong>Alternates (Optional):</strong> Add up to 7 alternates (<code>Alternate 1</code> to <code>Alternate 7</code>) using their registered <code>Item Code</code>; their <code>Alternate MPN</code> also auto-fills from Items Master if blank.</li>
                        <li><strong>Exact Names:</strong> If not using <code>Item Code</code>, enter the exact registered <code>Item Name</code> without abbreviations or spelling changes.</li>
                        <li><strong>Pre-Import Check:</strong> Verify <code>BOM Code</code> (no duplicate across different parts), <code>Part Number</code>, <code>Motherboard Name</code>, and <code>Item Code</code> against software records before importing.</li>
                    </ul>
                </div>
            </div>

            <div class="cust-drawer-footer">
                <button type="button" class="cust-btn cust-btn-secondary" id="cancelImportDrawerBtn">Cancel</button>
                <button type="button" class="cust-btn cust-btn-primary" id="submitImportDrawerBtn">Upload &amp; Import</button>
            </div>
        </div>
    </div>

    <script>
        window.VIROS_ITEM_LIBRARY  = <?= json_encode($itemLibrary) ?>;
        window.VIROS_PARTS_LIBRARY = <?= json_encode($partsList) ?>;
    </script>

<?php include_once 'viros_includes/viros_footer.php'; ?>
