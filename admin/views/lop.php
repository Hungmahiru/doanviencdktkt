<?php
$db = Database::getInstance()->getConnection();
$trashStmt = $db->prepare("INSERT INTO thungrac (table_name, deleted_data) VALUES (?, ?)");
$moveToTrash = function ($table, $data) use ($trashStmt) {
    $trashStmt->execute([$table, json_encode($data, JSON_UNESCAPED_UNICODE)]);
};

$deleteLopCascade = function ($lopId) use ($db, $moveToTrash) {
    $lopStmt = $db->prepare("SELECT l.*, k.ten_khoa FROM lop l LEFT JOIN khoa k ON l.id_khoa = k.id WHERE l.id = ?");
    $lopStmt->execute([$lopId]);
    $lopData = $lopStmt->fetch();
    if (!$lopData) {
        return false;
    }

    $moveToTrash('lop', $lopData);

    $studentStmt = $db->prepare("SELECT * FROM sinhvien WHERE id_lop = ?");
    $studentStmt->execute([$lopId]);
    $students = $studentStmt->fetchAll();
    if (!empty($students)) {
        foreach ($students as $student) {
            $moveToTrash('sinhvien', $student);
        }
        $deleteStudents = $db->prepare("DELETE FROM sinhvien WHERE id_lop = ?");
        $deleteStudents->execute([$lopId]);
    }

    $deleteLop = $db->prepare("DELETE FROM lop WHERE id = ?");
    $deleteLop->execute([$lopId]);
    return true;
};

$errors = [];
$importWarnings = [];
$importErrorMessage = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_lop'])) {
        $tenLop = Helper::sanitize($_POST['ten_lop'] ?? '');
        $idKhoa = (int)($_POST['id_khoa'] ?? 0);
        $namBatdau = isset($_POST['nam_batdau']) && $_POST['nam_batdau'] !== '' ? (int)$_POST['nam_batdau'] : null;
        $namKetthuc = isset($_POST['nam_ketthuc']) && $_POST['nam_ketthuc'] !== '' ? (int)$_POST['nam_ketthuc'] : null;

        if ($tenLop === '' || $idKhoa <= 0) {
            $errors[] = $lang['lop']['error_required'];
        } else {
            if ($namBatdau !== null && ($namBatdau < 1900 || $namBatdau > 2100)) {
                $namBatdau = null;
            }
            if ($namKetthuc !== null && ($namKetthuc < 1900 || $namKetthuc > 2100)) {
                $namKetthuc = null;
            }
            if ($namBatdau !== null && $namKetthuc !== null && $namKetthuc < $namBatdau) {
                [$namBatdau, $namKetthuc] = [$namKetthuc, $namBatdau];
            }

            $stmt = $db->prepare("INSERT INTO lop (ten_lop, id_khoa, nam_batdau, nam_ketthuc) VALUES (?, ?, ?, ?)");
            $stmt->execute([
                $tenLop,
                $idKhoa,
                $namBatdau,
                $namKetthuc
            ]);
            $success = $lang['lop']['success_add'];
        }
    }
    
    if (isset($_POST['update_lop'])) {
        $lopId = (int)($_POST['lop_id'] ?? 0);
        $tenLop = Helper::sanitize($_POST['ten_lop'] ?? '');
        $idKhoa = (int)($_POST['id_khoa'] ?? 0);
        $namBatdau = isset($_POST['nam_batdau']) && $_POST['nam_batdau'] !== '' ? (int)$_POST['nam_batdau'] : null;
        $namKetthuc = isset($_POST['nam_ketthuc']) && $_POST['nam_ketthuc'] !== '' ? (int)$_POST['nam_ketthuc'] : null;

        if ($lopId <= 0 || $tenLop === '' || $idKhoa <= 0) {
            $errors[] = $lang['lop']['error_required'] ?? 'Vui lòng nhập đầy đủ thông tin.';
        } else {
            if ($namBatdau !== null && ($namBatdau < 1900 || $namBatdau > 2100)) {
                $namBatdau = null;
            }
            if ($namKetthuc !== null && ($namKetthuc < 1900 || $namKetthuc > 2100)) {
                $namKetthuc = null;
            }
            if ($namBatdau !== null && $namKetthuc !== null && $namKetthuc < $namBatdau) {
                [$namBatdau, $namKetthuc] = [$namKetthuc, $namBatdau];
            }

            $stmt = $db->prepare("UPDATE lop SET ten_lop = ?, id_khoa = ?, nam_batdau = ?, nam_ketthuc = ? WHERE id = ?");
            $stmt->execute([$tenLop, $idKhoa, $namBatdau, $namKetthuc, $lopId]);
            $success = $lang['lop']['success_update'];
        }
    }
    
    if (isset($_POST['delete_selected'])) {
        if (!empty($_POST['selected_ids'])) {
            $deletedCount = 0;
            foreach ($_POST['selected_ids'] as $selectedId) {
                $lopId = (int)$selectedId;
                if ($lopId > 0 && $deleteLopCascade($lopId)) {
                    $deletedCount++;
                }
            }
            if ($deletedCount > 0) {
                $success = "Đã xóa {$deletedCount} lớp";
            }
        }
    }
    
    if (isset($_POST['delete_lop'])) {
        $lopId = (int)($_POST['lop_id'] ?? 0);
        if ($lopId > 0 && $deleteLopCascade($lopId)) {
            $success = $lang['lop']['success_delete'];
        }
    }
    
    if (isset($_POST['export_selected'])) {
        if (!empty($_POST['selected_ids']) && is_array($_POST['selected_ids'])) {
            $selectedIds = array_map('intval', $_POST['selected_ids']);
            $placeholders = implode(',', array_fill(0, count($selectedIds), '?'));
            
            $stmt = $db->prepare("SELECT l.id, l.ten_lop, k.ten_khoa, l.nam_batdau, l.nam_ketthuc FROM lop l LEFT JOIN khoa k ON l.id_khoa = k.id WHERE l.id IN ($placeholders) ORDER BY k.ten_khoa, l.ten_lop");
            $stmt->execute($selectedIds);
            $lops = $stmt->fetchAll();
            
            if (!empty($lops)) {
                ob_clean();
                header('Content-Type: text/csv; charset=utf-8');
                header('Content-Disposition: attachment; filename=lop_export_selected_' . date('Y-m-d') . '.csv');
                
                $output = fopen('php://output', 'w');
                fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
                
                fputcsv($output, ['ID', 'Tên Lớp', 'Tên Khoa', 'Năm Bắt Đầu', 'Năm Kết Thúc']);
                
                foreach ($lops as $lop) {
                    fputcsv($output, [
                        $lop['id'],
                        $lop['ten_lop'],
                        $lop['ten_khoa'] ?? '',
                        $lop['nam_batdau'] ?? '',
                        $lop['nam_ketthuc'] ?? ''
                    ]);
                }
                
                fclose($output);
                exit();
            }
        }
        $errors[] = 'Vui lòng chọn ít nhất một lớp để xuất Excel';
    }
    
    if (isset($_POST['import_excel']) && isset($_FILES['excel_file'])) {
        $file = $_FILES['excel_file'];
        $rows = Helper::readSpreadsheet($file, $importWarnings, $importErrorMessage);
        if (empty($rows)) {
            $errors[] = $importErrorMessage ?? $lang['lop']['import_invalid_type'];
        } else {
            $header = array_shift($rows);
            $header = Helper::normalizeSpreadsheetHeader($header);
            $headerIndex = Helper::buildSpreadsheetHeaderIndex($header);

            $colTenLop = Helper::resolveSpreadsheetColumn($headerIndex, ['tenlop', 'ten_lop', 'lop', 'class', 'ten'], $header);
            $colTenKhoa = Helper::resolveSpreadsheetColumn($headerIndex, ['tenkhoa', 'ten_khoa', 'khoa', 'faculty', 'department'], $header);
            $colNamBatdau = Helper::resolveSpreadsheetColumn($headerIndex, ['nambatdau', 'nam_bat_dau', 'startyear', 'namnhaphoc'], $header);
            $colNamKetthuc = Helper::resolveSpreadsheetColumn($headerIndex, ['namketthuc', 'nam_ket_thuc', 'endyear', 'namratruong'], $header);

            if ($colTenLop === null || $colTenKhoa === null) {
                $errors[] = 'Thiếu cột "ten_lop" hoặc "ten_khoa" trong file import.';
            } else {
                $count = 0;
                $missingKhoa = [];
                $khoaStmt = $db->prepare('SELECT id FROM khoa WHERE LOWER(ten_khoa) = LOWER(?) LIMIT 1');
                $insertStmt = $db->prepare('INSERT INTO lop (ten_lop, id_khoa, nam_batdau, nam_ketthuc) VALUES (?, ?, ?, ?)');
                $existsStmt = $db->prepare('SELECT id FROM lop WHERE LOWER(ten_lop) = LOWER(?) AND id_khoa = ? LIMIT 1');
                $duplicateCount = 0;
                $duplicateSamples = [];

                foreach ($rows as $row) {
                    $tenLop = isset($row[$colTenLop]) ? Helper::sanitize(Helper::ensureUtf8($row[$colTenLop])) : '';
                    $tenKhoa = isset($row[$colTenKhoa]) ? Helper::sanitize(Helper::ensureUtf8($row[$colTenKhoa])) : '';
                    if ($tenLop === '' || $tenKhoa === '') {
                        continue;
                    }

                    $namBatdau = null;
                    if ($colNamBatdau !== null) {
                        $value = trim($row[$colNamBatdau] ?? '');
                        if ($value !== '' && is_numeric($value)) {
                            $year = (int)$value;
                            if ($year >= 1900 && $year <= 2100) {
                                $namBatdau = $year;
                            }
                        }
                    }

                    $namKetthuc = null;
                    if ($colNamKetthuc !== null) {
                        $value = trim($row[$colNamKetthuc] ?? '');
                        if ($value !== '' && is_numeric($value)) {
                            $year = (int)$value;
                            if ($year >= 1900 && $year <= 2100) {
                                $namKetthuc = $year;
                            }
                        }
                    }

                    if ($namBatdau !== null && $namKetthuc !== null && $namKetthuc < $namBatdau) {
                        [$namBatdau, $namKetthuc] = [$namKetthuc, $namBatdau];
                    }

                    $khoaStmt->execute([$tenKhoa]);
                    $khoa = $khoaStmt->fetch();
                    if (!$khoa) {
                        if (count($missingKhoa) < 5) {
                            $missingKhoa[] = $tenKhoa;
                        }
                        continue;
                    }

                    $existsStmt->execute([$tenLop, $khoa['id']]);
                    if ($existsStmt->fetchColumn()) {
                        $duplicateCount++;
                        if (count($duplicateSamples) < 5) {
                            $duplicateSamples[] = $tenLop . ' (' . $tenKhoa . ')';
                        }
                        continue;
                    }

                    $insertStmt->execute([$tenLop, $khoa['id'], $namBatdau, $namKetthuc]);
                    $count++;
                }

                if ($count > 0) {
                    $success = "Đã import {$count} lớp từ file.";
                } else {
                    $errors[] = 'Không có lớp nào được import.';
                }

                if (!empty($missingKhoa)) {
                    $importWarnings[] = 'Bỏ qua một số dòng vì không tìm thấy khoa tương ứng: ' . implode(', ', array_unique($missingKhoa));
                }
                if ($duplicateCount > 0) {
                    $message = "Bỏ qua {$duplicateCount} dòng vì lớp đã tồn tại.";
                    if (!empty($duplicateSamples)) {
                        $message .= ' Ví dụ: ' . implode(', ', $duplicateSamples);
                    }
                    $importWarnings[] = $message;
                }
            }
        }
    }
}

$search = trim($_GET['search'] ?? '');
$letterInput = strtoupper(trim($_GET['letter'] ?? ''));
$letter = $letterInput !== '' ? substr($letterInput, 0, 1) : '';
$khoaFilter = $_GET['khoa_filter'] ?? '';

$khoaList = $db->query("SELECT * FROM khoa ORDER BY ten_khoa")->fetchAll();

$params = [];
$conditions = [];

if ($search !== '') {
    $conditions[] = 'l.ten_lop LIKE ?';
    $params[] = '%' . $search . '%';
}

if ($letter !== '') {
    $conditions[] = 'l.ten_lop LIKE ?';
    $params[] = $letter . '%';
}

if ($khoaFilter !== '' && $khoaFilter !== 'all') {
    $conditions[] = 'l.id_khoa = ?';
    $params[] = (int)$khoaFilter;
}

// Phân trang
$perPage = 20;
$currentPage = max(1, (int)($_GET['page'] ?? 1));
$offset = ($currentPage - 1) * $perPage;

try {
    // Đếm tổng số bản ghi
    $countSql = "SELECT COUNT(*) FROM lop l LEFT JOIN khoa k ON l.id_khoa = k.id";
    if (!empty($conditions)) {
        $countSql .= ' WHERE ' . implode(' AND ', $conditions);
    }
    $countStmt = $db->prepare($countSql);
    $countStmt->execute($params);
    $totalLops = (int)$countStmt->fetchColumn();
    
    // Lấy dữ liệu có phân trang
    $sql = "SELECT l.*, k.ten_khoa FROM lop l LEFT JOIN khoa k ON l.id_khoa = k.id";
    if (!empty($conditions)) {
        $sql .= ' WHERE ' . implode(' AND ', $conditions);
    }
    $sql .= ' ORDER BY k.id ASC, l.id ASC';
    $sql .= ' LIMIT ? OFFSET ?';
    
    $params[] = $perPage;
    $params[] = $offset;
    
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $lops = $stmt->fetchAll();
    
    // Tính số trang
    $totalPages = max(1, ceil($totalLops / $perPage));
} catch (\Exception $e) {
    error_log('Error fetching lops: ' . $e->getMessage());
    $lops = [];
    $totalLops = 0;
    $totalPages = 1;
    $currentPage = 1;
    if (!isset($errors) || !is_array($errors)) {
        $errors = [];
    }
    $errors[] = 'Lỗi khi tải danh sách lớp: ' . $e->getMessage();
}
$khoas = $khoaList;
?>

<div class="page-header">
    <h2><?= $lang['lop']['title'] ?></h2>
    <div class="quick-actions">
        <button class="quick-actions-btn" type="button" onclick="toggleQuickActions(event, 'lopActions')">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <line x1="4" y1="6" x2="20" y2="6"></line>
                <line x1="4" y1="12" x2="20" y2="12"></line>
                <line x1="4" y1="18" x2="14" y2="18"></line>
            </svg>
            Thao tác nhanh
        </button>
        <div class="quick-actions-menu" id="lopActions">
            <button type="button" onclick="showModal('addLopModal')">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <line x1="12" y1="5" x2="12" y2="19"></line>
                    <line x1="5" y1="12" x2="19" y2="12"></line>
                </svg>
                Thêm lớp mới
            </button>
            <button type="button" onclick="showModal('importModal')">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                    <polyline points="17 8 12 3 7 8"></polyline>
                    <line x1="12" y1="3" x2="12" y2="15"></line>
                </svg>
                Import Excel
            </button>
            <a href="dashboard.php?p=<?= SecureAccess::encryptPage('lop') ?>&export_excel=1">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                    <polyline points="7 10 12 15 17 10"></polyline>
                    <line x1="12" y1="15" x2="12" y2="3"></line>
                </svg>
                Xuất Excel tất cả
            </a>
            <button type="button" class="disabled" id="exportSelectedLop" onclick="exportSelectedLop()">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                    <polyline points="7 10 12 15 17 10"></polyline>
                    <line x1="12" y1="15" x2="12" y2="3"></line>
                </svg>
                <span class="quick-action-label">Xuất Excel đã chọn</span>
            </button>
                <button type="button" class="danger disabled" id="deleteSelectedLop" onclick="deleteSelectedLop()">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <polyline points="3 6 5 6 21 6"></polyline>
                    <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
                </svg>
                <span class="quick-action-label">Xóa đã chọn</span>
            </button>
        </div>
    </div>
</div>

<?php $letters = range('A', 'Z'); $isFilterActive = ($search !== '' || $letter !== '' || ($khoaFilter !== '' && $khoaFilter !== 'all')); ?>
<div class="filter-bar">
    <button type="button" class="filter-toggle <?= $isFilterActive ? 'active' : '' ?>" onclick="toggleFilter(event, 'lopFilter')">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M3 4h18"></path>
            <path d="M8 8h8"></path>
            <path d="M10 12h4"></path>
            <path d="M12 16h0"></path>
        </svg>
        Bộ lọc
    </button>
    <div class="filter-panel" id="lopFilter" onclick="event.stopPropagation();">
        <form method="GET">
            <div class="form-row">
                <div class="form-group">
                    <label>Tìm kiếm theo tên lớp</label>
                    <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Nhập tên lớp...">
                </div>
                <div class="form-group">
                    <label>Lọc theo khoa</label>
                    <select name="khoa_filter">
                        <option value="all">Tất cả khoa</option>
                        <?php foreach ($khoaList as $khoa): ?>
                            <option value="<?= $khoa['id'] ?>" <?= ($khoaFilter == $khoa['id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($khoa['ten_khoa']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="alphabet-filter">
                <button type="submit" name="letter" value=""
                    class="<?= ($letter === '') ? 'active' : '' ?>">Tất cả</button>
                <?php foreach ($letters as $char): ?>
                    <button type="submit" name="letter" value="<?= $char ?>"
                        class="<?= $letter === $char ? 'active' : '' ?>"><?= $char ?></button>
                <?php endforeach; ?>
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary">Áp dụng</button>
                <a href="dashboard.php?p=<?= SecureAccess::encryptPage('lop') ?>" class="btn btn-secondary">Bỏ lọc</a>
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
            <input type="checkbox" id="selectAll" onchange="toggleSelectAll(this)">
            <span>Chọn tất cả (<?= $totalLops ?? count($lops) ?> lớp)</span>
        </label>
    </div>
    <div class="card-body">
        <form method="POST" id="deleteForm">
            <input type="hidden" name="delete_selected" value="1">
            <table class="data-table data-table-compact">
                <thead>
                    <tr>
                        <th width="50">
                            <input type="checkbox" disabled>
                        </th>
                        <th>ID</th>
                        <th><?= $lang['lop']['name'] ?></th>
                        <th><?= $lang['lop']['khoa'] ?></th>
                        <th><?= $lang['lop']['year_from'] ?></th>
                        <th><?= $lang['lop']['year_to'] ?></th>
                        <th width="100"><?= $lang['lop']['actions'] ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($lops)): ?>
                        <tr>
                            <td colspan="7" class="empty-state"><?= $lang['lop']['empty_state'] ?? 'Chưa có dữ liệu' ?></td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($lops as $lop): ?>
                            <tr>
                                <td>
                                    <input type="checkbox" name="selected_ids[]" value="<?= $lop['id'] ?>" class="row-checkbox" onchange="updateDeleteButtonLop(); syncCheckboxesLop(this)" data-lop-id="<?= $lop['id'] ?>">
                                </td>
                                <td><?= $lop['id'] ?></td>
                                <td><?= htmlspecialchars($lop['ten_lop']) ?></td>
                                <td><?= htmlspecialchars($lop['ten_khoa'] ?? 'N/A') ?></td>
                                <td><?= $lop['nam_batdau'] ? htmlspecialchars($lop['nam_batdau']) : '—' ?></td>
                                <td><?= $lop['nam_ketthuc'] ? htmlspecialchars($lop['nam_ketthuc']) : '—' ?></td>
                                <td>
                                    <button
                                        type="button"
                                        class="btn-icon btn-edit"
                                        title="<?= $lang['common']['edit'] ?? 'Sửa' ?>"
                                        onclick="openEditLopModal(this)"
                                        data-id="<?= $lop['id'] ?>"
                                        data-name="<?= htmlspecialchars($lop['ten_lop'], ENT_QUOTES, 'UTF-8') ?>"
                                        data-khoa="<?= (int)($lop['id_khoa'] ?? 0) ?>"
                                        data-batdau="<?= htmlspecialchars($lop['nam_batdau'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                        data-ketthuc="<?= htmlspecialchars($lop['nam_ketthuc'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                    >
                                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                            <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path>
                                            <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path>
                                        </svg>
                                    </button>
                                    <button type="button" class="btn-icon btn-delete" onclick="deleteSingleLop(<?= $lop['id'] ?>)" title="Xóa">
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
                    $baseUrl = 'dashboard.php?p=' . SecureAccess::encryptPage('lop');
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
                (Tổng: <strong><?= number_format($totalLops) ?></strong> lớp)
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<div id="addLopModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3>Thêm lớp mới (Đơn)</h3>
            <button class="modal-close" onclick="closeModal('addLopModal')">&times;</button>
        </div>
        <form method="POST" class="modal-body">
            <div class="form-group">
                <label><?= $lang['lop']['name'] ?></label>
                <input type="text" name="ten_lop" required placeholder="Ví dụ: CNTT K47">
            </div>
            <div class="form-group">
                <label><?= $lang['lop']['khoa'] ?></label>
                <select name="id_khoa" required>
                    <option value=""><?= $lang['lop']['khoa_select'] ?></option>
                    <?php foreach ($khoas as $khoa): ?>
                        <option value="<?= $khoa['id'] ?>">
                            <?= htmlspecialchars($khoa['ten_khoa']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label><?= $lang['lop']['year_from'] ?></label>
                    <input type="number" name="nam_batdau" min="1900" max="2100" placeholder="<?= date('Y') ?>">
                </div>
                <div class="form-group">
                    <label><?= $lang['lop']['year_to'] ?></label>
                    <input type="number" name="nam_ketthuc" min="1900" max="2100" placeholder="<?= date('Y') + 4 ?>">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('addLopModal')"><?= $lang['lop']['cancel'] ?></button>
                <button type="submit" name="add_lop" class="btn btn-primary"><?= $lang['lop']['submit'] ?></button>
            </div>
        </form>
    </div>
</div>

<div id="editLopModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3><?= $lang['lop']['edit_title'] ?></h3>
            <button class="modal-close" onclick="closeModal('editLopModal')">&times;</button>
        </div>
        <form method="POST" class="modal-body" id="editLopForm">
            <input type="hidden" name="update_lop" value="1">
            <input type="hidden" name="lop_id" value="">
            <div class="form-group">
                <label><?= $lang['lop']['name'] ?></label>
                <input type="text" name="ten_lop" required>
            </div>
            <div class="form-group">
                <label><?= $lang['lop']['khoa'] ?></label>
                <select name="id_khoa" required>
                    <option value=""><?= $lang['lop']['khoa_select'] ?></option>
                    <?php foreach ($khoaList as $khoa): ?>
                        <option value="<?= $khoa['id'] ?>"><?= htmlspecialchars($khoa['ten_khoa']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label><?= $lang['lop']['year_from'] ?></label>
                    <input type="number" name="nam_batdau" min="1900" max="2100">
                </div>
                <div class="form-group">
                    <label><?= $lang['lop']['year_to'] ?></label>
                    <input type="number" name="nam_ketthuc" min="1900" max="2100">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('editLopModal')"><?= $lang['lop']['cancel'] ?></button>
                <button type="submit" class="btn btn-primary"><?= $lang['lop']['update_submit'] ?></button>
            </div>
        </form>
    </div>
</div>

<div id="importModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3>Import Excel</h3>
            <button class="modal-close" onclick="closeModal('importModal')">&times;</button>
        </div>
        <form method="POST" enctype="multipart/form-data" class="modal-body">
            <div class="alert alert-info">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <circle cx="12" cy="12" r="10"></circle>
                    <line x1="12" y1="16" x2="12" y2="12"></line>
                    <line x1="12" y1="8" x2="12.01" y2="8"></line>
                </svg>
                <div>
                    <strong>Hướng dẫn:</strong>
                    <p><?= htmlspecialchars($lang['lop']['import_instruction']) ?></p>
                    <p><small><?= htmlspecialchars($lang['lop']['import_note']) ?></small></p>
                    <a href="dashboard.php?p=<?= SecureAccess::encryptPage('lop') ?>&download_template=1" class="download-link">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                            <polyline points="7 10 12 15 17 10"></polyline>
                            <line x1="12" y1="15" x2="12" y2="3"></line>
                        </svg>
                        Tải file mẫu (.csv)
                    </a>
                </div>
            </div>
            <div class="form-group">
                <label>Chọn file Excel</label>
                <input type="file" name="excel_file" accept=".csv,.xlsx,.xls" required class="form-control">
                <small>Hỗ trợ: .csv, .xlsx, .xls</small>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('importModal')">Hủy</button>
                <button type="submit" name="import_excel" class="btn btn-primary">Import</button>
            </div>
        </form>
    </div>
</div>

<form method="POST" id="deleteSingleForm" style="display: none;">
    <input type="hidden" name="lop_id" id="deleteLopId">
    <input type="hidden" name="delete_lop" value="1">
</form>

<script>
function toggleSelectAll(checkbox) {
    const checkboxes = document.querySelectorAll('.row-checkbox');
    checkboxes.forEach(cb => {
        cb.checked = checkbox.checked;
    });
    updateDeleteButtonLop();
}

function updateDeleteButtonLop() {
    const checkboxes = document.querySelectorAll('.row-checkbox:checked');
    const deleteBtn = document.getElementById('deleteSelectedLop');
    const exportBtn = document.getElementById('exportSelectedLop');
    
    if (deleteBtn) {
        const label = deleteBtn.querySelector('.quick-action-label');
        if (label) {
            if (checkboxes.length > 0) {
                deleteBtn.classList.remove('disabled');
                label.textContent = `Xóa đã chọn (${checkboxes.length})`;
            } else {
                deleteBtn.classList.add('disabled');
                label.textContent = 'Xóa đã chọn';
            }
        }
    }
    
    if (exportBtn) {
        const exportLabel = exportBtn.querySelector('.quick-action-label');
        if (exportLabel) {
            if (checkboxes.length > 0) {
                exportBtn.classList.remove('disabled');
                exportLabel.textContent = `Xuất Excel đã chọn (${checkboxes.length})`;
            } else {
                exportBtn.classList.add('disabled');
                exportLabel.textContent = 'Xuất Excel đã chọn';
            }
        }
    }
}

function syncCheckboxesLop(checkbox) {
    const lopId = checkbox.dataset.lopId;
    const exportForm = document.getElementById('exportForm');
    const deleteForm = document.getElementById('deleteForm');
    
    let exportCheckbox = exportForm.querySelector(`input[value="${lopId}"]`);
    let deleteCheckbox = deleteForm.querySelector(`input[value="${lopId}"]`);
    
    if (!exportCheckbox) {
        exportCheckbox = document.createElement('input');
        exportCheckbox.type = 'checkbox';
        exportCheckbox.name = 'selected_ids[]';
        exportCheckbox.value = lopId;
        exportCheckbox.checked = checkbox.checked;
        exportForm.appendChild(exportCheckbox);
    } else {
        exportCheckbox.checked = checkbox.checked;
    }
    
    if (!deleteCheckbox) {
        deleteCheckbox = document.createElement('input');
        deleteCheckbox.type = 'checkbox';
        deleteCheckbox.name = 'selected_ids[]';
        deleteCheckbox.value = lopId;
        deleteCheckbox.checked = checkbox.checked;
        deleteForm.appendChild(deleteCheckbox);
    } else {
        deleteCheckbox.checked = checkbox.checked;
    }
}

function exportSelectedLop() {
    const exportBtn = document.getElementById('exportSelectedLop');
    if (!exportBtn || exportBtn.classList.contains('disabled')) {
        return;
    }
    const checkboxes = document.querySelectorAll('.row-checkbox:checked');
    if (checkboxes.length === 0) {
        alert('Vui lòng chọn ít nhất một lớp để xuất Excel');
        return;
    }
    document.getElementById('exportForm').submit();
}

document.addEventListener('DOMContentLoaded', function() {
    const checkboxes = document.querySelectorAll('.row-checkbox');
    checkboxes.forEach(cb => {
        syncCheckboxesLop(cb);
    });
});

function deleteSelectedLop() {
    const deleteBtn = document.getElementById('deleteSelectedLop');
    if (!deleteBtn || deleteBtn.classList.contains('disabled')) {
        return;
    }
    if (confirm('Bạn có chắc muốn xóa các lớp đã chọn?')) {
        document.getElementById('deleteForm').submit();
    }
}

function deleteSingleLop(id) {
    if (confirm('Bạn có chắc muốn xóa lớp này?')) {
        document.getElementById('deleteLopId').value = id;
        document.getElementById('deleteSingleForm').submit();
    }
}

function toggleQuickActions(event, menuId) {
    event.stopPropagation();
    const menu = document.getElementById(menuId);
    document.querySelectorAll('.quick-actions-menu').forEach(item => {
        if (item !== menu) item.classList.remove('active');
    });
    menu.classList.toggle('active');
}

function toggleFilter(event, filterId) {
    event.stopPropagation();
    const panel = document.getElementById(filterId);
    document.querySelectorAll('.filter-panel').forEach(item => {
        if (item !== panel) item.classList.remove('active');
    });
    panel.classList.toggle('active');
}

document.addEventListener('click', function() {
    document.querySelectorAll('.quick-actions-menu').forEach(menu => menu.classList.remove('active'));
    document.querySelectorAll('.filter-panel').forEach(panel => panel.classList.remove('active'));
});

function openEditLopModal(button) {
    if (!button) {
        return;
    }
    const modalId = 'editLopModal';
    const modal = document.getElementById(modalId);
    const form = document.getElementById('editLopForm');
    if (!modal || !form) {
        return;
    }
    form.reset();
    const setValue = (selector, value) => {
        const field = form.querySelector(selector);
        if (field) {
            field.value = value != null ? value : '';
        }
    };
    setValue('input[name="lop_id"]', button.dataset.id || '');
    setValue('input[name="ten_lop"]', button.dataset.name || '');
    setValue('input[name="nam_batdau"]', button.dataset.batdau || '');
    setValue('input[name="nam_ketthuc"]', button.dataset.ketthuc || '');

    const khoaSelect = form.querySelector('select[name="id_khoa"]');
    if (khoaSelect) {
        const value = button.dataset.khoa || '';
        const hasOption = Array.from(khoaSelect.options).some(opt => opt.value === value);
        khoaSelect.value = hasOption ? value : '';
    }

    if (typeof showModal === 'function') {
        showModal(modalId);
    } else {
        modal.classList.add('active');
    }

    requestAnimationFrame(() => {
        const focusInput = form.querySelector('input[name="ten_lop"]');
        if (focusInput) {
            focusInput.focus();
        }
    });
}

const editLopModal = document.getElementById('editLopModal');
if (editLopModal) {
    editLopModal.addEventListener('click', function(event) {
        if (event.target === this) {
            closeModal('editLopModal');
        }
    });
}
</script>
