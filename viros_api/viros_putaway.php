<?php
/**
 * iEMS - RM Store Rack Put-away API
 * File: viros_api/viros_putaway.php
 */

if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

header('Content-Type: application/json; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');

require_once __DIR__ . '/../viros_config/viros_db.php';

$action = $_GET['action'] ?? $_POST['action'] ?? '';
$currentUser = $_SESSION['user_name'] ?? $_SESSION['full_name'] ?? $_SESSION['username'] ?? 'Store';

// 1. GET: Lookup Batch(es) by Batch Barcode or Inward No
if ($action === 'lookup') {
    $code = trim($_GET['code'] ?? '');
    if ($code === '') {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Please scan or enter a Batch Barcode or Inward No.']);
        exit;
    }

    $sql = "
        SELECT b.id, b.batch_barcode, b.iqc_id, b.iqc_no, q.inward_no,
               b.customer_code, b.inventory_locked, b.item_code, b.item_name,
               b.lot_batch_no, b.bin_location, b.available_qty, b.initial_qty, b.uom,
               b.batch_status, c.customer_name
        FROM [dbo].[ve_stock_batches] b
        LEFT JOIN [dbo].[ve_iqc_inspections] q ON b.iqc_id = q.id
        LEFT JOIN [dbo].[ve_customers] c ON b.customer_code = c.customer_code
        WHERE (UPPER(b.batch_barcode) = UPPER(?) OR UPPER(q.inward_no) = UPPER(?))
          AND b.available_qty > 0 AND b.batch_status = 'in_stock'
        ORDER BY b.id ASC
    ";
    $stmt = sqlsrv_query($conn, $sql, [$code, $code]);
    $batches = [];
    if ($stmt) {
        while ($r = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
            $batches[] = $r;
        }
    }

    if (empty($batches)) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => "No in-stock batch found for '{$code}'."]);
        exit;
    }

    echo json_encode(['status' => true, 'data' => $batches]);
    exit;
}

// 2. POST: Assign Rack / Put-away for 1 or more Batches
if ($action === 'assign_rack') {
    $itemsRaw = $_POST['items'] ?? '[]';
    $items = is_array($itemsRaw) ? $itemsRaw : json_decode($itemsRaw, true);
    if (!is_array($items) || empty($items)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'No batches selected for Rack Put-away.']);
        exit;
    }

    sqlsrv_begin_transaction($conn);
    try {
        $updated = 0;
        foreach ($items as $it) {
            $batchId  = intval($it['batch_id'] ?? 0);
            $rackCode = trim($it['rack_code'] ?? '');
            $remarks  = trim($it['remarks'] ?? '');
            if ($batchId <= 0 || $rackCode === '') {
                throw new Exception('Please select a valid Rack for every batch.');
            }

            $rChk = sqlsrv_query($conn, "SELECT rack_code FROM [dbo].[ve_racks] WHERE rack_code = ? AND status = 'active'", [$rackCode]);
            if (!$rChk || !sqlsrv_has_rows($rChk)) {
                throw new Exception("Rack '{$rackCode}' is not active in Rack Master.");
            }

            $bStmt = sqlsrv_query($conn, "SELECT * FROM [dbo].[ve_stock_batches] WHERE id = ?", [$batchId]);
            $batch = $bStmt ? sqlsrv_fetch_array($bStmt, SQLSRV_FETCH_ASSOC) : null;
            if (!$batch) {
                throw new Exception("Batch ID {$batchId} not found.");
            }

            $oldBin = trim((string)($batch['bin_location'] ?? ''));
            if (strcasecmp($oldBin, $rackCode) === 0) {
                continue;
            }

            $uStmt = sqlsrv_query($conn, "UPDATE [dbo].[ve_stock_batches] SET bin_location = ? WHERE id = ?", [$rackCode, $batchId]);
            if ($uStmt === false) {
                throw new Exception("Failed to assign rack to {$batch['batch_barcode']}.");
            }

            $isInitialPutaway = ($oldBin === '' || strtoupper($oldBin) === 'UNASSIGNED');
            if ($isInitialPutaway) {
                $existingLed = sqlsrv_query(
                    $conn,
                    "SELECT TOP 1 id, remarks FROM [dbo].[ve_stock_ledger] WHERE batch_barcode = ? AND txn_type = 'PUTAWAY' ORDER BY id ASC",
                    [$batch['batch_barcode']]
                );
                $ledRow = $existingLed ? sqlsrv_fetch_array($existingLed, SQLSRV_FETCH_ASSOC) : null;
                if ($ledRow) {
                    $newNote = trim(($ledRow['remarks'] ?? '') . " | Rack: {$rackCode}" . ($remarks !== '' ? " ({$remarks})" : ''));
                    $lStmt = sqlsrv_query(
                        $conn,
                        "UPDATE [dbo].[ve_stock_ledger] SET bin_location = ?, remarks = ?, created_by = ? WHERE id = ?",
                        [$rackCode, $newNote, $currentUser, (int)$ledRow['id']]
                    );
                } else {
                    $lStmt = sqlsrv_query(
                        $conn,
                        "INSERT INTO [dbo].[ve_stock_ledger] (txn_ref, txn_type, batch_barcode, customer_code, item_code, item_name, bin_location, qty_in, qty_out, balance_qty, uom, remarks, created_by) VALUES (?, 'PUTAWAY', ?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?)",
                        [
                            $batch['iqc_no'] ?? $batch['batch_barcode'], $batch['batch_barcode'], $batch['customer_code'],
                            $batch['item_code'], $batch['item_name'], $rackCode, $batch['available_qty'], $batch['available_qty'],
                            $batch['uom'], trim("Rack assigned: {$rackCode}. " . $remarks), $currentUser
                        ]
                    );
                }
            } else {
                $lStmt = sqlsrv_query(
                    $conn,
                    "INSERT INTO [dbo].[ve_stock_ledger] (txn_ref, txn_type, batch_barcode, customer_code, item_code, item_name, bin_location, qty_in, qty_out, balance_qty, uom, remarks, created_by) VALUES (?, 'BIN_TRANSFER', ?, ?, ?, ?, ?, 0, 0, ?, ?, ?, ?)",
                    [
                        'TRF-' . date('His'), $batch['batch_barcode'], $batch['customer_code'],
                        $batch['item_code'], $batch['item_name'], $rackCode, $batch['available_qty'],
                        $batch['uom'], trim("Moved from {$oldBin} to {$rackCode}. " . $remarks), $currentUser
                    ]
                );
            }
            if ($lStmt === false) {
                throw new Exception("Failed to update ledger entry for {$batch['batch_barcode']}.");
            }
            $updated++;
        }

        if ($updated === 0) {
            throw new Exception('Selected rack is already assigned to these batches.');
        }

        sqlsrv_commit($conn);
        echo json_encode(['status' => true, 'message' => "{$updated} batch(es) put away to Rack successfully."]);
    } catch (Exception $e) {
        sqlsrv_rollback($conn);
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

echo json_encode(['status' => false, 'message' => 'Invalid API action.']);
