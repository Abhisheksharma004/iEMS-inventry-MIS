<?php
$page_title = "Home";

// 1. Separate Header Component (includes HTML, Sidebar, and Top Header Bar)
include_once 'viros_includes/viros_header.php';
?>

    <!-- Page Content Body -->
    <main class="erp-body">
        
        <!-- Quick Actions Shortcuts Row (PCB Manufacturing ERP) -->
        <div class="shortcuts-grid">
            <a href="#new-job-traveler" class="shortcut-pill">
                <span>New Job Traveler</span>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <line x1="7" y1="17" x2="17" y2="7"></line>
                    <polyline points="7 7 17 7 17 17"></polyline>
                </svg>
            </a>

            <a href="#gerber-dfm" class="shortcut-pill">
                <span>Gerber DFM Check</span>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <line x1="7" y1="17" x2="17" y2="7"></line>
                    <polyline points="7 7 17 7 17 17"></polyline>
                </svg>
            </a>

            <a href="#new-customer-order" class="shortcut-pill">
                <span>New Customer Order</span>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <line x1="7" y1="17" x2="17" y2="7"></line>
                    <polyline points="7 7 17 7 17 17"></polyline>
                </svg>
            </a>

            <a href="#new-grn" class="shortcut-pill">
                <span>Material Inward (GRN)</span>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <line x1="7" y1="17" x2="17" y2="7"></line>
                    <polyline points="7 7 17 7 17 17"></polyline>
                </svg>
            </a>

            <a href="#e-test-qa" class="shortcut-pill">
                <span>E-Test &amp; Inspection</span>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <line x1="7" y1="17" x2="17" y2="7"></line>
                    <polyline points="7 7 17 7 17 17"></polyline>
                </svg>
            </a>

            <a href="#pcb-rfq" class="shortcut-pill">
                <span>PCB RFQ &amp; Costing</span>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <line x1="7" y1="17" x2="17" y2="7"></line>
                    <polyline points="7 7 17 7 17 17"></polyline>
                </svg>
            </a>
        </div>

        <!-- Two Main Report Cards (Profit and Loss & Bank Balance) -->
        <div class="charts-grid">
            <!-- Profit and Loss Card -->
            <div class="chart-card">
                <div class="chart-card-header">
                    <span class="chart-card-title">Profit and Loss</span>
                    <div class="chart-card-controls">
                        <button class="chart-icon-btn" title="Filter Chart">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"></polygon>
                            </svg>
                        </button>
                        <button class="chart-icon-btn" title="More Options">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <circle cx="12" cy="12" r="1"></circle>
                                <circle cx="19" cy="12" r="1"></circle>
                                <circle cx="5" cy="12" r="1"></circle>
                            </svg>
                        </button>
                    </div>
                </div>

                <div class="chart-card-body">
                    <div class="chart-empty-icon">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <line x1="18" y1="20" x2="18" y2="10"></line>
                            <line x1="12" y1="20" x2="12" y2="4"></line>
                            <line x1="6" y1="20" x2="6" y2="14"></line>
                        </svg>
                    </div>
                    <p class="chart-empty-text">Your income and expenses over the year, and what's left as profit.</p>
                </div>
            </div>

            <!-- Bank Balance Card -->
            <div class="chart-card">
                <div class="chart-card-header">
                    <span class="chart-card-title">Bank Balance</span>
                    <div class="chart-card-controls">
                        <button class="chart-icon-btn" title="Filter Chart">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"></polygon>
                            </svg>
                        </button>
                        <button class="chart-pill-btn">
                            <span>Last Year</span>
                            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <polyline points="7 10 12 15 17 10"></polyline>
                            </svg>
                        </button>
                        <button class="chart-pill-btn">
                            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect>
                                <line x1="16" y1="2" x2="16" y2="6"></line>
                                <line x1="8" y1="2" x2="8" y2="6"></line>
                                <line x1="3" y1="10" x2="21" y2="10"></line>
                            </svg>
                            <span>Monthly</span>
                            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <polyline points="7 10 12 15 17 10"></polyline>
                            </svg>
                        </button>
                        <button class="chart-icon-btn" title="More Options">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <circle cx="12" cy="12" r="1"></circle>
                                <circle cx="19" cy="12" r="1"></circle>
                                <circle cx="5" cy="12" r="1"></circle>
                            </svg>
                        </button>
                    </div>
                </div>

                <div class="chart-card-body">
                    <div class="chart-notice-box">
                        <svg class="chart-notice-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path>
                            <line x1="12" y1="9" x2="12" y2="13"></line>
                            <line x1="12" y1="17" x2="12.01" y2="17"></line>
                        </svg>
                        <span>Choose a bank account in this chart's filters, or set a default bank account on Jyoti Info Tech, to see its balance.</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Dense Compact KPI Cards: Row 1 -->
        <div class="kpi-dense-grid">
            <div class="kpi-card-compact">
                <span class="kpi-card-title">Sales Invoiced</span>
                <span class="kpi-card-value">&#8377; 0.00</span>
            </div>

            <div class="kpi-card-compact">
                <span class="kpi-card-title">Payments Received</span>
                <span class="kpi-card-value">&#8377; 0.00</span>
            </div>

            <div class="kpi-card-compact">
                <span class="kpi-card-title">Purchases Billed</span>
                <span class="kpi-card-value">&#8377; 0.00</span>
            </div>

            <div class="kpi-card-compact">
                <span class="kpi-card-title">Payments Made</span>
                <span class="kpi-card-value">&#8377; 0.00</span>
            </div>
        </div>

        <!-- Dense Compact KPI Cards: Row 2 -->
        <div class="kpi-dense-grid">
            <div class="kpi-card-compact">
                <span class="kpi-card-title">Orders to Deliver</span>
                <span class="kpi-card-value">0</span>
            </div>

            <div class="kpi-card-compact">
                <span class="kpi-card-title">Orders to Bill</span>
                <span class="kpi-card-value">0</span>
            </div>

            <div class="kpi-card-compact">
                <span class="kpi-card-title">Purchases to Receive</span>
                <span class="kpi-card-value">0</span>
            </div>

            <div class="kpi-card-compact">
                <span class="kpi-card-title">Purchases to Bill</span>
                <span class="kpi-card-value">0</span>
            </div>
        </div>

        <!-- Dense Compact KPI Cards: Row 3 -->
        <div class="kpi-dense-grid">
            <div class="kpi-card-compact">
                <span class="kpi-card-title">Active Customers</span>
                <span class="kpi-card-value">0</span>
            </div>

            <div class="kpi-card-compact">
                <span class="kpi-card-title">Active Suppliers</span>
                <span class="kpi-card-value">0</span>
            </div>

            <div class="kpi-card-compact">
                <span class="kpi-card-title">Total Active Items</span>
                <span class="kpi-card-value">0</span>
            </div>

            <div class="kpi-card-compact">
                <span class="kpi-card-title">Total Stock Value</span>
                <span class="kpi-card-value">&#8377; 0.00</span>
            </div>
        </div>

    </main>

    <!-- 3. Separate Footer Component -->
    <?php include_once 'viros_includes/viros_footer.php'; ?>
