<?php
require_once __DIR__ . '/../../core/Settings.php';

$siteName = Settings::get('site_name', $lang['site_name'] ?? 'CDKTKT Admin');
$siteDescription = Settings::get('site_description', 'Quản trị hệ thống');
$siteIcon = Settings::get('site_icon', '');
$iconUrl = $siteIcon ? rtrim(BASE_URL, '/') . '/public/uploads/' . ltrim($siteIcon, '/') : null;

$primaryColor = Settings::get('ui_primary_color', '#2563eb');
$backgroundColor = Settings::get('ui_background_color', '#f8fafc');
$cardBackground = Settings::get('ui_card_background', '#ffffff');
$sidebarBackground = Settings::get('ui_sidebar_background', '#ffffff');
$themeMode = Settings::get('ui_theme_mode', 'light');

$customCss = ":root {";
$customCss .= "--primary: {$primaryColor};";
$customCss .= "--app-background: {$backgroundColor};";
$customCss .= "--light: {$backgroundColor};";
$customCss .= "--card-bg: {$cardBackground};";
$customCss .= "--sidebar-bg: {$sidebarBackground};";
$customCss .= "}";
$bodyClass = $themeMode === 'dark' ? 'theme-dark' : '';
$adminBaseUrl = SecureAccess::getAdminBaseUrl();
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <base href="<?= $adminBaseUrl ?>">
    <title><?= htmlspecialchars($siteName) ?> | Admin Panel</title>
    <?php if ($iconUrl): ?>
        <link rel="icon" href="<?= htmlspecialchars($iconUrl) ?>" type="image/png">
    <?php endif; ?>
    <meta name="description" content="<?= htmlspecialchars($siteDescription) ?>">
    <link rel="stylesheet" href="<?= SecureAccess::buildUrl('css/admin.css') ?>">
    <style><?= $customCss ?></style>
</head>
<body class="<?= $bodyClass ?>">
    <?php include 'header.php'; ?>
    
    <div class="admin-wrapper">
        <?php include 'sidebar.php'; ?>
        
        <main class="admin-content">
            <?php
            switch ($page) {
                case 'users':
                    include __DIR__ . '/../views/users.php';
                    break;
                case 'khoa':
                    include __DIR__ . '/../views/khoa.php';
                    break;
                case 'lop':
                    include __DIR__ . '/../views/lop.php';
                    break;
                case 'diem':
                    include __DIR__ . '/../views/diem.php';
                    break;
                case 'activities':
                    include __DIR__ . '/../views/activities.php';
                    break;
                case 'thamgia':
                    include __DIR__ . '/../views/thamgia.php';
                    break;
                case 'khenthuong':
                    include __DIR__ . '/../views/khenthuong.php';
                    break;
                case 'news':
                    include __DIR__ . '/../views/news.php';
                    break;
                case 'documents':
                    include __DIR__ . '/../views/documents.php';
                    break;
                case 'doanphi':
                    include __DIR__ . '/../views/doanphi.php';
                    break;
                case 'banch':
                    include __DIR__ . '/../views/banch.php';
                    break;
                case 'chatbot':
                    include __DIR__ . '/../views/chatbot/chatbot_ui.php';
                    break;
                case 'settings':
                    include __DIR__ . '/../views/settings.php';
                    break;
                case 'thungrac':
                    include __DIR__ . '/../views/thungrac.php';
                    break;
                default:
                    include __DIR__ . '/../views/dashboard.php';
            }
            ?>
        </main>
    </div>
    
    <?php include 'footer.php'; ?>
    
    <script src="<?= SecureAccess::buildUrl('js/admin.js') ?>"></script>
    <?php if ($page === 'banch'): ?>
        <script src="<?= SecureAccess::buildUrl('js/banch.js') ?>"></script>
    <?php endif; ?>
</body>
</html>
<?php
if (ob_get_level() > 0) {
    ob_end_flush();
}
?>

