<?php
/**
 * Shared RM Category Stock View (Component Stock / Consumable Stock)
 * Included by component_stock.php and consumable_stock.php
 */
$extra_css = ['viros_css/viros_customers.css'];
require_once __DIR__ . '/../viros_config/viros_db.php';

$isConsumable = (strtolower($stockCategory ?? 'Component') === 'consumable');
$catLabel = $isConsumable ? 'Consumable Stock' : 'Component Stock';

$whereCat = $isConsumable
    ? "LOWER(ISNULL(cn.category, '')) = 'consumable'"
    : "LOWER(ISNULL(cn.category, 'component')) <> 'consumable'";

$sql = "
    SELECT sb.item_code,
           MAX(sb.item_name) AS item_name,
           MAX(ISNULL(cn.mpn, '')) AS mpn,
           MAX(ISNULL(cn.cpn, '')) AS cpn,
           MAX(sb.uom) AS uom,
           sb.customer_code,
           MAX(ISNULL(c.customer_name, sb.customer_code)) AS customer_name,
           MAX(CAST(sb.inventory_locked AS INT)) AS inventory_locked,
           COUNT(*) AS batch_count,
           STUFF((
               SELECT DISTINCT ', ' + ISNULL(NULLIF(b2.bin_location, ''), 'Unassigned')
               FROM [dbo].[ve_stock_batches] b2
               WHERE b2.item_code = sb.item_code
                 AND b2.customer_code = sb.customer_code
                 AND b2.available_qty > 0
                 AND b2.batch_status IN ('in_stock', 'pending_iqc', 'iqc_hold')
               FOR XML PATH('')
           ), 1, 2, '') AS bins_list,
           SUM(CASE WHEN sb.batch_status = 'in_stock' THEN sb.available_qty ELSE 0 END) AS in_stock_qty,
           SUM(CASE WHEN sb.batch_status IN ('pending_iqc', 'iqc_hold') THEN sb.available_qty ELSE 0 END) AS pending_qty
    FROM [dbo].[ve_stock_batches] sb
    LEFT JOIN [dbo].[ve_consumables] cn ON sb.item_code = cn.consumable_code
    LEFT JOIN [dbo].[ve_customers] c ON sb.customer_code = c.customer_code
    WHERE sb.available_qty > 0
      AND sb.batch_status IN ('in_stock', 'pending_iqc', 'iqc_hold')
      AND {$whereCat}
    GROUP BY sb.item_code, sb.customer_code
    ORDER BY sb.item_code ASC, sb.customer_code ASC
";
$prodByItem = [];
$prodByItemCust = [];
$prodStmt = sqlsrv_query($conn, "
    SELECT ri.item_code, r2.customer_code, ISNULL(SUM(ri.issued_qty), 0) AS in_prod
    FROM [dbo].[ve_rm_requisition_items] ri
    INNER JOIN [dbo].[ve_rm_requisitions] r2 ON ri.req_id = r2.id
    WHERE ri.issued_qty > 0 AND r2.req_status IN ('issued', 'partial_issued')
    GROUP BY ri.item_code, r2.customer_code
");
while ($prodStmt && $pr = sqlsrv_fetch_array($prodStmt, SQLSRV_FETCH_ASSOC)) {
    $ic = $pr['item_code'];
    $cc = $pr['customer_code'];
    $qty = floatval($pr['in_prod']);
    $prodByItem[$ic] = ($prodByItem[$ic] ?? 0) + $qty;
    $prodByItemCust[$ic . '|' . $cc] = ($prodByItemCust[$ic . '|' . $cc] ?? 0) + $qty;
}

$stmt = sqlsrv_query($conn, $sql);
$rows = [];
$totalItems = 0;
$totalBatches = 0;
$totalInStock = 0.0;
$totalPending = 0.0;
if ($stmt) {
    while ($r = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
        $isLockedRow = (int)($r['inventory_locked'] ?? 1) === 1;
        $r['in_prod_qty'] = $isLockedRow
            ? ($prodByItemCust[$r['item_code'] . '|' . $r['customer_code']] ?? 0.0)
            : ($prodByItem[$r['item_code']] ?? 0.0);
        $rows[] = $r;
        $totalItems++;
        $totalBatches += (int)($r['batch_count'] ?? 0);
        $totalInStock += (float)($r['in_stock_qty'] ?? 0);
        $totalPending += (float)($r['pending_qty'] ?? 0);
    }
}

$custStmt = sqlsrv_query($conn, "SELECT customer_code, customer_name FROM [dbo].[ve_customers] WHERE account_status = 'active' ORDER BY customer_name ASC");
$customersList = [];
while ($custStmt && $cr = sqlsrv_fetch_array($custStmt, SQLSRV_FETCH_ASSOC)) {
    $customersList[] = $cr;
}

include_once __DIR__ . '/viros_header.php';
?>
    <main class="erp-body">
        <div class="cust-page-container">
            <div class="cust-action-bar">
                <div class="cust-breadcrumb-wrap">
                    <a href="dashboard.php" class="cust-breadcrumb-link">Home</a>
                    <span class="cust-breadcrumb-separator">/</span>
                    <span class="cust-breadcrumb-link">RM Store</span>
                    <span class="cust-breadcrumb-separator">/</span>
                    <span class="cust-breadcrumb-current"><?= htmlspecialchars($catLabel) ?></span>
                    <span class="cust-badge-count"><?= number_format($totalItems) ?> Items</span>
                </div>

                <div class="cust-action-buttons">
                    <button type="button" class="cust-btn cust-btn-secondary" onclick="location.reload();">Refresh</button>
                    <button type="button" class="cust-btn cust-btn-secondary" id="exportCatStockCsvBtn">Export CSV</button>
                </div>
            </div>

            <div class="cust-stats-grid" style="grid-template-columns: repeat(4, 1fr);">
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Line Items</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($totalItems) ?></span>
                            <span class="cust-stat-badge badge-neutral">Active</span>
                        </div>
                    </div>
                </div>
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Packet / Reel / Box</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($totalBatches) ?></span>
                            <span class="cust-stat-badge badge-neutral">Batches</span>
                        </div>
                    </div>
                </div>
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">In Stock (IQC Passed)</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value" style="color: #16a34a;"><?= rtrim(rtrim(number_format($totalInStock, 4, '.', ','), '0'), '.') ?></span>
                            <span class="cust-stat-badge badge-up">Ready</span>
                        </div>
                    </div>
                </div>
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Pending IQC / Hold</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value" style="color: #d97706;"><?= rtrim(rtrim(number_format($totalPending, 4, '.', ','), '0'), '.') ?></span>
                            <span class="cust-stat-badge badge-neutral">QC Queue</span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="cust-filter-card">
                <div class="cust-filter-left">
                    <div class="cust-search-box">
                        <span class="cust-search-icon">
                            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <circle cx="11" cy="11" r="8"></circle>
                                <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                            </svg>
                        </span>
                        <input type="text" class="cust-search-input" id="catStockSearch" placeholder="Search item code, name, MPN, CPN, bin...">
                    </div>
                    <select class="cust-filter-select" id="catStockCustomer">
                        <option value="">All Customers / Suppliers</option>
                        <?php foreach ($customersList as $c): ?>
                            <option value="<?= strtolower(htmlspecialchars($c['customer_code'])) ?>"><?= htmlspecialchars($c['customer_name']) ?> (<?= htmlspecialchars($c['customer_code']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="cust-filter-right">
                    <button type="button" class="cust-btn cust-btn-secondary" id="catStockReset">Reset</button>
                </div>
            </div>

            <div class="cust-table-card">
                <div class="cust-table-wrap">
                    <table class="cust-table" id="catStockTable">
                        <thead>
                            <tr>
                                <th>Item Code &amp; Name</th>
                                <th>MPN / CPN</th>
                                <th>Customer / Supplier</th>
                                <th>Reels / Batches</th>
                                <th>Bin Locations</th>
                                <th>In Stock (Ready)</th>
                                <th>In Production</th>
                                <th>Pending IQC</th>
                            </tr>
                        </thead>
                        <tbody id="catStockBody">
                            <?php if (empty($rows)): ?>
                                <tr class="empty-state-row">
                                    <td colspan="8" style="text-align: center; padding: 36px 16px; color: #64748b;">
                                        No <?= htmlspecialchars(strtolower($catLabel)) ?> available right now.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($rows as $r):
                                    $inSt = (float)($r['in_stock_qty'] ?? 0);
                                    $inProd = (float)($r['in_prod_qty'] ?? 0);
                                    $pend = (float)($r['pending_qty'] ?? 0);
                                    $isLocked = (int)($r['inventory_locked'] ?? 1) === 1;
                                ?>
                                    <tr data-customer="<?= strtolower(htmlspecialchars($r['customer_code'])) ?>">
                                        <td>
                                            <div style="font-weight: 600; color: #0f172a;"><?= htmlspecialchars($r['item_name']) ?></div>
                                            <div style="font-size: 10px; color: #64748b; font-family: monospace;"><?= htmlspecialchars($r['item_code']) ?></div>
                                        </td>
                                        <td style="font-family: monospace; font-size: 10.5px;">
                                            <div><?= htmlspecialchars($r['mpn'] ?: '-') ?></div>
                                            <?php if (!empty($r['cpn'])): ?>
                                                <div style="font-size: 9.5px; color: #64748b;"><?= htmlspecialchars($r['cpn']) ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div style="font-weight: 500;"><?= htmlspecialchars($r['customer_name']) ?></div>
                                            <div style="font-size: 10px; color: #64748b; font-family: monospace;">
                                                <?= htmlspecialchars($r['customer_code']) ?> &bull; <?= $isLocked ? 'Locked' : 'Shared' ?>
                                            </div>
                                        </td>
                                        <td><strong><?= (int)$r['batch_count'] ?></strong></td>
                                        <td style="font-family: monospace; font-size: 10.5px;"><?= htmlspecialchars($r['bins_list'] ?: '-') ?></td>
                                        <td style="font-weight: 700; color: <?= $inSt > 0 ? '#16a34a' : '#94a3b8' ?>;">
                                            <?= rtrim(rtrim(number_format($inSt, 4, '.', ','), '0'), '.') ?: '0' ?> <?= htmlspecialchars($r['uom']) ?>
                                        </td>
                                        <td style="font-weight: 700; color: <?= $inProd > 0 ? '#1e40af' : '#94a3b8' ?>;">
                                            <?= rtrim(rtrim(number_format($inProd, 4, '.', ','), '0'), '.') ?: '0' ?> <?= htmlspecialchars($r['uom']) ?>
                                        </td>
                                        <td style="font-weight: 600; color: <?= $pend > 0 ? '#d97706' : '#94a3b8' ?>;">
                                            <?= rtrim(rtrim(number_format($pend, 4, '.', ','), '0'), '.') ?: '0' ?> <?= htmlspecialchars($r['uom']) ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </main>

    <script>
    document.addEventListener('DOMContentLoaded', function () {
        const searchEl = document.getElementById('catStockSearch');
        const custEl   = document.getElementById('catStockCustomer');
        const tbody    = document.getElementById('catStockBody');

        function applyFilter() {
            const q = (searchEl?.value || '').trim().toLowerCase();
            const c = (custEl?.value || '').trim().toLowerCase();
            tbody?.querySelectorAll('tr:not(.empty-state-row)').forEach(tr => {
                const txt = tr.textContent.toLowerCase();
                const rc  = (tr.dataset.customer || '').toLowerCase();
                tr.style.display = ((!q || txt.includes(q)) && (!c || rc === c)) ? '' : 'none';
            });
        }

        searchEl?.addEventListener('input', applyFilter);
        custEl?.addEventListener('change', applyFilter);
        document.getElementById('catStockReset')?.addEventListener('click', () => {
            if (searchEl) searchEl.value = '';
            if (custEl) custEl.value = '';
            if (window.VirosDropdown) window.VirosDropdown.sync(document.querySelector('.cust-filter-card'));
            applyFilter();
        });

        document.getElementById('exportCatStockCsvBtn')?.addEventListener('click', () => {
            const rows = [['Item Code', 'Item Name', 'MPN', 'CPN', 'Party', 'Batches', 'Bins', 'In Stock', 'In Production', 'Pending IQC']];
            tbody?.querySelectorAll('tr:not(.empty-state-row)').forEach(tr => {
                if (tr.style.display === 'none') return;
                const tds = tr.querySelectorAll('td');
                const code = tds[0]?.querySelector('div:last-child')?.textContent.trim() || '';
                const name = tds[0]?.querySelector('div:first-child')?.textContent.trim() || '';
                const mpn  = tds[1]?.querySelector('div:first-child')?.textContent.trim() || '';
                const cpn  = tds[1]?.querySelector('div:nth-child(2)')?.textContent.trim() || '';
                const party = tds[2]?.querySelector('div:first-child')?.textContent.trim() || '';
                const batches = tds[3]?.textContent.trim() || '0';
                const bins = tds[4]?.textContent.trim() || '';
                const inSt = tds[5]?.textContent.trim() || '0';
                const inPr = tds[6]?.textContent.trim() || '0';
                const pend = tds[7]?.textContent.trim() || '0';
                rows.push([code, name, mpn, cpn, party, batches, bins, inSt, inPr, pend]);
            });
            const csv = '\uFEFF' + rows.map(r => r.map(v => `"${String(v).replace(/"/g, '""')}"`).join(',')).join('\r\n');
            const a = document.createElement('a');
            a.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8;' }));
            a.download = `<?= $isConsumable ? 'consumable_stock' : 'component_stock' ?>_${new Date().toISOString().slice(0, 10)}.csv`;
            a.click();
        });
    });
    </script>
<?php include_once __DIR__ . '/viros_footer.php'; ?>
