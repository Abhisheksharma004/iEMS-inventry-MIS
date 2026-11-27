<?php
$page_title = "Stock Ledger";
$extra_css  = ['viros_css/viros_customers.css'];
$extra_js   = ['viros_js/viros_stock_ledger.js'];

require_once 'viros_config/viros_db.php';

// 1. Fetch KPI Statistics
$statSql = "
    SELECT 
        (SELECT COUNT(*) FROM [dbo].[ve_stock_ledger]) AS total_txns,
        (SELECT COUNT(*) FROM [dbo].[ve_stock_batches] WHERE available_qty > 0 AND batch_status = 'in_stock') AS live_batches,
        ISNULL((SELECT SUM(available_qty) FROM [dbo].[ve_stock_batches] WHERE available_qty > 0 AND batch_status = 'in_stock'), 0) AS total_stock_qty,
        (SELECT COUNT(DISTINCT item_code) FROM [dbo].[ve_stock_batches] WHERE available_qty > 0 AND inventory_locked = 1) AS locked_skus
";
$statStmt = sqlsrv_query($conn, $statSql);
$stats = ($statStmt && $r = sqlsrv_fetch_array($statStmt, SQLSRV_FETCH_ASSOC)) ? $r : [
    'total_txns' => 0, 'live_batches' => 0, 'total_stock_qty' => 0, 'locked_skus' => 0
];

$totalTxns     = (int)($stats['total_txns'] ?? 0);
$liveBatches   = (int)($stats['live_batches'] ?? 0);
$totalStockQty = (float)($stats['total_stock_qty'] ?? 0);
$lockedSkus    = (int)($stats['locked_skus'] ?? 0);

// 2. Fetch Ledger Transactions
$ledSql = "
    SELECT 
        l.id, l.txn_ref, l.txn_type, l.batch_barcode, l.customer_code,
        l.item_code, l.item_name, l.bin_location,
        l.qty_in, l.qty_out, l.balance_qty, l.uom, l.remarks, l.created_by,
        CONVERT(VARCHAR(19), l.created_at, 120) AS created_at_str,
        c.customer_name
    FROM [dbo].[ve_stock_ledger] l
    LEFT JOIN [dbo].[ve_customers] c ON l.customer_code = c.customer_code
    ORDER BY l.id DESC
";
$ledStmt = sqlsrv_query($conn, $ledSql);
$ledgerRows = [];
if ($ledStmt) {
    while ($row = sqlsrv_fetch_array($ledStmt, SQLSRV_FETCH_ASSOC)) {
        $ledgerRows[] = $row;
    }
}

// 3. Fetch FIFO Stock Queue (Oldest First)
$fifoSql = "
    SELECT 
        b.id, b.batch_barcode, b.customer_code, b.inventory_locked,
        b.item_code, b.item_name, b.lot_batch_no, b.bin_location,
        b.available_qty, b.initial_qty, b.uom, b.batch_status,
        CONVERT(VARCHAR(19), b.fifo_date, 120) AS fifo_date,
        DATEDIFF(DAY, b.fifo_date, GETDATE()) AS age_days,
        c.customer_name
    FROM [dbo].[ve_stock_batches] b
    LEFT JOIN [dbo].[ve_customers] c ON b.customer_code = c.customer_code
    WHERE b.available_qty > 0 AND b.batch_status = 'in_stock'
    ORDER BY b.fifo_date ASC, b.id ASC
";
$fifoStmt = sqlsrv_query($conn, $fifoSql);
$fifoRows = [];
if ($fifoStmt) {
    while ($fr = sqlsrv_fetch_array($fifoStmt, SQLSRV_FETCH_ASSOC)) {
        $fifoRows[] = $fr;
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

// 5. Fetch Active Racks from Rack Master
$rackSql = "SELECT rack_code, rack_name, zone_name FROM [dbo].[ve_racks] WHERE status = 'active' ORDER BY rack_code ASC";
$rackStmt = sqlsrv_query($conn, $rackSql);
$racksList = [];
if ($rackStmt) {
    while ($rr = sqlsrv_fetch_array($rackStmt, SQLSRV_FETCH_ASSOC)) {
        $racksList[] = $rr;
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
                    <span class="cust-breadcrumb-current">Stock Ledger (FIFO)</span>
                    <span class="cust-badge-count" id="headerCountBadge"><?= number_format($totalTxns) ?> Txns</span>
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

                    <button type="button" class="cust-btn cust-btn-secondary" id="exportBtn" title="Export Ledger CSV">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                            <polyline points="7 10 12 15 17 10"></polyline>
                            <line x1="12" y1="15" x2="12" y2="3"></line>
                        </svg>
                        <span>Export CSV</span>
                    </button>

                    <button type="button" class="cust-btn cust-btn-primary" id="openTransferBtn">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                            <polyline points="17 1 21 5 17 9"></polyline>
                            <path d="M3 11V9a4 4 0 0 1 4-4h14"></path>
                            <polyline points="7 23 3 19 7 15"></polyline>
                            <path d="M21 13v2a4 4 0 0 1-4 4H3"></path>
                        </svg>
                        <span>Bin Transfer</span>
                    </button>
                </div>
            </div>

            <!-- 2. KPI Summary Ribbon -->
            <div class="cust-stats-grid" style="grid-template-columns: repeat(4, 1fr);">
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Ledger Transactions</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($totalTxns) ?></span>
                            <span class="cust-stat-badge badge-neutral">Immutable Log</span>
                        </div>
                    </div>
                    <div class="cust-stat-icon-wrap">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="21 8 21 21 3 21 3 8"></polyline>
                            <rect x="1" y="3" width="22" height="5"></rect>
                        </svg>
                    </div>
                </div>

                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Live FIFO Batches</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($liveBatches) ?></span>
                            <span class="cust-stat-badge badge-up">In RM Store</span>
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
                        <span class="cust-stat-label">Total Available Qty</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($totalStockQty) ?></span>
                            <span class="cust-stat-badge badge-up">All UOMs</span>
                        </div>
                    </div>
                    <div class="cust-stat-icon-wrap">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path>
                        </svg>
                    </div>
                </div>

                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Customer-Locked SKUs</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($lockedSkus) ?></span>
                            <span class="cust-stat-badge badge-neutral">Isolated</span>
                        </div>
                    </div>
                    <div class="cust-stat-icon-wrap">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
                            <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                        </svg>
                    </div>
                </div>
            </div>

            <!-- 3. Search, Filter & View Toggle Bar -->
            <div class="cust-filter-card">
                <div class="cust-filter-left">
                    <div class="cust-search-box">
                        <span class="cust-search-icon">
                            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <circle cx="11" cy="11" r="8"></circle>
                                <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                            </svg>
                        </span>
                        <input type="text" class="cust-search-input" id="ledgerSearchInput" placeholder="Search barcode, item code, ref, bin, customer...">
                    </div>

                    <select class="cust-filter-select" id="customerFilter" aria-label="Filter by Customer">
                        <option value="">All Customers</option>
                        <?php foreach ($customersList as $c): ?>
                            <option value="<?= strtolower(htmlspecialchars($c['customer_code'])) ?>"><?= htmlspecialchars($c['customer_name']) ?> (<?= htmlspecialchars($c['customer_code']) ?>)</option>
                        <?php endforeach; ?>
                    </select>

                    <select class="cust-filter-select" id="txnTypeFilter" aria-label="Filter by Txn Type">
                        <option value="">All Txn Types</option>
                        <option value="PUTAWAY">PUTAWAY</option>
                        <option value="RM_ISSUE">RM_ISSUE</option>
                        <option value="RETURN_MRN">RETURN_MRN</option>
                        <option value="SCRAP">SCRAP</option>
                        <option value="BIN_TRANSFER">BIN_TRANSFER</option>
                    </select>
                </div>

                <div class="cust-filter-right" style="display: flex; gap: 6px;">
                    <button type="button" class="cust-btn cust-btn-primary" id="tabLedgerBtn" style="font-size: 11px;">Ledger Audit Log</button>
                    <button type="button" class="cust-btn cust-btn-secondary" id="tabFifoBtn" style="font-size: 11px;">FIFO Stock Queue</button>
                    <button type="button" class="cust-btn cust-btn-secondary" id="resetFiltersBtn" title="Reset Filters">
                        <span>Reset</span>
                    </button>
                </div>
            </div>

            <!-- 4A. Ledger Audit Trail Table -->
            <div class="cust-table-card" id="ledgerViewCard">
                <div class="cust-table-wrap">
                    <table class="cust-table" id="ledgerTable">
                        <thead>
                            <tr>
                                <th>Date &amp; Time</th>
                                <th>Txn Type &amp; Ref</th>
                                <th>Batch Barcode</th>
                                <th>Item Code &amp; Name</th>
                                <th>Customer</th>
                                <th>Bin</th>
                                <th>In / Out</th>
                                <th>Balance</th>
                                <th>By</th>
                            </tr>
                        </thead>
                        <tbody id="ledgerTableBody">
                            <?php if (empty($ledgerRows)): ?>
                                <tr class="empty-state-row">
                                    <td colspan="9" style="text-align: center; padding: 36px 20px; color: #64748b;">
                                        No stock ledger movements recorded yet.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($ledgerRows as $l):
                                    $rowJson = htmlspecialchars(json_encode($l), ENT_QUOTES, 'UTF-8');
                                    $inQty  = (float)$l['qty_in'];
                                    $outQty = (float)$l['qty_out'];
                                ?>
                                <tr data-customer="<?= strtolower(htmlspecialchars($l['customer_code'])) ?>" data-txn="<?= htmlspecialchars($l['txn_type']) ?>" data-row='<?= $rowJson ?>'>
                                    <?php
                                        $dtParts = explode(' ', (string)($l['created_at_str'] ?? ''));
                                        $dtDate = $dtParts[0] ?? '';
                                        $dtTime = $dtParts[1] ?? '';
                                    ?>
                                    <td style="font-size: 10.5px; color: #0f172a; white-space: nowrap;">
                                        <div style="font-weight: 600;"><?= htmlspecialchars($dtDate) ?></div>
                                        <?php if ($dtTime !== ''): ?>
                                            <div style="font-size: 10px; color: #64748b;"><?= htmlspecialchars($dtTime) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="cust-badge" style="background: #f8fafc; border: 1px solid #cbd5e1; font-size: 10px; padding: 1px 6px; font-weight: 700;"><?= htmlspecialchars($l['txn_type']) ?></span>
                                        <div style="font-size: 10px; color: #64748b; font-family: monospace; margin-top: 2px;"><?= htmlspecialchars($l['txn_ref']) ?></div>
                                    </td>
                                    <td><span class="cust-badge" style="background: #f8fafc; border: 1px solid #cbd5e1; font-family: monospace; font-size: 10.5px; padding: 1px 6px;"><?= htmlspecialchars($l['batch_barcode']) ?></span></td>
                                    <td>
                                        <div style="font-weight: 600; color: #0f172a;"><?= htmlspecialchars($l['item_name']) ?></div>
                                        <div style="font-size: 10px; color: #64748b; font-family: monospace;"><?= htmlspecialchars($l['item_code']) ?></div>
                                    </td>
                                    <td>
                                        <div style="font-weight: 500;"><?= htmlspecialchars($l['customer_name'] ?? $l['customer_code']) ?></div>
                                        <div style="font-size: 10px; color: #94a3b8; font-family: monospace;"><?= htmlspecialchars($l['customer_code']) ?></div>
                                    </td>
                                    <td style="font-family: monospace; font-size: 10.5px;"><?= htmlspecialchars($l['bin_location'] ?: '-') ?></td>
                                    <td>
                                        <?php if ($inQty > 0): ?>
                                            <span style="color: #16a34a; font-weight: 700;">+<?= rtrim(rtrim(number_format($inQty, 4, '.', ','), '0'), '.') ?></span>
                                        <?php endif; ?>
                                        <?php if ($outQty > 0): ?>
                                            <?php if ($l['txn_type'] === 'SCRAP'): ?>
                                                <span style="color: #dc2626; font-weight: 700;">Scrap: <?= rtrim(rtrim(number_format($outQty, 4, '.', ','), '0'), '.') ?></span>
                                            <?php else: ?>
                                                <span style="color: #dc2626; font-weight: 700;">-<?= rtrim(rtrim(number_format($outQty, 4, '.', ','), '0'), '.') ?></span>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                        <?php if ($inQty == 0 && $outQty == 0): ?>
                                            <span style="color: #64748b;">0</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><strong><?= number_format((float)$l['balance_qty'], 2) ?></strong> <?= htmlspecialchars($l['uom']) ?></td>
                                    <td style="font-size: 10.5px; color: #64748b;"><?= htmlspecialchars($l['created_by']) ?></td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <div class="cust-pagination-bar">
                    <span class="cust-page-info" id="paginationInfo">
                        Showing <strong><?= count($ledgerRows) ?></strong> of <strong><?= count($ledgerRows) ?></strong> Transactions
                    </span>
                    <div class="cust-page-controls" id="paginationControls"></div>
                </div>
            </div>

            <!-- 4B. FIFO Stock Queue Table (Oldest First) -->
            <div class="cust-table-card" id="fifoViewCard" style="display: none;">
                <div class="cust-table-wrap">
                    <table class="cust-table" id="fifoTable">
                        <thead>
                            <tr>
                                <th>FIFO Priority</th>
                                <th>Batch Barcode</th>
                                <th>Item Code &amp; Name</th>
                                <th>Lot / Batch No</th>
                                <th>Customer (Lock)</th>
                                <th>Bin Location</th>
                                <th>Available Qty</th>
                                <th>Age</th>
                            </tr>
                        </thead>
                        <tbody id="fifoTableBody">
                            <?php if (empty($fifoRows)): ?>
                                <tr>
                                    <td colspan="8" style="text-align: center; padding: 36px 20px; color: #64748b;">
                                        No available RM stock batches in store.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($fifoRows as $idx => $f): ?>
                                <tr data-customer="<?= strtolower(htmlspecialchars($f['customer_code'])) ?>">
                                    <td>
                                        <span class="cust-badge <?= $idx === 0 ? 'badge-active' : 'badge-on-hold' ?>">
                                            #<?= $idx + 1 ?> <?= $idx === 0 ? 'Issue First' : 'FIFO' ?>
                                        </span>
                                        <div style="font-size: 10px; color: #64748b; margin-top: 2px;"><?= htmlspecialchars($f['fifo_date']) ?></div>
                                    </td>
                                    <td><span class="cust-badge" style="background: #f8fafc; border: 1px solid #cbd5e1; font-family: monospace; font-size: 10.5px; padding: 1px 6px; font-weight: 700;"><?= htmlspecialchars($f['batch_barcode']) ?></span></td>
                                    <td>
                                        <div style="font-weight: 600; color: #0f172a;"><?= htmlspecialchars($f['item_name']) ?></div>
                                        <div style="font-size: 10px; color: #64748b; font-family: monospace;"><?= htmlspecialchars($f['item_code']) ?></div>
                                    </td>
                                    <td style="font-family: monospace;"><?= htmlspecialchars($f['lot_batch_no'] ?: '-') ?></td>
                                    <td>
                                        <div style="font-weight: 500;"><?= htmlspecialchars($f['customer_name'] ?? $f['customer_code']) ?></div>
                                        <div style="font-size: 10px; color: #64748b;"><?= (int)$f['inventory_locked'] === 1 ? '&#128274; Locked' : 'Shared' ?></div>
                                    </td>
                                    <td><span class="cust-badge" style="background: #f8fafc; border: 1px solid #cbd5e1; font-family: monospace; font-size: 10.5px; padding: 1px 6px;"><?= htmlspecialchars($f['bin_location']) ?></span></td>
                                    <td><strong><?= number_format((float)$f['available_qty'], 2) ?></strong> <?= htmlspecialchars($f['uom']) ?></td>
                                    <td><?= (int)$f['age_days'] ?> day(s)</td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        </div>
    </main>

    <!-- ====================================================================== -->
    <!-- Slide-Over Drawer: Bin Transfer (Ledger-Logged)                        -->
    <!-- ====================================================================== -->
    <div class="cust-drawer-overlay" id="transferDrawerOverlay">
        <div class="cust-drawer" style="max-width: 500px; width: 95%;">
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <polyline points="17 1 21 5 17 9"></polyline>
                        <path d="M3 11V9a4 4 0 0 1 4-4h14"></path>
                    </svg>
                    <span class="cust-drawer-title">RM Bin Location Transfer</span>
                </div>
                <button type="button" class="cust-drawer-close" id="closeDrawerBtn">&times;</button>
            </div>

            <form id="transferForm" class="cust-drawer-body cust-form-simple-body">
                <div class="cust-form-block">
                    <div class="cust-form-block-header">Move Batch Between Store Bins</div>
                    <div class="cust-form-group full-width">
                        <label class="cust-form-label" for="trfBatchId">Select Batch Barcode <span class="req">*</span></label>
                        <select class="cust-form-select" id="trfBatchId" name="batchId" required>
                            <option value="">-- Select In-Stock Batch --</option>
                            <?php foreach ($fifoRows as $f): ?>
                                <option value="<?= (int)$f['id'] ?>"><?= htmlspecialchars($f['batch_barcode']) ?> — <?= htmlspecialchars($f['item_code']) ?> [Cur: <?= htmlspecialchars($f['bin_location']) ?>] (<?= (float)$f['available_qty'] ?> <?= htmlspecialchars($f['uom']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="cust-form-group full-width">
                        <label class="cust-form-label" for="newBinLocation">New Rack / Bin Location <span class="req">*</span></label>
                        <select class="cust-form-select" id="newBinLocation" name="newBinLocation" required>
                            <option value="">-- Select Destination Rack --</option>
                            <?php foreach ($racksList as $rk): ?>
                                <option value="<?= htmlspecialchars($rk['rack_code']) ?>"><?= htmlspecialchars($rk['rack_code']) ?> — <?= htmlspecialchars($rk['rack_name']) ?><?= !empty($rk['zone_name']) ? ' (' . htmlspecialchars($rk['zone_name']) . ')' : '' ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="cust-form-group full-width">
                        <label class="cust-form-label" for="transferRemarks">Transfer Reason</label>
                        <textarea class="cust-form-textarea" id="transferRemarks" name="transferRemarks" rows="2" placeholder="e.g. Moved to dry cabinet for MSL control..."></textarea>
                    </div>
                </div>
            </form>

            <div class="cust-drawer-footer">
                <button type="button" class="cust-btn cust-btn-secondary" id="cancelDrawerBtn">Cancel</button>
                <button type="submit" form="transferForm" class="cust-btn cust-btn-primary" id="saveTransferBtn">Confirm Bin Transfer</button>
            </div>
        </div>
    </div>

<?php include_once 'viros_includes/viros_footer.php'; ?>
