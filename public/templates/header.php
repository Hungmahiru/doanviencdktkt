<?php
$notificationsRaw = [];
$latestFeeStatus = [
    'label' => $lang['account_dropdown']['fees_none'] ?? 'Chưa có dữ liệu',
    'class' => 'fee-status-none',
    'detail' => ''
];
try {
    $db = Database::getInstance()->getConnection();

    $newsRows = $db->query("SELECT id, title, upload_date AS date, noi_dung FROM tintuc WHERE is_visible = 1 ORDER BY upload_date DESC LIMIT 3")->fetchAll();
    foreach ($newsRows as $row) {
        $timestamp = strtotime($row['date'] ?? '') ?: time();
        $notificationsRaw[] = [
            'title' => $row['title'] ?? '',
            'body' => mb_substr(strip_tags($row['noi_dung'] ?? ''), 0, 80),
            'timestamp' => $timestamp,
            'link' => PublicAccess::buildUrl('news', ['id' => (int)$row['id']]),
            'type' => $lang['notifications']['news'] ?? 'Tin tức mới'
        ];
    }

    $activityRows = $db->query("SELECT id, ten_hoatdong, ngay_dienra AS date, mota FROM hoatdong ORDER BY ngay_dienra DESC LIMIT 3")->fetchAll();
    foreach ($activityRows as $row) {
        $timestamp = strtotime($row['date'] ?? '') ?: time();
        $notificationsRaw[] = [
            'title' => $row['ten_hoatdong'] ?? '',
            'body' => mb_substr(strip_tags($row['mota'] ?? ''), 0, 80),
            'timestamp' => $timestamp,
            'link' => PublicAccess::buildUrl('activities'),
            'type' => $lang['notifications']['activity'] ?? 'Hoạt động mới'
        ];
    }

    $documentRows = $db->query("SELECT id, tieu_de, ngay_dang AS date FROM tai_lieu WHERE hien_thi = 1 ORDER BY ngay_dang DESC LIMIT 3")->fetchAll();
    foreach ($documentRows as $row) {
        $timestamp = strtotime($row['date'] ?? '') ?: time();
        $notificationsRaw[] = [
            'title' => $row['tieu_de'] ?? '',
            'body' => $lang['notifications']['document_body'] ?? 'Có tài liệu mới được đăng.',
            'timestamp' => $timestamp,
            'link' => PublicAccess::buildUrl('documents'),
            'type' => $lang['notifications']['document'] ?? 'Tài liệu mới'
        ];
    }

    if (!empty($isLoggedIn) && !empty($_SESSION['user_id'])) {
        $feeStmt = $db->prepare('SELECT trang_thai, ngay_dong, so_tien FROM doanphi WHERE id_sinhvien = ? ORDER BY ngay_dong DESC, id DESC LIMIT 1');
        $feeStmt->execute([$_SESSION['user_id']]);
        $latestFee = $feeStmt->fetch();
        if ($latestFee) {
            $statusRaw = (string)($latestFee['trang_thai'] ?? '');
            if ($statusRaw === 'da_dong') {
                $latestFeeStatus['label'] = $lang['account_dropdown']['fees_paid'] ?? 'Đã đóng';
                $latestFeeStatus['class'] = 'fee-status-paid';
                $latestFeeStatus['detail'] = Helper::formatDate($latestFee['ngay_dong'] ?? '') ?: '';
            } elseif ($statusRaw === 'chua_dong') {
                $latestFeeStatus['label'] = $lang['account_dropdown']['fees_unpaid'] ?? 'Chưa đóng';
                $latestFeeStatus['class'] = 'fee-status-unpaid';
                $latestFeeStatus['detail'] = Helper::formatDate($latestFee['ngay_dong'] ?? '') ?: '';
            } else {
                $latestFeeStatus['label'] = $lang['account_dropdown']['fees_none'] ?? 'Chưa có dữ liệu';
                $latestFeeStatus['class'] = 'fee-status-none';
                $latestFeeStatus['detail'] = '';
            }
        }
    }
} catch (Exception $e) {
    $notificationsRaw = [];
}

$notificationsRaw = array_filter($notificationsRaw, static function ($item) {
    return !empty($item['timestamp']);
});

usort($notificationsRaw, static function ($a, $b) {
    return ($b['timestamp'] ?? 0) <=> ($a['timestamp'] ?? 0);
});

$notificationsRaw = array_slice($notificationsRaw, 0, 6);

$notificationsList = array_map(static function ($item) {
    return [
        'title' => $item['title'],
        'body' => $item['body'],
        'date' => Helper::formatDate(date('Y-m-d', (int)$item['timestamp'])),
        'link' => $item['link'],
        'type' => $item['type']
    ];
}, $notificationsRaw);

$notificationsJson = htmlspecialchars(json_encode($notificationsList, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
$hasNotifications = !empty($notificationsList);
?>
<header class="header">
    <div class="container">
        <div class="logo">
            <img src="<?= rtrim(BASE_URL, '/') . '/public/images/logo.png' ?>" alt="Logo" onerror="this.style.display='none'">
            <span><?= $lang['site_name'] ?></span>
        </div>
        <nav class="nav-links">
            <?php if ($isLoggedIn): ?>
                <a href="<?= PublicAccess::buildUrl('home') ?>" class="<?= $page === 'home' ? 'active' : '' ?>"><?= $lang['menu']['home'] ?></a>
                <a href="<?= PublicAccess::buildUrl('activities') ?>" class="<?= $page === 'activities' ? 'active' : '' ?>"><?= $lang['menu']['activities'] ?></a>
                <a href="<?= PublicAccess::buildUrl('documents') ?>" class="<?= $page === 'documents' ? 'active' : '' ?>"><?= $lang['menu']['documents'] ?></a>
                <a href="<?= PublicAccess::buildUrl('diem') ?>" class="<?= $page === 'diem' ? 'active' : '' ?>"><?= $lang['menu']['scores'] ?></a>
                <a href="<?= PublicAccess::buildUrl('khenthuong') ?>" class="<?= $page === 'khenthuong' ? 'active' : '' ?>"><?= $lang['menu']['rewards'] ?></a>
                <a href="<?= PublicAccess::buildUrl('bch') ?>" class="<?= $page === 'bch' ? 'active' : '' ?>"><?= $lang['menu']['board'] ?></a>
            <?php else: ?>
                <a href="<?= PublicAccess::buildUrl('home') ?>" class="<?= $page === 'home' ? 'active' : '' ?>"><?= $lang['menu']['home'] ?></a>
                <a href="<?= PublicAccess::buildUrl('activities') ?>" class="<?= $page === 'activities' ? 'active' : '' ?>"><?= $lang['menu']['activities'] ?></a>
                <a href="<?= PublicAccess::buildUrl('documents') ?>" class="<?= $page === 'documents' ? 'active' : '' ?>"><?= $lang['menu']['documents'] ?></a>
            <?php endif; ?>
            <div class="nav-mobile-actions">
                <button type="button" class="nav-mobile-link nav-mobile-bell" data-open-notifications>
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"></path>
                        <path d="M13.73 21a2 2 0 0 1-3.46 0"></path>
                    </svg>
                    <?php if ($hasNotifications): ?><span class="nav-bell-dot"></span><?php endif; ?>
                </button>
                <?php if ($isLoggedIn): ?>
                    <a href="<?= PublicAccess::buildUrl('profile') ?>" class="nav-mobile-link"><?= $lang['menu']['profile'] ?></a>
                    <a href="index.php?action=logout" class="nav-mobile-link nav-mobile-logout"><?= $lang['menu']['logout'] ?></a>
                <?php else: ?>
                    <a href="<?= PublicAccess::buildUrl('login') ?>" class="btn-login nav-mobile-login"><?= $lang['menu']['login'] ?></a>
                <?php endif; ?>
            </div>
        </nav>
        <div class="nav-actions">
            <button type="button" class="nav-bell" id="openNotifications" aria-label="<?= $lang['menu']['notifications'] ?>">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"></path>
                    <path d="M13.73 21a2 2 0 0 1-3.46 0"></path>
                </svg>
                <span class="nav-bell-dot" id="notificationsDot" <?= $hasNotifications ? '' : 'hidden' ?>></span>
            </button>
            <?php if ($isLoggedIn): ?>
                <details class="nav-account">
                    <summary class="nav-account-trigger">
                        <span class="nav-account-name"><?= htmlspecialchars($_SESSION['user_name'] ?? $lang['menu']['profile']) ?></span>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"></polyline></svg>
                    </summary>
                    <div class="nav-account-dropdown">
                        <div class="nav-account-info"><?= htmlspecialchars($_SESSION['user_name'] ?? $lang['menu']['profile']) ?></div>
                        <div class="nav-account-section">
                            <div class="nav-account-section-header">
                                <span><?= $lang['account_dropdown']['fees_label'] ?? 'Đoàn phí' ?></span>
                                <span class="nav-account-fee-badge <?= $latestFeeStatus['class'] ?>"><?= htmlspecialchars($latestFeeStatus['label'], ENT_QUOTES, 'UTF-8') ?></span>
                            </div>
                            <?php if (!empty($latestFeeStatus['detail'])): ?>
                                <small class="nav-account-section-note"><?= htmlspecialchars($latestFeeStatus['detail'], ENT_QUOTES, 'UTF-8') ?></small>
                            <?php endif; ?>
                            <a href="<?= PublicAccess::buildUrl('doanphi') ?>" class="nav-account-item nav-account-fee-link"><?= $lang['account_dropdown']['fees_view'] ?? 'Xem chi tiết' ?></a>
                        </div>
                        <a href="<?= PublicAccess::buildUrl('profile') ?>" class="nav-account-item profile">Thông tin</a>
                        <a href="index.php?action=logout" class="nav-account-item logout">Đăng xuất</a>
                    </div>
                </details>
            <?php else: ?>
                <a href="<?= PublicAccess::buildUrl('login') ?>" class="btn-login"><?= $lang['menu']['login'] ?></a>
            <?php endif; ?>
            <div class="mobile-menu-toggle">
                <span></span>
                <span></span>
                <span></span>
            </div>
        </div>
    </div>
    <div class="notifications-panel" id="notificationsPanel" hidden>
        <div class="notifications-header">
            <h4><?= $lang['notifications']['title'] ?></h4>
            <button type="button" id="closeNotifications" aria-label="<?= $lang['notifications']['close'] ?>">&times;</button>
        </div>
        <div class="notifications-body" id="notificationsBody"></div>
    </div>
    <div id="notificationsData"
         data-notifications="<?= $notificationsJson ?>"
         data-empty-text="<?= htmlspecialchars($lang['notifications']['empty'] ?? 'Hiện chưa có thông báo.', ENT_QUOTES, 'UTF-8') ?>"
         data-link-label="<?= htmlspecialchars($lang['notifications']['view_detail'] ?? 'Xem chi tiết', ENT_QUOTES, 'UTF-8') ?>"></div>
</header>
