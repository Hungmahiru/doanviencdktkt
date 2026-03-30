<?php
require_once __DIR__ . '/../../core/Settings.php';
$headerSiteName = Settings::get('site_name', $lang['site_name'] ?? 'CDKTKT Admin');
?>
<header class="admin-header">
    <div class="header-left">
        <button class="sidebar-toggle" id="sidebarToggle">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <line x1="3" y1="12" x2="21" y2="12"></line>
                <line x1="3" y1="6" x2="21" y2="6"></line>
                <line x1="3" y1="18" x2="21" y2="18"></line>
            </svg>
        </button>
        <h1 class="admin-title"><?= htmlspecialchars($headerSiteName) ?></h1>
    </div>
    <div class="header-right">
        <div class="admin-user">
            <span><?= htmlspecialchars($adminUser) ?></span>
            <div class="user-dropdown">
                <a href="dashboard.php?p=<?= SecureAccess::encryptPage('profile') ?>"><?= $lang['menu']['profile'] ?></a>
                <a href="dashboard.php?action=logout"><?= $lang['menu']['logout'] ?></a>
            </div>
        </div>
    </div>
</header>
