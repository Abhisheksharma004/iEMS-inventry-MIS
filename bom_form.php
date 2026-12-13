<?php
$editBomId  = isset($_GET['id']) ? intval($_GET['id']) : 0;
$page_title = $editBomId > 0 ? "Edit Customer BOM" : "New Customer BOM";
$extra_css  = ['viros_css/viros_customers.css'];
$extra_js   = ['viros_js/viros_bom.js'];

require_once 'viros_config/viros_db.php';

// 1. Fetch Active Parts for Dropdown (including Motherboard Name)
$partsSql = "
    SELECT p.id, p.part_number, p.part_name, p.motherboard_name, p.customer_code, c.customer_name
    FROM [dbo].[ve_parts] p
    LEFT JOIN [dbo].[ve_customers] c ON p.customer_code = c.customer_code
    WHERE p.status = 'active'
    ORDER BY p.part_number ASC, p.motherboard_name ASC
";
$partsStmt = sqlsrv_query($conn, $partsSql);
$partsList = [];
if ($partsStmt) {
    while ($pr = sqlsrv_fetch_array($partsStmt, SQLSRV_FETCH_ASSOC)) {
        $partsList[] = $pr;
    }
}

// 2. Fetch Active Components & Consumables Library
$itemSql = "SELECT consumable_code, consumable_name, category, uom, make_model, mpn, cpn FROM [dbo].[ve_consumables] WHERE status = 'active' ORDER BY category ASC, consumable_name ASC";
$itemStmt = sqlsrv_query($conn, $itemSql);
$itemLibrary = [];
if ($itemStmt) {
    while ($ir = sqlsrv_fetch_array($itemStmt, SQLSRV_FETCH_ASSOC)) {
        $itemLibrary[] = $ir;
    }
}

// 3. Compute next BOM Code for immediate display in Add mode
$nextBomCode = 'IEMS-BOM-001';
if ($editBomId === 0) {
    $bcStmt = sqlsrv_query($conn, "SELECT bom_code FROM [dbo].[ve_boms] WHERE bom_code LIKE 'IEMS-BOM-%'");
    $maxBomNum = 0;
    if ($bcStmt) {
        while ($bcr = sqlsrv_fetch_array($bcStmt, SQLSRV_FETCH_ASSOC)) {
            if (preg_match('/^IEMS-BOM-(\d+)/i', trim($bcr['bom_code'] ?? ''), $m)) {
                $n = intval($m[1]);
                if ($n > $maxBomNum) $maxBomNum = $n;
            }
        }
    }
    $nextBomCode = sprintf('IEMS-BOM-%03d', $maxBomNum + 1);
}

include_once 'viros_includes/viros_header.php';
?>

    <!-- Page Content Body -->
    <main class="erp-body">
        <div class="cust-page-container">

            <!-- 1. Top Action & Breadcrumb Bar -->
            <div class="cust-action-bar">
                <div class="cust-breadcrumb">
                    <a href="dashboard.php" class="cust-crumb-link">Home</a>
                    <span class="cust-crumb-sep">/</span>
                    <span class="cust-crumb-link" style="cursor: default;">BOM &amp; Orders</span>
                    <span class="cust-crumb-sep">/</span>
                    <a href="bom.php" class="cust-crumb-link">Customer BOM &amp; ECN</a>
                    <span class="cust-crumb-sep">/</span>
                    <span class="cust-crumb-current" id="drawerTitle"><?= $editBomId > 0 ? 'Edit Customer BOM' : 'New Customer BOM' ?></span>
                </div>

                <div class="cust-actions-right">
                    <a href="bom.php" class="cust-btn cust-btn-secondary">
                        <span>&larr; Back to BOMs</span>
                    </a>
                    <button type="submit" form="bomForm" class="cust-btn cust-btn-primary" id="saveBomBtnTop">
                        <span>Save BOM</span>
                    </button>
                </div>
            </div>

            <!-- 2. Full-Width BOM Form Card -->
            <div style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 6px; padding: 18px 20px;">
                <form id="bomForm" class="cust-form-simple-body" style="padding: 0;">
                    <input type="hidden" id="bomId" name="bomId" value="<?= $editBomId > 0 ? $editBomId : '' ?>">

                    <!-- Block 1: BOM Header -->
                    <div class="cust-form-block">
                        <div class="cust-form-block-header">BOM Header Details</div>
                        <input type="hidden" id="bomEcnVersion" name="bomEcnVersion" value="R0">
                        <div class="cust-form-row">
                            <div class="cust-form-group">
                                <label class="cust-form-label" for="bomCode">BOM Code</label>
                                <input type="text" class="cust-form-input" id="bomCode" name="bomCode" value="<?= $editBomId > 0 ? '' : htmlspecialchars($nextBomCode) ?>" placeholder="Auto-generated (e.g. IEMS-BOM-001)" readonly style="background: #f8fafc; cursor: not-allowed; font-weight: 600; font-family: monospace; color: #0f172a;">
                            </div>
                            <div class="cust-form-group">
                                <label class="cust-form-label" for="bomStatus">Status</label>
                                <select class="cust-form-select" id="bomStatus" name="bomStatus">
                                    <option value="active">Active</option>
                                    <option value="inactive">Inactive</option>
                                </select>
                            </div>
                        </div>

                        <div class="cust-form-group full-width">
                            <label class="cust-form-label" for="bomPartId">Part Number <span class="req">*</span></label>
                            <select class="cust-form-select" id="bomPartId" name="bomPartId" required>
                                <option value="">-- Select Part Number --</option>
                                <?php foreach ($partsList as $p): ?>
                                    <?php $mbLabel = !empty($p['motherboard_name']) ? ' [' . $p['motherboard_name'] . ']' : ''; ?>
                                    <option value="<?= (int)$p['id'] ?>"><?= htmlspecialchars($p['part_number']) ?><?= htmlspecialchars($mbLabel) ?> — <?= htmlspecialchars($p['part_name']) ?> (<?= htmlspecialchars($p['customer_name'] ?? $p['customer_code']) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <!-- Block 2: BOM Line Items -->
                    <div class="cust-form-block">
                        <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 8px; flex-wrap: wrap; gap: 6px;">
                            <div class="cust-form-block-header" style="margin-bottom: 0;">Bill of Materials Line Items</div>
                            <div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
                                <a href="viros_api/viros_bom.php?action=sample_csv" class="cust-btn cust-btn-secondary" download="viros_bom_items_template.csv" style="font-size: 10.5px; padding: 2px 10px; height: 24px;" title="Download Sample CSV for BOM Line Items">
                                    <span>Sample CSV</span>
                                </a>
                                <label for="bomCsvInput" class="cust-btn cust-btn-secondary" style="font-size: 10.5px; padding: 2px 10px; height: 24px; cursor: pointer; margin: 0;" title="Import Component Rows from CSV">
                                    <span>Import BOM Components</span>
                                </label>
                                <input type="file" id="bomCsvInput" accept=".csv, text/csv" style="display: none;">
                                <button type="button" class="cust-btn cust-btn-primary" id="addBomRowBtn" style="font-size: 10.5px; padding: 2px 10px; height: 24px;">
                                    + Add Item Row
                                </button>
                            </div>
                        </div>

                        <div style="border: 1px solid #e2e8f0; border-radius: 4px; overflow: visible;">
                            <table class="cust-table" style="font-size: 10.5px; width: 100%;">
                                <thead>
                                    <tr style="background: #f8fafc;">
                                        <th style="width: 34px;">#</th>
                                        <th style="min-width: 190px;">Component / Consumable</th>
                                        <th style="min-width: 120px;">MPN / Spec</th>
                                        <th style="min-width: 120px;">CPN</th>
                                        <th style="min-width: 120px;">Designators</th>
                                        <th style="min-width: 72px;">Qty/PCB</th>
                                        <th style="min-width: 64px;">UOM</th>
                                        <th style="min-width: 90px;">Mount Side</th>
                                        <th style="width: 30px;"></th>
                                    </tr>
                                </thead>
                                <tbody id="bomItemsTableBody">
                                    <!-- Dynamic rows -->
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Block 3: Remarks -->
                    <div class="cust-form-block">
                        <div class="cust-form-group full-width">
                            <label class="cust-form-label" for="bomRemarks">Engineering Notes / Remarks</label>
                            <textarea class="cust-form-textarea" id="bomRemarks" name="bomRemarks" rows="2" placeholder="Optional mounting or polarity instructions..."></textarea>
                        </div>
                    </div>

                    <div style="display: flex; justify-content: flex-end; gap: 8px; padding-top: 12px; border-top: 1px solid #e2e8f0;">
                        <a href="bom.php" class="cust-btn cust-btn-secondary">Cancel</a>
                        <button type="submit" class="cust-btn cust-btn-primary" id="saveBomBtn">Save BOM</button>
                    </div>
                </form>
            </div>

        </div>
    </main>

    <script>
        window.VIROS_ITEM_LIBRARY  = <?= json_encode($itemLibrary, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        window.VIROS_PARTS_LIBRARY = <?= json_encode($partsList, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        window.BOM_PAGE_MODE = true;
        window.BOM_EDIT_ID   = <?= (int)$editBomId ?>;
    </script>

<?php include_once 'viros_includes/viros_footer.php'; ?>
