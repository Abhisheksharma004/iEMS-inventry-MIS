<?php
$page_title = "PDI Inspection";
$extra_css  = ['viros_css/viros_customers.css'];
$extra_js   = ['viros_js/viros_pdi.js'];

require_once 'viros_config/viros_db.php';

// Ensure ve_pdi_inspections table exists
sqlsrv_query($conn, "
IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 've_pdi_inspections')
BEGIN
    CREATE TABLE [dbo].[ve_pdi_inspections] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [pdi_no] VARCHAR(40) NOT NULL,
        [pdi_date] DATE NOT NULL,
        [req_id] INT NOT NULL,
        [req_no] VARCHAR(40) NOT NULL,
        [po_id] INT NULL,
        [po_number] VARCHAR(50) NULL,
        [part_number] VARCHAR(100) NOT NULL,
        [customer_code] VARCHAR(50) NOT NULL,
        [available_qty] DECIMAL(12,4) NOT NULL DEFAULT 0,
        [passed_qty] DECIMAL(12,4) NOT NULL DEFAULT 0,
        [rejected_qty] DECIMAL(12,4) NOT NULL DEFAULT 0,
        [visual_check] VARCHAR(30) DEFAULT 'OK',
        [functional_check] VARCHAR(30) DEFAULT 'OK',
        [solder_joint_check] VARCHAR(30) DEFAULT 'OK',
        [inspector_name] VARCHAR(100) NULL,
        [rej_reason] VARCHAR(255) NULL,
        [remarks] NVARCHAR(500) NULL,
        [created_by] VARCHAR(100) NULL,
        [created_at] DATETIME DEFAULT GETDATE()
    )
END
");

// 1. KPI Summary
$statSql = "
    SELECT 
        COUNT(*) AS total_pdis,
        ISNULL(SUM(passed_qty), 0) AS total_passed,
        ISNULL(SUM(rejected_qty), 0) AS total_rejected
    FROM [dbo].[ve_pdi_inspections]
";
$statStmt = sqlsrv_query($conn, $statSql);
$stats = ($statStmt && $r = sqlsrv_fetch_array($statStmt, SQLSRV_FETCH_ASSOC)) ? $r : [
    'total_pdis' => 0, 'total_passed' => 0, 'total_rejected' => 0
];
$totalPdis     = (int)($stats['total_pdis'] ?? 0);
$totalPassed   = (float)($stats['total_passed'] ?? 0);
$totalRejected = (float)($stats['total_rejected'] ?? 0);
$passRate      = ($totalPassed + $totalRejected) > 0 ? round(($totalPassed / ($totalPassed + $totalRejected)) * 100, 1) : 100.0;

// 2. Fetch Completed PDI Records
$pdiSql = "
    SELECT q.*, CONVERT(VARCHAR(10), q.pdi_date, 120) AS pdi_date_str, c.customer_name
    FROM [dbo].[ve_pdi_inspections] q
    LEFT JOIN [dbo].[ve_customers] c ON q.customer_code = c.customer_code
    ORDER BY q.id DESC
";
$pdiStmt = sqlsrv_query($conn, $pdiSql);
$pdiList = [];
while ($pdiStmt && $row = sqlsrv_fetch_array($pdiStmt, SQLSRV_FETCH_ASSOC)) {
    $pdiList[] = $row;
}

// 3. Fetch Active Customers
$custSql = "SELECT customer_code, customer_name FROM [dbo].[ve_customers] WHERE account_status = 'active' ORDER BY customer_name ASC";
$custStmt = sqlsrv_query($conn, $custSql);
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
                    <span class="cust-breadcrumb-link">Quality</span>
                    <span class="cust-breadcrumb-separator">/</span>
                    <span class="cust-breadcrumb-current">PDI Inspection (QC)</span>
                    <span class="cust-badge-count"><?= number_format($totalPdis) ?> Inspections</span>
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

                    <button type="button" class="cust-btn cust-btn-secondary" id="exportBtn" title="Export PDI Records to CSV">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                            <polyline points="7 10 12 15 17 10"></polyline>
                            <line x1="12" y1="15" x2="12" y2="3"></line>
                        </svg>
                        <span>Export CSV</span>
                    </button>

                    <button type="button" class="cust-btn cust-btn-primary" id="newPdiBtn">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                            <path d="M3 7V5a2 2 0 0 1 2-2h2"></path>
                            <path d="M17 3h2a2 2 0 0 1 2 2v2"></path>
                            <path d="M21 17v2a2 2 0 0 1-2 2h-2"></path>
                            <path d="M7 21H5a2 2 0 0 1-2-2v-2"></path>
                            <line x1="7" y1="12" x2="17" y2="12"></line>
                        </svg>
                        <span>Scan Job Card for PDI</span>
                    </button>
                </div>
            </div>

            <!-- 2. KPI Summary Ribbon -->
            <div class="cust-stats-grid" style="grid-template-columns: repeat(4, 1fr);">
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">PDI Inspections</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($totalPdis) ?></span>
                            <span class="cust-stat-badge badge-neutral">Certificates</span>
                        </div>
                    </div>
                </div>
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">PDI Passed PCBs</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value" style="color:#16a34a;"><?= rtrim(rtrim(number_format($totalPassed, 2, '.', ','), '0'), '.') ?></span>
                            <span class="cust-stat-badge badge-up">Ready to Pack</span>
                        </div>
                    </div>
                </div>
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">PDI Rejected</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value" style="color:<?= $totalRejected > 0 ? '#dc2626' : '#0f172a' ?>;"><?= rtrim(rtrim(number_format($totalRejected, 2, '.', ','), '0'), '.') ?></span>
                            <span class="cust-stat-badge badge-neutral">Hold / Fail</span>
                        </div>
                    </div>
                </div>
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">PDI Pass Rate</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= $passRate ?>%</span>
                            <span class="cust-stat-badge badge-up">Quality</span>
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
                        <input type="text" class="cust-search-input" id="pdiSearchInput" placeholder="Search PDI no, Job Card, PO, part, customer...">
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

            <!-- 4. PDI Inspections Table -->
            <div class="cust-table-card">
                <div class="cust-table-wrap">
                    <table class="cust-table" id="pdiTable">
                        <thead>
                            <tr>
                                <th>PDI No &amp; Date</th>
                                <th>Job Card &amp; PO</th>
                                <th>Part &amp; Customer</th>
                                <th>PDI Passed</th>
                                <th>PDI Rejected</th>
                                <th>Inspector</th>
                                <th class="col-actions">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="pdiTableBody">
                            <?php if (empty($pdiList)): ?>
                                <tr class="empty-state-row">
                                    <td colspan="7" style="text-align:center;padding:36px;color:#64748b;">
                                        No PDI inspections recorded yet. Click <strong>"Scan Job Card for PDI"</strong> above after MES production completes.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($pdiList as $p):
                                    $pdiJson = htmlspecialchars(json_encode([
                                        'pdi_no'       => $p['pdi_no'],
                                        'pdi_date_str' => $p['pdi_date_str'],
                                        'req_no'       => $p['req_no'],
                                        'po_number'    => $p['po_number'] ?: 'Direct BOM',
                                        'part_number'  => $p['part_number'],
                                        'customer'     => $p['customer_name'] ?? $p['customer_code'],
                                        'passed_qty'   => (float)$p['passed_qty'],
                                        'rejected_qty' => (float)$p['rejected_qty'],
                                        'inspector'    => $p['inspector_name'] ?: ($p['created_by'] ?: '-')
                                    ]), ENT_QUOTES, 'UTF-8');
                                ?>
                                <tr data-customer="<?= strtolower(htmlspecialchars($p['customer_code'])) ?>" data-pdi='<?= $pdiJson ?>'>
                                    <td>
                                        <span class="cust-badge" style="background:#f8fafc;border:1px solid #cbd5e1;font-family:monospace;font-size:10.5px;padding:1px 6px;font-weight:700;"><?= htmlspecialchars($p['pdi_no']) ?></span>
                                        <div style="font-size:10px;color:#64748b;margin-top:2px;"><?= htmlspecialchars($p['pdi_date_str']) ?></div>
                                    </td>
                                    <td>
                                        <div style="font-family:monospace;font-weight:600;"><?= htmlspecialchars($p['req_no']) ?></div>
                                        <div style="font-size:10px;color:#64748b;font-family:monospace;"><?= htmlspecialchars($p['po_number'] ?: 'Direct BOM') ?></div>
                                    </td>
                                    <td>
                                        <div style="font-family:monospace;font-weight:600;"><?= htmlspecialchars($p['part_number']) ?></div>
                                        <div style="font-size:10px;color:#64748b;"><?= htmlspecialchars($p['customer_name'] ?? $p['customer_code']) ?></div>
                                    </td>
                                    <td style="color:#16a34a;font-weight:700;"><?= rtrim(rtrim(number_format((float)$p['passed_qty'], 4, '.', ''), '0'), '.') ?> PCBs</td>
                                    <td style="color:<?= (float)$p['rejected_qty'] > 0 ? '#dc2626' : '#64748b' ?>;font-weight:700;"><?= rtrim(rtrim(number_format((float)$p['rejected_qty'], 4, '.', ''), '0'), '.') ?></td>
                                    <td><?= htmlspecialchars($p['inspector_name'] ?: $p['created_by'] ?: '-') ?></td>
                                    <td style="text-align:right;">
                                        <div class="cust-actions-cell" style="justify-content:flex-end;">
                                            <button type="button" class="cust-row-btn btn-view-pdi" data-id="<?= (int)$p['id'] ?>" title="View PDI Report">
                                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                                    <circle cx="12" cy="12" r="3"></circle>
                                                </svg>
                                            </button>
                                            <button type="button" class="cust-row-btn btn-print-pdi" data-id="<?= (int)$p['id'] ?>" title="Print PDI Certificate">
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
                        Showing <strong><?= count($pdiList) ?></strong> of <strong><?= count($pdiList) ?></strong> Inspections
                    </span>
                </div>
            </div>

        </div>
    </main>

    <!-- Drawer 1: Scan Job Card & Submit PDI -->
    <div class="cust-drawer-overlay" id="pdiDrawerOverlay">
        <div class="cust-drawer" style="max-width: 720px; width: 95%;">
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group">
                    <span class="cust-drawer-title">Pre-Dispatch Inspection (PDI)</span>
                </div>
                <button type="button" class="cust-drawer-close" id="closePdiDrawerBtn">&times;</button>
            </div>

            <form id="pdiForm" class="cust-drawer-body cust-form-simple-body" style="padding-bottom:30px;">
                <div class="cust-form-block">
                    <div class="cust-form-block-header">Step 1: Scan Job Card Barcode</div>
                    <div style="display:flex;gap:8px;align-items:center;">
                        <input type="text" class="cust-form-input" id="pdiJobScanInput" placeholder="Scan Job Card / Req No (e.g. REQ-001) and press Enter..." autocomplete="off" style="font-family:monospace;font-weight:600;flex:1;">
                        <button type="button" class="cust-btn cust-btn-primary" id="lookupPdiJobBtn" style="height:32px;padding:0 14px;">Lookup</button>
                    </div>
                    <div id="pdiScanBanner" style="display:none;margin-top:8px;padding:8px 10px;border-radius:4px;font-size:11px;border:1px solid;"></div>
                </div>

                <div id="pdiFormArea" style="display:none;">
                    <input type="hidden" id="pdiReqId" name="req_id" value="">

                    <div class="cust-form-block">
                        <div class="cust-form-block-header">Step 2: PDI Quantities &amp; Quality Checks</div>
                        <div class="cust-form-row" style="margin-bottom:10px;">
                            <div class="cust-form-group">
                                <label class="cust-form-label" for="pdiNo">PDI No</label>
                                <input type="text" class="cust-form-input" id="pdiNo" name="pdiNo" placeholder="Auto-generated" readonly style="background: #f8fafc; font-family: monospace; font-weight: 700;">
                            </div>
                            <div class="cust-form-group">
                                <label class="cust-form-label" for="pdiDate">PDI Date <span class="req">*</span></label>
                                <input type="date" class="cust-form-input" id="pdiDate" name="pdiDate" value="<?= date('Y-m-d') ?>" required>
                            </div>
                        </div>

                        <div class="cust-form-row" style="margin-bottom:10px;">
                            <div class="cust-form-group">
                                <label class="cust-form-label" for="pdiPassedQty">PDI Passed Qty <span class="req">*</span></label>
                                <input type="number" step="1" min="0" class="cust-form-input" id="pdiPassedQty" name="passed_qty" required>
                            </div>
                            <div class="cust-form-group">
                                <label class="cust-form-label" for="pdiRejectedQty">PDI Rejected Qty</label>
                                <input type="number" step="1" min="0" class="cust-form-input" id="pdiRejectedQty" name="rejected_qty" value="0">
                            </div>
                        </div>

                        <div class="cust-form-row" style="margin-bottom:10px;grid-template-columns:repeat(3,1fr);">
                            <div class="cust-form-group">
                                <label class="cust-form-label" for="pdiVisual">Visual Check</label>
                                <select class="cust-form-select" id="pdiVisual" name="visual_check">
                                    <option value="OK">OK</option>
                                    <option value="NG">NG</option>
                                </select>
                            </div>
                            <div class="cust-form-group">
                                <label class="cust-form-label" for="pdiFunctional">Functional Check</label>
                                <select class="cust-form-select" id="pdiFunctional" name="functional_check">
                                    <option value="OK">OK</option>
                                    <option value="NG">NG</option>
                                    <option value="N/A">N/A</option>
                                </select>
                            </div>
                            <div class="cust-form-group">
                                <label class="cust-form-label" for="pdiSolder">Solder Joint Check</label>
                                <select class="cust-form-select" id="pdiSolder" name="solder_joint_check">
                                    <option value="OK">OK</option>
                                    <option value="NG">NG</option>
                                </select>
                            </div>
                        </div>

                        <div class="cust-form-row" style="margin-bottom:10px;">
                            <div class="cust-form-group">
                                <label class="cust-form-label" for="pdiInspector">QC Inspector Name</label>
                                <input type="text" class="cust-form-input" id="pdiInspector" name="inspector_name" placeholder="Inspector name...">
                            </div>
                            <div class="cust-form-group">
                                <label class="cust-form-label" for="pdiRejReason">Rejection Reason (if Rej &gt; 0)</label>
                                <input type="text" class="cust-form-input" id="pdiRejReason" name="rej_reason" placeholder="Optional...">
                            </div>
                        </div>

                        <div class="cust-form-row">
                            <div class="cust-form-group full-width">
                                <label class="cust-form-label" for="pdiRemarks">Remarks</label>
                                <textarea class="cust-form-textarea" id="pdiRemarks" name="remarks" rows="2" placeholder="Optional PDI notes..."></textarea>
                            </div>
                        </div>
                    </div>
                </div>
            </form>

            <div class="cust-drawer-footer">
                <button type="button" class="cust-btn cust-btn-secondary" id="cancelPdiDrawerBtn">Cancel</button>
                <button type="submit" form="pdiForm" class="cust-btn cust-btn-primary" id="savePdiBtn" style="display:none;">Submit PDI Inspection</button>
            </div>
        </div>
    </div>

    <!-- Drawer 2: View PDI Report -->
    <div class="cust-drawer-overlay" id="viewPdiDrawerOverlay">
        <div class="cust-drawer" style="max-width: 640px; width: 95%;">
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group">
                    <span class="cust-drawer-title" id="viewPdiTitle">PDI Inspection Details</span>
                </div>
                <button type="button" class="cust-drawer-close" id="closeViewPdiBtn">&times;</button>
            </div>
            <div class="cust-drawer-body cust-view-simple-body" id="viewPdiBody"></div>
            <div class="cust-drawer-footer">
                <button type="button" class="cust-btn cust-btn-secondary" id="printFromViewPdiBtn">Print PDI Certificate</button>
                <button type="button" class="cust-btn cust-btn-secondary" id="closeViewPdiFooterBtn">Close</button>
            </div>
        </div>
    </div>

<?php include_once 'viros_includes/viros_footer.php'; ?>
