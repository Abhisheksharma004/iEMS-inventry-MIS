<?php
$page_title = "Rack Put-away";
$extra_css  = ['viros_css/viros_customers.css'];
$extra_js   = ['viros_js/viros_putaway.js'];

require_once 'viros_config/viros_db.php';

// 1. KPI Statistics
$statSql = "
    SELECT 
        COUNT(*) AS total_batches,
        SUM(CASE WHEN ISNULL(bin_location, '') IN ('', 'UNASSIGNED') THEN 1 ELSE 0 END) AS pending_putaway,
        SUM(CASE WHEN ISNULL(bin_location, '') NOT IN ('', 'UNASSIGNED') THEN 1 ELSE 0 END) AS assigned_batches,
        ISNULL(SUM(available_qty), 0) AS total_qty
    FROM [dbo].[ve_stock_batches]
    WHERE available_qty > 0 AND batch_status = 'in_stock'
";
$statStmt = sqlsrv_query($conn, $statSql);
$stats = ($statStmt && $r = sqlsrv_fetch_array($statStmt, SQLSRV_FETCH_ASSOC)) ? $r : [
    'total_batches' => 0, 'pending_putaway' => 0, 'assigned_batches' => 0, 'total_qty' => 0
];

$totalBatches    = (int)($stats['total_batches'] ?? 0);
$pendingPutaway  = (int)($stats['pending_putaway'] ?? 0);
$assignedBatches = (int)($stats['assigned_batches'] ?? 0);
$totalQty        = (float)($stats['total_qty'] ?? 0);

// 2. Fetch Rack-Assigned Batches Only (Pending batches are hidden until assigned via Scan & Assign Rack)
$bSql = "
    SELECT b.id, b.batch_barcode, b.iqc_no, q.inward_no,
           b.customer_code, b.inventory_locked, b.item_code, b.item_name,
           b.lot_batch_no, b.bin_location, b.available_qty, b.uom,
           CONVERT(VARCHAR(19), b.fifo_date, 120) AS fifo_date,
           c.customer_name
    FROM [dbo].[ve_stock_batches] b
    LEFT JOIN [dbo].[ve_iqc_inspections] q ON b.iqc_id = q.id
    LEFT JOIN [dbo].[ve_customers] c ON b.customer_code = c.customer_code
    WHERE b.available_qty > 0 AND b.batch_status = 'in_stock'
      AND ISNULL(b.bin_location, '') NOT IN ('', 'UNASSIGNED')
    ORDER BY b.id DESC
";
$bStmt = sqlsrv_query($conn, $bSql);
$batches = [];
if ($bStmt) {
    while ($row = sqlsrv_fetch_array($bStmt, SQLSRV_FETCH_ASSOC)) {
        $batches[] = $row;
    }
}

// 3. Fetch Active Racks from Rack Master
$rackSql = "SELECT rack_code, rack_name, zone_name FROM [dbo].[ve_racks] WHERE status = 'active' ORDER BY rack_code ASC";
$rackStmt = sqlsrv_query($conn, $rackSql);
$racksList = [];
if ($rackStmt) {
    while ($rr = sqlsrv_fetch_array($rackStmt, SQLSRV_FETCH_ASSOC)) {
        $racksList[] = $rr;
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
<script>window.VIROS_RACKS = <?= json_encode($racksList) ?>;</script>

    <main class="erp-body">
        <div class="cust-page-container">

            <!-- 1. Top Action Bar -->
            <div class="cust-action-bar">
                <div class="cust-breadcrumb-wrap">
                    <a href="dashboard.php" class="cust-breadcrumb-link">Home</a>
                    <span class="cust-breadcrumb-separator">/</span>
                    <span class="cust-breadcrumb-link">Inventory (RM)</span>
                    <span class="cust-breadcrumb-separator">/</span>
                    <span class="cust-breadcrumb-current">Rack Put-away</span>
                    <span class="cust-badge-count"><?= number_format($pendingPutaway) ?> Pending</span>
                </div>

                <div class="cust-action-buttons">
                    <button type="button" class="cust-btn cust-btn-secondary" onclick="location.reload();">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="23 4 23 10 17 10"></polyline>
                            <polyline points="1 20 1 14 7 14"></polyline>
                            <path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"></path>
                        </svg>
                        <span>Refresh</span>
                    </button>

                    <button type="button" class="cust-btn cust-btn-primary" id="openPutawayBtn">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                            <rect x="3" y="3" width="18" height="18" rx="2"></rect>
                            <line x1="3" y1="9" x2="21" y2="9"></line>
                            <line x1="3" y1="15" x2="21" y2="15"></line>
                        </svg>
                        <span>Scan &amp; Assign Rack</span>
                    </button>
                </div>
            </div>

            <!-- 2. KPI Summary Ribbon -->
            <div class="cust-stats-grid" style="grid-template-columns: repeat(4, 1fr);">
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Pending Put-away</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($pendingPutaway) ?></span>
                            <span class="cust-stat-badge badge-neutral">Unassigned</span>
                        </div>
                    </div>
                </div>
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Rack Assigned</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($assignedBatches) ?></span>
                            <span class="cust-stat-badge badge-up">Stored</span>
                        </div>
                    </div>
                </div>
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Total Live Batches</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($totalBatches) ?></span>
                            <span class="cust-stat-badge badge-neutral">In Stock</span>
                        </div>
                    </div>
                </div>
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Available Stock Qty</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($totalQty) ?></span>
                            <span class="cust-stat-badge badge-up">Units</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 3. Filter Bar -->
            <div class="cust-filter-card">
                <div class="cust-filter-left">
                    <div class="cust-search-box">
                        <span class="cust-search-icon">
                            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <circle cx="11" cy="11" r="8"></circle>
                                <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                            </svg>
                        </span>
                        <input type="text" class="cust-search-input" id="putawaySearchInput" placeholder="Search batch barcode, inward no, item, rack...">
                    </div>

                    <select class="cust-filter-select" id="customerFilter">
                        <option value="">All Customers</option>
                        <?php foreach ($customersList as $c): ?>
                            <option value="<?= strtolower(htmlspecialchars($c['customer_code'])) ?>"><?= htmlspecialchars($c['customer_name']) ?></option>
                        <?php endforeach; ?>
                    </select>

                    <select class="cust-filter-select" id="statusFilter">
                        <option value="">All Statuses</option>
                        <option value="pending">Pending Put-away</option>
                        <option value="assigned">Put-away Done</option>
                    </select>
                </div>
                <div class="cust-filter-right">
                    <button type="button" class="cust-btn cust-btn-secondary" id="resetFiltersBtn">Reset</button>
                </div>
            </div>

            <!-- 4. Put-away Table -->
            <div class="cust-table-card">
                <div class="cust-table-wrap">
                    <table class="cust-table" id="putawayTable">
                        <thead>
                            <tr>
                                <th>Batch Barcode</th>
                                <th>Inward No</th>
                                <th>Item &amp; Lot</th>
                                <th>Customer</th>
                                <th>Qty</th>
                                <th>Assigned Rack</th>
                                <th>Put-away Status</th>
                                <th class="col-actions">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="putawayTableBody">
                            <?php if (empty($batches)): ?>
                                <tr class="empty-state-row">
                                    <td colspan="8" style="text-align:center;padding:36px;color:#64748b;">
                                        No Rack Put-away records yet. Click <strong>"Scan &amp; Assign Rack"</strong> to scan a batch barcode and assign a rack.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($batches as $b):
                                    $bin = trim((string)($b['bin_location'] ?? ''));
                                    $isPending = ($bin === '' || strtoupper($bin) === 'UNASSIGNED');
                                    $rowJson = htmlspecialchars(json_encode($b), ENT_QUOTES, 'UTF-8');
                                ?>
                                <tr data-customer="<?= strtolower(htmlspecialchars($b['customer_code'])) ?>" data-putaway="<?= $isPending ? 'pending' : 'assigned' ?>" data-batch='<?= $rowJson ?>'>
                                    <td>
                                        <span class="cust-badge" style="background:#f8fafc;border:1px solid #cbd5e1;font-family:monospace;font-size:10.5px;padding:1px 6px;font-weight:700;"><?= htmlspecialchars($b['batch_barcode']) ?></span>
                                    </td>
                                    <td style="font-family:monospace;"><?= htmlspecialchars($b['inward_no'] ?: ($b['iqc_no'] ?: '-')) ?></td>
                                    <td>
                                        <div style="font-weight:600;color:#0f172a;"><?= htmlspecialchars($b['item_name']) ?></div>
                                        <div style="font-size:10px;color:#64748b;font-family:monospace;"><?= htmlspecialchars($b['item_code']) ?> &bull; Lot: <?= htmlspecialchars($b['lot_batch_no'] ?: '-') ?></div>
                                    </td>
                                    <td><?= htmlspecialchars($b['customer_name'] ?? $b['customer_code']) ?></td>
                                    <td><strong><?= rtrim(rtrim(number_format((float)$b['available_qty'], 4, '.', ','), '0'), '.') ?></strong> <?= htmlspecialchars($b['uom']) ?></td>
                                    <td>
                                        <?php if ($isPending): ?>
                                            <span style="color:#94a3b8;font-style:italic;">Not Assigned</span>
                                        <?php else: ?>
                                            <span class="cust-badge" style="background:#f8fafc;border:1px solid #cbd5e1;font-family:monospace;font-size:10.5px;padding:1px 6px;font-weight:700;"><?= htmlspecialchars($bin) ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="cust-badge <?= $isPending ? 'badge-on-hold' : 'badge-active' ?>">
                                            <span class="cust-badge-dot"></span> <?= $isPending ? 'Pending Put-away' : 'Stored in Rack' ?>
                                        </span>
                                    </td>
                                    <td style="text-align:right;">
                                        <button type="button" class="cust-btn <?= $isPending ? 'cust-btn-primary' : 'cust-btn-secondary' ?> btn-assign-row" style="height:24px;font-size:10.5px;padding:0 10px;">
                                            <?= $isPending ? 'Assign Rack' : 'Change Rack' ?>
                                        </button>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <div class="cust-pagination-bar">
                    <span class="cust-page-info" id="paginationInfo">
                        Showing <strong><?= count($batches) ?></strong> of <strong><?= count($batches) ?></strong> Batches
                    </span>
                </div>
            </div>

        </div>
    </main>

    <!-- Slide-Over Drawer: Scan Batch / Inward & Assign Rack -->
    <div class="cust-drawer-overlay" id="putawayDrawerOverlay">
        <div class="cust-drawer" style="max-width: 780px; width: 95%;">
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group">
                    <span class="cust-drawer-title">Rack Put-away (Assign Store Location)</span>
                </div>
                <button type="button" class="cust-drawer-close" id="closeDrawerBtn">&times;</button>
            </div>

            <form id="putawayForm" class="cust-drawer-body cust-form-simple-body" style="padding-bottom: 30px;">
                <div class="cust-form-block">
                    <div class="cust-form-block-header">Scan Batch QR / Barcode or Inward No</div>
                    <div class="cust-form-group full-width">
                        <label class="cust-form-label" for="putawayScanInput">Batch Barcode or Inward No <span class="req">*</span></label>
                        <div style="display:flex;gap:8px;align-items:center;">
                            <input type="text" class="cust-form-input" id="putawayScanInput" placeholder="Scan Batch (e.g. 112026001) or Inward No (e.g. INW-001)..." autocomplete="off" style="font-family:monospace;font-weight:600;flex:1;">
                            <button type="button" class="cust-btn cust-btn-primary" id="lookupPutawayBtn" style="height:32px;padding:0 14px;">Lookup</button>
                        </div>
                    </div>
                    <div id="putawayScanBanner" style="display:none;margin-top:8px;padding:8px 10px;border-radius:4px;font-size:11px;border:1px solid;"></div>
                </div>

                <div id="putawayDetailsSection" style="display: none;">
                    <div class="cust-form-block">
                        <div class="cust-form-block-header">Select Destination Rack from Rack Master</div>
                        <div style="border: 1px solid #e2e8f0; border-radius: 4px; overflow: visible;">
                            <table class="cust-table" style="font-size: 10.5px;">
                                <thead>
                                    <tr style="background: #f8fafc;">
                                        <th>Batch &amp; Item</th>
                                        <th style="width: 90px;">Qty</th>
                                        <th style="width: 100px;">Current</th>
                                        <th style="width: 210px;">Assign Rack</th>
                                    </tr>
                                </thead>
                                <tbody id="putawayItemsBody"></tbody>
                            </table>
                        </div>
                    </div>

                    <div class="cust-form-block">
                        <div class="cust-form-group full-width">
                            <label class="cust-form-label" for="putawayRemarks">Put-away Notes</label>
                            <textarea class="cust-form-textarea" id="putawayRemarks" rows="2" placeholder="Optional shelf / cabinet note..."></textarea>
                        </div>
                    </div>
                </div>
            </form>

            <div class="cust-drawer-footer">
                <button type="button" class="cust-btn cust-btn-secondary" id="cancelDrawerBtn">Cancel</button>
                <button type="submit" form="putawayForm" class="cust-btn cust-btn-primary" id="savePutawayBtn" style="display: none;">Confirm Rack Put-away</button>
            </div>
        </div>
    </div>

<?php include_once 'viros_includes/viros_footer.php'; ?>
