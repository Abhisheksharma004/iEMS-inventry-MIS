<?php
$page_title = "Material Return";
$extra_css  = ['viros_css/viros_customers.css'];
$extra_js   = ['viros_js/viros_material_return.js'];

require_once 'viros_config/viros_db.php';

// 1. Fetch KPI Statistics
$statSql = "
    SELECT 
        COUNT(*) AS total_mrns,
        SUM(CASE WHEN mrn_status = 'pending_verify' THEN 1 ELSE 0 END) AS pending_verify,
        SUM(CASE WHEN mrn_status = 'accepted' THEN 1 ELSE 0 END) AS accepted_mrns,
        ISNULL(SUM(CASE WHEN mrn_status = 'accepted' THEN ISNULL(xray_counted_qty, return_qty) ELSE 0 END), 0) AS total_returned_qty
    FROM [dbo].[ve_material_returns]
";
$statStmt = sqlsrv_query($conn, $statSql);
$stats = ($statStmt && $r = sqlsrv_fetch_array($statStmt, SQLSRV_FETCH_ASSOC)) ? $r : [
    'total_mrns' => 0, 'pending_verify' => 0, 'accepted_mrns' => 0, 'total_returned_qty' => 0
];

$totalMrns     = (int)($stats['total_mrns'] ?? 0);
$pendingVerify = (int)($stats['pending_verify'] ?? 0);
$acceptedMrns  = (int)($stats['accepted_mrns'] ?? 0);
$totalRetQty   = (float)($stats['total_returned_qty'] ?? 0);

// 2. Fetch MRN List
$mrnSql = "
    SELECT m.*, CONVERT(VARCHAR(10), m.mrn_date, 120) AS mrn_date_str, c.customer_name
    FROM [dbo].[ve_material_returns] m
    LEFT JOIN [dbo].[ve_customers] c ON m.customer_code = c.customer_code
    ORDER BY m.id DESC
";
$mrnStmt = sqlsrv_query($conn, $mrnSql);
$mrnList = [];
if ($mrnStmt) {
    while ($row = sqlsrv_fetch_array($mrnStmt, SQLSRV_FETCH_ASSOC)) {
        $mrnList[] = $row;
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
                    <span class="cust-breadcrumb-current">Material Return (MRN)</span>
                    <span class="cust-badge-count" id="headerCountBadge"><?= number_format($totalMrns) ?> MRNs</span>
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

                    <button type="button" class="cust-btn cust-btn-secondary" id="exportBtn" title="Export MRNs CSV">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                            <polyline points="7 10 12 15 17 10"></polyline>
                            <line x1="12" y1="15" x2="12" y2="3"></line>
                        </svg>
                        <span>Export CSV</span>
                    </button>

                    <button type="button" class="cust-btn cust-btn-primary" id="addMrnBtn">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                            <polyline points="1 4 1 10 7 10"></polyline>
                            <path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"></path>
                        </svg>
                        <span>New Material Return</span>
                    </button>
                </div>
            </div>

            <!-- 2. KPI Summary Ribbon -->
            <div class="cust-stats-grid" style="grid-template-columns: repeat(4, 1fr);">
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Total MRN Requests</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($totalMrns) ?></span>
                            <span class="cust-stat-badge badge-neutral">Floor Returns</span>
                        </div>
                    </div>
                    <div class="cust-stat-icon-wrap">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="1 4 1 10 7 10"></polyline>
                            <path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"></path>
                        </svg>
                    </div>
                </div>

                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Pending X-Ray Verify</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($pendingVerify) ?></span>
                            <span class="cust-stat-badge badge-neutral">Store Queue</span>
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
                        <span class="cust-stat-label">Verified &amp; Restocked</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($acceptedMrns) ?></span>
                            <span class="cust-stat-badge badge-up">Ledger Credited</span>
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
                        <span class="cust-stat-label">Total Qty Returned</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($totalRetQty) ?></span>
                            <span class="cust-stat-badge badge-up">Reclaimed</span>
                        </div>
                    </div>
                    <div class="cust-stat-icon-wrap">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path>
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
                        <input type="text" class="cust-search-input" id="mrnSearchInput" placeholder="Search MRN no, batch barcode, item, customer...">
                    </div>

                    <select class="cust-filter-select" id="customerFilter" aria-label="Filter by Customer">
                        <option value="">All Customers</option>
                        <?php foreach ($customersList as $c): ?>
                            <option value="<?= strtolower(htmlspecialchars($c['customer_code'])) ?>"><?= htmlspecialchars($c['customer_name']) ?> (<?= htmlspecialchars($c['customer_code']) ?>)</option>
                        <?php endforeach; ?>
                    </select>

                    <select class="cust-filter-select" id="statusFilter" aria-label="Filter by Status">
                        <option value="">All Statuses</option>
                        <option value="pending_verify">Pending X-Ray Verify</option>
                        <option value="accepted">Verified &amp; Accepted</option>
                    </select>
                </div>

                <div class="cust-filter-right">
                    <button type="button" class="cust-btn cust-btn-secondary" id="resetFiltersBtn" title="Reset Filters">
                        <span>Reset</span>
                    </button>
                </div>
            </div>

            <!-- 4. MRN Table -->
            <div class="cust-table-card">
                <div class="cust-table-wrap">
                    <table class="cust-table" id="mrnTable">
                        <thead>
                            <tr>
                                <th>MRN No &amp; Date</th>
                                <th>Batch Barcode</th>
                                <th>Item Code &amp; Name</th>
                                <th>Customer &amp; Source</th>
                                <th>Return / X-Ray Qty</th>
                                <th>Put-away Bin</th>
                                <th>Status</th>
                                <th class="col-actions">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="mrnTableBody">
                            <?php if (empty($mrnList)): ?>
                                <tr class="empty-state-row">
                                    <td colspan="8" style="text-align: center; padding: 36px 20px; color: #64748b;">
                                        No Material Return (MRN) records found. Click <strong>"New Material Return"</strong> when returning unused reels from production floor.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($mrnList as $m):
                                    $st = strtolower($m['mrn_status'] ?? 'pending_verify');
                                    $isAcc = ($st === 'accepted');
                                    $rowJson = htmlspecialchars(json_encode($m), ENT_QUOTES, 'UTF-8');
                                    $badgeClass = $isAcc ? 'badge-active' : 'badge-on-hold';
                                    $stLabel = $isAcc ? 'Verified & Accepted' : 'Pending X-Ray';
                                ?>
                                <tr data-customer="<?= strtolower(htmlspecialchars($m['customer_code'])) ?>" data-status="<?= htmlspecialchars($st) ?>" data-mrn='<?= $rowJson ?>'>
                                    <td>
                                        <span class="cust-badge" style="background: #f8fafc; border: 1px solid #cbd5e1; font-family: monospace; font-size: 10.5px; padding: 1px 6px; font-weight: 700;"><?= htmlspecialchars($m['mrn_no']) ?></span>
                                        <div style="font-size: 10px; color: #64748b; margin-top: 2px;"><?= htmlspecialchars($m['mrn_date_str']) ?></div>
                                    </td>
                                    <td><span class="cust-badge" style="background: #f8fafc; border: 1px solid #cbd5e1; font-family: monospace; font-size: 10.5px; padding: 1px 6px;"><?= htmlspecialchars($m['batch_barcode']) ?></span></td>
                                    <td>
                                        <div style="font-weight: 600; color: #0f172a;"><?= htmlspecialchars($m['item_name']) ?></div>
                                        <div style="font-size: 10px; color: #64748b; font-family: monospace;"><?= htmlspecialchars($m['item_code']) ?></div>
                                    </td>
                                    <td>
                                        <div style="font-weight: 500;"><?= htmlspecialchars($m['customer_name'] ?? $m['customer_code']) ?></div>
                                        <div style="font-size: 10px; color: #64748b;">From: <?= htmlspecialchars($m['floor_source']) ?></div>
                                    </td>
                                    <td>
                                        <strong><?= rtrim(rtrim(number_format((float)$m['return_qty'], 4, '.', ','), '0'), '.') ?></strong> <?= htmlspecialchars($m['uom']) ?>
                                        <?php if ($isAcc):
                                            $stkQ = (float)($m['stock_qty'] ?? $m['xray_counted_qty'] ?? $m['return_qty']);
                                            $scpQ = (float)($m['scrap_qty'] ?? 0);
                                        ?>
                                            <div style="font-size: 10px; margin-top: 2px;">
                                                <span style="color: #16a34a; font-weight: 600;">Stock: <?= rtrim(rtrim(number_format($stkQ, 4, '.', ','), '0'), '.') ?></span>
                                                <?php if ($scpQ > 0): ?>
                                                    <span style="color: #cbd5e1;">|</span>
                                                    <span style="color: #dc2626; font-weight: 600;">Scrap: <?= rtrim(rtrim(number_format($scpQ, 4, '.', ','), '0'), '.') ?></span>
                                                <?php endif; ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td style="font-family: monospace; font-size: 10.5px;"><?= htmlspecialchars($m['bin_location']) ?></td>
                                    <td>
                                        <span class="cust-badge <?= $badgeClass ?>"><span class="cust-badge-dot"></span> <?= $stLabel ?></span>
                                    </td>
                                    <td style="text-align: right;">
                                        <div class="cust-actions-cell" style="justify-content: flex-end;">
                                            <?php if (!$isAcc): ?>
                                            <button type="button" class="cust-row-btn btn-verify" title="X-Ray Verify &amp; Accept into Store" style="color: #16a34a;">
                                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                                                    <polyline points="20 6 9 17 4 12"></polyline>
                                                </svg>
                                            </button>
                                            <button type="button" class="cust-row-btn btn-delete" title="Delete MRN">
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

                <div class="cust-pagination-bar">
                    <span class="cust-page-info" id="paginationInfo">
                        Showing <strong><?= count($mrnList) ?></strong> of <strong><?= count($mrnList) ?></strong> MRNs
                    </span>
                    <div class="cust-page-controls" id="paginationControls"></div>
                </div>
            </div>

        </div>
    </main>

    <!-- ====================================================================== -->
    <!-- Slide-Over Drawer: New Material Return (MRN)                           -->
    <!-- ====================================================================== -->
    <div class="cust-drawer-overlay" id="mrnDrawerOverlay">
        <div class="cust-drawer" style="max-width: 560px; width: 95%;">
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <polyline points="1 4 1 10 7 10"></polyline>
                        <path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"></path>
                    </svg>
                    <span class="cust-drawer-title">New Material Return (MRN)</span>
                </div>
                <button type="button" class="cust-drawer-close" id="closeDrawerBtn">&times;</button>
            </div>

            <form id="mrnForm" class="cust-drawer-body cust-form-simple-body">
                <input type="hidden" id="mrnBatchId" name="mrnBatchId" value="">

                <div class="cust-form-block">
                    <div class="cust-form-block-header">Scan Batch Barcode</div>
                    <div class="cust-form-group full-width">
                        <label class="cust-form-label" for="mrnBatchScan">Scan / Enter Batch Barcode <span class="req">*</span></label>
                        <div style="display:flex;gap:8px;align-items:center;">
                            <input type="text" class="cust-form-input" id="mrnBatchScan" placeholder="Scan Batch QR/Barcode (e.g. 112026001) and press Enter..." autocomplete="off" style="font-family:monospace;font-weight:600;flex:1;">
                            <button type="button" class="cust-btn cust-btn-primary" id="lookupMrnBatchBtn" style="height:32px;padding:0 14px;">Lookup</button>
                        </div>
                    </div>
                    <div id="mrnScanBanner" style="display:none;margin-top:8px;padding:8px 10px;border-radius:4px;font-size:11px;border:1px solid;"></div>
                </div>

                <div id="mrnDetailsSection" style="display: none;">
                    <div class="cust-form-block">
                        <div class="cust-form-block-header">Return Details</div>
                        <div class="cust-form-row">
                            <div class="cust-form-group">
                                <label class="cust-form-label" for="mrnNo">MRN Number</label>
                                <input type="text" class="cust-form-input" id="mrnNo" name="mrnNo" placeholder="e.g. MRN-001">
                            </div>
                            <div class="cust-form-group">
                                <label class="cust-form-label" for="mrnDate">Return Date <span class="req">*</span></label>
                                <input type="date" class="cust-form-input" id="mrnDate" name="mrnDate" value="<?= date('Y-m-d') ?>" required>
                            </div>
                        </div>

                        <div class="cust-form-row">
                            <div class="cust-form-group">
                                <label class="cust-form-label" for="mrnReturnQty">Returned Qty <span class="req">*</span></label>
                                <input type="number" step="0.0001" min="0.0001" class="cust-form-input" id="mrnReturnQty" name="mrnReturnQty" required placeholder="e.g. 50">
                            </div>
                            <div class="cust-form-group">
                                <label class="cust-form-label" for="mrnBinLocation">Put-away Rack / Bin</label>
                                <select class="cust-form-select" id="mrnBinLocation" name="mrnBinLocation">
                                    <option value="">-- Auto from Batch --</option>
                                    <?php foreach ($racksList as $rk): ?>
                                        <option value="<?= htmlspecialchars($rk['rack_code']) ?>"><?= htmlspecialchars($rk['rack_code']) ?> — <?= htmlspecialchars($rk['rack_name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <div class="cust-form-row">
                            <div class="cust-form-group">
                                <label class="cust-form-label" for="mrnFloorSource">Returning Floor</label>
                                <select class="cust-form-select" id="mrnFloorSource" name="mrnFloorSource">
                                    <option value="SMT Floor 1">SMT Floor 1</option>
                                    <option value="MI Floor 2">MI Floor 2</option>
                                    <option value="Rework Station">Rework Station</option>
                                </select>
                            </div>
                            <div class="cust-form-group">
                                <label class="cust-form-label" for="mrnReturnedBy">Returned By</label>
                                <input type="text" class="cust-form-input" id="mrnReturnedBy" name="mrnReturnedBy" value="<?= htmlspecialchars($_SESSION['full_name'] ?? 'Floor Operator') ?>">
                            </div>
                        </div>

                        <div class="cust-form-group full-width">
                            <label class="cust-form-label" for="mrnRemarks">Remarks</label>
                            <textarea class="cust-form-textarea" id="mrnRemarks" name="mrnRemarks" rows="2" placeholder="e.g. Excess balance reel from Job Card..."></textarea>
                        </div>
                    </div>
                </div>
            </form>

            <div class="cust-drawer-footer">
                <button type="button" class="cust-btn cust-btn-secondary" id="cancelDrawerBtn">Cancel</button>
                <button type="submit" form="mrnForm" class="cust-btn cust-btn-primary" id="saveMrnBtn" style="display: none;">Submit Return (MRN)</button>
            </div>
        </div>
    </div>

    <!-- ====================================================================== -->
    <!-- Modal Popup: Verify Return & Split Keep in Stock vs Scrap              -->
    <!-- ====================================================================== -->
    <div class="cust-drawer-overlay" id="verifyMrnModalOverlay" style="align-items: center; justify-content: center;">
        <div class="cust-drawer" style="max-width: 460px; width: 92%; height: auto; max-height: 90vh; border-radius: 8px; margin: auto;">
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group">
                    <span class="cust-drawer-title">Verify Return (Stock vs Scrap)</span>
                </div>
                <button type="button" class="cust-drawer-close" id="closeVerifyModalBtn">&times;</button>
            </div>

            <form id="verifyMrnForm" class="cust-drawer-body cust-form-simple-body" style="padding: 16px 20px;">
                <input type="hidden" id="verifyMrnId" value="">
                <div id="verifyMrnSummary" style="padding: 8px 10px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 4px; font-size: 11px; margin-bottom: 12px;"></div>

                <div class="cust-form-row">
                    <div class="cust-form-group">
                        <label class="cust-form-label" for="verifyStockQty">Keep in Stock Qty <span class="req">*</span></label>
                        <input type="number" step="0.0001" min="0" class="cust-form-input" id="verifyStockQty" required>
                    </div>
                    <div class="cust-form-group">
                        <label class="cust-form-label" for="verifyScrapQty">Scrap Qty</label>
                        <input type="number" step="0.0001" min="0" class="cust-form-input" id="verifyScrapQty" value="0">
                    </div>
                </div>

                <div class="cust-form-group full-width" style="margin-top: 8px;">
                    <label class="cust-form-label" for="verifyScrapReason">Scrap Reason (if any)</label>
                    <input type="text" class="cust-form-input" id="verifyScrapReason" placeholder="e.g. Feeder damage / Bent leads / Moisture">
                </div>
            </form>

            <div class="cust-drawer-footer">
                <button type="button" class="cust-btn cust-btn-secondary" id="cancelVerifyModalBtn">Cancel</button>
                <button type="submit" form="verifyMrnForm" class="cust-btn cust-btn-primary" id="confirmVerifyBtn">Confirm &amp; Update Stock</button>
            </div>
        </div>
    </div>

<?php include_once 'viros_includes/viros_footer.php'; ?>
