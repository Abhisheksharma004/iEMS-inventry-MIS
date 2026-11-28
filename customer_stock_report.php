<?php
$page_title = "Customer Stock Report";
$extra_css  = ['viros_css/viros_customers.css'];

require_once 'viros_config/viros_db.php';

// 1. Fetch Customer-wise Consolidated Stock Summary
$sql = "
    SELECT c.customer_code, c.customer_name, c.account_status,
           ISNULL(sl.total_in, 0) AS rm_inward,
           ISNULL(sl.total_out, 0) AS rm_issued,
           ISNULL(sb.rm_bal, 0) AS rm_balance,
           ISNULL(rq.jc_cnt, 0) AS job_cards,
           ISNULL(pk.fg_packed, 0) AS fg_packed,
           ISNULL(pk.fg_disp, 0) AS fg_dispatched,
           ISNULL(pk.fg_avail, 0) AS fg_balance,
           ISNULL(bn.bins_cust, 0) AS bins_at_customer
    FROM [dbo].[ve_customers] c
    LEFT JOIN (
        SELECT customer_code, SUM(qty_in) AS total_in, SUM(qty_out) AS total_out
        FROM [dbo].[ve_stock_ledger]
        GROUP BY customer_code
    ) sl ON c.customer_code = sl.customer_code
    LEFT JOIN (
        SELECT customer_code, SUM(available_qty) AS rm_bal
        FROM [dbo].[ve_stock_batches]
        WHERE batch_status = 'in_stock' AND available_qty > 0
        GROUP BY customer_code
    ) sb ON c.customer_code = sb.customer_code
    LEFT JOIN (
        SELECT customer_code, COUNT(*) AS jc_cnt
        FROM [dbo].[ve_rm_requisitions]
        GROUP BY customer_code
    ) rq ON c.customer_code = rq.customer_code
    LEFT JOIN (
        SELECT customer_code,
               SUM(packed_qty) AS fg_packed,
               SUM(dispatched_qty) AS fg_disp,
               SUM(packed_qty - dispatched_qty) AS fg_avail
        FROM [dbo].[ve_packing_lots]
        GROUP BY customer_code
    ) pk ON c.customer_code = pk.customer_code
    LEFT JOIN (
        SELECT customer_code, COUNT(*) AS bins_cust
        FROM [dbo].[ve_bins]
        WHERE status = 'active' AND current_status = 'At Customer'
        GROUP BY customer_code
    ) bn ON c.customer_code = bn.customer_code
    WHERE c.account_status = 'active'
    ORDER BY c.customer_name ASC
";
$stmt = sqlsrv_query($conn, $sql);
$rows = [];
$totCust = 0; $totRmBal = 0.0; $totFgBal = 0.0; $totFgDisp = 0.0;
while ($stmt && $r = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
    $rows[] = $r;
    $totCust++;
    $totRmBal  += (float)$r['rm_balance'];
    $totFgBal  += (float)$r['fg_balance'];
    $totFgDisp += (float)$r['fg_dispatched'];
}

function fmtN($val) {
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
                    <span class="cust-breadcrumb-current">Customer Stock Ledger</span>
                    <span class="cust-badge-count"><?= number_format($totCust) ?> Customers</span>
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
                    <button type="button" class="cust-btn cust-btn-secondary" id="exportCsvBtn">
                        <span>Export CSV</span>
                    </button>
                    <button type="button" class="cust-btn cust-btn-primary" id="printReportBtn">
                        <span>Print A4 Report</span>
                    </button>
                </div>
            </div>

            <!-- 2. KPI Summary Ribbon -->
            <div class="cust-stats-grid" style="grid-template-columns: repeat(4, 1fr);">
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Active Customers</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($totCust) ?></span>
                            <span class="cust-stat-badge badge-neutral">Accounts</span>
                        </div>
                    </div>
                </div>
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">RM Store Balance</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= fmtN($totRmBal) ?></span>
                            <span class="cust-stat-badge badge-neutral">Inward Stock</span>
                        </div>
                    </div>
                </div>
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">FG Ready Balance</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value" style="color:#16a34a;"><?= fmtN($totFgBal) ?></span>
                            <span class="cust-stat-badge badge-up">PCBs Ready</span>
                        </div>
                    </div>
                </div>
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Total Dispatched</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= fmtN($totFgDisp) ?></span>
                            <span class="cust-stat-badge badge-up">Delivered</span>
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
                        <input type="text" class="cust-search-input" id="ledgerSearchInput" placeholder="Search Customer Code or Name...">
                    </div>
                </div>
                <div class="cust-filter-right">
                    <button type="button" class="cust-btn cust-btn-secondary" id="resetFiltersBtn">Reset</button>
                </div>
            </div>

            <!-- 4. Customer Stock Ledger Table (Single-Line Rows) -->
            <div class="cust-table-card">
                <div class="cust-table-wrap">
                    <table class="cust-table" id="ledgerTable">
                        <thead>
                            <tr>
                                <th>Customer Code</th>
                                <th>Customer Name</th>
                                <th>RM Inward</th>
                                <th>RM Issued</th>
                                <th>RM Balance</th>
                                <th>Job Cards</th>
                                <th>FG Packed</th>
                                <th>FG Dispatched</th>
                                <th>FG Balance</th>
                                <th>BINs At Customer</th>
                            </tr>
                        </thead>
                        <tbody id="ledgerTableBody">
                            <?php if (empty($rows)): ?>
                                <tr class="empty-state-row">
                                    <td colspan="10" style="text-align:center;padding:36px;color:#64748b;">No active customers found.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($rows as $r): ?>
                                <tr>
                                    <td style="white-space:nowrap;font-family:monospace;font-weight:700;"><?= htmlspecialchars($r['customer_code']) ?></td>
                                    <td style="white-space:nowrap;font-weight:500;"><?= htmlspecialchars($r['customer_name']) ?></td>
                                    <td style="white-space:nowrap;"><?= fmtN($r['rm_inward']) ?></td>
                                    <td style="white-space:nowrap;color:#64748b;"><?= fmtN($r['rm_issued']) ?></td>
                                    <td style="white-space:nowrap;font-weight:700;color:#1e40af;"><?= fmtN($r['rm_balance']) ?></td>
                                    <td style="white-space:nowrap;"><?= (int)$r['job_cards'] ?></td>
                                    <td style="white-space:nowrap;"><?= fmtN($r['fg_packed']) ?> PCBs</td>
                                    <td style="white-space:nowrap;color:#475569;"><?= fmtN($r['fg_dispatched']) ?> PCBs</td>
                                    <td style="white-space:nowrap;font-weight:700;color:#16a34a;"><?= fmtN($r['fg_balance']) ?> PCBs</td>
                                    <td style="white-space:nowrap;font-weight:700;color:<?= (int)$r['bins_at_customer'] > 0 ? '#d97706' : '#64748b' ?>;"><?= (int)$r['bins_at_customer'] ?></td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <div class="cust-pagination-bar">
                    <span class="cust-page-info" id="paginationInfo">Showing <strong><?= count($rows) ?></strong> of <strong><?= count($rows) ?></strong> Customers</span>
                </div>
            </div>

        </div>
    </main>

    <script>
    document.addEventListener('DOMContentLoaded', function () {
        const searchIn  = document.getElementById('ledgerSearchInput');
        const tableBody = document.getElementById('ledgerTableBody');
        const pageInfo  = document.getElementById('paginationInfo');

        function filterRows() {
            const q = (searchIn?.value || '').trim().toLowerCase();
            const rows = Array.from(tableBody?.querySelectorAll('tr:not(.empty-state-row)') || []);
            let cnt = 0;
            rows.forEach(tr => {
                const ok = !q || tr.textContent.toLowerCase().includes(q);
                tr.style.display = ok ? '' : 'none';
                if (ok) cnt++;
            });
            if (pageInfo) pageInfo.innerHTML = `Showing <strong>${cnt}</strong> of <strong>${rows.length}</strong> Customers`;
        }
        searchIn?.addEventListener('input', filterRows);
        document.getElementById('resetFiltersBtn')?.addEventListener('click', () => { if (searchIn) searchIn.value = ''; filterRows(); });

        document.getElementById('exportCsvBtn')?.addEventListener('click', () => {
            const table = document.getElementById('ledgerTable');
            const lines = [];
            table.querySelectorAll('tr').forEach(tr => {
                if (tr.style.display === 'none' || tr.classList.contains('empty-state-row')) return;
                const cols = Array.from(tr.querySelectorAll('th, td')).map(td => `"${td.textContent.trim().replace(/"/g, '""')}"`);
                lines.push(cols.join(','));
            });
            const blob = new Blob([lines.join('\n')], { type: 'text/csv;charset=utf-8;' });
            const a = document.createElement('a');
            a.href = URL.createObjectURL(blob);
            a.download = `Customer_Stock_Ledger_${new Date().toISOString().slice(0,10)}.csv`;
            a.click();
        });

        document.getElementById('printReportBtn')?.addEventListener('click', () => {
            const logoUrl = new URL('viros_images/viros_logo.png', window.location.href).href;
            const rowsHtml = Array.from(tableBody.querySelectorAll('tr:not(.empty-state-row)'))
                .filter(tr => tr.style.display !== 'none')
                .map(tr => `<tr>${tr.innerHTML}</tr>`).join('');
            const w = window.open('', '_blank', 'width=1000,height=740');
            w.document.write(`<!DOCTYPE html><html><head><title>Customer Stock Ledger - IntegralEMS</title>
                <style>
                    @page { size: A4 landscape; margin: 10mm; } * { box-sizing: border-box; }
                    body { font-family: Arial, sans-serif; font-size: 11px; color: #0f172a; margin: 0; padding: 10px; }
                    .hdr { display: flex; justify-content: space-between; align-items: center; border-bottom: 2px solid #0f172a; padding-bottom: 8px; margin-bottom: 12px; }
                    table { width: 100%; border-collapse: collapse; }
                    th, td { border: 1px solid #94a3b8; padding: 6px 7px; text-align: left; }
                    th { background: #e2e8f0; font-size: 10px; text-transform: uppercase; }
                </style></head><body>
                <div class="hdr">
                    <div style="display:flex;align-items:center;gap:10px;"><img src="${logoUrl}" style="height:38px;" onerror="this.style.display='none'"><div><strong style="font-size:15px;">IntegralEMS</strong><div style="font-size:10px;color:#475569;">Customer Stock Ledger (RM + Job Cards + FG + BINs)</div></div></div>
                    <div style="text-align:right;"><strong>Printed:</strong> ${new Date().toLocaleDateString()}</div>
                </div>
                <table><thead><tr><th>Code</th><th>Customer Name</th><th>RM Inward</th><th>RM Issued</th><th>RM Balance</th><th>Job Cards</th><th>FG Packed</th><th>FG Dispatched</th><th>FG Balance</th><th>BINs At Cust</th></tr></thead><tbody>${rowsHtml}</tbody></table>
                <script>window.onload = function(){ window.print(); };<\/script>
            </body></html>`);
            w.document.close();
        });
    });
    </script>

<?php include_once 'viros_includes/viros_footer.php'; ?>
