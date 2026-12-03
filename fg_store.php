<?php
$page_title = "FG Store";
$extra_css  = ['viros_css/viros_customers.css'];

require_once 'viros_config/viros_db.php';

// 1. KPI Summary
$totalRacks = 0; $occRacks = 0; $liveLots = 0; $readyPcbs = 0;
$r1 = sqlsrv_query($conn, "SELECT COUNT(*) AS cnt FROM [dbo].[ve_fg_racks] WHERE status = 'active'");
if ($r1 && $row = sqlsrv_fetch_array($r1, SQLSRV_FETCH_ASSOC)) $totalRacks = (int)$row['cnt'];

$r2 = sqlsrv_query($conn, "
    SELECT COUNT(*) AS lots,
           COUNT(DISTINCT NULLIF(rack_code, '')) AS occ_racks,
           ISNULL(SUM(packed_qty - dispatched_qty), 0) AS ready_pcbs
    FROM [dbo].[ve_packing_lots]
    WHERE fg_status IN ('in_fg_store', 'partial_dispatched') AND (packed_qty - dispatched_qty) > 0
");
if ($r2 && $row = sqlsrv_fetch_array($r2, SQLSRV_FETCH_ASSOC)) {
    $liveLots  = (int)$row['lots'];
    $occRacks  = (int)$row['occ_racks'];
    $readyPcbs = (float)$row['ready_pcbs'];
}

// 2. Live FG Stock in Store
$fgSql = "
    SELECT pk.*, CONVERT(VARCHAR(10), pk.pack_date, 120) AS pack_date_str,
           (pk.packed_qty - pk.dispatched_qty) AS avail_qty,
           c.customer_name, bn.bin_type, rk.rack_name
    FROM [dbo].[ve_packing_lots] pk
    LEFT JOIN [dbo].[ve_customers] c ON pk.customer_code = c.customer_code
    LEFT JOIN [dbo].[ve_bins] bn ON pk.bin_code = bn.bin_code
    LEFT JOIN [dbo].[ve_fg_racks] rk ON pk.rack_code = rk.rack_code
    WHERE pk.fg_status IN ('in_fg_store', 'partial_dispatched') AND (pk.packed_qty - pk.dispatched_qty) > 0
    ORDER BY pk.rack_code ASC, pk.id DESC
";
$fgStmt = sqlsrv_query($conn, $fgSql);
$fgList = [];
while ($fgStmt && $row = sqlsrv_fetch_array($fgStmt, SQLSRV_FETCH_ASSOC)) {
    $fgList[] = $row;
}

// 3. Customers & Active FG Racks
$custStmt = sqlsrv_query($conn, "SELECT customer_code, customer_name FROM [dbo].[ve_customers] WHERE account_status = 'active' ORDER BY customer_name ASC");
$customersList = [];
while ($custStmt && $cr = sqlsrv_fetch_array($custStmt, SQLSRV_FETCH_ASSOC)) $customersList[] = $cr;

$rkStmt = sqlsrv_query($conn, "SELECT rack_code, rack_name FROM [dbo].[ve_fg_racks] WHERE status = 'active' ORDER BY rack_code ASC");
$fgRacks = [];
while ($rkStmt && $rr = sqlsrv_fetch_array($rkStmt, SQLSRV_FETCH_ASSOC)) $fgRacks[] = $rr;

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
                    <span class="cust-breadcrumb-current">FG Store (Racks)</span>
                    <span class="cust-badge-count"><?= number_format($liveLots) ?> Live Lots</span>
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

                    <button type="button" class="cust-btn cust-btn-secondary" id="exportBtn" title="Export FG Store Stock to CSV">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                            <polyline points="7 10 12 15 17 10"></polyline>
                            <line x1="12" y1="15" x2="12" y2="3"></line>
                        </svg>
                        <span>Export CSV</span>
                    </button>
                </div>
            </div>

            <!-- 2. KPI Summary Ribbon -->
            <div class="cust-stats-grid" style="grid-template-columns: repeat(4, 1fr);">
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Active FG Racks</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($totalRacks) ?></span>
                            <span class="cust-stat-badge badge-neutral">FG Bay</span>
                        </div>
                    </div>
                </div>
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Occupied Racks</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($occRacks) ?></span>
                            <span class="cust-stat-badge badge-neutral">Holding FG</span>
                        </div>
                    </div>
                </div>
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Live Packed BINs</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($liveLots) ?></span>
                            <span class="cust-stat-badge badge-up">In Store</span>
                        </div>
                    </div>
                </div>
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Ready FG PCBs</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value" style="color:#16a34a;"><?= rtrim(rtrim(number_format($readyPcbs, 2, '.', ','), '0'), '.') ?></span>
                            <span class="cust-stat-badge badge-up">Ready Dispatch</span>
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
                        <input type="text" class="cust-search-input" id="fgSearchInput" placeholder="Search Rack, Pack No, BIN, Part, PDI...">
                    </div>

                    <select class="cust-filter-select" id="rackFilter">
                        <option value="">All FG Racks</option>
                        <?php foreach ($fgRacks as $rk): ?>
                            <option value="<?= strtolower(htmlspecialchars($rk['rack_code'])) ?>"><?= htmlspecialchars($rk['rack_code']) ?> — <?= htmlspecialchars($rk['rack_name']) ?></option>
                        <?php endforeach; ?>
                    </select>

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

            <!-- 4. Live FG Store Table -->
            <div class="cust-table-card">
                <div class="cust-table-wrap">
                    <table class="cust-table" id="fgTable">
                        <thead>
                            <tr>
                                <th>FG Rack</th>
                                <th>Rack Name</th>
                                <th>Pack Lot No</th>
                                <th>Pack Date</th>
                                <th>BIN Code</th>
                                <th>BIN Type</th>
                                <th>PDI No</th>
                                <th>Job Card</th>
                                <th>PO No</th>
                                <th>Part Number</th>
                                <th>Customer</th>
                                <th>Available FG Qty</th>
                                <th class="col-actions">Action</th>
                            </tr>
                        </thead>
                        <tbody id="fgTableBody">
                            <?php if (empty($fgList)): ?>
                                <tr class="empty-state-row">
                                    <td colspan="13" style="text-align:center;padding:36px;color:#64748b;">
                                        FG Store is currently empty. Pack PDI-passed PCBs from <strong>Packing Station</strong>.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($fgList as $fg):
                                    $fgJson = htmlspecialchars(json_encode([
                                        'rack_code'     => $fg['rack_code'] ?: 'Unassigned',
                                        'rack_name'     => $fg['rack_name'] ?: '',
                                        'pack_no'       => $fg['pack_no'],
                                        'pack_date_str' => $fg['pack_date_str'],
                                        'bin_code'      => $fg['bin_code'],
                                        'bin_type'      => $fg['bin_type'] ?: '',
                                        'pdi_no'        => $fg['pdi_no'],
                                        'req_no'        => $fg['req_no'],
                                        'po_number'     => $fg['po_number'] ?: 'Direct BOM',
                                        'part_number'   => $fg['part_number'],
                                        'customer'      => $fg['customer_name'] ?? $fg['customer_code'],
                                        'avail_qty'     => (float)$fg['avail_qty']
                                    ]), ENT_QUOTES, 'UTF-8');
                                ?>
                                <tr data-customer="<?= strtolower(htmlspecialchars($fg['customer_code'])) ?>" data-rack="<?= strtolower(htmlspecialchars($fg['rack_code'] ?? '')) ?>" data-fg='<?= $fgJson ?>'>
                                    <td style="white-space:nowrap;">
                                        <?php if (!empty($fg['rack_code'])): ?>
                                            <span class="cust-badge" style="background:#f0fdf4;border:1px solid #bbf7d0;color:#166534;font-family:monospace;font-weight:700;"><?= htmlspecialchars($fg['rack_code']) ?></span>
                                        <?php else: ?>
                                            <span class="cust-badge badge-on-hold">Unassigned</span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="white-space:nowrap;color:#475569;"><?= htmlspecialchars($fg['rack_name'] ?: '-') ?></td>
                                    <td style="white-space:nowrap;font-family:monospace;font-weight:700;"><?= htmlspecialchars($fg['pack_no']) ?></td>
                                    <td style="white-space:nowrap;color:#64748b;"><?= htmlspecialchars($fg['pack_date_str']) ?></td>
                                    <td style="white-space:nowrap;">
                                        <span class="cust-badge" style="background:#eff6ff;border:1px solid #bfdbfe;color:#1e40af;font-family:monospace;font-size:10px;padding:1px 6px;font-weight:700;"><?= htmlspecialchars($fg['bin_code']) ?></span>
                                    </td>
                                    <td style="white-space:nowrap;color:#475569;"><?= htmlspecialchars($fg['bin_type'] ?: '-') ?></td>
                                    <td style="white-space:nowrap;font-family:monospace;font-weight:600;"><?= htmlspecialchars($fg['pdi_no']) ?></td>
                                    <td style="white-space:nowrap;font-family:monospace;"><?= htmlspecialchars($fg['req_no']) ?></td>
                                    <td style="white-space:nowrap;font-family:monospace;color:#64748b;"><?= htmlspecialchars($fg['po_number'] ?: 'Direct BOM') ?></td>
                                    <td style="white-space:nowrap;font-family:monospace;font-weight:600;"><?= htmlspecialchars($fg['part_number']) ?></td>
                                    <td style="white-space:nowrap;"><?= htmlspecialchars($fg['customer_name'] ?? $fg['customer_code']) ?></td>
                                    <td style="white-space:nowrap;color:#16a34a;font-weight:700;"><?= rtrim(rtrim(number_format((float)$fg['avail_qty'], 4, '.', ''), '0'), '.') ?> PCBs</td>
                                    <td style="text-align:right;white-space:nowrap;">
                                        <button type="button" class="cust-btn cust-btn-secondary btn-move-rack"
                                                data-pack-id="<?= (int)$fg['id'] ?>"
                                                data-pack-no="<?= htmlspecialchars($fg['pack_no']) ?>"
                                                data-bin-code="<?= htmlspecialchars($fg['bin_code']) ?>"
                                                data-cur-rack="<?= htmlspecialchars($fg['rack_code'] ?? '') ?>"
                                                style="height:24px;font-size:10.5px;padding:0 10px;">
                                            Move Rack
                                        </button>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <div class="cust-pagination-bar">
                    <span class="cust-page-info" id="paginationInfo">Showing <strong><?= count($fgList) ?></strong> of <strong><?= count($fgList) ?></strong> FG Lots</span>
                </div>
            </div>

        </div>
    </main>

    <!-- Move FG Rack Drawer -->
    <div class="cust-drawer-overlay" id="moveRackOverlay">
        <div class="cust-drawer" style="max-width: 440px; width: 95%;">
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group"><span class="cust-drawer-title" id="moveRackTitle">Move FG Rack</span></div>
                <button type="button" class="cust-drawer-close" id="closeMoveRackBtn">&times;</button>
            </div>
            <form id="moveRackForm" class="cust-drawer-body cust-form-simple-body">
                <input type="hidden" id="movePackId" name="pack_id" value="">
                <div class="cust-form-block">
                    <div class="cust-form-block-header" id="moveRackInfo">Select New FG Rack</div>
                    <div class="cust-form-group full-width">
                        <label class="cust-form-label" for="moveNewRack">Target FG Rack <span class="req">*</span></label>
                        <select class="cust-form-select" id="moveNewRack" name="rack_code" required>
                            <option value="">-- Select FG Rack --</option>
                            <?php foreach ($fgRacks as $rk): ?>
                                <option value="<?= htmlspecialchars($rk['rack_code']) ?>"><?= htmlspecialchars($rk['rack_code']) ?> — <?= htmlspecialchars($rk['rack_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </form>
            <div class="cust-drawer-footer">
                <button type="button" class="cust-btn cust-btn-secondary" id="cancelMoveRackBtn">Cancel</button>
                <button type="submit" form="moveRackForm" class="cust-btn cust-btn-primary">Confirm Move</button>
            </div>
        </div>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function () {
        const overlay = document.getElementById('moveRackOverlay');
        const form = document.getElementById('moveRackForm');
        const tableBody = document.getElementById('fgTableBody');
        const searchIn = document.getElementById('fgSearchInput');
        const rackFlt = document.getElementById('rackFilter');
        const custFlt = document.getElementById('customerFilter');
        const pageInfo = document.getElementById('paginationInfo');

        document.querySelectorAll('.btn-move-rack').forEach(btn => {
            btn.addEventListener('click', function () {
                document.getElementById('movePackId').value = this.dataset.packId;
                document.getElementById('moveRackInfo').textContent = `${this.dataset.packNo} (${this.dataset.binCode}) — Current: ${this.dataset.curRack || 'Unassigned'}`;
                document.getElementById('moveNewRack').value = this.dataset.curRack || '';
                if (window.VirosDropdown && form) window.VirosDropdown.sync(form);
                overlay.classList.add('open');
                document.body.style.overflow = 'hidden';
            });
        });

        function closeMove() { overlay.classList.remove('open'); document.body.style.overflow = ''; }
        document.getElementById('closeMoveRackBtn')?.addEventListener('click', closeMove);
        document.getElementById('cancelMoveRackBtn')?.addEventListener('click', closeMove);
        overlay?.addEventListener('click', e => { if (e.target === overlay) closeMove(); });

        form?.addEventListener('submit', function (e) {
            e.preventDefault();
            fetch('viros_api/viros_bin_tracking.php?action=move_fg_rack', { method: 'POST', body: new FormData(form) })
                .then(r => r.json())
                .then(res => {
                    if (res.status) {
                        if (typeof showToast === 'function') showToast(res.message, 'success');
                        closeMove();
                        setTimeout(() => location.reload(), 550);
                    } else if (typeof showToast === 'function') showToast(res.message || 'Move failed.', 'error');
                });
        });

        function filterRows() {
            const q = (searchIn?.value || '').trim().toLowerCase();
            const rk = (rackFlt?.value || '').trim().toLowerCase();
            const cu = (custFlt?.value || '').trim().toLowerCase();
            const rows = Array.from(tableBody?.querySelectorAll('tr:not(.empty-state-row)') || []);
            let cnt = 0;
            rows.forEach(tr => {
                const ok = (!q || tr.textContent.toLowerCase().includes(q)) && (!rk || tr.dataset.rack === rk) && (!cu || tr.dataset.customer === cu);
                tr.style.display = ok ? '' : 'none';
                if (ok) cnt++;
            });
            if (pageInfo) pageInfo.innerHTML = `Showing <strong>${cnt}</strong> of <strong>${rows.length}</strong> FG Lots`;
        }
        searchIn?.addEventListener('input', filterRows);
        rackFlt?.addEventListener('change', filterRows);
        custFlt?.addEventListener('change', filterRows);
        document.getElementById('resetFiltersBtn')?.addEventListener('click', () => {
            if (searchIn) searchIn.value = '';
            if (rackFlt) rackFlt.value = '';
            if (custFlt) custFlt.value = '';
            if (window.VirosDropdown) window.VirosDropdown.sync(document);
            filterRows();
        });

        document.getElementById('exportBtn')?.addEventListener('click', () => {
            const rows = Array.from(tableBody?.querySelectorAll('tr:not(.empty-state-row)') || []);
            const csv = [['Rack Code', 'Rack Name', 'Pack No', 'Pack Date', 'BIN Code', 'BIN Type', 'PDI No', 'Job / Req No', 'PO Number', 'Part Number', 'Customer', 'Available Qty']];
            rows.forEach(tr => {
                if (tr.style.display === 'none') return;
                const d = JSON.parse(tr.dataset.fg || '{}');
                csv.push([
                    d.rack_code || '',
                    d.rack_name || '',
                    d.pack_no || '',
                    d.pack_date_str || '',
                    d.bin_code || '',
                    d.bin_type || '',
                    d.pdi_no || '',
                    d.req_no || '',
                    d.po_number || '',
                    d.part_number || '',
                    d.customer || '',
                    d.avail_qty || 0
                ]);
            });
            const content = '\uFEFF' + csv.map(r => r.map(c => `"${String(c).replace(/"/g, '""')}"`).join(',')).join('\r\n');
            const blob = new Blob([content], { type: 'text/csv;charset=utf-8;' });
            const link = document.createElement('a');
            link.href = URL.createObjectURL(blob);
            link.download = `viros_fg_store_${new Date().toISOString().slice(0, 10)}.csv`;
            link.click();
        });
    });
    </script>

<?php include_once 'viros_includes/viros_footer.php'; ?>
