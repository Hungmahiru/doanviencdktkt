<?php
require_once __DIR__ . '/../controllers/AdminController.php';
$adminController = new AdminController();
$stats = $adminController->getDashboardStats();
$recentActivities = $adminController->getRecentActivities(5);

$db = Database::getInstance()->getConnection();

$stmt = $db->query("SELECT k.ten_khoa, COUNT(s.id) as total 
                    FROM khoa k 
                    LEFT JOIN lop l ON k.id = l.id_khoa 
                    LEFT JOIN sinhvien s ON l.id = s.id_lop 
                    GROUP BY k.id 
                    ORDER BY total DESC 
                    LIMIT 5");
$khoaStats = $stmt->fetchAll();

$stmt = $db->query("SELECT DATE_FORMAT(ngay_dienra, '%Y-%m') as month, COUNT(*) as total 
                    FROM hoatdong 
                    WHERE ngay_dienra >= DATE_SUB(NOW(), INTERVAL 6 MONTH) 
                    GROUP BY month 
                    ORDER BY month");
$activityTrend = $stmt->fetchAll();

$stmt = $db->query("SELECT 
                        SUM(CASE WHEN trang_thai = 'da_dong' THEN 1 ELSE 0 END) as paid,
                        SUM(CASE WHEN trang_thai = 'chua_dong' THEN 1 ELSE 0 END) as unpaid
                    FROM doanphi");
$doanphiStats = $stmt->fetch();
?>

<div class="page-header">
    <h2><?= $lang['dashboard']['title'] ?></h2>
    <p><?= $lang['dashboard']['subtitle'] ?></p>
</div>

<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-icon" style="background: #3b82f6;">
            <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="white" stroke-width="2">
                <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                <circle cx="9" cy="7" r="4"></circle>
                <path d="M23 21v-2a4 4 0 0 0-3-3.87"></path>
                <path d="M16 3.13a4 4 0 0 1 0 7.75"></path>
            </svg>
        </div>
        <div class="stat-content">
            <h3><?= $stats['total_students'] ?></h3>
            <p><?= $lang['dashboard']['students'] ?></p>
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-icon" style="background: #10b981;">
            <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="white" stroke-width="2">
                <rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect>
                <line x1="16" y1="2" x2="16" y2="6"></line>
                <line x1="8" y1="2" x2="8" y2="6"></line>
                <line x1="3" y1="10" x2="21" y2="10"></line>
            </svg>
        </div>
        <div class="stat-content">
            <h3><?= $stats['total_activities'] ?></h3>
            <p><?= $lang['dashboard']['activities'] ?></p>
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-icon" style="background: #8b5cf6;">
            <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="white" stroke-width="2">
                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                <polyline points="14 2 14 8 20 8"></polyline>
            </svg>
        </div>
        <div class="stat-content">
            <h3><?= $stats['total_news'] ?></h3>
            <p><?= $lang['dashboard']['news'] ?></p>
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-icon" style="background: #f59e0b;">
            <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="white" stroke-width="2">
                <circle cx="12" cy="12" r="10"></circle>
                <polyline points="12 6 12 12 16 14"></polyline>
            </svg>
        </div>
        <div class="stat-content">
            <h3><?= $stats['pending_registrations'] ?></h3>
            <p><?= $lang['dashboard']['pending'] ?></p>
        </div>
    </div>
</div>

<div class="charts-grid">
    <div class="card">
        <div class="card-header">
            <h3>Sinh viên theo Khoa</h3>
        </div>
        <div class="card-body">
            <canvas id="khoaChart" height="300"></canvas>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3>Xu hướng hoạt động 6 tháng</h3>
        </div>
        <div class="card-body">
            <canvas id="activityTrendChart" height="300"></canvas>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3>Tình trạng đoàn phí</h3>
        </div>
        <div class="card-body">
            <canvas id="doanphiChart" height="300"></canvas>
        </div>
    </div>
</div>

<div class="content-grid">
    <div class="card">
        <div class="card-header">
            <h3><?= $lang['dashboard']['recent_activities'] ?></h3>
            <a href="<?= $adminUrl ?>dashboard?p=<?= SecureAccess::encryptPage('activities') ?>" class="btn-link"><?= $lang['dashboard']['view_all'] ?></a>
        </div>
        <div class="card-body">
            <table class="data-table data-table-compact">
                <thead>
                    <tr>
                        <th><?= $lang['dashboard']['activity_name'] ?></th>
                        <th><?= $lang['dashboard']['date'] ?></th>
                        <th><?= $lang['dashboard']['points'] ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recentActivities as $activity): ?>
                        <tr>
                            <td><?= htmlspecialchars($activity['ten_hoatdong']) ?></td>
                            <td><?= Helper::formatDate($activity['ngay_dienra']) ?></td>
                            <td><span class="badge"><?= $activity['diem'] ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
const khoaLabels = <?= json_encode(array_column($khoaStats, 'ten_khoa')) ?>;
const khoaData = <?= json_encode(array_column($khoaStats, 'total')) ?>;

const khoaChart = new Chart(document.getElementById('khoaChart'), {
    type: 'bar',
    data: {
        labels: khoaLabels,
        datasets: [{
            label: 'Số sinh viên',
            data: khoaData,
            backgroundColor: [
                'rgba(59, 130, 246, 0.8)',
                'rgba(16, 185, 129, 0.8)',
                'rgba(139, 92, 246, 0.8)',
                'rgba(245, 158, 11, 0.8)',
                'rgba(239, 68, 68, 0.8)'
            ],
            borderColor: [
                'rgb(59, 130, 246)',
                'rgb(16, 185, 129)',
                'rgb(139, 92, 246)',
                'rgb(245, 158, 11)',
                'rgb(239, 68, 68)'
            ],
            borderWidth: 2,
            borderRadius: 8
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: {
                display: false
            }
        },
        scales: {
            y: {
                beginAtZero: true,
                ticks: {
                    stepSize: 1
                }
            }
        }
    }
});

const activityLabels = <?= json_encode(array_column($activityTrend, 'month')) ?>;
const activityData = <?= json_encode(array_column($activityTrend, 'total')) ?>;

const activityChart = new Chart(document.getElementById('activityTrendChart'), {
    type: 'line',
    data: {
        labels: activityLabels,
        datasets: [{
            label: 'Số hoạt động',
            data: activityData,
            borderColor: 'rgb(16, 185, 129)',
            backgroundColor: 'rgba(16, 185, 129, 0.1)',
            tension: 0.4,
            fill: true,
            borderWidth: 3
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: {
                display: false
            }
        },
        scales: {
            y: {
                beginAtZero: true,
                ticks: {
                    stepSize: 1
                }
            }
        }
    }
});

const doanphiChart = new Chart(document.getElementById('doanphiChart'), {
    type: 'doughnut',
    data: {
        labels: ['Đã đóng', 'Chưa đóng'],
        datasets: [{
            data: [<?= $doanphiStats['paid'] ?? 0 ?>, <?= $doanphiStats['unpaid'] ?? 0 ?>],
            backgroundColor: [
                'rgba(16, 185, 129, 0.8)',
                'rgba(239, 68, 68, 0.8)'
            ],
            borderColor: [
                'rgb(16, 185, 129)',
                'rgb(239, 68, 68)'
            ],
            borderWidth: 2
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: {
                position: 'bottom'
            }
        }
    }
});
</script>
