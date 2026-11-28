<?php
$page_title = "RGP Register";
$extra_css  = ['viros_css/viros_customers.css'];

require_once 'viros_config/viros_db.php';

// 1. Fetch RGP Register with Overdue Days Calculation
$sql = "
    SELECT gp.id, gp.gp_no, gp.customer_code, gp.party_name, gp.purpose, gp.vehicle_no, gp.gp_status,
           CONVERT(VARCHAR(10), gp.gp_date, 120) AS gp_date_str,
           CONVERT(VARCHAR(10), gp.expected_return_date, 120) AS exp_ret_str,
           CASE WHEN gp.gp_status IN ('out', 'partial_returned') AND gp.expected_return_date IS NOT NULL
                THEN DATEDIFF(day, gp.expected_return_date, CAST(GETDATE() AS DATE))
                ELSE 0 END AS overdue_days,
           ISNULL((SELECT SUM(gi.out_qty) FROM [dbo].[ve_gate_pass_items] gi WHERE gi.gp_id = gp.id), 0) AS total_out,
           ISNULL((SELECT SUM(gi.returned_qty) FROM [dbo].[ve_gate_pass_items] gi WHERE gi.gp_id = gp.id), 0) AS total_ret
    FROM [dbo].[ve_gate_passes] gp
    WHERE gp.gp_type = 'RGP'
    ORDER BY overdue_days DESC, gp.id DESC
";
$stmt = @sqlsrv_query($conn, $sql);
$rows = [];
$totRgp = 0; $openCnt = 0; $overdueCnt = 0; $pendQty = 0.0;
while ($stmt && $r = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
    $rows[] = $r;
    $totRgp++;
    $pend = max(0.0, (float)$r['total_out'] - (float)$r['total_ret']);
    if ($r['gp_status'] !== 'returned') {
        $openCnt++;
        $pendQty += $pend;
        if ((int)$r['overdue_days'] > 0) $overdueCnt++;
    }
}

function fmtR($val) {
    return rtrim(rtrim(number_format((float)$val, 4, '.', ','), '0'), '.');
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
                    <span class="cust-breadcrumb-link">Reports &amp; MIS</span>
                    <span class="cust-breadcrumb-separator">/</span>
                    <span class="cust-breadcrumb-current">RGP Overdue Register</span>
                    <span class="cust-badge-count"><?= number_format($totRgp) ?> RGPs</span>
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
                    <button type="button" class="cust-btn cust-btn-secondary" id="exportCsvBtn"><span>Export CSV</span></button>
                    <button type="button" class="cust-btn cust-btn-primary" id="printReportBtn"><span>Print A4 Register</span></button>
                </div>
            </div>

            <!-- 2. KPI Summary Ribbon -->
            <div class="cust-stats-grid" style="grid-template-columns: repeat(4, 1fr);">
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Total RGPs</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($totRgp) ?></span>
                            <span class="cust-stat-badge badge-neutral">Issued</span>
                        </div>
                    </div>
                </div>
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Open RGPs</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value" style="color:#d97706;"><?= number_format($openCnt) ?></span>
                            <span class="cust-stat-badge badge-neutral">Pending Return</span>
                        </div>
                    </div>
                </div>
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Overdue RGPs</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value" style="color:#dc2626;"><?= number_format($overdueCnt) ?></span>
                            <span class="cust-stat-badge badge-neutral">Action Needed</span>
                        </div>
                    </div>
                </div>
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Pending Return Qty</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value" style="color:#1e40af;"><?= fmtR($pendQty) ?></span>
                            <span class="cust-stat-badge badge-up">Units Out</span>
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
                        <input type="text" class="cust-search-input" id="regSearchInput" placeholder="Search RGP No, Customer, Purpose...">
                    </div>
                    <select class="cust-filter-select" id="overdueFilter">
                        <option value="">All RGPs</option>
                        <option value="overdue">Overdue Only</option>
                        <option value="open">Open (Pending Return)</option>
                        <option value="returned">Returned / Closed</option>
                    </select>
                </div>
                <div class="cust-filter-right">
                    <button type="button" class="cust-btn cust-btn-secondary" id="resetFiltersBtn">Reset</button>
                </div>
            </div>

            <!-- 4. RGP Overdue Register Table (Single-Line Rows) -->
            <div class="cust-table-card">
                <div class="cust-table-wrap">
                    <table class="cust-table" id="regTable">
                        <thead>
                            <tr>
                                <th>RGP No</th>
                                <th>Issue Date</th>
                                <th>Customer / Party</th>
                                <th>Purpose</th>
                                <th>Out Qty</th>
                                <th>Returned Qty</th>
                                <th>Pending Qty</th>
                                <th>Expected Return</th>
                                <th>Overdue</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody id="regTableBody">
                            <?php if (empty($rows)): ?>
                                <tr class="empty-state-row">
                                    <td colspan="10" style="text-align:center;padding:36px;color:#64748b;">No RGP records found.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($rows as $r):
                                    $out  = (float)$r['total_out'];
                                    $ret  = (float)$r['total_ret'];
                                    $pend = max(0.0, $out - $ret);
                                    $ovd  = (int)$r['overdue_days'];
                                    $st   = $r['gp_status'] ?? 'out';
                                    $isOvd = ($st !== 'returned' && $ovd > 0);
                                    $fltTag = $st === 'returned' ? 'returned' : ($isOvd ? 'overdue' : 'open');
                                    $badgeCls = $st === 'returned' ? 'badge-active' : ($isOvd ? 'badge-on-hold' : 'badge-neutral');
                                    $stLabel = $st === 'returned' ? 'Returned' : ($isOvd ? 'Overdue' : ($st === 'partial_returned' ? 'Partial' : 'Open'));
                                ?>
                                <tr data-state="<?= $fltTag ?>">
                                    <td style="white-space:nowrap;font-family:monospace;font-weight:700;"><?= htmlspecialchars($r['gp_no']) ?></td>
                                    <td style="white-space:nowrap;color:#64748b;"><?= htmlspecialchars($r['gp_date_str']) ?></td>
                                    <td style="white-space:nowrap;font-weight:500;"><?= htmlspecialchars($r['party_name']) ?></td>
                                    <td style="white-space:nowrap;color:#475569;"><?= htmlspecialchars($r['purpose'] ?: '-') ?></td>
                                    <td style="white-space:nowrap;font-weight:700;"><?= fmtR($out) ?></td>
                                    <td style="white-space:nowrap;color:#16a34a;font-weight:700;"><?= fmtR($ret) ?></td>
                                    <td style="white-space:nowrap;color:#1e40af;font-weight:700;"><?= fmtR($pend) ?></td>
                                    <td style="white-space:nowrap;color:#64748b;"><?= htmlspecialchars($r['exp_ret_str'] ?: '-') ?></td>
                                    <td style="white-space:nowrap;font-weight:700;color:<?= $isOvd ? '#dc2626' : '#64748b' ?>;"><?= $isOvd ? ($ovd . ' Days') : '-' ?></td>
                                    <td style="white-space:nowrap;"><span class="cust-badge <?= $badgeCls ?>"><span class="cust-badge-dot"></span> <?= $stLabel ?></span></td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <div class="cust-pagination-bar">
                    <span class="cust-page-info" id="paginationInfo">Showing <strong><?= count($rows) ?></strong> of <strong><?= count($rows) ?></strong> RGPs</span>
                </div>
            </div>

        </div>
    </main>

    <script>
    document.addEventListener('DOMContentLoaded', function () {
        const searchIn  = document.getElementById('regSearchInput');
        const ovFilter  = document.getElementById('overdueFilter');
        const tableBody = document.getElementById('regTableBody');
        const pageInfo  = document.getElementById('paginationInfo');

        function filterRows() {
            const q  = (searchIn?.value || '').trim().toLowerCase();
            const st = (ovFilter?.value || '').trim().toLowerCase();
            const rows = Array.from(tableBody?.querySelectorAll('tr:not(.empty-state-row)') || []);
            let cnt = 0;
            rows.forEach(tr => {
                const state = tr.dataset.state || '';
                const matchSt = !st || (st === 'open' ? (state === 'open' || state === 'overdue') : state === st);
                const ok = (!q || tr.textContent.toLowerCase().includes(q)) && matchSt;
                tr.style.display = ok ? '' : 'none';
                if (ok) cnt++;
            });
            if (pageInfo) pageInfo.innerHTML = `Showing <strong>${cnt}</strong> of <strong>${rows.length}</strong> RGPs`;
        }
        searchIn?.addEventListener('input', filterRows);
        ovFilter?.addEventListener('change', filterRows);
        document.getElementById('resetFiltersBtn')?.addEventListener('click', () => {
            if (searchIn) searchIn.value = '';
            if (ovFilter) ovFilter.value = '';
            if (window.VirosDropdown) window.VirosDropdown.sync(document);
            filterRows();
        });

        document.getElementById('exportCsvBtn')?.addEventListener('click', () => {
            const table = document.getElementById('regTable');
            const lines = [];
            table.querySelectorAll('tr').forEach(tr => {
                if (tr.style.display === 'none' || tr.classList.contains('empty-state-row')) return;
                const cols = Array.from(tr.querySelectorAll('th, td')).map(td => `"${td.textContent.trim().replace(/"/g, '""')}"`);
                lines.push(cols.join(','));
            });
            const blob = new Blob([lines.join('\n')], { type: 'text/csv;charset=utf-8;' });
            const a = document.createElement('a');
            a.href = URL.createObjectURL(blob);
            a.download = `RGP_Overdue_Register_${new Date().toISOString().slice(0,10)}.csv`;
            a.click();
        });

        document.getElementById('printReportBtn')?.addEventListener('click', () => {
            const logoUrl = new URL('viros_images/viros_logo.png', window.location.href).href;
            const rowsHtml = Array.from(tableBody.querySelectorAll('tr:not(.empty-state-row)'))
                .filter(tr => tr.style.display !== 'none')
                .map(tr => `<tr>${tr.innerHTML}</tr>`).join('');
            const w = window.open('', '_blank', 'width=1000,height=740');
            w.document.write(`<!DOCTYPE html><html><head><title>RGP Overdue Register - IntegralEMS</title>
                <style>
                    @page { size: A4 landscape; margin: 10mm; } * { box-sizing: border-box; }
                    body { font-family: Arial, sans-serif; font-size: 11px; color: #0f172a; margin: 0; padding: 10px; }
                    .hdr { display: flex; justify-content: space-between; align-items: center; border-bottom: 2px solid #0f172a; padding-bottom: 8px; margin-bottom: 12px; }
                    table { width: 100%; border-collapse: collapse; }
                    th, td { border: 1px solid #94a3b8; padding: 6px 7px; text-align: left; }
                    th { background: #e2e8f0; font-size: 10px; text-transform: uppercase; }
                </style></head><body>
                <div class="hdr">
                    <div style="display:flex;align-items:center;gap:10px;"><img src="${logoUrl}" style="height:38px;" onerror="this.style.display='none'"><div><strong style="font-size:15px;">IntegralEMS</strong><div style="font-size:10px;color:#475569;">RGP Overdue Register</div></div></div>
                    <div style="text-align:right;"><strong>Printed:</strong> ${new Date().toLocaleDateString()}</div>
                </div>
                <table><thead><tr><th>RGP No</th><th>Date</th><th>Customer / Party</th><th>Purpose</th><th>Out Qty</th><th>Returned</th><th>Pending</th><th>Expected Return</th><th>Overdue</th><th>Status</th></tr></thead><tbody>${rowsHtml}</tbody></table>
                <script>window.onload = function(){ window.print(); };<\/script>
            </body></html>`);
            w.document.close();
        });
    });
    </script>

<?php include_once 'viros_includes/viros_footer.php'; ?>
