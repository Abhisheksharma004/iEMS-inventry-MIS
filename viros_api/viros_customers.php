<?php
/**
 * iEMS - Customers API Endpoint
 * File: viros_api/viros_customers.php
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
// 1. GET: Next Customer Code
// --------------------------------------------------------------------------
if ($action === 'next_code') {
    $year = date('Y');
    $pType = trim($_GET['party_type'] ?? 'Customer');
    $prefix = ($pType === 'Supplier') ? "SUPP{$year}" : "CUST{$year}";
    $sql = "SELECT TOP 1 customer_code FROM [dbo].[ve_customers] WHERE customer_code LIKE ? ORDER BY customer_code DESC";
    $stmt = sqlsrv_query($conn, $sql, ["{$prefix}%"]);
    $nextNum = 1;
    if ($stmt && $row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
        $numPart = substr($row['customer_code'], strlen($prefix));
        if (is_numeric($numPart)) {
            $nextNum = intval($numPart) + 1;
        }
    }
    $nextCode = sprintf("%s%03d", $prefix, $nextNum);
    echo json_encode(['status' => true, 'next_code' => $nextCode]);
    exit;
}

// --------------------------------------------------------------------------
// 2. GET: List Customers & KPI Stats
// --------------------------------------------------------------------------
if ($action === 'list') {
    $sql = "
        SELECT 
            id, customer_code, customer_name, ISNULL(party_type, 'Customer') AS party_type, customer_group, account_status,
            billing_currency, contact_person, designation, phone, email,
            gstin, pan, tax_category, place_of_supply, address_line1, city, state,
            pincode, country, remarks, inventory_locked,
            CONVERT(VARCHAR(19), created_at, 120) AS created_at,
            CONVERT(VARCHAR(19), updated_at, 120) AS updated_at
        FROM [dbo].[ve_customers]
        ORDER BY id DESC
    ";
    $stmt = sqlsrv_query($conn, $sql);
    if ($stmt === false) {
        http_response_code(500);
        echo json_encode(['status' => false, 'message' => 'Database query failed.', 'errors' => sqlsrv_errors()]);
        exit;
    }

    $customers = [];
    while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
        $customers[] = $row;
    }

    // KPI Stats
    $totalSql = "SELECT COUNT(*) AS total, 
                        SUM(CASE WHEN account_status = 'active' THEN 1 ELSE 0 END) AS active_count,
                        SUM(CASE WHEN MONTH(created_at) = MONTH(GETDATE()) AND YEAR(created_at) = YEAR(GETDATE()) THEN 1 ELSE 0 END) AS new_this_month
                 FROM [dbo].[ve_customers]";
    $statStmt = sqlsrv_query($conn, $totalSql);
    $stats = ['total' => count($customers), 'active' => 0, 'new_this_month' => 0];
    if ($statStmt && $statRow = sqlsrv_fetch_array($statStmt, SQLSRV_FETCH_ASSOC)) {
        $stats['total'] = (int)($statRow['total'] ?? count($customers));
        $stats['active'] = (int)($statRow['active_count'] ?? 0);
        $stats['new_this_month'] = (int)($statRow['new_this_month'] ?? 0);
    }

    echo json_encode([
        'status' => true,
        'count'  => count($customers),
        'stats'  => $stats,
        'data'   => $customers
    ]);
    exit;
}

// --------------------------------------------------------------------------
// 3. POST: Save Customer (Insert / Update)
// --------------------------------------------------------------------------
if ($action === 'save') {
    $name = trim($_POST['customer_name'] ?? $_POST['custName'] ?? '');
    if (empty($name)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Company / Customer Name is required.']);
        exit;
    }

    $partyType = trim($_POST['party_type'] ?? $_POST['custPartyType'] ?? 'Customer');
    if (!in_array($partyType, ['Customer', 'Supplier', 'Both'])) $partyType = 'Customer';

    $code = trim($_POST['customer_code'] ?? $_POST['custCode'] ?? '');
    $year = date('Y');

    // Auto-generate code if empty
    if (empty($code)) {
        $prefix = ($partyType === 'Supplier') ? "SUPP{$year}" : "CUST{$year}";
        $sql = "SELECT TOP 1 customer_code FROM [dbo].[ve_customers] WHERE customer_code LIKE ? ORDER BY customer_code DESC";
        $stmt = sqlsrv_query($conn, $sql, ["{$prefix}%"]);
        $nextNum = 1;
        if ($stmt && $row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
            $numPart = substr($row['customer_code'], strlen($prefix));
            if (is_numeric($numPart)) $nextNum = intval($numPart) + 1;
        }
        $code = sprintf("%s%03d", $prefix, $nextNum);
    }

    $group      = trim($_POST['customer_group'] ?? $_POST['custGroup'] ?? 'Commercial');
    $status     = trim($_POST['account_status'] ?? $_POST['custStatus'] ?? 'active');
    $currency   = trim($_POST['billing_currency'] ?? $_POST['custCurrency'] ?? 'INR');
    $contact    = trim($_POST['contact_person'] ?? $_POST['custContactPerson'] ?? '');
    $designation= trim($_POST['designation'] ?? $_POST['custDesignation'] ?? '');
    $phone      = trim($_POST['phone'] ?? $_POST['custPhone'] ?? '');
    $email      = trim($_POST['email'] ?? $_POST['custEmail'] ?? '');
    $gstin      = trim($_POST['gstin'] ?? $_POST['custGstin'] ?? '');
    $pan        = trim($_POST['pan'] ?? $_POST['custPan'] ?? '');
    $taxCat     = trim($_POST['tax_category'] ?? $_POST['custTaxCategory'] ?? 'regular');
    $pos        = trim($_POST['place_of_supply'] ?? $_POST['custPos'] ?? '');
    $address    = trim($_POST['address_line1'] ?? $_POST['custAddressLine1'] ?? '');
    $city       = trim($_POST['city'] ?? $_POST['custCity'] ?? '');
    $state      = trim($_POST['state'] ?? $_POST['custState'] ?? '');
    $pincode    = trim($_POST['pincode'] ?? $_POST['custPincode'] ?? '');
    $country    = trim($_POST['country'] ?? $_POST['custCountry'] ?? 'India');
    $remarks    = trim($_POST['remarks'] ?? $_POST['custRemarks'] ?? '');
    $invLocked  = isset($_POST['inventory_locked']) ? intval($_POST['inventory_locked']) : (isset($_POST['custInventoryLock']) ? intval($_POST['custInventoryLock']) : 1);

    // Check if customer exists by code
    $checkSql = "SELECT id FROM [dbo].[ve_customers] WHERE customer_code = ?";
    $checkStmt = sqlsrv_query($conn, $checkSql, [$code]);
    $exists = ($checkStmt && sqlsrv_has_rows($checkStmt));

    if ($exists) {
        // UPDATE
        $updateSql = "
            UPDATE [dbo].[ve_customers] SET
                [customer_name] = ?,
                [party_type] = ?,
                [customer_group] = ?,
                [account_status] = ?,
                [billing_currency] = ?,
                [contact_person] = ?,
                [designation] = ?,
                [phone] = ?,
                [email] = ?,
                [gstin] = ?,
                [pan] = ?,
                [tax_category] = ?,
                [place_of_supply] = ?,
                [address_line1] = ?,
                [city] = ?,
                [state] = ?,
                [pincode] = ?,
                [country] = ?,
                [remarks] = ?,
                [inventory_locked] = ?,
                [updated_at] = GETDATE()
            WHERE [customer_code] = ?
        ";
        $params = [
            $name, $partyType, $group, $status, $currency, $contact, $designation, $phone,
            $email, $gstin, $pan, $taxCat, $pos, $address, $city, $state,
            $pincode, $country, $remarks, $invLocked, $code
        ];
        $stmt = sqlsrv_query($conn, $updateSql, $params);
        if ($stmt === false) {
            http_response_code(500);
            echo json_encode(['status' => false, 'message' => 'Failed to update record.', 'errors' => sqlsrv_errors()]);
            exit;
        }
        echo json_encode(['status' => true, 'action' => 'update', 'message' => "{$partyType} {$code} updated successfully.", 'customer_code' => $code]);
    } else {
        // INSERT
        $insertSql = "
            INSERT INTO [dbo].[ve_customers] (
                [customer_code], [customer_name], [party_type], [customer_group], [account_status],
                [billing_currency], [contact_person], [designation], [phone],
                [email], [gstin], [pan], [tax_category], [place_of_supply],
                [address_line1], [city], [state], [pincode], [country], [remarks], [inventory_locked]
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ";
        $params = [
            $code, $name, $partyType, $group, $status, $currency, $contact, $designation, $phone,
            $email, $gstin, $pan, $taxCat, $pos, $address, $city, $state,
            $pincode, $country, $remarks, $invLocked
        ];
        $stmt = sqlsrv_query($conn, $insertSql, $params);
        if ($stmt === false) {
            http_response_code(500);
            echo json_encode(['status' => false, 'message' => 'Failed to insert customer.', 'errors' => sqlsrv_errors()]);
            exit;
        }
        echo json_encode(['status' => true, 'action' => 'create', 'message' => "Customer {$code} created successfully.", 'customer_code' => $code]);
    }
    exit;
}

// --------------------------------------------------------------------------
// 4. POST: Delete Customer
// --------------------------------------------------------------------------
if ($action === 'delete') {
    $code = trim($_POST['customer_code'] ?? $_POST['code'] ?? '');
    if (empty($code)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Customer code is required for deletion.']);
        exit;
    }

    $deleteSql = "DELETE FROM [dbo].[ve_customers] WHERE customer_code = ?";
    $stmt = sqlsrv_query($conn, $deleteSql, [$code]);
    if ($stmt === false) {
        http_response_code(500);
        echo json_encode(['status' => false, 'message' => 'Failed to delete customer.', 'errors' => sqlsrv_errors()]);
        exit;
    }
    echo json_encode(['status' => true, 'message' => "Customer {$code} deleted successfully."]);
    exit;
}

// --------------------------------------------------------------------------
// 5. POST: Bulk Status Update
// --------------------------------------------------------------------------
if ($action === 'bulk_status') {
    // Read JSON body or POST
    $input = json_decode(file_get_contents('php://input'), true);
    $codes = $input['codes'] ?? $_POST['codes'] ?? [];
    $status = trim($input['status'] ?? $_POST['status'] ?? 'active');

    if (empty($codes) || !is_array($codes)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'No customers specified.']);
        exit;
    }

    $placeholders = implode(',', array_fill(0, count($codes), '?'));
    $sql = "UPDATE [dbo].[ve_customers] SET account_status = ?, updated_at = GETDATE() WHERE customer_code IN ($placeholders)";
    $params = array_merge([$status], $codes);

    $stmt = sqlsrv_query($conn, $sql, $params);
    if ($stmt === false) {
        http_response_code(500);
        echo json_encode(['status' => false, 'message' => 'Bulk status update failed.', 'errors' => sqlsrv_errors()]);
        exit;
    }

    $affected = sqlsrv_rows_affected($stmt);
    echo json_encode(['status' => true, 'message' => "Updated status for {$affected} customer(s)."]);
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
        echo json_encode(['status' => false, 'message' => 'No customers specified for deletion.']);
        exit;
    }

    $placeholders = implode(',', array_fill(0, count($codes), '?'));
    $sql = "DELETE FROM [dbo].[ve_customers] WHERE customer_code IN ($placeholders)";

    $stmt = sqlsrv_query($conn, $sql, $codes);
    if ($stmt === false) {
        http_response_code(500);
        echo json_encode(['status' => false, 'message' => 'Bulk delete failed.', 'errors' => sqlsrv_errors()]);
        exit;
    }

    $affected = sqlsrv_rows_affected($stmt);
    echo json_encode(['status' => true, 'message' => "Deleted {$affected} customer(s) from database."]);
    exit;
}

// --------------------------------------------------------------------------
// 7. GET: Download Sample CSV Template
// --------------------------------------------------------------------------
if ($action === 'sample_csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="party_import_sample.csv"');
    header('Pragma: no-cache');
    header('Expires: 0');

    $output = fopen('php://output', 'w');
    // UTF-8 BOM for Microsoft Excel compatibility
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));

    // CSV Headers
    fputcsv($output, [
        'Party Code',
        'Company / Party Name',
        'Party Type',
        'Party Group',
        'Account Status',
        'Billing Currency',
        'Contact Person',
        'Designation',
        'Phone',
        'Email',
        'GSTIN',
        'PAN',
        'Tax Category',
        'Place Of Supply',
        'Address Line 1',
        'City',
        'State',
        'Pincode',
        'Country',
        'Remarks'
    ]);

    // Sample Row 1 (OEM High Density)
    fputcsv($output, [
        'CUST2026020',
        'Alpha Circuits Ltd',
        'Customer',
        'OEM',
        'active',
        'INR',
        'Ramesh Patel',
        'Procurement Head',
        '+91 98220 11223',
        'ramesh@alphacircuits.com',
        '27AAACA1234A1Z5',
        'AAACA1234A',
        'regular',
        '27-Maharashtra',
        'Plot 12, Pimpri Industrial Area',
        'Pune',
        'Maharashtra',
        '411018',
        'India',
        'High-density multilayer rigid boards'
    ]);

    // Sample Row 2 (Commercial)
    fputcsv($output, [
        'SUPP2026021',
        'Apex Embedded Electronics',
        'Supplier',
        'Commercial',
        'active',
        'INR',
        'Pooja Sharma',
        'Senior Purchase Manager',
        '+91 98450 67890',
        'pooja@apexembedded.com',
        '29BBBCA5678B1Z2',
        'BBBCA5678B',
        'regular',
        '29-Karnataka',
        'Electronic City Phase 1',
        'Bangalore',
        'Karnataka',
        '560100',
        'India',
        'Standard FR4 double-sided PCB orders'
    ]);

    fclose($output);
    exit;
}

// --------------------------------------------------------------------------
// 8. POST: Import Customers via CSV
// --------------------------------------------------------------------------
if ($action === 'import') {
    if (empty($_FILES['file']['tmp_name']) && empty($_FILES['importFile']['tmp_name']) && empty($_FILES['customerImportFileInput']['tmp_name'])) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Please upload a valid CSV file.']);
        exit;
    }

    $file = $_FILES['file'] ?? $_FILES['importFile'] ?? $_FILES['customerImportFileInput'];
    $tmpName = $file['tmp_name'];
    $fileName = $file['name'];
    $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

    if ($ext !== 'csv' && $ext !== 'txt') {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Only CSV (.csv) files are supported for import.']);
        exit;
    }

    $handle = fopen($tmpName, 'r');
    if ($handle === false) {
        http_response_code(500);
        echo json_encode(['status' => false, 'message' => 'Failed to open uploaded CSV file.']);
        exit;
    }

    // Skip UTF-8 BOM if present
    $bom = fread($handle, 3);
    if ($bom !== "\xEF\xBB\xBF") {
        rewind($handle);
    }

    $rawHeaders = fgetcsv($handle, 4096, ",");
    if (!$rawHeaders) {
        fclose($handle);
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'CSV file appears to be empty.']);
        exit;
    }

    // Map column headers flexible to variations
    $colMap = [];
    foreach ($rawHeaders as $idx => $header) {
        $clean = strtolower(trim(str_replace([' ', '_', '-', '/', '.', '(', ')'], '', $header)));
        if (in_array($clean, ['customercode', 'code', 'custcode', 'customerid', 'partycode'])) {
            $colMap['customer_code'] = $idx;
        } elseif (in_array($clean, ['customername', 'name', 'companyname', 'company', 'custname', 'partyname', 'companypartyname'])) {
            $colMap['customer_name'] = $idx;
        } elseif (in_array($clean, ['partytype', 'type'])) {
            $colMap['party_type'] = $idx;
        } elseif (in_array($clean, ['customergroup', 'group', 'custgroup', 'category', 'partygroup'])) {
            $colMap['customer_group'] = $idx;
        } elseif (in_array($clean, ['accountstatus', 'status', 'custstatus'])) {
            $colMap['account_status'] = $idx;
        } elseif (in_array($clean, ['billingcurrency', 'currency', 'custcurrency'])) {
            $colMap['billing_currency'] = $idx;
        } elseif (in_array($clean, ['contactperson', 'contact', 'person', 'contactname'])) {
            $colMap['contact_person'] = $idx;
        } elseif (in_array($clean, ['designation', 'role', 'title'])) {
            $colMap['designation'] = $idx;
        } elseif (in_array($clean, ['phone', 'mobile', 'telephone', 'phoneemail', 'cell'])) {
            $colMap['phone'] = $idx;
        } elseif (in_array($clean, ['email', 'emailaddress', 'mail'])) {
            $colMap['email'] = $idx;
        } elseif (in_array($clean, ['website', 'web', 'site', 'url'])) {
            $colMap['website'] = $idx;
        } elseif (in_array($clean, ['gstin', 'gst', 'gstnumber', 'taxid'])) {
            $colMap['gstin'] = $idx;
        } elseif (in_array($clean, ['pan', 'pannumber'])) {
            $colMap['pan'] = $idx;
        } elseif (in_array($clean, ['taxcategory', 'taxcat', 'taxtype'])) {
            $colMap['tax_category'] = $idx;
        } elseif (in_array($clean, ['placeofsupply', 'pos', 'supplystate'])) {
            $colMap['place_of_supply'] = $idx;
        } elseif (in_array($clean, ['addressline1', 'address', 'address1', 'street'])) {
            $colMap['address_line1'] = $idx;
        } elseif (in_array($clean, ['city', 'district', 'town'])) {
            $colMap['city'] = $idx;
        } elseif (in_array($clean, ['state', 'province'])) {
            $colMap['state'] = $idx;
        } elseif (in_array($clean, ['pincode', 'pin', 'zip', 'zipcode', 'postalcode'])) {
            $colMap['pincode'] = $idx;
        } elseif (in_array($clean, ['country', 'nation'])) {
            $colMap['country'] = $idx;
        } elseif (in_array($clean, ['paymentterms', 'terms', 'payterms'])) {
            $colMap['payment_terms'] = $idx;
        } elseif (in_array($clean, ['remarks', 'notes', 'comment', 'description'])) {
            $colMap['remarks'] = $idx;
        }
    }

    if (!isset($colMap['customer_name'])) {
        fclose($handle);
        http_response_code(400);
        echo json_encode([
            'status' => false,
            'message' => 'Required column "Customer Name" / "Company Name" not found in CSV header.'
        ]);
        exit;
    }

    $updateExisting = isset($_POST['update_existing']) ? filter_var($_POST['update_existing'], FILTER_VALIDATE_BOOLEAN) : true;

    $year = date('Y');
    $nextCodeSql = "SELECT TOP 1 customer_code FROM [dbo].[ve_customers] WHERE customer_code LIKE ? ORDER BY customer_code DESC";
    $nextCodeStmt = sqlsrv_query($conn, $nextCodeSql, ["CUST{$year}%"]);
    $nextSeq = 1;
    if ($nextCodeStmt && $r = sqlsrv_fetch_array($nextCodeStmt, SQLSRV_FETCH_ASSOC)) {
        $p = substr($r['customer_code'], 8);
        if (is_numeric($p)) $nextSeq = intval($p) + 1;
    }

    $nextSuppStmt = sqlsrv_query($conn, $nextCodeSql, ["SUPP{$year}%"]);
    $nextSuppSeq = 1;
    if ($nextSuppStmt && $sr = sqlsrv_fetch_array($nextSuppStmt, SQLSRV_FETCH_ASSOC)) {
        $sp = substr($sr['customer_code'], 8);
        if (is_numeric($sp)) $nextSuppSeq = intval($sp) + 1;
    }

    $inserted = 0;
    $updated  = 0;
    $skipped  = 0;
    $errors   = [];
    $rowNum   = 1;

    while (($row = fgetcsv($handle, 4096, ",")) !== false) {
        $rowNum++;
        // Skip empty rows
        if (count(array_filter($row, fn($v) => trim($v) !== '')) === 0) {
            continue;
        }

        $getCol = function($key, $default = '') use ($row, $colMap) {
            if (isset($colMap[$key]) && isset($row[$colMap[$key]])) {
                return trim($row[$colMap[$key]]);
            }
            return $default;
        };

        $name = $getCol('customer_name');
        if (empty($name)) {
            $skipped++;
            $errors[] = "Row #{$rowNum}: Skipped because Customer Name was empty.";
            continue;
        }

        $ptRaw = strtolower($getCol('party_type', 'customer'));
        $partyType = ($ptRaw === 'supplier') ? 'Supplier' : (($ptRaw === 'both') ? 'Both' : 'Customer');

        $code = $getCol('customer_code');
        if (empty($code)) {
            if ($partyType === 'Supplier') {
                $code = sprintf("SUPP%s%03d", $year, $nextSuppSeq);
                $nextSuppSeq++;
            } else {
                $code = sprintf("CUST%s%03d", $year, $nextSeq);
                $nextSeq++;
            }
        }
        $group       = $getCol('customer_group', 'Commercial');
        $status      = strtolower($getCol('account_status', 'active'));
        if (!in_array($status, ['active', 'inactive', 'on-hold'])) {
            $status = 'active';
        }
        $currency    = strtoupper($getCol('billing_currency', 'INR'));
        $contact     = $getCol('contact_person');
        $designation = $getCol('designation');
        $phone       = $getCol('phone');
        $email       = $getCol('email');
        $website     = $getCol('website');
        $gstin       = strtoupper($getCol('gstin'));
        $pan         = strtoupper($getCol('pan'));
        $taxCat      = strtolower($getCol('tax_category', 'regular'));
        $pos         = $getCol('place_of_supply');
        $address     = $getCol('address_line1');
        $city        = $getCol('city');
        $state       = $getCol('state');
        $pincode     = $getCol('pincode');
        $country     = $getCol('country', 'India');
        $terms       = strtolower($getCol('payment_terms', 'net30'));
        $remarks     = $getCol('remarks');

        // Check if customer exists by code
        $checkStmt = sqlsrv_query($conn, "SELECT id FROM [dbo].[ve_customers] WHERE customer_code = ?", [$code]);
        $exists = ($checkStmt && sqlsrv_has_rows($checkStmt));

        if ($exists) {
            if ($updateExisting) {
                $upSql = "
                    UPDATE [dbo].[ve_customers] SET
                        customer_name = ?, party_type = ?, customer_group = ?, account_status = ?, billing_currency = ?,
                        contact_person = ?, designation = ?, phone = ?, email = ?,
                        gstin = ?, pan = ?, tax_category = ?, place_of_supply = ?, address_line1 = ?,
                        city = ?, state = ?, pincode = ?, country = ?, remarks = ?,
                        updated_at = GETDATE()
                    WHERE customer_code = ?
                ";
                $upParams = [
                    $name, $partyType, $group, $status, $currency, $contact, $designation, $phone,
                    $email, $gstin, $pan, $taxCat, $pos, $address, $city, $state,
                    $pincode, $country, $remarks, $code
                ];
                $upStmt = sqlsrv_query($conn, $upSql, $upParams);
                if ($upStmt) {
                    $updated++;
                } else {
                    $errors[] = "Row #{$rowNum} ({$code}): Database update failed.";
                }
            } else {
                $skipped++;
            }
        } else {
            // INSERT
            $insSql = "
                INSERT INTO [dbo].[ve_customers] (
                    customer_code, customer_name, party_type, customer_group, account_status, billing_currency,
                    contact_person, designation, phone, email, gstin, pan, tax_category,
                    place_of_supply, address_line1, city, state, pincode, country, remarks
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ";
            $insParams = [
                $code, $name, $partyType, $group, $status, $currency, $contact, $designation, $phone,
                $email, $gstin, $pan, $taxCat, $pos, $address, $city, $state,
                $pincode, $country, $remarks
            ];
            $insStmt = sqlsrv_query($conn, $insSql, $insParams);
            if ($insStmt) {
                $inserted++;
            } else {
                $errors[] = "Row #{$rowNum} ({$code}): Database insert failed.";
            }
        }
    }

    fclose($handle);

    $msg = "CSV Import completed: {$inserted} customer(s) added, {$updated} updated.";
    if ($skipped > 0) $msg .= " ({$skipped} skipped)";

    echo json_encode([
        'status'    => true,
        'message'   => $msg,
        'inserted'  => $inserted,
        'updated'   => $updated,
        'skipped'   => $skipped,
        'errors'    => $errors
    ]);
    exit;
}

// Default fallback
echo json_encode(['status' => false, 'message' => 'Invalid or missing API action.']);
exit;
