<?php
$db = Database::getInstance()->getConnection();
$trashStmt = $db->prepare("INSERT INTO thungrac (table_name, deleted_data) VALUES (?, ?)");
$moveToTrash = function ($table, $data) use ($trashStmt) {
    $trashStmt->execute([$table, json_encode($data, JSON_UNESCAPED_UNICODE)]);
};

$deleteKhoaCascade = function ($khoaId) use ($db, $moveToTrash) {
    $khoaStmt = $db->prepare("SELECT * FROM khoa WHERE id = ?");
    $khoaStmt->execute([$khoaId]);
    $khoaData = $khoaStmt->fetch();
    if (!$khoaData) {
        return false;
    }

    $moveToTrash('khoa', $khoaData);

    $lopStmt = $db->prepare("SELECT * FROM lop WHERE id_khoa = ?");
    $lopStmt->execute([$khoaId]);
    $lops = $lopStmt->fetchAll();

    if (!empty($lops)) {
        $lopIds = [];
        foreach ($lops as $lop) {
            $moveToTrash('lop', $lop);
            $lopIds[] = (int)$lop['id'];
        }

        if (!empty($lopIds)) {
            $lopIdList = implode(',', $lopIds);
            $studentQuery = $db->query("SELECT * FROM sinhvien WHERE id_lop IN ({$lopIdList})");
            $students = $studentQuery ? $studentQuery->fetchAll() : [];
            if (!empty($students)) {
                foreach ($students as $student) {
                    $moveToTrash('sinhvien', $student);
                }
            }
            $db->exec("DELETE FROM sinhvien WHERE id_lop IN ({$lopIdList})");
            $db->exec("DELETE FROM lop WHERE id IN ({$lopIdList})");
        }
    }

    $deleteStmt = $db->prepare("DELETE FROM khoa WHERE id = ?");
    $deleteStmt->execute([$khoaId]);
    return true;
};

$errors = [];
$importWarnings = [];
$importErrorMessage = null;

if (isset($_GET['export_excel'])) {
    ob_clean();
    $khoas = $db->query("SELECT id, ten_khoa FROM khoa ORDER BY ten_khoa")->fetchAll();
    
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=khoa_export_' . date('Y-m-d') . '.csv');
    
    $output = fopen('php://output', 'w');
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
    
    fputcsv($output, ['ID', 'Tên Khoa']);
    
    foreach ($khoas as $khoa) {
        fputcsv($output, [$khoa['id'], $khoa['ten_khoa']]);
    }
    
    fclose($output);
    exit();
}

if (isset($_POST['export_selected'])) {
    if (!empty($_POST['selected_ids']) && is_array($_POST['selected_ids'])) {
        $selectedIds = array_map('intval', $_POST['selected_ids']);
        $placeholders = implode(',', array_fill(0, count($selectedIds), '?'));
        
        $stmt = $db->prepare("SELECT id, ten_khoa FROM khoa WHERE id IN ($placeholders) ORDER BY ten_khoa");
        $stmt->execute($selectedIds);
        $khoas = $stmt->fetchAll();
        
        if (!empty($khoas)) {
            ob_clean();
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename=khoa_export_selected_' . date('Y-m-d') . '.csv');
            
            $output = fopen('php://output', 'w');
            fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
            
            fputcsv($output, ['ID', 'Tên Khoa']);
            
            foreach ($khoas as $khoa) {
                fputcsv($output, [$khoa['id'], $khoa['ten_khoa']]);
            }
            
            fclose($output);
            exit();
        }
    }
    $errors[] = 'Vui lòng chọn ít nhất một khoa để xuất Excel';
}

if (isset($_GET['download_template'])) {
    ob_clean();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=khoa_template.csv');
    
    $output = fopen('php://output', 'w');
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
    
    fputcsv($output, ['ten_khoa']);
    fputcsv($output, ['Công nghệ thông tin']);
    fputcsv($output, ['Kinh tế']);
    fputcsv($output, ['Kế toán']);
    fputcsv($output, ['Quản trị kinh doanh']);
    fputcsv($output, ['Marketing']);
    
    fclose($output);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_khoa_list'])) {
        $danhsach = explode("\n", $_POST['danh_sach_khoa']);
        $count = 0;
        foreach ($danhsach as $tenKhoa) {
            $tenKhoa = trim($tenKhoa);
            if (!empty($tenKhoa)) {
                $stmt = $db->prepare("INSERT INTO khoa (ten_khoa) VALUES (?)");
                $stmt->execute([Helper::sanitize($tenKhoa)]);
                $count++;
            }
        }
        $success = "Đã thêm {$count} khoa thành công";
    }
    
    if (isset($_POST['update_khoa'])) {
        $khoaId = (int)($_POST['khoa_id'] ?? 0);
        $tenKhoa = Helper::sanitize($_POST['ten_khoa'] ?? '');
        if ($khoaId <= 0 || $tenKhoa === '') {
            $errors[] = $lang['khoa']['error_required'];
        } else {
            $stmt = $db->prepare("UPDATE khoa SET ten_khoa = ? WHERE id = ?");
            $stmt->execute([$tenKhoa, $khoaId]);
            $success = $lang['khoa']['success_update'];
        }
    }
    
    if (isset($_POST['delete_selected'])) {
        if (!empty($_POST['selected_ids'])) {
            $deletedCount = 0;
            foreach ($_POST['selected_ids'] as $selectedId) {
                $khoaId = (int)$selectedId;
                if ($khoaId > 0 && $deleteKhoaCascade($khoaId)) {
                    $deletedCount++;
                }
            }
            if ($deletedCount > 0) {
                $success = "Đã xóa {$deletedCount} khoa";
            }
        }
    }
    
    if (isset($_POST['delete_khoa'])) {
        $khoaId = (int)($_POST['khoa_id'] ?? 0);
        if ($khoaId > 0 && $deleteKhoaCascade($khoaId)) {
            $success = $lang['khoa']['success_delete'];
        }
    }
    
    if (isset($_POST['import_excel']) && isset($_FILES['excel_file'])) {
        $file = $_FILES['excel_file'];
        $rows = Helper::readSpreadsheet($file, $importWarnings, $importErrorMessage);
        if (empty($rows)) {
            $errors[] = $importErrorMessage ?? 'Không thể đọc dữ liệu từ tệp.';
        } else {
            $header = array_shift($rows);
            $header = Helper::normalizeSpreadsheetHeader($header);
            $headerIndex = Helper::buildSpreadsheetHeaderIndex($header);
            $colTenKhoa = Helper::resolveSpreadsheetColumn($headerIndex, ['tenkhoa', 'ten_khoa', 'khoa', 'faculty', 'name'], $header);

            if ($colTenKhoa === null) {
                $errors[] = 'Thiếu cột "ten_khoa" (Tên khoa) trong file import.';
            } else {
                $count = 0;
                $duplicateCount = 0;
                $duplicateSamples = [];
                $existsStmt = $db->prepare('SELECT id FROM khoa WHERE LOWER(ten_khoa) = LOWER(?) LIMIT 1');
                $insertStmt = $db->prepare("INSERT INTO khoa (ten_khoa) VALUES (?)");
                foreach ($rows as $row) {
                    $tenKhoa = isset($row[$colTenKhoa]) ? Helper::sanitize(Helper::ensureUtf8($row[$colTenKhoa])) : '';
                    if ($tenKhoa === '') {
                        continue;
                    }
                    $existsStmt->execute([$tenKhoa]);
                    if ($existsStmt->fetchColumn()) {
                        $duplicateCount++;
                        if (count($duplicateSamples) < 5) {
                            $duplicateSamples[] = $tenKhoa;
                        }
                        continue;
                    }
                    $insertStmt->execute([$tenKhoa]);
                    $count++;
                }

                if ($count > 0) {
                    $success = "Đã import {$count} khoa từ file.";
                } else {
                    $errors[] = 'Không có dữ liệu hợp lệ.';
                }

                if ($duplicateCount > 0) {
                    $message = "Bỏ qua {$duplicateCount} dòng vì khoa đã tồn tại.";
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

$params = [];
$conditions = [];

if ($search !== '') {
    $conditions[] = 'ten_khoa LIKE ?';
    $params[] = '%' . $search . '%';
}

if ($letter !== '') {
    $conditions[] = 'ten_khoa LIKE ?';
    $params[] = $letter . '%';
}

// Phân trang
$perPage = 20;
$currentPage = max(1, (int)($_GET['page'] ?? 1));
$offset = ($currentPage - 1) * $perPage;

try {
    // Đếm tổng số bản ghi
    $countSql = "SELECT COUNT(*) FROM khoa";
    if (!empty($conditions)) {
        $countSql .= ' WHERE ' . implode(' AND ', $conditions);
    }
    $countStmt = $db->prepare($countSql);
    $countStmt->execute($params);
    $totalKhoas = (int)$countStmt->fetchColumn();
    
    // Lấy dữ liệu có phân trang
    $sql = "SELECT * FROM khoa";
    if (!empty($conditions)) {
        $sql .= ' WHERE ' . implode(' AND ', $conditions);
    }
    $sql .= ' ORDER BY id ASC';
    $sql .= ' LIMIT ? OFFSET ?';
    
    $params[] = $perPage;
    $params[] = $offset;
    
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $khoas = $stmt->fetchAll();
    
    // Tính số trang
    $totalPages = max(1, ceil($totalKhoas / $perPage));
} catch (\Exception $e) {
    error_log('Error fetching khoas: ' . $e->getMessage());
    $khoas = [];
    $totalKhoas = 0;
    $totalPages = 1;
    $currentPage = 1;
    if (!isset($errors) || !is_array($errors)) {
        $errors = [];
    }
    $errors[] = 'Lỗi khi tải danh sách khoa: ' . $e->getMessage();
}
?>

<div class="page-header">
    <h2><?= $lang['khoa']['title'] ?></h2>
    <div class="quick-actions">
        <button class="quick-actions-btn" type="button" onclick="toggleQuickActions(event, 'khoaActions')">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <line x1="4" y1="6" x2="20" y2="6"></line>
                <line x1="4" y1="12" x2="20" y2="12"></line>
                <line x1="4" y1="18" x2="14" y2="18"></line>
            </svg>
            Thao tác nhanh
        </button>
        <div class="quick-actions-menu" id="khoaActions">
            <button type="button" onclick="showModal('addListModal')">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <line x1="8" y1="6" x2="21" y2="6"></line>
                    <line x1="8" y1="12" x2="21" y2="12"></line>
                    <line x1="8" y1="18" x2="21" y2="18"></line>
                    <line x1="3" y1="6" x2="3.01" y2="6"></line>
                    <line x1="3" y1="12" x2="3.01" y2="12"></line>
                    <line x1="3" y1="18" x2="3.01" y2="18"></line>
                </svg>
                Thêm danh sách
            </button>
            <button type="button" onclick="showModal('importModal')">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                    <polyline points="17 8 12 3 7 8"></polyline>
                    <line x1="12" y1="3" x2="12" y2="15"></line>
                </svg>
                Import Excel
            </button>
            <a href="dashboard.php?p=<?= SecureAccess::encryptPage('khoa') ?>&export_excel=1">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                    <polyline points="7 10 12 15 17 10"></polyline>
                    <line x1="12" y1="15" x2="12" y2="3"></line>
                </svg>
                Xuất Excel tất cả
            </a>
            <button type="button" class="disabled" id="exportSelectedKhoa" onclick="exportSelectedKhoa()">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                    <polyline points="7 10 12 15 17 10"></polyline>
                    <line x1="12" y1="15" x2="12" y2="3"></line>
                </svg>
                <span class="quick-action-label">Xuất Excel đã chọn</span>
            </button>
            <button type="button" class="danger disabled" id="deleteSelectedKhoa" onclick="deleteSelectedKhoa()">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <polyline points="3 6 5 6 21 6"></polyline>
                    <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
                </svg>
                <span class="quick-action-label">Xóa đã chọn</span>
            </button>
        </div>
    </div>
</div>

<?php $letters = range('A', 'Z'); $isFilterActive = ($search !== '' || $letter !== ''); ?>
<div class="filter-bar">
    <button type="button" class="filter-toggle <?= $isFilterActive ? 'active' : '' ?>" onclick="toggleFilter(event, 'khoaFilter')">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M3 4h18"></path>
            <path d="M8 8h8"></path>
            <path d="M10 12h4"></path>
            <path d="M12 16h0"></path>
        </svg>
        Bộ lọc
    </button>
    <div class="filter-panel" id="khoaFilter" onclick="event.stopPropagation();">
        <form method="GET">
            <div class="form-row">
                <div class="form-group">
                    <label>Tìm kiếm theo tên khoa</label>
                    <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Nhập tên khoa...">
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
                <a href="dashboard.php?p=<?= SecureAccess::encryptPage('khoa') ?>" class="btn btn-secondary">Bỏ lọc</a>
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
            <span>Chọn tất cả (<?= $totalKhoas ?? count($khoas) ?> khoa)</span>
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
                        <th><?= $lang['khoa']['name'] ?></th>
                        <th width="100"><?= $lang['khoa']['actions'] ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($khoas)): ?>
                        <tr>
                            <td colspan="4" class="empty-state"><?= $lang['khoa']['empty_state'] ?? 'Chưa có dữ liệu' ?></td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($khoas as $khoa): ?>
                            <tr>
                                <td>
                                    <input type="checkbox" name="selected_ids[]" value="<?= $khoa['id'] ?>" class="row-checkbox" onchange="updateDeleteButtonKhoa(); syncCheckboxes(this)" data-khoa-id="<?= $khoa['id'] ?>">
                                </td>
                                <td><?= $khoa['id'] ?></td>
                                <td><?= htmlspecialchars($khoa['ten_khoa']) ?></td>
                                <td>
                                    <button
                                        type="button"
                                        class="btn-icon btn-edit"
                                        title="<?= $lang['common']['edit'] ?? 'Sửa' ?>"
                                        onclick="openEditKhoaModal(this)"
                                        data-id="<?= $khoa['id'] ?>"
                                        data-name="<?= htmlspecialchars($khoa['ten_khoa'], ENT_QUOTES, 'UTF-8') ?>"
                                    >
                                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                            <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path>
                                            <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path>
                                        </svg>
                                    </button>
                                    <button type="button" class="btn-icon btn-delete" onclick="deleteSingleKhoa(<?= $khoa['id'] ?>)" title="Xóa">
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
                    $baseUrl = 'dashboard.php?p=' . SecureAccess::encryptPage('khoa');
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
                (Tổng: <strong><?= number_format($totalKhoas) ?></strong> khoa)
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<div id="addListModal" class="modal">
    <div class="modal-content modal-large">
        <div class="modal-header">
            <h3>Thêm danh sách khoa</h3>
            <button class="modal-close" onclick="closeModal('addListModal')">&times;</button>
        </div>
        <form method="POST" class="modal-body">
            <div class="form-group">
                <label>Danh sách tên khoa (mỗi dòng 1 khoa)</label>
                <textarea name="danh_sach_khoa" rows="10" required placeholder="Công nghệ thông tin&#10;Kinh tế&#10;Kế toán&#10;Quản trị kinh doanh&#10;Marketing"></textarea>
                <small>Mỗi dòng nhập 1 tên khoa. Hệ thống sẽ tự động thêm hết.</small>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('addListModal')">Hủy</button>
                <button type="submit" name="add_khoa_list" class="btn btn-primary">Thêm danh sách</button>
            </div>
        </form>
    </div>
</div>

<div id="editKhoaModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3><?= $lang['khoa']['edit_title'] ?></h3>
            <button class="modal-close" onclick="closeModal('editKhoaModal')">&times;</button>
        </div>
        <form method="POST" class="modal-body" id="editKhoaForm">
            <input type="hidden" name="update_khoa" value="1">
            <input type="hidden" name="khoa_id" value="">
            <div class="form-group">
                <label><?= $lang['khoa']['name'] ?></label>
                <input type="text" name="ten_khoa" required>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('editKhoaModal')"><?= $lang['khoa']['cancel'] ?></button>
                <button type="submit" class="btn btn-primary"><?= $lang['khoa']['update_submit'] ?></button>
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
                    <p>File CSV cần có cột: <strong>ten_khoa</strong></p>
                    <a href="dashboard.php?p=<?= SecureAccess::encryptPage('khoa') ?>&download_template=1" class="download-link">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                            <polyline points="7 10 12 15 17 10"></polyline>
                            <line x1="12" y1="15" x2="12" y2="3"></line>
                        </svg>
                        Tải file mẫu
                    </a>
                </div>
            </div>
            <div class="form-group">
                <label>Chọn file CSV/Excel</label>
                <input type="file" name="excel_file" accept=".csv,.xlsx,.xls" required class="form-control">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('importModal')">Hủy</button>
                <button type="submit" name="import_excel" class="btn btn-primary">Import</button>
            </div>
        </form>
    </div>
</div>

<form method="POST" id="deleteSingleForm" style="display: none;">
    <input type="hidden" name="khoa_id" id="deleteKhoaId">
    <input type="hidden" name="delete_khoa" value="1">
</form>

<script>
function toggleSelectAll(checkbox) {
    const checkboxes = document.querySelectorAll('.row-checkbox');
    checkboxes.forEach(cb => {
        cb.checked = checkbox.checked;
    });
    updateDeleteButtonKhoa();
}

function updateDeleteButtonKhoa() {
    const checkboxes = document.querySelectorAll('.row-checkbox:checked');
    const deleteBtn = document.getElementById('deleteSelectedKhoa');
    const exportBtn = document.getElementById('exportSelectedKhoa');
    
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

function syncCheckboxes(checkbox) {
    const khoaId = checkbox.dataset.khoaId;
    const exportForm = document.getElementById('exportForm');
    const deleteForm = document.getElementById('deleteForm');
    
    let exportCheckbox = exportForm.querySelector(`input[value="${khoaId}"]`);
    let deleteCheckbox = deleteForm.querySelector(`input[value="${khoaId}"]`);
    
    if (!exportCheckbox) {
        exportCheckbox = document.createElement('input');
        exportCheckbox.type = 'checkbox';
        exportCheckbox.name = 'selected_ids[]';
        exportCheckbox.value = khoaId;
        exportCheckbox.checked = checkbox.checked;
        exportForm.appendChild(exportCheckbox);
    } else {
        exportCheckbox.checked = checkbox.checked;
    }
    
    if (!deleteCheckbox) {
        deleteCheckbox = document.createElement('input');
        deleteCheckbox.type = 'checkbox';
        deleteCheckbox.name = 'selected_ids[]';
        deleteCheckbox.value = khoaId;
        deleteCheckbox.checked = checkbox.checked;
        deleteForm.appendChild(deleteCheckbox);
    } else {
        deleteCheckbox.checked = checkbox.checked;
    }
}

function exportSelectedKhoa() {
    const exportBtn = document.getElementById('exportSelectedKhoa');
    if (!exportBtn || exportBtn.classList.contains('disabled')) {
        return;
    }
    const checkboxes = document.querySelectorAll('.row-checkbox:checked');
    if (checkboxes.length === 0) {
        alert('Vui lòng chọn ít nhất một khoa để xuất Excel');
        return;
    }
    document.getElementById('exportForm').submit();
}

document.addEventListener('DOMContentLoaded', function() {
    const checkboxes = document.querySelectorAll('.row-checkbox');
    checkboxes.forEach(cb => {
        syncCheckboxes(cb);
    });
});

function deleteSelectedKhoa() {
    const deleteBtn = document.getElementById('deleteSelectedKhoa');
    if (!deleteBtn || deleteBtn.classList.contains('disabled')) {
        return;
    }
    if (confirm('Bạn có chắc muốn xóa các khoa đã chọn?')) {
        document.getElementById('deleteForm').submit();
    }
}

function deleteSingleKhoa(id) {
    if (confirm('Bạn có chắc muốn xóa khoa này?')) {
        document.getElementById('deleteKhoaId').value = id;
        document.getElementById('deleteSingleForm').submit();
    }
}

function toggleDropdown(id) {
    const dropdown = document.getElementById(id);
    dropdown.classList.toggle('active');
    
    document.querySelectorAll('.dropdown-menu').forEach(menu => {
        if (menu.id !== id) {
            menu.classList.remove('active');
        }
    });
}

function closeDropdown(id) {
    document.getElementById(id).classList.remove('active');
}

document.addEventListener('click', function(e) {
    if (!e.target.closest('.dropdown')) {
        document.querySelectorAll('.dropdown-menu').forEach(menu => {
            menu.classList.remove('active');
        });
    }
});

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

function openEditKhoaModal(button) {
    if (!button) {
        return;
    }
    const modalId = 'editKhoaModal';
    const modal = document.getElementById(modalId);
    const form = document.getElementById('editKhoaForm');
    if (!modal || !form) {
        return;
    }
    form.reset();
    const idField = form.querySelector('input[name="khoa_id"]');
    const nameField = form.querySelector('input[name="ten_khoa"]');
    if (idField) {
        idField.value = button.dataset.id || '';
    }
    if (nameField) {
        nameField.value = button.dataset.name || '';
    }
    if (typeof showModal === 'function') {
        showModal(modalId);
    } else {
        modal.classList.add('active');
    }
    requestAnimationFrame(() => {
        if (nameField) {
            nameField.focus();
        }
    });
}

const editKhoaModal = document.getElementById('editKhoaModal');
if (editKhoaModal) {
    editKhoaModal.addEventListener('click', function(event) {
        if (event.target === this) {
            closeModal('editKhoaModal');
        }
    });
}
</script>
