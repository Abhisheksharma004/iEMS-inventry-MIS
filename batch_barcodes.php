<?php
$page_title = "Batch Barcodes";
$extra_css  = ['viros_css/viros_customers.css'];
$extra_js   = ['viros_js/viros_batch_barcodes.js'];

require_once 'viros_config/viros_db.php';

// 1. Fetch KPI Statistics
$statSql = "
    SELECT 
        COUNT(*) AS total_batches,
        SUM(CASE WHEN batch_status = 'in_stock' THEN 1 ELSE 0 END) AS in_stock,
        SUM(CASE WHEN inventory_locked = 1 THEN 1 ELSE 0 END) AS locked_batches,
        ISNULL(SUM(printed_count), 0) AS total_prints
    FROM [dbo].[ve_stock_batches]
";
$statStmt = sqlsrv_query($conn, $statSql);
$stats = ($statStmt && $r = sqlsrv_fetch_array($statStmt, SQLSRV_FETCH_ASSOC)) ? $r : [
    'total_batches' => 0, 'in_stock' => 0, 'locked_batches' => 0, 'total_prints' => 0
];

$totalBatches  = (int)($stats['total_batches'] ?? 0);
$inStock       = (int)($stats['in_stock'] ?? 0);
$lockedBatches = (int)($stats['locked_batches'] ?? 0);
$totalPrints   = (int)($stats['total_prints'] ?? 0);

// 2. Fetch Batch List
$bSql = "
    SELECT 
        b.id, b.batch_barcode, b.iqc_id, b.iqc_no, b.grn_id, b.grn_no,
        b.customer_code, b.inventory_locked, b.item_code, b.item_name,
        b.lot_batch_no, b.bin_location, b.initial_qty, b.available_qty, b.uom,
        CONVERT(VARCHAR(19), b.fifo_date, 120) AS fifo_date,
        CONVERT(VARCHAR(10), b.expiry_date, 120) AS expiry_date,
        b.batch_status, b.printed_count,
        c.customer_name
    FROM [dbo].[ve_stock_batches] b
    LEFT JOIN [dbo].[ve_customers] c ON b.customer_code = c.customer_code
    ORDER BY b.id DESC
";
$bStmt = sqlsrv_query($conn, $bSql);
$batches = [];
if ($bStmt) {
    while ($row = sqlsrv_fetch_array($bStmt, SQLSRV_FETCH_ASSOC)) {
        $batches[] = $row;
    }
}

// 3. Fetch Passed / Partial IQC Records
$iqcSql = "
    SELECT q.id, q.iqc_no, q.grn_no, q.customer_code, c.customer_name
    FROM [dbo].[ve_iqc_inspections] q
    LEFT JOIN [dbo].[ve_customers] c ON q.customer_code = c.customer_code
    WHERE q.overall_decision IN ('pass', 'partial')
    ORDER BY q.id DESC
";
$iqcStmt = sqlsrv_query($conn, $iqcSql);
$passedIqcs = [];
if ($iqcStmt) {
    while ($qr = sqlsrv_fetch_array($iqcStmt, SQLSRV_FETCH_ASSOC)) {
        $passedIqcs[] = $qr;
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
                    <span class="cust-breadcrumb-current">Batch Barcodes &amp; Put-away</span>
                    <span class="cust-badge-count" id="headerCountBadge"><?= number_format($totalBatches) ?> Batches</span>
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

                    <button type="button" class="cust-btn cust-btn-secondary" id="exportBtn" title="Export Batches">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                            <polyline points="7 10 12 15 17 10"></polyline>
                            <line x1="12" y1="15" x2="12" y2="3"></line>
                        </svg>
                        <span>Export CSV</span>
                    </button>

                    <button type="button" class="cust-btn cust-btn-primary" id="addBatchBtn">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                            <line x1="3" y1="5" x2="3" y2="19"></line>
                            <line x1="8" y1="5" x2="8" y2="19"></line>
                            <line x1="13" y1="5" x2="13" y2="19"></line>
                            <line x1="18" y1="5" x2="18" y2="19"></line>
                        </svg>
                        <span>Generate Batch Barcodes</span>
                    </button>
                </div>
            </div>

            <!-- 2. KPI Summary Ribbon -->
            <div class="cust-stats-grid" style="grid-template-columns: repeat(4, 1fr);">
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Total Batch Barcodes</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($totalBatches) ?></span>
                            <span class="cust-stat-badge badge-neutral">FIFO Tracked</span>
                        </div>
                    </div>
                    <div class="cust-stat-icon-wrap">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <line x1="3" y1="5" x2="3" y2="19"></line>
                            <line x1="8" y1="5" x2="8" y2="19"></line>
                            <line x1="14" y1="5" x2="14" y2="19"></line>
                            <line x1="20" y1="5" x2="20" y2="19"></line>
                        </svg>
                    </div>
                </div>

                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">In-Stock Batches</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($inStock) ?></span>
                            <span class="cust-stat-badge badge-up">Available in RM</span>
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
                        <span class="cust-stat-label">Customer-Locked</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($lockedBatches) ?></span>
                            <span class="cust-stat-badge badge-neutral">Strict Isolation</span>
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
                        <span class="cust-stat-label">Labels Printed</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($totalPrints) ?></span>
                            <span class="cust-stat-badge badge-up">Zebra / Thermal</span>
                        </div>
                    </div>
                    <div class="cust-stat-icon-wrap">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="6 9 6 2 18 2 18 9"></polyline>
                            <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path>
                            <rect x="6" y="14" width="12" height="8"></rect>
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
                        <input type="text" class="cust-search-input" id="batchSearchInput" placeholder="Search barcode, item, lot, bin location, customer...">
                    </div>

                    <select class="cust-filter-select" id="customerFilter" aria-label="Filter by Customer">
                        <option value="">All Customers</option>
                        <?php foreach ($customersList as $c): ?>
                            <option value="<?= strtolower(htmlspecialchars($c['customer_code'])) ?>"><?= htmlspecialchars($c['customer_name']) ?> (<?= htmlspecialchars($c['customer_code']) ?>)</option>
                        <?php endforeach; ?>
                    </select>

                    <select class="cust-filter-select" id="statusFilter" aria-label="Filter by Status">
                        <option value="">All Statuses</option>
                        <option value="in_stock">In Stock</option>
                        <option value="issued">Issued</option>
                        <option value="exhausted">Exhausted</option>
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

            <!-- 4. Batch Table -->
            <div class="cust-table-card">
                <div class="cust-table-wrap">
                    <table class="cust-table" id="batchTable">
                        <thead>
                            <tr>
                                <th>Batch Barcode &amp; FIFO</th>
                                <th>Item &amp; Lot</th>
                                <th>Customer (Lock)</th>
                                <th>IQC / GRN</th>
                                <th>Bin Location</th>
                                <th>Avail / Init Qty</th>
                                <th>Status</th>
                                <th class="col-actions">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="batchTableBody">
                            <?php if (empty($batches)): ?>
                                <tr class="empty-state-row">
                                    <td colspan="8" style="text-align: center; padding: 36px 20px; color: #64748b;">
                                        No Batch Barcodes found. Click <strong>"Generate Batch Barcodes"</strong> from an IQC-passed receipt.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($batches as $b):
                                    $st = strtolower($b['batch_status'] ?? 'in_stock');
                                    $rowJson = htmlspecialchars(json_encode($b), ENT_QUOTES, 'UTF-8');
                                    $badgeClass = $st === 'in_stock' ? 'badge-active' : ($st === 'exhausted' ? 'badge-inactive' : 'badge-on-hold');
                                    $stLabel = ucwords(str_replace('_', ' ', $st));
                                ?>
                                <tr data-customer="<?= strtolower(htmlspecialchars($b['customer_code'])) ?>" data-status="<?= htmlspecialchars($st) ?>" data-batch='<?= $rowJson ?>'>
                                    <td>
                                        <span class="cust-badge" style="background: #f8fafc; border: 1px solid #cbd5e1; font-family: monospace; font-size: 10.5px; padding: 1px 6px; font-weight: 700;"><?= htmlspecialchars($b['batch_barcode']) ?></span>
                                        <div style="font-size: 10px; color: #64748b; margin-top: 2px;">FIFO: <?= htmlspecialchars($b['fifo_date']) ?></div>
                                    </td>
                                    <td>
                                        <div style="font-weight: 600; color: #0f172a;"><?= htmlspecialchars($b['item_name']) ?></div>
                                        <div style="font-size: 10px; color: #64748b; font-family: monospace;"><?= htmlspecialchars($b['item_code']) ?> &bull; Lot: <?= htmlspecialchars($b['lot_batch_no'] ?: '-') ?></div>
                                    </td>
                                    <td>
                                        <div style="font-weight: 500;"><?= htmlspecialchars($b['customer_name'] ?? $b['customer_code']) ?></div>
                                        <div style="font-size: 10px; color: #64748b;"><?= (int)$b['inventory_locked'] === 1 ? '&#128274; Locked' : 'Shared' ?></div>
                                    </td>
                                    <td>
                                        <div style="font-size: 10.5px; font-family: monospace;"><?= htmlspecialchars($b['iqc_no'] ?: '-') ?></div>
                                        <div style="font-size: 10px; color: #64748b; font-family: monospace;"><?= htmlspecialchars($b['grn_no'] ?: '-') ?></div>
                                    </td>
                                    <td>
                                        <span class="cust-badge" style="background: #f8fafc; border: 1px solid #cbd5e1; font-family: monospace; font-size: 10.5px; padding: 1px 6px;"><?= htmlspecialchars($b['bin_location']) ?></span>
                                    </td>
                                    <td>
                                        <strong><?= number_format((float)$b['available_qty'], 2) ?></strong> / <?= number_format((float)$b['initial_qty'], 2) ?> <?= htmlspecialchars($b['uom']) ?>
                                    </td>
                                    <td>
                                        <span class="cust-badge <?= $badgeClass ?>"><span class="cust-badge-dot"></span> <?= $stLabel ?></span>
                                    </td>
                                    <td style="text-align: right;">
                                        <div class="cust-actions-cell" style="justify-content: flex-end;">
                                            <button type="button" class="cust-row-btn btn-print" title="Print Zebra Barcode Label">
                                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <polyline points="6 9 6 2 18 2 18 9"></polyline>
                                                    <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path>
                                                    <rect x="6" y="14" width="12" height="8"></rect>
                                                </svg>
                                            </button>
                                            <button type="button" class="cust-row-btn btn-view" title="View Batch &amp; Ledger">
                                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                                    <circle cx="12" cy="12" r="3"></circle>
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
                        Showing <strong><?= count($batches) ?></strong> of <strong><?= count($batches) ?></strong> Batches
                    </span>
                    <div class="cust-page-controls" id="paginationControls"></div>
                </div>
            </div>

        </div>
    </main>

    <!-- ====================================================================== -->
    <!-- Slide-Over Drawer: Generate Batch Barcodes & Put-away                  -->
    <!-- ====================================================================== -->
    <div class="cust-drawer-overlay" id="batchDrawerOverlay">
        <div class="cust-drawer" style="max-width: 860px; width: 95%;">
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <line x1="3" y1="5" x2="3" y2="19"></line>
                        <line x1="8" y1="5" x2="8" y2="19"></line>
                        <line x1="14" y1="5" x2="14" y2="19"></line>
                        <line x1="20" y1="5" x2="20" y2="19"></line>
                    </svg>
                    <span class="cust-drawer-title">Generate Batch Barcodes &amp; RM Put-away</span>
                </div>
                <button type="button" class="cust-drawer-close" id="closeDrawerBtn">&times;</button>
            </div>

            <form id="batchForm" class="cust-drawer-body cust-form-simple-body" style="padding-bottom: 30px;">
                <div class="cust-form-block">
                    <div class="cust-form-block-header">Select IQC-Passed Inspection</div>
                    <div class="cust-form-group full-width">
                        <label class="cust-form-label" for="batchIqcId">IQC Record (Pass / Partial) <span class="req">*</span></label>
                        <select class="cust-form-select" id="batchIqcId" name="iqcId" required>
                            <option value="">-- Select IQC Inspection --</option>
                            <?php foreach ($passedIqcs as $q): ?>
                                <option value="<?= (int)$q['id'] ?>"><?= htmlspecialchars($q['iqc_no']) ?> (<?= htmlspecialchars($q['grn_no']) ?>) — <?= htmlspecialchars($q['customer_name'] ?? $q['customer_code']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="cust-form-block">
                    <div class="cust-form-block-header">Assign RM Store Bin Location &amp; Put-away Qty</div>
                    <div style="border: 1px solid #e2e8f0; border-radius: 4px; overflow: visible;">
                        <table class="cust-table" style="font-size: 10.5px;">
                            <thead>
                                <tr style="background: #f8fafc;">
                                    <th>Item Code &amp; Name</th>
                                    <th style="width: 110px;">Lot / Batch</th>
                                    <th style="width: 90px;">Accepted Qty</th>
                                    <th style="width: 140px;">RM Bin Location</th>
                                </tr>
                            </thead>
                            <tbody id="batchItemsTableBody">
                                <tr>
                                    <td colspan="4" style="text-align: center; padding: 20px; color: #94a3b8;">
                                        Select an IQC inspection above to load passed items.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </form>

            <div class="cust-drawer-footer">
                <button type="button" class="cust-btn cust-btn-secondary" id="cancelDrawerBtn">Cancel</button>
                <button type="submit" form="batchForm" class="cust-btn cust-btn-primary" id="saveBatchBtn">Generate Barcodes &amp; Put Away</button>
            </div>
        </div>
    </div>

    <!-- ====================================================================== -->
    <!-- Slide-Over Drawer: Quick View Batch & Ledger History                   -->
    <!-- ====================================================================== -->
    <div class="cust-drawer-overlay" id="viewBatchDrawerOverlay">
        <div class="cust-drawer" style="max-width: 680px; width: 95%;">
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                        <circle cx="12" cy="12" r="3"></circle>
                    </svg>
                    <span class="cust-drawer-title">Batch Barcode &amp; Ledger Trace</span>
                </div>
                <button type="button" class="cust-drawer-close" id="closeViewDrawerBtn">&times;</button>
            </div>

            <div class="cust-drawer-body cust-view-simple-body">
                <div class="cust-view-block">
                    <div class="cust-view-block-header">Batch Information</div>
                    <div class="cust-view-grid">
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Batch Barcode</span>
                            <span class="cust-view-txt" id="prevBarcode" style="font-family: monospace; font-weight: 700;">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Bin Location</span>
                            <span class="cust-view-txt" id="prevBin" style="font-family: monospace; font-weight: 600;">-</span>
                        </div>
                        <div class="cust-view-cell full-span">
                            <span class="cust-view-lbl">Item</span>
                            <span class="cust-view-txt" id="prevItem" style="font-weight: 600;">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Customer (Owner)</span>
                            <span class="cust-view-txt" id="prevCustomer">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">FIFO Timestamp</span>
                            <span class="cust-view-txt" id="prevFifo">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Available / Initial Qty</span>
                            <span class="cust-view-txt" id="prevQty">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">IQC / GRN Ref</span>
                            <span class="cust-view-txt" id="prevRefs">-</span>
                        </div>
                    </div>
                </div>

                <div class="cust-view-block">
                    <div class="cust-view-block-header">Stock Ledger Movements</div>
                    <div class="cust-table-wrap" style="max-height: 220px; overflow-y: auto;">
                        <table class="cust-table" style="font-size: 10.5px;">
                            <thead>
                                <tr style="background: #f8fafc;">
                                    <th>Txn Type</th>
                                    <th>Ref</th>
                                    <th>In</th>
                                    <th>Out</th>
                                    <th>Balance</th>
                                    <th>Date</th>
                                </tr>
                            </thead>
                            <tbody id="prevLedgerBody"></tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="cust-drawer-footer">
                <button type="button" class="cust-btn cust-btn-secondary" id="closeViewDrawerFooterBtn">Close</button>
            </div>
        </div>
    </div>

<?php include_once 'viros_includes/viros_footer.php'; ?>
