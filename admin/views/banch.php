<?php
$db = Database::getInstance()->getConnection();

$errors = [];
$success = null;
$importWarnings = [];
$importErrorMessage = null;

$letters = range('A', 'Z');
$keyword = trim($_GET['search'] ?? '');
$positionFilter = $_GET['position'] ?? 'all';
$letter = strtoupper($_GET['letter'] ?? '');

$moveToTrash = function ($record) use ($db) {
    $stmt = $db->prepare('INSERT INTO thungrac (table_name, deleted_data) VALUES (?, ?)');
    $stmt->execute(['banch', json_encode($record, JSON_UNESCAPED_UNICODE)]);
};

$normalizeBanchImageValue = function ($value) {
    if (!is_string($value)) {
        return '';
    }
    $trimmed = str_replace('\\', '/', trim($value));
    if ($trimmed === '') {
        return '';
    }

    if (preg_match('#^https?://#i', $trimmed)) {
        $parsedPath = parse_url($trimmed, PHP_URL_PATH);
        $trimmed = is_string($parsedPath) ? $parsedPath : '';
    }

    $segments = preg_split('#/+#', $trimmed, -1, PREG_SPLIT_NO_EMPTY);
    if (empty($segments)) {
        return '';
    }

    $filtered = array_values(array_filter($segments, function ($segment) {
        $lower = strtolower($segment);
        return $lower !== 'public' && $lower !== 'uploads';
    }));

    if (empty($filtered)) {
        return '';
    }

    $filename = end($filtered);
    if (!preg_match('#\.(jpg|jpeg|png|gif|webp|svg)$#i', $filename)) {
        return '';
    }

    if (stripos($filename, 'public/') !== false || stripos($filename, 'index.php') !== false) {
        return '';
    }

    return $filename;
};

$buildBanchImageUrl = function ($value) use ($normalizeBanchImageValue) {
    $normalized = $normalizeBanchImageValue($value);
    if ($normalized === '') {
        return '';
    }
    if (preg_match('#^https?://#i', $normalized)) {
        return $normalized;
    }
    return rtrim(BASE_URL, '/') . '/public/uploads/' . ltrim($normalized, '/');
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_banch'])) {
        $fullname = Helper::sanitize($_POST['hoten'] ?? '');
        $birthday = $_POST['ngay_sinh'] ?? '';
        $position = Helper::sanitize($_POST['chuc_vu'] ?? '');
        $phone = Helper::sanitize($_POST['sdt'] ?? '');

        if ($fullname === '' || $birthday === '' || $position === '') {
            $errors[] = $lang['common']['required'];
        } else {
            $imagePath = '';
            if (isset($_FILES['image_av']) && $_FILES['image_av']['error'] === 0) {
                $upload = Helper::uploadFile($_FILES['image_av'], UPLOAD_PATH, ['jpg', 'jpeg', 'png']);
                if ($upload['success']) {
                    $imagePath = $normalizeBanchImageValue($upload['filename']);
                }
            }

            $stmt = $db->prepare('INSERT INTO banch (hoten, ngay_sinh, chuc_vu, sdt, image_av) VALUES (?, ?, ?, ?, ?)');
            $stmt->execute([$fullname, $birthday, $position, $phone, $imagePath]);
            $success = $lang['banch']['success_add'];
        }
    }

    if (isset($_POST['update_banch'])) {
        $memberId = (int)($_POST['banch_id'] ?? 0);
        $fullname = Helper::sanitize($_POST['hoten'] ?? '');
        $birthday = $_POST['ngay_sinh'] ?? '';
        $position = Helper::sanitize($_POST['chuc_vu'] ?? '');
        $phone = Helper::sanitize($_POST['sdt'] ?? '');
        $currentImage = Helper::sanitize($_POST['current_image'] ?? '');

        if ($memberId <= 0) {
            $errors[] = $lang['banch']['not_found'] ?? 'Thành viên không tồn tại.';
        } elseif ($fullname === '' || $birthday === '' || $position === '') {
            $errors[] = $lang['common']['required'];
        } elseif (strtotime($birthday) === false) {
            $errors[] = $lang['banch']['invalid_date'] ?? 'Ngày sinh không hợp lệ.';
        } else {
            $recordStmt = $db->prepare('SELECT * FROM banch WHERE id = ?');
            $recordStmt->execute([$memberId]);
            $existing = $recordStmt->fetch();
            if (!$existing) {
                $errors[] = $lang['banch']['not_found'] ?? 'Thành viên không tồn tại.';
            } else {
                $imagePath = $normalizeBanchImageValue($existing['image_av'] ?? '');
                if (isset($_FILES['image_av']) && $_FILES['image_av']['error'] === 0) {
                    $upload = Helper::uploadFile($_FILES['image_av'], UPLOAD_PATH, ['jpg', 'jpeg', 'png']);
                    if ($upload['success']) {
                        $imagePath = $normalizeBanchImageValue($upload['filename']);
                    }
                } elseif ($currentImage !== '') {
                    $imagePath = $normalizeBanchImageValue($currentImage);
                } else {
                    $imagePath = '';
                }

                $updateStmt = $db->prepare('UPDATE banch SET hoten = ?, ngay_sinh = ?, chuc_vu = ?, sdt = ?, image_av = ? WHERE id = ?');
                $updateStmt->execute([$fullname, $birthday, $position, $phone, $imagePath, $memberId]);
                $success = $lang['banch']['success_update'];
            }
        }
    }

    if (isset($_POST['delete_banch'])) {
        $memberId = (int)($_POST['banch_id'] ?? 0);
        if ($memberId > 0) {
            $recordStmt = $db->prepare('SELECT * FROM banch WHERE id = ?');
            $recordStmt->execute([$memberId]);
            $record = $recordStmt->fetch();
            if ($record) {
                $moveToTrash($record);
                $deleteStmt = $db->prepare('DELETE FROM banch WHERE id = ?');
                $deleteStmt->execute([$memberId]);
                $success = $lang['banch']['success_delete'];
            }
        }
    }

    if (isset($_POST['export_selected'])) {
        if (!empty($_POST['selected_ids']) && is_array($_POST['selected_ids'])) {
            $selectedIds = array_map('intval', $_POST['selected_ids']);
            $placeholders = implode(',', array_fill(0, count($selectedIds), '?'));
            
            $stmt = $db->prepare("SELECT id, hoten, ngay_sinh, chuc_vu, sdt FROM banch WHERE id IN ($placeholders) ORDER BY id DESC");
            $stmt->execute($selectedIds);
            $records = $stmt->fetchAll();
            
            if (!empty($records)) {
                ob_clean();
                header('Content-Type: text/csv; charset=utf-8');
                header('Content-Disposition: attachment; filename=banch_export_selected_' . date('Y-m-d') . '.csv');
                
                $output = fopen('php://output', 'w');
                fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
                
                fputcsv($output, ['ID', 'Họ Tên', 'Ngày Sinh', 'Chức Vụ', 'Số Điện Thoại']);
                
                foreach ($records as $record) {
                    fputcsv($output, [
                        $record['id'],
                        $record['hoten'],
                        $record['ngay_sinh'],
                        $record['chuc_vu'],
                        $record['sdt'] ?? ''
                    ]);
                }
                
                fclose($output);
                exit();
            }
        }
        $errors[] = 'Vui lòng chọn ít nhất một thành viên ban chấp hành để xuất Excel';
    }
    
    if (isset($_POST['delete_selected']) && !empty($_POST['selected_ids']) && is_array($_POST['selected_ids'])) {
        $deleted = 0;
        foreach ($_POST['selected_ids'] as $id) {
            $memberId = (int)$id;
            if ($memberId > 0) {
                $recordStmt = $db->prepare('SELECT * FROM banch WHERE id = ?');
                $recordStmt->execute([$memberId]);
                $record = $recordStmt->fetch();
                if ($record) {
                    $moveToTrash($record);
                    $deleteStmt = $db->prepare('DELETE FROM banch WHERE id = ?');
                    $deleteStmt->execute([$memberId]);
                    $deleted++;
                }
            }
        }
        if ($deleted > 0) {
            $success = str_replace('{count}', $deleted, $lang['banch']['success_delete_selected']);
        }
    }

    if (isset($_POST['import_excel']) && isset($_FILES['excel_file'])) {
        $file = $_FILES['excel_file'];
        $rows = Helper::readSpreadsheet($file, $importWarnings, $importErrorMessage);
        if (empty($rows)) {
            $errors[] = $importErrorMessage ?? 'Không thể import file.';
        } else {
            $header = array_shift($rows);
            $header = Helper::normalizeSpreadsheetHeader($header);
            $headerIndex = Helper::buildSpreadsheetHeaderIndex($header);

            $colName = Helper::resolveSpreadsheetColumn($headerIndex, ['hoten', 'ho_ten', 'ten', 'fullname'], $header);
            $colRole = Helper::resolveSpreadsheetColumn($headerIndex, ['chuc_vu', 'chucvu', 'role', 'position'], $header);
            $colNgaySinh = Helper::resolveSpreadsheetColumn($headerIndex, ['ngay_sinh', 'ngaysinh', 'birthday'], $header);
            $colSdt = Helper::resolveSpreadsheetColumn($headerIndex, ['sdt', 'phone', 'dienthoai'], $header);
            $colImage = Helper::resolveSpreadsheetColumn($headerIndex, ['image', 'image_av', 'avatar'], $header);
            $colFacebook = Helper::resolveSpreadsheetColumn($headerIndex, ['facebook', 'fb'], $header);
            $colEmail = Helper::resolveSpreadsheetColumn($headerIndex, ['email', 'mail'], $header);

            if ($colName === null || $colRole === null) {
                $errors[] = 'Thiếu cột họ tên hoặc chức vụ.';
            } else {
                $count = 0;
                $availableColumns = [];
                try {
                    $columnsStmt = $db->query('SHOW COLUMNS FROM banch');
                    if ($columnsStmt) {
                        $availableColumns = $columnsStmt->fetchAll(PDO::FETCH_COLUMN);
                    }
                } catch (\Throwable $e) {
                    $availableColumns = [];
                }

                $hasImage = in_array('image_av', $availableColumns, true);
                $hasFacebook = in_array('facebook', $availableColumns, true);
                $hasEmail = in_array('email', $availableColumns, true);

                $fields = ['hoten', 'chuc_vu', 'ngay_sinh', 'sdt'];
                if ($hasImage) {
                    $fields[] = 'image_av';
                }
                if ($hasFacebook) {
                    $fields[] = 'facebook';
                }
                if ($hasEmail) {
                    $fields[] = 'email';
                }

                $placeholders = implode(', ', array_fill(0, count($fields), '?'));
                $columnsList = implode(', ', $fields);
                $stmt = $db->prepare("INSERT INTO banch ({$columnsList}) VALUES ({$placeholders})");
                $existsStmt = $db->prepare('SELECT id FROM banch WHERE LOWER(hoten) = LOWER(?) AND LOWER(chuc_vu) = LOWER(?) LIMIT 1');
                $duplicateCount = 0;
                $duplicateSamples = [];

                foreach ($rows as $row) {
                    $hoten = Helper::sanitize($row[$colName] ?? '');
                    $chucVu = Helper::sanitize($row[$colRole] ?? '');
                    if ($hoten === '' || $chucVu === '') {
                        continue;
                    }

                    $ngaySinh = null;
                    if ($colNgaySinh !== null) {
                        $value = trim(Helper::ensureUtf8($row[$colNgaySinh] ?? ''));
                        if ($value !== '') {
                            $timestamp = strtotime($value);
                            if ($timestamp !== false) {
                                $ngaySinh = date('Y-m-d', $timestamp);
                            }
                        }
                    }
                    if ($ngaySinh === null || $ngaySinh === '') {
                        continue;
                    }

                    $sdt = $colSdt !== null ? Helper::sanitize(Helper::ensureUtf8($row[$colSdt] ?? '')) : '';
                    $image = $colImage !== null ? Helper::sanitize(Helper::ensureUtf8($row[$colImage] ?? '')) : '';
                    $facebook = $colFacebook !== null ? Helper::sanitize(Helper::ensureUtf8($row[$colFacebook] ?? '')) : '';
                    $email = $colEmail !== null ? Helper::sanitize(Helper::ensureUtf8($row[$colEmail] ?? '')) : '';

                    $existsStmt->execute([$hoten, $chucVu]);
                    if ($existsStmt->fetchColumn()) {
                        $duplicateCount++;
                        if (count($duplicateSamples) < 5) {
                            $duplicateSamples[] = $hoten . ' - ' . $chucVu;
                        }
                        continue;
                    }

                    $values = [$hoten, $chucVu, $ngaySinh, $sdt];
                    if ($hasImage) {
                        $values[] = $image;
                    }
                    if ($hasFacebook) {
                        $values[] = $facebook;
                    }
                    if ($hasEmail) {
                        $values[] = $email;
                    }

                    $stmt->execute($values);
                    $count++;
                }

                if ($count > 0) {
                    $success = "Đã import {$count} thành viên.";
                } else {
                    $errors[] = 'Không có thành viên nào được import.';
                }

                if ($duplicateCount > 0) {
                    $message = 'Bỏ qua ' . $duplicateCount . ' dòng vì thành viên đã tồn tại.';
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
    $conditions[] = '(hoten LIKE ? OR chuc_vu LIKE ? OR sdt LIKE ?)';
    $keywordParam = '%' . $keyword . '%';
    $params[] = $keywordParam;
    $params[] = $keywordParam;
    $params[] = $keywordParam;
}

if ($positionFilter !== 'all') {
    $conditions[] = 'chuc_vu = ?';
    $params[] = $positionFilter;
}

if ($letter !== '' && in_array($letter, $letters, true)) {
    $conditions[] = 'hoten LIKE ?';
    $params[] = $letter . '%';
}

$perPage = 20;
$currentPage = max(1, (int)($_GET['page'] ?? 1));
$offset = ($currentPage - 1) * $perPage;

try {
    $countQuery = 'SELECT COUNT(*) FROM banch';
    if (!empty($conditions)) {
        $countQuery .= ' WHERE ' . implode(' AND ', $conditions);
    }
    $countStmt = $db->prepare($countQuery);
    $countStmt->execute($params);
    $totalMembers = (int)$countStmt->fetchColumn();
    
    $query = 'SELECT * FROM banch';
    if (!empty($conditions)) {
        $query .= ' WHERE ' . implode(' AND ', $conditions);
    }
    $query .= ' ORDER BY id DESC';
    $query .= ' LIMIT ? OFFSET ?';
    
    $params[] = $perPage;
    $params[] = $offset;
    
    $stmt = $db->prepare($query);
    $stmt->execute($params);
    $members = $stmt->fetchAll();
    
    $totalPages = max(1, ceil($totalMembers / $perPage));
} catch (\Exception $e) {
    error_log('Error fetching banch: ' . $e->getMessage());
    $members = [];
    $totalMembers = 0;
    $totalPages = 1;
    $currentPage = 1;
    if (!isset($errors) || !is_array($errors)) {
        $errors = [];
    }
    $errors[] = 'Lỗi khi tải danh sách ban chấp hành: ' . $e->getMessage();
}
$positions = $db->query('SELECT DISTINCT chuc_vu FROM banch ORDER BY chuc_vu')->fetchAll(PDO::FETCH_COLUMN);
$isFilterActive = ($keyword !== '' || $positionFilter !== 'all' || $letter !== '');
?>

<div class="page-header">
    <h2><?= $lang['banch']['title'] ?></h2>
    <div class="quick-actions">
        <button class="quick-actions-btn" type="button" onclick="toggleQuickActions(event, 'banchActions')">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <line x1="4" y1="6" x2="20" y2="6"></line>
                <line x1="4" y1="12" x2="20" y2="12"></line>
                <line x1="4" y1="18" x2="14" y2="18"></line>
            </svg>
            <?= $lang['banch']['quick_actions'] ?>
        </button>
        <div class="quick-actions-menu" id="banchActions">
            <button type="button" onclick="openAddBanchModal()">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <line x1="12" y1="5" x2="12" y2="19"></line>
                    <line x1="5" y1="12" x2="19" y2="12"></line>
                </svg>
                <?= $lang['banch']['quick_add_single'] ?>
            </button>
            <button type="button" onclick="showModal('importBanchModal')">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                    <polyline points="17 8 12 3 7 8"></polyline>
                    <line x1="12" y1="3" x2="12" y2="15"></line>
                </svg>
                <?= $lang['banch']['quick_import'] ?>
            </button>
            <a href="dashboard.php?p=<?= SecureAccess::encryptPage('banch') ?>&export_excel=1">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                    <polyline points="7 10 12 15 17 10"></polyline>
                    <line x1="12" y1="15" x2="12" y2="3"></line>
                </svg>
                Xuất Excel tất cả
            </a>
            <button type="button" class="disabled" id="exportSelectedBanch" onclick="exportSelectedBanch()">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                    <polyline points="7 10 12 15 17 10"></polyline>
                    <line x1="12" y1="15" x2="12" y2="3"></line>
                </svg>
                <span class="quick-action-label">Xuất Excel đã chọn</span>
            </button>
            <button type="button" class="danger disabled" id="deleteSelectedBanch" data-default="<?= $lang['banch']['quick_delete'] ?>" onclick="deleteSelectedBanch()">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <polyline points="3 6 5 6 21 6"></polyline>
                    <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
                </svg>
                <?= $lang['banch']['quick_delete'] ?>
            </button>
        </div>
    </div>
</div>

<div class="filter-bar">
    <button type="button" class="filter-toggle <?= $isFilterActive ? 'active' : '' ?>" onclick="toggleFilter(event, 'banchFilter')">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M3 4h18"></path>
            <path d="M8 8h8"></path>
            <path d="M10 12h4"></path>
            <path d="M12 16h0"></path>
        </svg>
        <?= $lang['banch']['filter_toggle'] ?>
    </button>
    <div class="filter-panel" id="banchFilter" onclick="event.stopPropagation();">
        <form method="GET">
            <div class="form-group">
                <label><?= $lang['banch']['filter_toggle'] ?></label>
                <input type="text" name="search" value="<?= htmlspecialchars($keyword) ?>" placeholder="<?= $lang['banch']['search_placeholder'] ?>">
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label><?= $lang['banch']['position_filter'] ?></label>
                    <select name="position">
                        <option value="all" <?= $positionFilter === 'all' ? 'selected' : '' ?>><?= $lang['banch']['alphabet_all'] ?></option>
                        <?php foreach ($positions as $position): ?>
                            <option value="<?= htmlspecialchars($position) ?>" <?= $positionFilter === $position ? 'selected' : '' ?>><?= htmlspecialchars($position) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="alphabet-filter">
                <button type="submit" name="letter" value="" class="<?= $letter === '' ? 'active' : '' ?>"><?= $lang['banch']['alphabet_all'] ?></button>
                <?php foreach ($letters as $char): ?>
                    <button type="submit" name="letter" value="<?= $char ?>" class="<?= $letter === $char ? 'active' : '' ?>"><?= $char ?></button>
                <?php endforeach; ?>
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary"><?= $lang['banch']['filter_apply'] ?></button>
                <a href="dashboard.php?p=<?= SecureAccess::encryptPage('banch') ?>" class="btn btn-secondary"><?= $lang['banch']['filter_reset'] ?></a>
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
        <strong><?= $lang['banch']['errors_title'] ?></strong>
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
            <input type="checkbox" id="selectAllBanch" onchange="toggleSelectAllBanch(this)">
            <span><?= str_replace('{count}', $totalMembers ?? 0, $lang['banch']['select_all']) ?></span>
        </label>
    </div>
    <div class="card-body">
        <form method="POST" id="banchBulkForm">
            <input type="hidden" name="delete_selected" value="1">
            <div class="table-responsive">
                <table class="data-table data-table-compact">
                    <thead>
                        <tr>
                            <th width="50"><input type="checkbox" disabled></th>
                            <th><?= $lang['banch']['avatar'] ?></th>
                            <th><?= $lang['banch']['fullname'] ?></th>
                            <th><?= $lang['banch']['birthday'] ?></th>
                            <th><?= $lang['banch']['position'] ?></th>
                            <th><?= $lang['banch']['phone'] ?></th>
                            <th><?= $lang['banch']['actions'] ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($members)): ?>
                            <tr>
                                <td colspan="7" class="empty-state"><?= $lang['banch']['empty_state'] ?></td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($members as $member): ?>
                                <tr>
                                    <td>
                                        <input type="checkbox" name="selected_ids[]" value="<?= $member['id'] ?>" class="banch-checkbox" onchange="updateDeleteButtonBanch(); syncCheckboxesBanch(this)" data-banch-id="<?= $member['id'] ?>">
                                    </td>
                                    <td>
                                        <?php
                                            $avatarUrl = $buildBanchImageUrl($member['image_av'] ?? '');
                                        ?>
                                        <?php if ($avatarUrl): ?>
                                            <img src="<?= htmlspecialchars($avatarUrl, ENT_QUOTES, 'UTF-8') ?>" alt="Avatar" class="table-avatar">
                                        <?php endif; ?>
                                    </td>
                                    <td><?= htmlspecialchars($member['hoten']) ?></td>
                                    <td><?= Helper::formatDate($member['ngay_sinh']) ?></td>
                                    <td><?= htmlspecialchars($member['chuc_vu']) ?></td>
                                    <td><?= htmlspecialchars($member['sdt']) ?></td>
                                    <td data-label="<?= $lang['banch']['actions'] ?>">
                                        <button
                                            type="button"
                                            class="btn-icon btn-edit"
                                            title="<?= $lang['banch']['edit'] ?>"
                                            onclick="openEditBanchModal(this)"
                                            data-id="<?= $member['id'] ?>"
                                            data-name="<?= htmlspecialchars($member['hoten']) ?>"
                                            data-birthday="<?= htmlspecialchars($member['ngay_sinh']) ?>"
                                            data-position="<?= htmlspecialchars($member['chuc_vu']) ?>"
                                            data-phone="<?= htmlspecialchars($member['sdt']) ?>"
                                            data-image="<?= htmlspecialchars($normalizeBanchImageValue($member['image_av'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                        >
                                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <path d="M12 20h9"></path>
                                                <path d="M16.5 3.5a2.121 2.121 0 1 1 3 3L7 19l-4 1 1-4 12.5-12.5z"></path>
                                            </svg>
                                        </button>
                                        <button type="button" class="btn-icon btn-delete" onclick="deleteSingleBanch(<?= $member['id'] ?>)" title="<?= $lang['banch']['delete'] ?>">
                                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <polyline points="3 6 5 6 21 6"></polyline>
                                                <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
                                            </svg>
                                        </button>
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
                    $baseUrl = 'dashboard.php?p=' . SecureAccess::encryptPage('banch');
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
                (Tổng: <strong><?= number_format($totalMembers) ?></strong> thành viên)
            </div>
        </div>
        <?php endif; ?>
        <form method="POST" id="exportForm" style="display: none;">
            <input type="hidden" name="export_selected" value="1">
        </form>
    </div>
</div>

<form method="POST" id="deleteBanchForm" style="display: none;">
    <input type="hidden" name="banch_id" id="deleteBanchId">
    <input type="hidden" name="delete_banch" value="1">
</form>

<div id="addBanchModal" class="modal">
    <div class="modal-content modal-large" id="addBanchModalContent">
        <div class="modal-header">
            <h3 id="banchModalTitle"><?= $lang['banch']['add_title'] ?></h3>
            <button class="modal-close" onclick="closeBanchModal()">&times;</button>
        </div>
        <form method="POST" enctype="multipart/form-data" class="modal-body">
            <input type="hidden" name="banch_id" id="banchIdInput" value="">
            <input type="hidden" name="current_image" id="banchCurrentImageInput" value="">
            <div class="form-group">
                <label><?= $lang['banch']['fullname'] ?></label>
                <input type="text" name="hoten" id="banchNameInput" required>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label><?= $lang['banch']['birthday'] ?></label>
                    <input type="date" name="ngay_sinh" id="banchBirthdayInput" required>
                </div>
                <div class="form-group">
                    <label><?= $lang['banch']['position'] ?></label>
                    <input type="text" name="chuc_vu" id="banchPositionInput" required>
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label><?= $lang['banch']['phone'] ?></label>
                    <input type="text" name="sdt" id="banchPhoneInput">
                </div>
                <div class="form-group">
                    <label><?= $lang['banch']['avatar'] ?></label>
                    <input type="file" name="image_av" id="banchImageInput" accept="image/*">
                    <small class="input-hint" id="banchImageHint" style="display:none;"><?= $lang['banch']['keep_image_hint'] ?></small>
                    <div class="current-file-preview" id="banchCurrentImageWrapper" style="display:none;">
                        <span id="banchCurrentImageName"></span>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeBanchModal()"><?= $lang['banch']['cancel'] ?></button>
                <button type="submit" name="add_banch" id="banchSubmitBtn" class="btn btn-primary"><?= $lang['banch']['submit'] ?></button>
            </div>
        </form>
    </div>
</div>

<div id="importBanchModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3><?= $lang['banch']['import_title'] ?></h3>
            <button class="modal-close" onclick="closeModal('importBanchModal')">&times;</button>
        </div>
        <form method="POST" enctype="multipart/form-data" class="modal-body">
            <div class="alert alert-info">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <circle cx="12" cy="12" r="10"></circle>
                    <line x1="12" y1="16" x2="12" y2="12"></line>
                    <line x1="12" y1="8" x2="12.01" y2="8"></line>
                </svg>
                <div>
                    <strong><?= $lang['banch']['import_instruction'] ?></strong>
                    <p><?= $lang['banch']['import_note'] ?></p>
                    <a href="dashboard.php?p=<?= SecureAccess::encryptPage('banch') ?>&download_template=1" class="download-link">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                            <polyline points="7 10 12 15 17 10"></polyline>
                            <line x1="12" y1="15" x2="12" y2="3"></line>
                        </svg>
                        <?= $lang['banch']['quick_template'] ?>
                    </a>
                </div>
            </div>
            <div class="form-group">
                <label><?= $lang['banch']['import_file_label'] ?></label>
                <input type="file" name="excel_file" accept=".csv" required class="form-control">
                <small><?= $lang['banch']['import_file_hint'] ?></small>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('importBanchModal')"><?= $lang['banch']['cancel'] ?></button>
                <button type="submit" name="import_excel" class="btn btn-primary"><?= $lang['banch']['import_submit'] ?></button>
            </div>
        </form>
    </div>
</div>

<script>
const banchLang = {
    addTitle: "<?= addslashes($lang['banch']['add_title']) ?>",
    editTitle: "<?= addslashes($lang['banch']['edit_title']) ?>",
    submitAdd: "<?= addslashes($lang['banch']['submit']) ?>",
    submitUpdate: "<?= addslashes($lang['banch']['submit_update']) ?>"
};
const confirmDeleteSelectedText = "<?= addslashes($lang['banch']['confirm_delete_selected']) ?>";
const confirmDeleteText = "<?= addslashes($lang['banch']['confirm_delete']) ?>";
</script>

