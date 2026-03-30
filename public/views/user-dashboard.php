<?php
$db = Database::getInstance()->getConnection();
$userId = $_SESSION['user_id'] ?? 0;

if (!$userId) {
    header('Location: ' . PublicAccess::buildUrl('home'));
    exit();
}

$stmt = $db->prepare("SELECT * FROM sinhvien WHERE id = ?");
$stmt->execute([$userId]);
$user = $stmt->fetch();

$stmt = $db->prepare("SELECT COUNT(*) as count FROM thamgia WHERE id_sinhvien = ?");
$stmt->execute([$userId]);
$activityCount = $stmt->fetch()['count'];

$stmt = $db->prepare("SELECT SUM(h.diem) as total FROM thamgia t 
                      JOIN hoatdong h ON t.id_hoatdong = h.id 
                      WHERE t.id_sinhvien = ? AND t.trang_thai = 'approved'");
$stmt->execute([$userId]);
$totalPoints = $stmt->fetch()['total'] ?? 0;
?>

<div class="dashboard-container">
    <div class="container">
        <h1><?= $lang['dashboard']['title'] ?></h1>
        
        <div class="dashboard-grid">
            <div class="dashboard-card">
                <div class="user-profile">
                    <?php if ($user['anh']): ?>
                        <img src="uploads/<?= htmlspecialchars($user['anh']) ?>" alt="Avatar" class="user-avatar">
                    <?php else: ?>
                        <div class="user-avatar-default"><?= substr($user['hoten'], 0, 1) ?></div>
                    <?php endif; ?>
                    <h2><?= htmlspecialchars($user['hoten']) ?></h2>
                    <p class="user-code"><?= htmlspecialchars($user['ma_sinhvien']) ?></p>
                    <p><?= htmlspecialchars($user['email']) ?></p>
                </div>
            </div>

            <div class="dashboard-card">
                <h3><?= $lang['dashboard']['statistics'] ?></h3>
                <div class="stats-list">
                    <div class="stat-item">
                        <span class="stat-label"><?= $lang['dashboard']['activities_joined'] ?></span>
                        <span class="stat-value"><?= $activityCount ?></span>
                    </div>
                    <div class="stat-item">
                        <span class="stat-label"><?= $lang['dashboard']['total_points'] ?></span>
                        <span class="stat-value"><?= $totalPoints ?></span>
                    </div>
                </div>
            </div>
        </div>

        <div class="dashboard-activities">
            <h3><?= $lang['dashboard']['recent_activities'] ?></h3>
            <?php
            $stmt = $db->prepare("SELECT h.*, t.trang_thai, t.ngay_thamgia 
                                  FROM thamgia t 
                                  JOIN hoatdong h ON t.id_hoatdong = h.id 
                                  WHERE t.id_sinhvien = ? 
                                  ORDER BY t.ngay_thamgia DESC LIMIT 10");
            $stmt->execute([$userId]);
            $userActivities = $stmt->fetchAll();
            ?>
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th><?= $lang['dashboard']['activity_name'] ?></th>
                            <th><?= $lang['dashboard']['date'] ?></th>
                            <th><?= $lang['dashboard']['points'] ?></th>
                            <th><?= $lang['dashboard']['status'] ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($userActivities as $activity): ?>
                            <tr>
                                <td><?= htmlspecialchars($activity['ten_hoatdong']) ?></td>
                                <td><?= Helper::formatDate($activity['ngay_dienra']) ?></td>
                                <td><?= $activity['diem'] ?></td>
                                <td>
                                    <?php
                                    $statusClass = [
                                        'pending' => 'status-pending',
                                        'approved' => 'status-approved',
                                        'rejected' => 'status-rejected'
                                    ];
                                    ?>
                                    <span class="status-badge <?= $statusClass[$activity['trang_thai']] ?>">
                                        <?= $lang['dashboard']['status_' . $activity['trang_thai']] ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
