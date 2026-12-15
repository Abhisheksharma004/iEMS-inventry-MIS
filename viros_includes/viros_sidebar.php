<?php
/**
 * PCB Manufacturing Job Work ERP + MES Integration
 * Main Sidebar Navigation Component
 * File: viros_includes/viros_sidebar.php
 */
require_once __DIR__ . '/viros_rbac.php';
$page_title = $page_title ?? '';
?>
<!-- PCB Manufacturing Job Work ERP + MES Sidebar -->
<aside class="erp-sidebar collapsed" id="erpSidebar">
    <!-- Top Company Brand / Logo -->
    <div class="sidebar-top-brand">
        <a href="dashboard.php" class="sidebar-brand-link" title="PCB Job Work ERP + MES">
            <img src="viros_images/viros_logo.png" alt="Integral EMS Logo" class="sidebar-company-logo">
            <span class="company-name">PCB ERP</span>
        </a>
    </div>

    <ul class="sidebar-menu">
        <!-- 1. Dashboard -->
        <li class="menu-item">
            <a href="dashboard.php" class="menu-link <?= ($page_title === 'Home' || $page_title === 'Dashboard') ? 'active' : '' ?>" title="Dashboard">
                <div class="menu-link-left">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path>
                        <polyline points="9 22 9 12 15 12 15 22"></polyline>
                    </svg>
                    <span>Dashboard</span>
                </div>
            </a>
        </li>

        <!-- 2. Masters (Foundation & Above Inventory) -->
        <?php if (viros_can_access_any(['customers.php','parts.php','consumables.php','processes.php','bins.php','racks.php','fg_racks.php','tools.php'])): ?>
        <li class="menu-item <?= in_array($page_title, ['Customers', 'Part Master', 'Items', 'Process Library', 'BIN Master', 'Rack Master', 'FG Rack Master', 'Tools & Jigs']) ? 'open' : '' ?>" id="mastersMenu">
            <div class="menu-link" onclick="toggleSubmenu('mastersMenu')" title="Masters">
                <div class="menu-link-left">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <polygon points="12 2 2 7 12 12 22 7 12 2"></polygon>
                        <polyline points="2 17 12 22 22 17"></polyline>
                        <polyline points="2 12 12 17 22 12"></polyline>
                    </svg>
                    <span>Masters</span>
                </div>
                <svg class="menu-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <polyline points="9 18 15 12 9 6"></polyline>
                </svg>
            </div>
            <ul class="submenu">
                <li class="submenu-header"><span>Masters</span></li>
                <?php if (viros_can_access('customers.php')): ?>
                <li>
                    <a href="customers.php" class="submenu-link <?= ($page_title === 'Customers') ? 'active' : '' ?>">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                            <circle cx="9" cy="7" r="4"></circle>
                        </svg>
                        <span>Customer / Supplier</span>
                    </a>
                </li>
                <?php endif; ?>
                <?php if (viros_can_access('parts.php')): ?>
                <li>
                    <a href="parts.php" class="submenu-link <?= ($page_title === 'Part Master') ? 'active' : '' ?>">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <rect x="4" y="4" width="16" height="16" rx="2"></rect>
                            <rect x="9" y="9" width="6" height="6"></rect>
                            <line x1="9" y1="1" x2="9" y2="4"></line>
                            <line x1="15" y1="1" x2="15" y2="4"></line>
                        </svg>
                        <span>Part Master</span>
                    </a>
                </li>
                <?php endif; ?>
                <?php if (viros_can_access('consumables.php')): ?>
                <li>
                    <a href="consumables.php" class="submenu-link <?= ($page_title === 'Items') ? 'active' : '' ?>">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M10 2v7.31"></path>
                            <path d="M14 9.3V2"></path>
                            <path d="M8.5 2h7"></path>
                            <path d="M14 9.3a6.5 6.5 0 1 1-4 0"></path>
                        </svg>
                        <span>Items</span>
                    </a>
                </li>
                <?php endif; ?>
                <?php if (viros_can_access('processes.php')): ?>
                <li>
                    <a href="processes.php" class="submenu-link <?= ($page_title === 'Process Library') ? 'active' : '' ?>">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="18" cy="5" r="3"></circle>
                            <circle cx="6" cy="12" r="3"></circle>
                            <circle cx="18" cy="19" r="3"></circle>
                            <line x1="8.59" y1="13.51" x2="15.42" y2="17.49"></line>
                            <line x1="15.41" y1="6.51" x2="8.59" y2="10.49"></line>
                        </svg>
                        <span>Process Library</span>
                    </a>
                </li>
                <?php endif; ?>
                <?php if (viros_can_access('bins.php')): ?>
                <li>
                    <a href="bins.php" class="submenu-link <?= ($page_title === 'BIN Master') ? 'active' : '' ?>">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <rect x="2" y="7" width="20" height="14" rx="2"></rect>
                            <path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"></path>
                        </svg>
                        <span>BIN Master</span>
                    </a>
                </li>
                <?php endif; ?>
                <?php if (viros_can_access('racks.php')): ?>
                <li>
                    <a href="racks.php" class="submenu-link <?= ($page_title === 'Rack Master') ? 'active' : '' ?>">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <rect x="3" y="3" width="18" height="18" rx="2"></rect>
                            <line x1="3" y1="9" x2="21" y2="9"></line>
                            <line x1="3" y1="15" x2="21" y2="15"></line>
                        </svg>
                        <span>RM Rack Master</span>
                    </a>
                </li>
                <?php endif; ?>
                <?php if (viros_can_access('fg_racks.php')): ?>
                <li>
                    <a href="fg_racks.php" class="submenu-link <?= ($page_title === 'FG Rack Master') ? 'active' : '' ?>">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <rect x="3" y="3" width="18" height="18" rx="2"></rect>
                            <line x1="3" y1="9" x2="21" y2="9"></line>
                            <line x1="3" y1="15" x2="21" y2="15"></line>
                        </svg>
                        <span>FG Rack Master</span>
                    </a>
                </li>
                <?php endif; ?>
                <?php if (viros_can_access('tools.php')): ?>
                <li>
                    <a href="tools.php" class="submenu-link <?= ($page_title === 'Tools & Jigs') ? 'active' : '' ?>">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"></path>
                        </svg>
                        <span>Tools &amp; Jigs</span>
                    </a>
                </li>
                <?php endif; ?>
            </ul>
        </li>
        <?php endif; ?>

        <!-- 3. BOM & Orders (Customer Requirements & Revisions) -->
        <?php if (viros_can_access_any(['bom.php','bom_ecn.php','customer_pos.php'])): ?>
        <li class="menu-item <?= in_array($page_title, ['BOM & ECN', 'BOM ECN', 'Customer POs']) ? 'open' : '' ?>" id="ordersMenu">
            <div class="menu-link" onclick="toggleSubmenu('ordersMenu')" title="BOM &amp; Orders">
                <div class="menu-link-left">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                        <polyline points="14 2 14 8 20 8"></polyline>
                        <line x1="16" y1="13" x2="8" y2="13"></line>
                        <line x1="16" y1="17" x2="8" y2="17"></line>
                    </svg>
                    <span>BOM &amp; Orders</span>
                </div>
                <svg class="menu-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <polyline points="9 18 15 12 9 6"></polyline>
                </svg>
            </div>
            <ul class="submenu">
                <li class="submenu-header"><span>BOM &amp; Orders</span></li>
                <?php if (viros_can_access('bom.php')): ?>
                <li>
                    <a href="bom.php" class="submenu-link <?= ($page_title === 'BOM & ECN') ? 'active' : '' ?>">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <line x1="8" y1="6" x2="21" y2="6"></line>
                            <line x1="8" y1="12" x2="21" y2="12"></line>
                            <line x1="8" y1="18" x2="21" y2="18"></line>
                            <polyline points="3 6 4 7 6 5"></polyline>
                            <polyline points="3 12 4 13 6 11"></polyline>
                            <polyline points="3 18 4 19 6 17"></polyline>
                        </svg>
                        <span>Customer BOM</span>
                    </a>
                </li>
                <?php endif; ?>
                <?php if (viros_can_access('bom_ecn.php')): ?>
                <li>
                    <a href="bom_ecn.php" class="submenu-link <?= ($page_title === 'BOM ECN') ? 'active' : '' ?>">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M12 20h9"></path>
                            <path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"></path>
                        </svg>
                        <span>ECN</span>
                    </a>
                </li>
                <?php endif; ?>
                <?php if (viros_can_access('customer_pos.php')): ?>
                <li>
                    <a href="customer_pos.php" class="submenu-link <?= ($page_title === 'Customer POs') ? 'active' : '' ?>">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <rect x="2" y="5" width="20" height="14" rx="2"></rect>
                            <line x1="2" y1="10" x2="22" y2="10"></line>
                        </svg>
                        <span>Customer POs</span>
                    </a>
                </li>
                <?php endif; ?>
            </ul>
        </li>
        <?php endif; ?>

        <!-- 4. Inventory & RM Store (Customer-locked & FIFO) -->
        <?php if (viros_can_access_any(['inward.php','grn.php','putaway.php','rm_issue.php','stock_ledger.php','customer_rm_stock.php','component_stock.php','consumable_stock.php','material_return.php','rm_rgp.php','rm_nrgp.php'])): ?>
        <li class="menu-item <?= in_array($page_title, ['Material Inward', 'GRN', 'Rack Put-away', 'Material Issue', 'Stock Ledger', 'Customer RM Stock', 'Component Stock', 'Consumable Stock', 'Material Return', 'RM RGP', 'RM NRGP']) ? 'open' : '' ?>" id="inventoryMenu">
            <div class="menu-link" onclick="toggleSubmenu('inventoryMenu')" title="RM Store">
                <div class="menu-link-left">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path>
                        <polyline points="3.27 6.96 12 12.01 20.73 6.96"></polyline>
                        <line x1="12" y1="22.08" x2="12" y2="12"></line>
                    </svg>
                    <span>RM Store</span>
                </div>
                <svg class="menu-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <polyline points="9 18 15 12 9 6"></polyline>
                </svg>
            </div>
            <ul class="submenu">
                <li class="submenu-header"><span>RM Store</span></li>
                <?php if (viros_can_access('inward.php')): ?>
                <li>
                    <a href="inward.php" class="submenu-link <?= ($page_title === 'Material Inward') ? 'active' : '' ?>">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                            <polyline points="17 8 12 3 7 8"></polyline>
                            <line x1="12" y1="3" x2="12" y2="15"></line>
                        </svg>
                        <span>Material Inward</span>
                    </a>
                </li>
                <?php endif; ?>
                <?php if (viros_can_access('grn.php')): ?>
                <li>
                    <a href="grn.php" class="submenu-link <?= ($page_title === 'GRN') ? 'active' : '' ?>">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                            <polyline points="14 2 14 8 20 8"></polyline>
                            <line x1="9" y1="15" x2="15" y2="15"></line>
                        </svg>
                        <span>GRN</span>
                    </a>
                </li>
                <?php endif; ?>
                <?php if (viros_can_access('putaway.php')): ?>
                <li>
                    <a href="putaway.php" class="submenu-link <?= ($page_title === 'Rack Put-away') ? 'active' : '' ?>">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <rect x="3" y="3" width="18" height="18" rx="2"></rect>
                            <line x1="3" y1="9" x2="21" y2="9"></line>
                            <line x1="3" y1="15" x2="21" y2="15"></line>
                        </svg>
                        <span>Rack Put-away</span>
                    </a>
                </li>
                <?php endif; ?>
                <?php if (viros_can_access('rm_issue.php')): ?>
                <li>
                    <a href="rm_issue.php" class="submenu-link <?= ($page_title === 'Material Issue') ? 'active' : '' ?>">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M5 12h14"></path>
                            <polyline points="12 5 19 12 12 19"></polyline>
                        </svg>
                        <span>Material Issue (FIFO)</span>
                    </a>
                </li>
                <?php endif; ?>
                <?php if (viros_can_access('stock_ledger.php')): ?>
                <li>
                    <a href="stock_ledger.php" class="submenu-link <?= ($page_title === 'Stock Ledger') ? 'active' : '' ?>">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="21 8 21 21 3 21 3 8"></polyline>
                            <rect x="1" y="3" width="22" height="5"></rect>
                            <line x1="10" y1="12" x2="14" y2="12"></line>
                        </svg>
                        <span>Stock Ledger (FIFO)</span>
                    </a>
                </li>
                <?php endif; ?>
                <?php if (viros_can_access('customer_rm_stock.php')): ?>
                <li>
                    <a href="customer_rm_stock.php" class="submenu-link <?= ($page_title === 'Customer RM Stock') ? 'active' : '' ?>">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                            <circle cx="12" cy="7" r="4"></circle>
                        </svg>
                        <span>Customer RM Stock</span>
                    </a>
                </li>
                <?php endif; ?>
                <?php if (viros_can_access('component_stock.php')): ?>
                <li>
                    <a href="component_stock.php" class="submenu-link <?= ($page_title === 'Component Stock') ? 'active' : '' ?>">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <rect x="4" y="4" width="16" height="16" rx="2"></rect>
                            <rect x="9" y="9" width="6" height="6"></rect>
                            <line x1="9" y1="1" x2="9" y2="4"></line>
                            <line x1="15" y1="1" x2="15" y2="4"></line>
                            <line x1="9" y1="20" x2="9" y2="23"></line>
                            <line x1="15" y1="20" x2="15" y2="23"></line>
                        </svg>
                        <span>Component Stock</span>
                    </a>
                </li>
                <?php endif; ?>
                <?php if (viros_can_access('consumable_stock.php')): ?>
                <li>
                    <a href="consumable_stock.php" class="submenu-link <?= ($page_title === 'Consumable Stock') ? 'active' : '' ?>">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M10 2v7.31"></path>
                            <path d="M14 9.3V2"></path>
                            <path d="M8.5 2h7"></path>
                            <path d="M14 9.3a6.5 6.5 0 1 1-4 0"></path>
                        </svg>
                        <span>Consumable Stock</span>
                    </a>
                </li>
                <?php endif; ?>
                <?php if (viros_can_access('material_return.php')): ?>
                <li>
                    <a href="material_return.php" class="submenu-link <?= ($page_title === 'Material Return') ? 'active' : '' ?>">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="1 4 1 10 7 10"></polyline>
                            <path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"></path>
                        </svg>
                        <span>Material Return (MRN)</span>
                    </a>
                </li>
                <?php endif; ?>
                <?php if (viros_can_access('rm_rgp.php')): ?>
                <li>
                    <a href="rm_rgp.php" class="submenu-link <?= ($page_title === 'RM RGP') ? 'active' : '' ?>">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="17 1 21 5 17 9"></polyline>
                            <path d="M3 11V9a4 4 0 0 1 4-4h14"></path>
                            <polyline points="7 23 3 19 7 15"></polyline>
                            <path d="M21 13v2a4 4 0 0 1-4 4H3"></path>
                        </svg>
                        <span>RM RGP</span>
                    </a>
                </li>
                <?php endif; ?>
                <?php if (viros_can_access('rm_nrgp.php')): ?>
                <li>
                    <a href="rm_nrgp.php" class="submenu-link <?= ($page_title === 'RM NRGP') ? 'active' : '' ?>">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <line x1="5" y1="12" x2="19" y2="12"></line>
                            <polyline points="12 5 19 12 12 19"></polyline>
                        </svg>
                        <span>RM NRGP</span>
                    </a>
                </li>
                <?php endif; ?>
            </ul>
        </li>
        <?php endif; ?>

        <!-- 5. Production & Floor Tracking (MES Integration) -->
        <?php if (viros_can_access_any(['rm_requisition.php','serial_print.php','smt_floor1.php','mi_floor2.php','mes_station.php','rework.php'])): ?>
        <li class="menu-item <?= in_array($page_title, ['RM Requisition', 'Serial Print', 'SMT Floor 1', 'MI Floor 2', 'Production Station', 'Rework & Rejection']) ? 'open' : '' ?>" id="productionMenu">
            <div class="menu-link" onclick="toggleSubmenu('productionMenu')" title="Production">
                <div class="menu-link-left">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M2 20h20"></path>
                        <path d="M5 20V8l5 4V8l5 4V4h5v16"></path>
                    </svg>
                    <span>Production</span>
                </div>
                <svg class="menu-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <polyline points="9 18 15 12 9 6"></polyline>
                </svg>
            </div>
            <ul class="submenu">
                <li class="submenu-header"><span>Production</span></li>
                <?php if (viros_can_access('rm_requisition.php')): ?>
                <li>
                    <a href="rm_requisition.php" class="submenu-link <?= ($page_title === 'RM Requisition') ? 'active' : '' ?>">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"></path>
                            <rect x="8" y="2" width="8" height="4" rx="1" ry="1"></rect>
                        </svg>
                        <span>RM Requisition</span>
                    </a>
                </li>
                <?php endif; ?>
                <?php if (viros_can_access('serial_print.php')): ?>
                <li>
                    <a href="serial_print.php" class="submenu-link <?= ($page_title === 'Serial Print') ? 'active' : '' ?>">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="6 9 6 2 18 2 18 9"></polyline>
                            <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path>
                            <rect x="6" y="14" width="12" height="8"></rect>
                        </svg>
                        <span>Serial Print</span>
                    </a>
                </li>
                <?php endif; ?>
                <?php if (viros_can_access('smt_floor1.php')): ?>
                <li>
                    <a href="smt_floor1.php" class="submenu-link <?= ($page_title === 'SMT Floor 1') ? 'active' : '' ?>">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <rect x="4" y="4" width="16" height="16" rx="2"></rect>
                            <line x1="4" y1="12" x2="20" y2="12"></line>
                        </svg>
                        <span>SMT Floor 1</span>
                    </a>
                </li>
                <?php endif; ?>
                <?php if (viros_can_access('mi_floor2.php')): ?>
                <li>
                    <a href="mi_floor2.php" class="submenu-link <?= ($page_title === 'MI Floor 2') ? 'active' : '' ?>">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polygon points="12 2 2 7 12 12 22 7 12 2"></polygon>
                            <polyline points="2 17 12 22 22 17"></polyline>
                        </svg>
                        <span>MI Floor 2</span>
                    </a>
                </li>
                <?php endif; ?>
                <?php if (viros_can_access('mes_station.php')): ?>
                <li>
                    <a href="mes_station.php" class="submenu-link <?= ($page_title === 'Production Station') ? 'active' : '' ?>">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path>
                            <circle cx="12" cy="12" r="3"></circle>
                        </svg>
                        <span>Production Station</span>
                    </a>
                </li>
                <?php endif; ?>
                <?php if (viros_can_access('rework.php')): ?>
                <li>
                    <a href="rework.php" class="submenu-link <?= ($page_title === 'Rework & Rejection') ? 'active' : '' ?>">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="12" cy="12" r="10"></circle>
                            <line x1="15" y1="9" x2="9" y2="15"></line>
                            <line x1="9" y1="9" x2="15" y2="15"></line>
                        </svg>
                        <span>Rework &amp; Rejections</span>
                    </a>
                </li>
                <?php endif; ?>
            </ul>
        </li>
        <?php endif; ?>

        <!-- 6. Quality Control (BOM QC, IQC & PDI) -->
        <?php if (viros_can_access_any(['bom_qc.php','iqc.php','batch_barcodes.php','pdi.php'])): ?>
        <li class="menu-item <?= in_array($page_title, ['BOM QC Approval', 'IQC Inspection', 'Batch Barcodes', 'PDI Inspection']) ? 'open' : '' ?>" id="qualityMenu">
            <div class="menu-link" onclick="toggleSubmenu('qualityMenu')" title="Quality Control">
                <div class="menu-link-left">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>
                        <polyline points="9 12 11 14 15 10"></polyline>
                    </svg>
                    <span>Quality</span>
                </div>
                <svg class="menu-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <polyline points="9 18 15 12 9 6"></polyline>
                </svg>
            </div>
            <ul class="submenu">
                <li class="submenu-header"><span>Quality</span></li>
                <?php if (viros_can_access('bom_qc.php')): ?>
                <li>
                    <a href="bom_qc.php" class="submenu-link <?= ($page_title === 'BOM QC Approval') ? 'active' : '' ?>">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="9 11 12 14 22 4"></polyline>
                            <path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"></path>
                        </svg>
                        <span>BOM QC Approval</span>
                    </a>
                </li>
                <?php endif; ?>
                <?php if (viros_can_access('iqc.php')): ?>
                <li>
                    <a href="iqc.php" class="submenu-link <?= ($page_title === 'IQC Inspection') ? 'active' : '' ?>">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="9 11 12 14 22 4"></polyline>
                            <path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"></path>
                        </svg>
                        <span>IQC Inspection</span>
                    </a>
                </li>
                <?php endif; ?>
                <?php if (viros_can_access('batch_barcodes.php')): ?>
                <li>
                    <a href="batch_barcodes.php" class="submenu-link <?= ($page_title === 'Batch Barcodes') ? 'active' : '' ?>">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <line x1="3" y1="5" x2="3" y2="19"></line>
                            <line x1="7" y1="5" x2="7" y2="19"></line>
                            <line x1="11" y1="5" x2="11" y2="19"></line>
                            <line x1="15" y1="5" x2="15" y2="19"></line>
                            <line x1="19" y1="5" x2="19" y2="19"></line>
                            <line x1="21" y1="5" x2="21" y2="19"></line>
                        </svg>
                        <span>Batch Barcodes</span>
                    </a>
                </li>
                <?php endif; ?>
                <?php if (viros_can_access('pdi.php')): ?>
                <li>
                    <a href="pdi.php" class="submenu-link <?= ($page_title === 'PDI Inspection') ? 'active' : '' ?>">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>
                            <polyline points="9 12 11 14 15 10"></polyline>
                        </svg>
                        <span>PDI (QC)</span>
                    </a>
                </li>
                <?php endif; ?>
            </ul>
        </li>
        <?php endif; ?>

        <!-- 7. Packing & FG Store -->
        <?php if (viros_can_access_any(['packing.php','bin_tracking.php','fg_store.php'])): ?>
        <li class="menu-item <?= in_array($page_title, ['Packing Station', 'BIN Tracking', 'FG Store']) ? 'open' : '' ?>" id="packingMenu">
            <div class="menu-link" onclick="toggleSubmenu('packingMenu')" title="Packing &amp; FG Store">
                <div class="menu-link-left">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path>
                        <polyline points="7.5 4.21 12 6.81 16.5 4.21"></polyline>
                        <polyline points="7.5 19.79 7.5 14.6 3 12"></polyline>
                        <polyline points="21 12 16.5 14.6 16.5 19.79"></polyline>
                        <polyline points="3.27 6.96 12 12.01 20.73 6.96"></polyline>
                        <line x1="12" y1="22.08" x2="12" y2="12"></line>
                    </svg>
                    <span>Packing &amp; FG</span>
                </div>
                <svg class="menu-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <polyline points="9 18 15 12 9 6"></polyline>
                </svg>
            </div>
            <ul class="submenu">
                <li class="submenu-header"><span>Packing &amp; FG</span></li>
                <?php if (viros_can_access('packing.php')): ?>
                <li>
                    <a href="packing.php" class="submenu-link <?= ($page_title === 'Packing Station') ? 'active' : '' ?>">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <rect x="1" y="3" width="15" height="13"></rect>
                            <polygon points="16 8 20 8 23 11 23 16 16 16 8"></polygon>
                        </svg>
                        <span>Packing Station</span>
                    </a>
                </li>
                <?php endif; ?>
                <?php if (viros_can_access('bin_tracking.php')): ?>
                <li>
                    <a href="bin_tracking.php" class="submenu-link <?= ($page_title === 'BIN Tracking') ? 'active' : '' ?>">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <rect x="3" y="3" width="7" height="7"></rect>
                            <rect x="14" y="3" width="7" height="7"></rect>
                            <rect x="14" y="14" width="7" height="7"></rect>
                            <rect x="3" y="14" width="7" height="7"></rect>
                        </svg>
                        <span>BIN Tracking</span>
                    </a>
                </li>
                <?php endif; ?>
                <?php if (viros_can_access('fg_store.php')): ?>
                <li>
                    <a href="fg_store.php" class="submenu-link <?= ($page_title === 'FG Store') ? 'active' : '' ?>">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <rect x="2" y="3" width="20" height="14" rx="2"></rect>
                            <line x1="8" y1="21" x2="16" y2="21"></line>
                            <line x1="12" y1="17" x2="12" y2="21"></line>
                        </svg>
                        <span>FG Store</span>
                    </a>
                </li>
                <?php endif; ?>
            </ul>
        </li>
        <?php endif; ?>

        <!-- 7. Dispatch & Gate Pass -->
        <?php if (viros_can_access_any(['delivery_challan.php','rgp.php','nrgp.php'])): ?>
        <li class="menu-item <?= in_array($page_title, ['Delivery Challan', 'Returnable Gate Pass', 'Non-Returnable Gate Pass']) ? 'open' : '' ?>" id="dispatchMenu">
            <div class="menu-link" onclick="toggleSubmenu('dispatchMenu')" title="Dispatch &amp; Gate Pass">
                <div class="menu-link-left">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <rect x="1" y="3" width="15" height="13"></rect>
                        <polygon points="16 8 20 8 23 11 23 16 16 16 8"></polygon>
                        <circle cx="5.5" cy="18.5" r="2.5"></circle>
                        <circle cx="18.5" cy="18.5" r="2.5"></circle>
                    </svg>
                    <span>Dispatch</span>
                </div>
                <svg class="menu-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <polyline points="9 18 15 12 9 6"></polyline>
                </svg>
            </div>
            <ul class="submenu">
                <li class="submenu-header"><span>Dispatch &amp; Gate Pass</span></li>
                <?php if (viros_can_access('delivery_challan.php')): ?>
                <li>
                    <a href="delivery_challan.php" class="submenu-link <?= ($page_title === 'Delivery Challan') ? 'active' : '' ?>">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                            <polyline points="14 2 14 8 20 8"></polyline>
                            <line x1="16" y1="13" x2="8" y2="13"></line>
                        </svg>
                        <span>Delivery Challan</span>
                    </a>
                </li>
                <?php endif; ?>
                <?php if (viros_can_access('rgp.php')): ?>
                <li>
                    <a href="rgp.php" class="submenu-link <?= ($page_title === 'Returnable Gate Pass') ? 'active' : '' ?>">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="17 1 21 5 17 9"></polyline>
                            <path d="M3 11V9a4 4 0 0 1 4-4h14"></path>
                            <polyline points="7 23 3 19 7 15"></polyline>
                            <path d="M21 13v2a4 4 0 0 1-4 4H3"></path>
                        </svg>
                        <span>RGP</span>
                    </a>
                </li>
                <?php endif; ?>
                <?php if (viros_can_access('nrgp.php')): ?>
                <li>
                    <a href="nrgp.php" class="submenu-link <?= ($page_title === 'Non-Returnable Gate Pass') ? 'active' : '' ?>">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <line x1="5" y1="12" x2="19" y2="12"></line>
                            <polyline points="12 5 19 12 12 19"></polyline>
                        </svg>
                        <span>NRGP</span>
                    </a>
                </li>
                <?php endif; ?>
            </ul>
        </li>
        <?php endif; ?>

        <!-- 8. Reports & Analytics -->
        <?php if (viros_can_access_any(['customer_stock_report.php','production_yield.php','process_loss_report.php','rgp_register.php'])): ?>
        <li class="menu-item <?= in_array($page_title, ['Customer Stock Report', 'Production Yield', 'Process Loss', 'RGP Register']) ? 'open' : '' ?>" id="reportsMenu">
            <div class="menu-link" onclick="toggleSubmenu('reportsMenu')" title="Reports &amp; MIS">
                <div class="menu-link-left">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <line x1="18" y1="20" x2="18" y2="10"></line>
                        <line x1="12" y1="20" x2="12" y2="4"></line>
                        <line x1="6" y1="20" x2="6" y2="14"></line>
                    </svg>
                    <span>Reports &amp; MIS</span>
                </div>
                <svg class="menu-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <polyline points="9 18 15 12 9 6"></polyline>
                </svg>
            </div>
            <ul class="submenu">
                <li class="submenu-header"><span>Reports &amp; MIS</span></li>
                <?php if (viros_can_access('customer_stock_report.php')): ?>
                <li>
                    <a href="customer_stock_report.php" class="submenu-link <?= ($page_title === 'Customer Stock Report') ? 'active' : '' ?>">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="22 12 18 12 15 21 9 3 6 12 2 12"></polyline>
                        </svg>
                        <span>Customer Stock Ledger</span>
                    </a>
                </li>
                <?php endif; ?>
                <?php if (viros_can_access('production_yield.php')): ?>
                <li>
                    <a href="production_yield.php" class="submenu-link <?= ($page_title === 'Production Yield') ? 'active' : '' ?>">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="23 6 13.5 15.5 8.5 10.5 1 18"></polyline>
                            <polyline points="17 6 23 6 23 12"></polyline>
                        </svg>
                        <span>Daily Production Yield</span>
                    </a>
                </li>
                <?php endif; ?>
                <?php if (viros_can_access('process_loss_report.php')): ?>
                <li>
                    <a href="process_loss_report.php" class="submenu-link <?= ($page_title === 'Process Loss') ? 'active' : '' ?>">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="12" cy="12" r="10"></circle>
                            <line x1="12" y1="8" x2="12" y2="12"></line>
                            <line x1="12" y1="16" x2="12.01" y2="16"></line>
                        </svg>
                        <span>Process Loss &amp; Scrap</span>
                    </a>
                </li>
                <?php endif; ?>
                <?php if (viros_can_access('rgp_register.php')): ?>
                <li>
                    <a href="rgp_register.php" class="submenu-link <?= ($page_title === 'RGP Register') ? 'active' : '' ?>">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="12" cy="12" r="10"></circle>
                            <polyline points="12 6 12 12 14 10"></polyline>
                        </svg>
                        <span>RGP Overdue Register</span>
                    </a>
                </li>
                <?php endif; ?>
            </ul>
        </li>
        <?php endif; ?>

        <!-- 9. Settings & Administration -->
        <?php if (viros_can_access_any(['users.php'])): ?>
        <li class="menu-item <?= in_array($page_title, ['Users & Roles']) ? 'open' : '' ?>" id="adminMenu">
            <div class="menu-link" onclick="toggleSubmenu('adminMenu')" title="Settings &amp; Administration">
                <div class="menu-link-left">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="12" cy="12" r="3"></circle>
                        <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"></path>
                    </svg>
                    <span>Settings</span>
                </div>
                <svg class="menu-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <polyline points="9 18 15 12 9 6"></polyline>
                </svg>
            </div>
            <ul class="submenu">
                <li class="submenu-header"><span>Settings</span></li>
                <?php if (viros_can_access('users.php')): ?>
                <li>
                    <a href="users.php" class="submenu-link <?= ($page_title === 'Users & Roles') ? 'active' : '' ?>">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                            <circle cx="9" cy="7" r="4"></circle>
                        </svg>
                        <span>Users &amp; Roles</span>
                    </a>
                </li>
                <?php endif; ?>
            </ul>
        </li>
        <?php endif; ?>
    </ul>

    <!-- Collapse / Expand Toggle Button at Bottom of Sidebar -->
    <div class="sidebar-bottom-collapse">
        <button type="button" class="sidebar-bottom-toggle-btn" id="sidebarToggleBtn" aria-label="Toggle Sidebar" title="Collapse / Expand Sidebar (Ctrl + B)">
            <svg class="collapse-icon-expanded" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <polyline points="15 18 9 12 15 6"></polyline>
            </svg>
            <svg class="collapse-icon-collapsed" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <polyline points="9 18 15 12 9 6"></polyline>
            </svg>
            <span class="collapse-btn-text">Collapse</span>
        </button>
    </div>
</aside>
