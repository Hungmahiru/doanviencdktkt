<?php
$standaloneAuthPages = ['login', 'forgot-password'];
$isAuthPage = in_array($page, $standaloneAuthPages, true);

require_once __DIR__ . '/../../core/Settings.php';
$siteIconSetting = Settings::get('site_icon', '');
$siteIconUrl = $siteIconSetting
    ? rtrim(BASE_URL, '/') . '/public/uploads/' . ltrim($siteIconSetting, '/')
    : (rtrim(BASE_URL, '/') . '/public/images/doan.png');
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CDKTKT - Hệ thống quản lý đoàn viên</title>
    <link rel="icon" href="<?= htmlspecialchars($siteIconUrl) ?>" type="image/png">
    <link rel="stylesheet" href="css/style.css">
</head>
<body class="<?= $isAuthPage ? 'auth-body' : '' ?>">
    <?php if (!$isAuthPage) { include 'header.php'; } ?>
    
    <main class="<?= $isAuthPage ? 'auth-main' : 'main-content' ?>">
        <?php
        switch ($page) {
            case 'login':
                include __DIR__ . '/../views/login.php';
                break;
            case 'forgot-password':
                include __DIR__ . '/../views/forgot-password.php';
                break;
            case 'news':
                include __DIR__ . '/../views/news.php';
                break;
            case 'activities':
                include __DIR__ . '/../views/activities.php';
                break;
            case 'documents':
                include __DIR__ . '/../views/documents.php';
                break;
            case 'profile':
                if ($isLoggedIn) {
                    include __DIR__ . '/../views/profile.php';
                } else {
                    include __DIR__ . '/../views/home.php';
                }
                break;
            case 'diem':
                if ($isLoggedIn) {
                    include __DIR__ . '/../views/diem.php';
                } else {
                    include __DIR__ . '/../views/home.php';
                }
                break;
            case 'khenthuong':
                if ($isLoggedIn) {
                    include __DIR__ . '/../views/khenthuong.php';
                } else {
                    include __DIR__ . '/../views/home.php';
                }
                break;
            case 'doanphi':
                if ($isLoggedIn) {
                    include __DIR__ . '/../views/doanphi.php';
                } else {
                    include __DIR__ . '/../views/home.php';
                }
                break;
            case 'bch':
                if ($isLoggedIn) {
                    include __DIR__ . '/../views/bch.php';
                } else {
                    include __DIR__ . '/../views/home.php';
                }
                break;
            case 'dashboard':
                if ($isLoggedIn) {
                    include __DIR__ . '/../views/user-dashboard.php';
                } else {
                    include __DIR__ . '/../views/home.php';
                }
                break;
            default:
                include __DIR__ . '/../views/home.php';
        }
        ?>
    </main>
    
    <?php if (!$isAuthPage) { include 'footer.php'; include 'chatbot.php'; } ?>
    
    <script src="js/main.js"></script>
    <?php if ($isAuthPage) { ?>
        <?php if ($page === 'login'): ?>
            <script src="js/login.js"></script>
        <?php else: ?>
            <script src="js/forgot-password.js"></script>
        <?php endif; ?>
    <?php } else { ?>
        <script src="chatbot/chatbot.js"></script>
        <?php if ($page === 'news'): ?>
            <script src="js/news.js"></script>
        <?php elseif ($page === 'activities'): ?>
            <script src="js/activities.js"></script>
        <?php endif; ?>
    <?php } ?>
</body>
</html>

