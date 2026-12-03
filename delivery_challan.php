<?php
$page_title = "Delivery Challan";
$extra_css  = ['viros_css/viros_customers.css'];

require_once 'viros_config/viros_db.php';

// Ensure tables exist on first load
sqlsrv_query($conn, "
IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 've_delivery_challans')
BEGIN
    CREATE TABLE [dbo].[ve_delivery_challans] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [dc_no] VARCHAR(40) NOT NULL,
        [dc_date] DATE NOT NULL,
        [customer_code] VARCHAR(50) NOT NULL,
        [vehicle_no] VARCHAR(50) NULL,
        [transporter_name] VARCHAR(120) NULL,
        [eway_bill_no] VARCHAR(60) NULL,
        [lr_no] VARCHAR(60) NULL,
        [total_qty] DECIMAL(12,4) NOT NULL DEFAULT 0,
        [total_bins] INT NOT NULL DEFAULT 0,
        [dispatch_status] VARCHAR(30) DEFAULT 'dispatched',
        [remarks] NVARCHAR(500) NULL,
        [dispatched_by] VARCHAR(100) NULL,
        [created_at] DATETIME DEFAULT GETDATE()
    )
END
");

sqlsrv_query($conn, "
IF COL_LENGTH('dbo.ve_delivery_challans', 'invoice_no') IS NULL
    ALTER TABLE [dbo].[ve_delivery_challans] ADD [invoice_no] VARCHAR(60) NULL;
");

sqlsrv_query($conn, "
IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 've_dc_items')
BEGIN
    CREATE TABLE [dbo].[ve_dc_items] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [dc_id] INT NOT NULL,
        [pack_id] INT NOT NULL,
        [pack_no] VARCHAR(40) NOT NULL,
        [pdi_no] VARCHAR(40) NULL,
        [req_no] VARCHAR(40) NULL,
        [po_number] VARCHAR(50) NULL,
        [part_number] VARCHAR(100) NOT NULL,
        [bin_code] VARCHAR(50) NULL,
        [send_bin_with_goods] TINYINT NOT NULL DEFAULT 1,
        [dispatch_qty] DECIMAL(12,4) NOT NULL DEFAULT 0
    )
END
");

sqlsrv_query($conn, "
IF COL_LENGTH('dbo.ve_delivery_challans', 'invoice_no') IS NULL
    ALTER TABLE [dbo].[ve_delivery_challans] ADD [invoice_no] VARCHAR(60) NULL;
");

// 1. KPI Summary
$totalDcs = 0; $todayDcs = 0; $totalPcbs = 0; $binsAtCust = 0;
$k1 = sqlsrv_query($conn, "
    SELECT COUNT(*) AS total_dcs,
           SUM(CASE WHEN dc_date = CAST(GETDATE() AS DATE) THEN 1 ELSE 0 END) AS today_dcs,
           ISNULL(SUM(total_qty), 0) AS total_pcbs
    FROM [dbo].[ve_delivery_challans]
");
if ($k1 && $r = sqlsrv_fetch_array($k1, SQLSRV_FETCH_ASSOC)) {
    $totalDcs  = (int)$r['total_dcs'];
    $todayDcs  = (int)$r['today_dcs'];
    $totalPcbs = (float)$r['total_pcbs'];
}

$k2 = sqlsrv_query($conn, "SELECT COUNT(*) AS cnt FROM [dbo].[ve_bins] WHERE status = 'active' AND current_status = 'At Customer'");
if ($k2 && $r = sqlsrv_fetch_array($k2, SQLSRV_FETCH_ASSOC)) {
    $binsAtCust = (int)$r['cnt'];
}

// 2. Delivery Challan List (with aggregated parts & BINs)
$dcSql = "
    SELECT dc.*, CONVERT(VARCHAR(10), dc.dc_date, 120) AS dc_date_str,
           c.customer_name,
           STUFF((SELECT DISTINCT ', ' + di.part_number FROM [dbo].[ve_dc_items] di WHERE di.dc_id = dc.id FOR XML PATH('')), 1, 2, '') AS parts_summary,
           STUFF((SELECT DISTINCT ', ' + di.bin_code FROM [dbo].[ve_dc_items] di WHERE di.dc_id = dc.id AND di.bin_code IS NOT NULL AND di.bin_code <> '' FOR XML PATH('')), 1, 2, '') AS bins_summary
    FROM [dbo].[ve_delivery_challans] dc
    LEFT JOIN [dbo].[ve_customers] c ON dc.customer_code = c.customer_code
    ORDER BY dc.id DESC
";
$dcStmt = sqlsrv_query($conn, $dcSql);
$dcList = [];
while ($dcStmt && $row = sqlsrv_fetch_array($dcStmt, SQLSRV_FETCH_ASSOC)) {
    $dcList[] = $row;
}

// 3. Active Customers
$custStmt = sqlsrv_query($conn, "SELECT customer_code, customer_name FROM [dbo].[ve_customers] WHERE account_status = 'active' ORDER BY customer_name ASC");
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
                    <span class="cust-breadcrumb-current">Delivery Challan (DC)</span>
                    <span class="cust-badge-count"><?= number_format($totalDcs) ?> Challans</span>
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
                    <button type="button" class="cust-btn cust-btn-secondary" id="exportBtn" title="Export Delivery Challans to CSV">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                            <polyline points="7 10 12 15 17 10"></polyline>
                            <line x1="12" y1="15" x2="12" y2="3"></line>
                        </svg>
                        <span>Export CSV</span>
                    </button>
                    <button type="button" class="cust-btn cust-btn-primary" id="openCreateDcBtn">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                            <line x1="12" y1="5" x2="12" y2="19"></line>
                            <line x1="5" y1="12" x2="19" y2="12"></line>
                        </svg>
                        <span>Create Delivery Challan</span>
                    </button>
                </div>
            </div>

            <!-- 2. KPI Summary Ribbon -->
            <div class="cust-stats-grid" style="grid-template-columns: repeat(4, 1fr);">
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Total Challans</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($totalDcs) ?></span>
                            <span class="cust-stat-badge badge-neutral">All DCs</span>
                        </div>
                    </div>
                </div>
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Today's Dispatches</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($todayDcs) ?></span>
                            <span class="cust-stat-badge badge-up">Today</span>
                        </div>
                    </div>
                </div>
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Total PCBs Dispatched</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value" style="color:#16a34a;"><?= rtrim(rtrim(number_format($totalPcbs, 4, '.', ''), '0'), '.') ?></span>
                            <span class="cust-stat-badge badge-up">FG Out</span>
                        </div>
                    </div>
                </div>
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">BINs At Customer</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($binsAtCust) ?></span>
                            <span class="cust-stat-badge badge-neutral">Returnable</span>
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
                        <input type="text" class="cust-search-input" id="dcSearchInput" placeholder="Search DC No, Part, BIN, Vehicle...">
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

            <!-- 4. Delivery Challan Table (Single-Line Rows) -->
            <div class="cust-table-card">
                <div class="cust-table-wrap">
                    <table class="cust-table" id="dcTable">
                        <thead>
                            <tr>
                                <th>DC No</th>
                                <th>DC Date</th>
                                <th>Invoice No</th>
                                <th>Customer</th>
                                <th>Part Number(s)</th>
                                <th>BIN Code(s)</th>
                                <th>Dispatched Qty</th>
                                <th>Vehicle No</th>
                                <th>Transporter</th>
                                <th>Status</th>
                                <th class="col-actions">Action</th>
                            </tr>
                        </thead>
                        <tbody id="dcTableBody">
                            <?php if (empty($dcList)): ?>
                                <tr class="empty-state-row">
                                    <td colspan="11" style="text-align:center;padding:36px;color:#64748b;">
                                        No Delivery Challans found. Click <strong>Create Delivery Challan</strong> to dispatch FG Stock.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($dcList as $dc):
                                    $dcJson = htmlspecialchars(json_encode([
                                        'dc_no'            => $dc['dc_no'],
                                        'dc_date_str'      => $dc['dc_date_str'],
                                        'invoice_no'       => $dc['invoice_no'] ?: '',
                                        'customer'         => $dc['customer_name'] ?? $dc['customer_code'],
                                        'parts_summary'    => $dc['parts_summary'] ?: '',
                                        'bins_summary'     => $dc['bins_summary'] ?: '',
                                        'total_qty'        => (float)$dc['total_qty'],
                                        'vehicle_no'       => $dc['vehicle_no'] ?: '',
                                        'transporter_name' => $dc['transporter_name'] ?: '',
                                        'status'           => 'Dispatched'
                                    ]), ENT_QUOTES, 'UTF-8');
                                ?>
                                <tr data-customer="<?= strtolower(htmlspecialchars($dc['customer_code'])) ?>" data-dc='<?= $dcJson ?>'>
                                    <td style="white-space:nowrap;font-family:monospace;font-weight:700;"><?= htmlspecialchars($dc['dc_no']) ?></td>
                                    <td style="white-space:nowrap;color:#64748b;"><?= htmlspecialchars($dc['dc_date_str']) ?></td>
                                    <td style="white-space:nowrap;font-family:monospace;font-weight:600;"><?= htmlspecialchars($dc['invoice_no'] ?: '-') ?></td>
                                    <td style="white-space:nowrap;font-weight:500;"><?= htmlspecialchars($dc['customer_name'] ?? $dc['customer_code']) ?></td>
                                    <td style="white-space:nowrap;font-family:monospace;font-weight:600;"><?= htmlspecialchars($dc['parts_summary'] ?: '-') ?></td>
                                    <td style="white-space:nowrap;font-family:monospace;color:#1e40af;"><?= htmlspecialchars($dc['bins_summary'] ?: '-') ?></td>
                                    <td style="white-space:nowrap;color:#16a34a;font-weight:700;"><?= rtrim(rtrim(number_format((float)$dc['total_qty'], 4, '.', ''), '0'), '.') ?> PCBs</td>
                                    <td style="white-space:nowrap;font-family:monospace;"><?= htmlspecialchars($dc['vehicle_no'] ?: '-') ?></td>
                                    <td style="white-space:nowrap;color:#475569;"><?= htmlspecialchars($dc['transporter_name'] ?: '-') ?></td>
                                    <td style="white-space:nowrap;"><span class="cust-badge badge-active"><span class="cust-badge-dot"></span> Dispatched</span></td>
                                    <td style="text-align:right;white-space:nowrap;">
                                        <button type="button" class="cust-row-btn btn-view-dc" data-dc-id="<?= (int)$dc['id'] ?>" title="View Delivery Challan">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle>
                                            </svg>
                                        </button>
                                        <button type="button" class="cust-row-btn btn-print-loading" data-dc-id="<?= (int)$dc['id'] ?>" title="Print Loading Receipt">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"></path>
                                                <rect x="9" y="3" width="6" height="4" rx="1"></rect>
                                                <line x1="9" y1="12" x2="15" y2="12"></line>
                                                <line x1="9" y1="16" x2="13" y2="16"></line>
                                            </svg>
                                        </button>
                                        <button type="button" class="cust-row-btn btn-print-dc" data-dc-id="<?= (int)$dc['id'] ?>" title="Print Delivery Challan">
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
                    <span class="cust-page-info" id="paginationInfo">Showing <strong><?= count($dcList) ?></strong> of <strong><?= count($dcList) ?></strong> Challans</span>
                </div>
            </div>

        </div>
    </main>

    <!-- Create Delivery Challan Drawer -->
    <div class="cust-drawer-overlay" id="dcDrawerOverlay">
        <div class="cust-drawer" style="max-width: 780px; width: 96%;">
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group">
                    <span class="cust-drawer-title">Create Delivery Challan (FG Dispatch)</span>
                </div>
                <button type="button" class="cust-drawer-close" id="closeDcDrawerBtn">&times;</button>
            </div>
            <div class="cust-drawer-body cust-form-simple-body">
                <div class="cust-form-block">
                    <div class="cust-form-block-header">Challan &amp; Transport Details</div>
                    <div class="cust-form-row" style="margin-bottom:10px;">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="dcNoInput">DC Number <span class="req">*</span></label>
                            <input type="text" class="cust-form-input" id="dcNoInput" style="font-family:monospace;font-weight:700;" readonly>
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="dcDateInput">DC Date <span class="req">*</span></label>
                            <input type="date" class="cust-form-input" id="dcDateInput" value="<?= date('Y-m-d') ?>">
                        </div>
                    </div>
                    <div class="cust-form-row" style="margin-bottom:10px;">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="dcCustomerSelect">Customer <span class="req">*</span></label>
                            <select class="cust-form-select" id="dcCustomerSelect">
                                <option value="">Select Customer...</option>
                                <?php foreach ($customersList as $c): ?>
                                    <option value="<?= htmlspecialchars($c['customer_code']) ?>"><?= htmlspecialchars($c['customer_name']) ?> (<?= htmlspecialchars($c['customer_code']) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="dcVehicleInput">Vehicle No</label>
                            <input type="text" class="cust-form-input" id="dcVehicleInput" placeholder="e.g. DL-01-AB-1234" style="text-transform:uppercase;">
                        </div>
                    </div>
                    <div class="cust-form-row" style="grid-template-columns: repeat(3, 1fr);">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="dcTransporterInput">Transporter / Courier</label>
                            <input type="text" class="cust-form-input" id="dcTransporterInput" placeholder="Self / BlueDart / Tempo">
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="dcEwayInput">E-Way Bill / LR No</label>
                            <input type="text" class="cust-form-input" id="dcEwayInput" placeholder="Optional E-Way Bill No">
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="dcInvoiceInput">Invoice Number/ PO Number</label>
                            <input type="text" class="cust-form-input" id="dcInvoiceInput" placeholder="e.g. INV-2026-001" style="text-transform:uppercase;font-family:monospace;">
                        </div>
                    </div>
                </div>

                <div class="cust-form-block">
                    <div class="cust-form-block-header">Select FG Store Packed Lots to Dispatch</div>
                    <div id="fgLotsContainer" style="border:1px solid #e2e8f0;border-radius:6px;overflow-x:auto;max-height:260px;">
                        <div style="padding:20px;text-align:center;color:#64748b;font-size:11.5px;">Select a Customer above to load available FG Store BINs &amp; Lots.</div>
                    </div>
                </div>

                <div class="cust-form-block">
                    <div class="cust-form-group full-width">
                        <label class="cust-form-label" for="dcRemarksInput">Remarks / Delivery Instructions</label>
                        <input type="text" class="cust-form-input" id="dcRemarksInput" placeholder="Gate pass / handling remarks...">
                    </div>
                </div>
            </div>
            <div class="cust-drawer-footer">
                <span id="dcSelectedSummary" style="margin-right:auto;font-size:11.5px;font-weight:700;color:#16a34a;">Selected: 0 PCBs</span>
                <button type="button" class="cust-btn cust-btn-secondary" id="cancelDcDrawerBtn">Cancel</button>
                <button type="button" class="cust-btn cust-btn-primary" id="saveDcBtn">Confirm &amp; Generate DC</button>
            </div>
        </div>
    </div>

    <!-- View Delivery Challan Modal -->
    <div class="cust-drawer-overlay" id="viewDcOverlay">
        <div class="cust-drawer" style="max-width: 740px; width: 95%;">
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group">
                    <span class="cust-drawer-title" id="viewDcTitle">Delivery Challan Details</span>
                </div>
                <button type="button" class="cust-drawer-close" id="closeViewDcBtn">&times;</button>
            </div>
            <div class="cust-drawer-body cust-form-simple-body" id="viewDcBody">
                <div style="padding:24px;text-align:center;color:#64748b;">Loading...</div>
            </div>
            <div class="cust-drawer-footer">
                <button type="button" class="cust-btn cust-btn-secondary" id="closeViewDcFooterBtn">Close</button>
                <button type="button" class="cust-btn cust-btn-secondary" id="printViewLoadingBtn">Print Loading Receipt</button>
                <button type="button" class="cust-btn cust-btn-primary" id="printViewDcBtn">Print Delivery Challan</button>
            </div>
        </div>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function () {
        const dcOverlay   = document.getElementById('dcDrawerOverlay');
        const viewOverlay = document.getElementById('viewDcOverlay');
        const custSel     = document.getElementById('dcCustomerSelect');
        const lotsBox     = document.getElementById('fgLotsContainer');
        const summaryEl   = document.getElementById('dcSelectedSummary');
        const searchIn    = document.getElementById('dcSearchInput');
        const custFilter  = document.getElementById('customerFilter');
        const tableBody   = document.getElementById('dcTableBody');
        const pageInfo    = document.getElementById('paginationInfo');
        let activeViewDcId = 0;

        function toast(m, t = 'success') { if (typeof showToast === 'function') showToast(m, t); }

        function openDcDrawer() {
            fetch('viros_api/viros_dispatch.php?action=next_dc_code')
                .then(r => r.json())
                .then(res => { if (res.status) document.getElementById('dcNoInput').value = res.next_code; });
            custSel.value = '';
            if (window.VirosDropdown) window.VirosDropdown.sync(dcOverlay);
            document.getElementById('dcVehicleInput').value = '';
            document.getElementById('dcTransporterInput').value = '';
            document.getElementById('dcEwayInput').value = '';
            document.getElementById('dcInvoiceInput').value = '';
            document.getElementById('dcRemarksInput').value = '';
            lotsBox.innerHTML = '<div style="padding:20px;text-align:center;color:#64748b;font-size:11.5px;">Select a Customer above to load available FG Store BINs &amp; Lots.</div>';
            summaryEl.textContent = 'Selected: 0 PCBs';
            dcOverlay.classList.add('open');
            document.body.style.overflow = 'hidden';
        }
        function closeDcDrawer() { dcOverlay.classList.remove('open'); document.body.style.overflow = ''; }

        document.getElementById('openCreateDcBtn')?.addEventListener('click', openDcDrawer);
        document.getElementById('closeDcDrawerBtn')?.addEventListener('click', closeDcDrawer);
        document.getElementById('cancelDcDrawerBtn')?.addEventListener('click', closeDcDrawer);
        dcOverlay?.addEventListener('click', e => { if (e.target === dcOverlay) closeDcDrawer(); });

        function updateSummary() {
            let total = 0;
            lotsBox.querySelectorAll('.lot-chk:checked').forEach(chk => {
                const tr = chk.closest('tr');
                total += parseFloat(tr.querySelector('.lot-qty-in')?.value || 0);
            });
            summaryEl.textContent = `Selected: ${Number(total.toFixed(4))} PCBs`;
        }

        custSel?.addEventListener('change', function () {
            const c = this.value;
            if (!c) {
                lotsBox.innerHTML = '<div style="padding:20px;text-align:center;color:#64748b;font-size:11.5px;">Select a Customer above to load available FG Store BINs &amp; Lots.</div>';
                updateSummary();
                return;
            }
            lotsBox.innerHTML = '<div style="padding:20px;text-align:center;color:#64748b;font-size:11.5px;">Loading FG Store Lots...</div>';
            fetch(`viros_api/viros_dispatch.php?action=get_fg_lots&customer_code=${encodeURIComponent(c)}`)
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
                            <th>Dispatch Qty</th>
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

        document.getElementById('saveDcBtn')?.addEventListener('click', function () {
            const cust = custSel.value;
            if (!cust) { toast('Please select a Customer.', 'error'); return; }
            const items = [];
            lotsBox.querySelectorAll('.lot-chk:checked').forEach(chk => {
                const tr = chk.closest('tr');
                const qty = parseFloat(tr.querySelector('.lot-qty-in')?.value || 0);
                const sendBin = tr.querySelector('.lot-send-bin')?.checked ? 1 : 0;
                if (qty > 0) items.push({ pack_id: tr.dataset.packId, dispatch_qty: qty, send_bin: sendBin });
            });
            if (!items.length) { toast('Please select at least one FG Lot with valid quantity.', 'error'); return; }

            const fd = new FormData();
            fd.append('dc_no', document.getElementById('dcNoInput').value);
            fd.append('dc_date', document.getElementById('dcDateInput').value);
            fd.append('invoice_no', document.getElementById('dcInvoiceInput').value);
            fd.append('customer_code', cust);
            fd.append('vehicle_no', document.getElementById('dcVehicleInput').value);
            fd.append('transporter_name', document.getElementById('dcTransporterInput').value);
            fd.append('eway_bill_no', document.getElementById('dcEwayInput').value);
            fd.append('remarks', document.getElementById('dcRemarksInput').value);
            fd.append('items_json', JSON.stringify(items));

            this.disabled = true;
            fetch('viros_api/viros_dispatch.php?action=save_dc', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(res => {
                    this.disabled = false;
                    if (res.status) {
                        toast(res.message, 'success');
                        closeDcDrawer();
                        setTimeout(() => location.reload(), 600);
                    } else {
                        toast(res.message || 'Failed to save DC.', 'error');
                    }
                })
                .catch(() => { this.disabled = false; toast('Network error.', 'error'); });
        });

        function openViewDc(dcId) {
            activeViewDcId = dcId;
            document.getElementById('viewDcBody').innerHTML = '<div style="padding:24px;text-align:center;color:#64748b;">Loading...</div>';
            viewOverlay.classList.add('open');
            document.body.style.overflow = 'hidden';

            fetch(`viros_api/viros_dispatch.php?action=get_dc_detail&dc_id=${dcId}`)
                .then(r => r.json())
                .then(res => {
                    if (!res.status) { document.getElementById('viewDcBody').innerHTML = '<div style="padding:24px;color:#b91c1c;">Failed to load DC.</div>'; return; }
                    const h = res.header, items = res.items || [];
                    document.getElementById('viewDcTitle').textContent = `Delivery Challan — ${h.dc_no}`;
                    let rows = items.map((it, idx) => `<tr>
                        <td>${idx + 1}</td>
                        <td style="font-family:monospace;font-weight:700;">${it.pack_no}</td>
                        <td style="font-family:monospace;">${it.part_number}</td>
                        <td style="font-family:monospace;">${it.req_no || '-'}</td>
                        <td style="font-family:monospace;">${it.po_number || 'Direct BOM'}</td>
                        <td style="font-family:monospace;color:#1e40af;">${it.bin_code || '-'}</td>
                        <td>${it.send_bin_with_goods == 1 ? 'Sent w/ Goods' : 'Retained'}</td>
                        <td style="font-weight:700;color:#16a34a;">${parseFloat(it.dispatch_qty)} PCBs</td>
                    </tr>`).join('');

                    document.getElementById('viewDcBody').innerHTML = `
                        <div class="cust-form-block">
                            <div style="display:grid;grid-template-columns: repeat(3, 1fr);gap:12px;font-size:11.5px;">
                                <div><span style="color:#64748b;">DC No:</span><br><strong>${h.dc_no}</strong></div>
                                <div><span style="color:#64748b;">DC Date:</span><br><strong>${h.dc_date_str}</strong></div>
                                <div><span style="color:#64748b;">Invoice No:</span><br><strong>${h.invoice_no || '-'}</strong></div>
                                <div><span style="color:#64748b;">Customer:</span><br><strong>${h.customer_name || h.customer_code}</strong></div>
                                <div><span style="color:#64748b;">Vehicle No:</span><br><strong>${h.vehicle_no || '-'}</strong></div>
                                <div><span style="color:#64748b;">Transporter / E-Way:</span><br><strong>${h.transporter_name || '-'} (${h.eway_bill_no || '-'})</strong></div>
                            </div>
                        </div>
                        <div class="cust-form-block">
                            <div class="cust-form-block-header">Dispatched Items</div>
                            <div style="overflow-x:auto;">
                                <table class="cust-table" style="font-size:11px;">
                                    <thead><tr><th>#</th><th>Pack Lot</th><th>Part No</th><th>Job Card</th><th>PO No</th><th>BIN</th><th>BIN Status</th><th>Qty</th></tr></thead>
                                    <tbody>${rows}</tbody>
                                </table>
                            </div>
                        </div>`;
                });
        }

        function printDcDocument(dcId, mode = 'delivery_challan') {
            const isLoading = (mode === 'loading_receipt');
            fetch(`viros_api/viros_dispatch.php?action=get_dc_detail&dc_id=${dcId}`)
                .then(r => r.json())
                .then(res => {
                    if (!res.status) { toast('Unable to load document for printing.', 'error'); return; }
                    const h = res.header, items = res.items || [];
                    const addr = [h.address_line1, h.city, h.state, h.pincode].filter(Boolean).join(', ');
                    const docTitle = isLoading ? 'LOADING RECEIPT' : 'DELIVERY CHALLAN';
                    const docSub   = isLoading ? 'Internal Warehouse &amp; Vehicle Loading Slip' : 'Finished Goods Dispatch Challan (Job Work / Supply)';
                    const copyTag  = isLoading ? 'INTERNAL LOADING COPY' : 'ORIGINAL FOR CONSIGNEE';
                    const logoUrl  = new URL('viros_images/viros_logo.png', window.location.href).href;

                    const theadHtml = isLoading
                        ? `<tr><th style="width:36px;text-align:center;">Sl.</th><th>Pack Lot No</th><th>Part Number &amp; Description</th><th>Job Card</th><th>PO No</th><th>BIN Code</th><th style="text-align:right;">Loaded Qty</th></tr>`
                        : `<tr><th style="width:36px;text-align:center;">Sl.</th><th>Pack Lot No</th><th>Part Number &amp; Description</th><th>PO No</th><th>BIN Code</th><th style="text-align:right;">Dispatch Qty</th></tr>`;

                    const rowsHtml = items.map((it, i) => `
                        <tr style="${i % 2 === 1 ? 'background:#f8fafc;' : ''}">
                            <td style="text-align:center;">${i + 1}</td>
                            <td style="font-family:monospace;font-weight:700;">${it.pack_no}</td>
                            <td><strong style="font-family:monospace;">${it.part_number}</strong>${it.part_name ? '<br><span style="font-size:10.5px;color:#475569;">' + it.part_name + '</span>' : ''}</td>
                            ${isLoading ? `<td style="font-family:monospace;">${it.req_no || '-'}</td>` : ''}
                            <td style="font-family:monospace;">${it.po_number || 'Direct BOM'}</td>
                            <td style="font-family:monospace;">${it.bin_code || '-'}${it.send_bin_with_goods == 1 ? ' <span style="font-size:10px;color:#1e40af;">(Returnable)</span>' : ''}</td>
                            <td style="text-align:right;font-weight:700;">${parseFloat(it.dispatch_qty)} PCBs</td>
                        </tr>`).join('');

                    const signsHtml = isLoading
                        ? `<td>Loaded By (FG Store)</td><td>Driver / Transporter</td><td>Gate Security</td>`
                        : `<td>Receiver's Signature &amp; Stamp</td><td>Checked By (QC / Dispatch)</td><td>For IntegralEMS<br><span style="font-weight:400;font-size:10px;color:#64748b;">Authorized Signatory</span></td>`;

                    const w = window.open('', '_blank', 'width=940,height=760');
                    w.document.write(`<!DOCTYPE html><html><head><title>${docTitle} - ${h.dc_no}</title>
                        <style>
                            @page { size: A4; margin: 10mm; }
                            * { box-sizing: border-box; }
                            body { font-family: Arial, Helvetica, sans-serif; color: #0f172a; font-size: 11.5px; margin: 0; padding: 12px; }
                            .a4-sheet { border: 1.5px solid #1e293b; width: 100%; }
                            table { width: 100%; border-collapse: collapse; }
                            .hdr-tbl td { border-bottom: 1.5px solid #1e293b; padding: 10px 12px; vertical-align: middle; }
                            .mfg-wrap { display: flex; align-items: center; gap: 12px; }
                            .mfg-logo { height: 46px; width: auto; object-fit: contain; }
                            .mfg-name { font-size: 16px; font-weight: 800; color: #0f172a; letter-spacing: 0.3px; }
                            .mfg-sub { font-size: 10.5px; color: #475569; margin-top: 2px; }
                            .doc-badge { display: inline-block; background: #0f172a; color: #fff; font-size: 13px; font-weight: 800; padding: 4px 10px; letter-spacing: 0.6px; }
                            .copy-tag { font-size: 9.5px; font-weight: 700; color: #475569; margin-top: 4px; letter-spacing: 0.4px; }
                            .meta-tbl td { border: 1px solid #94a3b8; padding: 7px 10px; vertical-align: top; width: 50%; line-height: 1.45; }
                            .meta-lbl { font-size: 10px; font-weight: 700; text-transform: uppercase; color: #475569; background: #f1f5f9; border-bottom: 1px solid #cbd5e1; padding: 4px 10px; margin: -7px -10px 6px -10px; }
                            .items-tbl th, .items-tbl td { border: 1px solid #94a3b8; padding: 7px 8px; }
                            .items-tbl th { background: #e2e8f0; text-align: left; font-size: 11px; font-weight: 700; text-transform: uppercase; color: #0f172a; }
                            .items-tbl tfoot th { background: #f1f5f9; font-size: 12px; }
                            .decl-cell { border-top: 1px solid #94a3b8; border-bottom: 1px solid #94a3b8; padding: 8px 10px; font-size: 10.5px; color: #334155; background: #fafafa; }
                            .sign-tbl td { border-right: 1px solid #94a3b8; padding: 44px 10px 8px 10px; text-align: center; font-size: 11px; font-weight: 700; width: 33.33%; vertical-align: bottom; }
                            .sign-tbl td:last-child { border-right: none; }
                        </style></head><body>
                        <div class="a4-sheet">
                            <table class="hdr-tbl">
                                <tr>
                                    <td style="width:62%;">
                                        <div class="mfg-wrap">
                                            <img src="${logoUrl}" alt="IntegralEMS Logo" class="mfg-logo" onerror="this.style.display='none'">
                                            <div>
                                                <div class="mfg-name">IntegralEMS</div>
                                                <div class="mfg-sub">PCB Assembly &amp; Electronics Manufacturing Services</div>
                                                <div class="mfg-sub">${docSub}</div>
                                            </div>
                                        </div>
                                    </td>
                                    <td style="width:38%;text-align:right;border-left:1px solid #cbd5e1;">
                                        <div class="doc-badge">${docTitle}</div>
                                        <div class="copy-tag">${copyTag}</div>
                                        <div style="margin-top:6px;font-size:11.5px;"><strong>${isLoading ? 'Slip / DC No:' : 'Challan No:'}</strong> <span style="font-family:monospace;">${h.dc_no}</span></div>
                                        <div style="font-size:11.5px;"><strong>Date:</strong> ${h.dc_date_str}</div>
                                        <div style="font-size:11.5px;"><strong>Invoice No / PO No :</strong> <span style="font-family:monospace;">${h.invoice_no || '-'}</span></div>
                                    </td>
                                </tr>
                            </table>

                            <table class="meta-tbl">
                                <tr>
                                    <td>
                                        <div class="meta-lbl">Consignee / Customer Details</div>
                                        <div style="font-size:12.5px;font-weight:700;">${h.customer_name || h.customer_code} <span style="font-weight:400;color:#475569;">(${h.customer_code})</span></div>
                                        <div><strong>Address:</strong> ${addr || '-'}</div>
                                        <div><strong>GSTIN:</strong> ${h.gstin || '-'} &nbsp;|&nbsp; <strong>Phone:</strong> ${h.phone || '-'}</div>
                                    </td>
                                    <td>
                                        <div class="meta-lbl">Transport &amp; Dispatch Details</div>
                                        <div><strong>Vehicle No:</strong> <span style="font-family:monospace;">${h.vehicle_no || '-'}</span></div>
                                        <div><strong>Transporter / Courier:</strong> ${h.transporter_name || '-'}</div>
                                        <div><strong>E-Way Bill / LR No:</strong> <span style="font-family:monospace;">${h.eway_bill_no || '-'}</span></div>
                                        <div><strong>Returnable BINs Sent:</strong> ${h.total_bins || 0}</div>
                                    </td>
                                </tr>
                            </table>

                            <table class="items-tbl">
                                <thead>${theadHtml}</thead>
                                <tbody>${rowsHtml}</tbody>
                                <tfoot>
                                    <tr>
                                        <th colspan="${isLoading ? 6 : 5}" style="text-align:right;">Total ${isLoading ? 'Loaded' : 'Dispatched'} Quantity</th>
                                        <th style="text-align:right;">${parseFloat(h.total_qty)} PCBs</th>
                                    </tr>
                                </tfoot>
                            </table>

                            <div class="decl-cell">
                                <strong>Remarks / Declaration:</strong> ${h.remarks ? h.remarks + ' &bull; ' : ''}Goods inspected and dispatched in good condition. Returnable BINs listed above remain trackable assets and must be returned after unloading.
                            </div>

                            <table class="sign-tbl">
                                <tr>${signsHtml}</tr>
                            </table>
                        </div>
                        <script>window.onload = function() { window.print(); };<\/script>
                    </body></html>`);
                    w.document.close();
                });
        }

        document.querySelectorAll('.btn-view-dc').forEach(b => b.addEventListener('click', () => openViewDc(b.dataset.dcId)));
        document.querySelectorAll('.btn-print-loading').forEach(b => b.addEventListener('click', () => printDcDocument(b.dataset.dcId, 'loading_receipt')));
        document.querySelectorAll('.btn-print-dc').forEach(b => b.addEventListener('click', () => printDcDocument(b.dataset.dcId, 'delivery_challan')));
        document.getElementById('printViewLoadingBtn')?.addEventListener('click', () => { if (activeViewDcId) printDcDocument(activeViewDcId, 'loading_receipt'); });
        document.getElementById('printViewDcBtn')?.addEventListener('click', () => { if (activeViewDcId) printDcDocument(activeViewDcId, 'delivery_challan'); });
        document.getElementById('closeViewDcBtn')?.addEventListener('click', () => { viewOverlay.classList.remove('open'); document.body.style.overflow = ''; });
        document.getElementById('closeViewDcFooterBtn')?.addEventListener('click', () => { viewOverlay.classList.remove('open'); document.body.style.overflow = ''; });
        viewOverlay?.addEventListener('click', e => { if (e.target === viewOverlay) { viewOverlay.classList.remove('open'); document.body.style.overflow = ''; } });

        function filterRows() {
            const q = (searchIn?.value || '').trim().toLowerCase();
            const cu = (custFilter?.value || '').trim().toLowerCase();
            const rows = Array.from(tableBody?.querySelectorAll('tr:not(.empty-state-row)') || []);
            let cnt = 0;
            rows.forEach(tr => {
                const ok = (!q || tr.textContent.toLowerCase().includes(q)) && (!cu || tr.dataset.customer === cu);
                tr.style.display = ok ? '' : 'none';
                if (ok) cnt++;
            });
            if (pageInfo) pageInfo.innerHTML = `Showing <strong>${cnt}</strong> of <strong>${rows.length}</strong> Challans`;
        }
        searchIn?.addEventListener('input', filterRows);
        custFilter?.addEventListener('change', filterRows);
        document.getElementById('resetFiltersBtn')?.addEventListener('click', () => {
            if (searchIn) searchIn.value = '';
            if (custFilter) custFilter.value = '';
            if (window.VirosDropdown) window.VirosDropdown.sync(document);
            filterRows();
        });

        document.getElementById('exportBtn')?.addEventListener('click', () => {
            const rows = Array.from(tableBody?.querySelectorAll('tr:not(.empty-state-row)') || []);
            const csv = [['DC No', 'DC Date', 'Invoice No', 'Customer', 'Parts Summary', 'BINs Summary', 'Total Qty', 'Vehicle No', 'Transporter', 'Status']];
            rows.forEach(tr => {
                if (tr.style.display === 'none') return;
                const d = JSON.parse(tr.dataset.dc || '{}');
                csv.push([
                    d.dc_no || '',
                    d.dc_date_str || '',
                    d.invoice_no || '',
                    d.customer || '',
                    d.parts_summary || '',
                    d.bins_summary || '',
                    d.total_qty || 0,
                    d.vehicle_no || '',
                    d.transporter_name || '',
                    d.status || ''
                ]);
            });
            const content = '\uFEFF' + csv.map(r => r.map(c => `"${String(c).replace(/"/g, '""')}"`).join(',')).join('\r\n');
            const blob = new Blob([content], { type: 'text/csv;charset=utf-8;' });
            const link = document.createElement('a');
            link.href = URL.createObjectURL(blob);
            link.download = `viros_delivery_challans_${new Date().toISOString().slice(0, 10)}.csv`;
            link.click();
        });
    });
    </script>

<?php include_once 'viros_includes/viros_footer.php'; ?>
