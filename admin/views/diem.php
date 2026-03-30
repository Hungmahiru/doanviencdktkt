<?php
$db = Database::getInstance()->getConnection();

$errors = [];
$success = null;
$importWarnings = [];
$importErrorMessage = null;

$allStudents = $db->query('SELECT id, ma_sinhvien, hoten, trang_thai FROM sinhvien ORDER BY hoten')->fetchAll();
$studentMap = [];
foreach ($allStudents as $student) {
    $studentMap[$student['id']] = $student;
    $studentMap[strtolower($student['ma_sinhvien'])] = $student;
}
$activeStudents = array_values(array_filter($allStudents, function ($student) {
    return strtolower($student['trang_thai'] ?? '') === 'dang_hoc';
}));
$studentOptionsList = array_map(function ($student) {
    $searchKey = strtolower($student['ma_sinhvien'] . ' ' . $student['hoten']);
    return [
        'id' => (int)$student['id'],
        'code' => $student['ma_sinhvien'],
        'name' => $student['hoten'],
        'search' => $searchKey
    ];
}, $activeStudents);

$moveToTrash = function ($record) use ($db) {
    $stmt = $db->prepare('INSERT INTO thungrac (table_name, deleted_data) VALUES (?, ?)');
    $stmt->execute(['diem_doanvien', json_encode($record, JSON_UNESCAPED_UNICODE)]);
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_diem'])) {
        $studentId = (int)($_POST['id_sinhvien'] ?? 0);
        $year = trim($_POST['nam_hoc'] ?? '');
        $score = $_POST['diem'] ?? '';
        $note = Helper::sanitize($_POST['ghi_chu'] ?? '');

        if ($studentId === 0 || $year === '' || $score === '') {
            $errors[] = $lang['diem']['error_required'];
        } elseif (!isset($studentMap[$studentId])) {
            $errors[] = $lang['diem']['error_not_found'];
        } elseif (!is_numeric($score) || $score < 0 || $score > 100) {
            $errors[] = $lang['diem']['error_score'];
        } else {
            $scoreValue = round((float)$score, 2);
            $checkStmt = $db->prepare('SELECT id FROM diem_doanvien WHERE id_sinhvien = ? AND nam_hoc = ? LIMIT 1');
            $checkStmt->execute([$studentId, $year]);
            $existing = $checkStmt->fetch();
            if ($existing) {
                $updateStmt = $db->prepare('UPDATE diem_doanvien SET diem = ?, ghi_chu = ? WHERE id = ?');
                $updateStmt->execute([$scoreValue, $note, $existing['id']]);
                $success = $lang['diem']['success_update'];
            } else {
                $insertStmt = $db->prepare('INSERT INTO diem_doanvien (id_sinhvien, nam_hoc, diem, ghi_chu) VALUES (?, ?, ?, ?)');
                $insertStmt->execute([$studentId, $year, $scoreValue, $note]);
                $success = $lang['diem']['success_add'];
            }
        }
    }

    if (isset($_POST['update_diem'])) {
        $recordId = (int)($_POST['diem_id'] ?? 0);
        $studentId = (int)($_POST['id_sinhvien'] ?? 0);
        $year = trim($_POST['nam_hoc'] ?? '');
        $score = $_POST['diem'] ?? '';
        $note = Helper::sanitize($_POST['ghi_chu'] ?? '');

        if ($recordId <= 0 || $studentId === 0 || $year === '' || $score === '') {
            $errors[] = $lang['diem']['error_required'];
        } elseif (!isset($studentMap[$studentId])) {
            $errors[] = $lang['diem']['error_not_found'];
        } elseif (!is_numeric($score) || $score < 0 || $score > 100) {
            $errors[] = $lang['diem']['error_score'];
        } else {
            $recordStmt = $db->prepare('SELECT * FROM diem_doanvien WHERE id = ?');
            $recordStmt->execute([$recordId]);
            $existingRecord = $recordStmt->fetch();
            if (!$existingRecord) {
                $errors[] = $lang['diem']['error_not_found'];
            } else {
                $duplicateStmt = $db->prepare('SELECT id FROM diem_doanvien WHERE id_sinhvien = ? AND nam_hoc = ? AND id <> ? LIMIT 1');
                $duplicateStmt->execute([$studentId, $year, $recordId]);
                $duplicate = $duplicateStmt->fetch();
                if ($duplicate) {
                    $errors[] = $lang['diem']['error_exists'] ?? $lang['diem']['error_required'];
                } else {
                    $scoreValue = round((float)$score, 2);
                    $updateStmt = $db->prepare('UPDATE diem_doanvien SET id_sinhvien = ?, nam_hoc = ?, diem = ?, ghi_chu = ? WHERE id = ?');
                    $updateStmt->execute([$studentId, $year, $scoreValue, $note, $recordId]);
                    $success = $lang['diem']['success_update'];
                }
            }
        }
    }

    if (isset($_POST['delete_diem'])) {
        $recordId = (int)($_POST['diem_id'] ?? 0);
        if ($recordId > 0) {
            $recordStmt = $db->prepare('SELECT d.*, s.ma_sinhvien, s.hoten FROM diem_doanvien d LEFT JOIN sinhvien s ON d.id_sinhvien = s.id WHERE d.id = ?');
            $recordStmt->execute([$recordId]);
            $record = $recordStmt->fetch();
            if ($record) {
                $moveToTrash($record);
                $deleteStmt = $db->prepare('DELETE FROM diem_doanvien WHERE id = ?');
                $deleteStmt->execute([$recordId]);
                $success = $lang['diem']['success_delete'];
            }
        }
    }

    if (isset($_POST['export_selected'])) {
        if (!empty($_POST['selected_ids']) && is_array($_POST['selected_ids'])) {
            $selectedIds = array_map('intval', $_POST['selected_ids']);
            $placeholders = implode(',', array_fill(0, count($selectedIds), '?'));
            
            $stmt = $db->prepare("SELECT d.id, sv.ma_sinhvien, sv.hoten, d.nam_hoc, d.diem, d.ghi_chu FROM diem_doanvien d LEFT JOIN sinhvien sv ON d.id_sinhvien = sv.id WHERE d.id IN ($placeholders) ORDER BY d.nam_hoc DESC, sv.hoten");
            $stmt->execute($selectedIds);
            $records = $stmt->fetchAll();
            
            if (!empty($records)) {
                ob_clean();
                header('Content-Type: text/csv; charset=utf-8');
                header('Content-Disposition: attachment; filename=diem_export_selected_' . date('Y-m-d') . '.csv');
                
                $output = fopen('php://output', 'w');
                fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
                
                fputcsv($output, ['ID', 'Mã SV', 'Họ Tên', 'Năm Học', 'Điểm', 'Ghi Chú']);
                
                foreach ($records as $record) {
                    fputcsv($output, [
                        $record['id'],
                        $record['ma_sinhvien'] ?? '',
                        $record['hoten'] ?? '',
                        $record['nam_hoc'],
                        $record['diem'],
                        $record['ghi_chu'] ?? ''
                    ]);
                }
                
                fclose($output);
                exit();
            }
        }
        $errors[] = 'Vui lòng chọn ít nhất một bản ghi điểm để xuất Excel';
    }
    
    if (isset($_POST['delete_selected']) && !empty($_POST['selected_ids']) && is_array($_POST['selected_ids'])) {
        $deleted = 0;
        $recordStmt = $db->prepare('SELECT d.*, s.ma_sinhvien, s.hoten FROM diem_doanvien d LEFT JOIN sinhvien s ON d.id_sinhvien = s.id WHERE d.id = ?');
        $deleteStmt = $db->prepare('DELETE FROM diem_doanvien WHERE id = ?');
        foreach ($_POST['selected_ids'] as $id) {
            $recordId = (int)$id;
            if ($recordId > 0) {
                $recordStmt->execute([$recordId]);
                $record = $recordStmt->fetch();
                if ($record) {
                    $moveToTrash($record);
                    $deleteStmt->execute([$recordId]);
                    $deleted++;
                }
            }
        }
        if ($deleted > 0) {
            $success = str_replace('{count}', $deleted, $lang['diem']['success_delete_selected']);
        }
    }

    if (isset($_POST['import_excel']) && isset($_FILES['excel_file'])) {
        $file = $_FILES['excel_file'];
        $rows = Helper::readSpreadsheet($file, $importWarnings, $importErrorMessage);
        if (empty($rows)) {
            $errors[] = $importErrorMessage ?? ($lang['diem']['import_invalid_type'] ?? 'Không thể import file.');
        } else {
            $header = array_shift($rows);
            $header = Helper::normalizeSpreadsheetHeader($header);
            $headerIndex = Helper::buildSpreadsheetHeaderIndex($header);

            $colMaSv = Helper::resolveSpreadsheetColumn($headerIndex, ['ma_sinhvien', 'masinhvien', 'masv', 'studentcode'], $header);
            $colNamHoc = Helper::resolveSpreadsheetColumn($headerIndex, ['nam_hoc', 'namhoc', 'year', 'nienkhoa'], $header);
            $colDiem = Helper::resolveSpreadsheetColumn($headerIndex, ['diem', 'score', 'ketqua'], $header);
            $colGhiChu = Helper::resolveSpreadsheetColumn($headerIndex, ['ghi_chu', 'ghichu', 'note'], $header);

            if ($colMaSv === null || $colNamHoc === null || $colDiem === null) {
                $errors[] = $lang['diem']['import_missing'];
            } else {
                $count = 0;
                $missingStudents = [];
                $invalidScores = 0;
                $duplicateCount = 0;
                $duplicateSamples = [];

                $checkStmt = $db->prepare('SELECT id FROM diem_doanvien WHERE id_sinhvien = ? AND nam_hoc = ? LIMIT 1');
                $insertStmt = $db->prepare('INSERT INTO diem_doanvien (id_sinhvien, nam_hoc, diem, ghi_chu) VALUES (?, ?, ?, ?)');
                $studentStmt = $db->prepare('SELECT id FROM sinhvien WHERE ma_sinhvien = ? LIMIT 1');

                foreach ($rows as $row) {
                    $code = Helper::sanitize($row[$colMaSv] ?? '');
                    $year = Helper::sanitize($row[$colNamHoc] ?? '');
                    $scoreRaw = trim($row[$colDiem] ?? '');
                    if ($code === '' || $year === '' || $scoreRaw === '') {
                        continue;
                    }
                    if (!is_numeric($scoreRaw)) {
                        $invalidScores++;
                        continue;
                    }
                    $scoreValue = (float)$scoreRaw;
                    if ($scoreValue < 0 || $scoreValue > 100) {
                        $invalidScores++;
                        continue;
                    }

                    $studentStmt->execute([$code]);
                    $student = $studentStmt->fetch();
                    if (!$student) {
                        if (count($missingStudents) < 5) {
                            $missingStudents[] = $code;
                        }
                        continue;
                    }

                    $noteValue = $colGhiChu !== null ? Helper::sanitize($row[$colGhiChu] ?? '') : '';
                    $checkStmt->execute([$student['id'], $year]);
                    $existing = $checkStmt->fetch();
                    if ($existing) {
                        $duplicateCount++;
                        if (count($duplicateSamples) < 5) {
                            $duplicateSamples[] = $code . ' (' . $year . ')';
                        }
                        continue;
                    } else {
                        $insertStmt->execute([$student['id'], $year, $scoreValue, $noteValue]);
                    }
                    $count++;
                }

                if ($count > 0) {
                    $success = str_replace('{count}', $count, $lang['diem']['success_import']);
                } else {
                    $errors[] = 'Không có bản ghi điểm nào được import.';
                }

                if (!empty($missingStudents)) {
                    $importWarnings[] = 'Bỏ qua một số dòng vì không tìm thấy sinh viên: ' . implode(', ', array_unique($missingStudents));
                }
                if ($invalidScores > 0) {
                    $importWarnings[] = 'Bỏ qua ' . $invalidScores . ' dòng vì giá trị điểm không hợp lệ.';
                }
                if ($duplicateCount > 0) {
                    $message = 'Bỏ qua ' . $duplicateCount . ' dòng vì điểm đã tồn tại.';
                    if (!empty($duplicateSamples)) {
                        $message .= ' Ví dụ: ' . implode(', ', $duplicateSamples);
                    }
                    $importWarnings[] = $message;
                }
            }
        }
    }
}

$keyword = trim($_GET['search'] ?? '');
$yearFilter = $_GET['year'] ?? 'all';

$query = 'SELECT d.id, d.id_sinhvien, d.nam_hoc, d.diem, d.ghi_chu, s.ma_sinhvien, s.hoten 
          FROM diem_doanvien d 
          LEFT JOIN sinhvien s ON d.id_sinhvien = s.id';
$conditions = [];
$params = [];

if ($keyword !== '') {
    $conditions[] = '(s.ma_sinhvien LIKE ? OR s.hoten LIKE ? OR d.nam_hoc LIKE ?)';
    $params[] = '%' . $keyword . '%';
    $params[] = '%' . $keyword . '%';
    $params[] = '%' . $keyword . '%';
}

if ($yearFilter !== 'all' && $yearFilter !== '') {
    $conditions[] = 'd.nam_hoc = ?';
    $params[] = $yearFilter;
}

if (!empty($conditions)) {
    $query .= ' WHERE ' . implode(' AND ', $conditions);
}

// Phân trang
$perPage = 20;
$currentPage = max(1, (int)($_GET['page'] ?? 1));
$offset = ($currentPage - 1) * $perPage;

try {
    // Đếm tổng số bản ghi
    $countQuery = 'SELECT COUNT(*) FROM diem_doanvien d LEFT JOIN sinhvien s ON d.id_sinhvien = s.id';
    if (!empty($conditions)) {
        $countQuery .= ' WHERE ' . implode(' AND ', $conditions);
    }
    $countStmt = $db->prepare($countQuery);
    $countStmt->execute($params);
    $totalRecords = (int)$countStmt->fetchColumn();
    
    // Lấy dữ liệu có phân trang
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
    error_log('Error fetching diem: ' . $e->getMessage());
    $records = [];
    $totalRecords = 0;
    $totalPages = 1;
    $currentPage = 1;
    if (!isset($errors) || !is_array($errors)) {
        $errors = [];
    }
    $errors[] = 'Lỗi khi tải danh sách điểm: ' . $e->getMessage();
}

$yearOptions = $db->query('SELECT DISTINCT nam_hoc FROM diem_doanvien ORDER BY nam_hoc DESC')->fetchAll(PDO::FETCH_COLUMN);
?>

<div class="page-header">
    <h2><?= $lang['diem']['title'] ?></h2>
    <div class="quick-actions">
        <button class="quick-actions-btn" type="button" onclick="toggleQuickActions(event, 'diemActions')">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <line x1="4" y1="6" x2="20" y2="6"></line>
                <line x1="4" y1="12" x2="20" y2="12"></line>
                <line x1="4" y1="18" x2="14" y2="18"></line>
            </svg>
            <?= $lang['diem']['quick_actions'] ?>
        </button>
        <div class="quick-actions-menu" id="diemActions">
            <button type="button" onclick="showModal('addDiemModal')">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <line x1="12" y1="5" x2="12" y2="19"></line>
                    <line x1="5" y1="12" x2="19" y2="12"></line>
                </svg>
                <?= $lang['diem']['quick_add'] ?>
            </button>
            <button type="button" onclick="showModal('importDiemModal')">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                    <polyline points="17 8 12 3 7 8"></polyline>
                    <line x1="12" y1="3" x2="12" y2="15"></line>
                </svg>
                <?= $lang['diem']['quick_import'] ?>
            </button>
            <a href="dashboard.php?p=<?= SecureAccess::encryptPage('diem') ?>&export_excel=1">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                    <polyline points="7 10 12 15 17 10"></polyline>
                    <line x1="12" y1="15" x2="12" y2="3"></line>
                </svg>
                Xuất Excel tất cả
            </a>
            <button type="button" class="disabled" id="exportSelectedDiem" onclick="exportSelectedDiem()">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                    <polyline points="7 10 12 15 17 10"></polyline>
                    <line x1="12" y1="15" x2="12" y2="3"></line>
                </svg>
                <span class="quick-action-label">Xuất Excel đã chọn</span>
            </button>
            <button type="button" class="danger disabled" id="deleteSelectedDiem" data-default="<?= $lang['diem']['quick_delete'] ?>" onclick="deleteSelectedDiem()">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <polyline points="3 6 5 6 21 6"></polyline>
                    <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
                </svg>
                <?= $lang['diem']['quick_delete'] ?>
            </button>
        </div>
    </div>
</div>

<?php $isFilterActive = ($keyword !== '' || ($yearFilter !== 'all' && $yearFilter !== '')); ?>
<div class="filter-bar">
    <button type="button" class="filter-toggle <?= $isFilterActive ? 'active' : '' ?>" onclick="toggleFilter(event, 'diemFilter')">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M3 4h18"></path>
            <path d="M8 8h8"></path>
            <path d="M10 12h4"></path>
            <path d="M12 16h0"></path>
        </svg>
        <?= $lang['activities']['filter_toggle'] ?>
    </button>
    <div class="filter-panel" id="diemFilter" onclick="event.stopPropagation();">
        <form method="GET">
            <input type="hidden" name="page" value="diem">
            <div class="form-row">
                <div class="form-group">
                    <label><?= $lang['diem']['filter_keyword'] ?></label>
                    <input type="text" name="search" value="<?= htmlspecialchars($keyword) ?>" placeholder="<?= $lang['diem']['search_placeholder'] ?>">
                </div>
                <div class="form-group">
                    <label><?= $lang['diem']['filter_year'] ?></label>
                    <select name="year">
                        <option value="all"><?= $lang['diem']['year_all'] ?></option>
                        <?php foreach ($yearOptions as $yearOption): ?>
                            <option value="<?= htmlspecialchars($yearOption) ?>" <?= $yearFilter === $yearOption ? 'selected' : '' ?>><?= htmlspecialchars($yearOption) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary"><?= $lang['diem']['filter_apply'] ?></button>
                <a href="dashboard.php?p=<?= SecureAccess::encryptPage('diem') ?>" class="btn btn-secondary"><?= $lang['diem']['filter_reset'] ?></a>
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
        <?php foreach ($errors as $error): ?>
            <div><?= htmlspecialchars($error) ?></div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <label class="checkbox-label">
            <input type="checkbox" id="selectAllDiem" onchange="toggleSelectAllDiem(this)">
            <span><?= sprintf($lang['diem']['select_all'], $totalRecords ?? 0) ?></span>
        </label>
    </div>
    <div class="card-body">
        <form method="POST" id="diemBulkForm">
            <input type="hidden" name="delete_selected" value="1">
            <div class="table-responsive">
                <table class="data-table data-table-compact">
                    <thead>
                        <tr>
                            <th width="50"><input type="checkbox" disabled></th>
                            <th><?= $lang['users']['student_code'] ?></th>
                            <th><?= $lang['users']['fullname'] ?></th>
                            <th><?= $lang['diem']['year'] ?></th>
                            <th><?= $lang['diem']['score'] ?></th>
                            <th><?= $lang['diem']['note'] ?></th>
                            <th><?= $lang['diem']['actions'] ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($records)): ?>
                            <tr>
                                <td colspan="7" class="empty-state"><?= $lang['diem']['empty_state'] ?></td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($records as $record): ?>
                                <tr>
                                    <td>
                                        <input type="checkbox" name="selected_ids[]" value="<?= $record['id'] ?>" class="diem-checkbox" onchange="updateDeleteButtonDiem(); syncCheckboxesDiem(this)" data-diem-id="<?= $record['id'] ?>">
                                    </td>
                                    <td><?= htmlspecialchars($record['ma_sinhvien'] ?? '') ?></td>
                                    <td><?= htmlspecialchars($record['hoten'] ?? '') ?></td>
                                    <td><?= htmlspecialchars($record['nam_hoc'] ?? '') ?></td>
                                    <td><?= htmlspecialchars($record['diem'] ?? '') ?></td>
                                    <td><?= htmlspecialchars($record['ghi_chu'] ?? '') ?></td>
                                    <td>
                                        <div class="action-buttons">
                                            <button
                                                type="button"
                                                class="btn-icon btn-edit"
                                                onclick="openEditDiemModal(this)"
                                                data-id="<?= $record['id'] ?>"
                                                data-student="<?= (int)($record['id_sinhvien'] ?? 0) ?>"
                                                data-student-code="<?= htmlspecialchars($record['ma_sinhvien'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                data-student-name="<?= htmlspecialchars($record['hoten'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                data-year="<?= htmlspecialchars($record['nam_hoc'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                data-score="<?= htmlspecialchars($record['diem'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                data-note="<?= htmlspecialchars($record['ghi_chu'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                            >
                                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path>
                                                    <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path>
                                                </svg>
                                            </button>
                                            <form method="POST" onsubmit="return confirm('<?= $lang['diem']['confirm_delete'] ?>')">
                                                <input type="hidden" name="diem_id" value="<?= $record['id'] ?>">
                                                <button type="submit" name="delete_diem" class="btn-icon btn-delete" title="<?= $lang['diem']['delete'] ?>">
                                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                        <polyline points="3 6 5 6 21 6"></polyline>
                                                        <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
                                                    </svg>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </form>
        <form method="POST" id="exportForm" style="display: none;">
            <input type="hidden" name="export_selected" value="1">
        </form>
        
        <?php if (isset($totalPages) && $totalPages > 1): ?>
        <div class="pagination">
            <div class="pagination-wrapper">
                <?php
                    $queryParams = $_GET;
                    unset($queryParams['page']);
                    $baseUrl = 'dashboard.php?p=' . SecureAccess::encryptPage('diem');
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

<div id="addDiemModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3><?= $lang['diem']['add_title'] ?></h3>
            <button class="modal-close" onclick="closeModal('addDiemModal')">&times;</button>
        </div>
        <form method="POST" class="modal-body">
            <div class="form-group">
                <label><?= $lang['diem']['student'] ?></label>
                <div class="student-autocomplete-wrapper" data-name="id_sinhvien">
                    <input type="hidden" name="id_sinhvien" value="">
                    <input type="text"
                           class="student-autocomplete"
                           placeholder="<?= htmlspecialchars($lang['diem']['student_search']) ?>"
                           autocomplete="off"
                           required>
                    <div class="student-autocomplete-list" role="listbox"></div>
                </div>
            </div>
            <div class="form-group">
                <label><?= $lang['diem']['year'] ?></label>
                <input type="text" name="nam_hoc" placeholder="<?= $lang['diem']['year_placeholder'] ?>" required>
            </div>
            <div class="form-group">
                <label><?= $lang['diem']['score'] ?></label>
                <input type="number" name="diem" min="0" max="100" step="0.01" placeholder="<?= $lang['diem']['score_placeholder'] ?>" required>
            </div>
            <div class="form-group">
                <label><?= $lang['diem']['note'] ?></label>
                <textarea name="ghi_chu" rows="2"></textarea>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('addDiemModal')"><?= $lang['diem']['cancel'] ?></button>
                <button type="submit" name="add_diem" class="btn btn-primary"><?= $lang['diem']['submit'] ?></button>
            </div>
        </form>
    </div>
</div>

<div id="editDiemModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3><?= $lang['diem']['edit_title'] ?></h3>
            <button class="modal-close" onclick="closeModal('editDiemModal')">&times;</button>
        </div>
        <form method="POST" class="modal-body" id="editDiemForm">
            <input type="hidden" name="update_diem" value="1">
            <input type="hidden" name="diem_id" value="">
            <div class="form-group">
                <label><?= $lang['diem']['student'] ?></label>
                <div class="student-autocomplete-wrapper" data-name="id_sinhvien">
                    <input type="hidden" name="id_sinhvien" value="">
                    <input type="text"
                           class="student-autocomplete"
                           placeholder="<?= htmlspecialchars($lang['diem']['student_search']) ?>"
                           autocomplete="off"
                           required>
                    <div class="student-autocomplete-list" role="listbox"></div>
                </div>
            </div>
            <div class="form-group">
                <label><?= $lang['diem']['year'] ?></label>
                <input type="text" name="nam_hoc" required>
            </div>
            <div class="form-group">
                <label><?= $lang['diem']['score'] ?></label>
                <input type="number" name="diem" min="0" max="100" step="0.01" required>
            </div>
            <div class="form-group">
                <label><?= $lang['diem']['note'] ?></label>
                <textarea name="ghi_chu" rows="3"></textarea>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('editDiemModal')"><?= $lang['diem']['cancel'] ?></button>
                <button type="submit" class="btn btn-primary"><?= $lang['diem']['update_submit'] ?></button>
            </div>
        </form>
    </div>
</div>

<div id="importDiemModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3><?= $lang['diem']['import_title'] ?></h3>
            <button class="modal-close" onclick="closeModal('importDiemModal')">&times;</button>
        </div>
        <form method="POST" enctype="multipart/form-data" class="modal-body">
            <div class="alert alert-info">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <circle cx="12" cy="12" r="10"></circle>
                    <line x1="12" y1="16" x2="12" y2="12"></line>
                    <line x1="12" y1="8" x2="12.01" y2="8"></line>
                </svg>
                <div>
                    <strong><?= $lang['diem']['import_instruction'] ?></strong>
                    <p><small><?= $lang['diem']['import_note'] ?></small></p>
                    <a href="dashboard.php?p=<?= SecureAccess::encryptPage('diem') ?>&download_template=1" class="download-link">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                            <polyline points="7 10 12 15 17 10"></polyline>
                            <line x1="12" y1="15" x2="12" y2="3"></line>
                        </svg>
                        <?= $lang['diem']['download_template'] ?>
                    </a>
                </div>
            </div>
            <div class="form-group">
                <label><?= $lang['diem']['import_file_label'] ?></label>
                <input type="file" name="excel_file" accept=".csv" required>
                <small><?= $lang['diem']['import_file_hint'] ?></small>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('importDiemModal')"><?= $lang['diem']['cancel'] ?></button>
                <button type="submit" name="import_excel" class="btn btn-primary"><?= $lang['diem']['import_submit'] ?></button>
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
if (typeof window.toggleQuickActions !== 'function') {
    window.toggleQuickActions = function(event, menuId) {
        event.stopPropagation();
        const menu = document.getElementById(menuId);
        document.querySelectorAll('.quick-actions-menu').forEach(item => {
            if (item !== menu) {
                item.classList.remove('active');
            }
        });
        if (menu) {
            menu.classList.toggle('active');
        }
    };
}

if (typeof window.toggleFilter !== 'function') {
    window.toggleFilter = function(event, filterId) {
        event.stopPropagation();
        const panel = document.getElementById(filterId);
        document.querySelectorAll('.filter-panel').forEach(item => {
            if (item !== panel) {
                item.classList.remove('active');
            }
        });
        if (panel) {
            panel.classList.toggle('active');
        }
    };
}

function toggleSelectAllDiem(source) {
    const boxes = document.querySelectorAll('.diem-checkbox');
    boxes.forEach(cb => cb.checked = source.checked);
    updateDeleteButtonDiem();
}

function updateDeleteButtonDiem() {
    const selected = document.querySelectorAll('.diem-checkbox:checked');
    const deleteBtn = document.getElementById('deleteSelectedDiem');
    const exportBtn = document.getElementById('exportSelectedDiem');
    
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

function syncCheckboxesDiem(checkbox) {
    const diemId = checkbox.dataset.diemId;
    const exportForm = document.getElementById('exportForm');
    const deleteForm = document.getElementById('bulkDiemForm');
    
    let exportCheckbox = exportForm.querySelector(`input[value="${diemId}"]`);
    let deleteCheckbox = deleteForm.querySelector(`input[value="${diemId}"]`);
    
    if (!exportCheckbox) {
        exportCheckbox = document.createElement('input');
        exportCheckbox.type = 'checkbox';
        exportCheckbox.name = 'selected_ids[]';
        exportCheckbox.value = diemId;
        exportCheckbox.checked = checkbox.checked;
        exportForm.appendChild(exportCheckbox);
    } else {
        exportCheckbox.checked = checkbox.checked;
    }
    
    if (deleteCheckbox) {
        deleteCheckbox.checked = checkbox.checked;
    }
}

function exportSelectedDiem() {
    const exportBtn = document.getElementById('exportSelectedDiem');
    if (!exportBtn || exportBtn.classList.contains('disabled')) {
        return;
    }
    const checkboxes = document.querySelectorAll('.diem-checkbox:checked');
    if (checkboxes.length === 0) {
        alert('Vui lòng chọn ít nhất một bản ghi điểm để xuất Excel');
        return;
    }
    document.getElementById('exportForm').submit();
}

document.addEventListener('DOMContentLoaded', function() {
    const checkboxes = document.querySelectorAll('.diem-checkbox');
    checkboxes.forEach(cb => {
        syncCheckboxesDiem(cb);
    });
});

function deleteSelectedDiem() {
    const button = document.getElementById('deleteSelectedDiem');
    if (!button || button.classList.contains('disabled')) {
        return;
    }
    if (confirm('<?= $lang['diem']['confirm_delete'] ?>')) {
        document.getElementById('diemBulkForm').submit();
    }
}

function openEditDiemModal(button) {
    if (!button) {
        return;
    }
    const form = document.getElementById('editDiemForm');
    if (!form) {
        return;
    }
    form.reset();

    const setValue = (selector, value) => {
        const field = form.querySelector(selector);
        if (field) {
            field.value = value != null ? value : '';
        }
    };

    setValue('input[name="diem_id"]', button.dataset.id || '');
    const studentWrapper = form.querySelector('.student-autocomplete-wrapper');
    setStudentSelection(
        studentWrapper,
        button.dataset.student || '',
        button.dataset.studentCode || '',
        button.dataset.studentName || ''
    );
    setValue('input[name="nam_hoc"]', button.dataset.year || '');
    setValue('input[name="diem"]', button.dataset.score || '');
    setValue('textarea[name="ghi_chu"]', button.dataset.note || '');

    if (typeof showModal === 'function') {
        showModal('editDiemModal');
    } else {
        document.getElementById('editDiemModal').classList.add('active');
    }
}

document.addEventListener('click', function() {
    document.querySelectorAll('.quick-actions-menu').forEach(menu => menu.classList.remove('active'));
    document.querySelectorAll('.filter-panel').forEach(panel => panel.classList.remove('active'));
});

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
            empty.textContent = '<?= addslashes($lang['diem']['student_no_results']) ?>';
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
                } else {
                    input.value = input.dataset.lastValid || '';
                    if (input.value === '') {
                        input.setCustomValidity('<?= addslashes($lang['diem']['student_invalid']) ?>');
                        input.reportValidity();
                    }
                }
            }
        }, 120);
    });

    input.addEventListener('input', function() {
        input.setCustomValidity('');
    });

    const form = input.closest('form');
    if (form) {
        form.addEventListener('submit', function(event) {
            if (hidden.value === '') {
                event.preventDefault();
                input.setCustomValidity('<?= addslashes($lang['diem']['student_invalid']) ?>');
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

