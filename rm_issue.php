<?php
$page_title = "Material Issue";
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

// 2. Fetch Requisitions List (only Partial / Fully Issued — pending requests stay hidden until scanned)
$reqSql = "
    SELECT r.*, CONVERT(VARCHAR(10), r.req_date, 120) AS req_date_str, c.customer_name,
           (SELECT COUNT(*) FROM [dbo].[ve_rm_requisition_items] ri WHERE ri.req_id = r.id) AS line_count,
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
    WHERE r.req_status IN ('partial_issued', 'issued')
    ORDER BY CASE WHEN r.req_status = 'issued' THEN 1 ELSE 0 END ASC, r.id DESC
";
$reqStmt = sqlsrv_query($conn, $reqSql);
$reqList = [];
if ($reqStmt) {
    while ($row = sqlsrv_fetch_array($reqStmt, SQLSRV_FETCH_ASSOC)) {
        $reqList[] = $row;
    }
}

// 3. Fetch Active Customers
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
                    <span class="cust-breadcrumb-link">Inventory (RM)</span>
                    <span class="cust-breadcrumb-separator">/</span>
                    <span class="cust-breadcrumb-current">Material Issue (FIFO)</span>
                    <span class="cust-badge-count"><?= number_format($pendingReqs + $partialReqs) ?> Open Requests</span>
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

                    <button type="button" class="cust-btn cust-btn-primary" id="scanIssueRmTopBtn">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                            <path d="M3 7V5a2 2 0 0 1 2-2h2"></path>
                            <path d="M17 3h2a2 2 0 0 1 2 2v2"></path>
                            <path d="M21 17v2a2 2 0 0 1-2 2h-2"></path>
                            <path d="M7 21H5a2 2 0 0 1-2-2v-2"></path>
                            <line x1="7" y1="12" x2="17" y2="12"></line>
                        </svg>
                        <span>Scan &amp; Issue RM</span>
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
                            <span class="cust-stat-badge badge-neutral">All Requests</span>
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

            <!-- 4. Store Material Issue Queue Table -->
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
                                        No issued requisitions yet. Click <strong>"Scan &amp; Issue RM"</strong> above and scan the Requisition Barcode from the printed Request Letter.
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
                                        <?php if (!empty($rq['newer_bom_label'])): ?>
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
                                            <button type="button" class="cust-btn cust-btn-secondary btn-issue-rm" style="height:24px;font-size:10.5px;padding:0 10px;">
                                                <?= $st !== 'issued' ? 'Continue Issue' : 'View Issued' ?>
                                            </button>
                                            <button type="button" class="cust-row-btn btn-print-req" data-letter-type="issue" title="Print RM Issue Letter">
                                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <polyline points="6 9 6 2 18 2 18 9"></polyline>
                                                    <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path>
                                                    <rect x="6" y="14" width="12" height="8"></rect>
                                                </svg>
                                            </button>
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

    <!-- Drawer: Scan Batch QR & Issue RM (FIFO Guided) -->
    <div class="cust-drawer-overlay" id="issueDrawerOverlay">
        <div class="cust-drawer" style="max-width: 840px; width: 96%;">
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group">
                    <span class="cust-drawer-title" id="issueDrawerTitle">Scan &amp; Issue RM (FIFO)</span>
                </div>
                <button type="button" class="cust-drawer-close" id="closeIssueDrawerBtn">&times;</button>
            </div>

            <div class="cust-drawer-body cust-view-simple-body">
                <input type="hidden" id="issueReqId" value="">
                <div class="cust-form-block" id="reqScanLookupBlock" style="display:none;">
                    <div class="cust-form-block-header">Step 1: Scan Requisition Barcode (from Request Letter)</div>
                    <div style="display:flex;gap:8px;align-items:center;">
                        <input type="text" class="cust-form-input" id="reqNoScanInput" placeholder="Scan Requisition Barcode (e.g. REQ-001) and press Enter..." autocomplete="off" style="font-family:monospace;font-weight:600;flex:1;">
                        <button type="button" class="cust-btn cust-btn-primary" id="lookupReqScanBtn" style="height:32px;padding:0 14px;">Load Request</button>
                    </div>
                    <div id="reqScanBanner" style="display:none;margin-top:8px;padding:8px 10px;border-radius:4px;font-size:11px;border:1px solid #fecaca;background:#fef2f2;color:#b91c1c;"></div>
                </div>

                <div class="cust-view-block" id="issueReqSummaryBlock">
                    <div class="cust-view-block-header">Requisition Summary</div>
                    <div id="issueReqSummary" style="font-size: 11.5px; color: #0f172a;"></div>
                </div>

                <div class="cust-form-block" id="issueScanBlock">
                    <div class="cust-form-block-header">Scan Batch QR / Barcode to Issue</div>
                    <div style="display:flex;gap:8px;align-items:center;">
                        <input type="text" class="cust-form-input" id="issueBatchScan" placeholder="Scan Batch Barcode (e.g. 112026001) and press Enter..." autocomplete="off" style="font-family:monospace;font-weight:600;flex:1;">
                        <button type="button" class="cust-btn cust-btn-primary" id="lookupIssueBatchBtn" style="height:32px;padding:0 14px;">Lookup</button>
                    </div>
                    <div id="issueScanBanner" style="display:none;margin-top:8px;padding:8px 10px;border-radius:4px;font-size:11px;border:1px solid;"></div>

                    <div id="issueConfirmBox" style="display:none;margin-top:10px;padding:10px;background:#f8fafc;border:1px solid #cbd5e1;border-radius:4px;">
                        <input type="hidden" id="issueBatchId" value="">
                        <div style="display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap;">
                            <div style="flex:1;min-width:180px;">
                                <label class="cust-form-label" for="issueQtyInput">Issue Qty <span class="req">*</span></label>
                                <input type="number" step="0.0001" min="0.0001" class="cust-form-input" id="issueQtyInput">
                            </div>
                            <button type="button" class="cust-btn cust-btn-primary" id="confirmIssueBatchBtn" style="height:32px;">Confirm &amp; Issue Stock</button>
                        </div>
                    </div>
                </div>

                <div class="cust-view-block" id="issueItemsBlock">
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
            </div>

            <div class="cust-drawer-footer">
                <button type="button" class="cust-btn cust-btn-secondary" id="printReqFromDrawerBtn" data-letter-type="issue">
                    <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <polyline points="6 9 6 2 18 2 18 9"></polyline>
                        <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path>
                        <rect x="6" y="14" width="12" height="8"></rect>
                    </svg>
                    <span>Print Issue Letter</span>
                </button>
                <button type="button" class="cust-btn cust-btn-secondary" id="closeIssueFooterBtn">Close</button>
            </div>
        </div>
    </div>

<?php include_once 'viros_includes/viros_footer.php'; ?>
