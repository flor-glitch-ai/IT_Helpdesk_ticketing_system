<?php
$user = current_user();
$pageTitle = $pageTitle ?? 'Dashboard';

$role = normalized_role($user);

$isUser = ($role === 'user');
$isStaff = ($role === 'it_staff');
$isAdmin = is_admin();

$currentPage = basename($_SERVER['SCRIPT_NAME'] ?? '');

$notifPdo = db();
$notifUserId = (int) ($user['id'] ?? 0);
$unreadCount = $notifUserId ? unread_notification_count($notifPdo, $notifUserId) : 0;
$initialNotifications = $notifUserId ? get_user_notifications($notifPdo, $notifUserId, 8) : [];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">

    <title><?= e($pageTitle) ?> | IT Help Desk</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <!-- Global shared design system -->
    <link rel="stylesheet" href="<?= e(app_url('assets/css/shared.css')) ?>">

    <!-- Role-specific stylesheets -->
    <?php if ($isAdmin): ?>
        <link rel="stylesheet" href="<?= e(app_url('assets/css/admin.css')) ?>">
    <?php elseif ($isStaff): ?>
        <link rel="stylesheet" href="<?= e(app_url('assets/css/it-staff.css')) ?>">
    <?php elseif ($isUser): ?>
        <link rel="stylesheet" href="<?= e(app_url('assets/css/user.css')) ?>">
    <?php endif; ?>
    <?php if ($currentPage === 'knowledge_base.php'): ?>
        <link rel="stylesheet" href="<?= e(app_url('assets/css/knowledge.css')) ?>">
        <script defer src="<?= e(app_url('assets/js/knowledge.js')) ?>"></script>
    <?php endif; ?>
    <?php if ($currentPage === 'maintenance.php'): ?>
        <link rel="stylesheet" href="<?= e(app_url('assets/css/maintenance.css')) ?>">
        <script defer src="<?= e(app_url('assets/js/maintenance.js')) ?>"></script>
    <?php endif; ?>
</head>

<body>

<div class="app-shell">

    <div class="sidebar-backdrop" id="sidebarBackdrop" aria-hidden="true"></div>

    <aside class="sidebar" id="sidebar">

        <a class="brand" href="<?= e(role_dashboard_path($user)) ?>">
            <span class="brand-mark">HD</span>
            <span>IT Help Desk</span>
        </a>

        <div class="sidebar-label">WORKSPACE</div>

        <nav>

            <a href="dashboard.php" class="<?= $currentPage === 'dashboard.php' ? 'active' : '' ?>">
                <span class="nav-icon" aria-hidden="true">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <rect x="3" y="3" width="7" height="7"></rect>
                        <rect x="14" y="3" width="7" height="7"></rect>
                        <rect x="14" y="14" width="7" height="7"></rect>
                        <rect x="3" y="14" width="7" height="7"></rect>
                    </svg>
                </span>
                <span>Dashboard</span>
            </a>

            <?php if ($isUser): ?>

                <a href="create_ticket.php" class="<?= $currentPage === 'create_ticket.php' ? 'active' : '' ?>">
                    <span class="nav-icon" aria-hidden="true">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="12" cy="12" r="10"></circle>
                            <line x1="12" y1="8" x2="12" y2="16"></line>
                            <line x1="8" y1="12" x2="16" y2="12"></line>
                        </svg>
                    </span>
                    <span>Create Ticket</span>
                </a>

                <a href="tickets.php" class="<?= in_array($currentPage, ['tickets.php', 'ticket_view.php'], true) ? 'active' : '' ?>">
                    <span class="nav-icon" aria-hidden="true">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                            <polyline points="14 2 14 8 20 8"></polyline>
                            <line x1="16" y1="13" x2="8" y2="13"></line>
                            <line x1="16" y1="17" x2="8" y2="17"></line>
                        </svg>
                    </span>
                    <span>My Tickets</span>
                </a>

                <a href="maintenance.php" class="<?= $currentPage === 'maintenance.php' ? 'active' : '' ?>">
                    <span class="nav-icon" aria-hidden="true">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"></path>
                        </svg>
                    </span>
                    <span>Maintenance</span>
                </a>

                <a href="knowledge_base.php" class="<?= $currentPage === 'knowledge_base.php' ? 'active' : '' ?>">
                    <span class="nav-icon" aria-hidden="true">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"></path>
                            <path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"></path>
                        </svg>
                    </span>
                    <span>Knowledge Base</span>
                </a>

                <a href="notifications.php" class="<?= $currentPage === 'notifications.php' ? 'active' : '' ?>">
                    <span class="nav-icon" aria-hidden="true">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path>
                            <path d="M13.73 21a2 2 0 0 1-3.46 0"></path>
                        </svg>
                    </span>
                    <span>Notifications</span>
                </a>

                <a href="profile.php" class="<?= $currentPage === 'profile.php' ? 'active' : '' ?>">
                    <span class="nav-icon" aria-hidden="true">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                            <circle cx="12" cy="7" r="4"></circle>
                        </svg>
                    </span>
                    <span>My Profile</span>
                </a>

            <?php elseif ($isStaff): ?>

                <a href="tickets.php" class="<?= in_array($currentPage, ['tickets.php', 'ticket_view.php'], true) ? 'active' : '' ?>">
                    <span class="nav-icon" aria-hidden="true">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                            <polyline points="14 2 14 8 20 8"></polyline>
                            <line x1="16" y1="13" x2="8" y2="13"></line>
                            <line x1="16" y1="17" x2="8" y2="17"></line>
                        </svg>
                    </span>
                    <span>Assigned Tickets</span>
                </a>

                <a href="assets.php" class="<?= $currentPage === 'assets.php' ? 'active' : '' ?>">
                    <span class="nav-icon" aria-hidden="true">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <rect x="2" y="3" width="20" height="14" rx="2" ry="2"></rect>
                            <line x1="8" y1="21" x2="16" y2="21"></line>
                            <line x1="12" y1="17" x2="12" y2="21"></line>
                        </svg>
                    </span>
                    <span>Assets &amp; Repairs</span>
                </a>

                <a href="maintenance.php" class="<?= $currentPage === 'maintenance.php' ? 'active' : '' ?>">
                    <span class="nav-icon" aria-hidden="true">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"></path>
                        </svg>
                    </span>
                    <span>Maintenance</span>
                </a>

                <a href="knowledge_base.php" class="<?= $currentPage === 'knowledge_base.php' ? 'active' : '' ?>">
                    <span class="nav-icon" aria-hidden="true">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"></path>
                            <path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"></path>
                        </svg>
                    </span>
                    <span>Knowledge Base</span>
                </a>

                <a href="notifications.php" class="<?= $currentPage === 'notifications.php' ? 'active' : '' ?>">
                    <span class="nav-icon" aria-hidden="true">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path>
                            <path d="M13.73 21a2 2 0 0 1-3.46 0"></path>
                        </svg>
                    </span>
                    <span>Notifications</span>
                </a>

                <a href="profile.php" class="<?= $currentPage === 'profile.php' ? 'active' : '' ?>">
                    <span class="nav-icon" aria-hidden="true">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                            <circle cx="12" cy="7" r="4"></circle>
                        </svg>
                    </span>
                    <span>My Profile</span>
                </a>

            <?php else: ?>

                <a href="tickets.php" class="<?= in_array($currentPage, ['tickets.php', 'ticket_view.php'], true) ? 'active' : '' ?>">
                    <span class="nav-icon" aria-hidden="true">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                            <polyline points="14 2 14 8 20 8"></polyline>
                            <line x1="16" y1="13" x2="8" y2="13"></line>
                            <line x1="16" y1="17" x2="8" y2="17"></line>
                        </svg>
                    </span>
                    <span>Tickets</span>
                </a>

                <a href="users.php" class="<?= $currentPage === 'users.php' ? 'active' : '' ?>">
                    <span class="nav-icon" aria-hidden="true">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                            <circle cx="9" cy="7" r="4"></circle>
                            <path d="M23 21v-2a4 4 0 0 0-3-3.87"></path>
                            <path d="M16 3.13a4 4 0 0 1 0 7.75"></path>
                        </svg>
                    </span>
                    <span>User Management</span>
                </a>

                <a href="assets.php" class="<?= $currentPage === 'assets.php' ? 'active' : '' ?>">
                    <span class="nav-icon" aria-hidden="true">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <rect x="2" y="3" width="20" height="14" rx="2" ry="2"></rect>
                            <line x1="8" y1="21" x2="16" y2="21"></line>
                            <line x1="12" y1="17" x2="12" y2="21"></line>
                        </svg>
                    </span>
                    <span>Asset Management</span>
                </a>

                <a href="maintenance.php" class="<?= $currentPage === 'maintenance.php' ? 'active' : '' ?>">
                    <span class="nav-icon" aria-hidden="true">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"></path>
                        </svg>
                    </span>
                    <span>Maintenance</span>
                </a>

                <a href="approvals.php" class="<?= $currentPage === 'approvals.php' ? 'active' : '' ?>">
                    <span class="nav-icon" aria-hidden="true">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <polyline points="9 11 12 14 22 4"></polyline>
                            <path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"></path>
                        </svg>
                    </span>
                    <span>Approvals</span>
                </a>

                <a href="knowledge_base.php" class="<?= $currentPage === 'knowledge_base.php' ? 'active' : '' ?>">
                    <span class="nav-icon" aria-hidden="true">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"></path>
                            <path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"></path>
                        </svg>
                    </span>
                    <span>Knowledge Base</span>
                </a>

                <a href="reports.php" class="<?= $currentPage === 'reports.php' ? 'active' : '' ?>">
                    <span class="nav-icon" aria-hidden="true">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <line x1="18" y1="20" x2="18" y2="10"></line>
                            <line x1="12" y1="20" x2="12" y2="4"></line>
                            <line x1="6" y1="20" x2="6" y2="14"></line>
                        </svg>
                    </span>
                    <span>Reports &amp; Analytics</span>
                </a>

                <a href="notifications.php" class="<?= $currentPage === 'notifications.php' ? 'active' : '' ?>">
                    <span class="nav-icon" aria-hidden="true">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path>
                            <path d="M13.73 21a2 2 0 0 1-3.46 0"></path>
                        </svg>
                    </span>
                    <span>Notifications</span>
                </a>

                <a href="settings.php" class="<?= $currentPage === 'settings.php' ? 'active' : '' ?>">
                    <span class="nav-icon" aria-hidden="true">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="12" cy="12" r="3"></circle>
                            <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"></path>
                        </svg>
                    </span>
                    <span>System Settings</span>
                </a>

                <a href="profile.php" class="<?= $currentPage === 'profile.php' ? 'active' : '' ?>">
                    <span class="nav-icon" aria-hidden="true">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                            <circle cx="12" cy="7" r="4"></circle>
                        </svg>
                    </span>
                    <span>Admin Profile</span>
                </a>

            <?php endif; ?>

        </nav>

        <div class="sidebar-bottom">

            <div class="user-mini">

                <div class="avatar">
                    <?= e(strtoupper(substr($user['name'] ?? 'U', 0, 1))) ?>
                </div>

                <div>
                    <strong><?= e($user['name'] ?? '') ?></strong>

                    <small>
                        <?= e(ucwords(str_replace('_', ' ', $user['role'] ?? ''))) ?>
                    </small>
                </div>

            </div>

            <form method="post" action="<?= e(app_url('logout.php')) ?>">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <button type="submit" class="logout-link">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path>
                    <polyline points="16 17 21 12 16 7"></polyline>
                    <line x1="21" y1="12" x2="9" y2="12"></line>
                </svg>
                <span>Sign out</span>
                </button>
            </form>

        </div>

    </aside>

    <main class="main-content">

        <header class="topbar">

            <div class="topbar-left">
                <button
                    class="menu-toggle"
                    id="menuToggle"
                    type="button"
                    aria-label="Toggle navigation menu"
                >
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <line x1="3" y1="12" x2="21" y2="12"></line>
                        <line x1="3" y1="6" x2="21" y2="6"></line>
                        <line x1="3" y1="18" x2="21" y2="18"></line>
                    </svg>
                </button>

                <div>
                    <span class="eyebrow">SUPPORT CENTER</span>
                    <h1><?= e($pageTitle) ?></h1>
                </div>
            </div>

            <div class="topbar-actions">
                <div class="notif-wrapper" id="notifWrapper">
                    <button
                        type="button"
                        class="notif-bell-btn"
                        id="notificationBellBtn"
                        data-notifications-url="<?= e(app_url('api/notifications.php')) ?>"
                        aria-label="Notifications"
                        aria-expanded="false"
                        aria-controls="notificationDropdown"
                    >
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path>
                            <path d="M13.73 21a2 2 0 0 1-3.46 0"></path>
                        </svg>
                        <span class="notif-badge" id="notificationBadge" <?= $unreadCount === 0 ? 'hidden' : '' ?>>
                            <?= $unreadCount > 99 ? '99+' : $unreadCount ?>
                        </span>
                    </button>

                    <div class="notif-dropdown" id="notificationDropdown" hidden>
                        <div class="notif-dropdown-header">
                            <strong>Notifications</strong>
                            <button type="button" class="notif-mark-all" id="markAllReadBtn">Mark all as read</button>
                        </div>

                        <div class="notif-dropdown-list" id="notificationList">
                            <?php if (!$initialNotifications): ?>
                                <div class="notif-empty">No notifications yet.</div>
                            <?php else: ?>
                                <?php foreach ($initialNotifications as $n): ?>
                                    <?php
                                    $nUrl = resolve_notification_url($notifPdo, $n, $role);
                                    $nUnread = (int) ($n['is_read'] ?? 0) === 0;
                                    ?>
                                    <a
                                        href="<?= e($nUrl) ?>"
                                        class="notif-item <?= $nUnread ? 'unread' : '' ?>"
                                        data-notif-id="<?= (int) $n['id'] ?>"
                                    >
                                        <div class="notif-item-top">
                                            <strong><?= e($n['title'] ?? 'Notification') ?></strong>
                                            <?php if ($nUnread): ?><span class="notif-dot"></span><?php endif; ?>
                                        </div>
                                        <p><?= e($n['message'] ?? '') ?></p>
                                        <small><?= e(!empty($n['created_at']) ? date('M j, g:i A', strtotime($n['created_at'])) : '') ?></small>
                                    </a>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>

                        <div class="notif-dropdown-footer">
                            <a href="notifications.php">View all notifications →</a>
                        </div>
                    </div>
                </div>

                <div class="topbar-right">
                    <span class="status-dot"></span>
                    <span>System workspace</span>
                </div>
            </div>

        </header>

        <section class="page-content">

            <?php show_flash(); ?>
