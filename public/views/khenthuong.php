<?php
$db = Database::getInstance()->getConnection();
$userId = (int)($_SESSION['user_id'] ?? 0);

$validTypes = ['all', 'reward', 'discipline'];
$typeFilter = isset($_GET['type']) ? strtolower(trim((string)$_GET['type'])) : 'all';
if (!in_array($typeFilter, $validTypes, true)) {
    $typeFilter = 'all';
}

$query = 'SELECT loai, ly_do, ngay FROM khenthuong WHERE id_sinhvien = ?';
$params = [$userId];
if ($typeFilter === 'reward') {
    $query .= " AND loai = 'Khen thưởng'";
} elseif ($typeFilter === 'discipline') {
    $query .= " AND loai = 'Kỷ luật'";
}
$query .= ' ORDER BY ngay DESC, id DESC';

$stmt = $db->prepare($query);
$stmt->execute($params);
$records = $stmt->fetchAll();

$pageHash = PublicAccess::encryptPage('khenthuong');
?>

<div class="page-header">
    <div class="container">
        <h1><?= $lang['rewards_page']['title'] ?></h1>
        <p><?= $lang['rewards_page']['subtitle'] ?></p>
    </div>
</div>

<div class="rewards-section">
    <div class="container">
        <form class="rewards-filter" method="get" action="index.php">
            <input type="hidden" name="p" value="<?= htmlspecialchars($pageHash, ENT_QUOTES, 'UTF-8') ?>">
            <label for="rewardType"><?= $lang['rewards_page']['filter_label'] ?></label>
            <select id="rewardType" name="type" onchange="this.form.submit()">
                <option value="all" <?= $typeFilter === 'all' ? 'selected' : '' ?>><?= $lang['rewards_page']['filter_all'] ?></option>
                <option value="reward" <?= $typeFilter === 'reward' ? 'selected' : '' ?>><?= $lang['rewards_page']['filter_rewards'] ?></option>
                <option value="discipline" <?= $typeFilter === 'discipline' ? 'selected' : '' ?>><?= $lang['rewards_page']['filter_discipline'] ?></option>
            </select>
        </form>

        <?php if (empty($records)): ?>
            <div class="empty-state">
                <?= $lang['rewards_page']['empty'] ?>
            </div>
        <?php else: ?>
            <div class="rewards-list">
                <?php foreach ($records as $record): ?>
                    <?php
                        $type = (string)($record['loai'] ?? '');
                        $isDiscipline = mb_stripos($type, 'kỷ') !== false;
                        $badgeClass = $isDiscipline ? 'badge-discipline' : 'badge-reward';
                        $badgeLabel = $isDiscipline ? $lang['rewards_page']['badge_discipline'] : $lang['rewards_page']['badge_reward'];
                        $dateFormatted = Helper::formatDate($record['ngay'] ?? '', 'd/m/Y');
                    ?>
                    <article class="reward-card <?= $badgeClass ?>">
                        <div class="reward-card-badge"><?= $badgeLabel ?></div>
                        <div class="reward-card-body">
                            <h2><?= htmlspecialchars($record['ly_do'] ?? '', ENT_QUOTES, 'UTF-8') ?></h2>
                            <div class="reward-card-meta">
                                <?php if ($dateFormatted !== ''): ?>
                                    <span><?= $lang['rewards_page']['col_date'] ?>: <?= htmlspecialchars($dateFormatted, ENT_QUOTES, 'UTF-8') ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
