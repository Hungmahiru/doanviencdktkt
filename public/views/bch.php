<?php
$db = Database::getInstance()->getConnection();

$stmt = $db->query('SELECT hoten, chuc_vu, ngay_sinh, sdt, image_av FROM banch ORDER BY chuc_vu ASC, hoten ASC');
$members = $stmt->fetchAll();

$buildImageUrl = static function ($value) {
    if (!is_string($value)) {
        return '';
    }
    $clean = trim(str_replace('\\', '/', $value));
    if ($clean === '') {
        return '';
    }
    if (preg_match('#^https?://#i', $clean)) {
        return $clean;
    }
    $clean = ltrim($clean, '/');
    if (strpos($clean, 'public/uploads/') === 0) {
        $clean = substr($clean, strlen('public/uploads/'));
    }
    return rtrim(BASE_URL, '/') . '/public/uploads/' . $clean;
};
?>

<div class="page-header">
    <div class="container">
        <h1><?= $lang['board_page']['title'] ?></h1>
        <p><?= $lang['board_page']['subtitle'] ?></p>
    </div>
</div>

<div class="board-section">
    <div class="container">
        <?php if (empty($members)): ?>
            <div class="empty-state">
                <?= $lang['board_page']['empty'] ?>
            </div>
        <?php else: ?>
            <div class="board-grid">
                <?php foreach ($members as $member): ?>
                    <?php
                        $imageUrl = $buildImageUrl($member['image_av'] ?? '');
                        if ($imageUrl === '') {
                            $imageUrl = rtrim(BASE_URL, '/') . '/public/images/avatar-default.png';
                        }
                        $birthday = Helper::formatDate($member['ngay_sinh'] ?? '', 'd/m/Y');
                        $rawPhone = (string)($member['sdt'] ?? '');
                        $callHref = '';
                        if ($rawPhone !== '') {
                            $digits = preg_replace('/[^0-9+]/', '', $rawPhone);
                            if ($digits !== '') {
                                $callHref = 'tel:' . $digits;
                            }
                        }
                    ?>
                    <article class="board-card">
                        <div class="board-photo">
                            <img src="<?= htmlspecialchars($imageUrl, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($member['hoten'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                        <div class="board-info">
                            <h2><?= htmlspecialchars($member['hoten'] ?? '', ENT_QUOTES, 'UTF-8') ?></h2>
                            <p class="board-position"><?= htmlspecialchars($member['chuc_vu'] ?? '', ENT_QUOTES, 'UTF-8') ?></p>
                            <ul>
                                <?php if ($birthday !== ''): ?>
                                    <li><strong><?= $lang['board_page']['birthday'] ?>:</strong> <?= htmlspecialchars($birthday, ENT_QUOTES, 'UTF-8') ?></li>
                                <?php endif; ?>
                                <?php if (!empty($member['sdt'])): ?>
                                    <li><strong><?= $lang['board_page']['phone'] ?>:</strong> <?= htmlspecialchars($member['sdt'], ENT_QUOTES, 'UTF-8') ?></li>
                                <?php endif; ?>
                            </ul>
                            <?php if ($callHref !== ''): ?>
                                <a href="<?= htmlspecialchars($callHref, ENT_QUOTES, 'UTF-8') ?>" class="board-contact-button">
                                    <?= $lang['board_page']['quick_contact'] ?? 'Gọi nhanh' ?>
                                </a>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
