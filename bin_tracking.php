<?php
$page_title = "BIN Tracking";
$extra_css  = ['viros_css/viros_customers.css'];

require_once 'viros_config/viros_db.php';

// 1. KPI Summary
$statSql = "
    SELECT 
        COUNT(*) AS total_bins,
        SUM(CASE WHEN current_status = 'Available' THEN 1 ELSE 0 END) AS avail_bins,
        SUM(CASE WHEN current_status = 'Occupied' THEN 1 ELSE 0 END) AS occ_bins,
        SUM(CASE WHEN current_status IN ('In-Transit', 'Customer Premises') THEN 1 ELSE 0 END) AS transit_bins
    FROM [dbo].[ve_bins]
    WHERE status = 'active'
";
$statStmt = sqlsrv_query($conn, $statSql);
$stats = ($statStmt && $r = sqlsrv_fetch_array($statStmt, SQLSRV_FETCH_ASSOC)) ? $r : [
    'total_bins' => 0, 'avail_bins' => 0, 'occ_bins' => 0, 'transit_bins' => 0
];
$totalBins   = (int)($stats['total_bins'] ?? 0);
$availBins   = (int)($stats['avail_bins'] ?? 0);
$occBins     = (int)($stats['occ_bins'] ?? 0);
$transitBins = (int)($stats['transit_bins'] ?? 0);

// 2. Fetch Active BINs
$bSql = "
    SELECT b.*, ISNULL(b.store_type, 'FG Store') AS store_type, CONVERT(VARCHAR(16), b.updated_at, 120) AS updated_str,
           CASE WHEN b.customer_code = 'ALL' THEN 'Company Owned / General' ELSE c.customer_name END AS customer_display
    FROM [dbo].[ve_bins] b
    LEFT JOIN [dbo].[ve_customers] c ON b.customer_code = c.customer_code
    WHERE b.status = 'active'
    ORDER BY CASE WHEN b.current_status IN ('In-Transit', 'Customer Premises') THEN 0 WHEN b.current_status = 'Occupied' THEN 1 ELSE 2 END ASC, b.bin_code ASC
";
$bStmt = sqlsrv_query($conn, $bSql);
$binsList = [];
while ($bStmt && $row = sqlsrv_fetch_array($bStmt, SQLSRV_FETCH_ASSOC)) {
    $binsList[] = $row;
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
                    <span class="cust-breadcrumb-current">BIN Tracking (Own / Customer)</span>
                    <span class="cust-badge-count"><?= number_format($totalBins) ?> Active BINs</span>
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

                    <button type="button" class="cust-btn cust-btn-secondary" id="exportBtn" title="Export BIN Tracking to CSV">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                            <polyline points="7 10 12 15 17 10"></polyline>
                            <line x1="12" y1="15" x2="12" y2="3"></line>
                        </svg>
                        <span>Export CSV</span>
                    </button>

                    <button type="button" class="cust-btn cust-btn-primary" id="scanBinReturnBtn">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                            <polyline points="1 4 1 10 7 10"></polyline>
                            <path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"></path>
                        </svg>
                        <span>Scan BIN Return</span>
                    </button>
                </div>
            </div>

            <!-- 2. KPI Summary Ribbon -->
            <div class="cust-stats-grid" style="grid-template-columns: repeat(4, 1fr);">
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Total Active BINs</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($totalBins) ?></span>
                            <span class="cust-stat-badge badge-neutral">Assets</span>
                        </div>
                    </div>
                </div>
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Available (Empty)</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value" style="color:#16a34a;"><?= number_format($availBins) ?></span>
                            <span class="cust-stat-badge badge-up">Ready</span>
                        </div>
                    </div>
                </div>
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Occupied (FG Store)</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($occBins) ?></span>
                            <span class="cust-stat-badge badge-neutral">Packed</span>
                        </div>
                    </div>
                </div>
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">At Customer / Transit</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value" style="color:<?= $transitBins > 0 ? '#d97706' : '#0f172a' ?>;"><?= number_format($transitBins) ?></span>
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
                                <circle cx="11" cy="11" r="8"></circle>
                                <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                            </svg>
                        </span>
                        <input type="text" class="cust-search-input" id="binSearchInput" placeholder="Search BIN code, name, customer, part, location...">
                    </div>

                    <select class="cust-filter-select" id="typeFilter">
                        <option value="">All BIN Types</option>
                        <option value="own bin">Own BIN</option>
                        <option value="customer bin">Customer BIN</option>
                        <option value="esd tray">ESD Tray</option>
                    </select>

                    <select class="cust-filter-select" id="statusFilter">
                        <option value="">All Statuses</option>
                        <option value="available">Available</option>
                        <option value="occupied">Occupied</option>
                        <option value="in-transit">In-Transit</option>
                        <option value="customer premises">Customer Premises</option>
                    </select>
                </div>
                <div class="cust-filter-right">
                    <button type="button" class="cust-btn cust-btn-secondary" id="resetFiltersBtn">Reset</button>
                </div>
            </div>

            <!-- 4. BIN Tracking Table -->
            <div class="cust-table-card">
                <div class="cust-table-wrap">
                    <table class="cust-table" id="binTrackTable">
                        <thead>
                            <tr>
                                <th>BIN Code</th>
                                <th>BIN Name</th>
                                <th>Store Type</th>
                                <th>Type</th>
                                <th>Ownership</th>
                                <th>Current Part</th>
                                <th>Qty / Capacity</th>
                                <th>Current Location</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody id="binTrackBody">
                            <?php if (empty($binsList)): ?>
                                <tr class="empty-state-row"><td colspan="9" style="text-align:center;padding:36px;color:#64748b;">No active BINs found in BIN Master.</td></tr>
                            <?php else: ?>
                                <?php foreach ($binsList as $b):
                                    $cst = $b['current_status'] ?? 'Available';
                                    $cstLow = strtolower($cst);
                                    $stType = $b['store_type'] ?? 'FG Store';
                                    $badgeCls = $cstLow === 'available' ? 'badge-active' : ($cstLow === 'occupied' ? 'badge-neutral' : 'badge-on-hold');
                                    $binJson = htmlspecialchars(json_encode([
                                        'bin_code'    => $b['bin_code'],
                                        'bin_name'    => $b['bin_name'],
                                        'store_type'  => $stType,
                                        'bin_type'    => $b['bin_type'],
                                        'customer'    => $b['customer_display'],
                                        'part_number' => $b['current_part_number'] ?: '',
                                        'current_qty' => (int)$b['current_qty'],
                                        'capacity'    => (int)$b['capacity_pcs'],
                                        'location'    => $b['current_location'] ?: '',
                                        'status'      => $cst
                                    ]), ENT_QUOTES, 'UTF-8');
                                ?>
                                <tr data-type="<?= strtolower(htmlspecialchars($b['bin_type'] ?? '')) ?>" data-status="<?= htmlspecialchars($cstLow) ?>" data-bin='<?= $binJson ?>'>
                                    <td style="white-space:nowrap;">
                                        <span class="cust-badge" style="background:#f8fafc;border:1px solid #cbd5e1;font-family:monospace;font-weight:700;"><?= htmlspecialchars($b['bin_code']) ?></span>
                                    </td>
                                    <td style="white-space:nowrap;font-weight:500;color:#0f172a;"><?= htmlspecialchars($b['bin_name']) ?></td>
                                    <td style="white-space:nowrap;"><span class="cust-badge" style="background:#f8fafc;border:1px solid #cbd5e1;font-size:10px;padding:1px 6px;"><?= htmlspecialchars($stType) ?></span></td>
                                    <td style="white-space:nowrap;font-weight:600;"><?= htmlspecialchars($b['bin_type']) ?></td>
                                    <td style="white-space:nowrap;color:#64748b;"><?= htmlspecialchars($b['customer_display']) ?></td>
                                    <td style="white-space:nowrap;font-family:monospace;font-weight:600;">
                                        <?= !empty($b['current_part_number']) ? htmlspecialchars($b['current_part_number']) : '<span style="color:#94a3b8;font-weight:400;">-</span>' ?>
                                    </td>
                                    <td style="white-space:nowrap;font-weight:700;color:<?= !empty($b['current_part_number']) ? '#16a34a' : '#94a3b8' ?>;">
                                        <?= (int)$b['current_qty'] ?> / <?= (int)$b['capacity_pcs'] ?> PCBs
                                    </td>
                                    <td style="white-space:nowrap;font-family:monospace;font-size:11px;"><?= htmlspecialchars($b['current_location'] ?: '-') ?></td>
                                    <td style="white-space:nowrap;"><span class="cust-badge <?= $badgeCls ?>"><span class="cust-badge-dot"></span> <?= htmlspecialchars($cst) ?></span></td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <div class="cust-pagination-bar">
                    <span class="cust-page-info" id="paginationInfo">Showing <strong><?= count($binsList) ?></strong> of <strong><?= count($binsList) ?></strong> BINs</span>
                </div>
            </div>

        </div>
    </main>

    <!-- Scan BIN Return Drawer -->
    <div class="cust-drawer-overlay" id="binReturnOverlay">
        <div class="cust-drawer" style="max-width: 520px; width: 95%;">
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group"><span class="cust-drawer-title">Receive Returned BIN</span></div>
                <button type="button" class="cust-drawer-close" id="closeBinReturnBtn">&times;</button>
            </div>
            <div class="cust-drawer-body cust-form-simple-body">
                <div class="cust-form-block">
                    <div class="cust-form-block-header">Scan BIN Barcode</div>
                    <div style="display:flex;gap:8px;align-items:center;">
                        <input type="text" class="cust-form-input" id="binScanInput" placeholder="Scan BIN Code (e.g. BIN-CUST-001)..." autocomplete="off" style="font-family:monospace;font-weight:600;flex:1;">
                        <button type="button" class="cust-btn cust-btn-primary" id="lookupBinBtn" style="height:32px;padding:0 14px;">Lookup</button>
                    </div>
                    <div id="binScanBanner" style="display:none;margin-top:8px;padding:8px 10px;border-radius:4px;font-size:11px;border:1px solid;"></div>
                </div>
                <div id="binReturnConfirmArea" style="display:none;" class="cust-form-block">
                    <input type="hidden" id="returnBinId" value="">
                    <div class="cust-form-group full-width">
                        <label class="cust-form-label" for="returnLocInput">Return Store Location</label>
                        <input type="text" class="cust-form-input" id="returnLocInput" value="FG Store">
                    </div>
                </div>
            </div>
            <div class="cust-drawer-footer">
                <button type="button" class="cust-btn cust-btn-secondary" id="cancelBinReturnBtn">Cancel</button>
                <button type="button" class="cust-btn cust-btn-primary" id="confirmBinReturnBtn" style="display:none;">Mark Available (Returned)</button>
            </div>
        </div>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function () {
        const overlay = document.getElementById('binReturnOverlay');
        const scanIn  = document.getElementById('binScanInput');
        const banner  = document.getElementById('binScanBanner');
        const area    = document.getElementById('binReturnConfirmArea');
        const confBtn = document.getElementById('confirmBinReturnBtn');
        const tableBody = document.getElementById('binTrackBody');
        const searchIn  = document.getElementById('binSearchInput');
        const typeFlt   = document.getElementById('typeFilter');
        const stFlt     = document.getElementById('statusFilter');
        const pageInfo  = document.getElementById('paginationInfo');

        function toast(m, t='success') { if (typeof showToast === 'function') showToast(m, t); }
        function openReturnDrawer() {
            scanIn.value = ''; banner.style.display = 'none'; area.style.display = 'none'; confBtn.style.display = 'none';
            overlay.classList.add('open'); document.body.style.overflow = 'hidden';
            setTimeout(() => scanIn.focus(), 100);
        }
        function closeReturnDrawer() { overlay.classList.remove('open'); document.body.style.overflow = ''; }

        document.getElementById('scanBinReturnBtn')?.addEventListener('click', openReturnDrawer);
        document.getElementById('closeBinReturnBtn')?.addEventListener('click', closeReturnDrawer);
        document.getElementById('cancelBinReturnBtn')?.addEventListener('click', closeReturnDrawer);
        overlay?.addEventListener('click', e => { if (e.target === overlay) closeReturnDrawer(); });

        function lookupBin() {
            const code = scanIn.value.trim();
            if (!code) return;
            fetch(`viros_api/viros_bin_tracking.php?action=lookup_bin&code=${encodeURIComponent(code)}`)
                .then(r => r.json())
                .then(res => {
                    banner.style.display = 'block';
                    if (!res.status || !res.data) {
                        banner.style.background = '#fef2f2'; banner.style.borderColor = '#fecaca'; banner.style.color = '#b91c1c';
                        banner.textContent = res.message || 'BIN not found.';
                        area.style.display = 'none'; confBtn.style.display = 'none';
                        return;
                    }
                    const b = res.data;
                    banner.style.background = '#f0fdf4'; banner.style.borderColor = '#bbf7d0'; banner.style.color = '#166534';
                    banner.innerHTML = `<strong>${b.bin_code}</strong> &bull; ${b.bin_type} &bull; Status: <strong>${b.current_status}</strong> (${b.current_location || '-'})`;
                    document.getElementById('returnBinId').value = b.id;
                    area.style.display = 'block'; confBtn.style.display = 'inline-flex';
                });
        }
        scanIn?.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); lookupBin(); } });
        document.getElementById('lookupBinBtn')?.addEventListener('click', lookupBin);

        function submitReturn(binId, loc = 'FG Store') {
            const fd = new FormData();
            fd.append('bin_id', binId);
            fd.append('return_location', loc);
            fetch('viros_api/viros_bin_tracking.php?action=return_bin', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(res => {
                    if (res.status) { toast(res.message, 'success'); closeReturnDrawer(); setTimeout(() => location.reload(), 550); }
                    else toast(res.message || 'Return failed.', 'error');
                });
        }

        confBtn?.addEventListener('click', () => {
            submitReturn(document.getElementById('returnBinId').value, document.getElementById('returnLocInput').value);
        });

        function filterRows() {
            const q = (searchIn?.value || '').trim().toLowerCase();
            const tp = (typeFlt?.value || '').trim().toLowerCase();
            const st = (stFlt?.value || '').trim().toLowerCase();
            const rows = Array.from(tableBody?.querySelectorAll('tr:not(.empty-state-row)') || []);
            let cnt = 0;
            rows.forEach(tr => {
                const ok = (!q || tr.textContent.toLowerCase().includes(q)) && (!tp || tr.dataset.type === tp) && (!st || tr.dataset.status === st);
                tr.style.display = ok ? '' : 'none';
                if (ok) cnt++;
            });
            if (pageInfo) pageInfo.innerHTML = `Showing <strong>${cnt}</strong> of <strong>${rows.length}</strong> BINs`;
        }
        searchIn?.addEventListener('input', filterRows);
        typeFlt?.addEventListener('change', filterRows);
        stFlt?.addEventListener('change', filterRows);
        document.getElementById('resetFiltersBtn')?.addEventListener('click', () => {
            if (searchIn) searchIn.value = '';
            if (typeFlt) typeFlt.value = '';
            if (stFlt) stFlt.value = '';
            if (window.VirosDropdown) window.VirosDropdown.sync(document);
            filterRows();
        });

        document.getElementById('exportBtn')?.addEventListener('click', () => {
            const rows = Array.from(tableBody?.querySelectorAll('tr:not(.empty-state-row)') || []);
            const csv = [['BIN Code', 'BIN Name', 'Store Type', 'BIN Type', 'Customer', 'Current Part Number', 'Current Qty', 'Capacity', 'Location', 'Status']];
            rows.forEach(tr => {
                if (tr.style.display === 'none') return;
                const d = JSON.parse(tr.dataset.bin || '{}');
                csv.push([
                    d.bin_code || '',
                    d.bin_name || '',
                    d.store_type || 'FG Store',
                    d.bin_type || '',
                    d.customer || '',
                    d.part_number || '',
                    d.current_qty ?? 0,
                    d.capacity ?? 0,
                    d.location || '',
                    d.status || ''
                ]);
            });
            const content = '\uFEFF' + csv.map(r => r.map(c => `"${String(c).replace(/"/g, '""')}"`).join(',')).join('\r\n');
            const blob = new Blob([content], { type: 'text/csv;charset=utf-8;' });
            const link = document.createElement('a');
            link.href = URL.createObjectURL(blob);
            link.download = `viros_bin_tracking_${new Date().toISOString().slice(0, 10)}.csv`;
            link.click();
        });
    });
    </script>

<?php include_once 'viros_includes/viros_footer.php'; ?>
