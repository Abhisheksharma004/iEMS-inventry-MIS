<?php
/**
 * iEMS - Shared RM Gate Pass Page (RM RGP & RM NRGP)
 * File: viros_includes/viros_rm_gp_page.php
 */
$extra_css = ['viros_css/viros_customers.css'];
require_once __DIR__ . '/../viros_config/viros_db.php';

$isRgp    = ($rmGpType === 'RGP');
$gpLabel  = $isRgp ? 'RM RGP (Returnable)' : 'RM NRGP (Non-Returnable)';
$gpShort  = $isRgp ? 'RM RGP' : 'RM NRGP';

sqlsrv_query($conn, "
IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 've_rm_gate_passes')
BEGIN
    CREATE TABLE [dbo].[ve_rm_gate_passes] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [gp_type] VARCHAR(10) NOT NULL,
        [gp_no] VARCHAR(40) NOT NULL,
        [gp_date] DATE NOT NULL,
        [expected_return_date] DATE NULL,
        [customer_code] VARCHAR(50) NOT NULL,
        [purpose] VARCHAR(100) NULL,
        [vehicle_no] VARCHAR(50) NULL,
        [gp_status] VARCHAR(30) DEFAULT 'out',
        [remarks] NVARCHAR(500) NULL,
        [created_by] VARCHAR(100) NULL,
        [created_at] DATETIME DEFAULT GETDATE()
    )
END
");

sqlsrv_query($conn, "
IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 've_rm_gate_pass_items')
BEGIN
    CREATE TABLE [dbo].[ve_rm_gate_pass_items] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [gp_id] INT NOT NULL,
        [batch_id] INT NOT NULL,
        [batch_barcode] VARCHAR(60) NOT NULL,
        [item_code] VARCHAR(80) NOT NULL,
        [item_name] NVARCHAR(150) NOT NULL,
        [bin_location] VARCHAR(50) NULL,
        [uom] VARCHAR(20) DEFAULT 'NOS',
        [out_qty] DECIMAL(12,4) NOT NULL DEFAULT 0,
        [returned_qty] DECIMAL(12,4) NOT NULL DEFAULT 0
    )
END
");

// 1. KPI Summary
$totPasses = 0; $openCnt = 0; $totOut = 0.0; $pendRet = 0.0;
$kStmt = sqlsrv_query($conn, "
    SELECT gp.gp_status,
           ISNULL((SELECT SUM(gi.out_qty) FROM [dbo].[ve_rm_gate_pass_items] gi WHERE gi.gp_id = gp.id), 0) AS t_out,
           ISNULL((SELECT SUM(gi.returned_qty) FROM [dbo].[ve_rm_gate_pass_items] gi WHERE gi.gp_id = gp.id), 0) AS t_ret
    FROM [dbo].[ve_rm_gate_passes] gp
    WHERE gp.gp_type = ?
", [$rmGpType]);
while ($kStmt && $kr = sqlsrv_fetch_array($kStmt, SQLSRV_FETCH_ASSOC)) {
    $totPasses++;
    $totOut += (float)$kr['t_out'];
    if ($isRgp && $kr['gp_status'] !== 'returned') {
        $openCnt++;
        $pendRet += max(0.0, (float)$kr['t_out'] - (float)$kr['t_ret']);
    }
}

// 2. List
$gpSql = "
    SELECT gp.*, CONVERT(VARCHAR(10), gp.gp_date, 120) AS gp_date_str,
           CONVERT(VARCHAR(10), gp.expected_return_date, 120) AS exp_ret_str,
           c.customer_name,
           (SELECT COUNT(*) FROM [dbo].[ve_rm_gate_pass_items] gi WHERE gi.gp_id = gp.id) AS item_count,
           ISNULL((SELECT SUM(gi.out_qty) FROM [dbo].[ve_rm_gate_pass_items] gi WHERE gi.gp_id = gp.id), 0) AS total_out,
           ISNULL((SELECT SUM(gi.returned_qty) FROM [dbo].[ve_rm_gate_pass_items] gi WHERE gi.gp_id = gp.id), 0) AS total_ret
    FROM [dbo].[ve_rm_gate_passes] gp
    LEFT JOIN [dbo].[ve_customers] c ON gp.customer_code = c.customer_code
    WHERE gp.gp_type = ?
    ORDER BY gp.id DESC
";
$gpStmt = sqlsrv_query($conn, $gpSql, [$rmGpType]);
$gpList = [];
while ($gpStmt && $row = sqlsrv_fetch_array($gpStmt, SQLSRV_FETCH_ASSOC)) $gpList[] = $row;

// 3. Active Customers
$custStmt = sqlsrv_query($conn, "SELECT customer_code, customer_name FROM [dbo].[ve_customers] WHERE account_status = 'active' ORDER BY customer_name ASC");
$customersList = [];
while ($custStmt && $cr = sqlsrv_fetch_array($custStmt, SQLSRV_FETCH_ASSOC)) $customersList[] = $cr;

function fmtRm($v) { return rtrim(rtrim(number_format((float)$v, 4, '.', ','), '0'), '.'); }

include_once __DIR__ . '/viros_header.php';
?>

    <main class="erp-body">
        <div class="cust-page-container">

            <!-- 1. Top Action Bar -->
            <div class="cust-action-bar">
                <div class="cust-breadcrumb-wrap">
                    <a href="dashboard.php" class="cust-breadcrumb-link">Home</a>
                    <span class="cust-breadcrumb-separator">/</span>
                    <span class="cust-breadcrumb-link">RM Store</span>
                    <span class="cust-breadcrumb-separator">/</span>
                    <span class="cust-breadcrumb-current"><?= htmlspecialchars($gpLabel) ?></span>
                    <span class="cust-badge-count"><?= number_format($totPasses) ?> Passes</span>
                </div>

                <div class="cust-action-buttons">
                    <button type="button" class="cust-btn cust-btn-secondary" onclick="location.reload();"><span>Refresh</span></button>
                    <button type="button" class="cust-btn cust-btn-primary" id="openCreateRmGpBtn"><span>+ Create <?= htmlspecialchars($gpShort) ?></span></button>
                </div>
            </div>

            <!-- 2. KPI Summary Ribbon -->
            <div class="cust-stats-grid" style="grid-template-columns: repeat(<?= $isRgp ? 4 : 2 ?>, 1fr);">
                <div class="cust-stat-card"><div class="cust-stat-info"><span class="cust-stat-label">Total <?= htmlspecialchars($gpShort) ?>s</span><div class="cust-stat-val-row"><span class="cust-stat-value"><?= number_format($totPasses) ?></span><span class="cust-stat-badge badge-neutral">All Time</span></div></div></div>
                <div class="cust-stat-card"><div class="cust-stat-info"><span class="cust-stat-label">Total RM Qty Out</span><div class="cust-stat-val-row"><span class="cust-stat-value"><?= fmtRm($totOut) ?></span><span class="cust-stat-badge badge-up">Issued</span></div></div></div>
                <?php if ($isRgp): ?>
                <div class="cust-stat-card"><div class="cust-stat-info"><span class="cust-stat-label">Open RM RGPs</span><div class="cust-stat-val-row"><span class="cust-stat-value" style="color:#d97706;"><?= number_format($openCnt) ?></span><span class="cust-stat-badge badge-neutral">Pending Return</span></div></div></div>
                <div class="cust-stat-card"><div class="cust-stat-info"><span class="cust-stat-label">Pending Return Qty</span><div class="cust-stat-val-row"><span class="cust-stat-value" style="color:#1e40af;"><?= fmtRm($pendRet) ?></span><span class="cust-stat-badge badge-neutral">At Customer</span></div></div></div>
                <?php endif; ?>
            </div>

            <!-- 3. Filter Bar -->
            <div class="cust-filter-card">
                <div class="cust-filter-left">
                    <div class="cust-search-box">
                        <span class="cust-search-icon"><svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg></span>
                        <input type="text" class="cust-search-input" id="rmGpSearchInput" placeholder="Search Pass No, Customer, Purpose, Vehicle...">
                    </div>
                </div>
                <div class="cust-filter-right"><button type="button" class="cust-btn cust-btn-secondary" id="resetFiltersBtn">Reset</button></div>
            </div>

            <!-- 4. Table (Single-Line Rows) -->
            <div class="cust-table-card">
                <div class="cust-table-wrap">
                    <table class="cust-table" id="rmGpTable">
                        <thead>
                            <tr>
                                <th>Pass No</th>
                                <th>Date</th>
                                <th>Customer</th>
                                <th>Purpose</th>
                                <th>Items</th>
                                <th>Out Qty</th>
                                <?php if ($isRgp): ?>
                                <th>Returned Qty</th>
                                <th>Expected Return</th>
                                <?php endif; ?>
                                <th>Status</th>
                                <th class="col-actions">Action</th>
                            </tr>
                        </thead>
                        <tbody id="rmGpTableBody">
                            <?php if (empty($gpList)): ?>
                                <tr class="empty-state-row"><td colspan="<?= $isRgp ? 10 : 8 ?>" style="text-align:center;padding:36px;color:#64748b;">No <?= htmlspecialchars($gpShort) ?> records found.</td></tr>
                            <?php else: ?>
                                <?php foreach ($gpList as $g):
                                    $st = $g['gp_status'] ?? 'out';
                                    $bCls = ($st === 'returned' || $st === 'closed') ? 'badge-active' : ($st === 'partial_returned' ? 'badge-neutral' : 'badge-on-hold');
                                    $stLbl = !$isRgp ? 'Issued' : ($st === 'returned' ? 'Returned' : ($st === 'partial_returned' ? 'Partial' : 'Out'));
                                ?>
                                <tr>
                                    <td style="white-space:nowrap;font-family:monospace;font-weight:700;"><?= htmlspecialchars($g['gp_no']) ?></td>
                                    <td style="white-space:nowrap;color:#64748b;"><?= htmlspecialchars($g['gp_date_str']) ?></td>
                                    <td style="white-space:nowrap;font-weight:500;"><?= htmlspecialchars($g['customer_name'] ?? $g['customer_code']) ?></td>
                                    <td style="white-space:nowrap;color:#475569;"><?= htmlspecialchars($g['purpose'] ?: '-') ?></td>
                                    <td style="white-space:nowrap;"><?= (int)$g['item_count'] ?></td>
                                    <td style="white-space:nowrap;font-weight:700;"><?= fmtRm($g['total_out']) ?></td>
                                    <?php if ($isRgp): ?>
                                    <td style="white-space:nowrap;font-weight:700;color:#16a34a;"><?= fmtRm($g['total_ret']) ?></td>
                                    <td style="white-space:nowrap;color:#64748b;"><?= htmlspecialchars($g['exp_ret_str'] ?: '-') ?></td>
                                    <?php endif; ?>
                                    <td style="white-space:nowrap;"><span class="cust-badge <?= $bCls ?>"><span class="cust-badge-dot"></span> <?= $stLbl ?></span></td>
                                    <td style="text-align:right;white-space:nowrap;">
                                        <button type="button" class="cust-row-btn btn-view-rmgp" data-id="<?= (int)$g['id'] ?>" title="View Details">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                                        </button>
                                        <?php if ($isRgp && $st !== 'returned'): ?>
                                        <button type="button" class="cust-row-btn btn-ret-rmgp" data-id="<?= (int)$g['id'] ?>" title="Receive Returned RM">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="9 14 4 9 9 4"></polyline><path d="M20 20v-7a4 4 0 0 0-4-4H4"></path></svg>
                                        </button>
                                        <?php endif; ?>
                                        <button type="button" class="cust-row-btn btn-print-rmgp" data-id="<?= (int)$g['id'] ?>" title="Print A4">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 6 2 18 2 18 9"></polyline><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path><rect x="6" y="14" width="12" height="8"></rect></svg>
                                        </button>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <div class="cust-pagination-bar"><span class="cust-page-info" id="paginationInfo">Showing <strong><?= count($gpList) ?></strong> Passes</span></div>
            </div>

        </div>
    </main>

    <!-- Create Drawer -->
    <div class="cust-drawer-overlay" id="rmGpDrawerOverlay">
        <div class="cust-drawer" style="max-width: 780px; width: 96%;">
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group"><span class="cust-drawer-title">Create <?= htmlspecialchars($gpLabel) ?></span></div>
                <button type="button" class="cust-drawer-close" id="closeRmGpDrawerBtn">&times;</button>
            </div>
            <div class="cust-drawer-body cust-form-simple-body">
                <div class="cust-form-block">
                    <div class="cust-form-block-header"><?= htmlspecialchars($gpShort) ?> Details</div>
                    <div class="cust-form-row" style="margin-bottom:10px;">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="rmGpNoInput">Pass Number <span class="req">*</span></label>
                            <input type="text" class="cust-form-input" id="rmGpNoInput" style="font-family:monospace;font-weight:700;" readonly>
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="rmGpDateInput">Issue Date <span class="req">*</span></label>
                            <input type="date" class="cust-form-input" id="rmGpDateInput" value="<?= date('Y-m-d') ?>">
                        </div>
                    </div>
                    <div class="cust-form-row" style="margin-bottom:10px;">
                        <div class="cust-form-group <?= $isRgp ? '' : 'full-width' ?>">
                            <label class="cust-form-label" for="rmGpCustomerSelect">Customer <span class="req">*</span></label>
                            <select class="cust-form-select" id="rmGpCustomerSelect">
                                <option value="">Select Customer...</option>
                                <?php foreach ($customersList as $c): ?>
                                    <option value="<?= htmlspecialchars($c['customer_code']) ?>"><?= htmlspecialchars($c['customer_name']) ?> (<?= htmlspecialchars($c['customer_code']) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php if ($isRgp): ?>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="rmGpExpRetInput">Expected Return Date</label>
                            <input type="date" class="cust-form-input" id="rmGpExpRetInput" value="<?= date('Y-m-d', strtotime('+7 days')) ?>">
                        </div>
                        <?php endif; ?>
                    </div>
                    <div class="cust-form-row">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="rmGpPurposeSelect">Purpose</label>
                            <select class="cust-form-select" id="rmGpPurposeSelect">
                                <option value="Customer RM Return / Replacement">Customer RM Return / Replacement</option>
                                <option value="Excess RM Return">Excess RM Return</option>
                                <option value="Job Work / Subcontracting">Job Work / Subcontracting</option>
                                <option value="Rejected RM Return">Rejected RM Return</option>
                                <option value="Other">Other</option>
                            </select>
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="rmGpVehicleInput">Vehicle / Carrier</label>
                            <input type="text" class="cust-form-input" id="rmGpVehicleInput" placeholder="e.g. DL-01-AB-1234">
                        </div>
                    </div>
                </div>

                <div class="cust-form-block">
                    <div class="cust-form-block-header">Select Customer RM Store Stock Batches</div>
                    <div id="rmBatchesContainer" style="border:1px solid #e2e8f0;border-radius:6px;overflow-x:auto;max-height:260px;">
                        <div style="padding:20px;text-align:center;color:#64748b;font-size:11.5px;">Select a Customer above to load available RM Store Batches.</div>
                    </div>
                </div>

                <div class="cust-form-block">
                    <div class="cust-form-group full-width">
                        <label class="cust-form-label" for="rmGpRemarksInput">Remarks</label>
                        <input type="text" class="cust-form-input" id="rmGpRemarksInput" placeholder="Gate pass / handling remarks...">
                    </div>
                </div>
            </div>
            <div class="cust-drawer-footer">
                <span id="rmSelectedSummary" style="margin-right:auto;font-size:11.5px;font-weight:700;color:#16a34a;">Selected: 0 Units</span>
                <button type="button" class="cust-btn cust-btn-secondary" id="cancelRmGpDrawerBtn">Cancel</button>
                <button type="button" class="cust-btn cust-btn-primary" id="saveRmGpBtn">Confirm &amp; Generate <?= htmlspecialchars($gpShort) ?></button>
            </div>
        </div>
    </div>

    <!-- View / Receive Return Modal -->
    <div class="cust-drawer-overlay" id="viewRmGpOverlay">
        <div class="cust-drawer" style="max-width: 740px; width: 95%;">
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group"><span class="cust-drawer-title" id="viewRmGpTitle"><?= htmlspecialchars($gpShort) ?> Details</span></div>
                <button type="button" class="cust-drawer-close" id="closeViewRmGpBtn">&times;</button>
            </div>
            <div class="cust-drawer-body cust-form-simple-body" id="viewRmGpBody"></div>
            <div class="cust-drawer-footer">
                <button type="button" class="cust-btn cust-btn-secondary" id="closeViewRmGpFooterBtn">Close</button>
                <button type="button" class="cust-btn cust-btn-primary" id="saveRmReturnBtn" style="display:none;">Confirm Return to Store</button>
                <button type="button" class="cust-btn cust-btn-primary" id="printViewRmGpBtn">Print A4</button>
            </div>
        </div>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function () {
        const GP_TYPE = <?= json_encode($rmGpType) ?>;
        const drawer  = document.getElementById('rmGpDrawerOverlay');
        const viewOv  = document.getElementById('viewRmGpOverlay');
        const custSel = document.getElementById('rmGpCustomerSelect');
        const box     = document.getElementById('rmBatchesContainer');
        const sumEl   = document.getElementById('rmSelectedSummary');
        let activeId  = 0;

        function toast(m, t = 'success') { if (typeof showToast === 'function') showToast(m, t); }

        function updateSum() {
            let t = 0;
            box.querySelectorAll('.rm-chk:checked').forEach(c => { t += parseFloat(c.closest('tr').querySelector('.rm-qty-in')?.value || 0); });
            sumEl.textContent = `Selected: ${Number(t.toFixed(4))} Units`;
        }

        function openDrawer() {
            custSel.value = '';
            document.getElementById('rmGpVehicleInput').value = '';
            document.getElementById('rmGpRemarksInput').value = '';
            box.innerHTML = '<div style="padding:20px;text-align:center;color:#64748b;font-size:11.5px;">Select a Customer above to load available RM Store Batches.</div>';
            sumEl.textContent = 'Selected: 0 Units';
            fetch(`viros_api/viros_rm_gate_pass.php?action=next_code&type=${GP_TYPE}`)
                .then(r => r.json()).then(res => { if (res.status) document.getElementById('rmGpNoInput').value = res.next_code; });
            if (window.VirosDropdown) window.VirosDropdown.sync(drawer);
            drawer.classList.add('open'); document.body.style.overflow = 'hidden';
        }
        function closeDrawer() { drawer.classList.remove('open'); document.body.style.overflow = ''; }

        document.getElementById('openCreateRmGpBtn')?.addEventListener('click', openDrawer);
        document.getElementById('closeRmGpDrawerBtn')?.addEventListener('click', closeDrawer);
        document.getElementById('cancelRmGpDrawerBtn')?.addEventListener('click', closeDrawer);
        drawer?.addEventListener('click', e => { if (e.target === drawer) closeDrawer(); });

        custSel?.addEventListener('change', function () {
            const c = this.value;
            if (!c) {
                box.innerHTML = '<div style="padding:20px;text-align:center;color:#64748b;font-size:11.5px;">Select a Customer above to load available RM Store Batches.</div>';
                updateSum(); return;
            }
            box.innerHTML = '<div style="padding:20px;text-align:center;color:#64748b;font-size:11.5px;">Loading RM Store Batches...</div>';
            fetch(`viros_api/viros_rm_gate_pass.php?action=get_rm_batches&customer_code=${encodeURIComponent(c)}`)
                .then(r => r.json()).then(res => {
                    const list = res.data || [];
                    if (!list.length) {
                        box.innerHTML = '<div style="padding:20px;text-align:center;color:#b91c1c;font-size:11.5px;">No available RM Store stock batches found for this customer.</div>';
                        updateSum(); return;
                    }
                    let html = `<table class="cust-table" style="font-size:11px;">
                        <thead><tr><th style="width:28px;"></th><th>Batch Barcode</th><th>Item Code</th><th>Item Name</th><th>BIN</th><th>UOM</th><th>Avail Qty</th><th>Send Qty</th></tr></thead><tbody>`;
                    list.forEach(b => {
                        const av = parseFloat(b.available_qty || 0);
                        html += `<tr data-batch-id="${b.id}">
                            <td><input type="checkbox" class="rm-chk" checked></td>
                            <td style="font-family:monospace;font-weight:700;white-space:nowrap;">${b.batch_barcode}</td>
                            <td style="font-family:monospace;white-space:nowrap;">${b.item_code}</td>
                            <td>${b.item_name}</td>
                            <td style="font-family:monospace;white-space:nowrap;">${b.bin_location || '-'}</td>
                            <td>${b.uom}</td>
                            <td style="font-weight:700;color:#16a34a;">${av}</td>
                            <td><input type="number" class="cust-form-input rm-qty-in" value="${av}" min="0.0001" max="${av}" step="any" style="width:80px;height:26px;font-size:11px;padding:2px 6px;"></td>
                        </tr>`;
                    });
                    html += '</tbody></table>';
                    box.innerHTML = html;
                    box.querySelectorAll('.rm-chk, .rm-qty-in').forEach(el => el.addEventListener('change', updateSum));
                    box.querySelectorAll('.rm-qty-in').forEach(el => el.addEventListener('input', updateSum));
                    updateSum();
                });
        });

        document.getElementById('saveRmGpBtn')?.addEventListener('click', function () {
            if (!custSel.value) { toast('Please select a Customer.', 'error'); return; }
            const items = [];
            box.querySelectorAll('.rm-chk:checked').forEach(chk => {
                const tr = chk.closest('tr');
                const q = parseFloat(tr.querySelector('.rm-qty-in')?.value || 0);
                if (q > 0) items.push({ batch_id: tr.dataset.batchId, out_qty: q });
            });
            if (!items.length) { toast('Select at least one RM batch with valid quantity.', 'error'); return; }

            const fd = new FormData();
            fd.append('gp_type', GP_TYPE);
            fd.append('gp_no', document.getElementById('rmGpNoInput').value);
            fd.append('gp_date', document.getElementById('rmGpDateInput').value);
            const expEl = document.getElementById('rmGpExpRetInput');
            if (expEl) fd.append('expected_return_date', expEl.value);
            fd.append('customer_code', custSel.value);
            fd.append('purpose', document.getElementById('rmGpPurposeSelect').value);
            fd.append('vehicle_no', document.getElementById('rmGpVehicleInput').value);
            fd.append('remarks', document.getElementById('rmGpRemarksInput').value);
            fd.append('items_json', JSON.stringify(items));

            this.disabled = true;
            fetch('viros_api/viros_rm_gate_pass.php?action=save_rm_gp', { method: 'POST', body: fd })
                .then(r => r.json()).then(res => {
                    this.disabled = false;
                    if (res.status) { toast(res.message, 'success'); closeDrawer(); setTimeout(() => location.reload(), 550); }
                    else toast(res.message || 'Failed.', 'error');
                }).catch(() => { this.disabled = false; toast('Network error.', 'error'); });
        });

        function openModal(id, recMode = false) {
            activeId = id;
            document.getElementById('saveRmReturnBtn').style.display = recMode ? 'inline-flex' : 'none';
            document.getElementById('printViewRmGpBtn').style.display = recMode ? 'none' : 'inline-flex';
            viewOv.classList.add('open'); document.body.style.overflow = 'hidden';
            fetch(`viros_api/viros_rm_gate_pass.php?action=get_detail&id=${id}`)
                .then(r => r.json()).then(res => {
                    if (!res.status) return;
                    const h = res.header, items = res.items || [];
                    document.getElementById('viewRmGpTitle').textContent = (recMode ? 'Receive RM Return — ' : 'RM Gate Pass — ') + h.gp_no;
                    const rows = items.map((it, i) => {
                        const out = parseFloat(it.out_qty), ret = parseFloat(it.returned_qty), pend = Math.max(0, out - ret);
                        return `<tr data-item-id="${it.id}">
                            <td>${i + 1}</td>
                            <td style="font-family:monospace;font-weight:700;">${it.batch_barcode}</td>
                            <td style="font-family:monospace;">${it.item_code}</td>
                            <td>${it.item_name}</td>
                            <td>${it.uom}</td>
                            <td style="font-weight:700;">${out}</td>
                            <td style="color:#16a34a;font-weight:700;">${ret}</td>
                            ${recMode ? `<td><input type="number" class="cust-form-input rm-rec-in" value="${pend}" min="0" max="${pend}" step="any" style="width:76px;height:26px;font-size:11px;" ${pend <= 0 ? 'disabled' : ''}></td>` : ''}
                        </tr>`;
                    }).join('');
                    document.getElementById('viewRmGpBody').innerHTML = `
                        <div class="cust-form-block"><div style="display:grid;grid-template-columns:repeat(3,1fr);gap:10px;font-size:11.5px;">
                            <div><span style="color:#64748b;">Pass No:</span><br><strong>${h.gp_no} (${h.gp_type})</strong></div>
                            <div><span style="color:#64748b;">Date:</span><br><strong>${h.gp_date_str}</strong></div>
                            <div><span style="color:#64748b;">Customer:</span><br><strong>${h.customer_name || h.customer_code}</strong></div>
                        </div></div>
                        <div class="cust-form-block"><table class="cust-table" style="font-size:11px;">
                            <thead><tr><th>#</th><th>Batch</th><th>Item Code</th><th>Item Name</th><th>UOM</th><th>Out</th><th>Returned</th>${recMode ? '<th>Receive Now</th>' : ''}</tr></thead>
                            <tbody id="rmModalItemsBody">${rows}</tbody>
                        </table></div>`;
                });
        }

        document.getElementById('saveRmReturnBtn')?.addEventListener('click', () => {
            const retItems = [];
            document.querySelectorAll('#rmModalItemsBody tr').forEach(tr => {
                const v = parseFloat(tr.querySelector('.rm-rec-in')?.value || 0);
                if (v > 0) retItems.push({ item_id: tr.dataset.itemId, receive_qty: v });
            });
            if (!retItems.length) { toast('Enter return qty > 0.', 'error'); return; }
            const fd = new FormData();
            fd.append('gp_id', activeId);
            fd.append('items_json', JSON.stringify(retItems));
            fetch('viros_api/viros_rm_gate_pass.php?action=receive_return', { method: 'POST', body: fd })
                .then(r => r.json()).then(res => {
                    if (res.status) { toast(res.message, 'success'); viewOv.classList.remove('open'); setTimeout(() => location.reload(), 550); }
                    else toast(res.message || 'Failed.', 'error');
                });
        });

        function printRmGpA4(id) {
            fetch(`viros_api/viros_rm_gate_pass.php?action=get_detail&id=${id}`)
                .then(r => r.json()).then(res => {
                    if (!res.status) return;
                    const h = res.header, items = res.items || [];
                    const addr = [h.address_line1, h.city, h.state, h.pincode].filter(Boolean).join(', ');
                    const logoUrl = new URL('viros_images/viros_logo.png', window.location.href).href;
                    const title = h.gp_type === 'RGP' ? 'RM RETURNABLE GATE PASS' : 'RM NON-RETURNABLE GATE PASS';
                    const rowsHtml = items.map((it, i) => `<tr><td style="text-align:center;">${i + 1}</td><td style="font-family:monospace;">${it.batch_barcode}</td><td style="font-family:monospace;">${it.item_code}</td><td>${it.item_name}</td><td style="text-align:center;">${it.uom}</td><td style="text-align:right;font-weight:700;">${parseFloat(it.out_qty)}</td></tr>`).join('');
                    const w = window.open('', '_blank', 'width=940,height=760');
                    w.document.write(`<!DOCTYPE html><html><head><title>${title} - ${h.gp_no}</title>
                        <style>@page{size:A4;margin:10mm;}*{box-sizing:border-box;}body{font-family:Arial,sans-serif;font-size:11.5px;color:#0f172a;margin:0;padding:12px;}.a4-sheet{border:1.5px solid #1e293b;}table{width:100%;border-collapse:collapse;}.hdr-tbl td{border-bottom:1.5px solid #1e293b;padding:10px 12px;}.meta-tbl td{border:1px solid #94a3b8;padding:7px 10px;width:50%;vertical-align:top;}.items-tbl th,.items-tbl td{border:1px solid #94a3b8;padding:7px 8px;}.items-tbl th{background:#e2e8f0;text-align:left;font-size:11px;text-transform:uppercase;}.sign-tbl td{border-right:1px solid #94a3b8;padding:44px 10px 8px 10px;text-align:center;font-weight:700;width:33.33%;}.sign-tbl td:last-child{border-right:none;}</style></head><body>
                        <div class="a4-sheet">
                            <table class="hdr-tbl"><tr>
                                <td><div style="display:flex;align-items:center;gap:12px;"><img src="${logoUrl}" style="height:44px;" onerror="this.style.display='none'"><div><strong style="font-size:16px;">IntegralEMS</strong><div style="font-size:10.5px;color:#475569;">Raw Material Store Dispatch</div></div></div></td>
                                <td style="text-align:right;border-left:1px solid #cbd5e1;"><div style="display:inline-block;background:#0f172a;color:#fff;padding:4px 10px;font-weight:800;">${title}</div><div style="margin-top:6px;"><strong>No:</strong> ${h.gp_no}</div><div><strong>Date:</strong> ${h.gp_date_str}</div></td>
                            </tr></table>
                            <table class="meta-tbl"><tr>
                                <td><strong>Customer:</strong> ${h.customer_name || h.customer_code}<br>Address: ${addr || '-'}<br>GSTIN: ${h.gstin || '-'}</td>
                                <td><strong>Purpose:</strong> ${h.purpose || '-'}<br><strong>Vehicle:</strong> ${h.vehicle_no || '-'}<br><strong>Expected Return:</strong> ${h.exp_ret_str || '-'}</td>
                            </tr></table>
                            <table class="items-tbl"><thead><tr><th>Sl.</th><th>Batch Barcode</th><th>Item Code</th><th>Item Name</th><th>UOM</th><th style="text-align:right;">Qty Out</th></tr></thead><tbody>${rowsHtml}</tbody></table>
                            <table class="sign-tbl"><tr><td>Receiver's Signature</td><td>Gate Security</td><td>For IntegralEMS</td></tr></table>
                        </div><script>window.onload=function(){window.print();};<\/script></body></html>`);
                    w.document.close();
                });
        }

        document.querySelectorAll('.btn-view-rmgp').forEach(b => b.addEventListener('click', () => openModal(b.dataset.id, false)));
        document.querySelectorAll('.btn-ret-rmgp').forEach(b => b.addEventListener('click', () => openModal(b.dataset.id, true)));
        document.querySelectorAll('.btn-print-rmgp').forEach(b => b.addEventListener('click', () => printRmGpA4(b.dataset.id)));
        document.getElementById('printViewRmGpBtn')?.addEventListener('click', () => { if (activeId) printRmGpA4(activeId); });
        document.getElementById('closeViewRmGpBtn')?.addEventListener('click', () => { viewOv.classList.remove('open'); document.body.style.overflow = ''; });
        document.getElementById('closeViewRmGpFooterBtn')?.addEventListener('click', () => { viewOv.classList.remove('open'); document.body.style.overflow = ''; });

        const searchIn = document.getElementById('rmGpSearchInput');
        const tbody = document.getElementById('rmGpTableBody');
        function filterRows() {
            const q = (searchIn?.value || '').trim().toLowerCase();
            tbody?.querySelectorAll('tr:not(.empty-state-row)').forEach(tr => {
                tr.style.display = (!q || tr.textContent.toLowerCase().includes(q)) ? '' : 'none';
            });
        }
        searchIn?.addEventListener('input', filterRows);
        document.getElementById('resetFiltersBtn')?.addEventListener('click', () => { if (searchIn) searchIn.value = ''; filterRows(); });
    });
    </script>

<?php include_once __DIR__ . '/viros_footer.php'; ?>
