<?php
$db = Database::getInstance()->getConnection();
$userId = (int)($_SESSION['user_id'] ?? 0);

$yearOptionsStmt = $db->prepare('SELECT DISTINCT nam_hoc FROM diem_doanvien WHERE id_sinhvien = ? ORDER BY nam_hoc DESC');
$yearOptionsStmt->execute([$userId]);
$yearOptions = $yearOptionsStmt->fetchAll(PDO::FETCH_COLUMN);

$selectedYear = isset($_GET['year']) ? trim((string)$_GET['year']) : 'all';
if ($selectedYear !== 'all' && ($selectedYear === '' || !in_array($selectedYear, $yearOptions, true))) {
    $selectedYear = 'all';
}

$query = 'SELECT nam_hoc, diem, ghi_chu FROM diem_doanvien WHERE id_sinhvien = ?';
$params = [$userId];
if ($selectedYear !== 'all') {
    $query .= ' AND nam_hoc = ?';
    $params[] = $selectedYear;
}
$query .= ' ORDER BY nam_hoc DESC, id DESC';

$stmt = $db->prepare($query);
$stmt->execute($params);
$records = $stmt->fetchAll();

$pageHash = PublicAccess::encryptPage('diem');

$formatScore = static function ($value) {
    if ($value === null || $value === '') {
        return '-';
    }
    $floatValue = (float)$value;
    $hasDecimal = abs($floatValue - round($floatValue)) > 0.001;
    $decimals = $hasDecimal ? 2 : 0;
    return number_format($floatValue, $decimals, ',', '.');
};
?>

<div class="page-header">
    <div class="container">
        <h1><?= $lang['scores_page']['title'] ?></h1>
        <p><?= $lang['scores_page']['subtitle'] ?></p>
    </div>
</div>

<div class="scores-section">
    <div class="container">
        <?php if (!empty($yearOptions)): ?>
            <form class="scores-filter" method="get" action="index.php">
                <input type="hidden" name="p" value="<?= htmlspecialchars($pageHash, ENT_QUOTES, 'UTF-8') ?>">
                <label for="scoresYear"><?= $lang['scores_page']['filter_label'] ?></label>
                <select id="scoresYear" name="year" onchange="this.form.submit()">
                    <option value="all" <?= $selectedYear === 'all' ? 'selected' : '' ?>><?= $lang['scores_page']['filter_all'] ?></option>
                    <?php foreach ($yearOptions as $year): ?>
                        <option value="<?= htmlspecialchars($year, ENT_QUOTES, 'UTF-8') ?>" <?= $selectedYear === $year ? 'selected' : '' ?>>
                            <?= htmlspecialchars($year, ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>
        <?php endif; ?>

        <?php if (empty($records)): ?>
            <div class="empty-state">
                <?= $lang['scores_page']['empty'] ?>
            </div>
        <?php else: ?>
            <div class="card scores-card">
                <div class="table-responsive">
                    <table class="data-table scores-table">
                        <thead>
                            <tr>
                                <th><?= $lang['scores_page']['table_year'] ?></th>
                                <th><?= $lang['scores_page']['table_score'] ?></th>
                                <th><?= $lang['scores_page']['table_note'] ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($records as $record): ?>
                                <tr>
                                    <td><?= htmlspecialchars($record['nam_hoc'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars($formatScore($record['diem'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars($record['ghi_chu'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>
