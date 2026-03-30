<?php
$db = Database::getInstance()->getConnection();
$articleId = PublicAccess::getIdFromUrl('id') ?? 0;
$searchTerm = trim($_GET['q'] ?? '');
$month = trim($_GET['month'] ?? '');
$year = trim($_GET['year'] ?? '');
$sort = trim($_GET['sort'] ?? 'newest');
$pageNumber = max(1, (int)($_GET['page'] ?? 1));
$perPage = 9;

if ($articleId > 0) {
    $stmt = $db->prepare("SELECT * FROM tintuc WHERE is_visible = 1 AND id = ? LIMIT 1");
    $stmt->execute([$articleId]);
    $article = $stmt->fetch();

    if (!$article) {
        header('Location: ' . PublicAccess::buildUrl('news'));
        exit;
    }
?>

<div class="page-header news-detail-header">
    <div class="container">
        <a href="<?= PublicAccess::buildUrl('news') ?>" class="back-link"><?= $lang['news']['back_list'] ?? '← Quay lại danh sách' ?></a>
        <h1><?= htmlspecialchars($article['title']) ?></h1>
        <p class="news-meta"><?= Helper::formatDate($article['upload_date']) ?></p>
    </div>
</div>

<div class="news-detail">
    <div class="container">
        <?php if (!empty($article['image'])): ?>
            <div class="news-detail-image">
                <img src="<?= rtrim(BASE_URL, '/') . '/public/uploads/' . ltrim($article['image'], '/') ?>" alt="<?= htmlspecialchars($article['title']) ?>">
            </div>
        <?php endif; ?>
        <div class="news-detail-content">
            <?= $article['content'] ?>
        </div>
    </div>
</div>

<?php
    return;
}

$where = ['is_visible = 1'];
$params = [];

if ($searchTerm !== '') {
    $where[] = '(title LIKE ? OR content LIKE ?)';
    $params[] = '%' . $searchTerm . '%';
    $params[] = '%' . $searchTerm . '%';
}

if ($month !== '') {
    $where[] = 'MONTH(upload_date) = ?';
    $params[] = (int)$month;
}

if ($year !== '') {
    $where[] = 'YEAR(upload_date) = ?';
    $params[] = (int)$year;
}

$orderBy = $sort === 'oldest' ? 'upload_date ASC' : 'upload_date DESC';

$whereSql = implode(' AND ', $where);

$countStmt = $db->prepare("SELECT COUNT(*) FROM tintuc WHERE $whereSql");
$countStmt->execute($params);
$totalItems = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalItems / $perPage));
$pageNumber = min($pageNumber, $totalPages);
$offset = ($pageNumber - 1) * $perPage;

$listStmt = $db->prepare("SELECT * FROM tintuc WHERE $whereSql ORDER BY $orderBy LIMIT $perPage OFFSET $offset");
$listStmt->execute($params);
$newsList = $listStmt->fetchAll();
?>

<div class="page-header news-list-header">
    <div class="container">
        <h1><?= $lang['news']['title'] ?></h1>
        <p><?= $lang['news']['subtitle'] ?></p>
    </div>
</div>

<div class="news-filters">
    <div class="container news-filter-wrapper" id="newsFilterWrapper">
        <div class="news-filter-overlay" id="newsFilterOverlay"></div>
        <form method="get" class="news-filter-form" id="newsFilterForm">
            <input type="hidden" name="p" value="<?= htmlspecialchars($_GET['p'] ?? '') ?>">
            <div class="filter-row">
                <div class="filter-field">
                    <label><?= $lang['news']['search'] ?? 'Tìm kiếm' ?></label>
                    <input type="text" id="newsSearchInput" name="q" value="<?= htmlspecialchars($searchTerm) ?>" placeholder="<?= $lang['news']['search_placeholder'] ?? 'Nhập từ khóa...' ?>">
                </div>
                <div class="filter-field">
                    <label><?= $lang['news']['filter_month'] ?? 'Tháng' ?></label>
                    <select name="month" onchange="submitNewsFilter();">
                        <option value="">--</option>
                        <?php for ($m = 1; $m <= 12; $m++): ?>
                            <option value="<?= $m ?>" <?= $month == $m ? 'selected' : '' ?>><?= sprintf('%02d', $m) ?></option>
                        <?php endfor; ?>
                    </select>
                </div>
                <div class="filter-field">
                    <label><?= $lang['news']['filter_year'] ?? 'Năm' ?></label>
                    <select name="year" onchange="submitNewsFilter();">
                        <option value="">--</option>
                        <?php
                        $currentYear = (int)date('Y');
                        for ($y = $currentYear; $y >= $currentYear - 5; $y--): ?>
                            <option value="<?= $y ?>" <?= $year == $y ? 'selected' : '' ?>><?= $y ?></option>
                        <?php endfor; ?>
                    </select>
                </div>
                <div class="filter-field">
                    <label><?= $lang['news']['filter_sort'] ?? 'Sắp xếp' ?></label>
                    <select name="sort" onchange="submitNewsFilter();">
                        <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>><?= $lang['news']['sort_newest'] ?? 'Mới nhất' ?></option>
                        <option value="oldest" <?= $sort === 'oldest' ? 'selected' : '' ?>><?= $lang['news']['sort_oldest'] ?? 'Cũ nhất' ?></option>
                    </select>
                </div>
            </div>
        </form>
    </div>
</div>

<div class="news-section news-list">
    <div class="container">
        <?php if (empty($newsList)): ?>
            <p class="empty-state"><?= $lang['news']['empty'] ?? 'Chưa có tin tức phù hợp.' ?></p>
        <?php else: ?>
            <div class="news-grid">
                <?php foreach ($newsList as $item): ?>
                    <div class="news-card">
                        <?php if ($item['image']): ?>
                            <img src="<?= rtrim(BASE_URL, '/') . '/public/uploads/' . ltrim($item['image'], '/') ?>" alt="<?= htmlspecialchars($item['title']) ?>">
                        <?php endif; ?>
                        <div class="news-content">
                            <h3><?= htmlspecialchars($item['title']) ?></h3>
                            <p class="news-meta"><?= Helper::formatDate($item['upload_date']) ?></p>
                            <p><?= substr(strip_tags($item['content']), 0, 180) ?>...</p>
                            <a href="<?= PublicAccess::buildUrl('news', ['id' => (int)$item['id']]) ?>" class="btn btn-link"><?= $lang['news']['read_more'] ?></a>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <?php if ($totalPages > 1): ?>
                <div class="pagination">
                    <?php if ($pageNumber > 1): ?>
                        <a class="page-link" href="<?= PublicAccess::buildUrl('news', array_merge($_GET, ['page' => $pageNumber - 1, 'id' => null])) ?>">&laquo;</a>
                    <?php endif; ?>
                    <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                        <a class="page-link <?= $p === $pageNumber ? 'active' : '' ?>" href="<?= PublicAccess::buildUrl('news', array_merge($_GET, ['page' => $p, 'id' => null])) ?>"><?= $p ?></a>
                    <?php endfor; ?>
                    <?php if ($pageNumber < $totalPages): ?>
                        <a class="page-link" href="<?= PublicAccess::buildUrl('news', array_merge($_GET, ['page' => $pageNumber + 1, 'id' => null])) ?>">&raquo;</a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>
