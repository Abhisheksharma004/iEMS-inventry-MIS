<?php
/**
 * iEMS - Consumables API Endpoint
 * File: viros_api/viros_consumables.php
 */

if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

header('Content-Type: application/json; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');

require_once __DIR__ . '/../viros_config/viros_db.php';

$action = $_GET['action'] ?? $_POST['action'] ?? '';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

// --------------------------------------------------------------------------
// 1. GET: Next Consumable Code
// --------------------------------------------------------------------------
if ($action === 'next_code') {
    $category = trim($_GET['category'] ?? '');
    $prefix = 'CNS';
    if (stripos($category, 'component') !== false) {
        $prefix = 'CMP';
    }

    $sql = "SELECT TOP 1 consumable_code FROM [dbo].[ve_consumables] WHERE consumable_code LIKE ? ORDER BY consumable_code DESC";
    $stmt = sqlsrv_query($conn, $sql, ["{$prefix}-%"]);
    $nextNum = 1;
    if ($stmt && $row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
        $parts = explode('-', $row['consumable_code']);
        $lastPart = end($parts);
        if (is_numeric($lastPart)) {
            $nextNum = intval($lastPart) + 1;
        }
    }
    $nextCode = sprintf("%s-%03d", $prefix, $nextNum);
    echo json_encode(['status' => true, 'next_code' => $nextCode]);
    exit;
}

// --------------------------------------------------------------------------
// 2. GET: List Consumables & KPI Stats
// --------------------------------------------------------------------------
if ($action === 'list') {
    $sql = "
        SELECT 
            c.id, c.consumable_code, c.consumable_name, c.item_category, c.category, c.uom,
            ISNULL(c.min_reorder_level, 0) AS min_reorder_level,
            c.supplier, c.make_model, c.mpn,
            c.customer_code, c.status, c.remarks,
            CONVERT(VARCHAR(19), c.created_at, 120) AS created_at,
            CONVERT(VARCHAR(19), c.updated_at, 120) AS updated_at,
            CASE WHEN c.customer_code = 'ALL' THEN 'Company Owned / General' ELSE cust.customer_name END AS customer_display
        FROM [dbo].[ve_consumables] c
        LEFT JOIN [dbo].[ve_customers] cust ON c.customer_code = cust.customer_code
        ORDER BY c.id DESC
    ";
    $stmt = sqlsrv_query($conn, $sql);
    if ($stmt === false) {
        http_response_code(500);
        echo json_encode(['status' => false, 'message' => 'Database query failed.', 'errors' => sqlsrv_errors()]);
        exit;
    }

    $items = [];
    while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
        $items[] = $row;
    }

    // KPI Stats
    $total = count($items);
    $active = 0;
    $solderFlux = 0;
    foreach ($items as $it) {
        if (strtolower($it['status']) === 'active') $active++;
        if (in_array($it['category'], ['Solder Paste', 'Solder Bar', 'Flux & Activators'])) $solderFlux++;
    }

    echo json_encode([
        'status' => true,
        'count'  => $total,
        'stats'  => [
            'total'       => $total,
            'active'      => $active,
            'solder_flux' => $solderFlux
        ],
        'data'   => $items
    ]);
    exit;
}

// --------------------------------------------------------------------------
// 3. POST: Save Consumable (Insert / Update)
// --------------------------------------------------------------------------
if ($action === 'save') {
    $name = trim($_POST['consumable_name'] ?? $_POST['cnsName'] ?? '');
    if (empty($name)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Consumable / Chemical Name is required.']);
        exit;
    }

    $code = trim($_POST['consumable_code'] ?? $_POST['cnsCode'] ?? '');
    if (empty($code)) {
        $sql = "SELECT TOP 1 consumable_code FROM [dbo].[ve_consumables] ORDER BY id DESC";
        $stmt = sqlsrv_query($conn, $sql);
        $nextNum = 1;
        if ($stmt && $row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
            $parts = explode('-', $row['consumable_code']);
            $lastPart = end($parts);
            if (is_numeric($lastPart)) $nextNum = intval($lastPart) + 1;
        }
        $code = sprintf("CNS-%03d", $nextNum);
    }

    $id           = intval($_POST['id'] ?? $_POST['cnsId'] ?? 0);
    $itemCategory = trim($_POST['item_category'] ?? $_POST['cnsItemCategory'] ?? '');
    $category     = trim($_POST['category'] ?? $_POST['cnsCategory'] ?? '');
    if (empty($category)) {
        echo json_encode(['status' => false, 'message' => 'Category is required.']);
        exit;
    }
    $uom          = trim($_POST['uom'] ?? $_POST['cnsUom'] ?? 'Kg');
    $minLevel     = floatval($_POST['min_reorder_level'] ?? $_POST['cnsMinLevel'] ?? 0);
    $supplier     = trim($_POST['supplier'] ?? $_POST['cnsSupplier'] ?? '');
    $makeModel    = trim($_POST['make_model'] ?? $_POST['cnsMakeModel'] ?? '');
    $mpn          = trim($_POST['mpn'] ?? $_POST['cnsMpn'] ?? '');
    $customerCode = trim($_POST['customer_code'] ?? $_POST['cnsCustomerCode'] ?? 'ALL');
    $status       = strtolower(trim($_POST['status'] ?? $_POST['cnsStatus'] ?? 'active'));
    $remarks      = trim($_POST['remarks'] ?? $_POST['cnsRemarks'] ?? '');

    if ($id > 0) {
        // Edit mode: ensure new code doesn't collide with another record
        $dupStmt = sqlsrv_query($conn, "SELECT id FROM [dbo].[ve_consumables] WHERE consumable_code = ? AND id <> ?", [$code, $id]);
        if ($dupStmt && sqlsrv_has_rows($dupStmt)) {
            http_response_code(400);
            echo json_encode(['status' => false, 'message' => "Item ID {$code} already exists."]);
            exit;
        }

        $upSql = "
            UPDATE [dbo].[ve_consumables] SET
                consumable_code = ?, consumable_name = ?, item_category = ?, category = ?, uom = ?,
                min_reorder_level = ?, supplier = ?, make_model = ?, mpn = ?,
                customer_code = ?, status = ?, remarks = ?, updated_at = GETDATE()
            WHERE id = ?
        ";
        $upParams = [
            $code, $name, $itemCategory, $category, $uom,
            $minLevel, $supplier, $makeModel, $mpn,
            $customerCode, $status, $remarks, $id
        ];
        $stmt = sqlsrv_query($conn, $upSql, $upParams);
        if ($stmt === false) {
            http_response_code(500);
            echo json_encode(['status' => false, 'message' => 'Failed to update item.', 'errors' => sqlsrv_errors()]);
            exit;
        }
        echo json_encode(['status' => true, 'action' => 'update', 'message' => "Item {$code} updated successfully.", 'consumable_code' => $code]);
    } else {
        // Add mode: duplicate check by code (do NOT update existing record)
        $checkSql = "SELECT id FROM [dbo].[ve_consumables] WHERE consumable_code = ?";
        $checkStmt = sqlsrv_query($conn, $checkSql, [$code]);
        if ($checkStmt && sqlsrv_has_rows($checkStmt)) {
            http_response_code(400);
            echo json_encode(['status' => false, 'message' => "Duplicate Item ID: {$code} already exists."]);
            exit;
        }

        $insSql = "
            INSERT INTO [dbo].[ve_consumables] (
                consumable_code, consumable_name, item_category, category, uom,
                min_reorder_level, supplier, make_model, mpn,
                customer_code, status, remarks
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ";
        $insParams = [
            $code, $name, $itemCategory, $category, $uom,
            $minLevel, $supplier, $makeModel, $mpn,
            $customerCode, $status, $remarks
        ];
        $stmt = sqlsrv_query($conn, $insSql, $insParams);
        if ($stmt === false) {
            http_response_code(500);
            echo json_encode(['status' => false, 'message' => 'Failed to insert consumable.', 'errors' => sqlsrv_errors()]);
            exit;
        }
        echo json_encode(['status' => true, 'action' => 'create', 'message' => "Consumable {$code} created successfully.", 'consumable_code' => $code]);
    }
    exit;
}

// --------------------------------------------------------------------------
// 4. POST: Delete Consumable
// --------------------------------------------------------------------------
if ($action === 'delete') {
    $code = trim($_POST['code'] ?? $_POST['consumable_code'] ?? '');
    if (empty($code)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Consumable code is required.']);
        exit;
    }

    $sql = "DELETE FROM [dbo].[ve_consumables] WHERE consumable_code = ?";
    $stmt = sqlsrv_query($conn, $sql, [$code]);
    if ($stmt === false) {
        http_response_code(500);
        echo json_encode(['status' => false, 'message' => 'Failed to delete consumable.', 'errors' => sqlsrv_errors()]);
        exit;
    }
    echo json_encode(['status' => true, 'message' => "Consumable {$code} deleted successfully."]);
    exit;
}

// --------------------------------------------------------------------------
// 5. POST: Bulk Status Update
// --------------------------------------------------------------------------
if ($action === 'bulk_status') {
    $input = json_decode(file_get_contents('php://input'), true);
    $codes = $input['codes'] ?? $_POST['codes'] ?? [];
    $status = trim($input['status'] ?? $_POST['status'] ?? 'active');

    if (empty($codes) || !is_array($codes)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'No items specified.']);
        exit;
    }

    $placeholders = implode(',', array_fill(0, count($codes), '?'));
    $sql = "UPDATE [dbo].[ve_consumables] SET status = ?, updated_at = GETDATE() WHERE consumable_code IN ($placeholders)";
    $params = array_merge([$status], $codes);

    $stmt = sqlsrv_query($conn, $sql, $params);
    if ($stmt === false) {
        http_response_code(500);
        echo json_encode(['status' => false, 'message' => 'Bulk status update failed.', 'errors' => sqlsrv_errors()]);
        exit;
    }
    $affected = sqlsrv_rows_affected($stmt);
    echo json_encode(['status' => true, 'message' => "Updated status for {$affected} item(s)."]);
    exit;
}

// --------------------------------------------------------------------------
// 6. POST: Bulk Delete
// --------------------------------------------------------------------------
if ($action === 'bulk_delete') {
    $input = json_decode(file_get_contents('php://input'), true);
    $codes = $input['codes'] ?? $_POST['codes'] ?? [];

    if (empty($codes) || !is_array($codes)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'No items specified for deletion.']);
        exit;
    }

    $placeholders = implode(',', array_fill(0, count($codes), '?'));
    $sql = "DELETE FROM [dbo].[ve_consumables] WHERE consumable_code IN ($placeholders)";

    $stmt = sqlsrv_query($conn, $sql, $codes);
    if ($stmt === false) {
        http_response_code(500);
        echo json_encode(['status' => false, 'message' => 'Bulk delete failed.', 'errors' => sqlsrv_errors()]);
        exit;
    }
    $affected = sqlsrv_rows_affected($stmt);
    echo json_encode(['status' => true, 'message' => "Deleted {$affected} item(s) from database."]);
    exit;
}

// --------------------------------------------------------------------------
// 7. GET: Download Sample CSV Template
// --------------------------------------------------------------------------
if ($action === 'sample_csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="consumables_import_sample.csv"');
    header('Pragma: no-cache');
    header('Expires: 0');

    $output = fopen('php://output', 'w');
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));

    fputcsv($output, [
        'Item ID',
        'Item Name',
        'Item Category',
        'Category',
        'UOM',
        'Min Level (reorder point)',
        'Supplier',
        'Make/Model',
        'MPN',
        'Customer Code',
        'Status',
        'Description'
    ]);

    fputcsv($output, [
        'CNS-001',
        'Solder Paste Sn63/Pb37 Water Washable',
        'Solder Paste',
        'Consumable',
        'Kg',
        '10',
        'Alpha Assembly',
        'OM-338',
        '',
        'ALL',
        'active',
        'For high speed jet dispensing'
    ]);

    fputcsv($output, [
        'CNS-002',
        'Halide-Free RMA Paste Flux Tacky',
        'Flux & Activators',
        'Consumable',
        'Tube',
        '20',
        'Indium Corp',
        'TACFlux-020B',
        '',
        'ALL',
        'active',
        'For BGA rework and manual soldering'
    ]);

    fputcsv($output, [
        'CMP-001',
        'SMD Resistor 10K Ohm 0603 1%',
        'Resistor',
        'Component',
        'Nos',
        '500',
        'Yageo / Mouser',
        'Yageo 0603',
        'RC0603FR-0710KL',
        'ALL',
        'active',
        'Standard 0603 resistor'
    ]);

    fputcsv($output, [
        'CMP-002',
        'SMD MLCC Capacitor 100nF 50V X7R 0603',
        'Capacitor',
        'Component',
        'Reel',
        '5',
        'Murata / DigiKey',
        'Murata 0603',
        'GRM188R71H104KA93D',
        'ALL',
        'active',
        '4000 pcs per reel'
    ]);

    fclose($output);
    exit;
}

// --------------------------------------------------------------------------
// 8. POST: Import Consumables via CSV
// --------------------------------------------------------------------------
if ($action === 'import') {
    $uploadFile = $_FILES['file'] ?? $_FILES['csv_file'] ?? null;
    if (empty($uploadFile['tmp_name'])) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Please upload a valid CSV file.']);
        exit;
    }

    $tmpName = $uploadFile['tmp_name'];
    $handle = fopen($tmpName, 'r');
    if ($handle === false) {
        http_response_code(500);
        echo json_encode(['status' => false, 'message' => 'Failed to open uploaded CSV file.']);
        exit;
    }

    $bom = fread($handle, 3);
    if ($bom !== "\xEF\xBB\xBF") rewind($handle);

    $rawHeaders = fgetcsv($handle, 4096, ",");
    if (!$rawHeaders) {
        fclose($handle);
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'CSV file appears to be empty.']);
        exit;
    }

    $colMap = [];
    foreach ($rawHeaders as $idx => $header) {
        $clean = strtolower(trim(str_replace([' ', '_', '-', '/', '.', '(', ')'], '', $header)));
        if (in_array($clean, ['itemid', 'consumablecode', 'code', 'cnscode', 'itemcode'])) $colMap['code'] = $idx;
        elseif (in_array($clean, ['itemname', 'consumablename', 'name', 'chemicalname'])) $colMap['name'] = $idx;
        elseif (in_array($clean, ['itemcategory', 'subcategory', 'itemtype'])) $colMap['item_category'] = $idx;
        elseif (in_array($clean, ['category', 'type'])) $colMap['category'] = $idx;
        elseif (in_array($clean, ['uom', 'unit', 'measure'])) $colMap['uom'] = $idx;
        elseif (in_array($clean, ['minlevelreorderpoint', 'minlevel', 'minreorderlevel', 'minreorder', 'reorderlevel', 'reorderpoint'])) $colMap['reorder'] = $idx;
        elseif (in_array($clean, ['supplier', 'vendor', 'suppliername'])) $colMap['supplier'] = $idx;
        elseif (in_array($clean, ['makemodel', 'make', 'model', 'brand'])) $colMap['makemodel'] = $idx;
        elseif (in_array($clean, ['mpn', 'mpnnumber', 'mfgpartnumber', 'manufacturerpartnumber'])) $colMap['mpn'] = $idx;
        elseif (in_array($clean, ['customercode', 'customer', 'custcode'])) $colMap['customer'] = $idx;
        elseif (in_array($clean, ['status'])) $colMap['status'] = $idx;
        elseif (in_array($clean, ['description', 'itemdescription', 'remarks', 'notes'])) $colMap['remarks'] = $idx;
    }

    if (!isset($colMap['name'])) {
        fclose($handle);
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Required column "Item Name" not found in CSV header.']);
        exit;
    }

    $supplierMap = [];
    $sMapQ = sqlsrv_query($conn, "SELECT customer_code, customer_name FROM [dbo].[ve_customers] WHERE ISNULL(party_type, 'Customer') IN ('Supplier', 'Both')");
    if ($sMapQ) {
        while ($sr = sqlsrv_fetch_array($sMapQ, SQLSRV_FETCH_ASSOC)) {
            $supplierMap[strtolower(trim($sr['customer_code']))] = trim($sr['customer_name']);
        }
    }

    $inserted = 0;
    $updated = 0;
    $skipped = 0;
    $rowNum = 1;

    while (($row = fgetcsv($handle, 4096, ",")) !== false) {
        $rowNum++;
        if (count(array_filter($row, fn($v) => trim($v) !== '')) === 0) continue;

        $name = trim($row[$colMap['name']] ?? '');
        if (empty($name)) { $skipped++; continue; }

        $code = isset($colMap['code']) ? trim($row[$colMap['code']] ?? '') : '';
        if (empty($code)) {
            $code = 'CNS-' . uniqid();
        }

        $itemCategory = isset($colMap['item_category']) ? trim($row[$colMap['item_category']] ?? '') : '';
        $category     = isset($colMap['category']) && trim($row[$colMap['category']] ?? '') !== '' ? trim($row[$colMap['category']]) : 'Consumable';
        $uom       = isset($colMap['uom']) && trim($row[$colMap['uom']] ?? '') !== '' ? trim($row[$colMap['uom']]) : 'Nos';
        $minLevel  = isset($colMap['reorder']) && is_numeric($row[$colMap['reorder']] ?? '') ? floatval($row[$colMap['reorder']]) : 0;
        $supplier  = isset($colMap['supplier']) ? trim($row[$colMap['supplier']] ?? '') : '';
        if ($supplier !== '' && isset($supplierMap[strtolower($supplier)])) {
            $supplier = $supplierMap[strtolower($supplier)];
        }
        $makeModel = isset($colMap['makemodel']) ? trim($row[$colMap['makemodel']] ?? '') : '';
        $mpnVal    = isset($colMap['mpn']) ? trim($row[$colMap['mpn']] ?? '') : '';
        $customer  = isset($colMap['customer']) && trim($row[$colMap['customer']] ?? '') !== '' ? trim($row[$colMap['customer']]) : 'ALL';
        $status    = isset($colMap['status']) && trim($row[$colMap['status']] ?? '') !== '' ? strtolower(trim($row[$colMap['status']])) : 'active';
        $remarks   = isset($colMap['remarks']) ? trim($row[$colMap['remarks']] ?? '') : '';

        $chk = sqlsrv_query($conn, "SELECT id FROM [dbo].[ve_consumables] WHERE consumable_code = ?", [$code]);
        if ($chk && sqlsrv_has_rows($chk)) {
            $upSql = "UPDATE [dbo].[ve_consumables] SET consumable_name = ?, item_category = ?, category = ?, uom = ?, min_reorder_level = ?, supplier = ?, make_model = ?, mpn = ?, customer_code = ?, status = ?, remarks = ?, updated_at = GETDATE() WHERE consumable_code = ?";
            sqlsrv_query($conn, $upSql, [$name, $itemCategory, $category, $uom, $minLevel, $supplier, $makeModel, $mpnVal, $customer, $status, $remarks, $code]);
            $updated++;
        } else {
            $insSql = "INSERT INTO [dbo].[ve_consumables] (consumable_code, consumable_name, item_category, category, uom, min_reorder_level, supplier, make_model, mpn, customer_code, status, remarks) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            sqlsrv_query($conn, $insSql, [$code, $name, $itemCategory, $category, $uom, $minLevel, $supplier, $makeModel, $mpnVal, $customer, $status, $remarks]);
            $inserted++;
        }
    }

    fclose($handle);
    echo json_encode([
        'status' => true,
        'message' => "CSV Import complete: {$inserted} added, {$updated} updated.",
        'inserted' => $inserted,
        'updated' => $updated,
        'skipped' => $skipped
    ]);
    exit;
}

// Fallback
echo json_encode(['status' => false, 'message' => 'Invalid or missing API action.']);
exit;
