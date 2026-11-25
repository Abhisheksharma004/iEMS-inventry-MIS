<!-- PCB Manufacturing ERP Sidebar -->
<aside class="erp-sidebar collapsed" id="erpSidebar">
    <!-- Top Company Brand / Logo -->
    <div class="sidebar-top-brand">
        <a href="dashboard.php" class="sidebar-brand-link" title="PCB Manufacturing ERP">
            <img src="viros_images/viros_logo.png" alt="Integral EMS Logo" class="sidebar-company-logo">
            <span class="company-name">PCB ERP</span>
        </a>
    </div>

    <ul class="sidebar-menu">
        <!-- 1. Dashboard -->
        <li class="menu-item">
            <a href="dashboard.php" class="menu-link <?= ($page_title === 'Home') ? 'active' : '' ?>" title="Dashboard">
                <div class="menu-link-left">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path>
                        <polyline points="9 22 9 12 15 12 15 22"></polyline>
                    </svg>
                    <span>Dashboard</span>
                </div>
            </a>
        </li>

        <!-- 2. Masters (Simple & Above Inventory) -->
        <li class="menu-item" id="mastersMenu">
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
                <li>
                    <a href="#customers" class="submenu-link">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                            <circle cx="9" cy="7" r="4"></circle>
                        </svg>
                        <span>Customers</span>
                    </a>
                </li>
                <li>
                    <a href="#suppliers" class="submenu-link">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                            <circle cx="12" cy="7" r="4"></circle>
                        </svg>
                        <span>Suppliers</span>
                    </a>
                </li>
                <li>
                    <a href="#pcb-items" class="submenu-link">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <rect x="4" y="4" width="16" height="16" rx="2"></rect>
                            <rect x="9" y="9" width="6" height="6"></rect>
                        </svg>
                        <span>PCB Items</span>
                    </a>
                </li>
                <li>
                    <a href="#raw-materials" class="submenu-link">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <rect x="2" y="7" width="20" height="14" rx="2"></rect>
                            <path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"></path>
                        </svg>
                        <span>Raw Materials</span>
                    </a>
                </li>
                <li>
                    <a href="#process-stages" class="submenu-link">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="18" cy="5" r="3"></circle>
                            <circle cx="6" cy="12" r="3"></circle>
                            <circle cx="18" cy="19" r="3"></circle>
                            <line x1="8.59" y1="13.51" x2="15.42" y2="17.49"></line>
                            <line x1="15.41" y1="6.51" x2="8.59" y2="10.49"></line>
                        </svg>
                        <span>Process Stages</span>
                    </a>
                </li>
                <li>
                    <a href="#machines" class="submenu-link">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <rect x="2" y="3" width="20" height="14" rx="2"></rect>
                            <line x1="8" y1="21" x2="16" y2="21"></line>
                            <line x1="12" y1="17" x2="12" y2="21"></line>
                        </svg>
                        <span>Machines</span>
                    </a>
                </li>
            </ul>
        </li>

        <!-- 3. Inventory -->
        <li class="menu-item" id="inventoryMenu">
            <div class="menu-link" onclick="toggleSubmenu('inventoryMenu')" title="Inventory">
                <div class="menu-link-left">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path>
                        <polyline points="3.27 6.96 12 12.01 20.73 6.96"></polyline>
                        <line x1="12" y1="22.08" x2="12" y2="12"></line>
                    </svg>
                    <span>Inventory</span>
                </div>
                <svg class="menu-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <polyline points="9 18 15 12 9 6"></polyline>
                </svg>
            </div>
            <ul class="submenu">
                <li class="submenu-header"><span>Inventory</span></li>
                <li>
                    <a href="#material-inward" class="submenu-link">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M12 2v10"></path>
                            <path d="M17 7l-5 5-5-5"></path>
                            <path d="M4 14v4a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-4"></path>
                        </svg>
                        <span>Material Inward (GRN)</span>
                    </a>
                </li>
                <li>
                    <a href="#stock-ledger" class="submenu-link">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="21 8 21 21 3 21 3 8"></polyline>
                            <rect x="1" y="3" width="22" height="5"></rect>
                            <line x1="10" y1="12" x2="14" y2="12"></line>
                        </svg>
                        <span>Stock Ledger</span>
                    </a>
                </li>
                <li>
                    <a href="#dispatch" class="submenu-link">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <rect x="1" y="3" width="15" height="13"></rect>
                            <polygon points="16 8 20 8 23 11 23 16 16 16 8"></polygon>
                            <circle cx="5.5" cy="18.5" r="2.5"></circle>
                            <circle cx="18.5" cy="18.5" r="2.5"></circle>
                        </svg>
                        <span>Dispatch</span>
                    </a>
                </li>
            </ul>
        </li>

        <!-- 4. Sales -->
        <li class="menu-item" id="salesMenu">
            <div class="menu-link" onclick="toggleSubmenu('salesMenu')" title="Sales">
                <div class="menu-link-left">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                        <polyline points="14 2 14 8 20 8"></polyline>
                        <line x1="16" y1="13" x2="8" y2="13"></line>
                        <line x1="16" y1="17" x2="8" y2="17"></line>
                    </svg>
                    <span>Sales</span>
                </div>
                <svg class="menu-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <polyline points="9 18 15 12 9 6"></polyline>
                </svg>
            </div>
            <ul class="submenu">
                <li class="submenu-header"><span>Sales</span></li>
                <li>
                    <a href="#quotations" class="submenu-link">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <line x1="12" y1="1" x2="12" y2="23"></line>
                            <path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"></path>
                        </svg>
                        <span>Quotations</span>
                    </a>
                </li>
                <li>
                    <a href="#customer-orders" class="submenu-link">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <rect x="2" y="5" width="20" height="14" rx="2"></rect>
                            <line x1="2" y1="10" x2="22" y2="10"></line>
                        </svg>
                        <span>Customer Orders</span>
                    </a>
                </li>
            </ul>
        </li>

        <!-- 5. CAM / Engineering -->
        <li class="menu-item" id="camMenu">
            <div class="menu-link" onclick="toggleSubmenu('camMenu')" title="CAM &amp; Engineering">
                <div class="menu-link-left">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <rect x="4" y="4" width="16" height="16" rx="2"></rect>
                        <rect x="9" y="9" width="6" height="6"></rect>
                        <line x1="9" y1="1" x2="9" y2="4"></line>
                        <line x1="15" y1="1" x2="15" y2="4"></line>
                        <line x1="9" y1="20" x2="9" y2="23"></line>
                        <line x1="15" y1="20" x2="15" y2="23"></line>
                        <line x1="20" y1="9" x2="23" y2="9"></line>
                        <line x1="20" y1="14" x2="23" y2="14"></line>
                        <line x1="1" y1="9" x2="4" y2="9"></line>
                        <line x1="1" y1="14" x2="4" y2="14"></line>
                    </svg>
                    <span>CAM / Engineering</span>
                </div>
                <svg class="menu-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <polyline points="9 18 15 12 9 6"></polyline>
                </svg>
            </div>
            <ul class="submenu">
                <li class="submenu-header"><span>CAM / Engineering</span></li>
                <li>
                    <a href="#gerber-files" class="submenu-link">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polygon points="12 2 2 7 12 12 22 7 12 2"></polygon>
                            <polyline points="2 17 12 22 22 17"></polyline>
                            <polyline points="2 12 12 17 22 12"></polyline>
                        </svg>
                        <span>Gerber Files</span>
                    </a>
                </li>
                <li>
                    <a href="#layer-stackup" class="submenu-link">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <line x1="2" y1="6" x2="22" y2="6"></line>
                            <line x1="2" y1="12" x2="22" y2="12"></line>
                            <line x1="2" y1="18" x2="22" y2="18"></line>
                        </svg>
                        <span>Layer Stackup</span>
                    </a>
                </li>
                <li>
                    <a href="#pcba-bom" class="submenu-link">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <line x1="8" y1="6" x2="21" y2="6"></line>
                            <line x1="8" y1="12" x2="21" y2="12"></line>
                            <line x1="8" y1="18" x2="21" y2="18"></line>
                            <polyline points="3 6 4 7 6 5"></polyline>
                            <polyline points="3 12 4 13 6 11"></polyline>
                            <polyline points="3 18 4 19 6 17"></polyline>
                        </svg>
                        <span>BOM</span>
                    </a>
                </li>
            </ul>
        </li>

        <!-- 6. Production -->
        <li class="menu-item" id="mesMenu">
            <div class="menu-link" onclick="toggleSubmenu('mesMenu')" title="Production">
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
                <li>
                    <a href="#job-travelers" class="submenu-link">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"></path>
                            <rect x="8" y="2" width="8" height="4" rx="1" ry="1"></rect>
                        </svg>
                        <span>Job Travelers</span>
                    </a>
                </li>
                <li>
                    <a href="#shop-floor-wip" class="submenu-link">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="22 12 18 12 15 21 9 3 6 12 2 12"></polyline>
                        </svg>
                        <span>Work In Progress (WIP)</span>
                    </a>
                </li>
            </ul>
        </li>

        <!-- 7. Quality & Testing -->
        <li class="menu-item" id="qualityMenu">
            <div class="menu-link" onclick="toggleSubmenu('qualityMenu')" title="Quality">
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
                <li>
                    <a href="#inspections" class="submenu-link">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="9 11 12 14 22 4"></polyline>
                            <path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"></path>
                        </svg>
                        <span>Inspections (QC)</span>
                    </a>
                </li>
                <li>
                    <a href="#e-testing" class="submenu-link">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"></polygon>
                        </svg>
                        <span>E-Testing</span>
                    </a>
                </li>
                <li>
                    <a href="#defects-scrap" class="submenu-link">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="12" cy="12" r="10"></circle>
                            <line x1="15" y1="9" x2="9" y2="15"></line>
                            <line x1="9" y1="9" x2="15" y2="15"></line>
                        </svg>
                        <span>Defects &amp; Scrap</span>
                    </a>
                </li>
            </ul>
        </li>

        <!-- 8. Reports -->
        <li class="menu-item" id="reportsMenu">
            <div class="menu-link" onclick="toggleSubmenu('reportsMenu')" title="Reports">
                <div class="menu-link-left">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <line x1="18" y1="20" x2="18" y2="10"></line>
                        <line x1="12" y1="20" x2="12" y2="4"></line>
                        <line x1="6" y1="20" x2="6" y2="14"></line>
                    </svg>
                    <span>Reports</span>
                </div>
                <svg class="menu-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <polyline points="9 18 15 12 9 6"></polyline>
                </svg>
            </div>
            <ul class="submenu">
                <li class="submenu-header"><span>Reports</span></li>
                <li>
                    <a href="#production-yield" class="submenu-link">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="23 6 13.5 15.5 8.5 10.5 1 18"></polyline>
                            <polyline points="17 6 23 6 23 12"></polyline>
                        </svg>
                        <span>Production Yield</span>
                    </a>
                </li>
                <li>
                    <a href="#daily-summary" class="submenu-link">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="12" cy="12" r="10"></circle>
                            <polyline points="12 6 12 12 14 10"></polyline>
                        </svg>
                        <span>Daily Summary</span>
                    </a>
                </li>
            </ul>
        </li>

        <!-- 9. Settings -->
        <li class="menu-item" id="adminMenu">
            <div class="menu-link" onclick="toggleSubmenu('adminMenu')" title="Settings">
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
                <li>
                    <a href="#users" class="submenu-link">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                            <circle cx="9" cy="7" r="4"></circle>
                        </svg>
                        <span>Users &amp; Roles</span>
                    </a>
                </li>
                <li>
                    <a href="#system-settings" class="submenu-link">
                        <svg class="submenu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="12" cy="12" r="3"></circle>
                            <path d="M12 1v4M12 19v4M4.22 4.22l2.83 2.83M16.95 16.95l2.83 2.83M1 12h4M19 12h4M4.22 19.78l2.83-2.83M16.95 7.05l2.83-2.83"></path>
                        </svg>
                        <span>System Setup</span>
                    </a>
                </li>
            </ul>
        </li>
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
