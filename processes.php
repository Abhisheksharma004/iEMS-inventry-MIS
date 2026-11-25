<?php
$page_title = "Process Library";
$extra_css  = ['viros_css/viros_customers.css'];
$extra_js   = ['viros_js/viros_processes.js'];

// Include database connection
require_once 'viros_config/viros_db.php';

// 1. Fetch real KPI statistics from MSSQL
$statSql = "
    SELECT 
        COUNT(*) AS total_count,
        SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) AS active_count,
        SUM(CASE WHEN stage = 'SMT' THEN 1 ELSE 0 END) AS smt_count,
        SUM(CASE WHEN stage = 'MI' THEN 1 ELSE 0 END) AS mi_count,
        SUM(CASE WHEN stage = 'QC' THEN 1 ELSE 0 END) AS qc_count,
        SUM(CASE WHEN stage = 'Packing' THEN 1 ELSE 0 END) AS pkg_count
    FROM [dbo].[ve_processes]
";
$statStmt = sqlsrv_query($conn, $statSql);
$stats = ($statStmt && $r = sqlsrv_fetch_array($statStmt, SQLSRV_FETCH_ASSOC)) ? $r : [
    'total_count'  => 0,
    'active_count' => 0,
    'smt_count'    => 0,
    'mi_count'     => 0,
    'qc_count'     => 0,
    'pkg_count'    => 0
];

$totalProcesses = (int)($stats['total_count'] ?? 0);
$activeProcesses= (int)($stats['active_count'] ?? 0);
$smtProcesses   = (int)($stats['smt_count'] ?? 0);
$miProcesses    = (int)($stats['mi_count'] ?? 0);
$qcProcesses    = (int)($stats['qc_count'] ?? 0);
$pkgProcesses   = (int)($stats['pkg_count'] ?? 0);
$activePct      = $totalProcesses > 0 ? round(($activeProcesses / $totalProcesses) * 100) : 0;

// 2. Fetch all real processes from MSSQL
$itemsSql = "
    SELECT 
        id, process_code, process_name, stage, standard_sequence,
        is_mandatory_default, requires_machine, requires_scan,
        status, description,
        CONVERT(VARCHAR(10), created_at, 120) AS created_date
    FROM [dbo].[ve_processes]
    ORDER BY standard_sequence ASC, id ASC
";
$itemStmt = sqlsrv_query($conn, $itemsSql);
$processes = [];
if ($itemStmt) {
    while ($row = sqlsrv_fetch_array($itemStmt, SQLSRV_FETCH_ASSOC)) {
        $processes[] = $row;
    }
}

// 3. Default next code
$nextCode = sprintf("PRC-MI-%03d", $totalProcesses + 1);

// Include standard header component
include_once 'viros_includes/viros_header.php';
?>

    <!-- Page Content Body -->
    <main class="erp-body">
        <div class="cust-page-container">

            <!-- 1. Top Action & Breadcrumb Bar -->
            <div class="cust-action-bar">
                <div class="cust-breadcrumb-wrap">
                    <a href="dashboard.php" class="cust-breadcrumb-link">Home</a>
                    <span class="cust-breadcrumb-separator">/</span>
                    <span class="cust-breadcrumb-link">Masters</span>
                    <span class="cust-breadcrumb-separator">/</span>
                    <span class="cust-breadcrumb-current">Process Library (2–20 Routing Stages)</span>
                    <span class="cust-badge-count" id="headerCountBadge"><?= number_format($totalProcesses) ?> Stages</span>
                </div>

                <div class="cust-action-buttons">
                    <button type="button" class="cust-btn cust-btn-secondary" id="refreshBtn" title="Refresh list" onclick="location.reload();">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="23 4 23 10 17 10"></polyline>
                            <polyline points="1 20 1 14 7 14"></polyline>
                            <path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"></path>
                        </svg>
                        <span>Refresh</span>
                    </button>

                    <button type="button" class="cust-btn cust-btn-secondary" id="exportBtn" title="Export processes">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                            <polyline points="7 10 12 15 17 10"></polyline>
                            <line x1="12" y1="15" x2="12" y2="3"></line>
                        </svg>
                        <span>Export CSV</span>
                    </button>

                    <button type="button" class="cust-btn cust-btn-secondary" id="openImportBtn" title="Import processes">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                            <polyline points="17 8 12 3 7 8"></polyline>
                            <line x1="12" y1="3" x2="12" y2="15"></line>
                        </svg>
                        <span>Import</span>
                    </button>

                    <button type="button" class="cust-btn cust-btn-primary" id="openAddProcessBtn">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                            <line x1="12" y1="5" x2="12" y2="19"></line>
                            <line x1="5" y1="12" x2="19" y2="12"></line>
                        </svg>
                        <span>Add Process Stage</span>
                    </button>
                </div>
            </div>

            <!-- 2. KPI Summary Ribbon -->
            <div class="cust-stats-grid" style="grid-template-columns: repeat(4, 1fr);">
                <!-- Total Processes -->
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Total Process Catalog</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value" id="kpiTotal"><?= number_format($totalProcesses) ?></span>
                            <span class="cust-stat-badge badge-neutral">Stages</span>
                        </div>
                    </div>
                    <div class="cust-stat-icon-wrap">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="22 12 18 12 15 21 9 3 6 12 2 12"></polyline>
                        </svg>
                    </div>
                </div>

                <!-- SMT Floor Stages -->
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">SMT Floor 1 Routing</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($smtProcesses) ?></span>
                            <span class="cust-stat-badge badge-up">Top &amp; Bottom</span>
                        </div>
                    </div>
                    <div class="cust-stat-icon-wrap">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <rect x="2" y="2" width="20" height="8" rx="2" ry="2"></rect>
                            <rect x="2" y="14" width="20" height="8" rx="2" ry="2"></rect>
                            <line x1="6" y1="6" x2="6.01" y2="6"></line>
                            <line x1="6" y1="18" x2="6.01" y2="18"></line>
                        </svg>
                    </div>
                </div>

                <!-- MI Floor Stages -->
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">MI Floor 2 Assembly</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($miProcesses) ?></span>
                            <span class="cust-stat-badge badge-neutral">Insertion &amp; Wave</span>
                        </div>
                    </div>
                    <div class="cust-stat-icon-wrap">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="12" cy="12" r="10"></circle>
                            <polyline points="12 6 12 12 14 10"></polyline>
                        </svg>
                    </div>
                </div>

                <!-- QC / Testing / Packing -->
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">QC, Testing &amp; Packing</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($qcProcesses + $pkgProcesses) ?></span>
                            <span class="cust-stat-badge badge-up">MES Validated</span>
                        </div>
                    </div>
                    <div class="cust-stat-icon-wrap">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path>
                            <polyline points="22 4 12 14.01 9 11.01"></polyline>
                        </svg>
                    </div>
                </div>
            </div>

            <!-- 3. Search & Filter Bar -->
            <div class="cust-filter-card">
                <div class="cust-filter-left">
                    <div class="cust-search-box">
                        <span class="cust-search-icon">
                            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <circle cx="11" cy="11" r="8"></circle>
                                <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                            </svg>
                        </span>
                        <input type="text" class="cust-search-input" id="prcSearchInput" placeholder="Search stage code, process name, description...">
                    </div>

                    <select class="cust-filter-select" id="stageFilter" aria-label="Filter by Stage">
                        <option value="">All Stages</option>
                        <option value="SMT">SMT (Surface Mount)</option>
                        <option value="MI">MI (Manual / Through-Hole)</option>
                        <option value="QC">QC &amp; Testing (AOI, ICT, FCT)</option>
                        <option value="Packing">Packing &amp; Dispatch</option>
                    </select>

                    <select class="cust-filter-select" id="mandatoryFilter" aria-label="Filter by Mandatory Flag">
                        <option value="">All Types</option>
                        <option value="mandatory">Mandatory Only</option>
                        <option value="optional">Optional Only</option>
                    </select>

                    <select class="cust-filter-select" id="statusFilter" aria-label="Filter by Status">
                        <option value="">All Statuses</option>
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                    </select>
                </div>

                <div class="cust-filter-right">
                    <select class="cust-filter-select no-search" id="pageSizeSelect" aria-label="Entries to show">
                        <option value="15" selected>Show 15</option>
                        <option value="30">Show 30</option>
                        <option value="all">Show All</option>
                    </select>

                    <button type="button" class="cust-btn cust-btn-secondary" id="resetFiltersBtn" title="Reset Filters">
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <line x1="18" y1="6" x2="6" y2="18"></line>
                            <line x1="6" y1="6" x2="18" y2="18"></line>
                        </svg>
                        <span>Reset</span>
                    </button>
                </div>
            </div>

            <!-- 4. Bulk Actions Toolbar -->
            <div class="cust-bulk-bar" id="bulkActionBar">
                <div class="cust-bulk-content">
                    <span class="cust-bulk-count-badge" id="selectedCount">0</span>
                    <span id="bulkFilterMsg">process stage(s) selected</span>
                </div>
                <div class="cust-bulk-actions">
                    <button type="button" class="cust-bulk-btn" id="bulkMarkActiveBtn" title="Mark selected as active">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"></polyline></svg>
                        <span>Mark Active</span>
                    </button>
                    <button type="button" class="cust-bulk-btn btn-danger" id="bulkDeleteBtn" title="Delete selected">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg>
                        <span>Delete Selected</span>
                    </button>
                    <button type="button" class="cust-bulk-btn" id="clearBulkBtn" title="Clear selection">Clear</button>
                </div>
            </div>

            <!-- 5. Process Table Container -->
            <div class="cust-table-card">
                <div class="cust-table-wrap">
                    <table class="cust-table" id="processesTable">
                        <thead>
                            <tr>
                                <th style="width: 36px; text-align: center;">
                                    <input type="checkbox" class="cust-checkbox" id="selectAllProcesses" aria-label="Select all rows">
                                </th>
                                <th style="width: 48px; text-align: center;">Seq</th>
                                <th>Process Code</th>
                                <th>Process Stage Name</th>
                                <th>Manufacturing Stage</th>
                                <th>MES Barcode Scan</th>
                                <th>Machine Automation</th>
                                <th>Requirement</th>
                                <th>Status</th>
                                <th style="text-align: right; width: 80px;">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="processesTableBody">
                            <?php if (empty($processes)): ?>
                                <tr id="emptyProcessRow">
                                    <td colspan="10" style="text-align: center; padding: 32px 14px; color: #64748b; font-size: 11.5px;">
                                        No process stages found. Click <strong>"Add Process Stage"</strong> to configure manufacturing routing.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($processes as $index => $item): 
                                    $st = strtolower($item['status'] ?? 'active');
                                    $badgeClass = ($st === 'active') ? 'badge-active' : 'badge-inactive';
                                    $isMandatory = !empty($item['is_mandatory_default']);
                                    $itemJson = htmlspecialchars(json_encode($item), ENT_QUOTES, 'UTF-8');
                                ?>
                                    <tr data-status="<?= htmlspecialchars($st) ?>" data-stage="<?= htmlspecialchars($item['stage']) ?>" data-mandatory="<?= $isMandatory ? 'mandatory' : 'optional' ?>" data-process='<?= $itemJson ?>'>
                                        <td style="text-align: center;">
                                            <input type="checkbox" class="cust-checkbox prc-row-checkbox" value="<?= htmlspecialchars($item['process_code']) ?>">
                                        </td>
                                        <td style="text-align: center;">
                                            <span style="display: inline-block; width: 22px; height: 22px; line-height: 20px; border-radius: 50%; background: #f8fafc; border: 1px solid #cbd5e1; font-weight: 700; font-size: 10.5px; color: #0f172a;">
                                                <?= htmlspecialchars($item['standard_sequence']) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="cust-code-text" style="font-family: monospace; font-size: 11px;"><?= htmlspecialchars($item['process_code']) ?></span>
                                        </td>
                                        <td>
                                            <a href="#view" class="prc-item-name" style="font-weight: 600; color: #0f172a; text-decoration: none;"><?= htmlspecialchars($item['process_name']) ?></a>
                                            <?php if (!empty($item['description'])): ?>
                                                <div style="font-size: 10px; color: #64748b; max-width: 320px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;"><?= htmlspecialchars($item['description']) ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php 
                                            $stage = $item['stage'];
                                            $badgeStyle = 'background: #f1f5f9; color: #0f172a; border: 1px solid #cbd5e1;';
                                            if ($stage === 'SMT') $badgeStyle = 'background: #f8fafc; color: #0f172a; border: 1px solid #0f172a; font-weight: 600;';
                                            elseif ($stage === 'MI') $badgeStyle = 'background: #f8fafc; color: #334155; border: 1px solid #94a3b8; font-weight: 600;';
                                            elseif ($stage === 'QC') $badgeStyle = 'background: #f1f5f9; color: #047857; border: 1px solid #10b981; font-weight: 600;';
                                            ?>
                                            <span class="cust-badge" style="<?= $badgeStyle ?> font-size: 10px; padding: 2px 7px;">
                                                <?= htmlspecialchars($stage) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php if (!empty($item['requires_scan'])): ?>
                                                <span style="display: inline-flex; align-items: center; gap: 4px; font-size: 10.5px; color: #0f172a; font-weight: 500;">
                                                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 7V5a2 2 0 0 1 2-2h2"></path><path d="M17 3h2a2 2 0 0 1 2 2v2"></path><path d="M21 17v2a2 2 0 0 1-2 2h-2"></path><path d="M7 21H5a2 2 0 0 1-2-2v-2"></path></svg>
                                                    Barcode Scan
                                                </span>
                                            <?php else: ?>
                                                <span style="font-size: 10px; color: #94a3b8;">Manual Confirm</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if (!empty($item['requires_machine'])): ?>
                                                <span style="display: inline-flex; align-items: center; gap: 4px; font-size: 10.5px; color: #475569;">
                                                    <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"></path></svg>
                                                    Automated
                                                </span>
                                            <?php else: ?>
                                                <span style="font-size: 10px; color: #94a3b8;">Manual Station</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($isMandatory): ?>
                                                <span style="display: inline-block; font-size: 10px; font-weight: 600; color: #991b1b; background: #fef2f2; border: 1px solid #fecaca; padding: 1px 6px; border-radius: 3px;">
                                                    Mandatory
                                                </span>
                                            <?php else: ?>
                                                <span style="display: inline-block; font-size: 10px; color: #64748b; background: #f8fafc; border: 1px solid #e2e8f0; padding: 1px 6px; border-radius: 3px;">
                                                    Optional
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="cust-badge <?= $badgeClass ?>">
                                                <span class="cust-badge-dot"></span> <?= ucfirst($st) ?>
                                            </span>
                                        </td>
                                        <td style="text-align: right;">
                                            <div class="cust-actions-cell" style="justify-content: flex-end;">
                                                <button type="button" class="cust-row-btn btn-view-prc" title="Quick View">
                                                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                                                </button>
                                                <button type="button" class="cust-row-btn btn-edit-prc" title="Edit Process">
                                                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg>
                                                </button>
                                                <button type="button" class="cust-row-btn btn-delete btn-delete-prc" title="Delete">
                                                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <!-- 6. Table Footer Pagination -->
                <div class="cust-pagination-bar">
                    <span class="cust-page-info" id="prcPaginationInfo">Showing 1 to <?= count($processes) ?> of <?= $totalProcesses ?> stages</span>
                    <div class="cust-page-controls" id="prcPaginationControls"></div>
                </div>
            </div>

        </div> <!-- End .cust-page-container -->
    </main>

    <!-- ========================================================================
         7. Slide-over Drawer Modal (Add / Edit Process)
         ======================================================================== -->
    <div class="cust-drawer-overlay" id="processDrawerOverlay">
        <div class="cust-drawer">
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <polyline points="22 12 18 12 15 21 9 3 6 12 2 12"></polyline>
                    </svg>
                    <span class="cust-drawer-title" id="drawerTitle">New Process Stage</span>
                </div>
                <button type="button" class="cust-drawer-close" id="closeDrawerBtn" aria-label="Close Drawer">&times;</button>
            </div>

            <form id="processForm" class="cust-drawer-body cust-form-simple-body">
                <!-- 1. General Identification -->
                <div class="cust-form-block">
                    <div class="cust-form-block-header">Process Identification &amp; Routing</div>
                    <div class="cust-form-row">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="prcStage">Stage <span class="req">*</span></label>
                            <select class="cust-form-select" id="prcStage" name="prcStage">
                                <option value="SMT">SMT (Surface Mount Floor 1)</option>
                                <option value="MI" selected>MI (Manual Insertion Floor 2)</option>
                                <option value="QC">QC &amp; Testing (Inspection/FCT)</option>
                                <option value="Packing">Packing &amp; Dispatch</option>
                            </select>
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="prcCode">Process Code</label>
                            <input type="text" class="cust-form-input" id="prcCode" name="prcCode" value="<?= htmlspecialchars($nextCode) ?>" placeholder="e.g. PRC-MI-001">
                        </div>
                    </div>

                    <div class="cust-form-group full-width">
                        <label class="cust-form-label" for="prcName">Process Stage Name <span class="req">*</span></label>
                        <input type="text" class="cust-form-input" id="prcName" name="prcName" placeholder="e.g. Wave Soldering / Selective Soldering" required>
                    </div>

                    <div class="cust-form-row">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="prcSequence">Default Sequence Order (1–20) <span class="req">*</span></label>
                            <input type="number" class="cust-form-input" id="prcSequence" name="prcSequence" value="1" min="1" max="50" required>
                        </div>
                        <div class="cust-form-group" id="prcStatusGroup" style="display: none;">
                            <label class="cust-form-label" for="prcStatus">Status</label>
                            <select class="cust-form-select" id="prcStatus" name="prcStatus">
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- 2. MES Controls & Automation Flags -->
                <div class="cust-form-block">
                    <div class="cust-form-block-header">MES Enforcement &amp; Automation Controls</div>
                    
                    <div style="display: flex; flex-direction: column; gap: 10px; margin-top: 6px;">
                        <label style="display: flex; align-items: flex-start; gap: 8px; cursor: pointer;">
                            <input type="checkbox" class="cust-checkbox" id="prcMandatory" name="prcMandatory" value="1" checked style="margin-top: 2px;">
                            <div>
                                <span style="font-size: 11.5px; font-weight: 600; color: #0f172a;">Mandatory Step (Cannot be skipped in MES)</span>
                                <div style="font-size: 10px; color: #64748b;">If checked, the operator cannot proceed to subsequent stages without completing this process.</div>
                            </div>
                        </label>

                        <label style="display: flex; align-items: flex-start; gap: 8px; cursor: pointer;">
                            <input type="checkbox" class="cust-checkbox" id="prcRequiresScan" name="prcRequiresScan" value="1" checked style="margin-top: 2px;">
                            <div>
                                <span style="font-size: 11.5px; font-weight: 600; color: #0f172a;">Requires Barcode Scan Event</span>
                                <div style="font-size: 10px; color: #64748b;">Operator must scan the PCB serial number via CipherLab / 2D scanner.</div>
                            </div>
                        </label>

                        <label style="display: flex; align-items: flex-start; gap: 8px; cursor: pointer;">
                            <input type="checkbox" class="cust-checkbox" id="prcRequiresMachine" name="prcRequiresMachine" value="1" style="margin-top: 2px;">
                            <div>
                                <span style="font-size: 11.5px; font-weight: 600; color: #0f172a;">Machine Integrated Station</span>
                                <div style="font-size: 10px; color: #64748b;">Requires SMT Pick &amp; Place, Wave Oven, AOI, or ICT machine linkage.</div>
                            </div>
                        </label>
                    </div>

                    <div class="cust-form-group full-width" style="margin-top: 14px;">
                        <label class="cust-form-label" for="prcDesc">SOP / Work Instruction Summary</label>
                        <textarea class="cust-form-textarea" id="prcDesc" name="prcDesc" placeholder="Standard operating guidelines, machine temperature settings, inspection criteria..."></textarea>
                    </div>
                </div>
            </form>

            <div class="cust-drawer-footer">
                <button type="button" class="cust-btn cust-btn-secondary" id="cancelDrawerBtn">Cancel</button>
                <button type="submit" form="processForm" class="cust-btn cust-btn-primary">Save Process Stage</button>
            </div>
        </div>
    </div>

    <!-- ========================================================================
         8. Slide-over Drawer (View Process Details - Unified Layout)
         ======================================================================== -->
    <div class="cust-drawer-overlay" id="processViewDrawerOverlay">
        <div class="cust-drawer">
            <!-- Drawer Header -->
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <polyline points="22 12 18 12 15 21 9 3 6 12 2 12"></polyline>
                    </svg>
                    <span class="cust-drawer-title" id="viewDrawerTitle">Process Details</span>
                </div>
                <button type="button" class="cust-drawer-close" id="closeViewDrawerBtn" aria-label="Close Drawer">&times;</button>
            </div>

            <!-- Drawer Body (All Details in Single Clean View matching Customer design) -->
            <div class="cust-drawer-body cust-view-simple-body">
                <!-- 1. General Information -->
                <div class="cust-view-block">
                    <div class="cust-view-block-header">General Information</div>
                    <div class="cust-view-grid">
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Process Code</span>
                            <span class="cust-view-txt" id="prevCode" style="font-family: monospace; font-weight: 600;">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Status</span>
                            <span class="cust-view-txt" id="prevStatus">-</span>
                        </div>
                        <div class="cust-view-cell full-span">
                            <span class="cust-view-lbl">Process Stage Name</span>
                            <span class="cust-view-txt" id="prevName" style="font-weight: 600;">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Manufacturing Stage</span>
                            <span class="cust-view-txt" id="prevStage">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Default Sequence Order</span>
                            <span class="cust-view-txt" id="prevSequence" style="font-weight: 700;">-</span>
                        </div>
                    </div>
                </div>

                <!-- 2. Execution & MES Rules -->
                <div class="cust-view-block">
                    <div class="cust-view-block-header">MES Execution &amp; Quality Rules</div>
                    <div class="cust-view-grid">
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Enforcement Rule</span>
                            <span class="cust-view-txt" id="prevMandatory">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Barcode Scan Validation</span>
                            <span class="cust-view-txt" id="prevScan">-</span>
                        </div>
                        <div class="cust-view-cell full-span">
                            <span class="cust-view-lbl">Machine Integration</span>
                            <span class="cust-view-txt" id="prevMachine">-</span>
                        </div>
                    </div>
                </div>

                <!-- 3. Work Instructions / SOP -->
                <div class="cust-view-block">
                    <div class="cust-view-block-header">Work Instructions / SOP</div>
                    <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 4px; padding: 8px 10px; font-size: 11px; color: #475569;" id="prevDesc">
                        Standard PCB assembly stage.
                    </div>
                </div>
            </div>

            <!-- Drawer Footer Actions -->
            <div class="cust-drawer-footer">
                <button type="button" class="cust-btn cust-btn-secondary" id="closeViewDrawerFooterBtn">Close</button>
                <button type="button" class="cust-btn cust-btn-primary" id="editFromViewBtn">
                    <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path>
                        <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path>
                    </svg>
                    <span>Edit Process</span>
                </button>
            </div>
        </div>
    </div>

    <!-- ========================================================================
         9. Slide-over Drawer (Import Processes Modal)
         ======================================================================== -->
    <div class="cust-drawer-overlay" id="importDrawerOverlay">
        <div class="cust-drawer">
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                        <polyline points="17 8 12 3 7 8"></polyline>
                        <line x1="12" y1="3" x2="12" y2="15"></line>
                    </svg>
                    <span class="cust-drawer-title">Import Process Library</span>
                </div>
                <button type="button" class="cust-drawer-close" id="closeImportDrawerBtn" aria-label="Close Drawer">&times;</button>
            </div>

            <div class="cust-drawer-body cust-form-simple-body">
                <div class="cust-form-block">
                    <div class="cust-form-block-header">Upload CSV File</div>
                    <div class="cust-import-dropzone" id="importDropzone">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                            <polyline points="17 8 12 3 7 8"></polyline>
                            <line x1="12" y1="3" x2="12" y2="15"></line>
                        </svg>
                        <div style="font-weight: 500; font-size: 11.5px; color: #0f172a;" id="importFileNameText">Click or Drag CSV file here to upload</div>
                        <div style="font-size: 10px; color: #64748b; margin-top: 4px;">Supports standard comma-separated .csv files (Max 10MB)</div>
                        <input type="file" id="processImportFileInput" accept=".csv, text/csv" style="display: none;">
                    </div>
                    <div id="importStatusBox" style="display: none; margin-top: 12px; padding: 10px 12px; border-radius: 4px; font-size: 11.5px; line-height: 1.4;"></div>
                </div>

                <div class="cust-form-block">
                    <div class="cust-form-block-header">Template &amp; Instructions</div>
                    <div style="font-size: 11px; color: #475569; line-height: 1.4;">
                        Download sample CSV template to ensure column headers match system requirements (Process Code, Name, Stage, Sequence, Mandatory, Machine, Scan).
                    </div>
                    <div style="margin-top: 8px;">
                        <a href="viros_api/viros_processes.php?action=sample_csv" class="cust-btn cust-btn-secondary" id="downloadSampleCsvBtn" download="process_library_sample.csv">
                            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="3" x2="12" y2="15"></line></svg>
                            <span>Download Sample CSV Template</span>
                        </a>
                    </div>
                </div>
            </div>

            <div class="cust-drawer-footer">
                <button type="button" class="cust-btn cust-btn-secondary" id="cancelImportDrawerBtn">Cancel</button>
                <button type="button" class="cust-btn cust-btn-primary" id="submitImportDrawerBtn">Upload &amp; Import</button>
            </div>
        </div>
    </div>

<?php
// Include standard footer component
include_once 'viros_includes/viros_footer.php';
?>
