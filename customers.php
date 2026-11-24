<?php
$page_title = "Customers";
$extra_css = ['viros_css/viros_customers.css'];
$extra_js  = ['viros_js/viros_customers.js'];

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
                    <span class="cust-breadcrumb-current">Customers</span>
                    <span class="cust-badge-count">128 Records</span>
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

                    <button type="button" class="cust-btn cust-btn-secondary" title="Export customer records" onclick="showToast('Customer records exported to CSV', 'info');">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                            <polyline points="7 10 12 15 17 10"></polyline>
                            <line x1="12" y1="15" x2="12" y2="3"></line>
                        </svg>
                        <span>Export</span>
                    </button>

                    <button type="button" class="cust-btn cust-btn-secondary" id="openImportBtn" title="Import customer records">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                            <polyline points="17 8 12 3 7 8"></polyline>
                            <line x1="12" y1="3" x2="12" y2="15"></line>
                        </svg>
                        <span>Import</span>
                    </button>

                    <button type="button" class="cust-btn cust-btn-primary" id="openAddCustomerBtn">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                            <line x1="12" y1="5" x2="12" y2="19"></line>
                            <line x1="5" y1="12" x2="19" y2="12"></line>
                        </svg>
                        <span>Add Customer</span>
                    </button>
                </div>
            </div>

            <!-- 2. KPI Summary Ribbon -->
            <div class="cust-stats-grid">
                <!-- Total Customers -->
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Total Customers</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value">128</span>
                            <span class="cust-stat-badge badge-neutral">Accounts</span>
                        </div>
                    </div>
                    <div class="cust-stat-icon-wrap">
                        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                            <circle cx="9" cy="7" r="4"></circle>
                            <path d="M23 21v-2a4 4 0 0 0-3-3.87"></path>
                            <path d="M16 3.13a4 4 0 0 1 0 7.75"></path>
                        </svg>
                    </div>
                </div>

                <!-- Active Accounts -->
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">Active Accounts</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value">119</span>
                            <span class="cust-stat-badge badge-up">93% Active</span>
                        </div>
                    </div>
                    <div class="cust-stat-icon-wrap">
                        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path>
                            <polyline points="22 4 12 14.01 9 11.01"></polyline>
                        </svg>
                    </div>
                </div>

                <!-- New This Month -->
                <div class="cust-stat-card">
                    <div class="cust-stat-info">
                        <span class="cust-stat-label">New This Month</span>
                        <div class="cust-stat-val-row">
                            <span class="cust-stat-value">+12</span>
                            <span class="cust-stat-badge badge-up">+18% MoM</span>
                        </div>
                    </div>
                    <div class="cust-stat-icon-wrap">
                        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="23 6 13.5 15.5 8.5 10.5 1 18"></polyline>
                            <polyline points="17 6 23 6 23 12"></polyline>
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
                        <input type="text" class="cust-search-input" id="customerSearchInput" placeholder="Search customer, code, GSTIN, phone...">
                    </div>

                    <select class="cust-filter-select" id="groupFilter" aria-label="Filter by Group">
                        <option value="">All Groups</option>
                        <option value="commercial">Commercial</option>
                        <option value="enterprise">Enterprise</option>
                        <option value="oem">OEM</option>
                        <option value="wholesale">Wholesale</option>
                        <option value="retail">Retail</option>
                        <option value="export">Export</option>
                        <option value="government">Government</option>
                    </select>

                    <select class="cust-filter-select" id="statusFilter" aria-label="Filter by Status">
                        <option value="">All Statuses</option>
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                        <option value="on-hold">On Hold</option>
                    </select>
                </div>

                <div class="cust-filter-right">
                    <select class="cust-filter-select" id="pageSizeSelect" aria-label="Entries to show">
                        <option value="10" selected>Show 10</option>
                        <option value="25">Show 25</option>
                        <option value="50">Show 50</option>
                        <option value="100">Show 100</option>
                        <option value="500">Show 500</option>
                        <option value="1000">Show 1000</option>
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

            <!-- 4. Bulk Actions Floating Bar (Conditional) -->
            <div class="cust-bulk-bar" id="bulkActionBar">
                <div class="cust-bulk-left">
                    <span class="cust-bulk-count"><span id="selectedCount">0</span> Selected</span>
                    <span id="bulkFilterMsg">Select bulk action to apply</span>
                </div>
                <div class="cust-bulk-actions">
                    <button type="button" class="cust-bulk-btn" id="bulkMarkActiveBtn">Mark Active</button>
                    <button type="button" class="cust-bulk-btn" id="bulkExportBtn">Export Statement</button>
                    <button type="button" class="cust-bulk-btn btn-danger-soft" id="bulkDeleteBtn">Delete</button>
                    <button type="button" class="cust-bulk-btn" id="clearBulkBtn">Cancel</button>
                </div>
            </div>

            <!-- 5. High-Density Data Grid Table -->
            <div class="cust-table-card">
                <div class="cust-table-responsive">
                    <table class="cust-table">
                        <thead>
                            <tr>
                                <th style="width: 36px; text-align: center;">
                                    <input type="checkbox" class="cust-checkbox" id="selectAllCustomers" aria-label="Select all rows">
                                </th>
                                <th style="width: 38px; text-align: center;">#</th>
                                <th class="sortable">Customer Code</th>
                                <th class="sortable">Company / Customer Name</th>
                                <th>Contact Person</th>
                                <th>Phone &amp; Email</th>
                                <th>Territory</th>
                                <th>GSTIN</th>
                                <th>Status</th>
                                <th style="text-align: right; width: 80px;">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="customersTableBody">
                            <!-- Customer 1 -->
                            <tr data-status="active" data-group="commercial">
                                <td style="text-align: center;">
                                    <input type="checkbox" class="cust-checkbox cust-row-checkbox">
                                </td>
                                <td class="cust-row-num" style="text-align: center; color: #64748b; font-size: 11px; font-weight: 500;">-</td>
                                <td><span class="cust-code-text">CUST2026001</span></td>
                                <td>
                                    <a href="#view" class="cust-company-name">Apex Industrial Solutions Pvt Ltd</a>
                                    <div class="cust-group-text">Commercial</div>
                                </td>
                                <td>
                                    <span class="cust-contact-person" style="font-weight: 500;">Rajesh Singhal</span>
                                    <div style="font-size: 11px; color: #64748b;">Director Operations</div>
                                </td>
                                <td>
                                    <div class="cust-phone" style="font-family: monospace; font-size: 11.5px;">+91 98230 11223</div>
                                    <div class="cust-email" style="font-size: 11px; color: #64748b;">rajesh@apexind.com</div>
                                </td>
                                <td><span class="cust-territory">Pune, Maharashtra</span></td>
                                <td><span class="cust-gstin" style="font-family: monospace; font-size: 11px;">27AAACA1234A1Z5</span></td>
                                <td>
                                    <span class="cust-badge badge-active">
                                        <span class="cust-badge-dot"></span> Active
                                    </span>
                                </td>
                                <td style="text-align: right;">
                                    <div class="cust-actions-cell" style="justify-content: flex-end;">
                                        <button type="button" class="cust-row-btn btn-view-customer" title="Quick View">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                                <circle cx="12" cy="12" r="3"></circle>
                                            </svg>
                                        </button>
                                        <button type="button" class="cust-row-btn btn-edit-customer" title="Edit Customer">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path>
                                                <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path>
                                            </svg>
                                        </button>
                                        <button type="button" class="cust-row-btn btn-delete btn-delete-customer" title="Delete">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <polyline points="3 6 5 6 21 6"></polyline>
                                                <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
                                            </svg>
                                        </button>
                                    </div>
                                </td>
                            </tr>

                            <!-- Customer 2 -->
                            <tr data-status="active" data-group="enterprise">
                                <td style="text-align: center;">
                                    <input type="checkbox" class="cust-checkbox cust-row-checkbox">
                                </td>
                                <td class="cust-row-num" style="text-align: center; color: #64748b; font-size: 11px; font-weight: 500;">-</td>
                                <td><span class="cust-code-text">CUST2026002</span></td>
                                <td>
                                    <a href="#view" class="cust-company-name">Tata Motors Vendor Division</a>
                                    <div class="cust-group-text">Enterprise</div>
                                </td>
                                <td>
                                    <span class="cust-contact-person" style="font-weight: 500;">Neha Kulkarni</span>
                                    <div style="font-size: 11px; color: #64748b;">VP Procurement</div>
                                </td>
                                <td>
                                    <div class="cust-phone" style="font-family: monospace; font-size: 11.5px;">+91 97654 33210</div>
                                    <div class="cust-email" style="font-size: 11px; color: #64748b;">neha.k@tatamotors.com</div>
                                </td>
                                <td><span class="cust-territory">Mumbai, Maharashtra</span></td>
                                <td><span class="cust-gstin" style="font-family: monospace; font-size: 11px;">27AABCT9988B1Z2</span></td>
                                <td>
                                    <span class="cust-badge badge-active">
                                        <span class="cust-badge-dot"></span> Active
                                    </span>
                                </td>
                                <td style="text-align: right;">
                                    <div class="cust-actions-cell" style="justify-content: flex-end;">
                                        <button type="button" class="cust-row-btn btn-view-customer" title="Quick View">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                                        </button>
                                        <button type="button" class="cust-row-btn btn-edit-customer" title="Edit Customer">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg>
                                        </button>
                                        <button type="button" class="cust-row-btn btn-delete btn-delete-customer" title="Delete">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg>
                                        </button>
                                    </div>
                                </td>
                            </tr>

                            <!-- Customer 3 -->
                            <tr data-status="active" data-group="government">
                                <td style="text-align: center;">
                                    <input type="checkbox" class="cust-checkbox cust-row-checkbox">
                                </td>
                                <td class="cust-row-num" style="text-align: center; color: #64748b; font-size: 11px; font-weight: 500;">-</td>
                                <td><span class="cust-code-text">CUST2026003</span></td>
                                <td>
                                    <a href="#view" class="cust-company-name">Bharat Electronics Systems</a>
                                    <div class="cust-group-text">Government</div>
                                </td>
                                <td>
                                    <span class="cust-contact-person" style="font-weight: 500;">Col. R. Verma</span>
                                    <div style="font-size: 11px; color: #64748b;">General Manager SCM</div>
                                </td>
                                <td>
                                    <div class="cust-phone" style="font-family: monospace; font-size: 11.5px;">+91 94480 88219</div>
                                    <div class="cust-email" style="font-size: 11px; color: #64748b;">purchase@bel.gov.in</div>
                                </td>
                                <td><span class="cust-territory">Bengaluru, Karnataka</span></td>
                                <td><span class="cust-gstin" style="font-family: monospace; font-size: 11px;">29AAACB4455C1Z9</span></td>
                                <td>
                                    <span class="cust-badge badge-active">
                                        <span class="cust-badge-dot"></span> Active
                                    </span>
                                </td>
                                <td style="text-align: right;">
                                    <div class="cust-actions-cell" style="justify-content: flex-end;">
                                        <button type="button" class="cust-row-btn btn-view-customer" title="Quick View">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                                        </button>
                                        <button type="button" class="cust-row-btn btn-edit-customer" title="Edit Customer">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg>
                                        </button>
                                        <button type="button" class="cust-row-btn btn-delete btn-delete-customer" title="Delete">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg>
                                        </button>
                                    </div>
                                </td>
                            </tr>

                            <!-- Customer 4 -->
                            <tr data-status="active" data-group="oem">
                                <td style="text-align: center;">
                                    <input type="checkbox" class="cust-checkbox cust-row-checkbox">
                                </td>
                                <td class="cust-row-num" style="text-align: center; color: #64748b; font-size: 11px; font-weight: 500;">-</td>
                                <td><span class="cust-code-text">CUST2026004</span></td>
                                <td>
                                    <a href="#view" class="cust-company-name">Zenith Automation &amp; Drives</a>
                                    <div class="cust-group-text">OEM</div>
                                </td>
                                <td>
                                    <span class="cust-contact-person" style="font-weight: 500;">Amit Trivedi</span>
                                    <div style="font-size: 11px; color: #64748b;">Managing Director</div>
                                </td>
                                <td>
                                    <div class="cust-phone" style="font-family: monospace; font-size: 11.5px;">+91 98980 44551</div>
                                    <div class="cust-email" style="font-size: 11px; color: #64748b;">amit@zenithauto.in</div>
                                </td>
                                <td><span class="cust-territory">Ahmedabad, Gujarat</span></td>
                                <td><span class="cust-gstin" style="font-family: monospace; font-size: 11px;">24AABCZ7788D1Z4</span></td>
                                <td>
                                    <span class="cust-badge badge-active">
                                        <span class="cust-badge-dot"></span> Active
                                    </span>
                                </td>
                                <td style="text-align: right;">
                                    <div class="cust-actions-cell" style="justify-content: flex-end;">
                                        <button type="button" class="cust-row-btn btn-view-customer" title="Quick View">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                                        </button>
                                        <button type="button" class="cust-row-btn btn-edit-customer" title="Edit Customer">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg>
                                        </button>
                                        <button type="button" class="cust-row-btn btn-delete btn-delete-customer" title="Delete">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg>
                                        </button>
                                    </div>
                                </td>
                            </tr>

                            <!-- Customer 5 -->
                            <tr data-status="active" data-group="commercial">
                                <td style="text-align: center;">
                                    <input type="checkbox" class="cust-checkbox cust-row-checkbox">
                                </td>
                                <td class="cust-row-num" style="text-align: center; color: #64748b; font-size: 11px; font-weight: 500;">-</td>
                                <td><span class="cust-code-text">CUST2026005</span></td>
                                <td>
                                    <a href="#view" class="cust-company-name">Delta Electro Systems LLP</a>
                                    <div class="cust-group-text">Commercial</div>
                                </td>
                                <td>
                                    <span class="cust-contact-person" style="font-weight: 500;">S. Ramanathan</span>
                                    <div style="font-size: 11px; color: #64748b;">Chief Engineer</div>
                                </td>
                                <td>
                                    <div class="cust-phone" style="font-family: monospace; font-size: 11.5px;">+91 94440 22334</div>
                                    <div class="cust-email" style="font-size: 11px; color: #64748b;">s.ram@deltaelectro.com</div>
                                </td>
                                <td><span class="cust-territory">Chennai, Tamil Nadu</span></td>
                                <td><span class="cust-gstin" style="font-family: monospace; font-size: 11px;">33AABCD6622E1Z8</span></td>
                                <td>
                                    <span class="cust-badge badge-active">
                                        <span class="cust-badge-dot"></span> Active
                                    </span>
                                </td>
                                <td style="text-align: right;">
                                    <div class="cust-actions-cell" style="justify-content: flex-end;">
                                        <button type="button" class="cust-row-btn btn-view-customer" title="Quick View">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                                        </button>
                                        <button type="button" class="cust-row-btn btn-edit-customer" title="Edit Customer">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg>
                                        </button>
                                        <button type="button" class="cust-row-btn btn-delete btn-delete-customer" title="Delete">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg>
                                        </button>
                                    </div>
                                </td>
                            </tr>

                            <!-- Customer 6 -->
                            <tr data-status="on-hold" data-group="wholesale">
                                <td style="text-align: center;">
                                    <input type="checkbox" class="cust-checkbox cust-row-checkbox">
                                </td>
                                <td class="cust-row-num" style="text-align: center; color: #64748b; font-size: 11px; font-weight: 500;">-</td>
                                <td><span class="cust-code-text">CUST2026006</span></td>
                                <td>
                                    <a href="#view" class="cust-company-name">Mehta &amp; Sons Precision Tools</a>
                                    <div class="cust-group-text">Wholesale</div>
                                </td>
                                <td>
                                    <span class="cust-contact-person" style="font-weight: 500;">Jayesh Mehta</span>
                                    <div style="font-size: 11px; color: #64748b;">Partner</div>
                                </td>
                                <td>
                                    <div class="cust-phone" style="font-family: monospace; font-size: 11.5px;">+91 98251 77889</div>
                                    <div class="cust-email" style="font-size: 11px; color: #64748b;">jayesh@mehtatools.com</div>
                                </td>
                                <td><span class="cust-territory">Rajkot, Gujarat</span></td>
                                <td><span class="cust-gstin" style="font-family: monospace; font-size: 11px;">24AABCM3311F1Z1</span></td>
                                <td>
                                    <span class="cust-badge badge-hold">
                                        <span class="cust-badge-dot"></span> On Hold
                                    </span>
                                </td>
                                <td style="text-align: right;">
                                    <div class="cust-actions-cell" style="justify-content: flex-end;">
                                        <button type="button" class="cust-row-btn btn-view-customer" title="Quick View">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                                        </button>
                                        <button type="button" class="cust-row-btn btn-edit-customer" title="Edit Customer">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg>
                                        </button>
                                        <button type="button" class="cust-row-btn btn-delete btn-delete-customer" title="Delete">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg>
                                        </button>
                                    </div>
                                </td>
                            </tr>

                            <!-- Customer 7 -->
                            <tr data-status="active" data-group="enterprise">
                                <td style="text-align: center;">
                                    <input type="checkbox" class="cust-checkbox cust-row-checkbox">
                                </td>
                                <td class="cust-row-num" style="text-align: center; color: #64748b; font-size: 11px; font-weight: 500;">-</td>
                                <td><span class="cust-code-text">CUST2026007</span></td>
                                <td>
                                    <a href="#view" class="cust-company-name">Reliance Polychem Industrial</a>
                                    <div class="cust-group-text">Enterprise</div>
                                </td>
                                <td>
                                    <span class="cust-contact-person" style="font-weight: 500;">Priya Sharma</span>
                                    <div style="font-size: 11px; color: #64748b;">Head - Vendor Mgmt</div>
                                </td>
                                <td>
                                    <div class="cust-phone" style="font-family: monospace; font-size: 11.5px;">+91 99102 99881</div>
                                    <div class="cust-email" style="font-size: 11px; color: #64748b;">priya.s@relpolychem.com</div>
                                </td>
                                <td><span class="cust-territory">Gurugram, Haryana</span></td>
                                <td><span class="cust-gstin" style="font-family: monospace; font-size: 11px;">06AABCR1122G1Z0</span></td>
                                <td>
                                    <span class="cust-badge badge-active">
                                        <span class="cust-badge-dot"></span> Active
                                    </span>
                                </td>
                                <td style="text-align: right;">
                                    <div class="cust-actions-cell" style="justify-content: flex-end;">
                                        <button type="button" class="cust-row-btn btn-view-customer" title="Quick View">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                                        </button>
                                        <button type="button" class="cust-row-btn btn-edit-customer" title="Edit Customer">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg>
                                        </button>
                                        <button type="button" class="cust-row-btn btn-delete btn-delete-customer" title="Delete">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg>
                                        </button>
                                    </div>
                                </td>
                            </tr>

                            <!-- Customer 8 -->
                            <tr data-status="active" data-group="export">
                                <td style="text-align: center;">
                                    <input type="checkbox" class="cust-checkbox cust-row-checkbox">
                                </td>
                                <td class="cust-row-num" style="text-align: center; color: #64748b; font-size: 11px; font-weight: 500;">-</td>
                                <td><span class="cust-code-text">CUST2026008</span></td>
                                <td>
                                    <a href="#view" class="cust-company-name">Orion Global Exports Inc.</a>
                                    <div class="cust-group-text">Export</div>
                                </td>
                                <td>
                                    <span class="cust-contact-person" style="font-weight: 500;">David Miller</span>
                                    <div style="font-size: 11px; color: #64748b;">Regional Buyer</div>
                                </td>
                                <td>
                                    <div class="cust-phone" style="font-family: monospace; font-size: 11.5px;">+1 415 889 0122</div>
                                    <div class="cust-email" style="font-size: 11px; color: #64748b;">d.miller@orionexport.com</div>
                                </td>
                                <td><span class="cust-territory">Noida SEZ, UP</span></td>
                                <td><span class="cust-gstin" style="font-family: monospace; font-size: 11px;">09AABCO8899H1Z3</span></td>
                                <td>
                                    <span class="cust-badge badge-active">
                                        <span class="cust-badge-dot"></span> Active
                                    </span>
                                </td>
                                <td style="text-align: right;">
                                    <div class="cust-actions-cell" style="justify-content: flex-end;">
                                        <button type="button" class="cust-row-btn btn-view-customer" title="Quick View">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                                        </button>
                                        <button type="button" class="cust-row-btn btn-edit-customer" title="Edit Customer">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg>
                                        </button>
                                        <button type="button" class="cust-row-btn btn-delete btn-delete-customer" title="Delete">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg>
                                        </button>
                                    </div>
                                </td>
                            </tr>

                            <!-- Customer 9 -->
                            <tr data-status="inactive" data-group="commercial">
                                <td style="text-align: center;">
                                    <input type="checkbox" class="cust-checkbox cust-row-checkbox">
                                </td>
                                <td class="cust-row-num" style="text-align: center; color: #64748b; font-size: 11px; font-weight: 500;">-</td>
                                <td><span class="cust-code-text">CUST2026009</span></td>
                                <td>
                                    <a href="#view" class="cust-company-name">Vanguard Energy Corp</a>
                                    <div class="cust-group-text">Commercial</div>
                                </td>
                                <td>
                                    <span class="cust-contact-person" style="font-weight: 500;">Sandeep Yadav</span>
                                    <div style="font-size: 11px; color: #64748b;">Plant Head</div>
                                </td>
                                <td>
                                    <div class="cust-phone" style="font-family: monospace; font-size: 11.5px;">+91 98490 55442</div>
                                    <div class="cust-email" style="font-size: 11px; color: #64748b;">sandeep@vanguardcorp.in</div>
                                </td>
                                <td><span class="cust-territory">Hyderabad, Telangana</span></td>
                                <td><span class="cust-gstin" style="font-family: monospace; font-size: 11px;">36AABCV5544J1Z7</span></td>
                                <td>
                                    <span class="cust-badge badge-inactive">
                                        <span class="cust-badge-dot"></span> Inactive
                                    </span>
                                </td>
                                <td style="text-align: right;">
                                    <div class="cust-actions-cell" style="justify-content: flex-end;">
                                        <button type="button" class="cust-row-btn btn-view-customer" title="Quick View">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                                        </button>
                                        <button type="button" class="cust-row-btn btn-edit-customer" title="Edit Customer">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg>
                                        </button>
                                        <button type="button" class="cust-row-btn btn-delete btn-delete-customer" title="Delete">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg>
                                        </button>
                                    </div>
                                </td>
                            </tr>

                            <!-- Customer 10 -->
                            <tr data-status="active" data-group="retail">
                                <td style="text-align: center;">
                                    <input type="checkbox" class="cust-checkbox cust-row-checkbox">
                                </td>
                                <td class="cust-row-num" style="text-align: center; color: #64748b; font-size: 11px; font-weight: 500;">-</td>
                                <td><span class="cust-code-text">CUST2026010</span></td>
                                <td>
                                    <a href="#view" class="cust-company-name">Shree Ganesh Fabricators</a>
                                    <div class="cust-group-text">Retail</div>
                                </td>
                                <td>
                                    <span class="cust-contact-person" style="font-weight: 500;">Manoj Patel</span>
                                    <div style="font-size: 11px; color: #64748b;">Proprietor</div>
                                </td>
                                <td>
                                    <div class="cust-phone" style="font-family: monospace; font-size: 11.5px;">+91 98250 11990</div>
                                    <div class="cust-email" style="font-size: 11px; color: #64748b;">manoj@sgfabricators.com</div>
                                </td>
                                <td><span class="cust-territory">Surat, Gujarat</span></td>
                                <td><span class="cust-gstin" style="font-family: monospace; font-size: 11px;">24AABCS9911K1Z6</span></td>
                                <td>
                                    <span class="cust-badge badge-active">
                                        <span class="cust-badge-dot"></span> Active
                                    </span>
                                </td>
                                <td style="text-align: right;">
                                    <div class="cust-actions-cell" style="justify-content: flex-end;">
                                        <button type="button" class="cust-row-btn btn-view-customer" title="Quick View">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                                        </button>
                                        <button type="button" class="cust-row-btn btn-edit-customer" title="Edit Customer">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg>
                                        </button>
                                        <button type="button" class="cust-row-btn btn-delete btn-delete-customer" title="Delete">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg>
                                        </button>
                                    </div>
                                </td>
                            </tr>

                            <!-- Customer 11 -->
                            <tr data-status="active" data-group="enterprise">
                                <td style="text-align: center;">
                                    <input type="checkbox" class="cust-checkbox cust-row-checkbox">
                                </td>
                                <td class="cust-row-num" style="text-align: center; color: #64748b; font-size: 11px; font-weight: 500;">-</td>
                                <td><span class="cust-code-text">CUST2026011</span></td>
                                <td>
                                    <a href="#view" class="cust-company-name">Godrej Precision Systems Ltd</a>
                                    <div class="cust-group-text">Enterprise</div>
                                </td>
                                <td>
                                    <span class="cust-contact-person" style="font-weight: 500;">Pooja Deshmukh</span>
                                    <div style="font-size: 11px; color: #64748b;">Procurement Officer</div>
                                </td>
                                <td>
                                    <div class="cust-phone" style="font-family: monospace; font-size: 11.5px;">+91 98221 44332</div>
                                    <div class="cust-email" style="font-size: 11px; color: #64748b;">pooja.d@godrejps.com</div>
                                </td>
                                <td><span class="cust-territory">Mumbai, Maharashtra</span></td>
                                <td><span class="cust-gstin" style="font-family: monospace; font-size: 11px;">27AAACG1122D1Z4</span></td>
                                <td>
                                    <span class="cust-badge badge-active">
                                        <span class="cust-badge-dot"></span> Active
                                    </span>
                                </td>
                                <td style="text-align: right;">
                                    <div class="cust-actions-cell" style="justify-content: flex-end;">
                                        <button type="button" class="cust-row-btn btn-view-customer" title="Quick View"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg></button>
                                        <button type="button" class="cust-row-btn btn-edit-customer" title="Edit Customer"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg></button>
                                        <button type="button" class="cust-row-btn btn-delete btn-delete-customer" title="Delete"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg></button>
                                    </div>
                                </td>
                            </tr>

                            <!-- Customer 12 -->
                            <tr data-status="active" data-group="commercial">
                                <td style="text-align: center;">
                                    <input type="checkbox" class="cust-checkbox cust-row-checkbox">
                                </td>
                                <td class="cust-row-num" style="text-align: center; color: #64748b; font-size: 11px; font-weight: 500;">-</td>
                                <td><span class="cust-code-text">CUST2026012</span></td>
                                <td>
                                    <a href="#view" class="cust-company-name">Adani Logistics Hub Ltd</a>
                                    <div class="cust-group-text">Commercial</div>
                                </td>
                                <td>
                                    <span class="cust-contact-person" style="font-weight: 500;">Gautam Shah</span>
                                    <div style="font-size: 11px; color: #64748b;">Logistics Manager</div>
                                </td>
                                <td>
                                    <div class="cust-phone" style="font-family: monospace; font-size: 11.5px;">+91 97234 55667</div>
                                    <div class="cust-email" style="font-size: 11px; color: #64748b;">gautam@adanilogistics.in</div>
                                </td>
                                <td><span class="cust-territory">Ahmedabad, Gujarat</span></td>
                                <td><span class="cust-gstin" style="font-family: monospace; font-size: 11px;">24AAACA3344M1Z8</span></td>
                                <td>
                                    <span class="cust-badge badge-active">
                                        <span class="cust-badge-dot"></span> Active
                                    </span>
                                </td>
                                <td style="text-align: right;">
                                    <div class="cust-actions-cell" style="justify-content: flex-end;">
                                        <button type="button" class="cust-row-btn btn-view-customer" title="Quick View"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg></button>
                                        <button type="button" class="cust-row-btn btn-edit-customer" title="Edit Customer"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg></button>
                                        <button type="button" class="cust-row-btn btn-delete btn-delete-customer" title="Delete"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg></button>
                                    </div>
                                </td>
                            </tr>

                            <!-- Customer 13 -->
                            <tr data-status="active" data-group="wholesale">
                                <td style="text-align: center;">
                                    <input type="checkbox" class="cust-checkbox cust-row-checkbox">
                                </td>
                                <td class="cust-row-num" style="text-align: center; color: #64748b; font-size: 11px; font-weight: 500;">-</td>
                                <td><span class="cust-code-text">CUST2026013</span></td>
                                <td>
                                    <a href="#view" class="cust-company-name">Havells Distribution Centre</a>
                                    <div class="cust-group-text">Wholesale</div>
                                </td>
                                <td>
                                    <span class="cust-contact-person" style="font-weight: 500;">Vivek Aggarwal</span>
                                    <div style="font-size: 11px; color: #64748b;">Regional Distributor</div>
                                </td>
                                <td>
                                    <div class="cust-phone" style="font-family: monospace; font-size: 11.5px;">+91 99100 22334</div>
                                    <div class="cust-email" style="font-size: 11px; color: #64748b;">vivek@havellsdist.com</div>
                                </td>
                                <td><span class="cust-territory">Noida, Uttar Pradesh</span></td>
                                <td><span class="cust-gstin" style="font-family: monospace; font-size: 11px;">09AAACH5566N1Z1</span></td>
                                <td>
                                    <span class="cust-badge badge-active">
                                        <span class="cust-badge-dot"></span> Active
                                    </span>
                                </td>
                                <td style="text-align: right;">
                                    <div class="cust-actions-cell" style="justify-content: flex-end;">
                                        <button type="button" class="cust-row-btn btn-view-customer" title="Quick View"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg></button>
                                        <button type="button" class="cust-row-btn btn-edit-customer" title="Edit Customer"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg></button>
                                        <button type="button" class="cust-row-btn btn-delete btn-delete-customer" title="Delete"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg></button>
                                    </div>
                                </td>
                            </tr>

                            <!-- Customer 14 -->
                            <tr data-status="active" data-group="government">
                                <td style="text-align: center;">
                                    <input type="checkbox" class="cust-checkbox cust-row-checkbox">
                                </td>
                                <td class="cust-row-num" style="text-align: center; color: #64748b; font-size: 11px; font-weight: 500;">-</td>
                                <td><span class="cust-code-text">CUST2026014</span></td>
                                <td>
                                    <a href="#view" class="cust-company-name">BHEL Heavy Electricals Plant</a>
                                    <div class="cust-group-text">Government</div>
                                </td>
                                <td>
                                    <span class="cust-contact-person" style="font-weight: 500;">Er. Sunil Dwivedi</span>
                                    <div style="font-size: 11px; color: #64748b;">Chief Procurement Officer</div>
                                </td>
                                <td>
                                    <div class="cust-phone" style="font-family: monospace; font-size: 11.5px;">+91 94250 88771</div>
                                    <div class="cust-email" style="font-size: 11px; color: #64748b;">sdwivedi@bhel.in</div>
                                </td>
                                <td><span class="cust-territory">Bhopal, Madhya Pradesh</span></td>
                                <td><span class="cust-gstin" style="font-family: monospace; font-size: 11px;">23AAACB7788P1Z3</span></td>
                                <td>
                                    <span class="cust-badge badge-active">
                                        <span class="cust-badge-dot"></span> Active
                                    </span>
                                </td>
                                <td style="text-align: right;">
                                    <div class="cust-actions-cell" style="justify-content: flex-end;">
                                        <button type="button" class="cust-row-btn btn-view-customer" title="Quick View"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg></button>
                                        <button type="button" class="cust-row-btn btn-edit-customer" title="Edit Customer"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg></button>
                                        <button type="button" class="cust-row-btn btn-delete btn-delete-customer" title="Delete"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg></button>
                                    </div>
                                </td>
                            </tr>

                            <!-- Customer 15 -->
                            <tr data-status="active" data-group="oem">
                                <td style="text-align: center;">
                                    <input type="checkbox" class="cust-checkbox cust-row-checkbox">
                                </td>
                                <td class="cust-row-num" style="text-align: center; color: #64748b; font-size: 11px; font-weight: 500;">-</td>
                                <td><span class="cust-code-text">CUST2026015</span></td>
                                <td>
                                    <a href="#view" class="cust-company-name">Thermax Boiler Technologies</a>
                                    <div class="cust-group-text">OEM</div>
                                </td>
                                <td>
                                    <span class="cust-contact-person" style="font-weight: 500;">Anand Bapat</span>
                                    <div style="font-size: 11px; color: #64748b;">Plant SCM Head</div>
                                </td>
                                <td>
                                    <div class="cust-phone" style="font-family: monospace; font-size: 11.5px;">+91 98901 33445</div>
                                    <div class="cust-email" style="font-size: 11px; color: #64748b;">anand.b@thermaxglobal.com</div>
                                </td>
                                <td><span class="cust-territory">Pune, Maharashtra</span></td>
                                <td><span class="cust-gstin" style="font-family: monospace; font-size: 11px;">27AAACT9900Q1Z5</span></td>
                                <td>
                                    <span class="cust-badge badge-active">
                                        <span class="cust-badge-dot"></span> Active
                                    </span>
                                </td>
                                <td style="text-align: right;">
                                    <div class="cust-actions-cell" style="justify-content: flex-end;">
                                        <button type="button" class="cust-row-btn btn-view-customer" title="Quick View"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg></button>
                                        <button type="button" class="cust-row-btn btn-edit-customer" title="Edit Customer"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg></button>
                                        <button type="button" class="cust-row-btn btn-delete btn-delete-customer" title="Delete"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg></button>
                                    </div>
                                </td>
                            </tr>

                            <!-- Customer 16 -->
                            <tr data-status="on-hold" data-group="commercial">
                                <td style="text-align: center;">
                                    <input type="checkbox" class="cust-checkbox cust-row-checkbox">
                                </td>
                                <td class="cust-row-num" style="text-align: center; color: #64748b; font-size: 11px; font-weight: 500;">-</td>
                                <td><span class="cust-code-text">CUST2026016</span></td>
                                <td>
                                    <a href="#view" class="cust-company-name">Asian Paints Regional Depot</a>
                                    <div class="cust-group-text">Commercial</div>
                                </td>
                                <td>
                                    <span class="cust-contact-person" style="font-weight: 500;">K. Srinivasan</span>
                                    <div style="font-size: 11px; color: #64748b;">Inventory Manager</div>
                                </td>
                                <td>
                                    <div class="cust-phone" style="font-family: monospace; font-size: 11.5px;">+91 94440 12345</div>
                                    <div class="cust-email" style="font-size: 11px; color: #64748b;">ksrinivas@asianpaints.com</div>
                                </td>
                                <td><span class="cust-territory">Chennai, Tamil Nadu</span></td>
                                <td><span class="cust-gstin" style="font-family: monospace; font-size: 11px;">33AAACA2233R1Z7</span></td>
                                <td>
                                    <span class="cust-badge badge-on-hold">
                                        <span class="cust-badge-dot"></span> On Hold
                                    </span>
                                </td>
                                <td style="text-align: right;">
                                    <div class="cust-actions-cell" style="justify-content: flex-end;">
                                        <button type="button" class="cust-row-btn btn-view-customer" title="Quick View"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg></button>
                                        <button type="button" class="cust-row-btn btn-edit-customer" title="Edit Customer"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg></button>
                                        <button type="button" class="cust-row-btn btn-delete btn-delete-customer" title="Delete"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg></button>
                                    </div>
                                </td>
                            </tr>

                            <!-- Customer 17 -->
                            <tr data-status="active" data-group="wholesale">
                                <td style="text-align: center;">
                                    <input type="checkbox" class="cust-checkbox cust-row-checkbox">
                                </td>
                                <td class="cust-row-num" style="text-align: center; color: #64748b; font-size: 11px; font-weight: 500;">-</td>
                                <td><span class="cust-code-text">CUST2026017</span></td>
                                <td>
                                    <a href="#view" class="cust-company-name">Voltas HVAC Distribution</a>
                                    <div class="cust-group-text">Wholesale</div>
                                </td>
                                <td>
                                    <span class="cust-contact-person" style="font-weight: 500;">P. Venkat Rao</span>
                                    <div style="font-size: 11px; color: #64748b;">Regional Partner</div>
                                </td>
                                <td>
                                    <div class="cust-phone" style="font-family: monospace; font-size: 11.5px;">+91 98480 99887</div>
                                    <div class="cust-email" style="font-size: 11px; color: #64748b;">venkat.rao@voltashvac.in</div>
                                </td>
                                <td><span class="cust-territory">Hyderabad, Telangana</span></td>
                                <td><span class="cust-gstin" style="font-family: monospace; font-size: 11px;">36AAACV4455S1Z9</span></td>
                                <td>
                                    <span class="cust-badge badge-active">
                                        <span class="cust-badge-dot"></span> Active
                                    </span>
                                </td>
                                <td style="text-align: right;">
                                    <div class="cust-actions-cell" style="justify-content: flex-end;">
                                        <button type="button" class="cust-row-btn btn-view-customer" title="Quick View"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg></button>
                                        <button type="button" class="cust-row-btn btn-edit-customer" title="Edit Customer"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg></button>
                                        <button type="button" class="cust-row-btn btn-delete btn-delete-customer" title="Delete"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg></button>
                                    </div>
                                </td>
                            </tr>

                            <!-- Customer 18 -->
                            <tr data-status="active" data-group="government">
                                <td style="text-align: center;">
                                    <input type="checkbox" class="cust-checkbox cust-row-checkbox">
                                </td>
                                <td class="cust-row-num" style="text-align: center; color: #64748b; font-size: 11px; font-weight: 500;">-</td>
                                <td><span class="cust-code-text">CUST2026018</span></td>
                                <td>
                                    <a href="#view" class="cust-company-name">Hindustan Aeronautics Limited</a>
                                    <div class="cust-group-text">Government</div>
                                </td>
                                <td>
                                    <span class="cust-contact-person" style="font-weight: 500;">Wg. Cdr. S. Murthy</span>
                                    <div style="font-size: 11px; color: #64748b;">Chief Liaison Officer</div>
                                </td>
                                <td>
                                    <div class="cust-phone" style="font-family: monospace; font-size: 11.5px;">+91 94481 77665</div>
                                    <div class="cust-email" style="font-size: 11px; color: #64748b;">smurthy@hal-india.co.in</div>
                                </td>
                                <td><span class="cust-territory">Bengaluru, Karnataka</span></td>
                                <td><span class="cust-gstin" style="font-family: monospace; font-size: 11px;">29AAACH6677T1Z2</span></td>
                                <td>
                                    <span class="cust-badge badge-active">
                                        <span class="cust-badge-dot"></span> Active
                                    </span>
                                </td>
                                <td style="text-align: right;">
                                    <div class="cust-actions-cell" style="justify-content: flex-end;">
                                        <button type="button" class="cust-row-btn btn-view-customer" title="Quick View"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg></button>
                                        <button type="button" class="cust-row-btn btn-edit-customer" title="Edit Customer"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg></button>
                                        <button type="button" class="cust-row-btn btn-delete btn-delete-customer" title="Delete"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg></button>
                                    </div>
                                </td>
                            </tr>

                            <!-- Customer 19 -->
                            <tr data-status="inactive" data-group="enterprise">
                                <td style="text-align: center;">
                                    <input type="checkbox" class="cust-checkbox cust-row-checkbox">
                                </td>
                                <td class="cust-row-num" style="text-align: center; color: #64748b; font-size: 11px; font-weight: 500;">-</td>
                                <td><span class="cust-code-text">CUST2026019</span></td>
                                <td>
                                    <a href="#view" class="cust-company-name">Wipro Infrastructure Engineering</a>
                                    <div class="cust-group-text">Enterprise</div>
                                </td>
                                <td>
                                    <span class="cust-contact-person" style="font-weight: 500;">Arjun Menon</span>
                                    <div style="font-size: 11px; color: #64748b;">Hydraulics Division</div>
                                </td>
                                <td>
                                    <div class="cust-phone" style="font-family: monospace; font-size: 11.5px;">+91 99001 88223</div>
                                    <div class="cust-email" style="font-size: 11px; color: #64748b;">arjun.m@wiproinfra.com</div>
                                </td>
                                <td><span class="cust-territory">Bengaluru, Karnataka</span></td>
                                <td><span class="cust-gstin" style="font-family: monospace; font-size: 11px;">29AAACW8899U1Z4</span></td>
                                <td>
                                    <span class="cust-badge badge-inactive">
                                        <span class="cust-badge-dot"></span> Inactive
                                    </span>
                                </td>
                                <td style="text-align: right;">
                                    <div class="cust-actions-cell" style="justify-content: flex-end;">
                                        <button type="button" class="cust-row-btn btn-view-customer" title="Quick View"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg></button>
                                        <button type="button" class="cust-row-btn btn-edit-customer" title="Edit Customer"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg></button>
                                        <button type="button" class="cust-row-btn btn-delete btn-delete-customer" title="Delete"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg></button>
                                    </div>
                                </td>
                            </tr>

                            <!-- Customer 20 -->
                            <tr data-status="active" data-group="oem">
                                <td style="text-align: center;">
                                    <input type="checkbox" class="cust-checkbox cust-row-checkbox">
                                </td>
                                <td class="cust-row-num" style="text-align: center; color: #64748b; font-size: 11px; font-weight: 500;">-</td>
                                <td><span class="cust-code-text">CUST2026020</span></td>
                                <td>
                                    <a href="#view" class="cust-company-name">Kirloskar Oil Engines Ltd</a>
                                    <div class="cust-group-text">OEM</div>
                                </td>
                                <td>
                                    <span class="cust-contact-person" style="font-weight: 500;">Milind Joshi</span>
                                    <div style="font-size: 11px; color: #64748b;">Supply Chain Lead</div>
                                </td>
                                <td>
                                    <div class="cust-phone" style="font-family: monospace; font-size: 11.5px;">+91 98230 77112</div>
                                    <div class="cust-email" style="font-size: 11px; color: #64748b;">milind.j@kirloskar.com</div>
                                </td>
                                <td><span class="cust-territory">Kolhapur, Maharashtra</span></td>
                                <td><span class="cust-gstin" style="font-family: monospace; font-size: 11px;">27AAACK1100V1Z6</span></td>
                                <td>
                                    <span class="cust-badge badge-active">
                                        <span class="cust-badge-dot"></span> Active
                                    </span>
                                </td>
                                <td style="text-align: right;">
                                    <div class="cust-actions-cell" style="justify-content: flex-end;">
                                        <button type="button" class="cust-row-btn btn-view-customer" title="Quick View"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg></button>
                                        <button type="button" class="cust-row-btn btn-edit-customer" title="Edit Customer"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg></button>
                                        <button type="button" class="cust-row-btn btn-delete btn-delete-customer" title="Delete"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg></button>
                                    </div>
                                </td>
                            </tr>

                            <!-- Customer 21 -->
                            <tr data-status="active" data-group="commercial">
                                <td style="text-align: center;">
                                    <input type="checkbox" class="cust-checkbox cust-row-checkbox">
                                </td>
                                <td class="cust-row-num" style="text-align: center; color: #64748b; font-size: 11px; font-weight: 500;">-</td>
                                <td><span class="cust-code-text">CUST2026021</span></td>
                                <td>
                                    <a href="#view" class="cust-company-name">ITC Packaging &amp; Paperboard</a>
                                    <div class="cust-group-text">Commercial</div>
                                </td>
                                <td>
                                    <span class="cust-contact-person" style="font-weight: 500;">Debashis Roy</span>
                                    <div style="font-size: 11px; color: #64748b;">Factory SCM Manager</div>
                                </td>
                                <td>
                                    <div class="cust-phone" style="font-family: monospace; font-size: 11.5px;">+91 98300 44556</div>
                                    <div class="cust-email" style="font-size: 11px; color: #64748b;">debashis.r@itc.in</div>
                                </td>
                                <td><span class="cust-territory">Kolkata, West Bengal</span></td>
                                <td><span class="cust-gstin" style="font-family: monospace; font-size: 11px;">19AAACI3344W1Z8</span></td>
                                <td>
                                    <span class="cust-badge badge-active">
                                        <span class="cust-badge-dot"></span> Active
                                    </span>
                                </td>
                                <td style="text-align: right;">
                                    <div class="cust-actions-cell" style="justify-content: flex-end;">
                                        <button type="button" class="cust-row-btn btn-view-customer" title="Quick View"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg></button>
                                        <button type="button" class="cust-row-btn btn-edit-customer" title="Edit Customer"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg></button>
                                        <button type="button" class="cust-row-btn btn-delete btn-delete-customer" title="Delete"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg></button>
                                    </div>
                                </td>
                            </tr>

                            <!-- Customer 22 -->
                            <tr data-status="active" data-group="oem">
                                <td style="text-align: center;">
                                    <input type="checkbox" class="cust-checkbox cust-row-checkbox">
                                </td>
                                <td class="cust-row-num" style="text-align: center; color: #64748b; font-size: 11px; font-weight: 500;">-</td>
                                <td><span class="cust-code-text">CUST2026022</span></td>
                                <td>
                                    <a href="#view" class="cust-company-name">Bajaj Auto Ancillary Works</a>
                                    <div class="cust-group-text">OEM</div>
                                </td>
                                <td>
                                    <span class="cust-contact-person" style="font-weight: 500;">Pramod Shinde</span>
                                    <div style="font-size: 11px; color: #64748b;">Vendor Development</div>
                                </td>
                                <td>
                                    <div class="cust-phone" style="font-family: monospace; font-size: 11.5px;">+91 98220 55441</div>
                                    <div class="cust-email" style="font-size: 11px; color: #64748b;">pramod.s@bajajauto.co.in</div>
                                </td>
                                <td><span class="cust-territory">Aurangabad, Maharashtra</span></td>
                                <td><span class="cust-gstin" style="font-family: monospace; font-size: 11px;">27AAACB5566X1Z1</span></td>
                                <td>
                                    <span class="cust-badge badge-active">
                                        <span class="cust-badge-dot"></span> Active
                                    </span>
                                </td>
                                <td style="text-align: right;">
                                    <div class="cust-actions-cell" style="justify-content: flex-end;">
                                        <button type="button" class="cust-row-btn btn-view-customer" title="Quick View"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg></button>
                                        <button type="button" class="cust-row-btn btn-edit-customer" title="Edit Customer"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg></button>
                                        <button type="button" class="cust-row-btn btn-delete btn-delete-customer" title="Delete"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg></button>
                                    </div>
                                </td>
                            </tr>

                            <!-- Customer 23 -->
                            <tr data-status="active" data-group="enterprise">
                                <td style="text-align: center;">
                                    <input type="checkbox" class="cust-checkbox cust-row-checkbox">
                                </td>
                                <td class="cust-row-num" style="text-align: center; color: #64748b; font-size: 11px; font-weight: 500;">-</td>
                                <td><span class="cust-code-text">CUST2026023</span></td>
                                <td>
                                    <a href="#view" class="cust-company-name">Jindal Stainless Supply Depot</a>
                                    <div class="cust-group-text">Enterprise</div>
                                </td>
                                <td>
                                    <span class="cust-contact-person" style="font-weight: 500;">Ashok Jindal</span>
                                    <div style="font-size: 11px; color: #64748b;">Commercial VP</div>
                                </td>
                                <td>
                                    <div class="cust-phone" style="font-family: monospace; font-size: 11.5px;">+91 98120 33221</div>
                                    <div class="cust-email" style="font-size: 11px; color: #64748b;">ashok.j@jindalsteel.com</div>
                                </td>
                                <td><span class="cust-territory">Hisar, Haryana</span></td>
                                <td><span class="cust-gstin" style="font-family: monospace; font-size: 11px;">06AAACJ7788Y1Z3</span></td>
                                <td>
                                    <span class="cust-badge badge-active">
                                        <span class="cust-badge-dot"></span> Active
                                    </span>
                                </td>
                                <td style="text-align: right;">
                                    <div class="cust-actions-cell" style="justify-content: flex-end;">
                                        <button type="button" class="cust-row-btn btn-view-customer" title="Quick View"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg></button>
                                        <button type="button" class="cust-row-btn btn-edit-customer" title="Edit Customer"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg></button>
                                        <button type="button" class="cust-row-btn btn-delete btn-delete-customer" title="Delete"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg></button>
                                    </div>
                                </td>
                            </tr>

                            <!-- Customer 24 -->
                            <tr data-status="active" data-group="wholesale">
                                <td style="text-align: center;">
                                    <input type="checkbox" class="cust-checkbox cust-row-checkbox">
                                </td>
                                <td class="cust-row-num" style="text-align: center; color: #64748b; font-size: 11px; font-weight: 500;">-</td>
                                <td><span class="cust-code-text">CUST2026024</span></td>
                                <td>
                                    <a href="#view" class="cust-company-name">Schneider Electric India</a>
                                    <div class="cust-group-text">Wholesale</div>
                                </td>
                                <td>
                                    <span class="cust-contact-person" style="font-weight: 500;">Rohit Sen</span>
                                    <div style="font-size: 11px; color: #64748b;">Distribution Head</div>
                                </td>
                                <td>
                                    <div class="cust-phone" style="font-family: monospace; font-size: 11.5px;">+91 98110 99887</div>
                                    <div class="cust-email" style="font-size: 11px; color: #64748b;">rohit.sen@se.com</div>
                                </td>
                                <td><span class="cust-territory">Gurugram, Haryana</span></td>
                                <td><span class="cust-gstin" style="font-family: monospace; font-size: 11px;">06AAACS9900Z1Z5</span></td>
                                <td>
                                    <span class="cust-badge badge-active">
                                        <span class="cust-badge-dot"></span> Active
                                    </span>
                                </td>
                                <td style="text-align: right;">
                                    <div class="cust-actions-cell" style="justify-content: flex-end;">
                                        <button type="button" class="cust-row-btn btn-view-customer" title="Quick View"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg></button>
                                        <button type="button" class="cust-row-btn btn-edit-customer" title="Edit Customer"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg></button>
                                        <button type="button" class="cust-row-btn btn-delete btn-delete-customer" title="Delete"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg></button>
                                    </div>
                                </td>
                            </tr>

                            <!-- Customer 25 -->
                            <tr data-status="active" data-group="commercial">
                                <td style="text-align: center;">
                                    <input type="checkbox" class="cust-checkbox cust-row-checkbox">
                                </td>
                                <td class="cust-row-num" style="text-align: center; color: #64748b; font-size: 11px; font-weight: 500;">-</td>
                                <td><span class="cust-code-text">CUST2026025</span></td>
                                <td>
                                    <a href="#view" class="cust-company-name">Titan Precision Industries</a>
                                    <div class="cust-group-text">Commercial</div>
                                </td>
                                <td>
                                    <span class="cust-contact-person" style="font-weight: 500;">S. Karthikeyan</span>
                                    <div style="font-size: 11px; color: #64748b;">Plant Director</div>
                                </td>
                                <td>
                                    <div class="cust-phone" style="font-family: monospace; font-size: 11.5px;">+91 94430 77665</div>
                                    <div class="cust-email" style="font-size: 11px; color: #64748b;">karthik@titanprec.co.in</div>
                                </td>
                                <td><span class="cust-territory">Hosur, Tamil Nadu</span></td>
                                <td><span class="cust-gstin" style="font-family: monospace; font-size: 11px;">33AAACT1122A1Z9</span></td>
                                <td>
                                    <span class="cust-badge badge-active">
                                        <span class="cust-badge-dot"></span> Active
                                    </span>
                                </td>
                                <td style="text-align: right;">
                                    <div class="cust-actions-cell" style="justify-content: flex-end;">
                                        <button type="button" class="cust-row-btn btn-view-customer" title="Quick View"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg></button>
                                        <button type="button" class="cust-row-btn btn-edit-customer" title="Edit Customer"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg></button>
                                        <button type="button" class="cust-row-btn btn-delete btn-delete-customer" title="Delete"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg></button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- 6. Table Footer Pagination -->
                <div class="cust-pagination-bar">
                    <span class="cust-page-info" id="custPaginationInfo">Showing 1 to 10 of 25 entries</span>
                    <div class="cust-page-controls" id="custPaginationControls">
                        <!-- Dynamic pagination buttons rendered by viros_customers.js -->
                    </div>
                </div>
            </div>

        </div> <!-- End .cust-page-container -->
    </main>

    <!-- ========================================================================
         7. Slide-over Drawer Modal (Add / Edit Customer Form)
         ======================================================================== -->
    <div class="cust-drawer-overlay" id="customerDrawerOverlay">
        <div class="cust-drawer">
            <!-- Drawer Header -->
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                        <circle cx="9" cy="7" r="4"></circle>
                        <path d="M23 21v-2a4 4 0 0 0-3-3.87"></path>
                        <path d="M16 3.13a4 4 0 0 1 0 7.75"></path>
                    </svg>
                    <span class="cust-drawer-title" id="drawerTitle">New Customer</span>
                </div>
                <button type="button" class="cust-drawer-close" id="closeDrawerBtn" aria-label="Close Drawer">&times;</button>
            </div>

            <!-- Drawer Form Body (Single Unified Form) -->
            <form id="customerForm" class="cust-drawer-body cust-form-simple-body">
                <!-- 1. General Info -->
                <div class="cust-form-block">
                    <div class="cust-form-block-header">General Information</div>
                    <div class="cust-form-row">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="custCode">Customer Code</label>
                            <input type="text" class="cust-form-input" id="custCode" value="CUST2026011" placeholder="e.g. CUST2026011">
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="custStatus">Account Status</label>
                            <select class="cust-form-select" id="custStatus">
                                <option value="active">Active</option>
                                <option value="on-hold">On Hold</option>
                                <option value="inactive">Inactive</option>
                            </select>
                        </div>
                    </div>

                    <div class="cust-form-group full-width">
                        <label class="cust-form-label" for="custName">Company / Customer Name <span class="req">*</span></label>
                        <input type="text" class="cust-form-input" id="custName" placeholder="Enter full customer or enterprise name" required>
                    </div>

                    <div class="cust-form-row">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="custGroup">Customer Group</label>
                            <select class="cust-form-select" id="custGroup">
                                <option value="Commercial">Commercial</option>
                                <option value="Enterprise">Enterprise</option>
                                <option value="OEM">OEM</option>
                                <option value="Wholesale">Wholesale</option>
                                <option value="Retail">Retail</option>
                                <option value="Export">Export</option>
                                <option value="Government">Government</option>
                            </select>
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="custCurrency">Billing Currency</label>
                            <select class="cust-form-select" id="custCurrency">
                                <option value="INR">INR (₹) - Indian Rupee</option>
                                <option value="USD">USD ($) - US Dollar</option>
                                <option value="EUR">EUR (€) - Euro</option>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- 2. Contact Details -->
                <div class="cust-form-block">
                    <div class="cust-form-block-header">Contact Information</div>
                    <div class="cust-form-row">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="custContactPerson">Primary Contact Person</label>
                            <input type="text" class="cust-form-input" id="custContactPerson" placeholder="Full name">
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="custDesignation">Designation</label>
                            <input type="text" class="cust-form-input" id="custDesignation" placeholder="e.g. Purchase Manager">
                        </div>
                    </div>

                    <div class="cust-form-row">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="custPhone">Mobile / Phone Number</label>
                            <input type="tel" class="cust-form-input" id="custPhone" placeholder="+91 98000 00000">
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="custEmail">Email Address</label>
                            <input type="email" class="cust-form-input" id="custEmail" placeholder="contact@company.com">
                        </div>
                    </div>

                    <div class="cust-form-group full-width">
                        <label class="cust-form-label" for="custWebsite">Website URL</label>
                        <input type="url" class="cust-form-input" id="custWebsite" placeholder="https://www.company.com">
                    </div>
                </div>

                <!-- 3. Tax & GST -->
                <div class="cust-form-block">
                    <div class="cust-form-block-header">Tax &amp; GST Details</div>
                    <div class="cust-form-row">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="custGstin">GSTIN / Tax ID</label>
                            <input type="text" class="cust-form-input" id="custGstin" placeholder="15-character GSTIN" maxlength="15">
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="custPan">PAN Number</label>
                            <input type="text" class="cust-form-input" id="custPan" placeholder="10-character PAN" maxlength="10">
                        </div>
                    </div>

                    <div class="cust-form-row">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="custTaxCategory">Tax Category</label>
                            <select class="cust-form-select" id="custTaxCategory">
                                <option value="regular">Regular / Registered Business</option>
                                <option value="composition">Composition Scheme</option>
                                <option value="unregistered">Unregistered Consumer</option>
                                <option value="sez">SEZ Unit with Duty</option>
                                <option value="deemed_export">Deemed Export</option>
                            </select>
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="custPos">Place of Supply (State)</label>
                            <input type="text" class="cust-form-input" id="custPos" placeholder="e.g. 27-Maharashtra">
                        </div>
                    </div>
                </div>

                <!-- 4. Address -->
                <div class="cust-form-block">
                    <div class="cust-form-block-header">Address Details</div>
                    <div class="cust-form-group full-width">
                        <label class="cust-form-label" for="custAddressLine1">Address Line 1</label>
                        <input type="text" class="cust-form-input" id="custAddressLine1" placeholder="Street, Building, Industrial Estate">
                    </div>

                    <div class="cust-form-row">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="custCity">City / District</label>
                            <input type="text" class="cust-form-input" id="custCity" placeholder="City">
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="custState">State</label>
                            <input type="text" class="cust-form-input" id="custState" placeholder="State">
                        </div>
                    </div>

                    <div class="cust-form-row">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="custPincode">Postal / PIN Code</label>
                            <input type="text" class="cust-form-input" id="custPincode" placeholder="Pincode">
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="custCountry">Country</label>
                            <input type="text" class="cust-form-input" id="custCountry" value="India">
                        </div>
                    </div>
                </div>

                <!-- 5. Payment & Terms -->
                <div class="cust-form-block">
                    <div class="cust-form-block-header">Payment &amp; Terms</div>
                    <div class="cust-form-group full-width">
                        <label class="cust-form-label" for="custPaymentTerms">Payment Terms</label>
                        <select class="cust-form-select" id="custPaymentTerms">
                            <option value="net30">Net 30 Days</option>
                            <option value="net15">Net 15 Days</option>
                            <option value="net45">Net 45 Days</option>
                            <option value="net60">Net 60 Days</option>
                            <option value="immediate">Immediate / Advance</option>
                        </select>
                    </div>

                    <div class="cust-form-group full-width">
                        <label class="cust-form-label" for="custRemarks">Internal Remarks / Notes</label>
                        <textarea class="cust-form-textarea" id="custRemarks" placeholder="Internal instructions, credit history, special pricing notes..."></textarea>
                    </div>
                </div>
            </form>

            <!-- Drawer Footer Actions -->
            <div class="cust-drawer-footer">
                <button type="button" class="cust-btn cust-btn-secondary" id="cancelDrawerBtn">Cancel</button>
                <button type="submit" form="customerForm" class="cust-btn cust-btn-primary">Save Customer</button>
            </div>
        </div>
    </div>

    <!-- ========================================================================
         8. Slide-over Drawer (View Customer Details - Single Unified View)
         ======================================================================== -->
    <div class="cust-drawer-overlay" id="customerViewDrawerOverlay">
        <div class="cust-drawer">
            <!-- Drawer Header -->
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                        <circle cx="12" cy="7" r="4"></circle>
                    </svg>
                    <span class="cust-drawer-title" id="viewDrawerTitle">Customer Details</span>
                </div>
                <button type="button" class="cust-drawer-close" id="closeViewDrawerBtn" aria-label="Close Drawer">&times;</button>
            </div>

            <!-- Drawer Body (All Details in Single Clean View) -->
            <div class="cust-drawer-body cust-view-simple-body">
                <!-- 1. General Info -->
                <div class="cust-view-block">
                    <div class="cust-view-block-header">General Information</div>
                    <div class="cust-view-grid">
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Customer Code</span>
                            <span class="cust-view-txt" id="prevCode">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Account Status</span>
                            <span class="cust-view-txt" id="prevStatus">-</span>
                        </div>
                        <div class="cust-view-cell full-span">
                            <span class="cust-view-lbl">Company / Customer Name</span>
                            <span class="cust-view-txt" id="prevName" style="font-weight: 600;">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Customer Group</span>
                            <span class="cust-view-txt" id="prevGroup">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Territory</span>
                            <span class="cust-view-txt" id="prevTerritory">-</span>
                        </div>
                    </div>
                </div>

                <!-- 2. Contact Details -->
                <div class="cust-view-block">
                    <div class="cust-view-block-header">Contact Information</div>
                    <div class="cust-view-grid">
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Primary Contact</span>
                            <span class="cust-view-txt" id="prevContact">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Mobile Phone</span>
                            <span class="cust-view-txt" id="prevPhone">-</span>
                        </div>
                        <div class="cust-view-cell full-span">
                            <span class="cust-view-lbl">Email Address</span>
                            <span class="cust-view-txt" id="prevEmail">-</span>
                        </div>
                    </div>
                </div>

                <!-- 3. Tax & Billing Terms -->
                <div class="cust-view-block">
                    <div class="cust-view-block-header">Tax &amp; Billing Terms</div>
                    <div class="cust-view-grid">
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">GSTIN / Tax ID</span>
                            <span class="cust-view-txt" id="prevGstin" style="font-family: monospace;">-</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Place of Supply</span>
                            <span class="cust-view-txt" id="prevPos">Domestic (Registered)</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Payment Terms</span>
                            <span class="cust-view-txt">Net 30 Days</span>
                        </div>
                        <div class="cust-view-cell">
                            <span class="cust-view-lbl">Billing Currency</span>
                            <span class="cust-view-txt">INR (₹)</span>
                        </div>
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
                    <span>Edit Customer</span>
                </button>
            </div>
        </div>
    </div>

    <!-- ========================================================================
         9. Slide-over Drawer (Import Customers Form)
         ======================================================================== -->
    <div class="cust-drawer-overlay" id="importDrawerOverlay">
        <div class="cust-drawer">
            <!-- Drawer Header -->
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                        <polyline points="17 8 12 3 7 8"></polyline>
                        <line x1="12" y1="3" x2="12" y2="15"></line>
                    </svg>
                    <span class="cust-drawer-title">Import Customers</span>
                </div>
                <button type="button" class="cust-drawer-close" id="closeImportDrawerBtn" aria-label="Close Drawer">&times;</button>
            </div>

            <!-- Drawer Tabs Navigation -->
            <div class="cust-drawer-tabs">
                <button type="button" class="cust-tab-btn cust-import-tab-btn active" data-import-tab="importFileTab">Upload File</button>
                <button type="button" class="cust-tab-btn cust-import-tab-btn" data-import-tab="importOptionsTab">Import Settings</button>
                <button type="button" class="cust-tab-btn cust-import-tab-btn" data-import-tab="importGuideTab">Template &amp; Guide</button>
            </div>

            <!-- Drawer Form Body -->
            <form id="importCustomerForm" class="cust-drawer-body">
                <!-- Tab 1: Upload File -->
                <div class="cust-tab-content cust-import-tab-content active" id="importFileTab">
                    <div style="font-size: 11px; color: #64748b; line-height: 1.4; margin-bottom: 2px;">
                        Upload your CSV or Excel file containing customer data.
                    </div>

                    <div class="cust-dropzone" id="importDropzone" style="border: 1px dashed #cbd5e1; border-radius: 6px; padding: 26px 14px; text-align: center; background: #f8fafc; cursor: pointer; transition: all 0.15s ease;">
                        <input type="file" id="customerImportFileInput" accept=".csv, .xlsx, .xls" style="display: none;">
                        <div style="display: flex; flex-direction: column; align-items: center; gap: 6px;">
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#64748b" stroke-width="1.8">
                                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                                <polyline points="14 2 14 8 20 8"></polyline>
                                <line x1="12" y1="18" x2="12" y2="12"></line>
                                <polyline points="9 15 12 12 15 15"></polyline>
                            </svg>
                            <span style="font-size: 11.5px; font-weight: 600; color: #0f172a;" id="importFileNameText">Click or Drag file here to upload</span>
                            <span style="font-size: 10px; color: #94a3b8;">Supports .CSV, .XLSX up to 10MB</span>
                        </div>
                    </div>

                    <div style="display: flex; align-items: center; justify-content: space-between; font-size: 11px; padding: 4px 2px;">
                        <span style="color: #64748b;">Need standard format?</span>
                        <a href="#download-sample" style="color: #2563eb; text-decoration: none; font-weight: 500;" onclick="showToast('Sample template downloaded', 'info'); return false;">Download Sample CSV</a>
                    </div>
                </div>

                <!-- Tab 2: Import Settings -->
                <div class="cust-tab-content cust-import-tab-content" id="importOptionsTab">
                    <div class="cust-form-group full-width">
                        <label class="cust-form-label" for="importDefaultGroup">Default Customer Group</label>
                        <select class="cust-form-select" id="importDefaultGroup">
                            <option value="Commercial">Commercial</option>
                            <option value="Enterprise">Enterprise</option>
                            <option value="OEM">OEM</option>
                            <option value="Wholesale">Wholesale</option>
                            <option value="Retail">Retail</option>
                            <option value="Export">Export</option>
                            <option value="Government">Government</option>
                        </select>
                    </div>

                    <div class="cust-form-group full-width">
                        <label class="cust-form-label" for="importDuplicateAction">Duplicate Customer Action</label>
                        <select class="cust-form-select" id="importDuplicateAction">
                            <option value="skip">Skip Duplicates (Keep Existing)</option>
                            <option value="overwrite">Overwrite / Update with New Data</option>
                        </select>
                    </div>

                    <div class="cust-form-group full-width">
                        <label class="cust-form-label" for="importDefaultStatus">Default Account Status</label>
                        <select class="cust-form-select" id="importDefaultStatus">
                            <option value="active">Active</option>
                            <option value="on-hold">On Hold</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    </div>
                </div>

                <!-- Tab 3: Template & Guide -->
                <div class="cust-tab-content cust-import-tab-content" id="importGuideTab">
                    <div style="font-size: 11px; color: #475569; line-height: 1.5; display: flex; flex-direction: column; gap: 8px;">
                        <div><strong>Required File Column Format:</strong></div>
                        <ul style="padding-left: 18px; margin: 0; display: flex; flex-direction: column; gap: 4px; font-size: 11px; color: #64748b;">
                            <li><code>Customer Name</code> &mdash; Full business name (Required)</li>
                            <li><code>Contact Person</code> &mdash; Primary contact name</li>
                            <li><code>Phone</code> &mdash; 10-digit mobile number</li>
                            <li><code>Email</code> &mdash; Valid email address</li>
                            <li><code>GSTIN</code> &mdash; 15-character GST identification</li>
                            <li><code>Territory</code> &mdash; City &amp; State name</li>
                        </ul>
                    </div>
                </div>
            </form>

            <!-- Drawer Footer Actions -->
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
