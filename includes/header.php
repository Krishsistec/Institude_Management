<?php
/**
 * Shared layout header + sidebar navigation.
 * Expected variables before including:
 *   $pageTitle (string)
 *   $activePage (string): dashboard | courses | register | students | fees | dues | setup
 *   $dbStatus (array|null)
 */

$config = app_config();
$pageTitle = $pageTitle ?? $config['app_name'];
$activePage = $activePage ?? 'dashboard';
$dbStatus = $dbStatus ?? check_db_status();
$flashes = consume_flashes();

$navItems = [
    ['id' => 'dashboard', 'href' => 'index.php', 'label' => 'Dashboard', 'icon' => 'grid'],
    ['id' => 'courses', 'href' => 'courses.php', 'label' => 'Courses', 'icon' => 'book'],
    ['id' => 'register', 'href' => 'register.php', 'label' => 'Registration Panel', 'icon' => 'user-plus'],
    ['id' => 'students', 'href' => 'students.php', 'label' => 'Student Info', 'icon' => 'users'],
    ['id' => 'fees', 'href' => 'fees-deposit.php', 'label' => 'Fees Deposit Panel', 'icon' => 'wallet'],
    ['id' => 'dues', 'href' => 'fee-due-list.php', 'label' => 'Fee Due List', 'icon' => 'file-text'],
];

function nav_icon_svg(string $name): string
{
    switch ($name) {
        case 'grid':
            return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/></svg>';
        case 'book':
            return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>';
        case 'user-plus':
            return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="8.5" cy="7" r="4"/><line x1="20" y1="8" x2="20" y2="14"/><line x1="23" y1="11" x2="17" y2="11"/></svg>';
        case 'users':
            return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>';
        case 'wallet':
            return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>';
        case 'file-text':
            return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>';
        default:
            return '';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> — <?= e($config['app_name']) ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<div class="app-shell">
    <aside class="sidebar no-print" id="sidebar">
        <div class="sidebar-brand">
            <div class="brand-mark">ED</div>
            <div>
                <div class="brand-title"><?= e($config['app_name']) ?></div>
                <div class="brand-subtitle">Institute Management</div>
            </div>
        </div>

        <nav class="sidebar-nav" aria-label="Main navigation">
            <?php foreach ($navItems as $item): ?>
                <a href="<?= e($item['href']) ?>"
                   class="nav-link <?= $activePage === $item['id'] ? 'active' : '' ?>">
                    <span class="nav-icon"><?= nav_icon_svg($item['icon']) ?></span>
                    <span><?= e($item['label']) ?></span>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="sidebar-footer">
            <div class="db-pill <?= ($dbStatus['connected'] && $dbStatus['schema_ready']) ? 'ok' : 'warn' ?>">
                <span class="db-dot"></span>
                <div>
                    <div class="db-pill-title">
                        <?= ($dbStatus['connected'] && $dbStatus['schema_ready']) ? 'MySQL Connected' : 'DB Setup Needed' ?>
                    </div>
                    <div class="db-pill-sub">
                        <?= e($config['db']['name']) ?>
                    </div>
                </div>
            </div>
            <a href="install.php" class="setup-link">Database Installer</a>
        </div>
    </aside>

    <div class="sidebar-backdrop no-print" id="sidebarBackdrop"></div>

    <div class="main-area">
        <header class="topbar no-print">
            <div class="topbar-left">
                <button type="button" class="menu-toggle" id="menuToggle" aria-label="Toggle Menu">
                    <span></span><span></span><span></span>
                </button>
                <div>
                    <h1 class="topbar-title"><?= e($pageTitle) ?></h1>
                    <p class="topbar-institute"><?= e($config['institute_name']) ?></p>
                </div>
            </div>
            <div class="topbar-actions">
                <a href="register.php" class="btn btn-sm btn-primary">+ New Registration</a>
                <a href="fees-deposit.php" class="btn btn-sm btn-outline">Collect Fee</a>
            </div>
        </header>

        <main class="content-wrap">
            <?php if (!empty($flashes)): ?>
                <div class="flash-stack no-print">
                    <?php foreach ($flashes as $flash): ?>
                        <div class="alert alert-<?= e($flash['type']) ?>" role="alert">
                            <span><?= e($flash['message']) ?></span>
                            <button type="button" class="alert-close" aria-label="Dismiss">&times;</button>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if ((!$dbStatus['connected'] || !$dbStatus['schema_ready']) && $activePage !== 'setup'): ?>
                <div class="card db-warning-card no-print">
                    <div class="db-warning-body">
                        <div>
                            <h2>Database Connection / Schema Not Ready</h2>
                            <p><?= e($dbStatus['error'] ?? 'Could not connect to MySQL.') ?></p>
                            <p class="muted">
                                Make sure MySQL is running (e.g. XAMPP Control Panel &rarr; Start MySQL) and run the one-click Database Installer or import <code>database/schema.sql</code>.
                            </p>
                        </div>
                        <div class="db-warning-actions">
                            <a href="install.php" class="btn btn-primary">Open Database Installer</a>
                            <a href="api/health.php" target="_blank" class="btn btn-outline">Check API Health</a>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
