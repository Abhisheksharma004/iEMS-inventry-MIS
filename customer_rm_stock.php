<?php
$page_title = "Customer RM Stock";
$extra_css  = ['viros_css/viros_customers.css'];

require_once 'viros_config/viros_db.php';

// AJAX Endpoint: Fetch Customer's Components & Consumables with Available Qty
if (isset($_GET['ajax']) && $_GET['ajax'] === '1') {
    header('Content-Type: application/json; charset=UTF-8');
    $cust = trim($_GET['customer_code'] ?? '');
    if ($cust === '') {
        echo json_encode(['status' => true, 'data' => []]);
        exit;
    }

    $sql = "
        SELECT sb.item_code,
               MAX(sb.item_name) AS item_name,
               MAX(sb.uom) AS uom,
               CASE WHEN MAX(cn.id) IS NOT NULL THEN 'Consumable' ELSE 'Component / RM' END AS item_type,
               MAX(ISNULL(cn.category, 'Raw Material')) AS category_name,
               COUNT(*) AS batch_count,
               STUFF((SELECT DISTINCT ', ' + ISNULL(NULLIF(b2.bin_location, ''), 'Unassigned')
                      FROM [dbo].[ve_stock_batches] b2
                      WHERE b2.customer_code = sb.customer_code AND b2.item_code = sb.item_code AND b2.available_qty > 0
                      FOR XML PATH('')), 1, 2, '') AS bins_list,
               SUM(sb.initial_qty) AS total_initial,
               SUM(sb.available_qty) AS total_available
        FROM [dbo].[ve_stock_batches] sb
        LEFT JOIN [dbo].[ve_consumables] cn ON sb.item_code = cn.consumable_code
        WHERE sb.customer_code = ? AND sb.batch_status = 'in_stock' AND sb.available_qty > 0
        GROUP BY sb.customer_code, sb.item_code
        ORDER BY item_type ASC, sb.item_code ASC
    ";
    $stmt = sqlsrv_query($conn, $sql, [$cust]);
    $list = [];
    while ($stmt && $r = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
        $list[] = $r;
    }
    echo json_encode(['status' => true, 'data' => $list]);
    exit;
}

// Active Customers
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
                    <span class="cust-breadcrumb-link">RM Store</span>
                    <span class="cust-breadcrumb-separator">/</span>
                    <span class="cust-breadcrumb-current">Customer RM &amp; Consumable Stock</span>
                </div>

                <div class="cust-action-buttons">
                    <button type="button" class="cust-btn cust-btn-secondary" id="exportCsvBtn"><span>Export CSV</span></button>
                    <button type="button" class="cust-btn cust-btn-primary" id="printReportBtn"><span>Print A4 Stock</span></button>
                </div>
            </div>

            <!-- 2. KPI Summary Ribbon -->
            <div class="cust-stats-grid" style="grid-template-columns: repeat(4, 1fr);">
                <div class="cust-stat-card"><div class="cust-stat-info"><span class="cust-stat-label">Total Line Items</span><div class="cust-stat-val-row"><span class="cust-stat-value" id="kpiTotalItems">0</span><span class="cust-stat-badge badge-neutral">In Store</span></div></div></div>
                <div class="cust-stat-card"><div class="cust-stat-info"><span class="cust-stat-label">Components / RM Qty</span><div class="cust-stat-val-row"><span class="cust-stat-value" id="kpiRmQty" style="color:#1e40af;">0</span><span class="cust-stat-badge badge-neutral">Components</span></div></div></div>
                <div class="cust-stat-card"><div class="cust-stat-info"><span class="cust-stat-label">Consumables Qty</span><div class="cust-stat-val-row"><span class="cust-stat-value" id="kpiConsQty" style="color:#d97706;">0</span><span class="cust-stat-badge badge-neutral">Consumables</span></div></div></div>
                <div class="cust-stat-card"><div class="cust-stat-info"><span class="cust-stat-label">Total Available Qty</span><div class="cust-stat-val-row"><span class="cust-stat-value" id="kpiTotalAvail" style="color:#16a34a;">0</span><span class="cust-stat-badge badge-up">Available</span></div></div></div>
            </div>

            <!-- 3. Customer Selector & Filter Bar -->
            <div class="cust-filter-card">
                <div class="cust-filter-left">
                    <select class="cust-filter-select" id="customerSelect" style="min-width:240px;">
                        <option value="">Select Customer to View Stock...</option>
                        <?php foreach ($customersList as $c): ?>
                            <option value="<?= htmlspecialchars($c['customer_code']) ?>"><?= htmlspecialchars($c['customer_name']) ?> (<?= htmlspecialchars($c['customer_code']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                    <div class="cust-search-box">
                        <span class="cust-search-icon"><svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg></span>
                        <input type="text" class="cust-search-input" id="stockSearchInput" placeholder="Search Item Code, Name, BIN...">
                    </div>
                </div>
                <div class="cust-filter-right">
                    <button type="button" class="cust-btn cust-btn-secondary" id="resetFiltersBtn">Reset</button>
                </div>
            </div>

            <!-- 4. Customer Component / Consumable Stock Table (Single-Line Rows) -->
            <div class="cust-table-card">
                <div class="cust-table-wrap">
                    <table class="cust-table" id="custStockTable">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Item Code</th>
                                <th>Component / Consumable Name</th>
                                <th>Category</th>
                                <th>Active Batches</th>
                                <th>BIN Location(s)</th>
                                <th>UOM</th>
                                <th>Available Qty</th>
                            </tr>
                        </thead>
                        <tbody id="custStockBody">
                            <tr class="empty-state-row">
                                <td colspan="8" style="text-align:center;padding:36px;color:#64748b;">Please select a <strong>Customer</strong> above to view all Components &amp; Consumables with Available Quantity.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="cust-pagination-bar"><span class="cust-page-info" id="paginationInfo">Select a Customer</span></div>
            </div>

        </div>
    </main>

    <script>
    document.addEventListener('DOMContentLoaded', function () {
        const custSel   = document.getElementById('customerSelect');
        const searchIn  = document.getElementById('stockSearchInput');
        const tbody     = document.getElementById('custStockBody');
        const pageInfo  = document.getElementById('paginationInfo');

        function fmtN(v) { return Number(parseFloat(v || 0).toFixed(4)).toLocaleString(); }

        function updateKpis(list) {
            let rmQ = 0, consQ = 0, totQ = 0;
            list.forEach(r => {
                const av = parseFloat(r.total_available || 0);
                totQ += av;
                if ((r.item_type || '').toLowerCase() === 'consumable') consQ += av;
                else rmQ += av;
            });
            document.getElementById('kpiTotalItems').textContent = list.length;
            document.getElementById('kpiRmQty').textContent      = fmtN(rmQ);
            document.getElementById('kpiConsQty').textContent    = fmtN(consQ);
            document.getElementById('kpiTotalAvail').textContent = fmtN(totQ);
        }

        function filterRows() {
            const q = (searchIn?.value || '').trim().toLowerCase();
            const rows = Array.from(tbody.querySelectorAll('tr:not(.empty-state-row)'));
            if (!rows.length) return;
            let cnt = 0;
            rows.forEach(tr => {
                const ok = !q || tr.textContent.toLowerCase().includes(q);
                tr.style.display = ok ? '' : 'none';
                if (ok) cnt++;
            });
            pageInfo.innerHTML = `Showing <strong>${cnt}</strong> of <strong>${rows.length}</strong> Items`;
        }

        custSel?.addEventListener('change', function () {
            const c = this.value;
            if (!c) {
                tbody.innerHTML = '<tr class="empty-state-row"><td colspan="8" style="text-align:center;padding:36px;color:#64748b;">Please select a <strong>Customer</strong> above to view all Components &amp; Consumables with Available Quantity.</td></tr>';
                updateKpis([]);
                pageInfo.textContent = 'Select a Customer';
                return;
            }
            tbody.innerHTML = '<tr class="empty-state-row"><td colspan="8" style="text-align:center;padding:36px;color:#64748b;">Loading stock...</td></tr>';
            fetch(`customer_rm_stock.php?ajax=1&customer_code=${encodeURIComponent(c)}`)
                .then(r => r.json()).then(res => {
                    const list = res.data || [];
                    updateKpis(list);
                    if (!list.length) {
                        tbody.innerHTML = '<tr class="empty-state-row"><td colspan="8" style="text-align:center;padding:36px;color:#b91c1c;">No Components or Consumables currently in stock for this Customer.</td></tr>';
                        pageInfo.textContent = 'Showing 0 Items';
                        return;
                    }
                    tbody.innerHTML = list.map((r, i) => `<tr>
                            <td style="white-space:nowrap;color:#64748b;">${i + 1}</td>
                            <td style="white-space:nowrap;font-family:monospace;font-weight:700;">${r.item_code}</td>
                            <td style="white-space:nowrap;font-weight:500;">${r.item_name}</td>
                            <td style="white-space:nowrap;color:#475569;">${r.category_name || '-'}</td>
                            <td style="white-space:nowrap;">${r.batch_count}</td>
                            <td style="white-space:nowrap;font-family:monospace;color:#1e40af;">${r.bins_list || '-'}</td>
                            <td style="white-space:nowrap;">${r.uom}</td>
                            <td style="white-space:nowrap;font-weight:700;color:#16a34a;">${fmtN(r.total_available)}</td>
                        </tr>`).join('');
                    filterRows();
                });
        });

        searchIn?.addEventListener('input', filterRows);
        document.getElementById('resetFiltersBtn')?.addEventListener('click', () => {
            if (searchIn) searchIn.value = '';
            filterRows();
        });

        document.getElementById('exportCsvBtn')?.addEventListener('click', () => {
            const lines = [];
            document.getElementById('custStockTable').querySelectorAll('tr').forEach(tr => {
                if (tr.style.display === 'none' || tr.classList.contains('empty-state-row')) return;
                lines.push(Array.from(tr.querySelectorAll('th, td')).map(td => `"${td.textContent.trim().replace(/"/g, '""')}"`).join(','));
            });
            const blob = new Blob([lines.join('\n')], { type: 'text/csv;charset=utf-8;' });
            const a = document.createElement('a'); a.href = URL.createObjectURL(blob);
            a.download = `Customer_RM_Stock_${custSel.value || 'All'}.csv`; a.click();
        });

        document.getElementById('printReportBtn')?.addEventListener('click', () => {
            const logoUrl = new URL('viros_images/viros_logo.png', window.location.href).href;
            const rowsHtml = Array.from(tbody.querySelectorAll('tr:not(.empty-state-row)'))
                .filter(tr => tr.style.display !== 'none').map(tr => `<tr>${tr.innerHTML}</tr>`).join('');
            const custText = custSel.options[custSel.selectedIndex]?.text || 'All';
            const w = window.open('', '_blank', 'width=980,height=740');
            w.document.write(`<!DOCTYPE html><html><head><title>Customer RM Stock - IntegralEMS</title>
                <style>@page{size:A4 landscape;margin:10mm;}body{font-family:Arial,sans-serif;font-size:11px;color:#0f172a;margin:0;padding:10px;}.hdr{display:flex;justify-content:space-between;align-items:center;border-bottom:2px solid #0f172a;padding-bottom:8px;margin-bottom:12px;}table{width:100%;border-collapse:collapse;}th,td{border:1px solid #94a3b8;padding:6px 7px;text-align:left;}th{background:#e2e8f0;font-size:10px;text-transform:uppercase;}</style></head><body>
                <div class="hdr"><div style="display:flex;align-items:center;gap:10px;"><img src="${logoUrl}" style="height:38px;" onerror="this.style.display='none'"><div><strong style="font-size:15px;">IntegralEMS</strong><div style="font-size:10.5px;color:#475569;">Customer RM &amp; Consumable Stock — ${custText}</div></div></div><div style="text-align:right;"><strong>Printed:</strong> ${new Date().toLocaleDateString()}</div></div>
                <table><thead><tr><th>#</th><th>Item Code</th><th>Component / Consumable</th><th>Category</th><th>Batches</th><th>BINs</th><th>UOM</th><th>Available Qty</th></tr></thead><tbody>${rowsHtml}</tbody></table>
                <script>window.onload=function(){window.print();};<\/script></body></html>`);
            w.document.close();
        });
    });
    </script>

<?php include_once 'viros_includes/viros_footer.php'; ?>
