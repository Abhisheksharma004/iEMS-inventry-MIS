/**
 * iEMS - viros_dashboard.js
 * ERPNext Style Interactive Behavior & Sidebar Collapse
 */

function toggleSubmenu(menuId) {
    const item = document.getElementById(menuId);
    if (!item) return;

    const isAlreadyOpen = item.classList.contains('open');

    // Accordion behavior: Close any other open submenus so only ONE is open at a time
    document.querySelectorAll('.sidebar-menu .menu-item.open').forEach(function (openItem) {
        if (openItem !== item) {
            openItem.classList.remove('open');
        }
    });

    item.classList.toggle('open', !isAlreadyOpen);
}

document.addEventListener('DOMContentLoaded', function () {
    const sidebarToggleBtn = document.getElementById('sidebarToggleBtn');
    const mobileSidebarToggleBtn = document.getElementById('mobileSidebarToggleBtn');
    const sidebarCollapseBtn = document.getElementById('sidebarCollapseBtn');
    const erpSidebar = document.getElementById('erpSidebar');

    // 1. Default to collapsed unless explicitly expanded by user
    const savedState = localStorage.getItem('erp_sidebar_collapsed');
    const isCollapsed = savedState === null ? true : savedState === 'true';

    if (isCollapsed) {
        document.body.classList.add('sidebar-collapsed');
        if (erpSidebar) erpSidebar.classList.add('collapsed');
    } else {
        document.body.classList.remove('sidebar-collapsed');
        if (erpSidebar) erpSidebar.classList.remove('collapsed');
    }

    // 2. Toggle function
    function toggleSidebar() {
        const isCurrentlyCollapsed = document.body.classList.toggle('sidebar-collapsed');
        if (erpSidebar) {
            erpSidebar.classList.toggle('collapsed', isCurrentlyCollapsed);
            erpSidebar.classList.toggle('open', !isCurrentlyCollapsed);
        }
        localStorage.setItem('erp_sidebar_collapsed', isCurrentlyCollapsed ? 'true' : 'false');
    }

    // Sidebar bottom collapse button
    if (sidebarToggleBtn) {
        sidebarToggleBtn.addEventListener('click', toggleSidebar);
    }

    // Mobile header toggle button
    if (mobileSidebarToggleBtn) {
        mobileSidebarToggleBtn.addEventListener('click', toggleSidebar);
    }

    // Sidebar internal collapse arrow button
    if (sidebarCollapseBtn) {
        sidebarCollapseBtn.addEventListener('click', toggleSidebar);
    }

    // 3. Outside click listener to close floating flyout in collapsed mode
    document.addEventListener('click', function (e) {
        const isCollapsed = document.body.classList.contains('sidebar-collapsed') || 
                            (erpSidebar && erpSidebar.classList.contains('collapsed'));

        if (isCollapsed) {
            if (erpSidebar && !erpSidebar.contains(e.target)) {
                document.querySelectorAll('.sidebar-menu .menu-item.open').forEach(function (openItem) {
                    openItem.classList.remove('open');
                });
            }
        }

        // Mobile screen outside click to close full sidebar
        if (window.innerWidth <= 768) {
            if (erpSidebar && erpSidebar.classList.contains('open')) {
                const clickedSidebar = erpSidebar.contains(e.target);
                const clickedToggle = (mobileSidebarToggleBtn && mobileSidebarToggleBtn.contains(e.target)) || 
                                      (sidebarToggleBtn && sidebarToggleBtn.contains(e.target));
                if (!clickedSidebar && !clickedToggle) {
                    erpSidebar.classList.remove('open');
                    document.body.classList.add('sidebar-collapsed');
                }
            }
        }
    });

    // Close open submenus when clicking on direct menu items (e.g. Home, Company, Users)
    document.querySelectorAll('.sidebar-menu > .menu-item > a.menu-link').forEach(function (link) {
        link.addEventListener('click', function () {
            document.querySelectorAll('.sidebar-menu .menu-item.open').forEach(function (openItem) {
                openItem.classList.remove('open');
            });
        });
    });

    // 4. Keyboard shortcut: Ctrl + B or Cmd + B
    document.addEventListener('keydown', function (e) {
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'b') {
            e.preventDefault();
            toggleSidebar();
        }
    });

    // 5. Header User Profile Dropdown Toggle
    const headerUserBtn = document.getElementById('headerUserBtn');
    const headerUserMenu = document.getElementById('headerUserMenu');

    if (headerUserBtn && headerUserMenu) {
        headerUserBtn.addEventListener('click', function (e) {
            e.stopPropagation();
            headerUserMenu.classList.toggle('open');
        });

        document.addEventListener('click', function (e) {
            if (!headerUserMenu.contains(e.target)) {
                headerUserMenu.classList.remove('open');
            }
        });
    }

    // 6. Direct & Reliable Logout Handler
    document.querySelectorAll('.logout-action').forEach(function (logoutLink) {
        logoutLink.addEventListener('click', function (e) {
            e.preventDefault();
            logoutLink.style.opacity = '0.5';
            logoutLink.style.pointerEvents = 'none';
            window.location.href = 'logout.php';
        });
    });

    // 7. Global Prevention of Mouse Wheel Increment/Decrement on Numeric Inputs
    // Prevents accidental number changes when scrolling forms, drawers, or tables
    document.addEventListener('wheel', function (e) {
        if (e.target && e.target.tagName === 'INPUT' && e.target.type === 'number') {
            e.target.blur();
        } else if (document.activeElement && document.activeElement.tagName === 'INPUT' && document.activeElement.type === 'number') {
            document.activeElement.blur();
        }
    }, { passive: true });

    // Also attach blur on wheel when any numeric input gains focus
    document.addEventListener('focusin', function (e) {
        if (e.target && e.target.tagName === 'INPUT' && e.target.type === 'number') {
            if (!e.target._virosNoWheelBound) {
                e.target._virosNoWheelBound = true;
                e.target.addEventListener('wheel', function () {
                    this.blur();
                }, { passive: true });
            }
        }
    });
});
