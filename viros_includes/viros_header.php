<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Authentication Guard: Redirect guests to login page
if (empty($_SESSION['user_id']) && empty($_SESSION['user'])) {
    header('Location: index.php');
    exit;
}

$current_user = $_SESSION['user'] ?? 'admin';
$user_display_name = $_SESSION['user_name'] ?? (strpos($current_user, '@') !== false ? explode('@', $current_user)[0] : $current_user);
$user_display_name = ucfirst($user_display_name);

$page_title = $page_title ?? 'Home';

// Handle logout with logout_count tracking in ve_users
if (isset($_GET['action']) && $_GET['action'] === 'logout') {
    if (!empty($_SESSION['user_id'])) {
        require_once __DIR__ . '/../viros_config/viros_db.php';
        if (isset($conn) && $conn) {
            sqlsrv_query($conn, "UPDATE dbo.ve_users SET logout_count = ISNULL(logout_count, 0) + 1, updated_date = GETDATE() WHERE id = ?", [$_SESSION['user_id']]);
        }
    }
    session_unset();
    session_destroy();
    header('Location: index.php');
    exit;
}

require_once __DIR__ . '/viros_rbac.php';
if (!empty($_SESSION['user_id']) && isset($conn) && $conn) {
    $rbacQ = @sqlsrv_query($conn, "SELECT role, allowed_pages FROM dbo.ve_users WHERE id = ?", [$_SESSION['user_id']]);
    if ($rbacQ && $rbacR = sqlsrv_fetch_array($rbacQ, SQLSRV_FETCH_ASSOC)) {
        $_SESSION['user_role'] = $rbacR['role'];
        $dec = !empty($rbacR['allowed_pages']) ? json_decode($rbacR['allowed_pages'], true) : null;
        $_SESSION['allowed_pages'] = is_array($dec) ? $dec : null;
    }
}
$currentPageFile = basename($_SERVER['PHP_SELF'] ?? 'dashboard.php');
if (!viros_can_access($currentPageFile)) {
    $fallbackPage = viros_first_allowed_page();
    if ($currentPageFile === 'dashboard.php' && $fallbackPage !== 'dashboard.php') {
        header('Location: ' . $fallbackPage);
        exit;
    }
    http_response_code(403);
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>Access Denied — IntegralEMS</title>'
       . '<style>body{font-family:Arial,sans-serif;background:#f8fafc;display:flex;align-items:center;justify-content:center;height:100vh;margin:0;}'
       . '.card{background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:32px;max-width:420px;text-align:center;box-shadow:0 4px 16px rgba(15,23,42,.06);}'
       . 'h2{margin:0 0 8px;color:#b91c1c;font-size:20px;}p{color:#475569;font-size:13px;margin:0 0 20px;}'
       . 'a{display:inline-block;padding:8px 16px;background:#0f172a;color:#fff;text-decoration:none;border-radius:6px;font-size:12.5px;font-weight:600;margin:0 4px;}</style></head><body>'
       . '<div class="card"><h2>Access Denied (403)</h2><p>Aapke account ko <strong>' . htmlspecialchars($currentPageFile) . '</strong> page ka access nahi diya gaya hai.</p>'
       . '<a href="' . htmlspecialchars($fallbackPage) . '">Open Allowed Page</a><a href="?action=logout" style="background:#64748b;">Logout</a></div></body></html>';
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>iEMS &mdash; <?= htmlspecialchars($page_title) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="viros_css/viros_dashboard.css?v=<?= filemtime(__DIR__ . '/../viros_css/viros_dashboard.css') ?>">
    <link rel="stylesheet" href="viros_css/viros_toast.css?v=<?= filemtime(__DIR__ . '/../viros_css/viros_toast.css') ?>">
    <link rel="stylesheet" href="viros_css/viros_dropdown.css?v=<?= filemtime(__DIR__ . '/../viros_css/viros_dropdown.css') ?>">
    <?php if (!empty($extra_css)): ?>
        <?php foreach ((array)$extra_css as $css_file): ?>
            <link rel="stylesheet" href="<?= htmlspecialchars($css_file) ?>?v=<?= file_exists(__DIR__ . '/../' . $css_file) ? filemtime(__DIR__ . '/../' . $css_file) : time() ?>">
        <?php endforeach; ?>
    <?php endif; ?>
</head>
<body class="sidebar-collapsed">

    <div class="erp-container">
        <!-- Separate Sidebar Component -->
        <?php include_once __DIR__ . '/viros_sidebar.php'; ?>

        <!-- Main Content Wrapper -->
        <div class="erp-main">
            <!-- Top Header Bar Component -->
            <header class="erp-header">
                <div class="header-left-title">
                    <!-- Mobile drawer toggle (only visible on mobile screens <= 768px) -->
                    <button class="mobile-sidebar-toggle-btn" id="mobileSidebarToggleBtn" aria-label="Toggle Sidebar" title="Toggle Sidebar">
                        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <line x1="3" y1="12" x2="21" y2="12"></line>
                            <line x1="3" y1="6" x2="21" y2="6"></line>
                            <line x1="3" y1="18" x2="21" y2="18"></line>
                        </svg>
                    </button>
                    <span class="header-page-title"><?= htmlspecialchars($page_title) ?></span>
                </div>

                <div class="header-right-actions">
                    <!-- User Profile Dropdown Menu -->
                    <div class="header-user-menu" id="headerUserMenu">
                        <button type="button" class="header-user-btn" id="headerUserBtn" aria-expanded="false" title="User Profile">
                            <span class="user-avatar-circle">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                                    <circle cx="12" cy="7" r="4"></circle>
                                </svg>
                            </span>
                            <span class="header-user-name"><?= htmlspecialchars($user_display_name) ?></span>
                            <svg class="header-user-caret" width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <polyline points="6 9 12 15 18 9"></polyline>
                            </svg>
                        </button>

                        <!-- Dropdown Card -->
                        <div class="user-dropdown-panel" id="userDropdownPanel">
                            <div class="user-dropdown-header">
                                <div class="dropdown-user-name"><?= htmlspecialchars($user_display_name) ?></div>
                                <div class="dropdown-user-role"><?= htmlspecialchars($current_user) ?></div>
                            </div>
                            <div class="user-dropdown-divider"></div>
                            <a href="#profile" class="user-dropdown-item">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                                    <circle cx="12" cy="7" r="4"></circle>
                                </svg>
                                <span>Profile</span>
                            </a>
                            <div class="user-dropdown-divider"></div>
                            <a href="logout.php" class="user-dropdown-item logout-action">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path>
                                    <polyline points="16 17 21 12 16 7"></polyline>
                                    <line x1="21" y1="12" x2="9" y2="12"></line>
                                </svg>
                                <span>Logout</span>
                            </a>
                        </div>
                    </div>
                </div>
            </header>
