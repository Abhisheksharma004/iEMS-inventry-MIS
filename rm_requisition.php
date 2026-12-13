<?php
$page_title = "RM Requisition";
$extra_css  = ['viros_css/viros_customers.css'];
$extra_js   = ['viros_js/viros_rm_requisition.js'];

require_once 'viros_config/viros_db.php';

// 1. KPI Statistics
$statSql = "
    SELECT 
        COUNT(*) AS total_reqs,
        SUM(CASE WHEN req_status = 'pending_issue' THEN 1 ELSE 0 END) AS pending_reqs,
        SUM(CASE WHEN req_status = 'partial_issued' THEN 1 ELSE 0 END) AS partial_reqs,
        SUM(CASE WHEN req_status = 'issued' THEN 1 ELSE 0 END) AS issued_reqs
    FROM [dbo].[ve_rm_requisitions]
";
$statStmt = sqlsrv_query($conn, $statSql);
$stats = ($statStmt && $r = sqlsrv_fetch_array($statStmt, SQLSRV_FETCH_ASSOC)) ? $r : [
    'total_reqs' => 0, 'pending_reqs' => 0, 'partial_reqs' => 0, 'issued_reqs' => 0
];

$totalReqs   = (int)($stats['total_reqs'] ?? 0);
$pendingReqs = (int)($stats['pending_reqs'] ?? 0);
$partialReqs = (int)($stats['partial_reqs'] ?? 0);
$issuedReqs  = (int)($stats['issued_reqs'] ?? 0);

// 2. Fetch Requisitions List
$reqSql = "
    SELECT r.*, CONVERT(VARCHAR(10), r.req_date, 120) AS req_date_str, c.customer_name,
           (SELECT COUNT(*) FROM [dbo].[ve_rm_requisition_items] ri WHERE ri.req_id = r.id) AS line_count,
           b.status AS bom_status,
           (
               SELECT TOP 1 b2.bom_code + ' (' + b2.ecn_version + ')'
               FROM [dbo].[ve_boms] b2
               WHERE b.status = 'inactive' AND b2.part_id = b.part_id AND b2.customer_code = b.customer_code
                 AND b2.status = 'active' AND b2.qc_status = 'approved' AND b2.id > b.id
               ORDER BY b2.id DESC
           ) AS newer_bom_label
    FROM [dbo].[ve_rm_requisitions] r
    LEFT JOIN [dbo].[ve_customers] c ON r.customer_code = c.customer_code
    LEFT JOIN [dbo].[ve_boms] b ON r.bom_id = b.id
    ORDER BY r.id DESC
";
$reqStmt = sqlsrv_query($conn, $reqSql);
$reqList = [];
if ($reqStmt) {
    while ($row = sqlsrv_fetch_array($reqStmt, SQLSRV_FETCH_ASSOC)) {
        $reqList[] = $row;
    }
}

// 3. Fetch Open PO Line Items (with Approved BOM + check if newer ECN exists)
$poSql = "
    SELECT pi.id AS po_item_id, p.po_number, p.customer_code, c.customer_name,
           pi.bom_id, pi.bom_code, pi.part_number, pi.order_qty,
           b.status AS bom_status, b.ecn_version,
           nb.id AS latest_bom_id, nb.bom_code AS latest_bom_code, nb.ecn_version AS latest_ecn_version
    FROM [dbo].[ve_customer_po_items] pi
    INNER JOIN [dbo].[ve_customer_pos] p ON pi.po_id = p.id
    INNER JOIN [dbo].[ve_boms] b ON pi.bom_id = b.id
    LEFT JOIN [dbo].[ve_customers] c ON p.customer_code = c.customer_code
    OUTER APPLY (
        SELECT TOP 1 b2.id, b2.bom_code, b2.ecn_version
        FROM [dbo].[ve_boms] b2
        WHERE b.status = 'inactive' AND b2.part_id = b.part_id AND b2.customer_code = b.customer_code
          AND b2.status = 'active' AND b2.qc_status = 'approved' AND b2.id > b.id
        ORDER BY b2.id DESC
    ) nb
    WHERE p.po_status IN ('open', 'in_progress') AND b.qc_status = 'approved'
    ORDER BY p.id DESC, pi.line_no ASC
";
$poStmt = sqlsrv_query($conn, $poSql);
$poItems = [];
if ($poStmt) {
    while ($pr = sqlsrv_fetch_array($poStmt, SQLSRV_FETCH_ASSOC)) {
        $poItems[] = $pr;
    }
}

// 4. Fetch All Approved BOMs (for direct Requisition without PO if needed)
$bomSql = "
    SELECT b.id, b.bom_code, b.part_number, b.ecn_version, b.customer_code, c.customer_name
    FROM [dbo].[ve_boms] b
    LEFT JOIN [dbo].[ve_customers] c ON b.customer_code = c.customer_code
    WHERE b.qc_status = 'approved' AND b.status = 'active'
    ORDER BY b.id DESC
";
$bomStmt = sqlsrv_query($conn, $bomSql);
$approvedBoms = [];
if ($bomStmt) {
    while ($br = sqlsrv_fetch_array($bomStmt, SQLSRV_FETCH_ASSOC)) {
        $approvedBoms[] = $br;
    }
}

// 5. Fetch Active Customers
$custSql = "SELECT customer_code, customer_name FROM [dbo].[ve_customers] WHERE account_status = 'active' ORDER BY customer_name ASC";
$custStmt = sqlsrv_query($conn, $custSql);
$customersList = [];
if ($custStmt) {
    while ($cr = sqlsrv_fetch_array($custStmt, SQLSRV_FETCH_ASSOC)) {
        $customersList[] = $cr;
    }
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
                    <span class="cust-breadcrumb-link">Production (MES)</span>
                    <span class="cust-breadcrumb-separator">/</span>
                    <span class="cust-breadcrumb-current">RM Requisition</span>
                    <span class="cust-badge-count"><?= number_format($totalReqs) ?> Requisitions</span>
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

                    <button type="button" class="cust-btn cust-btn-secondary" id="exportBtn" title="Export Requisitions to CSV">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                            <polyline points="7 10 12 15 17 10"></polyline>
                            <line x1="12" y1="15" x2="12" y2="3"></line>
                        </svg>
                        <span>Export CSV</span>
                    </button>

                    <button type="button" class="cust-btn cust-btn-primary" id="addReqBtn">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                            <line x1="12" y1="5" x2="12" y2="19"></line>
                            <line x1="5" y1="12" x2="19" y2="12"></line>
                        </svg>
                        <span>New RM Requisition</span>
                    </button>
                </div>
            </div>

            <!-- 2. KPI Summary Ribbon -->
            <div class="cust-stats-grid" style="grid-template-columns: repeat(4, 1fr);">
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Total Requisitions</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($totalReqs) ?></span>
                            <span class="cust-stat-badge badge-neutral">Job Cards</span>
                        </div>
                    </div>
                </div>
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Pending Issue</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($pendingReqs) ?></span>
                            <span class="cust-stat-badge badge-neutral">Store Queue</span>
                        </div>
                    </div>
                </div>
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Partial Issued</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($partialReqs) ?></span>
                            <span class="cust-stat-badge badge-neutral">Kitting</span>
                        </div>
                    </div>
                </div>
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Fully Issued</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($issuedReqs) ?></span>
                            <span class="cust-stat-badge badge-up">On Floor</span>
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
                        <input type="text" class="cust-search-input" id="reqSearchInput" placeholder="Search req no, PO, BOM, part, customer...">
                    </div>

                    <select class="cust-filter-select" id="customerFilter">
                        <option value="">All Customers</option>
                        <?php foreach ($customersList as $c): ?>
                            <option value="<?= strtolower(htmlspecialchars($c['customer_code'])) ?>"><?= htmlspecialchars($c['customer_name']) ?></option>
                        <?php endforeach; ?>
                    </select>

                    <select class="cust-filter-select" id="statusFilter">
                        <option value="">All Statuses</option>
                        <option value="pending_issue">Pending Issue</option>
                        <option value="partial_issued">Partial Issued</option>
                        <option value="issued">Issued</option>
                    </select>
                </div>
                <div class="cust-filter-right">
                    <button type="button" class="cust-btn cust-btn-secondary" id="resetFiltersBtn">Reset</button>
                </div>
            </div>

            <!-- 4. Requisitions Table -->
            <div class="cust-table-card">
                <div class="cust-table-wrap">
                    <table class="cust-table" id="reqTable">
                        <thead>
                            <tr>
                                <th>Req No &amp; Date</th>
                                <th>PO &amp; BOM</th>
                                <th>Part Number</th>
                                <th>Customer &amp; Floor</th>
                                <th>Target PCBs</th>
                                <th>Status</th>
                                <th class="col-actions">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="reqTableBody">
                            <?php if (empty($reqList)): ?>
                                <tr class="empty-state-row">
                                    <td colspan="7" style="text-align:center;padding:36px;color:#64748b;">
                                        No RM Requisitions found. Click <strong>"New RM Requisition"</strong> to request raw material for production.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($reqList as $rq):
                                    $st = strtolower($rq['req_status'] ?? 'pending_issue');
                                    $rowJson = htmlspecialchars(json_encode($rq), ENT_QUOTES, 'UTF-8');
                                    $badgeCls = $st === 'issued' ? 'badge-active' : 'badge-on-hold';
                                    $stLabel = $st === 'issued' ? 'Issued' : ($st === 'partial_issued' ? 'Partial Issued' : 'Pending Issue');
                                ?>
                                <tr data-customer="<?= strtolower(htmlspecialchars($rq['customer_code'])) ?>" data-status="<?= htmlspecialchars($st) ?>" data-req='<?= $rowJson ?>'>
                                    <td>
                                        <span class="cust-badge" style="background:#f8fafc;border:1px solid #cbd5e1;font-family:monospace;font-size:10.5px;padding:1px 6px;font-weight:700;"><?= htmlspecialchars($rq['req_no']) ?></span>
                                        <div style="font-size:10px;color:#64748b;margin-top:2px;"><?= htmlspecialchars($rq['req_date_str']) ?></div>
                                    </td>
                                    <td>
                                        <div style="font-family:monospace;font-weight:600;"><?= htmlspecialchars($rq['po_number'] ?: 'Direct BOM') ?></div>
                                        <div style="font-size:10px;color:#64748b;font-family:monospace;"><?= htmlspecialchars($rq['bom_code']) ?> (<?= (int)$rq['line_count'] ?> items)</div>
                                        <?php if ($st === 'pending_issue' && !empty($rq['newer_bom_label'])): ?>
                                            <div style="margin-top:2px;"><span class="cust-badge" style="background:#fffbeb;border:1px solid #fde68a;color:#b45309;font-size:9.5px;padding:1px 5px;">&#9888; New ECN: <?= htmlspecialchars($rq['newer_bom_label']) ?></span></div>
                                        <?php endif; ?>
                                    </td>
                                    <td style="font-family:monospace;font-weight:600;"><?= htmlspecialchars($rq['part_number']) ?></td>
                                    <td>
                                        <div style="font-weight:500;"><?= htmlspecialchars($rq['customer_name'] ?? $rq['customer_code']) ?></div>
                                        <div style="font-size:10px;color:#64748b;"><?= htmlspecialchars($rq['target_floor']) ?></div>
                                    </td>
                                    <td><strong><?= rtrim(rtrim(number_format((float)$rq['target_pcb_qty'], 4, '.', ','), '0'), '.') ?></strong> PCBs</td>
                                    <td><span class="cust-badge <?= $badgeCls ?>"><span class="cust-badge-dot"></span> <?= $stLabel ?></span></td>
                                    <td style="text-align:right;">
                                        <div class="cust-actions-cell" style="justify-content:flex-end;">
                                            <button type="button" class="cust-row-btn btn-view-req" title="View Requisition Status">
                                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                                    <circle cx="12" cy="12" r="3"></circle>
                                                </svg>
                                            </button>
                                            <button type="button" class="cust-row-btn btn-print-req" title="Print RM Request Letter">
                                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <polyline points="6 9 6 2 18 2 18 9"></polyline>
                                                    <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path>
                                                    <rect x="6" y="14" width="12" height="8"></rect>
                                                </svg>
                                            </button>
                                            <?php if ($st === 'issued'): ?>
                                            <button type="button" class="cust-row-btn btn-print-jobcard" title="Print Production Floor Job Card" style="color:#0f172a;border-color:#cbd5e1;background:#f8fafc;">
                                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"></path>
                                                    <rect x="8" y="2" width="8" height="4" rx="1" ry="1"></rect>
                                                    <line x1="9" y1="12" x2="15" y2="12"></line>
                                                    <line x1="9" y1="16" x2="13" y2="16"></line>
                                                </svg>
                                            </button>
                                            <?php endif; ?>
                                            <?php if ($st === 'pending_issue'): ?>
                                            <button type="button" class="cust-row-btn btn-delete" title="Delete Requisition">
                                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <polyline points="3 6 5 6 21 6"></polyline>
                                                    <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
                                                </svg>
                                            </button>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <div class="cust-pagination-bar">
                    <span class="cust-page-info" id="paginationInfo">
                        Showing <strong><?= count($reqList) ?></strong> of <strong><?= count($reqList) ?></strong> Requisitions
                    </span>
                </div>
            </div>

        </div>
    </main>

    <!-- Drawer 1: New RM Requisition -->
    <div class="cust-drawer-overlay" id="reqDrawerOverlay">
        <div class="cust-drawer" style="max-width: 880px; width: 96%;">
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group">
                    <span class="cust-drawer-title">New RM Requisition (Production Kitting)</span>
                </div>
                <button type="button" class="cust-drawer-close" id="closeDrawerBtn">&times;</button>
            </div>

            <form id="reqForm" class="cust-drawer-body cust-form-simple-body" style="padding-bottom: 30px;">
                <div class="cust-form-block">
                    <div class="cust-form-block-header">Job Card &amp; BOM Selection</div>
                    <div class="cust-form-row">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="reqNo">Requisition No</label>
                            <input type="text" class="cust-form-input" id="reqNo" name="reqNo" placeholder="Auto-generated" readonly style="background: #f8fafc; font-family: monospace; font-weight: 700;">
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="reqDate">Date <span class="req">*</span></label>
                            <input type="date" class="cust-form-input" id="reqDate" name="reqDate" value="<?= date('Y-m-d') ?>" required>
                        </div>
                    </div>

                    <div class="cust-form-row">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="reqPoItemId">Customer PO (Optional)</label>
                            <select class="cust-form-select" id="reqPoItemId" name="poItemId">
                                <option value="">-- Direct BOM (No PO) --</option>
                                <?php foreach ($poItems as $pi): ?>
                                    <option value="<?= (int)$pi['po_item_id'] ?>"
                                            data-bom-id="<?= (int)$pi['bom_id'] ?>"
                                            data-qty="<?= (float)$pi['order_qty'] ?>"
                                            data-bom-status="<?= htmlspecialchars($pi['bom_status'] ?? 'active') ?>"
                                            data-ecn="<?= htmlspecialchars($pi['ecn_version'] ?? '') ?>"
                                            data-latest-bom-id="<?= (int)($pi['latest_bom_id'] ?? 0) ?>"
                                            data-latest-bom-code="<?= htmlspecialchars($pi['latest_bom_code'] ?? '') ?>"
                                            data-latest-ecn="<?= htmlspecialchars($pi['latest_ecn_version'] ?? '') ?>">
                                        <?= htmlspecialchars($pi['po_number']) ?> — <?= htmlspecialchars($pi['part_number']) ?> (Order: <?= (float)$pi['order_qty'] ?>)<?= !empty($pi['latest_bom_id']) ? ' [⚠ Old BOM ' . htmlspecialchars($pi['ecn_version']) . ']' : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="reqBomId">Approved BOM <span class="req">*</span></label>
                            <select class="cust-form-select" id="reqBomId" name="bomId" required>
                                <option value="">-- Select Approved BOM --</option>
                                <?php foreach ($approvedBoms as $bm): ?>
                                    <option value="<?= (int)$bm['id'] ?>"><?= htmlspecialchars($bm['bom_code']) ?> (<?= htmlspecialchars($bm['ecn_version']) ?>) — <?= htmlspecialchars($bm['part_number']) ?> [<?= htmlspecialchars($bm['customer_name'] ?? $bm['customer_code']) ?>]</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div id="poEcnWarningBanner" style="display:none;margin-top:8px;padding:8px 10px;border-radius:4px;font-size:11px;background:#fffbeb;border:1px solid #fde68a;color:#b45309;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;"></div>

                    <div class="cust-form-row">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="reqMode">Requisition Mode</label>
                            <select class="cust-form-select" id="reqMode" name="reqMode">
                                <option value="full">Full BOM Kitting (Standard)</option>
                                <option value="ecn_delta">ECN Delta (Extra / Added Material Only)</option>
                            </select>
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="targetPcbQty">Target PCB Qty (or Balance ECN Qty) <span class="req">*</span></label>
                            <input type="number" step="1" min="1" class="cust-form-input" id="targetPcbQty" name="targetPcbQty" value="10" required>
                        </div>
                    </div>

                    <div class="cust-form-row">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="targetFloor">Target Production Floor</label>
                            <select class="cust-form-select" id="targetFloor" name="targetFloor">
                                <option value="SMT Floor 1">SMT Line (Floor 1)</option>
                                <option value="MI Floor 2">MI Assembly (Floor 2)</option>
                            </select>
                        </div>
                        <div class="cust-form-group"></div>
                    </div>

                    <div id="ecnDeltaHintBanner" style="display:none;margin-top:8px;padding:8px 10px;border-radius:4px;font-size:11px;background:#eff6ff;border:1px solid #bfdbfe;color:#1e40af;"></div>
                </div>

                <div class="cust-form-block">
                    <div class="cust-form-block-header">Required Components &amp; Store Stock Check</div>
                    <div style="border: 1px solid #e2e8f0; border-radius: 4px; overflow: visible;">
                        <table class="cust-table" style="font-size: 10.5px; table-layout: fixed; width: 100%;">
                            <thead>
                                <tr style="background: #f8fafc;">
                                    <th style="width: 30px; text-align: center; padding: 6px 4px;"></th>
                                    <th style="padding: 6px 8px;">Item Code &amp; Name</th>
                                    <th style="width: 64px; padding: 6px 6px;">Qty/PCB</th>
                                    <th style="width: 82px; padding: 6px 6px;">In Store</th>
                                    <th style="width: 74px; padding: 6px 6px;">In Prod</th>
                                    <th style="width: 118px; padding: 6px 8px;">Required</th>
                                </tr>
                            </thead>
                            <tbody id="reqPreviewBody">
                                <tr><td colspan="6" style="text-align:center;color:#94a3b8;padding:18px;">Select an Approved BOM above to calculate component requirements.</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="cust-form-block" id="reqRelatedPreviewBlock" style="display: none;">
                    <div class="cust-form-block-header">Related Items (Components / Consumables)</div>
                    <div style="border: 1px solid #e2e8f0; border-radius: 4px; overflow: visible;">
                        <table class="cust-table" style="font-size: 10.5px; table-layout: fixed; width: 100%;">
                            <thead>
                                <tr style="background: #f8fafc;">
                                    <th style="width: 30px; text-align: center; padding: 6px 4px;"></th>
                                    <th style="padding: 6px 8px;">Item Code &amp; Name</th>
                                    <th style="width: 64px; padding: 6px 6px;">Qty/PCB</th>
                                    <th style="width: 82px; padding: 6px 6px;">In Store</th>
                                    <th style="width: 74px; padding: 6px 6px;">In Prod</th>
                                    <th style="width: 118px; padding: 6px 8px;">Required</th>
                                </tr>
                            </thead>
                            <tbody id="reqRelatedPreviewBody"></tbody>
                        </table>
                    </div>
                </div>

                <div class="cust-form-block">
                    <div class="cust-form-group full-width">
                        <label class="cust-form-label" for="reqRemarks">Remarks</label>
                        <textarea class="cust-form-textarea" id="reqRemarks" name="remarks" rows="2" placeholder="Optional shift / line instructions..."></textarea>
                    </div>
                </div>
            </form>

            <div class="cust-drawer-footer">
                <button type="button" class="cust-btn cust-btn-secondary" id="cancelDrawerBtn">Cancel</button>
                <button type="submit" form="reqForm" class="cust-btn cust-btn-primary" id="saveReqBtn">Create RM Requisition</button>
            </div>
        </div>
    </div>

    <!-- Drawer 2: Requisition Status & Kitting Details (Read-Only for Production) -->
    <div class="cust-drawer-overlay" id="issueDrawerOverlay">
        <div class="cust-drawer" style="max-width: 840px; width: 96%;">
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group">
                    <span class="cust-drawer-title" id="issueDrawerTitle">RM Requisition Details</span>
                </div>
                <button type="button" class="cust-drawer-close" id="closeIssueDrawerBtn">&times;</button>
            </div>

            <div class="cust-drawer-body cust-view-simple-body">
                <input type="hidden" id="issueReqId" value="">
                <div class="cust-view-block">
                    <div class="cust-view-block-header">Requisition Summary</div>
                    <div id="issueReqSummary" style="font-size: 11.5px; color: #0f172a;"></div>
                </div>

                <div class="cust-view-block">
                    <div class="cust-view-block-header">BOM Material Kitting Status &amp; FIFO Suggestions</div>
                    <div class="cust-table-wrap" style="max-height: 280px; overflow-y: auto;">
                        <table class="cust-table" style="font-size: 10.5px;">
                            <thead>
                                <tr style="background: #f8fafc;">
                                    <th>Item Code &amp; Name</th>
                                    <th>Required</th>
                                    <th>Issued</th>
                                    <th>Remaining</th>
                                    <th>Suggested FIFO Batch (Rack)</th>
                                </tr>
                            </thead>
                            <tbody id="issueItemsBody"></tbody>
                        </table>
                    </div>
                </div>

                <div class="cust-view-block" id="issueRelatedItemsBlock" style="display: none;">
                    <div class="cust-view-block-header">Related Items (Components / Consumables)</div>
                    <div class="cust-table-wrap" style="max-height: 240px; overflow-y: auto;">
                        <table class="cust-table" style="font-size: 10.5px;">
                            <thead>
                                <tr style="background: #f8fafc;">
                                    <th>Item Code &amp; Name</th>
                                    <th>Required</th>
                                    <th>Issued</th>
                                    <th>Remaining</th>
                                    <th>Suggested FIFO Batch (Rack)</th>
                                </tr>
                            </thead>
                            <tbody id="issueRelatedItemsBody"></tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="cust-drawer-footer">
                <button type="button" class="cust-btn cust-btn-primary" id="printJobCardFromDrawerBtn" style="display:none;">
                    <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <polyline points="6 9 6 2 18 2 18 9"></polyline>
                        <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path>
                        <rect x="6" y="14" width="12" height="8"></rect>
                    </svg>
                    <span>Print Job Card</span>
                </button>
                <button type="button" class="cust-btn cust-btn-secondary" id="printReqFromDrawerBtn">
                    <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <polyline points="6 9 6 2 18 2 18 9"></polyline>
                        <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path>
                        <rect x="6" y="14" width="12" height="8"></rect>
                    </svg>
                    <span>Print Request Letter</span>
                </button>
                <button type="button" class="cust-btn cust-btn-secondary" id="closeIssueFooterBtn">Close</button>
            </div>
        </div>
    </div>

<?php include_once 'viros_includes/viros_footer.php'; ?>
