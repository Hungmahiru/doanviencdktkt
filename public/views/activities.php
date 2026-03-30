<?php
$db = Database::getInstance()->getConnection();
$stmt = $db->query("SELECT * FROM hoatdong ORDER BY ngay_dienra DESC LIMIT 20");
$activities = $stmt->fetchAll();

$statusFilter = $_GET['status'] ?? 'all';
$validFilters = ['all', 'not_joined', 'pending', 'joined'];
if (!in_array($statusFilter, $validFilters, true)) {
    $statusFilter = 'all';
}

if (!function_exists('renderActivityStatusIcon')) {
    function renderActivityStatusIcon(string $statusKey, string $size = 'large'): string
    {
        $paths = [
            'joined' => 'M9 16.17L4.83 12l-1.42 1.41L9 19l12-12-1.41-1.41z',
            'pending' => 'M12 4a8 8 0 100 16 8 8 0 000-16zm.5 4h-1v5l4.25 2.52.5-.86-3.75-2.16V8z',
            'not_joined' => 'M12 4a8 8 0 100 16 8 8 0 000-16zm1 7h3v2h-3v3h-2v-3H8v-2h3V8h2v3z',
        ];

        $path = $paths[$statusKey] ?? $paths['not_joined'];
        $dimension = $size === 'small' ? 'width="18" height="18"' : 'width="24" height="24"';

        return '<svg ' . $dimension . ' viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="' . $path . '"/></svg>';
    }
}

$userParticipation = [];
if ($isLoggedIn) {
    $participationStmt = $db->prepare('SELECT id_hoatdong, trang_thai, ngay_thamgia FROM thamgia WHERE id_sinhvien = ?');
    $participationStmt->execute([$_SESSION['user_id']]);
    foreach ($participationStmt->fetchAll() as $row) {
        $userParticipation[(int)$row['id_hoatdong']] = $row;
    }
}

$preparedActivities = [];
$statusCounts = [
    'not_joined' => 0,
    'pending' => 0,
    'joined' => 0,
];

foreach ($activities as $activity) {
    $activityId = (int)$activity['id'];
    $participation = $userParticipation[$activityId] ?? null;
    $status = $participation['trang_thai'] ?? null;

    $statusClass = 'status-none';
    $statusLabel = $lang['activities']['status_none'] ?? 'Chưa tham gia';
    $statusKey = 'not_joined';

    if ($status === 'approved') {
        $statusClass = 'status-approved';
        $statusLabel = $lang['activities']['status_approved'] ?? 'Đã duyệt';
        $statusKey = 'joined';
    } elseif ($status === 'pending') {
        $statusClass = 'status-pending';
        $statusLabel = $lang['activities']['status_pending'] ?? 'Chờ duyệt';
        $statusKey = 'pending';
    } elseif ($status === 'rejected') {
        $statusClass = 'status-rejected';
        $statusLabel = $lang['activities']['status_rejected'] ?? 'Bị từ chối';
        $statusKey = 'not_joined';
    }

    if (!array_key_exists($statusKey, $statusCounts)) {
        $statusCounts[$statusKey] = 0;
    }
    $statusCounts[$statusKey]++;

    $joinedDate = $participation && !empty($participation['ngay_thamgia'])
        ? date('d/m/Y', strtotime($participation['ngay_thamgia']))
        : null;

    $dateTimestamp = strtotime($activity['ngay_dienra']);
    $day = date('d', $dateTimestamp);
    $month = date('m', $dateTimestamp);
    $year = date('Y', $dateTimestamp);

    $rawDescription = trim((string)($activity['mota'] ?? ''));
    if ($rawDescription === '') {
        $rawDescription = $lang['activities']['no_description'] ?? 'Chưa có mô tả chi tiết.';
    }

    $maxLength = 180;
    if (function_exists('mb_strlen')) {
        $description = mb_strlen($rawDescription) > $maxLength
            ? mb_substr($rawDescription, 0, $maxLength) . '…'
            : $rawDescription;
    } else {
        $description = strlen($rawDescription) > $maxLength
            ? substr($rawDescription, 0, $maxLength) . '…'
            : $rawDescription;
    }

    $location = trim((string)($activity['dia_diem'] ?? ''));
    $points = (string)$activity['diem'];

    $registerDisabled = in_array($status, ['pending', 'approved'], true);
    $buttonStateClass = '';
    if ($statusKey === 'pending') {
        $buttonStateClass = 'is-pending';
    } elseif ($statusKey === 'joined') {
        $buttonStateClass = 'is-joined';
    }
    $buttonIcon = renderActivityStatusIcon($statusKey, 'small');
    if ($status === 'approved') {
        $buttonLabel = $lang['activities']['already_joined'] ?? 'Đã tham gia';
    } elseif ($status === 'pending') {
        $buttonLabel = $lang['activities']['pending_label'] ?? 'Đang chờ duyệt';
    } elseif ($status === 'rejected') {
        $buttonLabel = $lang['activities']['register_again'] ?? 'Tham gia lại';
    } else {
        $buttonLabel = $lang['activities']['register'] ?? 'Tham gia';
    }

    $preparedActivities[] = [
        'id' => $activityId,
        'title' => $activity['ten_hoatdong'],
        'points' => $points,
        'description' => $description,
        'day' => $day,
        'month' => $month,
        'year' => $year,
        'month_text' => sprintf('Thg %02d', (int)$month),
        'status_class' => $statusClass,
        'status_label' => $statusLabel,
        'status_key' => $statusKey,
        'status_raw' => $status,
        'joined_date' => $joinedDate,
        'date_display' => date('d/m/Y', $dateTimestamp),
        'location' => $location,
        'register_disabled' => $registerDisabled,
        'button_label' => $buttonLabel,
        'button_state_class' => $buttonStateClass,
        'button_icon' => $buttonIcon,
        'card_class' => 'status-card-' . $statusKey,
        'card_icon' => renderActivityStatusIcon($statusKey, 'large'),
        'badge_icon' => renderActivityStatusIcon($statusKey, 'small'),
    ];
}

$totalActivities = count($preparedActivities);
$filteredActivities = array_values(array_filter($preparedActivities, static function ($item) use ($statusFilter) {
    if ($statusFilter === 'all') {
        return true;
    }
    return ($item['status_key'] ?? 'not_joined') === $statusFilter;
}));

$filterTabs = [
    'all' => [
        'label' => $lang['activities']['filter_all'] ?? 'Tất cả',
        'count' => $totalActivities,
    ],
    'not_joined' => [
        'label' => $lang['activities']['filter_not_joined'] ?? 'Chưa tham gia',
        'count' => $statusCounts['not_joined'] ?? 0,
    ],
    'pending' => [
        'label' => $lang['activities']['filter_pending'] ?? 'Chờ duyệt',
        'count' => $statusCounts['pending'] ?? 0,
    ],
    'joined' => [
        'label' => $lang['activities']['filter_joined'] ?? 'Đã tham gia',
        'count' => $statusCounts['joined'] ?? 0,
    ],
];

$buildFilterUrl = static function (string $statusKey): string {
    return PublicAccess::buildUrl('activities', ['status' => $statusKey]) . '#activities';
};
$statusIconSets = [
    'badge' => [
        'not_joined' => renderActivityStatusIcon('not_joined', 'small'),
        'pending' => renderActivityStatusIcon('pending', 'small'),
        'joined' => renderActivityStatusIcon('joined', 'small'),
    ],
    'card' => [
        'not_joined' => renderActivityStatusIcon('not_joined', 'large'),
        'pending' => renderActivityStatusIcon('pending', 'large'),
        'joined' => renderActivityStatusIcon('joined', 'large'),
    ],
];
?>

<div class="page-header">
    <div class="container">
        <h1><?= $lang['activities']['title'] ?></h1>
        <p><?= $lang['activities']['subtitle'] ?></p>
    </div>
</div>

<div class="activities-section" id="activities">
    <div class="container">
        <?php if (!empty($preparedActivities)): ?>
            <div
                class="activity-status-tabs"
                data-status-tabs
                data-filter-mode="server"
                data-active-filter="<?= htmlspecialchars($statusFilter, ENT_QUOTES, 'UTF-8') ?>"
                role="group"
                aria-label="Lọc hoạt động theo trạng thái"
            >
                <?php foreach ($filterTabs as $key => $tab): ?>
                    <?php
                        $isActive = $statusFilter === $key;
                        $url = $buildFilterUrl($key);
                    ?>
                    <a
                        href="<?= htmlspecialchars($url, ENT_QUOTES, 'UTF-8') ?>"
                        class="status-tab<?= $isActive ? ' is-active' : '' ?>"
                        data-filter="<?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') ?>"
                        role="button"
                        aria-pressed="<?= $isActive ? 'true' : 'false' ?>"
                    >
                        <span class="status-tab-label"><?= htmlspecialchars($tab['label'], ENT_QUOTES, 'UTF-8') ?></span>
                        <span class="status-tab-count" data-count-key="<?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') ?>">
                            <?= number_format($tab['count']) ?>
                        </span>
                    </a>
                <?php endforeach; ?>
            </div>

            <div class="activities-empty" data-activity-empty<?= empty($filteredActivities) ? '' : ' hidden' ?>>
                <div class="activities-empty-card">
                    <span class="activities-empty-icon" aria-hidden="true">
                        <svg width="36" height="36" viewBox="0 0 24 24" fill="currentColor">
                            <path d="M12 2a10 10 0 100 20 10 10 0 000-20zm1 15h-2v-2h2v2zm0-4h-2V7h2v6z"/>
                        </svg>
                    </span>
                    <p><?= $lang['activities']['empty_filter'] ?? 'Không có hoạt động trong danh mục này.' ?></p>
                </div>
            </div>

            <div class="activities-grid<?= empty($filteredActivities) ? ' is-hidden' : '' ?>" data-activities-grid>
                <?php foreach ($filteredActivities as $item): ?>
                    <div
                        class="activity-card <?= htmlspecialchars($item['card_class'], ENT_QUOTES, 'UTF-8') ?>"
                        data-activity-id="<?= $item['id'] ?>"
                        data-status="<?= htmlspecialchars($item['status_key'], ENT_QUOTES, 'UTF-8') ?>"
                    >
                        <div class="activity-card-body">
                            <div class="activity-card-header">
                                <div class="activity-card-date">
                                    <span class="activity-card-day"><?= $item['day'] ?></span>
                                    <div class="activity-card-date-meta">
                                        <span class="activity-card-month"><?= htmlspecialchars($item['month_text'], ENT_QUOTES, 'UTF-8') ?></span>
                                        <span class="activity-card-year"><?= $item['year'] ?></span>
                                    </div>
                                </div>
                                <span class="activity-score-badge">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                        <path d="M12 2a10 10 0 1010 10A10 10 0 0012 2zm1 14h-2v-2h2zm0-4h-2V7h2z"/>
                                    </svg>
                                    +<?= htmlspecialchars($item['points'], ENT_QUOTES, 'UTF-8') ?>
                                    <?= $lang['activities']['score_unit'] ?? 'điểm' ?>
                                </span>
                            </div>

                            <div class="activity-card-content">
                                <div class="activity-card-info">
                                    <span
                                        class="activity-card-icon status-icon-<?= htmlspecialchars($item['status_key'], ENT_QUOTES, 'UTF-8') ?>"
                                        data-status-icon="<?= htmlspecialchars($item['status_key'], ENT_QUOTES, 'UTF-8') ?>"
                                    >
                                        <?= $item['card_icon'] ?>
                                    </span>
                                    <div class="activity-card-title-group">
                                        <h3><?= htmlspecialchars($item['title'], ENT_QUOTES, 'UTF-8') ?></h3>
                                        <?php if ($item['location'] !== ''): ?>
                                            <span class="activity-card-location">
                                                <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                                    <path d="M12 2a7 7 0 00-7 7c0 5.25 7 13 7 13s7-7.75 7-13a7 7 0 00-7-7zm0 9.5a2.5 2.5 0 112.5-2.5A2.5 2.5 0 0112 11.5z"/>
                                                </svg>
                                                <?= htmlspecialchars($item['location'], ENT_QUOTES, 'UTF-8') ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <p class="activity-card-description"><?= htmlspecialchars($item['description'], ENT_QUOTES, 'UTF-8') ?></p>
                            </div>

                            <div class="activity-card-meta">
                                <span
                                    class="status-badge <?= htmlspecialchars($item['status_class'], ENT_QUOTES, 'UTF-8') ?>"
                                    data-status-label
                                    data-status-key="<?= htmlspecialchars($item['status_key'], ENT_QUOTES, 'UTF-8') ?>"
                                >
                                    <span class="status-badge-icon"><?= $item['badge_icon'] ?></span>
                                    <span class="status-badge-text"><?= htmlspecialchars($item['status_label'], ENT_QUOTES, 'UTF-8') ?></span>
                                </span>
                                <?php if ($item['joined_date']): ?>
                                    <span class="activity-meta-info" data-joined-date>
                                        <?= ($lang['activities']['joined_on'] ?? 'Đăng ký ngày') . ' ' . $item['joined_date'] ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                            <div class="activity-card-footer" data-feedback-container>
                                <?php if ($isLoggedIn): ?>
                                    <button
                                        type="button"
                                        class="activity-register-btn<?= $item['button_state_class'] ? ' ' . htmlspecialchars($item['button_state_class'], ENT_QUOTES, 'UTF-8') : '' ?>"
                                        data-activity-id="<?= $item['id'] ?>"
                                        data-activity-name="<?= htmlspecialchars($item['title'], ENT_QUOTES, 'UTF-8') ?>"
                                        data-activity-date="<?= htmlspecialchars($item['date_display'], ENT_QUOTES, 'UTF-8') ?>"
                                        data-initial-label="<?= htmlspecialchars($item['button_label'], ENT_QUOTES, 'UTF-8') ?>"
                                        <?= $item['register_disabled'] ? 'disabled' : '' ?>
                                    >
                                        <span class="activity-register-btn-icon"><?= $item['button_icon'] ?></span>
                                        <span class="activity-register-btn-text"><?= htmlspecialchars($item['button_label'], ENT_QUOTES, 'UTF-8') ?></span>
                                    </button>
                                <?php else: ?>
                                    <span class="activity-register-info"><?= $lang['activities']['login_to_register'] ?></span>
                                <?php endif; ?>
                                <div class="activity-feedback" data-feedback></div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="activities-empty activities-empty-standalone" data-activity-empty>
                <div class="activities-empty-card">
                    <span class="activities-empty-icon" aria-hidden="true">
                        <svg width="40" height="40" viewBox="0 0 24 24" fill="currentColor">
                            <path d="M12 2a10 10 0 100 20 10 10 0 000-20zm1 15h-2v-2h2v2zm0-4h-2V7h2v6z"/>
                        </svg>
                    </span>
                    <p><?= $lang['activities']['empty_overview'] ?? 'Hiện chưa có hoạt động nào.' ?></p>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>
<script>
window.activityStatusIconSets = <?= json_encode($statusIconSets, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
window.activityLang = {
  loading_title: <?= json_encode($lang['activities']['loading_title'] ?? 'Đang xử lý...', JSON_UNESCAPED_UNICODE) ?>,
  loading_desc: <?= json_encode($lang['activities']['loading_desc'] ?? 'Vui lòng chờ trong giây lát.', JSON_UNESCAPED_UNICODE) ?>,
  success_title: <?= json_encode($lang['activities']['success_title'] ?? 'Đăng ký thành công!', JSON_UNESCAPED_UNICODE) ?>,
  success_desc: <?= json_encode($lang['activities']['success_desc'] ?? 'Đăng ký thành công.', JSON_UNESCAPED_UNICODE) ?>,
  error_title: <?= json_encode($lang['activities']['error_title'] ?? 'Đăng ký thất bại', JSON_UNESCAPED_UNICODE) ?>,
  error_desc: <?= json_encode($lang['activities']['error_desc'] ?? 'Vui lòng thử lại sau hoặc liên hệ Ban tổ chức.', JSON_UNESCAPED_UNICODE) ?>,
  pending_label: <?= json_encode($lang['activities']['pending_label'] ?? 'Đang chờ duyệt', JSON_UNESCAPED_UNICODE) ?>,
  already_joined: <?= json_encode($lang['activities']['already_joined'] ?? 'Đã tham gia', JSON_UNESCAPED_UNICODE) ?>,
  register_label: <?= json_encode($lang['activities']['register'] ?? 'Tham gia', JSON_UNESCAPED_UNICODE) ?>
};
</script>
