<?php
$page_title = "Packing Station";
$extra_css  = ['viros_css/viros_customers.css'];
$extra_js   = ['viros_js/viros_packing.js'];

require_once 'viros_config/viros_db.php';

// Ensure ve_packing_lots table exists
sqlsrv_query($conn, "
IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 've_packing_lots')
BEGIN
    CREATE TABLE [dbo].[ve_packing_lots] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [pack_no] VARCHAR(40) NOT NULL,
        [pack_date] DATE NOT NULL,
        [pdi_id] INT NOT NULL,
        [pdi_no] VARCHAR(40) NOT NULL,
        [req_id] INT NOT NULL,
        [req_no] VARCHAR(40) NOT NULL,
        [po_id] INT NULL,
        [po_number] VARCHAR(50) NULL,
        [part_number] VARCHAR(100) NOT NULL,
        [customer_code] VARCHAR(50) NOT NULL,
        [bin_code] VARCHAR(50) NOT NULL,
        [rack_code] VARCHAR(50) NULL,
        [packed_qty] DECIMAL(12,4) NOT NULL DEFAULT 0,
        [dispatched_qty] DECIMAL(12,4) NOT NULL DEFAULT 0,
        [fg_status] VARCHAR(30) DEFAULT 'in_fg_store',
        [remarks] NVARCHAR(500) NULL,
        [packed_by] VARCHAR(100) NULL,
        [created_at] DATETIME DEFAULT GETDATE()
    )
END
");

// 1. KPI Summary
$statSql = "
    SELECT 
        COUNT(*) AS total_lots,
        ISNULL(SUM(packed_qty), 0) AS total_packed,
        ISNULL(SUM(dispatched_qty), 0) AS total_disp
    FROM [dbo].[ve_packing_lots]
";
$statStmt = sqlsrv_query($conn, $statSql);
$stats = ($statStmt && $r = sqlsrv_fetch_array($statStmt, SQLSRV_FETCH_ASSOC)) ? $r : [
    'total_lots' => 0, 'total_packed' => 0, 'total_disp' => 0
];
$totalLots   = (int)($stats['total_lots'] ?? 0);
$totalPacked = (float)($stats['total_packed'] ?? 0);
$totalDisp   = (float)($stats['total_disp'] ?? 0);
$activeFg    = max(0, $totalPacked - $totalDisp);

// 2. Fetch Packing Lots Grouped by PDI (1 Row per PDI)
$pkSql = "
    SELECT
        pk.pdi_id,
        MAX(pk.pdi_no) AS pdi_no,
        MAX(pk.req_no) AS req_no,
        MAX(pk.po_number) AS po_number,
        MAX(pk.part_number) AS part_number,
        MAX(pk.customer_code) AS customer_code,
        MAX(c.customer_name) AS customer_name,
        CONVERT(VARCHAR(10), MAX(pk.pack_date), 120) AS pack_date_str,
        COUNT(*) AS bin_count,
        SUM(pk.packed_qty) AS total_packed,
        SUM(pk.dispatched_qty) AS total_dispatched,
        STRING_AGG(pk.bin_code, ', ') AS bin_codes
    FROM [dbo].[ve_packing_lots] pk
    LEFT JOIN [dbo].[ve_customers] c ON pk.customer_code = c.customer_code
    GROUP BY pk.pdi_id
    ORDER BY MAX(pk.id) DESC
";
$pkStmt = sqlsrv_query($conn, $pkSql);
$pkList = [];
while ($pkStmt && $row = sqlsrv_fetch_array($pkStmt, SQLSRV_FETCH_ASSOC)) {
    $pkList[] = $row;
}

// 3. Fetch Active Customers & Racks
$custSql = "SELECT customer_code, customer_name FROM [dbo].[ve_customers] WHERE account_status = 'active' ORDER BY customer_name ASC";
$custStmt = sqlsrv_query($conn, $custSql);
$customersList = [];
while ($custStmt && $cr = sqlsrv_fetch_array($custStmt, SQLSRV_FETCH_ASSOC)) {
    $customersList[] = $cr;
}

$rackSql = "SELECT rack_code, rack_name FROM [dbo].[ve_fg_racks] WHERE status = 'active' ORDER BY rack_code ASC";
$rackStmt = @sqlsrv_query($conn, $rackSql);
$racksList = [];
while ($rackStmt && $rr = sqlsrv_fetch_array($rackStmt, SQLSRV_FETCH_ASSOC)) {
    $racksList[] = $rr;
}

include_once 'viros_includes/viros_header.php';
?>

    <main class="erp-body">
        <div class="cust-page-container">

            <!-- 1. Top Action Bar -->
            <div class="cust-action-bar">
                <div class="cust-breadcrumb-wrap">
                    <a href="dashboard.php" class="cust-breadcrumb-link">Home</a>
                    <span class="cust-breadcrumb-separator">/</span>
                    <span class="cust-breadcrumb-link">Packing &amp; FG</span>
                    <span class="cust-breadcrumb-separator">/</span>
                    <span class="cust-breadcrumb-current">Packing Station</span>
                    <span class="cust-badge-count"><?= number_format($totalLots) ?> Packing Lots</span>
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

                    <button type="button" class="cust-btn cust-btn-secondary" id="exportBtn" title="Export Packing List to CSV">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                            <polyline points="7 10 12 15 17 10"></polyline>
                            <line x1="12" y1="15" x2="12" y2="3"></line>
                        </svg>
                        <span>Export CSV</span>
                    </button>

                    <button type="button" class="cust-btn cust-btn-primary" id="newPackBtn">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                            <path d="M3 7V5a2 2 0 0 1 2-2h2"></path>
                            <path d="M17 3h2a2 2 0 0 1 2 2v2"></path>
                            <path d="M21 17v2a2 2 0 0 1-2 2h-2"></path>
                            <path d="M7 21H5a2 2 0 0 1-2-2v-2"></path>
                            <line x1="7" y1="12" x2="17" y2="12"></line>
                        </svg>
                        <span>Scan PDI &amp; Pack FG</span>
                    </button>
                </div>
            </div>

            <!-- 2. KPI Summary Ribbon -->
            <div class="cust-stats-grid" style="grid-template-columns: repeat(4, 1fr);">
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Packing Lots</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($totalLots) ?></span>
                            <span class="cust-stat-badge badge-neutral">FG Labels</span>
                        </div>
                    </div>
                </div>
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Total Packed PCBs</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= rtrim(rtrim(number_format($totalPacked, 2, '.', ','), '0'), '.') ?></span>
                            <span class="cust-stat-badge badge-up">Packed</span>
                        </div>
                    </div>
                </div>
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">In FG Store</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value" style="color:#16a34a;"><?= rtrim(rtrim(number_format($activeFg, 2, '.', ','), '0'), '.') ?></span>
                            <span class="cust-stat-badge badge-up">Ready Dispatch</span>
                        </div>
                    </div>
                </div>
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Dispatched PCBs</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= rtrim(rtrim(number_format($totalDisp, 2, '.', ','), '0'), '.') ?></span>
                            <span class="cust-stat-badge badge-neutral">Delivered</span>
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
                        <input type="text" class="cust-search-input" id="packSearchInput" placeholder="Search Pack no, PDI, Job Card, BIN, part...">
                    </div>

                    <select class="cust-filter-select" id="customerFilter">
                        <option value="">All Customers</option>
                        <?php foreach ($customersList as $c): ?>
                            <option value="<?= strtolower(htmlspecialchars($c['customer_code'])) ?>"><?= htmlspecialchars($c['customer_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="cust-filter-right">
                    <button type="button" class="cust-btn cust-btn-secondary" id="resetFiltersBtn">Reset</button>
                </div>
            </div>

            <!-- 4. Packed FG Lots Table -->
            <div class="cust-table-card">
                <div class="cust-table-wrap">
                    <table class="cust-table" id="packTable">
                        <thead>
                            <tr>
                                <th>PDI &amp; Job Card</th>
                                <th>Part &amp; Customer</th>
                                <th>BINs Used</th>
                                <th>Total Packed</th>
                                <th>Status</th>
                                <th class="col-actions">Action</th>
                            </tr>
                        </thead>
                        <tbody id="packTableBody">
                            <?php if (empty($pkList)): ?>
                                <tr class="empty-state-row">
                                    <td colspan="6" style="text-align:center;padding:36px;color:#64748b;">
                                        No FG Packing Lots yet. Click <strong>"Scan PDI &amp; Pack FG"</strong> above after PDI Inspection passes.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($pkList as $pk):
                                    $totPk = (float)($pk['total_packed'] ?? 0);
                                    $totDp = (float)($pk['total_dispatched'] ?? 0);
                                    $st = ($totDp >= $totPk - 0.0001 && $totPk > 0) ? 'dispatched' : ($totDp > 0 ? 'partial_dispatched' : 'in_fg_store');
                                    $stBadge = $st === 'dispatched' ? 'badge-neutral' : 'badge-active';
                                    $stLabel = $st === 'dispatched' ? 'Dispatched' : ($st === 'partial_dispatched' ? 'Partial Disp' : 'In FG Store');
                                    $packJson = htmlspecialchars(json_encode([
                                        'pdi_no'        => $pk['pdi_no'],
                                        'req_no'        => $pk['req_no'],
                                        'po_number'     => $pk['po_number'] ?: '',
                                        'pack_date_str' => $pk['pack_date_str'],
                                        'part_number'   => $pk['part_number'],
                                        'customer'      => $pk['customer_name'] ?? $pk['customer_code'],
                                        'bin_count'     => (int)$pk['bin_count'],
                                        'bin_codes'     => $pk['bin_codes'],
                                        'total_packed'  => $totPk,
                                        'status'        => $stLabel
                                    ]), ENT_QUOTES, 'UTF-8');
                                ?>
                                <tr data-customer="<?= strtolower(htmlspecialchars($pk['customer_code'])) ?>" data-pack='<?= $packJson ?>'>
                                    <td>
                                        <span class="cust-badge" style="background:#f8fafc;border:1px solid #cbd5e1;font-family:monospace;font-size:10.5px;padding:1px 6px;font-weight:700;"><?= htmlspecialchars($pk['pdi_no']) ?></span>
                                        <div style="font-size:10px;color:#64748b;margin-top:2px;font-family:monospace;"><?= htmlspecialchars($pk['req_no']) ?><?= $pk['po_number'] ? ' &bull; ' . htmlspecialchars($pk['po_number']) : '' ?> &bull; <?= htmlspecialchars($pk['pack_date_str']) ?></div>
                                    </td>
                                    <td>
                                        <div style="font-family:monospace;font-weight:600;"><?= htmlspecialchars($pk['part_number']) ?></div>
                                        <div style="font-size:10px;color:#64748b;"><?= htmlspecialchars($pk['customer_name'] ?? $pk['customer_code']) ?></div>
                                    </td>
                                    <td>
                                        <span class="cust-badge" style="background:#eff6ff;border:1px solid #bfdbfe;color:#1e40af;font-size:10px;padding:1px 6px;font-weight:700;"><?= (int)$pk['bin_count'] ?> BIN(s)</span>
                                        <div style="font-size:10px;color:#64748b;font-family:monospace;margin-top:2px;"><?= htmlspecialchars($pk['bin_codes']) ?></div>
                                    </td>
                                    <td><strong><?= rtrim(rtrim(number_format($totPk, 4, '.', ''), '0'), '.') ?></strong> PCBs</td>
                                    <td><span class="cust-badge <?= $stBadge ?>"><span class="cust-badge-dot"></span> <?= $stLabel ?></span></td>
                                    <td style="text-align:right;">
                                        <div class="cust-actions-cell" style="justify-content:flex-end;">
                                            <button type="button" class="cust-row-btn btn-view-pack-group" data-pdi-id="<?= (int)$pk['pdi_id'] ?>" title="View All Packed BINs &amp; Print Labels">
                                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                                    <circle cx="12" cy="12" r="3"></circle>
                                                </svg>
                                            </button>
                                            <button type="button" class="cust-row-btn btn-print-pack-group" data-pdi-id="<?= (int)$pk['pdi_id'] ?>" title="Print Full A4 Packing List">
                                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <polyline points="6 9 6 2 18 2 18 9"></polyline>
                                                    <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path>
                                                    <rect x="6" y="14" width="12" height="8"></rect>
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

                <div class="cust-pagination-bar">
                    <span class="cust-page-info" id="paginationInfo">
                        Showing <strong><?= count($pkList) ?></strong> of <strong><?= count($pkList) ?></strong> Packing Lots
                    </span>
                </div>
            </div>

        </div>
    </main>

    <!-- Drawer: Scan PDI & Pack into BIN -->
    <div class="cust-drawer-overlay" id="packDrawerOverlay">
        <div class="cust-drawer" style="max-width: 700px; width: 95%;">
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group">
                    <span class="cust-drawer-title">FG Packing Station</span>
                </div>
                <button type="button" class="cust-drawer-close" id="closePackDrawerBtn">&times;</button>
            </div>

            <form id="packForm" class="cust-drawer-body cust-form-simple-body" style="padding-bottom:30px;">
                <div class="cust-form-block">
                    <div class="cust-form-block-header">Step 1: Scan PDI Certificate or Job Card Barcode</div>
                    <div style="display:flex;gap:8px;align-items:center;">
                        <input type="text" class="cust-form-input" id="packPdiScanInput" placeholder="Scan PDI No (e.g. PDI-001) or Req No and press Enter..." autocomplete="off" style="font-family:monospace;font-weight:600;flex:1;">
                        <button type="button" class="cust-btn cust-btn-primary" id="lookupPackPdiBtn" style="height:32px;padding:0 14px;">Lookup</button>
                    </div>
                    <div id="packScanBanner" style="display:none;margin-top:8px;padding:8px 10px;border-radius:4px;font-size:11px;border:1px solid;"></div>
                </div>

                <div id="packFormArea" style="display:none;">
                    <input type="hidden" id="packPdiId" name="pdi_id" value="">

                    <div class="cust-form-block">
                        <div class="cust-form-block-header">Step 2: Packing Header &amp; Multi-BIN / Rack Allocation</div>
                        <div class="cust-form-row" style="margin-bottom:10px;">
                            <div class="cust-form-group">
                                <label class="cust-form-label" for="packNo">Starting Packing Lot No</label>
                                <input type="text" class="cust-form-input" id="packNo" name="packNo" placeholder="PKG-001">
                            </div>
                            <div class="cust-form-group">
                                <label class="cust-form-label" for="packDate">Packing Date <span class="req">*</span></label>
                                <input type="date" class="cust-form-input" id="packDate" name="packDate" value="<?= date('Y-m-d') ?>" required>
                            </div>
                        </div>

                        <div style="display:flex;justify-content:space-between;align-items:center;margin:8px 0 6px 0;">
                            <div style="font-size:11px;font-weight:600;color:#0f172a;" id="packAllocSummary">Allocated: 0 / 0 PCBs</div>
                            <button type="button" class="cust-btn cust-btn-secondary" id="addPackRowBtn" style="height:24px;font-size:10.5px;padding:0 9px;">+ Add BIN / Rack</button>
                        </div>

                        <div style="border:1px solid #e2e8f0;border-radius:4px;margin-bottom:10px;">
                            <table class="cust-table" style="font-size:10.5px;">
                                <thead>
                                    <tr style="background:#f8fafc;">
                                        <th>BIN (Own / Customer) *</th>
                                        <th style="width:170px;">FG Rack Location</th>
                                        <th style="width:100px;">Qty (PCBs) *</th>
                                        <th style="width:32px;"></th>
                                    </tr>
                                </thead>
                                <tbody id="packSplitBody"></tbody>
                            </table>
                        </div>

                        <div class="cust-form-row">
                            <div class="cust-form-group full-width">
                                <label class="cust-form-label" for="packRemarks">Remarks</label>
                                <input type="text" class="cust-form-input" id="packRemarks" name="remarks" placeholder="ESD bag, bubble wrap, seal no...">
                            </div>
                        </div>
                    </div>
                </div>
            </form>

            <div class="cust-drawer-footer">
                <button type="button" class="cust-btn cust-btn-secondary" id="cancelPackDrawerBtn">Cancel</button>
                <button type="submit" form="packForm" class="cust-btn cust-btn-primary" id="savePackBtn" style="display:none;">Confirm &amp; Pack FG</button>
            </div>
        </div>
    </div>

    <!-- Drawer 2: View Packed BINs & Lots Details -->
    <div class="cust-drawer-overlay" id="viewPackDrawerOverlay">
        <div class="cust-drawer" style="max-width: 860px; width: 96%;">
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group">
                    <span class="cust-drawer-title" id="viewPackTitle">Packing Lot Details</span>
                </div>
                <button type="button" class="cust-drawer-close" id="closeViewPackBtn">&times;</button>
            </div>
            <div class="cust-drawer-body cust-view-simple-body" id="viewPackBody"></div>
            <div class="cust-drawer-footer">
                <button type="button" class="cust-btn cust-btn-secondary" id="printPackGroupFromViewBtn">
                    <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <polyline points="6 9 6 2 18 2 18 9"></polyline>
                        <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path>
                        <rect x="6" y="14" width="12" height="8"></rect>
                    </svg>
                    <span>Print A4 Packing List</span>
                </button>
                <button type="button" class="cust-btn cust-btn-secondary" id="closeViewPackFooterBtn">Close</button>
            </div>
        </div>
    </div>

    <script>
        window.VIROS_RACKS_LIST = <?= json_encode($racksList) ?>;
    </script>

<?php include_once 'viros_includes/viros_footer.php'; ?>
