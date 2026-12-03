<?php
$page_title = "Returnable Gate Pass";
$extra_css  = ['viros_css/viros_customers.css'];

require_once 'viros_config/viros_db.php';

// Ensure Gate Pass tables exist on first load
sqlsrv_query($conn, "
IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 've_gate_passes')
BEGIN
    CREATE TABLE [dbo].[ve_gate_passes] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [gp_type] VARCHAR(10) NOT NULL,
        [gp_no] VARCHAR(40) NOT NULL,
        [gp_date] DATE NOT NULL,
        [expected_return_date] DATE NULL,
        [party_name] NVARCHAR(150) NOT NULL,
        [party_address] NVARCHAR(300) NULL,
        [party_gstin] VARCHAR(30) NULL,
        [purpose] VARCHAR(100) NULL,
        [vehicle_no] VARCHAR(50) NULL,
        [carrier_name] VARCHAR(120) NULL,
        [gp_status] VARCHAR(30) DEFAULT 'out',
        [remarks] NVARCHAR(500) NULL,
        [created_by] VARCHAR(100) NULL,
        [created_at] DATETIME DEFAULT GETDATE()
    )
END
");

sqlsrv_query($conn, "
IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 've_gate_pass_items')
BEGIN
    CREATE TABLE [dbo].[ve_gate_pass_items] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [gp_id] INT NOT NULL,
        [item_name] NVARCHAR(150) NOT NULL,
        [item_code] VARCHAR(60) NULL,
        [uom] VARCHAR(20) DEFAULT 'NOS',
        [out_qty] DECIMAL(12,4) NOT NULL DEFAULT 0,
        [returned_qty] DECIMAL(12,4) NOT NULL DEFAULT 0,
        [remarks] NVARCHAR(250) NULL
    )
END
");

// 1. KPI Summary
$totalRgp = 0; $openRgp = 0; $overdueRgp = 0; $returnedRgp = 0;
$k1 = sqlsrv_query($conn, "
    SELECT COUNT(*) AS total_cnt,
           SUM(CASE WHEN gp_status IN ('out', 'partial_returned') THEN 1 ELSE 0 END) AS open_cnt,
           SUM(CASE WHEN gp_status IN ('out', 'partial_returned') AND expected_return_date IS NOT NULL AND expected_return_date < CAST(GETDATE() AS DATE) THEN 1 ELSE 0 END) AS overdue_cnt,
           SUM(CASE WHEN gp_status = 'returned' THEN 1 ELSE 0 END) AS ret_cnt
    FROM [dbo].[ve_gate_passes]
    WHERE gp_type = 'RGP'
");
if ($k1 && $r = sqlsrv_fetch_array($k1, SQLSRV_FETCH_ASSOC)) {
    $totalRgp    = (int)$r['total_cnt'];
    $openRgp     = (int)$r['open_cnt'];
    $overdueRgp  = (int)$r['overdue_cnt'];
    $returnedRgp = (int)$r['ret_cnt'];
}

// 2. RGP List
$rgpSql = "
    SELECT gp.*,
           CONVERT(VARCHAR(10), gp.gp_date, 120) AS gp_date_str,
           CONVERT(VARCHAR(10), gp.expected_return_date, 120) AS exp_ret_str,
           (SELECT COUNT(*) FROM [dbo].[ve_gate_pass_items] gi WHERE gi.gp_id = gp.id) AS item_count,
           (SELECT ISNULL(SUM(gi.out_qty), 0) FROM [dbo].[ve_gate_pass_items] gi WHERE gi.gp_id = gp.id) AS total_out,
           (SELECT ISNULL(SUM(gi.returned_qty), 0) FROM [dbo].[ve_gate_pass_items] gi WHERE gi.gp_id = gp.id) AS total_ret
    FROM [dbo].[ve_gate_passes] gp
    WHERE gp.gp_type = 'RGP'
    ORDER BY gp.id DESC
";
$rgpStmt = sqlsrv_query($conn, $rgpSql);
$rgpList = [];
while ($rgpStmt && $row = sqlsrv_fetch_array($rgpStmt, SQLSRV_FETCH_ASSOC)) {
    $rgpList[] = $row;
}

// 3. Active Customers (optional quick-select for Party)
$custStmt = sqlsrv_query($conn, "SELECT customer_code, customer_name, gstin, address_line1, city, state, pincode FROM [dbo].[ve_customers] WHERE account_status = 'active' ORDER BY customer_name ASC");
$customersList = [];
while ($custStmt && $cr = sqlsrv_fetch_array($custStmt, SQLSRV_FETCH_ASSOC)) {
    $customersList[] = $cr;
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
                    <span class="cust-breadcrumb-link">Dispatch</span>
                    <span class="cust-breadcrumb-separator">/</span>
                    <span class="cust-breadcrumb-current">RGP (Returnable Gate Pass)</span>
                    <span class="cust-badge-count"><?= number_format($totalRgp) ?> Passes</span>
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
                    <button type="button" class="cust-btn cust-btn-secondary" id="exportBtn" title="Export RGPs to CSV">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                            <polyline points="7 10 12 15 17 10"></polyline>
                            <line x1="12" y1="15" x2="12" y2="3"></line>
                        </svg>
                        <span>Export CSV</span>
                    </button>
                    <button type="button" class="cust-btn cust-btn-primary" id="openCreateRgpBtn">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                            <line x1="12" y1="5" x2="12" y2="19"></line>
                            <line x1="5" y1="12" x2="19" y2="12"></line>
                        </svg>
                        <span>Create RGP</span>
                    </button>
                </div>
            </div>

            <!-- 2. KPI Summary Ribbon -->
            <div class="cust-stats-grid" style="grid-template-columns: repeat(4, 1fr);">
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Total RGPs</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($totalRgp) ?></span>
                            <span class="cust-stat-badge badge-neutral">All Time</span>
                        </div>
                    </div>
                </div>
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Open / Out</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value" style="color:#d97706;"><?= number_format($openRgp) ?></span>
                            <span class="cust-stat-badge badge-neutral">Pending Return</span>
                        </div>
                    </div>
                </div>
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Overdue Returns</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value" style="color:#dc2626;"><?= number_format($overdueRgp) ?></span>
                            <span class="cust-stat-badge badge-neutral">Follow Up</span>
                        </div>
                    </div>
                </div>
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Fully Returned</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value" style="color:#16a34a;"><?= number_format($returnedRgp) ?></span>
                            <span class="cust-stat-badge badge-up">Closed</span>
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
                                <circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                            </svg>
                        </span>
                        <input type="text" class="cust-search-input" id="rgpSearchInput" placeholder="Search RGP No, Party, Purpose, Vehicle...">
                    </div>
                    <select class="cust-filter-select" id="statusFilter">
                        <option value="">All Status</option>
                        <option value="out">Out (Pending)</option>
                        <option value="partial_returned">Partial Returned</option>
                        <option value="returned">Returned</option>
                    </select>
                </div>
                <div class="cust-filter-right">
                    <button type="button" class="cust-btn cust-btn-secondary" id="resetFiltersBtn">Reset</button>
                </div>
            </div>

            <!-- 4. RGP Table (Single-Line Rows) -->
            <div class="cust-table-card">
                <div class="cust-table-wrap">
                    <table class="cust-table" id="rgpTable">
                        <thead>
                            <tr>
                                <th>RGP No</th>
                                <th>Date</th>
                                <th>Party / Vendor</th>
                                <th>Purpose</th>
                                <th>Items</th>
                                <th>Out Qty</th>
                                <th>Returned Qty</th>
                                <th>Expected Return</th>
                                <th>Status</th>
                                <th class="col-actions">Action</th>
                            </tr>
                        </thead>
                        <tbody id="rgpTableBody">
                            <?php if (empty($rgpList)): ?>
                                <tr class="empty-state-row">
                                    <td colspan="10" style="text-align:center;padding:36px;color:#64748b;">
                                        No Returnable Gate Passes found. Click <strong>Create RGP</strong> to issue one.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($rgpList as $g):
                                    $st = $g['gp_status'] ?? 'out';
                                    $badgeCls = $st === 'returned' ? 'badge-active' : ($st === 'partial_returned' ? 'badge-neutral' : 'badge-on-hold');
                                    $stLabel = $st === 'returned' ? 'Returned' : ($st === 'partial_returned' ? 'Partial' : 'Out');
                                    $rgpJson = htmlspecialchars(json_encode([
                                        'gp_no'       => $g['gp_no'],
                                        'gp_date_str' => $g['gp_date_str'],
                                        'party_name'  => $g['party_name'],
                                        'purpose'     => $g['purpose'] ?: '',
                                        'item_count'  => (int)$g['item_count'],
                                        'total_out'   => (float)$g['total_out'],
                                        'total_ret'   => (float)$g['total_ret'],
                                        'exp_ret_str' => $g['exp_ret_str'] ?: '',
                                        'status'      => $stLabel
                                    ]), ENT_QUOTES, 'UTF-8');
                                ?>
                                <tr data-status="<?= htmlspecialchars($st) ?>" data-rgp='<?= $rgpJson ?>'>
                                    <td style="white-space:nowrap;font-family:monospace;font-weight:700;"><?= htmlspecialchars($g['gp_no']) ?></td>
                                    <td style="white-space:nowrap;color:#64748b;"><?= htmlspecialchars($g['gp_date_str']) ?></td>
                                    <td style="white-space:nowrap;font-weight:500;"><?= htmlspecialchars($g['party_name']) ?></td>
                                    <td style="white-space:nowrap;color:#475569;"><?= htmlspecialchars($g['purpose'] ?: '-') ?></td>
                                    <td style="white-space:nowrap;"><?= (int)$g['item_count'] ?></td>
                                    <td style="white-space:nowrap;font-weight:700;"><?= rtrim(rtrim(number_format((float)$g['total_out'], 4, '.', ''), '0'), '.') ?></td>
                                    <td style="white-space:nowrap;font-weight:700;color:#16a34a;"><?= rtrim(rtrim(number_format((float)$g['total_ret'], 4, '.', ''), '0'), '.') ?></td>
                                    <td style="white-space:nowrap;color:#64748b;"><?= htmlspecialchars($g['exp_ret_str'] ?: '-') ?></td>
                                    <td style="white-space:nowrap;"><span class="cust-badge <?= $badgeCls ?>"><span class="cust-badge-dot"></span> <?= $stLabel ?></span></td>
                                    <td style="text-align:right;white-space:nowrap;">
                                        <button type="button" class="cust-row-btn btn-view-gp" data-id="<?= (int)$g['id'] ?>" title="View RGP Details">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle>
                                            </svg>
                                        </button>
                                        <?php if ($st !== 'returned'): ?>
                                        <button type="button" class="cust-row-btn btn-ret-gp" data-id="<?= (int)$g['id'] ?>" title="Receive Returned Items">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <polyline points="9 14 4 9 9 4"></polyline><path d="M20 20v-7a4 4 0 0 0-4-4H4"></path>
                                            </svg>
                                        </button>
                                        <?php endif; ?>
                                        <button type="button" class="cust-row-btn btn-print-gp" data-id="<?= (int)$g['id'] ?>" title="Print A4 RGP">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <polyline points="6 9 6 2 18 2 18 9"></polyline>
                                                <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path>
                                                <rect x="6" y="14" width="12" height="8"></rect>
                                            </svg>
                                        </button>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <div class="cust-pagination-bar">
                    <span class="cust-page-info" id="paginationInfo">Showing <strong><?= count($rgpList) ?></strong> of <strong><?= count($rgpList) ?></strong> RGPs</span>
                </div>
            </div>

        </div>
    </main>

    <!-- Create RGP Drawer -->
    <div class="cust-drawer-overlay" id="rgpDrawerOverlay">
        <div class="cust-drawer" style="max-width: 760px; width: 96%;">
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group"><span class="cust-drawer-title">Create Returnable Gate Pass (RGP)</span></div>
                <button type="button" class="cust-drawer-close" id="closeRgpDrawerBtn">&times;</button>
            </div>
            <div class="cust-drawer-body cust-form-simple-body">
                <div class="cust-form-block">
                    <div class="cust-form-block-header">Gate Pass &amp; Party Details</div>
                    <div class="cust-form-row" style="margin-bottom:10px;">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="rgpNoInput">RGP Number <span class="req">*</span></label>
                            <input type="text" class="cust-form-input" id="rgpNoInput" style="font-family:monospace;font-weight:700;" readonly>
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="rgpDateInput">Issue Date <span class="req">*</span></label>
                            <input type="date" class="cust-form-input" id="rgpDateInput" value="<?= date('Y-m-d') ?>">
                        </div>
                    </div>
                    <div class="cust-form-row" style="margin-bottom:10px;">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="rgpCustomerSelect">Customer <span class="req">*</span></label>
                            <select class="cust-form-select" id="rgpCustomerSelect">
                                <option value="">Select Customer...</option>
                                <?php foreach ($customersList as $c):
                                    $addrParts = array_filter([$c['address_line1'] ?? '', $c['city'] ?? '', $c['state'] ?? '', $c['pincode'] ?? '']);
                                ?>
                                    <option value="<?= htmlspecialchars($c['customer_code']) ?>"
                                            data-name="<?= htmlspecialchars($c['customer_name']) ?>"
                                            data-addr="<?= htmlspecialchars(implode(', ', $addrParts)) ?>"
                                            data-gstin="<?= htmlspecialchars($c['gstin'] ?? '') ?>">
                                        <?= htmlspecialchars($c['customer_name']) ?> (<?= htmlspecialchars($c['customer_code']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="rgpExpRetInput">Expected Return Date</label>
                            <input type="date" class="cust-form-input" id="rgpExpRetInput" value="<?= date('Y-m-d', strtotime('+7 days')) ?>">
                        </div>
                    </div>
                    <div class="cust-form-row">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="rgpPurposeSelect">Purpose</label>
                            <select class="cust-form-select" id="rgpPurposeSelect">
                                <option value="Calibration">Calibration</option>
                                <option value="Repair / Servicing">Repair / Servicing</option>
                                <option value="Job Work / Processing">Job Work / Processing</option>
                                <option value="Testing / Demo">Testing / Demo</option>
                                <option value="Other">Other</option>
                            </select>
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="rgpVehicleInput">Vehicle / Carrier</label>
                            <input type="text" class="cust-form-input" id="rgpVehicleInput" placeholder="Vehicle No / Hand Carry">
                        </div>
                    </div>
                    <input type="hidden" id="rgpPartyInput" value="">
                    <input type="hidden" id="rgpAddrInput" value="">
                    <input type="hidden" id="rgpGstinInput" value="">
                </div>

                <div class="cust-form-block">
                    <div class="cust-form-block-header">Select FG Store Packed Lots for RGP</div>
                    <div id="fgLotsContainer" style="border:1px solid #e2e8f0;border-radius:6px;overflow-x:auto;max-height:260px;">
                        <div style="padding:20px;text-align:center;color:#64748b;font-size:11.5px;">Select a Customer above to load available FG Store BINs &amp; Lots.</div>
                    </div>
                </div>

                <div class="cust-form-block">
                    <div class="cust-form-group full-width">
                        <label class="cust-form-label" for="rgpRemarksInput">General Remarks</label>
                        <input type="text" class="cust-form-input" id="rgpRemarksInput" placeholder="Gate security / handling notes...">
                    </div>
                </div>
            </div>
            <div class="cust-drawer-footer">
                <span id="rgpSelectedSummary" style="margin-right:auto;font-size:11.5px;font-weight:700;color:#16a34a;">Selected: 0 PCBs</span>
                <button type="button" class="cust-btn cust-btn-secondary" id="cancelRgpDrawerBtn">Cancel</button>
                <button type="button" class="cust-btn cust-btn-primary" id="saveRgpBtn">Generate RGP</button>
            </div>
        </div>
    </div>

    <!-- View / Receive Return Modal -->
    <div class="cust-drawer-overlay" id="viewGpOverlay">
        <div class="cust-drawer" style="max-width: 720px; width: 95%;">
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group"><span class="cust-drawer-title" id="viewGpTitle">RGP Details</span></div>
                <button type="button" class="cust-drawer-close" id="closeViewGpBtn">&times;</button>
            </div>
            <div class="cust-drawer-body cust-form-simple-body" id="viewGpBody"></div>
            <div class="cust-drawer-footer">
                <button type="button" class="cust-btn cust-btn-secondary" id="closeViewGpFooterBtn">Close</button>
                <button type="button" class="cust-btn cust-btn-primary" id="saveReturnBtn" style="display:none;">Confirm Return Receipt</button>
                <button type="button" class="cust-btn cust-btn-primary" id="printViewGpBtn">Print A4 RGP</button>
            </div>
        </div>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function () {
        const drawer = document.getElementById('rgpDrawerOverlay');
        const viewOv = document.getElementById('viewGpOverlay');
        const lotsBox = document.getElementById('fgLotsContainer');
        const summaryEl = document.getElementById('rgpSelectedSummary');
        const searchIn = document.getElementById('rgpSearchInput');
        const stFilter = document.getElementById('statusFilter');
        const tableBody = document.getElementById('rgpTableBody');
        const pageInfo = document.getElementById('paginationInfo');
        let activeGpId = 0;

        function toast(m, t = 'success') { if (typeof showToast === 'function') showToast(m, t); }

        const custSel = document.getElementById('rgpCustomerSelect');

        function updateSummary() {
            let total = 0;
            lotsBox.querySelectorAll('.lot-chk:checked').forEach(chk => {
                total += parseFloat(chk.closest('tr').querySelector('.lot-qty-in')?.value || 0);
            });
            if (summaryEl) summaryEl.textContent = `Selected: ${Number(total.toFixed(4))} PCBs`;
        }

        function openDrawer() {
            fetch('viros_api/viros_gate_pass.php?action=next_code&type=RGP')
                .then(r => r.json()).then(res => { if (res.status) document.getElementById('rgpNoInput').value = res.next_code; });
            if (custSel) custSel.value = '';
            ['rgpPartyInput','rgpVehicleInput','rgpAddrInput','rgpGstinInput','rgpRemarksInput'].forEach(id => document.getElementById(id).value = '');
            lotsBox.innerHTML = '<div style="padding:20px;text-align:center;color:#64748b;font-size:11.5px;">Select a Customer above to load available FG Store BINs &amp; Lots.</div>';
            if (summaryEl) summaryEl.textContent = 'Selected: 0 PCBs';
            if (window.VirosDropdown) window.VirosDropdown.sync(drawer);
            drawer.classList.add('open'); document.body.style.overflow = 'hidden';
        }

        custSel?.addEventListener('change', function () {
            const opt = this.options[this.selectedIndex];
            if (!this.value || !opt) {
                document.getElementById('rgpPartyInput').value = '';
                document.getElementById('rgpAddrInput').value  = '';
                document.getElementById('rgpGstinInput').value = '';
                lotsBox.innerHTML = '<div style="padding:20px;text-align:center;color:#64748b;font-size:11.5px;">Select a Customer above to load available FG Store BINs &amp; Lots.</div>';
                updateSummary();
                return;
            }
            document.getElementById('rgpPartyInput').value = opt.dataset.name || '';
            document.getElementById('rgpAddrInput').value  = opt.dataset.addr || '';
            document.getElementById('rgpGstinInput').value = opt.dataset.gstin || '';

            lotsBox.innerHTML = '<div style="padding:20px;text-align:center;color:#64748b;font-size:11.5px;">Loading FG Store Lots...</div>';
            fetch(`viros_api/viros_dispatch.php?action=get_fg_lots&customer_code=${encodeURIComponent(this.value)}`)
                .then(r => r.json())
                .then(res => {
                    const lots = res.data || [];
                    if (!lots.length) {
                        lotsBox.innerHTML = '<div style="padding:20px;text-align:center;color:#b91c1c;font-size:11.5px;">No ready FG Store lots found for this customer.</div>';
                        updateSummary();
                        return;
                    }
                    let html = `<table class="cust-table" style="font-size:11px;">
                        <thead><tr>
                            <th style="width:28px;"></th>
                            <th>Pack Lot</th>
                            <th>Part No</th>
                            <th>BIN Code</th>
                            <th>BIN Type</th>
                            <th>Rack</th>
                            <th>Avail Qty</th>
                            <th>RGP Qty</th>
                            <th>Send BIN?</th>
                        </tr></thead><tbody>`;
                    lots.forEach(l => {
                        const av = parseFloat(l.avail_qty || 0);
                        html += `<tr data-pack-id="${l.id}">
                            <td><input type="checkbox" class="lot-chk" checked></td>
                            <td style="font-family:monospace;font-weight:700;white-space:nowrap;">${l.pack_no}</td>
                            <td style="font-family:monospace;white-space:nowrap;">${l.part_number}</td>
                            <td style="font-family:monospace;font-weight:600;color:#1e40af;white-space:nowrap;">${l.bin_code || '-'}</td>
                            <td style="white-space:nowrap;">${l.bin_type || '-'}</td>
                            <td style="font-family:monospace;white-space:nowrap;">${l.rack_code || '-'}</td>
                            <td style="font-weight:700;color:#16a34a;white-space:nowrap;">${av}</td>
                            <td><input type="number" class="cust-form-input lot-qty-in" value="${av}" min="1" max="${av}" step="1" style="width:76px;height:26px;font-size:11px;padding:2px 6px;"></td>
                            <td style="text-align:center;"><input type="checkbox" class="lot-send-bin" checked title="Send BIN with goods (marks BIN At Customer)"></td>
                        </tr>`;
                    });
                    html += '</tbody></table>';
                    lotsBox.innerHTML = html;
                    lotsBox.querySelectorAll('.lot-chk, .lot-qty-in').forEach(el => el.addEventListener('change', updateSummary));
                    lotsBox.querySelectorAll('.lot-qty-in').forEach(el => el.addEventListener('input', updateSummary));
                    updateSummary();
                });
        });
        function closeDrawer() { drawer.classList.remove('open'); document.body.style.overflow = ''; }

        document.getElementById('openCreateRgpBtn')?.addEventListener('click', openDrawer);
        document.getElementById('closeRgpDrawerBtn')?.addEventListener('click', closeDrawer);
        document.getElementById('cancelRgpDrawerBtn')?.addEventListener('click', closeDrawer);
        drawer?.addEventListener('click', e => { if (e.target === drawer) closeDrawer(); });

        document.getElementById('saveRgpBtn')?.addEventListener('click', function () {
            const party = document.getElementById('rgpPartyInput').value.trim();
            if (!party || !custSel.value) { toast('Please select a Customer.', 'error'); return; }
            const items = [];
            lotsBox.querySelectorAll('.lot-chk:checked').forEach(chk => {
                const tr = chk.closest('tr');
                const qty = parseFloat(tr.querySelector('.lot-qty-in')?.value || 0);
                const sendBin = tr.querySelector('.lot-send-bin')?.checked ? 1 : 0;
                if (qty > 0) items.push({ pack_id: tr.dataset.packId, out_qty: qty, send_bin: sendBin });
            });
            if (!items.length) { toast('Please select at least one FG Lot with valid quantity.', 'error'); return; }

            const fd = new FormData();
            fd.append('gp_type', 'RGP');
            fd.append('gp_no', document.getElementById('rgpNoInput').value);
            fd.append('gp_date', document.getElementById('rgpDateInput').value);
            fd.append('expected_return_date', document.getElementById('rgpExpRetInput').value);
            fd.append('customer_code', custSel.value);
            fd.append('party_name', party);
            fd.append('party_address', document.getElementById('rgpAddrInput').value);
            fd.append('party_gstin', document.getElementById('rgpGstinInput').value);
            fd.append('purpose', document.getElementById('rgpPurposeSelect').value);
            fd.append('vehicle_no', document.getElementById('rgpVehicleInput').value);
            fd.append('remarks', document.getElementById('rgpRemarksInput').value);
            fd.append('items_json', JSON.stringify(items));

            this.disabled = true;
            fetch('viros_api/viros_gate_pass.php?action=save_gp', { method: 'POST', body: fd })
                .then(r => r.json()).then(res => {
                    this.disabled = false;
                    if (res.status) { toast(res.message, 'success'); closeDrawer(); setTimeout(() => location.reload(), 550); }
                    else toast(res.message || 'Failed to save RGP.', 'error');
                }).catch(() => { this.disabled = false; toast('Network error.', 'error'); });
        });

        function openGpModal(id, receiveMode = false) {
            activeGpId = id;
            const retBtn = document.getElementById('saveReturnBtn');
            const prtBtn = document.getElementById('printViewGpBtn');
            retBtn.style.display = receiveMode ? 'inline-flex' : 'none';
            prtBtn.style.display = receiveMode ? 'none' : 'inline-flex';
            document.getElementById('viewGpBody').innerHTML = '<div style="padding:24px;text-align:center;color:#64748b;">Loading...</div>';
            viewOv.classList.add('open'); document.body.style.overflow = 'hidden';

            fetch(`viros_api/viros_gate_pass.php?action=get_detail&id=${id}`)
                .then(r => r.json()).then(res => {
                    if (!res.status) return;
                    const h = res.header, items = res.items || [];
                    document.getElementById('viewGpTitle').textContent = (receiveMode ? 'Receive Return — ' : 'RGP Details — ') + h.gp_no;
                    const rows = items.map((it, i) => {
                        const out = parseFloat(it.out_qty), ret = parseFloat(it.returned_qty), pend = Math.max(0, out - ret);
                        return `<tr data-item-id="${it.id}">
                            <td>${i + 1}</td>
                            <td style="font-weight:600;">${it.item_name}</td>
                            <td style="font-family:monospace;">${it.item_code || '-'}</td>
                            <td>${it.uom}</td>
                            <td style="font-weight:700;">${out}</td>
                            <td style="color:#16a34a;font-weight:700;">${ret}</td>
                            ${receiveMode ? `<td><input type="number" class="cust-form-input rgp-rec-in" value="${pend}" min="0" max="${pend}" step="any" style="width:76px;height:26px;font-size:11px;" ${pend <= 0 ? 'disabled' : ''}></td>` : `<td>${it.remarks || '-'}</td>`}
                        </tr>`;
                    }).join('');
                    document.getElementById('viewGpBody').innerHTML = `
                        <div class="cust-form-block">
                            <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:10px;font-size:11.5px;">
                                <div><span style="color:#64748b;">RGP No:</span><br><strong>${h.gp_no}</strong></div>
                                <div><span style="color:#64748b;">Issue Date:</span><br><strong>${h.gp_date_str}</strong></div>
                                <div><span style="color:#64748b;">Expected Return:</span><br><strong>${h.exp_ret_str || '-'}</strong></div>
                                <div><span style="color:#64748b;">Party / Vendor:</span><br><strong>${h.party_name}</strong></div>
                                <div><span style="color:#64748b;">Purpose:</span><br><strong>${h.purpose || '-'}</strong></div>
                                <div><span style="color:#64748b;">Vehicle:</span><br><strong>${h.vehicle_no || '-'}</strong></div>
                            </div>
                        </div>
                        <div class="cust-form-block">
                            <div class="cust-form-block-header">Items</div>
                            <table class="cust-table" style="font-size:11px;">
                                <thead><tr><th>#</th><th>Item</th><th>Code</th><th>UOM</th><th>Out</th><th>Returned</th><th>${receiveMode ? 'Receive Now' : 'Remarks'}</th></tr></thead>
                                <tbody id="rgpModalItemsBody">${rows}</tbody>
                            </table>
                        </div>`;
                });
        }

        document.getElementById('saveReturnBtn')?.addEventListener('click', function () {
            const retItems = [];
            document.querySelectorAll('#rgpModalItemsBody tr').forEach(tr => {
                const v = parseFloat(tr.querySelector('.rgp-rec-in')?.value || 0);
                if (v > 0) retItems.push({ item_id: tr.dataset.itemId, receive_qty: v });
            });
            if (!retItems.length) { toast('Enter return quantity > 0.', 'error'); return; }
            const fd = new FormData();
            fd.append('gp_id', activeGpId);
            fd.append('items_json', JSON.stringify(retItems));
            fetch('viros_api/viros_gate_pass.php?action=receive_return', { method: 'POST', body: fd })
                .then(r => r.json()).then(res => {
                    if (res.status) { toast(res.message, 'success'); viewOv.classList.remove('open'); setTimeout(() => location.reload(), 550); }
                    else toast(res.message || 'Return failed.', 'error');
                });
        });

        function printGpA4(id) {
            fetch(`viros_api/viros_gate_pass.php?action=get_detail&id=${id}`)
                .then(r => r.json()).then(res => {
                    if (!res.status) return;
                    const h = res.header, items = res.items || [];
                    const logoUrl = new URL('viros_images/viros_logo.png', window.location.href).href;
                    const rowsHtml = items.map((it, i) => `
                        <tr style="${i % 2 === 1 ? 'background:#f8fafc;' : ''}">
                            <td style="text-align:center;">${i + 1}</td>
                            <td><strong>${it.item_name}</strong></td>
                            <td style="font-family:monospace;">${it.item_code || '-'}</td>
                            <td style="text-align:center;">${it.uom}</td>
                            <td style="text-align:right;font-weight:700;">${parseFloat(it.out_qty)}</td>
                            <td>${it.remarks || '-'}</td>
                        </tr>`).join('');
                    const w = window.open('', '_blank', 'width=940,height=760');
                    w.document.write(`<!DOCTYPE html><html><head><title>RGP - ${h.gp_no}</title>
                        <style>
                            @page { size: A4; margin: 10mm; } * { box-sizing: border-box; }
                            body { font-family: Arial, sans-serif; color: #0f172a; font-size: 11.5px; margin: 0; padding: 12px; }
                            .a4-sheet { border: 1.5px solid #1e293b; width: 100%; }
                            table { width: 100%; border-collapse: collapse; }
                            .hdr-tbl td { border-bottom: 1.5px solid #1e293b; padding: 10px 12px; vertical-align: middle; }
                            .mfg-wrap { display: flex; align-items: center; gap: 12px; }
                            .mfg-logo { height: 44px; width: auto; object-fit: contain; }
                            .mfg-name { font-size: 16px; font-weight: 800; }
                            .doc-badge { display: inline-block; background: #0f172a; color: #fff; font-size: 12.5px; font-weight: 800; padding: 4px 10px; }
                            .meta-tbl td { border: 1px solid #94a3b8; padding: 7px 10px; vertical-align: top; width: 50%; line-height: 1.45; }
                            .meta-lbl { font-size: 10px; font-weight: 700; text-transform: uppercase; color: #475569; background: #f1f5f9; border-bottom: 1px solid #cbd5e1; padding: 4px 10px; margin: -7px -10px 6px -10px; }
                            .items-tbl th, .items-tbl td { border: 1px solid #94a3b8; padding: 7px 8px; }
                            .items-tbl th { background: #e2e8f0; text-align: left; font-size: 11px; font-weight: 700; text-transform: uppercase; }
                            .decl-cell { border-top: 1px solid #94a3b8; border-bottom: 1px solid #94a3b8; padding: 8px 10px; font-size: 10.5px; background: #fafafa; }
                            .sign-tbl td { border-right: 1px solid #94a3b8; padding: 44px 10px 8px 10px; text-align: center; font-size: 11px; font-weight: 700; width: 33.33%; vertical-align: bottom; }
                            .sign-tbl td:last-child { border-right: none; }
                        </style></head><body>
                        <div class="a4-sheet">
                            <table class="hdr-tbl"><tr>
                                <td style="width:62%;"><div class="mfg-wrap"><img src="${logoUrl}" class="mfg-logo" onerror="this.style.display='none'"><div><div class="mfg-name">IntegralEMS</div><div style="font-size:10.5px;color:#475569;">PCB Assembly &amp; Electronics Manufacturing Services</div></div></div></td>
                                <td style="width:38%;text-align:right;border-left:1px solid #cbd5e1;"><div class="doc-badge">RETURNABLE GATE PASS (RGP)</div><div style="margin-top:6px;"><strong>RGP No:</strong> ${h.gp_no}</div><div><strong>Date:</strong> ${h.gp_date_str}</div></td>
                            </tr></table>
                            <table class="meta-tbl"><tr>
                                <td><div class="meta-lbl">Party / Vendor Details</div><strong>${h.party_name}</strong><br>Address: ${h.party_address || '-'}<br>GSTIN: ${h.party_gstin || '-'}</td>
                                <td><div class="meta-lbl">Movement &amp; Return Info</div>Purpose: <strong>${h.purpose || '-'}</strong><br>Expected Return: <strong>${h.exp_ret_str || '-'}</strong><br>Vehicle / Carrier: ${h.vehicle_no || '-'}</td>
                            </tr></table>
                            <table class="items-tbl">
                                <thead><tr><th style="width:36px;text-align:center;">Sl.</th><th>Item Description</th><th>Code / Serial</th><th style="text-align:center;">UOM</th><th style="text-align:right;">Qty Out</th><th>Remarks</th></tr></thead>
                                <tbody>${rowsHtml}</tbody>
                            </table>
                            <div class="decl-cell"><strong>Remarks:</strong> ${h.remarks || 'Material sent on returnable basis. Must be returned on or before Expected Return Date.'}</div>
                            <table class="sign-tbl"><tr><td>Receiver's Signature</td><td>Gate Security</td><td>For IntegralEMS<br><span style="font-weight:400;font-size:10px;color:#64748b;">Authorized Signatory</span></td></tr></table>
                        </div>
                        <script>window.onload = function(){ window.print(); };<\/script>
                    </body></html>`);
                    w.document.close();
                });
        }

        document.querySelectorAll('.btn-view-gp').forEach(b => b.addEventListener('click', () => openGpModal(b.dataset.id, false)));
        document.querySelectorAll('.btn-ret-gp').forEach(b => b.addEventListener('click', () => openGpModal(b.dataset.id, true)));
        document.querySelectorAll('.btn-print-gp').forEach(b => b.addEventListener('click', () => printGpA4(b.dataset.id)));
        document.getElementById('printViewGpBtn')?.addEventListener('click', () => { if (activeGpId) printGpA4(activeGpId); });
        document.getElementById('closeViewGpBtn')?.addEventListener('click', () => { viewOv.classList.remove('open'); document.body.style.overflow = ''; });
        document.getElementById('closeViewGpFooterBtn')?.addEventListener('click', () => { viewOv.classList.remove('open'); document.body.style.overflow = ''; });

        function filterRows() {
            const q = (searchIn?.value || '').trim().toLowerCase();
            const st = (stFilter?.value || '').trim().toLowerCase();
            const rows = Array.from(tableBody?.querySelectorAll('tr:not(.empty-state-row)') || []);
            let cnt = 0;
            rows.forEach(tr => {
                const ok = (!q || tr.textContent.toLowerCase().includes(q)) && (!st || tr.dataset.status === st);
                tr.style.display = ok ? '' : 'none';
                if (ok) cnt++;
            });
            if (pageInfo) pageInfo.innerHTML = `Showing <strong>${cnt}</strong> of <strong>${rows.length}</strong> RGPs`;
        }
        searchIn?.addEventListener('input', filterRows);
        stFilter?.addEventListener('change', filterRows);
        document.getElementById('resetFiltersBtn')?.addEventListener('click', () => {
            if (searchIn) searchIn.value = '';
            if (stFilter) stFilter.value = '';
            if (window.VirosDropdown) window.VirosDropdown.sync(document);
            filterRows();
        });

        document.getElementById('exportBtn')?.addEventListener('click', () => {
            const rows = Array.from(tableBody?.querySelectorAll('tr:not(.empty-state-row)') || []);
            const csv = [['RGP No', 'Date', 'Party Name', 'Purpose', 'Items', 'Out Qty', 'Returned Qty', 'Expected Return', 'Status']];
            rows.forEach(tr => {
                if (tr.style.display === 'none') return;
                const d = JSON.parse(tr.dataset.rgp || '{}');
                csv.push([
                    d.gp_no || '',
                    d.gp_date_str || '',
                    d.party_name || '',
                    d.purpose || '',
                    d.item_count || 0,
                    d.total_out || 0,
                    d.total_ret || 0,
                    d.exp_ret_str || '',
                    d.status || ''
                ]);
            });
            const content = '\uFEFF' + csv.map(r => r.map(c => `"${String(c).replace(/"/g, '""')}"`).join(',')).join('\r\n');
            const blob = new Blob([content], { type: 'text/csv;charset=utf-8;' });
            const link = document.createElement('a');
            link.href = URL.createObjectURL(blob);
            link.download = `viros_rgp_${new Date().toISOString().slice(0, 10)}.csv`;
            link.click();
        });
    });
    </script>

<?php include_once 'viros_includes/viros_footer.php'; ?>
