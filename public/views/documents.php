<?php
$db = Database::getInstance()->getConnection();
$stmt = $db->query("SELECT * FROM tai_lieu WHERE hien_thi = 1 ORDER BY ngay_dang DESC LIMIT 20");
$documents = $stmt->fetchAll();

$buildDocumentUrl = function ($rawPath) {
    $path = trim((string)$rawPath);
    if ($path === '') {
        return '';
    }
    if (preg_match('#^https?://#i', $path)) {
        return $path;
    }
    $path = str_replace('\\', '/', $path);
    $path = preg_replace('#^/?public/#i', '', $path);
    $path = preg_replace('#^/?uploads/#i', '', $path);
    return rtrim(BASE_URL, '/') . '/public/uploads/' . ltrim($path, '/');
};
?>

<div class="page-header">
    <div class="container">
        <h1><?= $lang['documents']['title'] ?></h1>
        <p><?= $lang['documents']['subtitle'] ?></p>
    </div>
</div>

<div class="documents-section documents-tiles">
    <div class="container">
        <?php if (empty($documents)): ?>
            <p class="empty-state"><?= $lang['documents']['empty'] ?? 'Chưa có tài liệu nào.' ?></p>
        <?php else: ?>
            <div class="documents-tiles-grid">
                <?php foreach ($documents as $doc): ?>
                    <?php
                        $docTitle = htmlspecialchars($doc['tieu_de']);
                        $rawFile = $doc['file_pdf'] ?? $doc['noi_dung'] ?? '';
                        $docFile = $rawFile ? $buildDocumentUrl($rawFile) : '';
                        $rawImage = $doc['hinh_anh'] ?? '';
                        $docImage = $rawImage ? $buildDocumentUrl($rawImage) : '';
                        $dateLabel = Helper::formatDate($doc['ngay_dang']);
                        $isLink = $docFile !== '';
                    ?>
                    <?php if ($isLink): ?>
                        <a href="<?= $docFile ?>" target="_blank" rel="noopener" class="document-tile" style="<?= $docImage ? "background-image: url('{$docImage}');" : '' ?>">
                            <span class="document-tile-overlay"></span>
                            <span class="document-tile-title"><?= $docTitle ?></span>
                            <span class="document-tile-date"><?= $dateLabel ?></span>
                        </a>
                    <?php else: ?>
                        <div class="document-tile document-tile-disabled">
                            <span class="document-tile-title"><?= $docTitle ?></span>
                            <span class="document-tile-date"><?= $dateLabel ?></span>
                        </div>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
