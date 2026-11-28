<?php
/**
 * iEMS - Shared Floor Live Monitor View (SMT Floor 1 & MI Floor 2)
 * File: viros_includes/viros_floor_monitor.php
 */
$extra_css = ['viros_css/viros_customers.css'];
require_once __DIR__ . '/../viros_config/viros_db.php';

$likeParam = '%' . strtoupper($floorFilterKey) . '%';

$sql = "
    SELECT r.id AS req_id, r.req_no, r.po_number, r.target_floor, r.req_qty, r.status AS req_status,
           CONVERT(VARCHAR(10), r.req_date, 120) AS req_date_str,
           r.customer_code, ISNULL(c.customer_name, r.customer_code) AS customer_name,
           p.part_number,
           ISNULL((SELECT SUM(pl.ok_qty) FROM [dbo].[ve_production_logs] pl WHERE pl.req_id = r.id AND (UPPER(pl.target_floor) LIKE ? OR UPPER(pl.stage) LIKE ?)), 0) AS floor_ok,
           ISNULL((SELECT SUM(ISNULL(pl.rework_qty, 0)) FROM [dbo].[ve_production_logs] pl WHERE pl.req_id = r.id AND (UPPER(pl.target_floor) LIKE ? OR UPPER(pl.stage) LIKE ?)), 0) AS floor_rw,
           ISNULL((SELECT SUM(pl.rej_qty) FROM [dbo].[ve_production_logs] pl WHERE pl.req_id = r.id AND (UPPER(pl.target_floor) LIKE ? OR UPPER(pl.stage) LIKE ?)), 0) AS floor_rej,
           (SELECT TOP 1 pl.process_name FROM [dbo].[ve_production_logs] pl WHERE pl.req_id = r.id AND (UPPER(pl.target_floor) LIKE ? OR UPPER(pl.stage) LIKE ?) ORDER BY pl.id DESC) AS last_proc
    FROM [dbo].[ve_rm_requisitions] r
    LEFT JOIN [dbo].[ve_customers] c ON r.customer_code = c.customer_code
    LEFT JOIN [dbo].[ve_boms] b ON r.bom_id = b.id
    LEFT JOIN [dbo].[ve_parts] p ON b.part_id = p.id
    WHERE UPPER(ISNULL(r.target_floor, '')) LIKE ?
       OR EXISTS (SELECT 1 FROM [dbo].[ve_production_logs] pl WHERE pl.req_id = r.id AND (UPPER(pl.target_floor) LIKE ? OR UPPER(pl.stage) LIKE ?))
    ORDER BY r.id DESC
";
$params = array_fill(0, 11, $likeParam);
$stmt = @sqlsrv_query($conn, $sql, $params);
$jobs = [];
$totJobs = 0; $totTarget = 0.0; $totOk = 0.0; $totIssues = 0.0;
while ($stmt && $r = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
    $jobs[] = $r;
    $totJobs++;
    $totTarget += (float)$r['req_qty'];
    $totOk     += (float)$r['floor_ok'];
    $totIssues += (float)$r['floor_rw'] + (float)$r['floor_rej'];
}

function fmtF($val) {
    return rtrim(rtrim(number_format((float)$val, 4, '.', ','), '0'), '.');
}

include_once __DIR__ . '/viros_header.php';
?>

    <main class="erp-body">
        <div class="cust-page-container">

            <!-- 1. Top Action Bar -->
            <div class="cust-action-bar">
                <div class="cust-breadcrumb-wrap">
                    <a href="dashboard.php" class="cust-breadcrumb-link">Home</a>
                    <span class="cust-breadcrumb-separator">/</span>
                    <span class="cust-breadcrumb-link">Production</span>
                    <span class="cust-breadcrumb-separator">/</span>
                    <span class="cust-breadcrumb-current"><?= htmlspecialchars($floorLabel) ?></span>
                    <span class="cust-badge-count"><?= number_format($totJobs) ?> Job Cards</span>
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
                    <a href="mes_station.php" class="cust-btn cust-btn-primary"><span>Open Production Station</span></a>
                </div>
            </div>

            <!-- 2. KPI Summary Ribbon -->
            <div class="cust-stats-grid" style="grid-template-columns: repeat(4, 1fr);">
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Active Job Cards</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($totJobs) ?></span>
                            <span class="cust-stat-badge badge-neutral"><?= htmlspecialchars($floorFilterKey) ?></span>
                        </div>
                    </div>
                </div>
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Target PCBs</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= fmtF($totTarget) ?></span>
                            <span class="cust-stat-badge badge-neutral">Planned</span>
                        </div>
                    </div>
                </div>
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Floor OK Output</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value" style="color:#16a34a;"><?= fmtF($totOk) ?></span>
                            <span class="cust-stat-badge badge-up">Passed</span>
                        </div>
                    </div>
                </div>
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Rework &amp; Reject</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value" style="color:#dc2626;"><?= fmtF($totIssues) ?></span>
                            <span class="cust-stat-badge badge-neutral">Hold / Scrap</span>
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
                        <input type="text" class="cust-search-input" id="floorSearchInput" placeholder="Search Job Card, Customer, Part, PO...">
                    </div>
                </div>
                <div class="cust-filter-right">
                    <button type="button" class="cust-btn cust-btn-secondary" id="resetFiltersBtn">Reset</button>
                </div>
            </div>

            <!-- 4. Live Floor Table (Single-Line Rows) -->
            <div class="cust-table-card">
                <div class="cust-table-wrap">
                    <table class="cust-table" id="floorTable">
                        <thead>
                            <tr>
                                <th>Job Card</th>
                                <th>Date</th>
                                <th>Customer</th>
                                <th>Part Number</th>
                                <th>PO No</th>
                                <th>Target Qty</th>
                                <th>OK Qty</th>
                                <th>Rework Qty</th>
                                <th>Rej Qty</th>
                                <th>Last Process</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody id="floorTableBody">
                            <?php if (empty($jobs)): ?>
                                <tr class="empty-state-row">
                                    <td colspan="11" style="text-align:center;padding:36px;color:#64748b;">No active job cards found for <?= htmlspecialchars($floorLabel) ?>.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($jobs as $j):
                                    $st = $j['req_status'] ?? 'issued';
                                    $bCls = ($st === 'completed' || $st === 'closed') ? 'badge-active' : 'badge-neutral';
                                ?>
                                <tr>
                                    <td style="white-space:nowrap;font-family:monospace;font-weight:700;"><?= htmlspecialchars($j['req_no']) ?></td>
                                    <td style="white-space:nowrap;color:#64748b;"><?= htmlspecialchars($j['req_date_str']) ?></td>
                                    <td style="white-space:nowrap;font-weight:500;"><?= htmlspecialchars($j['customer_name']) ?></td>
                                    <td style="white-space:nowrap;font-family:monospace;font-weight:600;"><?= htmlspecialchars($j['part_number'] ?: '-') ?></td>
                                    <td style="white-space:nowrap;font-family:monospace;color:#64748b;"><?= htmlspecialchars($j['po_number'] ?: 'Direct BOM') ?></td>
                                    <td style="white-space:nowrap;font-weight:700;"><?= fmtF($j['req_qty']) ?></td>
                                    <td style="white-space:nowrap;font-weight:700;color:#16a34a;"><?= fmtF($j['floor_ok']) ?></td>
                                    <td style="white-space:nowrap;font-weight:700;color:#d97706;"><?= fmtF($j['floor_rw']) ?></td>
                                    <td style="white-space:nowrap;font-weight:700;color:#dc2626;"><?= fmtF($j['floor_rej']) ?></td>
                                    <td style="white-space:nowrap;color:#475569;"><?= htmlspecialchars($j['last_proc'] ?: 'Awaiting Start') ?></td>
                                    <td style="white-space:nowrap;"><span class="cust-badge <?= $bCls ?>"><span class="cust-badge-dot"></span> <?= htmlspecialchars(ucfirst($st)) ?></span></td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <div class="cust-pagination-bar"><span class="cust-page-info" id="paginationInfo">Showing <strong><?= count($jobs) ?></strong> Job Cards</span></div>
            </div>

        </div>
    </main>

    <script>
    document.addEventListener('DOMContentLoaded', function () {
        const searchIn  = document.getElementById('floorSearchInput');
        const tableBody = document.getElementById('floorTableBody');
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
            if (pageInfo) pageInfo.innerHTML = `Showing <strong>${cnt}</strong> of <strong>${rows.length}</strong> Job Cards`;
        }
        searchIn?.addEventListener('input', filterRows);
        document.getElementById('resetFiltersBtn')?.addEventListener('click', () => { if (searchIn) searchIn.value = ''; filterRows(); });
    });
    </script>

<?php include_once __DIR__ . '/viros_footer.php'; ?>
