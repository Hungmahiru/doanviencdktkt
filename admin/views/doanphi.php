<?php
$db = Database::getInstance()->getConnection();

$errors = [];
$success = null;
$importWarnings = [];
$importErrorMessage = null;

$letters = range('A', 'Z');
$keyword = trim($_GET['search'] ?? '');
$statusFilter = $_GET['status'] ?? 'all';
$letter = strtoupper($_GET['letter'] ?? '');
$fromDate = $_GET['from'] ?? '';
$toDate = $_GET['to'] ?? '';

$moveToTrash = function ($record) use ($db) {
    $stmt = $db->prepare('INSERT INTO thungrac (table_name, deleted_data) VALUES (?, ?)');
    $stmt->execute(['doanphi', json_encode($record, JSON_UNESCAPED_UNICODE)]);
};

$allStudents = $db->query('SELECT id, ma_sinhvien, hoten, trang_thai FROM sinhvien ORDER BY hoten')->fetchAll();
$studentMap = [];
foreach ($allStudents as $student) {
    $studentMap[$student['id']] = $student;
    $studentMap[$student['ma_sinhvien']] = $student;
}
$activeStudents = array_values(array_filter($allStudents, function ($student) {
    return strtolower($student['trang_thai'] ?? '') === 'dang_hoc';
}));
$studentOptionsList = array_map(function ($student) {
    return [
        'id' => (int)$student['id'],
        'code' => $student['ma_sinhvien'],
        'name' => $student['hoten'],
        'search' => strtolower($student['ma_sinhvien'] . ' ' . $student['hoten'])
    ];
}, $activeStudents);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_doanphi'])) {
        $studentId = (int)($_POST['id_sinhvien'] ?? 0);
        $amount = (float)($_POST['so_tien'] ?? 0);
        $date = $_POST['ngay_dong'] ?? '';
        $status = $_POST['trang_thai'] ?? 'chua_dong';

        if ($studentId === 0 || $amount <= 0 || $date === '') {
            $errors[] = $lang['common']['required'];
        } elseif (!isset($studentMap[$studentId])) {
            $errors[] = str_replace('{code}', '', $lang['doanphi']['student_not_found']);
        } elseif (!in_array($status, ['da_dong', 'chua_dong'], true)) {
            $errors[] = str_replace('{line}', 0, $lang['doanphi']['invalid_status']);
        } else {
            $stmt = $db->prepare('INSERT INTO doanphi (id_sinhvien, so_tien, ngay_dong, trang_thai) VALUES (?, ?, ?, ?)');
            $stmt->execute([$studentId, $amount, $date, $status]);
            $success = $lang['doanphi']['success_add'];
        }
    }

    if (isset($_POST['update_doanphi'])) {
        $recordId = (int)($_POST['doanphi_id'] ?? 0);
        $studentId = (int)($_POST['id_sinhvien'] ?? 0);
        $amount = (float)($_POST['so_tien'] ?? 0);
        $date = $_POST['ngay_dong'] ?? '';
        $status = $_POST['trang_thai'] ?? 'chua_dong';

        if ($recordId <= 0) {
            $errors[] = $lang['doanphi']['not_found'] ?? 'Bản ghi đoàn phí không tồn tại.';
        } elseif ($studentId === 0 || $amount <= 0 || $date === '') {
            $errors[] = $lang['common']['required'];
        } elseif (!isset($studentMap[$studentId])) {
            $errors[] = str_replace('{code}', '', $lang['doanphi']['student_not_found']);
        } elseif (!in_array($status, ['da_dong', 'chua_dong'], true)) {
            $errors[] = str_replace('{line}', 0, $lang['doanphi']['invalid_status']);
        } else {
            $stmt = $db->prepare('SELECT * FROM doanphi WHERE id = ?');
            $stmt->execute([$recordId]);
            $existing = $stmt->fetch();
            if (!$existing) {
                $errors[] = $lang['doanphi']['not_found'] ?? 'Bản ghi đoàn phí không tồn tại.';
            } else {
                $updateStmt = $db->prepare('UPDATE doanphi SET id_sinhvien = ?, so_tien = ?, ngay_dong = ?, trang_thai = ? WHERE id = ?');
                $updateStmt->execute([$studentId, $amount, $date, $status, $recordId]);
                $success = $lang['doanphi']['success_update'];
            }
        }
    }

    if (isset($_POST['update_status'])) {
        $phiId = (int)($_POST['doanphi_id'] ?? 0);
        if ($phiId > 0) {
            $stmt = $db->prepare('UPDATE doanphi SET trang_thai = "da_dong" WHERE id = ?');
            $stmt->execute([$phiId]);
            $success = $lang['doanphi']['success_update'];
        }
    }

    if (isset($_POST['delete_doanphi'])) {
        $phiId = (int)($_POST['doanphi_id'] ?? 0);
        if ($phiId > 0) {
            $recordStmt = $db->prepare('SELECT d.*, s.ma_sinhvien, s.hoten FROM doanphi d LEFT JOIN sinhvien s ON d.id_sinhvien = s.id WHERE d.id = ?');
            $recordStmt->execute([$phiId]);
            $record = $recordStmt->fetch();
            if ($record) {
                $moveToTrash($record);
                $deleteStmt = $db->prepare('DELETE FROM doanphi WHERE id = ?');
                $deleteStmt->execute([$phiId]);
                $success = $lang['doanphi']['success_delete'];
            }
        }
    }

    if (isset($_POST['export_selected'])) {
        if (!empty($_POST['selected_ids']) && is_array($_POST['selected_ids'])) {
            $selectedIds = array_map('intval', $_POST['selected_ids']);
            $placeholders = implode(',', array_fill(0, count($selectedIds), '?'));
            
            $stmt = $db->prepare("SELECT d.id, sv.ma_sinhvien, sv.hoten, d.so_tien, d.ngay_dong, d.trang_thai FROM doanphi d LEFT JOIN sinhvien sv ON d.id_sinhvien = sv.id WHERE d.id IN ($placeholders) ORDER BY d.ngay_dong DESC");
            $stmt->execute($selectedIds);
            $records = $stmt->fetchAll();
            
            if (!empty($records)) {
                ob_clean();
                header('Content-Type: text/csv; charset=utf-8');
                header('Content-Disposition: attachment; filename=doanphi_export_selected_' . date('Y-m-d') . '.csv');
                
                $output = fopen('php://output', 'w');
                fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
                
                fputcsv($output, ['ID', 'Mã SV', 'Họ Tên', 'Số Tiền', 'Ngày Đóng', 'Trạng Thái']);
                
                foreach ($records as $record) {
                    fputcsv($output, [
                        $record['id'],
                        $record['ma_sinhvien'] ?? '',
                        $record['hoten'] ?? '',
                        $record['so_tien'],
                        $record['ngay_dong'],
                        $record['trang_thai']
                    ]);
                }
                
                fclose($output);
                exit();
            }
        }
        $errors[] = 'Vui lòng chọn ít nhất một bản ghi đoàn phí để xuất Excel';
    }
    
    if (isset($_POST['delete_selected']) && !empty($_POST['selected_ids']) && is_array($_POST['selected_ids'])) {
        $deleted = 0;
        foreach ($_POST['selected_ids'] as $id) {
            $phiId = (int)$id;
            if ($phiId > 0) {
                $recordStmt = $db->prepare('SELECT d.*, s.ma_sinhvien, s.hoten FROM doanphi d LEFT JOIN sinhvien s ON d.id_sinhvien = s.id WHERE d.id = ?');
                $recordStmt->execute([$phiId]);
                $record = $recordStmt->fetch();
                if ($record) {
                    $moveToTrash($record);
                    $deleteStmt = $db->prepare('DELETE FROM doanphi WHERE id = ?');
                    $deleteStmt->execute([$phiId]);
                    $deleted++;
                }
            }
        }
        if ($deleted > 0) {
            $success = str_replace('{count}', $deleted, $lang['doanphi']['success_delete_selected']);
        }
    }

    if (isset($_POST['import_excel']) && isset($_FILES['excel_file'])) {
        $file = $_FILES['excel_file'];
        $rows = Helper::readSpreadsheet($file, $importWarnings, $importErrorMessage);
        if (empty($rows)) {
            $errors[] = $importErrorMessage ?? ($lang['doanphi']['import_invalid_type'] ?? 'Không thể import file.');
        } else {
            $header = array_shift($rows);
            $header = Helper::normalizeSpreadsheetHeader($header);
            $headerIndex = Helper::buildSpreadsheetHeaderIndex($header);

            $colMaSv = Helper::resolveSpreadsheetColumn($headerIndex, ['ma_sinhvien', 'masinhvien', 'studentcode'], $header);
            $colSoTien = Helper::resolveSpreadsheetColumn($headerIndex, ['so_tien', 'sotien', 'amount'], $header);
            $colNgayDong = Helper::resolveSpreadsheetColumn($headerIndex, ['ngay_dong', 'ngaydong', 'date'], $header);
            $colTrangThai = Helper::resolveSpreadsheetColumn($headerIndex, ['trang_thai', 'trangthai', 'status'], $header);
            $colGhiChu = Helper::resolveSpreadsheetColumn($headerIndex, ['ghi_chu', 'ghichu', 'note'], $header);

            if ($colMaSv === null || $colSoTien === null) {
                $errors[] = $lang['doanphi']['import_missing'] ?? 'Thiếu cột mã sinh viên hoặc số tiền.';
            } else {
                $count = 0;
                $missingStudents = [];
                $invalidAmounts = 0;
                $duplicateCount = 0;
                $duplicateSamples = [];
                $stmtStudent = $db->prepare('SELECT id FROM sinhvien WHERE ma_sinhvien = ? LIMIT 1');

                $availableColumns = [];
                try {
                    $columnsStmt = $db->query('SHOW COLUMNS FROM doanphi');
                    if ($columnsStmt) {
                        $availableColumns = $columnsStmt->fetchAll(PDO::FETCH_COLUMN);
                    }
                } catch (\Throwable $e) {
                    $availableColumns = [];
                }
                $hasGhiChuColumn = in_array('ghi_chu', $availableColumns, true);

                if ($hasGhiChuColumn) {
                    $stmtInsert = $db->prepare('INSERT INTO doanphi (id_sinhvien, so_tien, ngay_dong, trang_thai, ghi_chu) VALUES (?, ?, ?, ?, ?)');
                } else {
                    $stmtInsert = $db->prepare('INSERT INTO doanphi (id_sinhvien, so_tien, ngay_dong, trang_thai) VALUES (?, ?, ?, ?)');
                }
                $existsStmt = $db->prepare('SELECT id FROM doanphi WHERE id_sinhvien = ? AND ngay_dong = ? LIMIT 1');

                foreach ($rows as $row) {
                    $code = Helper::sanitize(Helper::ensureUtf8($row[$colMaSv] ?? ''));
                    $amountRaw = trim(Helper::ensureUtf8($row[$colSoTien] ?? ''));
                    if ($code === '' || $amountRaw === '') {
                        continue;
                    }
                    $amountNumericOnly = preg_replace('/[^0-9,.-]+/', '', $amountRaw);
                    $normalizedAmount = str_replace(',', '.', str_replace('.', '', $amountNumericOnly));
                    if (!is_numeric($normalizedAmount)) {
                        $invalidAmounts++;
                        continue;
                    }

                    $amountClean = (float)$normalizedAmount;
                    if ($amountClean < 0) {
                        $invalidAmounts++;
                        continue;
                    }

                    $dateValue = $colNgayDong !== null ? trim(Helper::ensureUtf8($row[$colNgayDong] ?? '')) : '';
                    $ngayDong = date('Y-m-d');
                    if ($dateValue !== '') {
                        $timestamp = strtotime($dateValue);
                        if ($timestamp !== false) {
                            $ngayDong = date('Y-m-d', $timestamp);
                        }
                    }

                    $statusValueRaw = $colTrangThai !== null ? $row[$colTrangThai] ?? '' : '';
                    $statusValueRaw = Helper::ensureUtf8($statusValueRaw);
                    $statusValueRaw = str_replace("\xC2\xA0", ' ', $statusValueRaw);
                    $statusValue = strtolower(trim(Helper::removeDiacritics($statusValueRaw)));
                    $statusCompact = str_replace(' ', '', $statusValue);
                    if (in_array($statusValue, ['da_dong', 'da dong'], true) || in_array($statusCompact, ['dadong', 'dadung'], true)) {
                        $trangThai = 'da_dong';
                    } elseif (in_array($statusValue, ['chua dong', 'chua_dong'], true) || in_array($statusCompact, ['chuadong'], true)) {
                        $trangThai = 'chua_dong';
                    } elseif (in_array($statusCompact, ['paid', 'done', 'hoanthanh'], true)) {
                        $trangThai = 'da_dong';
                    } else {
                        $trangThai = 'chua_dong';
                    }

                    $ghiChu = $colGhiChu !== null ? Helper::sanitize(Helper::ensureUtf8($row[$colGhiChu] ?? '')) : '';

                    $stmtStudent->execute([$code]);
                    $student = $stmtStudent->fetch();
                    if (!$student) {
                        if (count($missingStudents) < 5) {
                            $missingStudents[] = $code;
                        }
                        continue;
                    }

                    $existsStmt->execute([$student['id'], $ngayDong]);
                    if ($existsStmt->fetchColumn()) {
                        $duplicateCount++;
                        if (count($duplicateSamples) < 5) {
                            $duplicateSamples[] = $code . ' (' . date('d/m/Y', strtotime($ngayDong)) . ')';
                        }
                        continue;
                    }

                    if ($hasGhiChuColumn) {
                        $stmtInsert->execute([$student['id'], $amountClean, $ngayDong, $trangThai, $ghiChu]);
                    } else {
                        $stmtInsert->execute([$student['id'], $amountClean, $ngayDong, $trangThai]);
                    }
                    $count++;
                }

                if ($count > 0) {
                    $success = str_replace('{count}', $count, $lang['doanphi']['import_success'] ?? "Đã import {$count} bản ghi.");
                } else {
                    $errors[] = $lang['doanphi']['import_empty'] ?? 'Không có dữ liệu hợp lệ.';
                }

                if ($invalidAmounts > 0) {
                    $importWarnings[] = 'Bỏ qua ' . $invalidAmounts . ' dòng vì số tiền không hợp lệ.';
                }
                if (!empty($missingStudents)) {
                    $importWarnings[] = 'Bỏ qua một số dòng vì không tìm thấy sinh viên: ' . implode(', ', array_unique($missingStudents));
                }
                if ($duplicateCount > 0) {
                    $message = 'Bỏ qua ' . $duplicateCount . ' dòng vì giao dịch đã tồn tại.';
                    if (!empty($duplicateSamples)) {
                        $message .= ' Ví dụ: ' . implode(', ', $duplicateSamples);
                    }
                    $importWarnings[] = $message;
                }
            }
        }
    }
}

$conditions = [];
$params = [];

if ($keyword !== '') {
    $conditions[] = '(s.ma_sinhvien LIKE ? OR s.hoten LIKE ?)';
    $keywordParam = '%' . $keyword . '%';
    $params[] = $keywordParam;
    $params[] = $keywordParam;
}

if ($statusFilter !== 'all') {
    $conditions[] = 'd.trang_thai = ?';
    $params[] = $statusFilter === 'paid' ? 'da_dong' : 'chua_dong';
}

if ($letter !== '' && in_array($letter, $letters, true)) {
    $conditions[] = 's.hoten LIKE ?';
    $params[] = $letter . '%';
}

if ($fromDate !== '') {
    $conditions[] = 'd.ngay_dong >= ?';
    $params[] = $fromDate;
}

if ($toDate !== '') {
    $conditions[] = 'd.ngay_dong <= ?';
    $params[] = $toDate;
}

// Phân trang
$perPage = 20;
$currentPage = max(1, (int)($_GET['page'] ?? 1));
$offset = ($currentPage - 1) * $perPage;

try {
    // Đếm tổng số bản ghi
    $countQuery = 'SELECT COUNT(*) FROM doanphi d LEFT JOIN sinhvien s ON d.id_sinhvien = s.id';
    if (!empty($conditions)) {
        $countQuery .= ' WHERE ' . implode(' AND ', $conditions);
    }
    $countStmt = $db->prepare($countQuery);
    $countStmt->execute($params);
    $totalRecords = (int)$countStmt->fetchColumn();
    
    // Lấy dữ liệu có phân trang
    $query = 'SELECT d.*, s.ma_sinhvien, s.hoten FROM doanphi d LEFT JOIN sinhvien s ON d.id_sinhvien = s.id';
    if (!empty($conditions)) {
        $query .= ' WHERE ' . implode(' AND ', $conditions);
    }
    $query .= ' ORDER BY d.id DESC';
    $query .= ' LIMIT ? OFFSET ?';
    
    $params[] = $perPage;
    $params[] = $offset;
    
    $stmt = $db->prepare($query);
    $stmt->execute($params);
    $records = $stmt->fetchAll();
    
    // Tính số trang
    $totalPages = max(1, ceil($totalRecords / $perPage));
} catch (\Exception $e) {
    error_log('Error fetching doanphi: ' . $e->getMessage());
    $records = [];
    $totalRecords = 0;
    $totalPages = 1;
    $currentPage = 1;
    if (!isset($errors) || !is_array($errors)) {
        $errors = [];
    }
    $errors[] = 'Lỗi khi tải danh sách đoàn phí: ' . $e->getMessage();
}
$isFilterActive = ($keyword !== '' || $statusFilter !== 'all' || $letter !== '' || $fromDate !== '' || $toDate !== '');
?>

<div class="page-header">
    <h2><?= $lang['doanphi']['title'] ?></h2>
    <div class="quick-actions">
        <button class="quick-actions-btn" type="button" onclick="toggleQuickActions(event, 'doanphiActions')">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <line x1="4" y1="6" x2="20" y2="6"></line>
                <line x1="4" y1="12" x2="20" y2="12"></line>
                <line x1="4" y1="18" x2="14" y2="18"></line>
            </svg>
            <?= $lang['doanphi']['quick_actions'] ?>
        </button>
        <div class="quick-actions-menu" id="doanphiActions">
            <button type="button" onclick="openAddDoanphiModal()">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <line x1="12" y1="5" x2="12" y2="19"></line>
                    <line x1="5" y1="12" x2="19" y2="12"></line>
                </svg>
                <?= $lang['doanphi']['quick_add_single'] ?>
            </button>
            <button type="button" onclick="showModal('importDoanphiModal')">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                    <polyline points="17 8 12 3 7 8"></polyline>
                    <line x1="12" y1="3" x2="12" y2="15"></line>
                </svg>
                <?= $lang['doanphi']['quick_import'] ?>
            </button>
            <a href="dashboard.php?p=<?= SecureAccess::encryptPage('doanphi') ?>&export_excel=1">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                    <polyline points="7 10 12 15 17 10"></polyline>
                    <line x1="12" y1="15" x2="12" y2="3"></line>
                </svg>
                Xuất Excel tất cả
            </a>
            <button type="button" class="disabled" id="exportSelectedDoanphi" onclick="exportSelectedDoanphi()">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                    <polyline points="7 10 12 15 17 10"></polyline>
                    <line x1="12" y1="15" x2="12" y2="3"></line>
                </svg>
                <span class="quick-action-label">Xuất Excel đã chọn</span>
            </button>
            <button type="button" class="danger disabled" id="deleteSelectedDoanphi" data-default="<?= $lang['doanphi']['quick_delete'] ?>" onclick="deleteSelectedDoanphi()">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <polyline points="3 6 5 6 21 6"></polyline>
                    <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
                </svg>
                <?= $lang['doanphi']['quick_delete'] ?>
            </button>
        </div>
    </div>
</div>

<div class="filter-bar">
    <button type="button" class="filter-toggle <?= $isFilterActive ? 'active' : '' ?>" onclick="toggleFilter(event, 'doanphiFilter')">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M3 4h18"></path>
            <path d="M8 8h8"></path>
            <path d="M10 12h4"></path>
            <path d="M12 16h0"></path>
        </svg>
        <?= $lang['doanphi']['filter_toggle'] ?>
    </button>
    <div class="filter-panel" id="doanphiFilter" onclick="event.stopPropagation();">
        <form method="GET">
            <div class="form-group">
                <label><?= $lang['doanphi']['filter_toggle'] ?></label>
                <input type="text" name="search" value="<?= htmlspecialchars($keyword) ?>" placeholder="<?= $lang['doanphi']['search_placeholder'] ?>">
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label><?= $lang['doanphi']['status_filter'] ?></label>
                    <select name="status">
                        <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>><?= $lang['doanphi']['status_all'] ?></option>
                        <option value="paid" <?= $statusFilter === 'paid' ? 'selected' : '' ?>><?= $lang['doanphi']['status_paid'] ?></option>
                        <option value="unpaid" <?= $statusFilter === 'unpaid' ? 'selected' : '' ?>><?= $lang['doanphi']['status_unpaid'] ?></option>
                    </select>
                </div>
                <div class="form-group">
                    <label><?= $lang['doanphi']['date_from'] ?></label>
                    <input type="date" name="from" value="<?= htmlspecialchars($fromDate) ?>">
                </div>
                <div class="form-group">
                    <label><?= $lang['doanphi']['date_to'] ?></label>
                    <input type="date" name="to" value="<?= htmlspecialchars($toDate) ?>">
                </div>
            </div>
            <div class="alphabet-filter">
                <button type="submit" name="letter" value="" class="<?= $letter === '' ? 'active' : '' ?>"><?= $lang['doanphi']['alphabet_all'] ?></button>
                <?php foreach ($letters as $char): ?>
                    <button type="submit" name="letter" value="<?= $char ?>" class="<?= $letter === $char ? 'active' : '' ?>"><?= $char ?></button>
                <?php endforeach; ?>
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary"><?= $lang['doanphi']['filter_apply'] ?></button>
                <a href="dashboard.php?p=<?= SecureAccess::encryptPage('doanphi') ?>" class="btn btn-secondary"><?= $lang['doanphi']['filter_reset'] ?></a>
            </div>
        </form>
    </div>
</div>

<?php if (isset($success)): ?>
    <div class="alert alert-success"><?= $success ?></div>
<?php endif; ?>

<?php if (!empty($importWarnings)): ?>
    <div class="alert alert-warning">
        <?php foreach ($importWarnings as $warning): ?>
            <div><?= htmlspecialchars($warning, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger">
        <strong><?= $lang['doanphi']['errors_title'] ?></strong>
        <ul>
            <?php foreach ($errors as $error): ?>
                <li><?= $error ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <label class="checkbox-label">
            <input type="checkbox" id="selectAllDoanphi" onchange="toggleSelectAllDoanphi(this)">
            <span><?= str_replace('{count}', $totalRecords ?? 0, $lang['doanphi']['select_all']) ?></span>
        </label>
    </div>
    <div class="card-body">
        <form method="POST" id="doanphiBulkForm">
            <input type="hidden" name="delete_selected" value="1">
            <div class="table-responsive">
                <table class="data-table data-table-compact">
                    <thead>
                        <tr>
                            <th width="50"><input type="checkbox" disabled></th>
                            <th><?= $lang['doanphi']['student_code'] ?></th>
                            <th><?= $lang['doanphi']['student_name'] ?></th>
                            <th><?= $lang['doanphi']['amount'] ?></th>
                            <th><?= $lang['doanphi']['date'] ?></th>
                            <th><?= $lang['doanphi']['status'] ?></th>
                            <th><?= $lang['doanphi']['actions'] ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($records)): ?>
                            <tr>
                                <td colspan="7" class="empty-state"><?= $lang['doanphi']['empty_state'] ?></td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($records as $item): ?>
                                <tr>
                                    <td>
                                        <input type="checkbox" name="selected_ids[]" value="<?= $item['id'] ?>" class="doanphi-checkbox" onchange="updateDeleteButtonDoanphi(); syncCheckboxesDoanphi(this)" data-doanphi-id="<?= $item['id'] ?>">
                                    </td>
                                    <td><?= htmlspecialchars($item['ma_sinhvien']) ?></td>
                                    <td><?= htmlspecialchars($item['hoten']) ?></td>
                                    <td><?= number_format((float)$item['so_tien'], 0, ',', '.') ?> đ</td>
                                    <td><?= Helper::formatDate($item['ngay_dong']) ?></td>
                                    <td>
                                        <span class="badge <?= $item['trang_thai'] === 'da_dong' ? 'badge-success' : 'badge-warning' ?>"><?= $item['trang_thai'] === 'da_dong' ? $lang['doanphi']['status_paid'] : $lang['doanphi']['status_unpaid'] ?></span>
                                    </td>
                                    <td data-label="<?= $lang['doanphi']['actions'] ?>">
                                        <div class="action-buttons">
                                            <button
                                                type="button"
                                                class="btn-icon btn-edit"
                                                title="<?= $lang['doanphi']['edit'] ?>"
                                                onclick="openEditDoanphiModal(this)"
                                                data-id="<?= $item['id'] ?>"
                                                data-student-id="<?= (int)$item['id_sinhvien'] ?>"
                                                data-student-code="<?= htmlspecialchars($item['ma_sinhvien']) ?>"
                                                data-student-name="<?= htmlspecialchars($item['hoten']) ?>"
                                                data-student-label="<?= htmlspecialchars($item['ma_sinhvien'] . ' - ' . $item['hoten']) ?>"
                                                data-amount="<?= htmlspecialchars($item['so_tien']) ?>"
                                                data-date="<?= htmlspecialchars($item['ngay_dong']) ?>"
                                                data-status="<?= htmlspecialchars($item['trang_thai']) ?>"
                                            >
                                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <path d="M12 20h9"></path>
                                                    <path d="M16.5 3.5a2.121 2.121 0 1 1 3 3L7 19l-4 1 1-4 12.5-12.5z"></path>
                                                </svg>
                                            </button>
                                            <?php if ($item['trang_thai'] === 'chua_dong'): ?>
                                                <form method="POST" style="display:inline-block;">
                                                    <input type="hidden" name="doanphi_id" value="<?= $item['id'] ?>">
                                                    <button type="submit" name="update_status" class="btn btn-sm btn-success" title="<?= $lang['doanphi']['confirm'] ?>"><?= $lang['doanphi']['confirm'] ?></button>
                                                </form>
                                            <?php endif; ?>
                                            <button type="button" class="btn-icon btn-delete" onclick="deleteSingleDoanphi(<?= $item['id'] ?>)" title="<?= $lang['doanphi']['delete'] ?>">
                                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <polyline points="3 6 5 6 21 6"></polyline>
                                                    <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
                                                </svg>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </form>
        
        <?php if (isset($totalPages) && $totalPages > 1): ?>
        <div class="pagination">
            <div class="pagination-wrapper">
                <?php
                    $queryParams = $_GET;
                    unset($queryParams['page']);
                    $baseUrl = 'dashboard.php?p=' . SecureAccess::encryptPage('doanphi');
                    if (!empty($queryParams)) {
                        $baseUrl .= '&' . http_build_query($queryParams);
                    }
                    $baseUrl .= '&page=';
                ?>
                
                <?php if ($currentPage > 1): ?>
                    <a href="<?= $baseUrl . ($currentPage - 1) ?>" class="pagination-btn" title="Trang trước">&lt;</a>
                <?php else: ?>
                    <span class="pagination-btn disabled" title="Trang đầu">&lt;</span>
                <?php endif; ?>
                
                <?php
                    $startPage = max(1, $currentPage - 2);
                    $endPage = min($totalPages, $currentPage + 2);
                    
                    if ($startPage > 1): ?>
                        <a href="<?= $baseUrl . '1' ?>" class="pagination-btn">1</a>
                        <?php if ($startPage > 2): ?>
                            <span class="pagination-ellipsis">...</span>
                        <?php endif; ?>
                    <?php endif; ?>
                
                <?php for ($i = $startPage; $i <= $endPage; $i++): ?>
                    <?php if ($i == $currentPage): ?>
                        <span class="pagination-btn active"><?= $i ?></span>
                    <?php else: ?>
                        <a href="<?= $baseUrl . $i ?>" class="pagination-btn"><?= $i ?></a>
                    <?php endif; ?>
                <?php endfor; ?>
                
                <?php if ($endPage < $totalPages): ?>
                    <?php if ($endPage < $totalPages - 1): ?>
                        <span class="pagination-ellipsis">...</span>
                    <?php endif; ?>
                    <a href="<?= $baseUrl . $totalPages ?>" class="pagination-btn"><?= $totalPages ?></a>
                <?php endif; ?>
                
                <?php if ($currentPage < $totalPages): ?>
                    <a href="<?= $baseUrl . ($currentPage + 1) ?>" class="pagination-btn" title="Trang sau">&gt;</a>
                <?php else: ?>
                    <span class="pagination-btn disabled" title="Trang cuối">&gt;</span>
                <?php endif; ?>
            </div>
            
            <div class="pagination-info">
                Trang <strong><?= $currentPage ?></strong> / <strong><?= $totalPages ?></strong> 
                (Tổng: <strong><?= number_format($totalRecords) ?></strong> bản ghi)
            </div>
        </div>
        <?php endif; ?>
        <form method="POST" id="exportForm" style="display: none;">
            <input type="hidden" name="export_selected" value="1">
        </form>
    </div>
</div>

<form method="POST" id="deleteDoanphiForm" style="display: none;">
    <input type="hidden" name="doanphi_id" id="deleteDoanphiId">
    <input type="hidden" name="delete_doanphi" value="1">
</form>

<div id="addDoanphiModal" class="modal">
    <div class="modal-content" id="addDoanphiModalContent">
        <div class="modal-header">
            <h3 id="doanphiModalTitle"><?= $lang['doanphi']['add_title'] ?></h3>
            <button class="modal-close" onclick="closeDoanphiModal()">&times;</button>
        </div>
        <form method="POST" class="modal-body">
            <input type="hidden" name="doanphi_id" id="doanphiIdInput" value="">
            <div class="form-group">
                <label><?= $lang['doanphi']['student'] ?></label>
                <div class="student-autocomplete-wrapper" data-name="id_sinhvien" id="doanphiStudentWrapper">
                    <input type="hidden" name="id_sinhvien" id="doanphiStudentHidden" value="">
                    <input type="text"  
                           id="doanphiStudentInput"
                           class="student-autocomplete"
                           placeholder="<?= htmlspecialchars($lang['doanphi']['student_search']) ?>"
                           autocomplete="off"
                           required>
                    <div class="student-autocomplete-list" role="listbox"></div>
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label><?= $lang['doanphi']['amount'] ?></label>
                    <input type="number" name="so_tien" id="doanphiAmountInput" step="0.01" min="0" required>
                </div>
                <div class="form-group">
                    <label><?= $lang['doanphi']['date'] ?></label>
                    <input type="date" name="ngay_dong" id="doanphiDateInput" required>
                </div>
            </div>
            <div class="form-group">
                <label><?= $lang['doanphi']['status'] ?></label>
                <select name="trang_thai" id="doanphiStatusSelect" required>
                    <option value="chua_dong"><?= $lang['doanphi']['status_unpaid'] ?></option>
                    <option value="da_dong"><?= $lang['doanphi']['status_paid'] ?></option>
                </select>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeDoanphiModal()"><?= $lang['doanphi']['cancel'] ?></button>
                <button type="submit" name="add_doanphi" id="doanphiSubmitBtn" class="btn btn-primary"><?= $lang['doanphi']['submit'] ?></button>
            </div>
        </form>
    </div>
</div>

<div id="importDoanphiModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3><?= $lang['doanphi']['import_title'] ?></h3>
            <button class="modal-close" onclick="closeModal('importDoanphiModal')">&times;</button>
        </div>
        <form method="POST" enctype="multipart/form-data" class="modal-body">
            <div class="alert alert-info">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <circle cx="12" cy="12" r="10"></circle>
                    <line x1="12" y1="16" x2="12" y2="12"></line>
                    <line x1="12" y1="8" x2="12.01" y2="8"></line>
                </svg>
                <div>
                    <strong><?= $lang['doanphi']['import_instruction'] ?></strong>
                    <p><?= $lang['doanphi']['import_note'] ?></p>
                    <a href="dashboard.php?p=<?= SecureAccess::encryptPage('doanphi') ?>&download_template=1" class="download-link">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                            <polyline points="7 10 12 15 17 10"></polyline>
                            <line x1="12" y1="15" x2="12" y2="3"></line>
                        </svg>
                        <?= $lang['doanphi']['quick_template'] ?>
                    </a>
                </div>
            </div>
            <div class="form-group">
                <label><?= $lang['doanphi']['import_file_label'] ?></label>
                <input type="file" name="excel_file" accept=".csv" required class="form-control">
                <small><?= $lang['doanphi']['import_file_hint'] ?></small>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('importDoanphiModal')"><?= $lang['doanphi']['cancel'] ?></button>
                <button type="submit" name="import_excel" class="btn btn-primary"><?= $lang['doanphi']['import_submit'] ?></button>
            </div>
        </form>
    </div>
</div>

<script>
const studentOptions = <?= json_encode($studentOptionsList, JSON_UNESCAPED_UNICODE) ?>;
const studentOptionsMap = {};
studentOptions.forEach(option => {
    studentOptionsMap[parseInt(option.id, 10)] = option;
});

const doanphiModal = document.getElementById('addDoanphiModal');
const doanphiForm = document.querySelector('#addDoanphiModal form');
const doanphiModalTitle = document.getElementById('doanphiModalTitle');
const doanphiSubmitBtn = document.getElementById('doanphiSubmitBtn');
const doanphiIdInput = document.getElementById('doanphiIdInput');
const doanphiStudentWrapper = document.getElementById('doanphiStudentWrapper');
const doanphiStudentHidden = document.getElementById('doanphiStudentHidden');
const doanphiStudentInput = document.getElementById('doanphiStudentInput');
const doanphiAmountInput = document.getElementById('doanphiAmountInput');
const doanphiDateInput = document.getElementById('doanphiDateInput');
const doanphiStatusSelect = document.getElementById('doanphiStatusSelect');

if (typeof window.ensureModalVisible !== 'function') {
    window.ensureModalVisible = function (modalId) {
        if (typeof showModal === 'function') {
            showModal(modalId);
        } else {
            const modal = document.getElementById(modalId);
            if (modal) {
                modal.classList.add('active');
            }
        }
    };
}

if (typeof window.ensureModalHidden !== 'function') {
    window.ensureModalHidden = function (modalId) {
        if (typeof closeModal === 'function') {
            closeModal(modalId);
        } else {
            const modal = document.getElementById(modalId);
            if (modal) {
                modal.classList.remove('active');
            }
        }
    };
}

const doanphiLang = {
    addTitle: "<?= addslashes($lang['doanphi']['add_title']) ?>",
    editTitle: "<?= addslashes($lang['doanphi']['edit_title']) ?>",
    submitAdd: "<?= addslashes($lang['doanphi']['submit']) ?>",
    submitUpdate: "<?= addslashes($lang['doanphi']['submit_update']) ?>"
};

function resetDoanphiFormMode() {
    if (doanphiForm) {
        doanphiForm.reset();
    }
    initStudentAutocomplete(doanphiStudentWrapper);
    setStudentSelection(doanphiStudentWrapper, '');
    if (doanphiModalTitle) {
        doanphiModalTitle.textContent = doanphiLang.addTitle;
    }
    if (doanphiSubmitBtn) {
        doanphiSubmitBtn.name = 'add_doanphi';
        doanphiSubmitBtn.textContent = doanphiLang.submitAdd;
    }
    if (doanphiIdInput) {
        doanphiIdInput.value = '';
    }
    if (doanphiStatusSelect) {
        doanphiStatusSelect.value = 'chua_dong';
    }
    if (doanphiStudentInput) {
        doanphiStudentInput.setCustomValidity('');
    }
}

function openAddDoanphiModal() {
    resetDoanphiFormMode();
    ensureModalVisible('addDoanphiModal');
}

function openEditDoanphiModal(trigger) {
    if (!trigger) {
        return;
    }
    resetDoanphiFormMode();
    const id = trigger.getAttribute('data-id') || '';
    const studentId = trigger.getAttribute('data-student-id') || '';
    const amount = trigger.getAttribute('data-amount') || '';
    const date = trigger.getAttribute('data-date') || '';
    const status = trigger.getAttribute('data-status') || 'chua_dong';
    const studentLabel = trigger.getAttribute('data-student-label') || '';
    const studentCode = trigger.getAttribute('data-student-code') || '';
    const studentName = trigger.getAttribute('data-student-name') || '';

    if (doanphiModalTitle) {
        doanphiModalTitle.textContent = doanphiLang.editTitle;
    }
    if (doanphiSubmitBtn) {
        doanphiSubmitBtn.name = 'update_doanphi';
        doanphiSubmitBtn.textContent = doanphiLang.submitUpdate;
    }
    if (doanphiIdInput) {
        doanphiIdInput.value = id;
    }
    setStudentSelection(doanphiStudentWrapper, studentId, studentCode, studentName);
    if (!studentId && doanphiStudentInput) {
        doanphiStudentHidden.value = '';
        doanphiStudentInput.value = studentLabel;
        doanphiStudentInput.dataset.lastValid = studentLabel;
    }
    if (doanphiAmountInput) {
        doanphiAmountInput.value = amount;
    }
    if (doanphiDateInput) {
        doanphiDateInput.value = date;
    }
    if (doanphiStatusSelect) {
        doanphiStatusSelect.value = status;
    }
    if (doanphiStudentInput) {
        doanphiStudentInput.setCustomValidity('');
    }
    ensureModalVisible('addDoanphiModal');
}

function closeDoanphiModal() {
    ensureModalHidden('addDoanphiModal');
    resetDoanphiFormMode();
}

if (doanphiModal) {
    doanphiModal.addEventListener('click', function (event) {
        if (event.target === doanphiModal) {
            closeDoanphiModal();
        }
    });
}

window.openAddDoanphiModal = openAddDoanphiModal;
window.openEditDoanphiModal = openEditDoanphiModal;
window.closeDoanphiModal = closeDoanphiModal;
resetDoanphiFormMode();
function toggleSelectAllDoanphi(source) {
    const checkboxes = document.querySelectorAll('.doanphi-checkbox');
    checkboxes.forEach(cb => {
        cb.checked = source.checked;
    });
    updateDeleteButtonDoanphi();
}

function updateDeleteButtonDoanphi() {
    const selected = document.querySelectorAll('.doanphi-checkbox:checked');
    const deleteBtn = document.getElementById('deleteSelectedDoanphi');
    const exportBtn = document.getElementById('exportSelectedDoanphi');
    
    if (deleteBtn) {
        const defaultText = deleteBtn.dataset.default;
        if (selected.length > 0) {
            deleteBtn.classList.remove('disabled');
            deleteBtn.innerHTML = `
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <polyline points="3 6 5 6 21 6"></polyline>
                    <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
                </svg>
                ${defaultText} (${selected.length})`;
        } else {
            deleteBtn.classList.add('disabled');
            deleteBtn.innerHTML = `
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <polyline points="3 6 5 6 21 6"></polyline>
                    <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
                </svg>
                ${defaultText}`;
        }
    }
    
    if (exportBtn) {
        const exportLabel = exportBtn.querySelector('.quick-action-label');
        if (exportLabel) {
            if (selected.length > 0) {
                exportBtn.classList.remove('disabled');
                exportLabel.textContent = `Xuất Excel đã chọn (${selected.length})`;
            } else {
                exportBtn.classList.add('disabled');
                exportLabel.textContent = 'Xuất Excel đã chọn';
            }
        }
    }
}

function syncCheckboxesDoanphi(checkbox) {
    const doanphiId = checkbox.dataset.doanphiId;
    const exportForm = document.getElementById('exportForm');
    const deleteForm = document.getElementById('doanphiBulkForm');
    
    let exportCheckbox = exportForm.querySelector(`input[value="${doanphiId}"]`);
    let deleteCheckbox = deleteForm.querySelector(`input[value="${doanphiId}"]`);
    
    if (!exportCheckbox) {
        exportCheckbox = document.createElement('input');
        exportCheckbox.type = 'checkbox';
        exportCheckbox.name = 'selected_ids[]';
        exportCheckbox.value = doanphiId;
        exportCheckbox.checked = checkbox.checked;
        exportForm.appendChild(exportCheckbox);
    } else {
        exportCheckbox.checked = checkbox.checked;
    }
    
    if (deleteCheckbox) {
        deleteCheckbox.checked = checkbox.checked;
    }
}

function exportSelectedDoanphi() {
    const exportBtn = document.getElementById('exportSelectedDoanphi');
    if (!exportBtn || exportBtn.classList.contains('disabled')) {
        return;
    }
    const checkboxes = document.querySelectorAll('.doanphi-checkbox:checked');
    if (checkboxes.length === 0) {
        alert('Vui lòng chọn ít nhất một bản ghi đoàn phí để xuất Excel');
        return;
    }
    document.getElementById('exportForm').submit();
}

document.addEventListener('DOMContentLoaded', function() {
    const checkboxes = document.querySelectorAll('.doanphi-checkbox');
    checkboxes.forEach(cb => {
        syncCheckboxesDoanphi(cb);
    });
});

function deleteSelectedDoanphi() {
    const button = document.getElementById('deleteSelectedDoanphi');
    if (!button || button.classList.contains('disabled')) {
        return;
    }
    if (confirm('<?= $lang['doanphi']['confirm_delete_selected'] ?>')) {
        document.getElementById('doanphiBulkForm').submit();
    }
}

function deleteSingleDoanphi(id) {
    if (confirm('<?= $lang['doanphi']['confirm_delete'] ?>')) {
        document.getElementById('deleteDoanphiId').value = id;
        document.getElementById('deleteDoanphiForm').submit();
    }
}

document.addEventListener('click', function () {
    document.querySelectorAll('.quick-actions-menu').forEach(menu => menu.classList.remove('active'));
    document.querySelectorAll('.filter-panel').forEach(panel => panel.classList.remove('active'));
});

function toggleQuickActions(event, menuId) {
    event.stopPropagation();
    const menu = document.getElementById(menuId);
    document.querySelectorAll('.quick-actions-menu').forEach(item => {
        if (item !== menu) {
            item.classList.remove('active');
        }
    });
    menu.classList.toggle('active');
}

function toggleFilter(event, filterId) {
    event.stopPropagation();
    const panel = document.getElementById(filterId);
    document.querySelectorAll('.filter-panel').forEach(item => {
        if (item !== panel) {
            item.classList.remove('active');
        }
    });
    panel.classList.toggle('active');
}

function setStudentSelection(wrapper, studentId, fallbackCode = '', fallbackName = '') {
    if (!wrapper) {
        return;
    }
    const hidden = wrapper.querySelector('input[type="hidden"][name="id_sinhvien"]');
    const input = wrapper.querySelector('.student-autocomplete');
    if (!hidden || !input) {
        return;
    }
    const numericId = parseInt(studentId, 10);
    const student = Number.isNaN(numericId) ? null : (studentOptionsMap[numericId] || null);
    if (student) {
        hidden.value = student.id;
        input.value = `${student.code} - ${student.name}`;
        input.dataset.lastValid = input.value;
    } else if (!Number.isNaN(numericId) && numericId > 0 && (fallbackCode || fallbackName)) {
        hidden.value = numericId;
        const labelParts = [];
        if (fallbackCode) {
            labelParts.push(fallbackCode);
        }
        if (fallbackName) {
            labelParts.push(fallbackName);
        }
        const label = labelParts.join(' - ').trim();
        input.value = label;
        input.dataset.lastValid = label;
    } else {
        hidden.value = '';
        input.value = '';
        input.dataset.lastValid = '';
    }
}

function initStudentAutocomplete(wrapper) {
    if (!wrapper || wrapper.dataset.initialized === 'true') {
        return;
    }
    const hidden = wrapper.querySelector('input[type="hidden"][name="id_sinhvien"]');
    const input = wrapper.querySelector('.student-autocomplete');
    const list = wrapper.querySelector('.student-autocomplete-list');
    if (!hidden || !input || !list) {
        return;
    }

    input.dataset.lastValid = input.value || '';
    let results = [];
    let activeIndex = -1;

    function renderSuggestions(term) {
        list.innerHTML = '';
        list.classList.remove('active');
        results = [];
        activeIndex = -1;

        const query = term.trim().toLowerCase();
        if (query === '') {
            return;
        }

        results = studentOptions.filter(option => option.search.includes(query)).slice(0, 12);
        if (results.length === 0) {
            const empty = document.createElement('div');
            empty.className = 'student-autocomplete-empty';
            empty.textContent = '<?= addslashes($lang['doanphi']['student_no_results']) ?>';
            list.appendChild(empty);
            list.classList.add('active');
            return;
        }

        const header = document.createElement('div');
        header.className = 'student-autocomplete-header';
        header.innerHTML = '<span><?= addslashes($lang['users']['student_code']) ?></span><span><?= addslashes($lang['users']['fullname']) ?></span>';
        list.appendChild(header);

        const termRegex = new RegExp(`(${query.replace(/[.*+?^${}()|[\\]\\\\]/g, '\\$&')})`, 'ig');

        results.forEach((option, index) => {
            const item = document.createElement('div');
            item.className = 'student-autocomplete-item';
            const codeHtml = option.code.replace(termRegex, '<mark>$1</mark>');
            const nameHtml = option.name.replace(termRegex, '<mark>$1</mark>');
            item.innerHTML = `<span class="code">${codeHtml}</span><span class="name">${nameHtml}</span>`;
            item.addEventListener('mousedown', function(e) {
                e.preventDefault();
                chooseOption(index);
            });
            list.appendChild(item);
        });
        list.classList.add('active');
    }

    function updateActive() {
        const items = list.querySelectorAll('.student-autocomplete-item');
        items.forEach((item, idx) => {
            item.classList.toggle('active', idx === activeIndex);
        });
    }

    function chooseOption(index) {
        if (index < 0 || index >= results.length) {
            return;
        }
        const selected = results[index];
        hidden.value = selected.id;
        input.value = `${selected.code} - ${selected.name}`;
        input.dataset.lastValid = input.value;
        list.classList.remove('active');
    }

    input.addEventListener('input', function() {
        hidden.value = '';
        renderSuggestions(input.value);
        input.setCustomValidity('');
    });

    input.addEventListener('focus', function() {
        if (input.value !== '') {
            renderSuggestions(input.value);
        }
    });

    input.addEventListener('keydown', function(event) {
        if (!list.classList.contains('active')) {
            return;
        }
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            if (activeIndex < results.length - 1) {
                activeIndex += 1;
                updateActive();
            }
        } else if (event.key === 'ArrowUp') {
            event.preventDefault();
            if (activeIndex > 0) {
                activeIndex -= 1;
                updateActive();
            }
        } else if (event.key === 'Enter') {
            event.preventDefault();
            if (activeIndex >= 0) {
                chooseOption(activeIndex);
            }
        } else if (event.key === 'Escape') {
            list.classList.remove('active');
        }
    });

    input.addEventListener('blur', function() {
        setTimeout(() => {
            list.classList.remove('active');
            if (hidden.value === '') {
                const exact = studentOptions.find(option => `${option.code} - ${option.name}`.toLowerCase() === input.value.trim().toLowerCase());
                if (exact) {
                    hidden.value = exact.id;
                    input.value = `${exact.code} - ${exact.name}`;
                    input.dataset.lastValid = input.value;
                } else {
                    input.value = input.dataset.lastValid || '';
                    if (input.value === '') {
                        input.setCustomValidity('<?= addslashes($lang['doanphi']['student_invalid']) ?>');
                        input.reportValidity();
                    }
                }
            }
        }, 120);
    });

    const form = input.closest('form');
    if (form) {
        form.addEventListener('submit', function(event) {
            if (hidden.value === '') {
                event.preventDefault();
                input.setCustomValidity('<?= addslashes($lang['doanphi']['student_invalid']) ?>');
                input.reportValidity();
            }
        });
    }

    wrapper.dataset.initialized = 'true';
}

document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('.student-autocomplete-wrapper').forEach(initStudentAutocomplete);
});
</script>

