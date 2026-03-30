<?php
$db = Database::getInstance()->getConnection();
$userId = (int)($_SESSION['user_id'] ?? 0);

$yearOptionsStmt = $db->prepare('SELECT DISTINCT YEAR(ngay_dong) AS year FROM doanphi WHERE id_sinhvien = ? AND ngay_dong IS NOT NULL ORDER BY year DESC');
$yearOptionsStmt->execute([$userId]);
$yearOptions = array_filter($yearOptionsStmt->fetchAll(PDO::FETCH_COLUMN), static fn($y) => !empty($y));

$selectedYear = isset($_GET['year']) ? trim((string)$_GET['year']) : 'all';
if ($selectedYear !== 'all' && ($selectedYear === '' || !in_array($selectedYear, $yearOptions, true))) {
    $selectedYear = 'all';
}

$query = 'SELECT so_tien, ngay_dong, trang_thai FROM doanphi WHERE id_sinhvien = ?';
$params = [$userId];
if ($selectedYear !== 'all') {
    $query .= ' AND YEAR(ngay_dong) = ?';
    $params[] = $selectedYear;
}
$query .= ' ORDER BY ngay_dong DESC, id DESC';

$stmt = $db->prepare($query);
$stmt->execute($params);
$records = $stmt->fetchAll();

$pageHash = PublicAccess::encryptPage('doanphi');
$currencySymbol = $lang['fees_page']['summary_currency'] ?? '₫';

$formatMoney = static function ($value) use ($currencySymbol) {
    if ($value === null || $value === '') {
        return '—';
    }
    $amount = (float)$value;
    return number_format($amount, 0, ',', '.') . ' ' . $currencySymbol;
};

$latestPaid = null;
$totalPaid = 0;
$pendingCount = 0;
foreach ($records as $record) {
    if (($record['trang_thai'] ?? '') === 'da_dong') {
        $totalPaid += (float)($record['so_tien'] ?? 0);
        if ($latestPaid === null) {
            $latestPaid = $record;
        }
    } else {
        $pendingCount++;
    }
}

$latestPaidDate = $latestPaid ? Helper::formatDate($latestPaid['ngay_dong'] ?? '') : null;
?>

<div class="page-header">
    <div class="container">
        <h1><?= $lang['fees_page']['title'] ?></h1>
        <p><?= $lang['fees_page']['subtitle'] ?></p>
    </div>
</div>

<div class="fees-section">
    <div class="container">
        <?php if (!empty($yearOptions)): ?>
            <form class="fees-filter" method="get" action="index.php">
                <input type="hidden" name="p" value="<?= htmlspecialchars($pageHash, ENT_QUOTES, 'UTF-8') ?>">
                <label for="feesYear"><?= $lang['fees_page']['filter_label'] ?></label>
                <select id="feesYear" name="year" onchange="this.form.submit()">
                    <option value="all" <?= $selectedYear === 'all' ? 'selected' : '' ?>><?= $lang['fees_page']['filter_all'] ?></option>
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
                <?= $lang['fees_page']['empty'] ?>
            </div>
        <?php else: ?>
            <div class="fee-summary-grid">
                <div class="fee-summary-card">
                    <span class="fee-summary-label"><?= $lang['fees_page']['summary_latest'] ?></span>
                    <strong><?= $latestPaidDate ?: '—' ?></strong>
                </div>
                <div class="fee-summary-card">
                    <span class="fee-summary-label"><?= $lang['fees_page']['summary_total'] ?></span>
                    <strong><?= $formatMoney($totalPaid) ?></strong>
                </div>
                <div class="fee-summary-card">
                    <span class="fee-summary-label"><?= $lang['fees_page']['summary_pending'] ?></span>
                    <strong><?= $pendingCount ?></strong>
                </div>
            </div>

            <div class="fee-list">
                <?php foreach ($records as $record): ?>
                    <?php
                        $statusRaw = (string)($record['trang_thai'] ?? '');
                        $isPaid = $statusRaw === 'da_dong';
                        $statusClass = $isPaid ? 'fee-status-paid' : 'fee-status-unpaid';
                        if (!$isPaid && $statusRaw === '') {
                            $statusClass = 'fee-status-unknown';
                        }
                        $statusLabel = $lang['fees_page']['status_unknown'];
                        if ($isPaid) {
                            $statusLabel = $lang['fees_page']['status_paid'];
                        } elseif ($statusRaw === 'chua_dong') {
                            $statusLabel = $lang['fees_page']['status_unpaid'];
                        }

                        $dateLabel = Helper::formatDate($record['ngay_dong'] ?? '');
                        $amountLabel = $formatMoney($record['so_tien'] ?? 0);
                        $note = $isPaid ? $lang['fees_page']['note_paid'] : $lang['fees_page']['note_pending'];
                    ?>
                    <article class="fee-card <?= $statusClass ?>">
                        <header class="fee-card-header">
                            <span class="fee-status-badge"><?= htmlspecialchars($statusLabel, ENT_QUOTES, 'UTF-8') ?></span>
                            <span class="fee-card-amount"><?= htmlspecialchars($amountLabel, ENT_QUOTES, 'UTF-8') ?></span>
                        </header>
                        <div class="fee-card-body">
                            <div class="fee-card-row">
                                <span><?= $lang['fees_page']['date_label'] ?></span>
                                <strong><?= $dateLabel ?: '—' ?></strong>
                            </div>
                        </div>
                        <footer class="fee-card-footer">
                            <small><?= htmlspecialchars($note, ENT_QUOTES, 'UTF-8') ?></small>
                        </footer>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
