<?php
$page_title = "FG Rack Master";
$extra_css  = ['viros_css/viros_customers.css'];
$extra_js   = ['viros_js/viros_fg_racks.js'];

require_once 'viros_config/viros_db.php';

// Ensure ve_fg_racks table exists
sqlsrv_query($conn, "
IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 've_fg_racks')
BEGIN
    CREATE TABLE [dbo].[ve_fg_racks] (
        [id] INT IDENTITY(1,1) PRIMARY KEY,
        [rack_code] VARCHAR(50) NOT NULL UNIQUE,
        [rack_name] VARCHAR(150) NOT NULL,
        [zone_name] VARCHAR(100) NULL,
        [shelf_count] INT NOT NULL DEFAULT 4,
        [remarks] NVARCHAR(500) NULL,
        [status] VARCHAR(20) NOT NULL DEFAULT 'active',
        [created_at] DATETIME DEFAULT GETDATE(),
        [updated_at] DATETIME DEFAULT GETDATE()
    )
END
");

// 1. KPI Statistics
$statSql = "
    SELECT 
        COUNT(*) AS total_racks,
        SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) AS active_racks
    FROM [dbo].[ve_fg_racks]
";
$statStmt = sqlsrv_query($conn, $statSql);
$stats = ($statStmt && $r = sqlsrv_fetch_array($statStmt, SQLSRV_FETCH_ASSOC)) ? $r : ['total_racks' => 0, 'active_racks' => 0];
$totalRacks  = (int)($stats['total_racks'] ?? 0);
$activeRacks = (int)($stats['active_racks'] ?? 0);

$occStmt = sqlsrv_query($conn, "
    SELECT COUNT(DISTINCT rack_code) AS occ_racks, ISNULL(SUM(packed_qty - dispatched_qty), 0) AS fg_qty
    FROM [dbo].[ve_packing_lots]
    WHERE ISNULL(rack_code, '') <> '' AND fg_status IN ('in_fg_store', 'partial_dispatched')
");
$occ = ($occStmt && $or = sqlsrv_fetch_array($occStmt, SQLSRV_FETCH_ASSOC)) ? $or : ['occ_racks' => 0, 'fg_qty' => 0];
$occupiedRacks = (int)($occ['occ_racks'] ?? 0);
$totalFgQty    = (float)($occ['fg_qty'] ?? 0);

// 2. Fetch FG Racks List
$rSql = "
    SELECT r.*,
           (SELECT COUNT(*) FROM [dbo].[ve_packing_lots] pk WHERE pk.rack_code = r.rack_code AND pk.fg_status IN ('in_fg_store', 'partial_dispatched')) AS live_lots,
           ISNULL((SELECT SUM(pk.packed_qty - pk.dispatched_qty) FROM [dbo].[ve_packing_lots] pk WHERE pk.rack_code = r.rack_code AND pk.fg_status IN ('in_fg_store', 'partial_dispatched')), 0) AS live_qty
    FROM [dbo].[ve_fg_racks] r
    ORDER BY r.rack_code ASC
";
$rStmt = sqlsrv_query($conn, $rSql);
$racks = [];
$zones = [];
while ($rStmt && $row = sqlsrv_fetch_array($rStmt, SQLSRV_FETCH_ASSOC)) {
    $racks[] = $row;
    if (!empty($row['zone_name']) && !in_array($row['zone_name'], $zones)) {
        $zones[] = $row['zone_name'];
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
                    <span class="cust-breadcrumb-link">Masters</span>
                    <span class="cust-breadcrumb-separator">/</span>
                    <span class="cust-breadcrumb-current">FG Rack Master</span>
                    <span class="cust-badge-count"><?= number_format($totalRacks) ?> FG Racks</span>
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

                    <button type="button" class="cust-btn cust-btn-primary" id="addFgRackBtn">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                            <line x1="12" y1="5" x2="12" y2="19"></line>
                            <line x1="5" y1="12" x2="19" y2="12"></line>
                        </svg>
                        <span>Add FG Rack</span>
                    </button>
                </div>
            </div>

            <!-- 2. KPI Ribbon -->
            <div class="cust-stats-grid" style="grid-template-columns: repeat(4, 1fr);">
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Total FG Racks</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($totalRacks) ?></span>
                            <span class="cust-stat-badge badge-neutral">FG Store</span>
                        </div>
                    </div>
                </div>
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Active FG Racks</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($activeRacks) ?></span>
                            <span class="cust-stat-badge badge-up">Ready</span>
                        </div>
                    </div>
                </div>
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Occupied Racks</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value"><?= number_format($occupiedRacks) ?></span>
                            <span class="cust-stat-badge badge-neutral">Holding FG</span>
                        </div>
                    </div>
                </div>
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Live FG PCBs</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value" style="color:#16a34a;"><?= rtrim(rtrim(number_format($totalFgQty, 2, '.', ','), '0'), '.') ?></span>
                            <span class="cust-stat-badge badge-up">In FG Store</span>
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
                        <input type="text" class="cust-search-input" id="rackSearchInput" placeholder="Search FG rack code, name, zone...">
                    </div>

                    <select class="cust-filter-select" id="zoneFilter">
                        <option value="">All Zones</option>
                        <?php foreach ($zones as $z): ?>
                            <option value="<?= strtolower(htmlspecialchars($z)) ?>"><?= htmlspecialchars($z) ?></option>
                        <?php endforeach; ?>
                    </select>

                    <select class="cust-filter-select" id="statusFilter">
                        <option value="">All Statuses</option>
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                    </select>
                </div>
                <div class="cust-filter-right">
                    <button type="button" class="cust-btn cust-btn-secondary" id="resetFiltersBtn">Reset</button>
                </div>
            </div>

            <!-- 4. Bulk Actions Toolbar -->
            <div class="cust-bulk-bar" id="bulkActionBar">
                <div class="cust-bulk-content">
                    <span class="cust-bulk-count-badge" id="selectedCount">0</span>
                    <span>FG rack(s) selected</span>
                </div>
                <div class="cust-bulk-actions">
                    <button type="button" class="cust-bulk-btn" id="bulkMarkActiveBtn" title="Mark selected as active">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"></polyline></svg>
                        <span>Mark Active</span>
                    </button>
                    <button type="button" class="cust-bulk-btn" id="bulkExportBtn" title="Export selected">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                        <span>Export Selected</span>
                    </button>
                    <button type="button" class="cust-bulk-btn btn-danger" id="bulkDeleteBtn" title="Delete selected">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg>
                        <span>Delete Selected</span>
                    </button>
                    <button type="button" class="cust-bulk-btn" id="clearBulkBtn" title="Clear selection">Clear</button>
                </div>
            </div>

            <!-- 5. FG Racks Table -->
            <div class="cust-table-card">
                <div class="cust-table-wrap">
                    <table class="cust-table" id="rackTable">
                        <thead>
                            <tr>
                                <th style="width: 36px; text-align: center;">
                                    <input type="checkbox" class="cust-checkbox" id="selectAllRacks" aria-label="Select all rows">
                                </th>
                                <th>FG Rack Code</th>
                                <th>Rack Name / Description</th>
                                <th>Zone</th>
                                <th>Live FG Lots &amp; PCBs</th>
                                <th>Occupancy</th>
                                <th>Status</th>
                                <th class="col-actions">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="rackTableBody">
                            <?php if (empty($racks)): ?>
                                <tr class="empty-state-row">
                                    <td colspan="8" style="text-align:center;padding:36px;color:#64748b;">
                                        No FG Racks configured yet. Click <strong>"Add FG Rack"</strong> to create Finished Goods store locations.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($racks as $rk):
                                    $st = strtolower($rk['status'] ?? 'active');
                                    $rowJson = htmlspecialchars(json_encode($rk), ENT_QUOTES, 'UTF-8');
                                    $badgeClass = $st === 'active' ? 'badge-active' : 'badge-inactive';
                                    $isOccupied = ((int)($rk['live_lots'] ?? 0) > 0 || (float)($rk['live_qty'] ?? 0) > 0);
                                ?>
                                <tr data-zone="<?= strtolower(htmlspecialchars($rk['zone_name'] ?? '')) ?>" data-status="<?= htmlspecialchars($st) ?>" data-rack='<?= $rowJson ?>'>
                                    <td style="text-align: center;">
                                        <input type="checkbox" class="cust-checkbox rack-row-checkbox" value="<?= (int)$rk['id'] ?>" aria-label="Select FG rack">
                                    </td>
                                    <td><span class="cust-badge" style="background:#f8fafc;border:1px solid #cbd5e1;font-family:monospace;font-size:11px;padding:2px 7px;font-weight:700;"><?= htmlspecialchars($rk['rack_code']) ?></span></td>
                                    <td>
                                        <div style="font-weight:600;color:#0f172a;"><?= htmlspecialchars($rk['rack_name']) ?></div>
                                        <?php if (!empty($rk['remarks'])): ?>
                                            <div style="font-size:10px;color:#64748b;"><?= htmlspecialchars($rk['remarks']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= htmlspecialchars($rk['zone_name'] ?: '-') ?></td>
                                    <td>
                                        <strong><?= (int)$rk['live_lots'] ?></strong> Lot(s)
                                        <span style="font-size:10px;color:#64748b;">(<?= rtrim(rtrim(number_format((float)$rk['live_qty'], 4, '.', ','), '0'), '.') ?> PCBs)</span>
                                    </td>
                                    <td>
                                        <?php if ($isOccupied): ?>
                                            <span class="cust-badge badge-on-hold"><span class="cust-badge-dot"></span> Occupied</span>
                                        <?php else: ?>
                                            <span class="cust-badge badge-active"><span class="cust-badge-dot"></span> Available</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><span class="cust-badge <?= $badgeClass ?>"><span class="cust-badge-dot"></span> <?= ucfirst($st) ?></span></td>
                                    <td style="text-align:right;">
                                        <div class="cust-actions-cell" style="justify-content:flex-end;">
                                            <button type="button" class="cust-row-btn btn-print-rack" title="Print FG Rack Barcode">
                                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <polyline points="6 9 6 2 18 2 18 9"></polyline>
                                                    <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path>
                                                    <rect x="6" y="14" width="12" height="8"></rect>
                                                </svg>
                                            </button>
                                            <button type="button" class="cust-row-btn btn-edit" title="Edit FG Rack">
                                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path>
                                                    <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path>
                                                </svg>
                                            </button>
                                            <button type="button" class="cust-row-btn btn-delete" title="Delete FG Rack">
                                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <polyline points="3 6 5 6 21 6"></polyline>
                                                    <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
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
                        Showing <strong><?= count($racks) ?></strong> of <strong><?= count($racks) ?></strong> FG Racks
                    </span>
                </div>
            </div>

        </div>
    </main>

    <!-- Slide-Over Drawer: Add / Edit FG Rack -->
    <div class="cust-drawer-overlay" id="rackDrawerOverlay">
        <div class="cust-drawer" style="max-width: 500px; width: 95%;">
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group">
                    <span class="cust-drawer-title" id="drawerTitle">Add FG Rack</span>
                </div>
                <button type="button" class="cust-drawer-close" id="closeDrawerBtn">&times;</button>
            </div>

            <form id="rackForm" class="cust-drawer-body cust-form-simple-body">
                <input type="hidden" id="rackId" name="rackId" value="0">

                <div class="cust-form-block">
                    <div class="cust-form-block-header">FG Rack Details</div>
                    <div class="cust-form-row" style="margin-bottom:10px;">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="rackCode">FG Rack Code <span class="req">*</span></label>
                            <input type="text" class="cust-form-input" id="rackCode" name="rackCode" placeholder="e.g. FG-A1" style="text-transform:uppercase;font-family:monospace;font-weight:700;" required>
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="rackName">Rack Name <span class="req">*</span></label>
                            <input type="text" class="cust-form-input" id="rackName" name="rackName" placeholder="e.g. FG Dispatch Bay 1" required>
                        </div>
                    </div>

                    <div class="cust-form-row" style="margin-bottom:10px;">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="zoneName">Zone / Section</label>
                            <input type="text" class="cust-form-input" id="zoneName" name="zoneName" placeholder="e.g. FG Dispatch Zone">
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="rackStatus">Status</label>
                            <select class="cust-form-select" id="rackStatus" name="status">
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </select>
                        </div>
                    </div>

                    <div class="cust-form-row">
                        <div class="cust-form-group full-width">
                            <label class="cust-form-label" for="rackRemarks">Remarks</label>
                            <textarea class="cust-form-textarea" id="rackRemarks" name="remarks" rows="2" placeholder="Optional notes..."></textarea>
                        </div>
                    </div>
                </div>
            </form>

            <div class="cust-drawer-footer">
                <button type="button" class="cust-btn cust-btn-secondary" id="cancelDrawerBtn">Cancel</button>
                <button type="submit" form="rackForm" class="cust-btn cust-btn-primary" id="saveRackBtn">Save FG Rack</button>
            </div>
        </div>
    </div>

<?php include_once 'viros_includes/viros_footer.php'; ?>
