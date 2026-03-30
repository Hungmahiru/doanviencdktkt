<?php
$db = Database::getInstance()->getConnection();
$newsStmt = $db->query("SELECT id, title, upload_date, image FROM tintuc WHERE is_visible = 1 ORDER BY upload_date DESC LIMIT 6");
$latestNews = $newsStmt->fetchAll();
?>
<div class="hero-section">
    <div class="container">
        <h1><?= $lang['hero']['title'] ?></h1>
        <p><?= $lang['hero']['subtitle'] ?></p>
        <div class="hero-actions">
            <?php if ($isLoggedIn): ?>
                <a href="<?= PublicAccess::buildUrl('dashboard') ?>" class="btn btn-primary"><?= $lang['hero']['btn_go_system'] ?></a>
            <?php else: ?>
                <a href="<?= PublicAccess::buildUrl('login') ?>" class="btn btn-primary"><?= $lang['hero']['btn_login'] ?></a>
            <?php endif; ?>
            <a href="<?= PublicAccess::buildUrl('activities') ?>" class="btn btn-secondary"><?= $lang['hero']['btn_view_activities'] ?></a>
        </div>
    </div>
</div>

<?php if (!empty($latestNews)): ?>
<div class="home-news-section" id="news-section">
    <div class="container">
        <div class="section-header">
            <h2><?= $lang['home_news']['title'] ?></h2>
            <a href="<?= PublicAccess::buildUrl('news') ?>" class="btn-link"><?= $lang['home_news']['view_all'] ?></a>
        </div>
        <div class="news-cards">
            <?php foreach ($latestNews as $item): ?>
                <a href="<?= PublicAccess::buildUrl('news', ['id' => (int)$item['id']]) ?>" class="news-card-mini">
                    <?php if (!empty($item['image'])): ?>
                        <div class="news-card-thumb" style="background-image: url('<?= rtrim(BASE_URL, '/') . '/public/uploads/' . ltrim($item['image'], '/') ?>');"></div>
                    <?php else: ?>
                        <div class="news-card-thumb placeholder"></div>
                    <?php endif; ?>
                    <div class="news-card-body">
                        <h3><?= htmlspecialchars($item['title']) ?></h3>
                        <span><?= Helper::formatDate($item['upload_date']) ?></span>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</div>
<?php endif; ?>


