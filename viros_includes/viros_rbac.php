<?php
/**
 * iEMS - Per-User Page-Level RBAC Registry & Access Guard
 * File: viros_includes/viros_rbac.php
 */

function viros_get_page_groups(): array
{
    return [
        'Dashboard' => [
            'dashboard.php' => 'Dashboard',
        ],
        'Masters' => [
            'customers.php'   => 'Customers',
            'parts.php'       => 'Part Master',
            'consumables.php' => 'Consumables',
            'processes.php'   => 'Process Library',
            'bins.php'        => 'BIN Master',
            'racks.php'       => 'Rack Master',
            'fg_racks.php'    => 'FG Rack Master',
            'tools.php'       => 'Tools & Jigs',
        ],
        'BOM & Orders' => [
            'bom.php'          => 'Customer BOM',
            'bom_ecn.php'      => 'BOM ECN Revisions',
            'customer_pos.php' => 'Customer POs',
        ],
        'RM Store' => [
            'inward.php'            => 'Material Inward',
            'grn.php'               => 'GRN',
            'putaway.php'           => 'Rack Put-away',
            'rm_issue.php'          => 'Material Issue (FIFO)',
            'stock_ledger.php'      => 'Stock Ledger (FIFO)',
            'customer_rm_stock.php' => 'Customer RM Stock',
            'component_stock.php'   => 'Component Stock',
            'consumable_stock.php'  => 'Consumable Stock',
            'material_return.php'   => 'Material Return (MRN)',
            'rm_rgp.php'            => 'RM RGP (Returnable)',
            'rm_nrgp.php'           => 'RM NRGP (Non-Returnable)',
        ],
        'Production' => [
            'rm_requisition.php' => 'RM Requisition',
            'serial_print.php'   => 'Serial Print',
            'smt_floor1.php'     => 'SMT Floor 1',
            'mi_floor2.php'      => 'MI Floor 2',
            'mes_station.php'    => 'Production Station',
            'rework.php'         => 'Rework & Rejection',
        ],
        'Quality' => [
            'bom_qc.php'         => 'BOM QC Approval',
            'iqc.php'            => 'IQC Inspection',
            'batch_barcodes.php' => 'Batch Barcodes',
            'pdi.php'            => 'PDI Inspection',
        ],
        'Packing & FG' => [
            'packing.php'      => 'Packing Station',
            'bin_tracking.php' => 'BIN Tracking',
            'fg_store.php'     => 'FG Store (Racks)',
        ],
        'Dispatch' => [
            'delivery_challan.php' => 'Delivery Challan (DC)',
            'rgp.php'              => 'RGP (Returnable)',
            'nrgp.php'             => 'NRGP (Non-Returnable)',
        ],
        'Reports & MIS' => [
            'customer_stock_report.php' => 'Customer Stock Ledger',
            'production_yield.php'      => 'Daily Production Yield',
            'process_loss_report.php'   => 'Process Loss & Scrap',
            'rgp_register.php'          => 'RGP Overdue Register',
        ],
        'Settings' => [
            'users.php' => 'Users & Roles (RBAC)',
        ],
    ];
}

function viros_can_access(string $pageFile): bool
{
    $role = trim((string)($_SESSION['user_role'] ?? ''));
    if (stripos($role, 'admin') !== false) {
        return true;
    }

    $allowed = $_SESSION['allowed_pages'] ?? null;
    if (!is_array($allowed)) {
        // Legacy account without explicit allowed_pages configured yet -> allow dashboard only until Admin assigns pages
        return $pageFile === 'dashboard.php';
    }
    if (in_array('*', $allowed, true)) {
        return true;
    }
    $aliases = [
        'bom_form.php' => ['bom.php', 'bom_ecn.php'],
    ];
    if (isset($aliases[$pageFile])) {
        foreach ($aliases[$pageFile] as $parent) {
            if (in_array($parent, $allowed, true)) {
                return true;
            }
        }
    }
    return in_array($pageFile, $allowed, true);
}

function viros_can_access_any(array $pages): bool
{
    foreach ($pages as $p) {
        if (viros_can_access($p)) {
            return true;
        }
    }
    return false;
}

function viros_first_allowed_page(): string
{
    foreach (viros_get_page_groups() as $pages) {
        foreach ($pages as $file => $label) {
            if (viros_can_access($file)) {
                return $file;
            }
        }
    }
    return 'dashboard.php';
}
