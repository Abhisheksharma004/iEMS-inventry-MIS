<?php
$page_title = "Process Loss";
$extra_css  = ['viros_css/viros_customers.css'];

require_once 'viros_config/viros_db.php';

// 1. Fetch Process Loss & Scrap Records (MES Rejections + Rework Scrap + PDI Rejects)
$sql = "
    SELECT CONVERT(VARCHAR(10), CAST(pl.created_at AS DATE), 120) AS log_date,
           'MES Line' AS loss_source,
           pl.customer_code,
           ISNULL(c.customer_name, pl.customer_code) AS customer_name,
           pl.req_no, pl.part_number,
           pl.process_name + ' (' + pl.target_floor + ')' AS stage_info,
           ISNULL(pl.rework_qty, 0) AS rw_qty,
           pl.rej_qty AS scrap_qty,
           ISNULL(NULLIF(pl.rej_reason, ''), pl.remarks) AS reason_text
    FROM [dbo].[ve_production_logs] pl
    LEFT JOIN [dbo].[ve_customers] c ON pl.customer_code = c.customer_code
    WHERE pl.rej_qty > 0 OR ISNULL(pl.rework_qty, 0) > 0

    UNION ALL

    SELECT CONVERT(VARCHAR(10), CAST(rw.created_at AS DATE), 120) AS log_date,
           'Rework Scrap' AS loss_source,
           rw.customer_code,
           ISNULL(c.customer_name, rw.customer_code) AS customer_name,
           rw.req_no, rw.part_number,
           rw.process_code AS stage_info,
           rw.rework_ok_qty AS rw_qty,
           rw.scrap_qty AS scrap_qty,
           rw.remarks AS reason_text
    FROM [dbo].[ve_rework_logs] rw
    LEFT JOIN [dbo].[ve_customers] c ON rw.customer_code = c.customer_code
    WHERE rw.scrap_qty > 0

    UNION ALL

    SELECT CONVERT(VARCHAR(10), q.pdi_date, 120) AS log_date,
           'PDI Reject' AS loss_source,
           q.customer_code,
           ISNULL(c.customer_name, q.customer_code) AS customer_name,
           q.req_no, q.part_number,
           q.pdi_no AS stage_info,
           0 AS rw_qty,
           q.rejected_qty AS scrap_qty,
           q.remarks AS reason_text
    FROM [dbo].[ve_pdi_inspections] q
    LEFT JOIN [dbo].[ve_customers] c ON q.customer_code = c.customer_code
    WHERE q.rejected_qty > 0

    ORDER BY log_date DESC, req_no DESC
";
$stmt = @sqlsrv_query($conn, $sql);
$rows = [];
$mesRej = 0.0; $rwScrap = 0.0; $pdiRej = 0.0; $totRw = 0.0;
while ($stmt && $r = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
    $rows[] = $r;
    $totRw += (float)$r['rw_qty'];
    if ($r['loss_source'] === 'MES Line') $mesRej += (float)$r['scrap_qty'];
    elseif ($r['loss_source'] === 'Rework Scrap') $rwScrap += (float)$r['scrap_qty'];
    else $pdiRej += (float)$r['scrap_qty'];
}
$totalLoss = $mesRej + $rwScrap + $pdiRej;

$custStmt = sqlsrv_query($conn, "SELECT customer_code, customer_name FROM [dbo].[ve_customers] WHERE account_status = 'active' ORDER BY customer_name ASC");
$customersList = [];
while ($custStmt && $cr = sqlsrv_fetch_array($custStmt, SQLSRV_FETCH_ASSOC)) {
    $customersList[] = $cr;
}

function fmtL($val) {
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
                    <span class="cust-breadcrumb-current">Process Loss &amp; Scrap</span>
                    <span class="cust-badge-count"><?= number_format(count($rows)) ?> Records</span>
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
                    <button type="button" class="cust-btn cust-btn-primary" id="printReportBtn"><span>Print A4 Report</span></button>
                </div>
            </div>

            <!-- 2. KPI Summary Ribbon -->
            <div class="cust-stats-grid" style="grid-template-columns: repeat(4, 1fr);">
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">MES Line Rejections</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value" style="color:#dc2626;"><?= fmtL($mesRej) ?></span>
                            <span class="cust-stat-badge badge-neutral">Floor</span>
                        </div>
                    </div>
                </div>
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Rework Scrap</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value" style="color:#dc2626;"><?= fmtL($rwScrap) ?></span>
                            <span class="cust-stat-badge badge-neutral">Unrecoverable</span>
                        </div>
                    </div>
                </div>
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">PDI Rejections</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value" style="color:#d97706;"><?= fmtL($pdiRej) ?></span>
                            <span class="cust-stat-badge badge-neutral">Final QC</span>
                        </div>
                    </div>
                </div>
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Total Loss / Scrap</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value" style="color:#b91c1c;"><?= fmtL($totalLoss) ?></span>
                            <span class="cust-stat-badge badge-neutral">PCBs</span>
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
                        <input type="text" class="cust-search-input" id="lossSearchInput" placeholder="Search Customer, Job Card, Part, Reason...">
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

            <!-- 4. Process Loss Table (Single-Line Rows) -->
            <div class="cust-table-card">
                <div class="cust-table-wrap">
                    <table class="cust-table" id="lossTable">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Source</th>
                                <th>Customer</th>
                                <th>Job Card</th>
                                <th>Part Number</th>
                                <th>Stage / Process</th>
                                <th>Rework Qty</th>
                                <th>Scrap / Rej Qty</th>
                                <th>Reason / Remarks</th>
                            </tr>
                        </thead>
                        <tbody id="lossTableBody">
                            <?php if (empty($rows)): ?>
                                <tr class="empty-state-row">
                                    <td colspan="9" style="text-align:center;padding:36px;color:#64748b;">No process loss or scrap entries found.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($rows as $r):
                                    $srcCls = $r['loss_source'] === 'MES Line' ? 'badge-neutral' : ($r['loss_source'] === 'Rework Scrap' ? 'badge-on-hold' : 'badge-active');
                                ?>
                                <tr data-customer="<?= strtolower(htmlspecialchars($r['customer_code'])) ?>">
                                    <td style="white-space:nowrap;color:#64748b;"><?= htmlspecialchars($r['log_date']) ?></td>
                                    <td style="white-space:nowrap;"><span class="cust-badge <?= $srcCls ?>"><?= htmlspecialchars($r['loss_source']) ?></span></td>
                                    <td style="white-space:nowrap;font-weight:500;"><?= htmlspecialchars($r['customer_name']) ?></td>
                                    <td style="white-space:nowrap;font-family:monospace;font-weight:700;"><?= htmlspecialchars($r['req_no']) ?></td>
                                    <td style="white-space:nowrap;font-family:monospace;font-weight:600;"><?= htmlspecialchars($r['part_number']) ?></td>
                                    <td style="white-space:nowrap;color:#475569;"><?= htmlspecialchars($r['stage_info']) ?></td>
                                    <td style="white-space:nowrap;font-weight:700;color:#d97706;"><?= fmtL($r['rw_qty']) ?></td>
                                    <td style="white-space:nowrap;font-weight:700;color:#dc2626;"><?= fmtL($r['scrap_qty']) ?></td>
                                    <td style="white-space:nowrap;color:#64748b;"><?= htmlspecialchars($r['reason_text'] ?: '-') ?></td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <div class="cust-pagination-bar">
                    <span class="cust-page-info" id="paginationInfo">Showing <strong><?= count($rows) ?></strong> of <strong><?= count($rows) ?></strong> Records</span>
                </div>
            </div>

        </div>
    </main>

    <script>
    document.addEventListener('DOMContentLoaded', function () {
        const searchIn   = document.getElementById('lossSearchInput');
        const custFilter = document.getElementById('customerFilter');
        const tableBody  = document.getElementById('lossTableBody');
        const pageInfo   = document.getElementById('paginationInfo');

        function filterRows() {
            const q  = (searchIn?.value || '').trim().toLowerCase();
            const cu = (custFilter?.value || '').trim().toLowerCase();
            const rows = Array.from(tableBody?.querySelectorAll('tr:not(.empty-state-row)') || []);
            let cnt = 0;
            rows.forEach(tr => {
                const ok = (!q || tr.textContent.toLowerCase().includes(q)) && (!cu || tr.dataset.customer === cu);
                tr.style.display = ok ? '' : 'none';
                if (ok) cnt++;
            });
            if (pageInfo) pageInfo.innerHTML = `Showing <strong>${cnt}</strong> of <strong>${rows.length}</strong> Records`;
        }
        searchIn?.addEventListener('input', filterRows);
        custFilter?.addEventListener('change', filterRows);
        document.getElementById('resetFiltersBtn')?.addEventListener('click', () => {
            if (searchIn) searchIn.value = '';
            if (custFilter) custFilter.value = '';
            if (window.VirosDropdown) window.VirosDropdown.sync(document);
            filterRows();
        });

        document.getElementById('exportCsvBtn')?.addEventListener('click', () => {
            const table = document.getElementById('lossTable');
            const lines = [];
            table.querySelectorAll('tr').forEach(tr => {
                if (tr.style.display === 'none' || tr.classList.contains('empty-state-row')) return;
                const cols = Array.from(tr.querySelectorAll('th, td')).map(td => `"${td.textContent.trim().replace(/"/g, '""')}"`);
                lines.push(cols.join(','));
            });
            const blob = new Blob([lines.join('\n')], { type: 'text/csv;charset=utf-8;' });
            const a = document.createElement('a');
            a.href = URL.createObjectURL(blob);
            a.download = `Process_Loss_Scrap_${new Date().toISOString().slice(0,10)}.csv`;
            a.click();
        });

        document.getElementById('printReportBtn')?.addEventListener('click', () => {
            const logoUrl = new URL('viros_images/viros_logo.png', window.location.href).href;
            const rowsHtml = Array.from(tableBody.querySelectorAll('tr:not(.empty-state-row)'))
                .filter(tr => tr.style.display !== 'none')
                .map(tr => `<tr>${tr.innerHTML}</tr>`).join('');
            const w = window.open('', '_blank', 'width=1000,height=740');
            w.document.write(`<!DOCTYPE html><html><head><title>Process Loss &amp; Scrap - IntegralEMS</title>
                <style>
                    @page { size: A4 landscape; margin: 10mm; } * { box-sizing: border-box; }
                    body { font-family: Arial, sans-serif; font-size: 11px; color: #0f172a; margin: 0; padding: 10px; }
                    .hdr { display: flex; justify-content: space-between; align-items: center; border-bottom: 2px solid #0f172a; padding-bottom: 8px; margin-bottom: 12px; }
                    table { width: 100%; border-collapse: collapse; }
                    th, td { border: 1px solid #94a3b8; padding: 6px 7px; text-align: left; }
                    th { background: #e2e8f0; font-size: 10px; text-transform: uppercase; }
                </style></head><body>
                <div class="hdr">
                    <div style="display:flex;align-items:center;gap:10px;"><img src="${logoUrl}" style="height:38px;" onerror="this.style.display='none'"><div><strong style="font-size:15px;">IntegralEMS</strong><div style="font-size:10px;color:#475569;">Process Loss &amp; Scrap Report</div></div></div>
                    <div style="text-align:right;"><strong>Printed:</strong> ${new Date().toLocaleDateString()}</div>
                </div>
                <table><thead><tr><th>Date</th><th>Source</th><th>Customer</th><th>Job Card</th><th>Part No</th><th>Stage / Process</th><th>Rework Qty</th><th>Scrap / Rej</th><th>Reason</th></tr></thead><tbody>${rowsHtml}</tbody></table>
                <script>window.onload = function(){ window.print(); };<\/script>
            </body></html>`);
            w.document.close();
        });
    });
    </script>

<?php include_once 'viros_includes/viros_footer.php'; ?>
