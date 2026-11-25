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
