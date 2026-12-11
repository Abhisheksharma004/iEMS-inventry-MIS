<?php
$page_title = "Home";
$extra_css  = ['viros_css/viros_customers.css'];

require_once 'viros_config/viros_db.php';
include_once 'viros_includes/viros_header.php';

function dashScalar($conn, $sql, $params = [], $default = 0) {
    $q = @sqlsrv_query($conn, $sql, $params);
    if ($q && $r = sqlsrv_fetch_array($q, SQLSRV_FETCH_NUMERIC)) {
        return $r[0] ?? $default;
    }
    return $default;
}

function fmtDash($v) {
    return rtrim(rtrim(number_format((float)$v, 4, '.', ','), '0'), '.');
}

// Filters (Customer, Period, Auto-Refresh)
$selCust   = trim($_GET['customer'] ?? '');
$selPeriod = trim($_GET['period'] ?? 'all'); // all | today | 7d | month
$autoRef   = intval($_GET['refresh'] ?? 0);

$custFilterSql = $selCust !== '' ? " AND customer_code = ?" : "";
$custParams    = $selCust !== '' ? [$selCust] : [];

$dateColProd = "CAST(created_at AS DATE)";
$periodSqlProd = "";
if ($selPeriod === 'today')      $periodSqlProd = " AND {$dateColProd} = CAST(GETDATE() AS DATE)";
elseif ($selPeriod === '7d')     $periodSqlProd = " AND {$dateColProd} >= DATEADD(day, -6, CAST(GETDATE() AS DATE))";
elseif ($selPeriod === 'month')  $periodSqlProd = " AND YEAR(created_at) = YEAR(GETDATE()) AND MONTH(created_at) = MONTH(GETDATE())";

$periodSqlDc = "";
if ($selPeriod === 'today')      $periodSqlDc = " AND dc_date = CAST(GETDATE() AS DATE)";
elseif ($selPeriod === '7d')     $periodSqlDc = " AND dc_date >= DATEADD(day, -6, CAST(GETDATE() AS DATE))";
elseif ($selPeriod === 'month')  $periodSqlDc = " AND YEAR(dc_date) = YEAR(GETDATE()) AND MONTH(dc_date) = MONTH(GETDATE())";

// Active Customers for Dropdown
$custDropdown = [];
$cdQ = @sqlsrv_query($conn, "SELECT customer_code, customer_name FROM [dbo].[ve_customers] WHERE account_status = 'active' AND ISNULL(party_type, 'Customer') IN ('Customer', 'Both') ORDER BY customer_name ASC");
while ($cdQ && $cr = sqlsrv_fetch_array($cdQ, SQLSRV_FETCH_ASSOC)) $custDropdown[] = $cr;

// 1. Live KPI Queries
$activeCusts = (int)dashScalar($conn, "SELECT COUNT(*) FROM [dbo].[ve_customers] WHERE account_status = 'active' AND ISNULL(party_type, 'Customer') IN ('Customer', 'Both')");
$activeSupps = (int)dashScalar($conn, "SELECT COUNT(*) FROM [dbo].[ve_customers] WHERE account_status = 'active' AND ISNULL(party_type, 'Customer') IN ('Supplier', 'Both')");
$openPos     = (int)dashScalar($conn, "SELECT COUNT(*) FROM [dbo].[ve_customer_pos] WHERE status NOT IN ('completed', 'closed', 'cancelled') {$custFilterSql}", $custParams);
$rmStock     = (float)dashScalar($conn, "SELECT ISNULL(SUM(available_qty), 0) FROM [dbo].[ve_stock_batches] WHERE batch_status = 'in_stock' AND available_qty > 0 {$custFilterSql}", $custParams);
$pendIqc     = (int)dashScalar($conn, "SELECT COUNT(*) FROM [dbo].[ve_inwards] WHERE inward_status = 'pending_iqc' {$custFilterSql}", $custParams);
$pendBomQc   = (int)dashScalar($conn, "SELECT COUNT(*) FROM [dbo].[ve_boms] WHERE qc_status = 'pending' {$custFilterSql}", $custParams);
$activeJobs  = (int)dashScalar($conn, "SELECT COUNT(*) FROM [dbo].[ve_rm_requisitions] WHERE status NOT IN ('completed', 'closed') {$custFilterSql}", $custParams);
$targetPcbs  = (float)dashScalar($conn, "SELECT ISNULL(SUM(req_qty), 0) FROM [dbo].[ve_rm_requisitions] WHERE 1=1 {$custFilterSql}", $custParams);
$todayProdOk = (float)dashScalar($conn, "SELECT ISNULL(SUM(ok_qty), 0) FROM [dbo].[ve_production_logs] WHERE CAST(created_at AS DATE) = CAST(GETDATE() AS DATE) {$custFilterSql}", $custParams);

$totOk       = (float)dashScalar($conn, "SELECT ISNULL(SUM(ok_qty), 0) FROM [dbo].[ve_production_logs] WHERE 1=1 {$custFilterSql} {$periodSqlProd}", $custParams);
$totRw       = (float)dashScalar($conn, "SELECT ISNULL(SUM(ISNULL(rework_qty, 0)), 0) FROM [dbo].[ve_production_logs] WHERE 1=1 {$custFilterSql} {$periodSqlProd}", $custParams);
$totRej      = (float)dashScalar($conn, "SELECT ISNULL(SUM(rej_qty), 0) FROM [dbo].[ve_production_logs] WHERE 1=1 {$custFilterSql} {$periodSqlProd}", $custParams);
$totAllProd  = $totOk + $totRw + $totRej;
$yieldPct    = $totAllProd > 0 ? round(($totOk / $totAllProd) * 100, 1) : 0.0;
$scrapPcbs   = (float)dashScalar($conn, "SELECT ISNULL(SUM(scrap_qty), 0) FROM [dbo].[ve_rework_logs] WHERE 1=1 {$custFilterSql}", $custParams);

$pdiPassed   = (float)dashScalar($conn, "SELECT ISNULL(SUM(passed_qty), 0) FROM [dbo].[ve_pdi_inspections] WHERE 1=1 {$custFilterSql}", $custParams);
$fgPacked    = (float)dashScalar($conn, "SELECT ISNULL(SUM(packed_qty), 0) FROM [dbo].[ve_packing_lots] WHERE 1=1 {$custFilterSql}", $custParams);
$pendPack    = max(0.0, $pdiPassed - $fgPacked);
$fgReady     = (float)dashScalar($conn, "SELECT ISNULL(SUM(packed_qty - dispatched_qty), 0) FROM [dbo].[ve_packing_lots] WHERE fg_status IN ('in_fg_store', 'partial_dispatched') AND (packed_qty - dispatched_qty) > 0 {$custFilterSql}", $custParams);
$fgDispTot   = (float)dashScalar($conn, "SELECT ISNULL(SUM(dispatched_qty), 0) FROM [dbo].[ve_packing_lots] WHERE 1=1 {$custFilterSql}", $custParams);

$binsAtCust  = (int)dashScalar($conn, "SELECT COUNT(*) FROM [dbo].[ve_bins] WHERE status = 'active' AND current_status = 'At Customer' {$custFilterSql}", $custParams);
$binsAvail   = (int)dashScalar($conn, "SELECT COUNT(*) FROM [dbo].[ve_bins] WHERE status = 'active' AND current_status = 'Available' {$custFilterSql}", $custParams);
$binsOcc     = (int)dashScalar($conn, "SELECT COUNT(*) FROM [dbo].[ve_bins] WHERE status = 'active' AND current_status = 'Occupied' {$custFilterSql}", $custParams);
$openFgRgp   = (int)dashScalar($conn, "SELECT COUNT(*) FROM [dbo].[ve_gate_passes] WHERE gp_type = 'RGP' AND gp_status <> 'returned' {$custFilterSql}", $custParams);
$openRmRgp   = (int)dashScalar($conn, "SELECT COUNT(*) FROM [dbo].[ve_rm_gate_passes] WHERE gp_type = 'RGP' AND gp_status <> 'returned' {$custFilterSql}", $custParams);
$todayDcs    = (int)dashScalar($conn, "SELECT COUNT(*) FROM [dbo].[ve_delivery_challans] WHERE 1=1 {$custFilterSql} {$periodSqlDc}", $custParams);

// 2. 7-Day Production Trend
$trendMap = [];
for ($d = 6; $d >= 0; $d--) {
    $dt = date('Y-m-d', strtotime("-{$d} days"));
    $trendMap[$dt] = ['label' => date('d M', strtotime($dt)), 'ok' => 0.0, 'rw' => 0.0, 'rej' => 0.0];
}
$tq = @sqlsrv_query($conn, "
    SELECT CONVERT(VARCHAR(10), CAST(created_at AS DATE), 120) AS d_str,
           ISNULL(SUM(ok_qty), 0) AS ok_s,
           ISNULL(SUM(ISNULL(rework_qty, 0)), 0) AS rw_s,
           ISNULL(SUM(rej_qty), 0) AS rej_s
    FROM [dbo].[ve_production_logs]
    WHERE CAST(created_at AS DATE) >= DATEADD(day, -6, CAST(GETDATE() AS DATE)) {$custFilterSql}
    GROUP BY CAST(created_at AS DATE)
", $custParams);
$maxDayTot = 1.0;
while ($tq && $tr = sqlsrv_fetch_array($tq, SQLSRV_FETCH_ASSOC)) {
    if (isset($trendMap[$tr['d_str']])) {
        $trendMap[$tr['d_str']]['ok']  = (float)$tr['ok_s'];
        $trendMap[$tr['d_str']]['rw']  = (float)$tr['rw_s'];
        $trendMap[$tr['d_str']]['rej'] = (float)$tr['rej_s'];
        $daySum = (float)$tr['ok_s'] + (float)$tr['rw_s'] + (float)$tr['rej_s'];
        if ($daySum > $maxDayTot) $maxDayTot = $daySum;
    }
}

// 3. Shift-Wise Production Comparison
$shiftRows = [];
$maxShift = 1.0;
$sq = @sqlsrv_query($conn, "
    SELECT ISNULL(NULLIF(shift_name, ''), 'Unassigned') AS shift_lbl,
           ISNULL(SUM(ok_qty), 0) AS ok_s,
           ISNULL(SUM(ISNULL(rework_qty, 0)), 0) AS rw_s,
           ISNULL(SUM(rej_qty), 0) AS rej_s
    FROM [dbo].[ve_production_logs]
    WHERE 1=1 {$custFilterSql} {$periodSqlProd}
    GROUP BY ISNULL(NULLIF(shift_name, ''), 'Unassigned')
    ORDER BY shift_lbl ASC
", $custParams);
while ($sq && $sr = sqlsrv_fetch_array($sq, SQLSRV_FETCH_ASSOC)) {
    $shiftRows[] = $sr;
    $t = (float)$sr['ok_s'] + (float)$sr['rw_s'] + (float)$sr['rej_s'];
    if ($t > $maxShift) $maxShift = $t;
}

// 4. Top 5 Defect / Rejection Reasons
$defectRows = [];
$maxDef = 1.0;
$dfQ = @sqlsrv_query($conn, "
    SELECT TOP 5 LTRIM(RTRIM(rej_reason)) AS reason_lbl,
           SUM(rej_qty + ISNULL(rework_qty, 0)) AS def_qty
    FROM [dbo].[ve_production_logs]
    WHERE (rej_qty > 0 OR ISNULL(rework_qty, 0) > 0)
      AND rej_reason IS NOT NULL AND LTRIM(RTRIM(rej_reason)) <> '' {$custFilterSql} {$periodSqlProd}
    GROUP BY LTRIM(RTRIM(rej_reason))
    ORDER BY def_qty DESC
", $custParams);
while ($dfQ && $dr = sqlsrv_fetch_array($dfQ, SQLSRV_FETCH_ASSOC)) {
    $defectRows[] = $dr;
    if ((float)$dr['def_qty'] > $maxDef) $maxDef = (float)$dr['def_qty'];
}

// 5. Floor / Stage Output Comparison
$smtOk = (float)dashScalar($conn, "SELECT ISNULL(SUM(ok_qty), 0) FROM [dbo].[ve_production_logs] WHERE (UPPER(target_floor) LIKE '%SMT%' OR UPPER(stage) LIKE '%SMT%') {$custFilterSql} {$periodSqlProd}", $custParams);
$miOk  = (float)dashScalar($conn, "SELECT ISNULL(SUM(ok_qty), 0) FROM [dbo].[ve_production_logs] WHERE (UPPER(target_floor) LIKE '%MI%' OR UPPER(stage) LIKE '%MI%') {$custFilterSql} {$periodSqlProd}", $custParams);
$maxStage = max(1.0, $smtOk, $miOk, $pdiPassed, $fgPacked, $fgDispTot);

// 6. Top Customers by FG Volume
$topCusts = [];
$maxCustVol = 1.0;
$cq = @sqlsrv_query($conn, "
    SELECT TOP 5 pk.customer_code, ISNULL(c.customer_name, pk.customer_code) AS customer_name,
           SUM(pk.packed_qty) AS packed_s, SUM(pk.dispatched_qty) AS disp_s
    FROM [dbo].[ve_packing_lots] pk
    LEFT JOIN [dbo].[ve_customers] c ON pk.customer_code = c.customer_code
    GROUP BY pk.customer_code, c.customer_name
    ORDER BY SUM(pk.packed_qty) DESC
");
while ($cq && $cr = sqlsrv_fetch_array($cq, SQLSRV_FETCH_ASSOC)) {
    $topCusts[] = $cr;
    if ((float)$cr['packed_s'] > $maxCustVol) $maxCustVol = (float)$cr['packed_s'];
}

// 7. Overdue RGPs (FG + RM)
$overdueList = [];
$ovQ = @sqlsrv_query($conn, "
    SELECT TOP 6 'FG RGP' AS src, gp_no, party_name,
           DATEDIFF(day, expected_return_date, CAST(GETDATE() AS DATE)) AS ov_days
    FROM [dbo].[ve_gate_passes]
    WHERE gp_type = 'RGP' AND gp_status <> 'returned' AND expected_return_date < CAST(GETDATE() AS DATE) {$custFilterSql}
    UNION ALL
    SELECT TOP 6 'RM RGP' AS src, rgp.gp_no, ISNULL(c.customer_name, rgp.customer_code) AS party_name,
           DATEDIFF(day, rgp.expected_return_date, CAST(GETDATE() AS DATE)) AS ov_days
    FROM [dbo].[ve_rm_gate_passes] rgp
    LEFT JOIN [dbo].[ve_customers] c ON rgp.customer_code = c.customer_code
    WHERE rgp.gp_type = 'RGP' AND rgp.gp_status <> 'returned' AND rgp.expected_return_date < CAST(GETDATE() AS DATE) " . ($selCust !== '' ? " AND rgp.customer_code = ?" : "") . "
    ORDER BY ov_days DESC
", $selCust !== '' ? [$selCust, $selCust] : []);
while ($ovQ && $or = sqlsrv_fetch_array($ovQ, SQLSRV_FETCH_ASSOC)) $overdueList[] = $or;

// 8. Top Consumed RM Items
$topRmList = [];
$rmQ = @sqlsrv_query($conn, "
    SELECT TOP 5 item_code, MAX(item_name) AS item_name, MAX(uom) AS uom, SUM(qty_out) AS used_qty
    FROM [dbo].[ve_stock_ledger]
    WHERE qty_out > 0 {$custFilterSql}
    GROUP BY item_code
    ORDER BY used_qty DESC
", $custParams);
while ($rmQ && $rr = sqlsrv_fetch_array($rmQ, SQLSRV_FETCH_ASSOC)) $topRmList[] = $rr;

// 9. Live Production Logs & Recent Dispatches
$liveLogs = [];
$lq = @sqlsrv_query($conn, "
    SELECT TOP 6 pl.req_no, pl.part_number, pl.process_name, pl.ok_qty, ISNULL(pl.rework_qty, 0) AS rw_qty, pl.rej_qty,
           ISNULL(c.customer_name, pl.customer_code) AS customer_name
    FROM [dbo].[ve_production_logs] pl
    LEFT JOIN [dbo].[ve_customers] c ON pl.customer_code = c.customer_code
    WHERE 1=1 " . ($selCust !== '' ? " AND pl.customer_code = ?" : "") . "
    ORDER BY pl.id DESC
", $custParams);
while ($lq && $row = sqlsrv_fetch_array($lq, SQLSRV_FETCH_ASSOC)) $liveLogs[] = $row;

$recentDcs = [];
$dq = @sqlsrv_query($conn, "
    SELECT TOP 6 dc.dc_no, CONVERT(VARCHAR(10), dc.dc_date, 120) AS dc_date_str,
           dc.invoice_no, dc.total_qty, dc.vehicle_no,
           ISNULL(c.customer_name, dc.customer_code) AS customer_name
    FROM [dbo].[ve_delivery_challans] dc
    LEFT JOIN [dbo].[ve_customers] c ON dc.customer_code = c.customer_code
    WHERE 1=1 " . ($selCust !== '' ? " AND dc.customer_code = ?" : "") . "
    ORDER BY dc.id DESC
", $custParams);
while ($dq && $row = sqlsrv_fetch_array($dq, SQLSRV_FETCH_ASSOC)) $recentDcs[] = $row;

// SVG Donut calculations
$circ = 263.89;
$okDash  = $totAllProd > 0 ? ($totOk / $totAllProd) * $circ : $circ;
$rwDash  = $totAllProd > 0 ? ($totRw / $totAllProd) * $circ : 0;
$rejDash = $totAllProd > 0 ? ($totRej / $totAllProd) * $circ : 0;
?>

    <main class="erp-body">
        <div class="cust-page-container">
            <?php if (!viros_can_access('dashboard.php')): ?>
            <div class="cust-table-card" style="padding:48px 24px;text-align:center;max-width:520px;margin:40px auto;">
                <div style="width:46px;height:46px;margin:0 auto 12px;border-radius:50%;background:#fef2f2;color:#b91c1c;display:flex;align-items:center;justify-content:center;font-size:20px;font-weight:800;">!</div>
                <h2 style="margin:0 0 8px;font-size:18px;color:#0f172a;">Dashboard Analytics Access Denied</h2>
                <p style="margin:0;font-size:12.5px;color:#64748b;line-height:1.5;">
                    Your account does not have permission to view <strong>Dashboard Analytics</strong>.<br>
                    Please open your assigned pages from the left sidebar.
                </p>
            </div>
            <?php else: ?>

            <!-- Top Analytics Control Bar (No Page Links) -->
            <form method="GET" action="dashboard.php" id="dashFilterForm" class="cust-filter-card" style="margin-bottom:10px;">
                <div class="cust-filter-left">
                    <strong style="font-size:12.5px;color:#0f172a;margin-right:6px;">Control Tower Analytics</strong>
                    <select class="cust-filter-select" name="customer" onchange="this.form.submit()">
                        <option value="">All Customers</option>
                        <?php foreach ($custDropdown as $cd): ?>
                            <option value="<?= htmlspecialchars($cd['customer_code']) ?>" <?= $selCust === $cd['customer_code'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($cd['customer_name']) ?> (<?= htmlspecialchars($cd['customer_code']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <select class="cust-filter-select" name="period" onchange="this.form.submit()">
                        <option value="all" <?= $selPeriod === 'all' ? 'selected' : '' ?>>All Time</option>
                        <option value="today" <?= $selPeriod === 'today' ? 'selected' : '' ?>>Today</option>
                        <option value="7d" <?= $selPeriod === '7d' ? 'selected' : '' ?>>Last 7 Days</option>
                        <option value="month" <?= $selPeriod === 'month' ? 'selected' : '' ?>>This Month</option>
                    </select>
                    <select class="cust-filter-select" name="refresh" id="dashRefreshSel" onchange="this.form.submit()">
                        <option value="0" <?= $autoRef === 0 ? 'selected' : '' ?>>Auto-Refresh: Off</option>
                        <option value="30" <?= $autoRef === 30 ? 'selected' : '' ?>>TV Mode: 30s</option>
                        <option value="60" <?= $autoRef === 60 ? 'selected' : '' ?>>TV Mode: 60s</option>
                    </select>
                </div>
                <div class="cust-filter-right" style="display:flex;align-items:center;gap:8px;">
                    <span style="font-size:10.5px;color:#64748b;">Updated: <strong><?= date('h:i:s A') ?></strong></span>
                    <button type="button" class="cust-btn cust-btn-secondary" onclick="location.reload();">Refresh</button>
                </div>
            </form>

            <!-- Row 1: 4 Primary KPIs -->
            <div class="cust-stats-grid" style="grid-template-columns: repeat(4, 1fr); margin-bottom:10px;">
                <div class="cust-stat-card"><div class="cust-stat-info"><span class="cust-stat-label">Active Cust / Supp / Open POs</span><div class="cust-stat-val-row"><span class="cust-stat-value"><?= number_format($activeCusts) ?> <span style="font-size:12px;color:#64748b;font-weight:600;">/ <?= number_format($activeSupps) ?> Supp</span></span><span class="cust-stat-badge badge-neutral"><?= number_format($openPos) ?> POs</span></div></div></div>
                <div class="cust-stat-card"><div class="cust-stat-info"><span class="cust-stat-label">RM Store Stock</span><div class="cust-stat-val-row"><span class="cust-stat-value" style="color:#1e40af;"><?= fmtDash($rmStock) ?></span><span class="cust-stat-badge badge-neutral"><?= $pendIqc ?> Pend IQC</span></div></div></div>
                <div class="cust-stat-card"><div class="cust-stat-info"><span class="cust-stat-label">Today's Production OK</span><div class="cust-stat-val-row"><span class="cust-stat-value" style="color:#16a34a;"><?= fmtDash($todayProdOk) ?></span><span class="cust-stat-badge badge-up"><?= $activeJobs ?> Active JC</span></div></div></div>
                <div class="cust-stat-card"><div class="cust-stat-info"><span class="cust-stat-label">FG Ready / Dispatched</span><div class="cust-stat-val-row"><span class="cust-stat-value" style="color:#16a34a;"><?= fmtDash($fgReady) ?></span><span class="cust-stat-badge badge-up"><?= fmtDash($fgDispTot) ?> Out</span></div></div></div>
            </div>

            <!-- Row 2: 4 Secondary Quality & Asset KPIs -->
            <div class="cust-stats-grid" style="grid-template-columns: repeat(4, 1fr); margin-bottom:12px;">
                <div class="cust-stat-card"><div class="cust-stat-info"><span class="cust-stat-label">First-Pass Yield %</span><div class="cust-stat-val-row"><span class="cust-stat-value" style="color:#1e40af;"><?= number_format($yieldPct, 1) ?>%</span><span class="cust-stat-badge badge-up"><?= fmtDash($totOk) ?> OK</span></div></div></div>
                <div class="cust-stat-card"><div class="cust-stat-info"><span class="cust-stat-label">Rework &amp; Scrap PCBs</span><div class="cust-stat-val-row"><span class="cust-stat-value" style="color:#d97706;"><?= fmtDash($totRw) ?></span><span class="cust-stat-badge badge-neutral"><?= fmtDash($totRej + $scrapPcbs) ?> Scrap</span></div></div></div>
                <div class="cust-stat-card"><div class="cust-stat-info"><span class="cust-stat-label">PDI Passed / Pending Pack</span><div class="cust-stat-val-row"><span class="cust-stat-value"><?= fmtDash($pdiPassed) ?></span><span class="cust-stat-badge badge-neutral"><?= fmtDash($pendPack) ?> Unpacked</span></div></div></div>
                <div class="cust-stat-card"><div class="cust-stat-info"><span class="cust-stat-label">BINs At Cust / Open RGPs</span><div class="cust-stat-val-row"><span class="cust-stat-value" style="color:#b45309;"><?= $binsAtCust ?></span><span class="cust-stat-badge badge-neutral"><?= $openFgRgp + $openRmRgp ?> Open RGP</span></div></div></div>
            </div>

            <!-- Row 3: 7-Day Trend + Quality Yield Donut -->
            <div class="charts-grid" style="margin-bottom:12px;">
                <div class="cust-table-card" style="padding:14px;">
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">
                        <strong style="font-size:13px;color:#0f172a;">7-Day Production Output Trend</strong>
                        <div style="display:flex;gap:10px;font-size:10.5px;color:#475569;">
                            <span><span style="display:inline-block;width:8px;height:8px;background:#16a34a;border-radius:2px;margin-right:3px;"></span>OK</span>
                            <span><span style="display:inline-block;width:8px;height:8px;background:#f59e0b;border-radius:2px;margin-right:3px;"></span>Rework</span>
                            <span><span style="display:inline-block;width:8px;height:8px;background:#ef4444;border-radius:2px;margin-right:3px;"></span>Reject</span>
                        </div>
                    </div>
                    <div style="display:grid;grid-template-columns:repeat(7,1fr);gap:8px;align-items:end;height:145px;padding-top:10px;border-bottom:1px solid #e2e8f0;">
                        <?php foreach ($trendMap as $d):
                            $okH  = round(($d['ok'] / $maxDayTot) * 105);
                            $rwH  = round(($d['rw'] / $maxDayTot) * 105);
                            $rejH = round(($d['rej'] / $maxDayTot) * 105);
                            $sumD = $d['ok'] + $d['rw'] + $d['rej'];
                        ?>
                        <div style="display:flex;flex-direction:column;align-items:center;gap:4px;">
                            <span style="font-size:10px;font-weight:700;color:#475569;"><?= $sumD > 0 ? fmtDash($sumD) : '0' ?></span>
                            <div style="display:flex;flex-direction:column-reverse;width:24px;height:105px;background:#f8fafc;border-radius:4px;overflow:hidden;">
                                <?php if ($okH > 0): ?><div style="height:<?= $okH ?>px;background:#16a34a;" title="OK: <?= fmtDash($d['ok']) ?>"></div><?php endif; ?>
                                <?php if ($rwH > 0): ?><div style="height:<?= $rwH ?>px;background:#f59e0b;" title="Rework: <?= fmtDash($d['rw']) ?>"></div><?php endif; ?>
                                <?php if ($rejH > 0): ?><div style="height:<?= $rejH ?>px;background:#ef4444;" title="Reject: <?= fmtDash($d['rej']) ?>"></div><?php endif; ?>
                            </div>
                            <span style="font-size:10px;color:#64748b;"><?= $d['label'] ?></span>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="cust-table-card" style="padding:14px;">
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">
                        <strong style="font-size:13px;color:#0f172a;">Overall Production Quality Breakdown</strong>
                        <span style="font-size:10.5px;color:#64748b;">Total Logged: <strong><?= fmtDash($totAllProd) ?> PCBs</strong></span>
                    </div>
                    <div style="display:flex;align-items:center;gap:24px;padding:6px 4px;">
                        <div style="position:relative;width:116px;height:116px;flex-shrink:0;">
                            <svg viewBox="0 0 100 100" style="width:116px;height:116px;transform:rotate(-90deg);">
                                <circle cx="50" cy="50" r="42" fill="none" stroke="#f1f5f9" stroke-width="12"></circle>
                                <?php if ($totAllProd > 0): ?>
                                <circle cx="50" cy="50" r="42" fill="none" stroke="#16a34a" stroke-width="12" stroke-dasharray="<?= $okDash ?> <?= $circ ?>" stroke-dashoffset="0"></circle>
                                <circle cx="50" cy="50" r="42" fill="none" stroke="#f59e0b" stroke-width="12" stroke-dasharray="<?= $rwDash ?> <?= $circ ?>" stroke-dashoffset="-<?= $okDash ?>"></circle>
                                <circle cx="50" cy="50" r="42" fill="none" stroke="#ef4444" stroke-width="12" stroke-dasharray="<?= $rejDash ?> <?= $circ ?>" stroke-dashoffset="-<?= $okDash + $rwDash ?>"></circle>
                                <?php endif; ?>
                            </svg>
                            <div style="position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center;">
                                <span style="font-size:17px;font-weight:800;color:#0f172a;"><?= number_format($yieldPct, 1) ?>%</span>
                                <span style="font-size:9.5px;color:#64748b;font-weight:600;">YIELD</span>
                            </div>
                        </div>
                        <div style="flex:1;display:flex;flex-direction:column;gap:8px;font-size:11.5px;">
                            <div style="display:flex;justify-content:space-between;"><span><span style="display:inline-block;width:9px;height:9px;background:#16a34a;border-radius:2px;margin-right:6px;"></span>First-Pass OK</span><strong><?= fmtDash($totOk) ?> PCBs</strong></div>
                            <div style="display:flex;justify-content:space-between;"><span><span style="display:inline-block;width:9px;height:9px;background:#f59e0b;border-radius:2px;margin-right:6px;"></span>Sent to Rework</span><strong><?= fmtDash($totRw) ?> PCBs</strong></div>
                            <div style="display:flex;justify-content:space-between;"><span><span style="display:inline-block;width:9px;height:9px;background:#ef4444;border-radius:2px;margin-right:6px;"></span>Rejected / Scrap</span><strong><?= fmtDash($totRej) ?> PCBs</strong></div>
                            <div style="border-top:1px solid #e2e8f0;padding-top:6px;display:flex;justify-content:space-between;color:#475569;"><span>Planned Target (All JC)</span><strong><?= fmtDash($targetPcbs) ?> PCBs</strong></div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Row 4: Shift-Wise Production + Top Defect Reasons -->
            <div class="charts-grid" style="margin-bottom:12px;">
                <div class="cust-table-card" style="padding:14px;">
                    <div style="margin-bottom:10px;"><strong style="font-size:13px;color:#0f172a;">Shift-Wise Production Comparison</strong></div>
                    <?php if (empty($shiftRows)): ?>
                        <div style="font-size:11.5px;color:#64748b;padding:18px 0;">No shift data available for selected filter.</div>
                    <?php else: ?>
                    <div style="display:flex;flex-direction:column;gap:10px;">
                        <?php foreach ($shiftRows as $sr):
                            $okW  = round(((float)$sr['ok_s'] / $maxShift) * 100);
                            $rwW  = round(((float)$sr['rw_s'] / $maxShift) * 100);
                            $rjW  = round(((float)$sr['rej_s'] / $maxShift) * 100);
                            $sTot = (float)$sr['ok_s'] + (float)$sr['rw_s'] + (float)$sr['rej_s'];
                        ?>
                        <div>
                            <div style="display:flex;justify-content:space-between;font-size:11px;margin-bottom:3px;">
                                <span style="font-weight:600;color:#0f172a;"><?= htmlspecialchars($sr['shift_lbl']) ?></span>
                                <span style="color:#475569;">OK: <strong style="color:#16a34a;"><?= fmtDash($sr['ok_s']) ?></strong> &bull; RW: <strong style="color:#d97706;"><?= fmtDash($sr['rw_s']) ?></strong> &bull; Rej: <strong style="color:#dc2626;"><?= fmtDash($sr['rej_s']) ?></strong> (<?= fmtDash($sTot) ?>)</span>
                            </div>
                            <div style="display:flex;height:8px;background:#f1f5f9;border-radius:4px;overflow:hidden;">
                                <div style="width:<?= $okW ?>%;background:#16a34a;"></div>
                                <div style="width:<?= $rwW ?>%;background:#f59e0b;"></div>
                                <div style="width:<?= $rjW ?>%;background:#ef4444;"></div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>

                <div class="cust-table-card" style="padding:14px;">
                    <div style="margin-bottom:10px;"><strong style="font-size:13px;color:#0f172a;">Top Defect / Rejection Reasons</strong></div>
                    <?php if (empty($defectRows)): ?>
                        <div style="font-size:11.5px;color:#64748b;padding:18px 0;">No rejection / defect reasons recorded yet.</div>
                    <?php else: ?>
                    <div style="display:flex;flex-direction:column;gap:9px;">
                        <?php foreach ($defectRows as $dr):
                            $dPct = round(((float)$dr['def_qty'] / $maxDef) * 100);
                        ?>
                        <div>
                            <div style="display:flex;justify-content:space-between;font-size:11px;margin-bottom:3px;">
                                <span style="font-weight:600;color:#0f172a;"><?= htmlspecialchars($dr['reason_lbl']) ?></span>
                                <span style="font-weight:700;color:#dc2626;"><?= fmtDash($dr['def_qty']) ?> PCBs</span>
                            </div>
                            <div style="height:7px;background:#fef2f2;border-radius:4px;overflow:hidden;">
                                <div style="width:<?= $dPct ?>%;height:100%;background:#ef4444;border-radius:4px;"></div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Row 5: Stage Pipeline + BIN Fleet & Top Customer FG Volume -->
            <div class="charts-grid" style="margin-bottom:12px;">
                <div class="cust-table-card" style="padding:14px;">
                    <div style="margin-bottom:10px;"><strong style="font-size:13px;color:#0f172a;">Manufacturing Stage Pipeline</strong></div>
                    <?php
                    $stages = [
                        ['label' => 'SMT Floor 1 OK',    'val' => $smtOk,     'color' => '#2563eb'],
                        ['label' => 'MI Floor 2 OK',     'val' => $miOk,      'color' => '#0284c7'],
                        ['label' => 'PDI Passed',        'val' => $pdiPassed, 'color' => '#7c3aed'],
                        ['label' => 'FG Store Packed',   'val' => $fgPacked,  'color' => '#16a34a'],
                        ['label' => 'Dispatched (DC)',   'val' => $fgDispTot, 'color' => '#0f172a'],
                    ];
                    ?>
                    <div style="display:flex;flex-direction:column;gap:9px;">
                        <?php foreach ($stages as $sg):
                            $wPct = round(($sg['val'] / $maxStage) * 100);
                        ?>
                        <div>
                            <div style="display:flex;justify-content:space-between;font-size:11px;margin-bottom:3px;">
                                <span style="font-weight:600;color:#334155;"><?= $sg['label'] ?></span>
                                <span style="font-weight:700;color:#0f172a;"><?= fmtDash($sg['val']) ?> PCBs</span>
                            </div>
                            <div style="height:8px;background:#f1f5f9;border-radius:4px;overflow:hidden;">
                                <div style="width:<?= $wPct ?>%;height:100%;background:<?= $sg['color'] ?>;border-radius:4px;"></div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="cust-table-card" style="padding:14px;">
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">
                        <strong style="font-size:13px;color:#0f172a;">BIN Fleet &amp; Top Customer FG Volume</strong>
                        <span style="font-size:10.5px;color:#64748b;">DCs (Period): <strong><?= $todayDcs ?></strong></span>
                    </div>
                    <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin-bottom:12px;">
                        <div style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:6px;padding:7px 10px;"><div style="font-size:10px;color:#166534;font-weight:600;">BINs Available</div><div style="font-size:16px;font-weight:800;color:#15803d;"><?= $binsAvail ?></div></div>
                        <div style="background:#eff6ff;border:1px solid #bfdbfe;border-radius:6px;padding:7px 10px;"><div style="font-size:10px;color:#1e40af;font-weight:600;">BINs Occupied</div><div style="font-size:16px;font-weight:800;color:#1d4ed8;"><?= $binsOcc ?></div></div>
                        <div style="background:#fffbeb;border:1px solid #fde68a;border-radius:6px;padding:7px 10px;"><div style="font-size:10px;color:#92400e;font-weight:600;">At Customer</div><div style="font-size:16px;font-weight:800;color:#b45309;"><?= $binsAtCust ?></div></div>
                    </div>
                    <div style="display:flex;flex-direction:column;gap:7px;">
                        <?php if (empty($topCusts)): ?>
                            <div style="font-size:11.5px;color:#64748b;padding:12px 0;">No packed FG volume recorded yet.</div>
                        <?php else: foreach ($topCusts as $tc):
                            $pct = round(((float)$tc['packed_s'] / $maxCustVol) * 100);
                        ?>
                        <div>
                            <div style="display:flex;justify-content:space-between;font-size:11px;margin-bottom:2px;">
                                <span style="font-weight:600;color:#0f172a;"><?= htmlspecialchars($tc['customer_name']) ?></span>
                                <span style="color:#475569;"><?= fmtDash($tc['disp_s']) ?> / <?= fmtDash($tc['packed_s']) ?> PCBs</span>
                            </div>
                            <div style="height:6px;background:#f1f5f9;border-radius:4px;overflow:hidden;"><div style="width:<?= $pct ?>%;height:100%;background:#1e40af;border-radius:4px;"></div></div>
                        </div>
                        <?php endforeach; endif; ?>
                    </div>
                </div>
            </div>

            <!-- Row 6: Bottleneck & Overdue RGP Alerts + Top Consumed RM Items -->
            <div class="charts-grid" style="margin-bottom:12px;">
                <div class="cust-table-card" style="padding:12px;">
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">
                        <strong style="font-size:13px;color:#0f172a;">Bottleneck &amp; Overdue RGP Alerts</strong>
                        <div style="display:flex;gap:6px;font-size:10px;">
                            <span class="cust-badge badge-on-hold">BOM QC: <?= $pendBomQc ?></span>
                            <span class="cust-badge badge-neutral">IQC: <?= $pendIqc ?></span>
                        </div>
                    </div>
                    <div class="cust-table-wrap">
                        <table class="cust-table" style="font-size:11px;">
                            <thead><tr><th>Type</th><th>RGP No</th><th>Customer / Party</th><th>Overdue</th></tr></thead>
                            <tbody>
                                <?php if (empty($overdueList)): ?>
                                    <tr><td colspan="4" style="text-align:center;padding:20px;color:#16a34a;font-weight:600;">No overdue RGPs right now.</td></tr>
                                <?php else: foreach ($overdueList as $ov): ?>
                                    <tr>
                                        <td><span class="cust-badge badge-on-hold"><?= htmlspecialchars($ov['src']) ?></span></td>
                                        <td style="font-family:monospace;font-weight:700;"><?= htmlspecialchars($ov['gp_no']) ?></td>
                                        <td><?= htmlspecialchars($ov['party_name']) ?></td>
                                        <td style="color:#dc2626;font-weight:700;"><?= (int)$ov['ov_days'] ?> Days</td>
                                    </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="cust-table-card" style="padding:12px;">
                    <div style="margin-bottom:8px;"><strong style="font-size:13px;color:#0f172a;">Top Issued / Consumed RM Components</strong></div>
                    <div class="cust-table-wrap">
                        <table class="cust-table" style="font-size:11px;">
                            <thead><tr><th>Item Code</th><th>Component / Material</th><th>UOM</th><th>Total Issued</th></tr></thead>
                            <tbody>
                                <?php if (empty($topRmList)): ?>
                                    <tr><td colspan="4" style="text-align:center;padding:20px;color:#64748b;">No RM issues recorded yet.</td></tr>
                                <?php else: foreach ($topRmList as $rm): ?>
                                    <tr>
                                        <td style="font-family:monospace;font-weight:700;"><?= htmlspecialchars($rm['item_code']) ?></td>
                                        <td><?= htmlspecialchars($rm['item_name']) ?></td>
                                        <td><?= htmlspecialchars($rm['uom']) ?></td>
                                        <td style="font-weight:700;color:#1e40af;"><?= fmtDash($rm['used_qty']) ?></td>
                                    </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Row 7: Live Production Logs & Recent Dispatches -->
            <div class="charts-grid">
                <div class="cust-table-card" style="padding:12px;">
                    <div style="margin-bottom:8px;"><strong style="font-size:13px;color:#0f172a;">Live Production Floor Feed</strong></div>
                    <div class="cust-table-wrap">
                        <table class="cust-table" style="font-size:11px;">
                            <thead><tr><th>Job Card</th><th>Customer</th><th>Part No</th><th>Process</th><th>OK</th><th>RW</th><th>Rej</th></tr></thead>
                            <tbody>
                                <?php if (empty($liveLogs)): ?>
                                    <tr><td colspan="7" style="text-align:center;padding:24px;color:#64748b;">No production logs yet.</td></tr>
                                <?php else: foreach ($liveLogs as $lg): ?>
                                    <tr>
                                        <td style="font-family:monospace;font-weight:700;white-space:nowrap;"><?= htmlspecialchars($lg['req_no']) ?></td>
                                        <td style="white-space:nowrap;"><?= htmlspecialchars($lg['customer_name']) ?></td>
                                        <td style="font-family:monospace;white-space:nowrap;"><?= htmlspecialchars($lg['part_number']) ?></td>
                                        <td style="white-space:nowrap;color:#475569;"><?= htmlspecialchars($lg['process_name']) ?></td>
                                        <td style="font-weight:700;color:#16a34a;"><?= fmtDash($lg['ok_qty']) ?></td>
                                        <td style="font-weight:700;color:#d97706;"><?= fmtDash($lg['rw_qty']) ?></td>
                                        <td style="font-weight:700;color:#dc2626;"><?= fmtDash($lg['rej_qty']) ?></td>
                                    </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="cust-table-card" style="padding:12px;">
                    <div style="margin-bottom:8px;"><strong style="font-size:13px;color:#0f172a;">Recent Dispatches (Delivery Challans)</strong></div>
                    <div class="cust-table-wrap">
                        <table class="cust-table" style="font-size:11px;">
                            <thead><tr><th>DC No</th><th>Date</th><th>Invoice No</th><th>Customer</th><th>Qty</th><th>Vehicle</th></tr></thead>
                            <tbody>
                                <?php if (empty($recentDcs)): ?>
                                    <tr><td colspan="6" style="text-align:center;padding:24px;color:#64748b;">No dispatches yet.</td></tr>
                                <?php else: foreach ($recentDcs as $dc): ?>
                                    <tr>
                                        <td style="font-family:monospace;font-weight:700;white-space:nowrap;"><?= htmlspecialchars($dc['dc_no']) ?></td>
                                        <td style="color:#64748b;white-space:nowrap;"><?= htmlspecialchars($dc['dc_date_str']) ?></td>
                                        <td style="font-family:monospace;white-space:nowrap;"><?= htmlspecialchars($dc['invoice_no'] ?: '-') ?></td>
                                        <td style="white-space:nowrap;"><?= htmlspecialchars($dc['customer_name']) ?></td>
                                        <td style="font-weight:700;color:#16a34a;white-space:nowrap;"><?= fmtDash($dc['total_qty']) ?> PCBs</td>
                                        <td style="font-family:monospace;white-space:nowrap;"><?= htmlspecialchars($dc['vehicle_no'] ?: '-') ?></td>
                                    </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <?php endif; ?>
        </div>
    </main>

    <?php if (viros_can_access('dashboard.php') && $autoRef > 0): ?>
    <script>setTimeout(() => location.reload(), <?= $autoRef * 1000 ?>);</script>
    <?php endif; ?>

<?php
include_once 'viros_includes/viros_footer.php';
?>
