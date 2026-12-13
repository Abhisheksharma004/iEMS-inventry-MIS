<?php
$page_title = "BOM ECN";
$extra_css  = ['viros_css/viros_customers.css'];
$extra_js   = ['viros_js/viros_bom_ecn.js'];

require_once 'viros_config/viros_db.php';

// 1. KPI Summary for ECN Revisions
$statSql = "
    SELECT 
        SUM(CASE WHEN ecn_version <> 'R01' THEN 1 ELSE 0 END) AS total_ecns,
        SUM(CASE WHEN ecn_version <> 'R01' AND qc_status = 'pending' THEN 1 ELSE 0 END) AS pending_ecns,
        SUM(CASE WHEN ecn_version <> 'R01' AND qc_status = 'approved' THEN 1 ELSE 0 END) AS approved_ecns
    FROM [dbo].[ve_boms]
";
$statStmt = sqlsrv_query($conn, $statSql);
$stats = ($statStmt && $r = sqlsrv_fetch_array($statStmt, SQLSRV_FETCH_ASSOC)) ? $r : [
    'total_ecns' => 0, 'pending_ecns' => 0, 'approved_ecns' => 0
];

$totalEcns    = (int)($stats['total_ecns'] ?? 0);
$pendingEcns  = (int)($stats['pending_ecns'] ?? 0);
$approvedEcns = (int)($stats['approved_ecns'] ?? 0);

// Count Open POs still on older/superseded BOMs
$oldPoSql = "
    SELECT COUNT(DISTINCT po.id) AS old_po_cnt
    FROM [dbo].[ve_customer_po_items] pi
    INNER JOIN [dbo].[ve_customer_pos] po ON pi.po_id = po.id
    INNER JOIN [dbo].[ve_boms] ob ON pi.bom_id = ob.id
    WHERE po.po_status IN ('open', 'in_progress') AND ob.status = 'inactive'
      AND EXISTS (
          SELECT 1 FROM [dbo].[ve_boms] nb
          WHERE nb.part_id = ob.part_id AND nb.customer_code = ob.customer_code
            AND nb.status = 'active' AND nb.qc_status = 'approved' AND nb.id <> ob.id
      )
";
$oldPoStmt = sqlsrv_query($conn, $oldPoSql);
$oldPoCount = ($oldPoStmt && $opr = sqlsrv_fetch_array($oldPoStmt, SQLSRV_FETCH_ASSOC)) ? (int)$opr['old_po_cnt'] : 0;

// 2. Fetch ECN Revisions List (all ECN revisions + any superseded BOMs for context)
$ecnSql = "
    SELECT 
        b.id, b.bom_code, b.part_id, b.part_number, b.customer_code,
        b.ecn_version, b.ecn_reason, b.qc_status, b.approved_by,
        CONVERT(VARCHAR(10), b.approved_at, 120) AS approved_date,
        b.is_locked, b.status, b.remarks,
        CONVERT(VARCHAR(10), b.created_at, 120) AS created_date,
        p.part_name,
        c.customer_name,
        (SELECT COUNT(*) FROM [dbo].[ve_bom_items] bi WHERE bi.bom_id = b.id) AS item_count,
        (
            SELECT COUNT(DISTINCT po.id)
            FROM [dbo].[ve_customer_po_items] pi
            INNER JOIN [dbo].[ve_customer_pos] po ON pi.po_id = po.id
            INNER JOIN [dbo].[ve_boms] ob ON pi.bom_id = ob.id
            WHERE po.po_status IN ('open', 'in_progress')
              AND ob.part_id = b.part_id AND ob.customer_code = b.customer_code AND ob.id <> b.id
        ) AS upgradeable_po_count
    FROM [dbo].[ve_boms] b
    LEFT JOIN [dbo].[ve_parts] p ON b.part_id = p.id
    LEFT JOIN [dbo].[ve_customers] c ON b.customer_code = c.customer_code
    WHERE b.ecn_version <> 'R01' OR (b.qc_status = 'approved' AND b.status = 'active')
    ORDER BY b.id DESC
";
$ecnStmt = sqlsrv_query($conn, $ecnSql);
$ecnList = [];
if ($ecnStmt) {
    while ($row = sqlsrv_fetch_array($ecnStmt, SQLSRV_FETCH_ASSOC)) {
        $ecnList[] = $row;
    }
}

// 3. Fetch Active Approved BOMs (Eligible Source BOMs for New ECN Revision)
$srcSql = "
    SELECT b.id, b.bom_code, b.part_number, b.ecn_version, b.customer_code, c.customer_name, p.part_name
    FROM [dbo].[ve_boms] b
    LEFT JOIN [dbo].[ve_customers] c ON b.customer_code = c.customer_code
    LEFT JOIN [dbo].[ve_parts] p ON b.part_id = p.id
    WHERE b.qc_status = 'approved' AND b.status = 'active'
    ORDER BY b.id DESC
";
$srcStmt = sqlsrv_query($conn, $srcSql);
$approvedBoms = [];
if ($srcStmt) {
    while ($sr = sqlsrv_fetch_array($srcStmt, SQLSRV_FETCH_ASSOC)) {
        $approvedBoms[] = $sr;
    }
}

// 4. Fetch Active Customers
$custSql = "SELECT customer_code, customer_name FROM [dbo].[ve_customers] WHERE account_status = 'active' ORDER BY customer_name ASC";
$custStmt = sqlsrv_query($conn, $custSql);
$customersList = [];
if ($custStmt) {
    while ($cr = sqlsrv_fetch_array($custStmt, SQLSRV_FETCH_ASSOC)) {
        $customersList[] = $cr;
    }
}

// 5. Fetch Item Library (Consumables & Components for ECN Item Editing)
$itemLibSql = "SELECT consumable_code AS item_code, consumable_name AS item_name, category AS item_category, uom FROM [dbo].[ve_consumables] WHERE status = 'active' ORDER BY consumable_name ASC";
$itemLibStmt = sqlsrv_query($conn, $itemLibSql);
$itemLibrary = [];
if ($itemLibStmt) {
    while ($il = sqlsrv_fetch_array($itemLibStmt, SQLSRV_FETCH_ASSOC)) {
        $itemLibrary[] = $il;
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
                    <span class="cust-breadcrumb-link">BOM &amp; Orders</span>
                    <span class="cust-breadcrumb-separator">/</span>
                    <span class="cust-breadcrumb-current">BOM ECN Management</span>
                    <span class="cust-badge-count"><?= number_format($totalEcns) ?> Revisions</span>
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

                    <button type="button" class="cust-btn cust-btn-primary" id="newEcnBtn">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                            <line x1="12" y1="5" x2="12" y2="19"></line>
                            <line x1="5" y1="12" x2="19" y2="12"></line>
                        </svg>
                        <span>New ECN Revision</span>
                    </button>
                </div>
            </div>

            <!-- 2. KPI Summary Ribbon -->
            <div class="cust-stats-grid" style="grid-template-columns: repeat(4, 1fr);">
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Total ECN Revisions</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($totalEcns) ?></span>
                            <span class="cust-stat-badge badge-neutral">R02+</span>
                        </div>
                    </div>
                </div>
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Pending QC Review</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($pendingEcns) ?></span>
                            <span class="cust-stat-badge badge-neutral">In Engineering</span>
                        </div>
                    </div>
                </div>
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Approved ECNs</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($approvedEcns) ?></span>
                            <span class="cust-stat-badge badge-up">Released</span>
                        </div>
                    </div>
                </div>
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Open POs on Old BOM</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value" style="<?= $oldPoCount > 0 ? 'color:#d97706;' : '' ?>"><?= number_format($oldPoCount) ?></span>
                            <span class="cust-stat-badge badge-neutral"><?= $oldPoCount > 0 ? 'Needs Upgrade' : 'Up to Date' ?></span>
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
                        <input type="text" class="cust-search-input" id="ecnSearchInput" placeholder="Search BOM code, part, customer, ECN reason...">
                    </div>

                    <select class="cust-filter-select" id="customerFilter">
                        <option value="">All Customers</option>
                        <?php foreach ($customersList as $c): ?>
                            <option value="<?= strtolower(htmlspecialchars($c['customer_code'])) ?>"><?= htmlspecialchars($c['customer_name']) ?></option>
                        <?php endforeach; ?>
                    </select>

                    <select class="cust-filter-select" id="qcFilter">
                        <option value="">All QC Status</option>
                        <option value="pending">Pending QC</option>
                        <option value="approved">Approved</option>
                        <option value="rejected">Rejected</option>
                    </select>
                </div>
                <div class="cust-filter-right">
                    <button type="button" class="cust-btn cust-btn-secondary" id="resetFiltersBtn">Reset</button>
                </div>
            </div>

            <!-- 4. ECN Revisions Table -->
            <div class="cust-table-card">
                <div class="cust-table-wrap">
                    <table class="cust-table" id="ecnTable">
                        <thead>
                            <tr>
                                <th>BOM &amp; ECN Ver</th>
                                <th>Part Number &amp; Customer</th>
                                <th>ECN Change Reason</th>
                                <th>Line Items</th>
                                <th>QC Status</th>
                                <th>Open POs Impact</th>
                                <th class="col-actions">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="ecnTableBody">
                            <?php if (empty($ecnList)): ?>
                                <tr class="empty-state-row">
                                    <td colspan="7" style="text-align:center;padding:36px;color:#64748b;">
                                        No ECN Revisions created yet. Click <strong>"+ New ECN Revision"</strong> to revise an Approved BOM.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($ecnList as $b):
                                    $qc = strtolower($b['qc_status'] ?? 'pending');
                                    $isLocked = (int)($b['is_locked'] ?? 0) === 1;
                                    $rowJson = htmlspecialchars(json_encode($b), ENT_QUOTES, 'UTF-8');
                                    $qcBadgeCls = $qc === 'approved' ? 'badge-active' : ($qc === 'rejected' ? 'badge-inactive' : 'badge-on-hold');
                                    $qcLabel = $qc === 'approved' ? 'Approved' : ($qc === 'rejected' ? 'Rejected' : 'Pending QC');
                                ?>
                                <tr data-customer="<?= strtolower(htmlspecialchars($b['customer_code'])) ?>" data-qc="<?= htmlspecialchars($qc) ?>" data-bom='<?= $rowJson ?>'>
                                    <td>
                                        <div style="font-family:monospace;font-weight:700;color:#0f172a;"><?= htmlspecialchars($b['bom_code']) ?></div>
                                        <span class="cust-badge" style="background:#f8fafc;border:1px solid #cbd5e1;font-family:monospace;font-size:10px;padding:1px 6px;margin-top:2px;"><?= htmlspecialchars($b['ecn_version']) ?></span>
                                    </td>
                                    <td>
                                        <div style="font-family:monospace;font-weight:600;"><?= htmlspecialchars($b['part_number']) ?></div>
                                        <div style="font-size:10px;color:#64748b;"><?= htmlspecialchars($b['customer_name'] ?? $b['customer_code']) ?></div>
                                    </td>
                                    <td style="max-width:240px;">
                                        <div style="font-size:11px;color:#0f172a;"><?= htmlspecialchars($b['ecn_reason'] ?: '-') ?></div>
                                        <div style="font-size:10px;color:#94a3b8;"><?= htmlspecialchars($b['created_date']) ?></div>
                                    </td>
                                    <td><strong><?= (int)$b['item_count'] ?></strong> items</td>
                                    <td>
                                        <span class="cust-badge <?= $qcBadgeCls ?>"><span class="cust-badge-dot"></span> <?= $qcLabel ?></span>
                                    </td>
                                    <td>
                                        <?php if ($qc === 'approved' && ($b['status'] ?? '') === 'active' && (int)$b['upgradeable_po_count'] > 0): ?>
                                            <button type="button" class="cust-badge btn-upgrade-pos" style="background:#fffbeb;border:1px solid #fde68a;color:#b45309;font-size:10px;padding:2px 7px;cursor:pointer;">
                                                &#9888; Upgrade <?= (int)$b['upgradeable_po_count'] ?> Open PO(s)
                                            </button>
                                        <?php elseif ($qc === 'approved'): ?>
                                            <span style="font-size:10.5px;color:#16a34a;font-weight:600;">All POs Current</span>
                                        <?php else: ?>
                                            <span style="font-size:10.5px;color:#64748b;">Awaiting QC</span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="text-align:right;">
                                        <div class="cust-actions-cell" style="justify-content:flex-end;">
                                            <?php if ($qc === 'approved' && ($b['status'] ?? '') === 'active'): ?>
                                            <button type="button" class="cust-btn cust-btn-primary btn-create-ecn-from-row" style="height:24px;font-size:10px;padding:0 8px;" title="Create New ECN Revision from this BOM">
                                                + ECN
                                            </button>
                                            <?php endif; ?>
                                            <button type="button" class="cust-row-btn btn-view" title="View ECN Diff & History">
                                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                                    <circle cx="12" cy="12" r="3"></circle>
                                                </svg>
                                            </button>
                                            <?php if (!$isLocked): ?>
                                            <button type="button" class="cust-row-btn btn-edit-ecn" title="Edit ECN Components / Qty">
                                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path>
                                                    <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path>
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
                        Showing <strong><?= count($ecnList) ?></strong> of <strong><?= count($ecnList) ?></strong> ECN Revisions
                    </span>
                </div>
            </div>

        </div>
    </main>

    <!-- Drawer 1: Create New ECN Revision -->
    <div class="cust-drawer-overlay" id="createEcnDrawerOverlay">
        <div class="cust-drawer" style="max-width: 540px; width: 95%;">
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group">
                    <span class="cust-drawer-title">Create New ECN Revision</span>
                </div>
                <button type="button" class="cust-drawer-close" id="closeCreateEcnBtn">&times;</button>
            </div>

            <form id="createEcnForm" class="cust-drawer-body cust-form-simple-body">
                <div class="cust-form-block">
                    <div class="cust-form-block-header">Select Approved BOM to Revise</div>
                    <div class="cust-form-group full-width" style="margin-bottom: 12px;">
                        <label class="cust-form-label" for="sourceBomId">Source Approved BOM <span class="req">*</span></label>
                        <select class="cust-form-select" id="sourceBomId" name="id" required>
                            <option value="">-- Select Approved BOM --</option>
                            <?php foreach ($approvedBoms as $sb): ?>
                                <option value="<?= (int)$sb['id'] ?>">
                                    <?= htmlspecialchars($sb['bom_code']) ?> (<?= htmlspecialchars($sb['ecn_version']) ?>) — <?= htmlspecialchars($sb['part_number']) ?> [<?= htmlspecialchars($sb['customer_name'] ?? $sb['customer_code']) ?>]
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="cust-form-group full-width">
                        <label class="cust-form-label" for="ecnReasonInput">ECN Change Reason / Reference <span class="req">*</span></label>
                        <textarea class="cust-form-textarea" id="ecnReasonInput" name="reason" rows="3" placeholder="e.g. Customer ECN #42: Updated R12 value and added C15..." required></textarea>
                    </div>
                    <div style="margin-top: 10px; font-size: 11px; color: #64748b; background: #f8fafc; padding: 8px 10px; border-radius: 4px; border: 1px solid #e2e8f0;">
                        New revision (e.g. <strong>R02</strong>) will copy all components from the source BOM, unlock for editing, and require <strong>BOM QC Approval</strong> before Production use.
                    </div>
                </div>
            </form>

            <div class="cust-drawer-footer">
                <button type="button" class="cust-btn cust-btn-secondary" id="cancelCreateEcnBtn">Cancel</button>
                <button type="submit" form="createEcnForm" class="cust-btn cust-btn-primary" id="submitCreateEcnBtn">Create ECN Revision</button>
            </div>
        </div>
    </div>

    <!-- Drawer 2: View ECN Diff & Audit History -->
    <div class="cust-drawer-overlay" id="viewEcnDrawerOverlay">
        <div class="cust-drawer" style="max-width: 920px; width: 95%;">
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group">
                    <span class="cust-drawer-title">ECN Revision Details &amp; Diff</span>
                </div>
                <button type="button" class="cust-drawer-close" id="closeViewEcnBtn">&times;</button>
            </div>

            <div class="cust-drawer-body cust-view-simple-body">
                <div class="cust-view-block">
                    <div class="cust-view-block-header">BOM &amp; ECN Information</div>
                    <div class="cust-view-grid">
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">BOM Code</span>
                            <span class="cust-view-txt" id="prevBomCode" style="font-family:monospace;font-weight:700;">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">ECN Revision</span>
                            <span class="cust-view-txt" id="prevEcnVer" style="font-family:monospace;font-weight:600;">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Part Number</span>
                            <span class="cust-view-txt" id="prevPartTitle" style="font-weight:600;">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Customer</span>
                            <span class="cust-view-txt" id="prevCustomer">-</span>
                        </div>
                        <div class="cust-view-cell full-span">
                            <span class="cust-view-lbl">ECN Change Reason</span>
                            <span class="cust-view-txt" id="prevEcnReason">-</span>
                        </div>
                    </div>
                </div>

                <div class="cust-view-block" id="prevEcnDiffBox" style="display: none;"></div>

                <div class="cust-view-block">
                    <div class="cust-view-block-header">BOM Line Items (<span id="prevItemsCount">0</span>)</div>
                    <div class="cust-table-wrap" style="max-height: 220px; overflow-y: auto;">
                        <table class="cust-table" style="font-size: 10.5px;">
                            <thead>
                                <tr style="background: #f8fafc;">
                                    <th>#</th>
                                    <th>Item Code &amp; Name</th>
                                    <th>MPN / Spec</th>
                                    <th>CPN</th>
                                    <th>Designators</th>
                                    <th>Qty/PCB</th>
                                    <th>Side</th>
                                </tr>
                            </thead>
                            <tbody id="prevItemsTableBody"></tbody>
                        </table>
                    </div>
                </div>

                <div class="cust-view-block">
                    <div class="cust-view-block-header">ECN Audit &amp; Revision History</div>
                    <div id="prevEcnLogs" style="font-size: 11px; color: #475569; max-height: 140px; overflow-y: auto;"></div>
                </div>
            </div>

            <div class="cust-drawer-footer">
                <button type="button" class="cust-btn cust-btn-secondary" id="closeViewEcnFooterBtn">Close</button>
                <button type="button" class="cust-btn cust-btn-primary" id="editFromViewEcnBtn" style="display: none;">Edit ECN Items</button>
            </div>
        </div>
    </div>

    <!-- Drawer 3: Edit ECN Items (Unlocked Revision) -->
    <div class="cust-drawer-overlay" id="editEcnDrawerOverlay">
        <div class="cust-drawer" style="max-width: 900px; width: 96%;">
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group">
                    <span class="cust-drawer-title" id="editEcnTitle">Edit ECN Revision</span>
                </div>
                <button type="button" class="cust-drawer-close" id="closeEditEcnBtn">&times;</button>
            </div>

            <form id="editEcnForm" class="cust-drawer-body cust-form-simple-body" style="padding-bottom: 30px;">
                <input type="hidden" id="editBomId" name="bomId" value="">
                <input type="hidden" id="editBomCode" name="bomCode" value="">
                <input type="hidden" id="editPartId" name="bomPartId" value="">
                <input type="hidden" id="editCustomerCode" name="bomCustomerCode" value="">
                <input type="hidden" id="editEcnVersion" name="bomEcnVersion" value="">
                <input type="hidden" id="editStatus" name="bomStatus" value="active">
                <input type="hidden" id="editRemarks" name="bomRemarks" value="">

                <div class="cust-form-block">
                    <div class="cust-form-block-header">ECN Change Reason</div>
                    <input type="text" class="cust-form-input" id="editEcnReason" name="bomEcnReason" required>
                </div>

                <div class="cust-form-block">
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">
                        <div class="cust-form-block-header" style="margin-bottom:0;">Components &amp; Consumables</div>
                        <button type="button" class="cust-btn cust-btn-secondary" id="addEcnItemRowBtn" style="font-size:10.5px;padding:2px 8px;height:24px;">+ Add Component</button>
                    </div>
                    <div class="cust-table-wrap" style="border: 1px solid #e2e8f0; border-radius: 4px;">
                        <table class="cust-table" style="font-size: 10.5px;">
                            <thead>
                                <tr style="background:#f8fafc;">
                                    <th style="width:175px;">Item / Material *</th>
                                    <th style="width:110px;">MPN / Spec</th>
                                    <th>Designators</th>
                                    <th style="width:72px;">Qty/PCB *</th>
                                    <th style="width:58px;">UOM</th>
                                    <th style="width:72px;">Side</th>
                                    <th style="width:28px;"></th>
                                </tr>
                            </thead>
                            <tbody id="editEcnItemsBody"></tbody>
                        </table>
                    </div>
                </div>
            </form>

            <div class="cust-drawer-footer">
                <button type="button" class="cust-btn cust-btn-secondary" id="cancelEditEcnBtn">Cancel</button>
                <button type="submit" form="editEcnForm" class="cust-btn cust-btn-primary" id="saveEditEcnBtn">Save ECN Changes</button>
            </div>
        </div>
    </div>

    <script>
        window.VIROS_ITEM_LIBRARY = <?= json_encode($itemLibrary) ?>;
    </script>

<?php include_once 'viros_includes/viros_footer.php'; ?>
