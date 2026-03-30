<?php
$db = Database::getInstance()->getConnection();
$errors = [];

$tableLabels = [
    'khoa' => $lang['khoa']['title'] ?? 'Khoa',
    'lop' => $lang['lop']['title'] ?? 'Lớp',
    'sinhvien' => $lang['users']['title'] ?? 'Sinh viên',
    'thamgia' => $lang['thamgia']['title'] ?? 'Tham gia',
    'hoatdong' => $lang['activities']['title'] ?? 'Hoạt động',
    'diem_doanvien' => $lang['diem']['title'] ?? 'Điểm rèn luyện',
    'doanphi' => $lang['doanphi']['title'] ?? 'Đoàn phí',
    'khenthuong' => $lang['khenthuong']['title'] ?? 'Khen thưởng - Kỷ luật',
    'kyluat' => $lang['khenthuong']['title'] ?? 'Khen thưởng - Kỷ luật',
];

$allowedDependencyTables = [
    'khoa' => 'id',
    'lop' => 'id',
    'sinhvien' => 'id',
    'hoatdong' => 'id'
];

$dependencyRules = [
    'lop' => [
        ['table' => 'khoa', 'field' => 'id_khoa']
    ],
    'sinhvien' => [
        ['table' => 'lop', 'field' => 'id_lop']
    ],
    'thamgia' => [
        ['table' => 'sinhvien', 'field' => 'id_sinhvien'],
        ['table' => 'hoatdong', 'field' => 'id_hoatdong']
    ],
    'diem_doanvien' => [
        ['table' => 'sinhvien', 'field' => 'id_sinhvien']
    ],
    'doanphi' => [
        ['table' => 'sinhvien', 'field' => 'id_sinhvien']
    ],
    'khenthuong' => [
        ['table' => 'sinhvien', 'field' => 'id_sinhvien']
    ],
    'kyluat' => [
        ['table' => 'sinhvien', 'field' => 'id_sinhvien']
    ]
];

$recordExists = function (string $table, string $column, $value) use ($db, $allowedDependencyTables) {
    if ($value === '' || $value === null) {
        return false;
    }
    if (!isset($allowedDependencyTables[$table]) || $allowedDependencyTables[$table] !== $column) {
        return false;
    }
    $stmt = $db->prepare("SELECT 1 FROM {$table} WHERE {$column} = ? LIMIT 1");
    $stmt->execute([$value]);
    return (bool)$stmt->fetchColumn();
};

$canRestoreItem = function (string $table, array $data, ?string &$errorMessage) use ($dependencyRules, $recordExists, $tableLabels, $lang) {
    $rules = $dependencyRules[$table] ?? [];
    if (empty($rules)) {
        return true;
    }

    $itemLabel = $tableLabels[$table] ?? ucfirst($table);
    $missingDependencies = [];

    foreach ($rules as $rule) {
        $dependencyTable = $rule['table'];
        $field = $rule['field'];
        $dependencyLabel = $tableLabels[$dependencyTable] ?? ucfirst($dependencyTable);
        if (!isset($data[$field]) || $data[$field] === '' || $data[$field] === null) {
            $template = $lang['thungrac']['error_restore_missing_data'] ?? 'Không thể khôi phục {item}. Dữ liệu {dependency} bị thiếu.';
            $errorMessage = str_replace(['{item}', '{dependency}'], [$itemLabel, $dependencyLabel], $template);
            return false;
        }
        $value = $data[$field];
        if (is_string($value) && ctype_digit($value)) {
            $value = (int)$value;
        }
        if (!$recordExists($dependencyTable, 'id', $value)) {
            $missingDependencies[] = $dependencyLabel;
        }
    }

    if (!empty($missingDependencies)) {
        $template = $lang['thungrac']['error_restore_dependency'] ?? 'Không thể khôi phục {item}. Vui lòng khôi phục {dependency} trước.';
        $errorMessage = str_replace(
            ['{item}', '{dependency}'],
            [$itemLabel, implode(', ', $missingDependencies)],
            $template
        );
        return false;
    }

    return true;
};

$deleteUploadsForItem = function ($item) {
    if (!$item) {
        return;
    }
    $data = json_decode($item['deleted_data'], true);
    if (!is_array($data)) {
        return;
    }
    $table = $item['table_name'] ?? '';
    $candidates = [];
    switch ($table) {
        case 'tintuc':
            $candidates[] = $data['image'] ?? '';
            break;
        case 'tai_lieu':
            $candidates[] = $data['hinh_anh'] ?? '';
            $candidates[] = $data['noi_dung'] ?? '';
            break;
        case 'banch':
            $candidates[] = $data['image_av'] ?? '';
            break;
        case 'sinhvien':
            $candidates[] = $data['anh'] ?? '';
            break;
        default:
            return;
    }

    foreach ($candidates as $candidate) {
        if (!is_string($candidate) || trim($candidate) === '') {
            continue;
        }
        $ext = strtolower(pathinfo($candidate, PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'pdf'], true)) {
            continue;
        }
        Helper::deleteUpload($candidate);
    }
};

$restoreTrashItem = function ($item, ?string &$errorMessage = null) use ($db, $canRestoreItem, $lang) {
    if (!$item) {
        return false;
    }
    $data = json_decode($item['deleted_data'], true);
    if (!is_array($data) || empty($data)) {
        return false;
    }
    $table = preg_replace('/[^a-zA-Z0-9_]/', '', $item['table_name'] ?? '');
    if ($table === '') {
        return false;
    }

    $columnsStmt = $db->query("SHOW COLUMNS FROM {$table}");
    $columns = $columnsStmt ? $columnsStmt->fetchAll(PDO::FETCH_COLUMN) : [];
    if (empty($columns)) {
        return false;
    }
    $columnMap = array_flip($columns);
    $filteredData = array_intersect_key($data, $columnMap);
    if (empty($filteredData)) {
        return false;
    }

    $dependencyError = null;
    if (!$canRestoreItem($table, $data, $dependencyError)) {
        $errorMessage = $dependencyError;
        return false;
    }

    $keys = array_keys($filteredData);
    $fields = implode(', ', $keys);
    $placeholders = implode(', ', array_fill(0, count($keys), '?'));
    $sql = "INSERT INTO {$table} ({$fields}) VALUES ({$placeholders})";
    $stmt = $db->prepare($sql);
    try {
        $executed = $stmt->execute(array_values($filteredData));
    } catch (PDOException $e) {
        error_log('Restore error: ' . $e->getMessage());
        $executed = false;
    }
    if ($executed) {
        $deleteStmt = $db->prepare("DELETE FROM thungrac WHERE id = ?");
        $deleteStmt->execute([$item['id']]);
        return true;
    }

    $errorMessage = $lang['thungrac']['error_restore_generic'] ?? 'Khôi phục không thành công. Vui lòng thử lại.';
    return false;
};

$removeTrashItem = function ($item) use ($db, $deleteUploadsForItem) {
    if (!$item) {
        return false;
    }
    $deleteUploadsForItem($item);
    $stmt = $db->prepare("DELETE FROM thungrac WHERE id = ?");
    return $stmt->execute([$item['id']]);
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['restore_item'])) {
        $stmt = $db->prepare("SELECT * FROM thungrac WHERE id = ?");
        $stmt->execute([$_POST['item_id']]);
        $item = $stmt->fetch();
        
        $errorMessage = null;
        if ($item && $restoreTrashItem($item, $errorMessage)) {
            $success = $lang['thungrac']['success_restore'];
        } elseif ($errorMessage) {
            $errors[] = $errorMessage;
        } else {
            $errors[] = $lang['thungrac']['error_restore_generic'] ?? 'Khôi phục không thành công.';
        }
    }
    
    if (isset($_POST['delete_permanent'])) {
        $stmt = $db->prepare("SELECT * FROM thungrac WHERE id = ?");
        $stmt->execute([$_POST['item_id']]);
        $item = $stmt->fetch();
        if ($item) {
            $removeTrashItem($item);
        }
        $success = $lang['thungrac']['success_delete'];
    }
    
    if (isset($_POST['empty_trash'])) {
        $items = $db->query("SELECT * FROM thungrac")->fetchAll();
        foreach ($items as $trashItem) {
            $removeTrashItem($trashItem);
        }
        $success = $lang['thungrac']['success_empty'];
    }

    if (isset($_POST['bulk_action']) && !empty($_POST['selected_ids']) && is_array($_POST['selected_ids'])) {
        $action = $_POST['bulk_action'];
        if (in_array($action, ['restore', 'delete'], true)) {
            $ids = array_filter(array_map('intval', $_POST['selected_ids']));
            if (!empty($ids)) {
                $placeholders = implode(',', array_fill(0, count($ids), '?'));
                $stmt = $db->prepare("SELECT * FROM thungrac WHERE id IN ({$placeholders})");
                $stmt->execute($ids);
                $items = $stmt->fetchAll();
                $processed = 0;
                foreach ($items as $trashItem) {
                    $errorMessage = null;
                    if ($action === 'restore') {
                        if ($restoreTrashItem($trashItem, $errorMessage)) {
                            $processed++;
                        } elseif ($errorMessage) {
                            $errors[] = $errorMessage;
                        } else {
                            $errors[] = $lang['thungrac']['error_restore_generic'] ?? 'Khôi phục không thành công.';
                        }
                    } else {
                        if ($removeTrashItem($trashItem)) {
                            $processed++;
                        }
                    }
                }
                if ($processed > 0) {
                    if ($action === 'restore') {
                        $template = $lang['thungrac']['success_restore_selected'] ?? $lang['thungrac']['success_restore'];
                        $success = str_replace('{count}', $processed, $template);
                    } else {
                        $template = $lang['thungrac']['success_delete_selected'] ?? $lang['thungrac']['success_delete'];
                        $success = str_replace('{count}', $processed, $template);
                    }
                }
            }
        }
    }
}

// Phân trang
$perPage = 20;
$currentPage = max(1, (int)($_GET['page'] ?? 1));
$offset = ($currentPage - 1) * $perPage;

try {
    // Đếm tổng số bản ghi
    $countStmt = $db->query("SELECT COUNT(*) FROM thungrac");
    $totalTrash = (int)$countStmt->fetchColumn();
    
    // Lấy dữ liệu có phân trang
    $sql = "SELECT * FROM thungrac ORDER BY id DESC LIMIT ? OFFSET ?";
    $stmt = $db->prepare($sql);
    $stmt->execute([$perPage, $offset]);
    $trashItems = $stmt->fetchAll();
    
    // Tính số trang
    $totalPages = max(1, ceil($totalTrash / $perPage));
} catch (\Exception $e) {
    error_log('Error fetching thungrac: ' . $e->getMessage());
    $trashItems = [];
    $totalTrash = 0;
    $totalPages = 1;
    $currentPage = 1;
    if (!isset($errors) || !is_array($errors)) {
        $errors = [];
    }
    $errors[] = 'Lỗi khi tải danh sách thùng rác: ' . $e->getMessage();
}
?>

<div class="page-header">
    <h2><?= $lang['thungrac']['title'] ?></h2>
    <?php if ($totalTrash > 0): ?>
        <form method="POST" style="display: inline;" onsubmit="return confirm('<?= $lang['thungrac']['confirm_empty'] ?>')">
            <button type="submit" name="empty_trash" class="btn btn-danger">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <polyline points="3 6 5 6 21 6"></polyline>
                    <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
                </svg>
                <?= $lang['thungrac']['empty_trash'] ?>
            </button>
        </form>
    <?php endif; ?>
</div>

<script>
const trashConfirmRestore = '<?= $lang['thungrac']['confirm_restore_selected'] ?>';
const trashConfirmDelete = '<?= $lang['thungrac']['confirm_delete_selected'] ?>';

function getSelectedTrashCheckboxes() {
    return Array.from(document.querySelectorAll('.trash-checkbox:checked'));
}

function updateTrashBulkButtons() {
    const selected = getSelectedTrashCheckboxes();
    const restoreBtn = document.getElementById('restoreSelectedBtn');
    const deleteBtn = document.getElementById('deleteSelectedBtn');
    const hasSelection = selected.length > 0;
    if (restoreBtn) {
        restoreBtn.classList.toggle('disabled', !hasSelection);
        restoreBtn.disabled = !hasSelection;
    }
    if (deleteBtn) {
        deleteBtn.classList.toggle('disabled', !hasSelection);
        deleteBtn.disabled = !hasSelection;
    }
    const selectAll = document.getElementById('selectAllTrash');
    if (selectAll) {
        const checkboxes = document.querySelectorAll('.trash-checkbox');
        const total = checkboxes.length;
        const checked = selected.length;
        selectAll.indeterminate = checked > 0 && checked < total;
        selectAll.checked = checked === total && total > 0;
    }
}

function toggleSelectAllTrash(source) {
    if (source && source.disabled) {
        return;
    }
    const checkboxes = document.querySelectorAll('.trash-checkbox');
    checkboxes.forEach(cb => {
        cb.checked = source.checked;
    });
    updateTrashBulkButtons();
}

function submitTrashBulk(action) {
    const form = document.getElementById('trashBulkForm');
    const actionInput = document.getElementById('trashBulkAction');
    if (!form || !actionInput) {
        return;
    }
    const selected = getSelectedTrashCheckboxes();
    if (selected.length === 0) {
        return;
    }
    const confirmMessage = action === 'restore'
        ? trashConfirmRestore.replace('{count}', selected.length)
        : trashConfirmDelete.replace('{count}', selected.length);
    if (!confirm(confirmMessage)) {
        return;
    }
    actionInput.value = action;
    form.submit();
}

document.addEventListener('DOMContentLoaded', updateTrashBulkButtons);
</script>

<?php if (isset($success)): ?>
    <div class="alert alert-success"><?= $success ?></div>
<?php endif; ?>

<?php if (!empty($errors)): ?>
    <div class="alert alert-error">
        <ul>
            <?php foreach (array_unique($errors) as $errorMessage): ?>
                <li><?= htmlspecialchars($errorMessage) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<form method="POST" id="trashBulkForm">
    <input type="hidden" name="bulk_action" id="trashBulkAction">
</form>

<div class="card">
    <div class="card-body">
        <div class="trash-bulk-bar">
            <label class="checkbox-label">
                <input type="checkbox" id="selectAllTrash" onclick="toggleSelectAllTrash(this)"<?= $totalTrash === 0 ? ' disabled' : '' ?>>
                <span><?= str_replace('{count}', $totalTrash ?? 0, $lang['thungrac']['select_all']) ?></span>
            </label>
            <div class="trash-bulk-actions">
                <button type="button" class="btn btn-secondary disabled" id="restoreSelectedBtn" onclick="submitTrashBulk('restore')"<?= $totalTrash === 0 ? ' disabled' : '' ?>>
                    <?= $lang['thungrac']['restore_selected'] ?>
                </button>
                <button type="button" class="btn btn-danger disabled" id="deleteSelectedBtn" onclick="submitTrashBulk('delete')"<?= $totalTrash === 0 ? ' disabled' : '' ?>>
                    <?= $lang['thungrac']['delete_selected'] ?>
                </button>
            </div>
        </div>
        <table class="data-table trash-table">
            <thead>
                <tr>
                    <th width="50"><input type="checkbox" disabled></th>
                    <th><?= $lang['thungrac']['table'] ?></th>
                    <th><?= $lang['thungrac']['data'] ?></th>
                    <th><?= $lang['thungrac']['deleted_at'] ?></th>
                    <th><?= $lang['thungrac']['actions'] ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if ($totalTrash === 0): ?>
                    <tr>
                        <td colspan="5" class="trash-empty-row">
                            <div class="trash-empty">
                                <svg width="64" height="64" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <polyline points="3 6 5 6 21 6"></polyline>
                                    <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
                                </svg>
                                <p><?= $lang['thungrac']['empty_state'] ?></p>
                            </div>
                        </td>
                    </tr>
                <?php else: ?>
                <?php foreach ($trashItems as $item): ?>
                        <?php
                        $data = json_decode($item['deleted_data'], true);
                        $preview = '';
                        if (isset($data['hoten'])) {
                            $preview = $data['hoten'];
                        } elseif (isset($data['ten_hoatdong'])) {
                            $preview = $data['ten_hoatdong'];
                        } elseif (isset($data['ten_khoa'])) {
                            $preview = $data['ten_khoa'];
                        } elseif (isset($data['ten_lop'])) {
                            $preview = $data['ten_lop'];
                        } elseif (isset($data['title'])) {
                            $preview = $data['title'];
                        } elseif (isset($data['tieu_de'])) {
                            $preview = $data['tieu_de'];
                        } else {
                            $preview = 'ID: ' . ($data['id'] ?? 'N/A');
                        }
                        ?>
                        <tr>
                            <td>
                                <input type="checkbox" class="trash-checkbox" name="selected_ids[]" value="<?= $item['id'] ?>" form="trashBulkForm" onchange="updateTrashBulkButtons()">
                            </td>
                            <td><span class="badge"><?= htmlspecialchars($item['table_name']) ?></span></td>
                            <td><?= htmlspecialchars($preview) ?></td>
                            <td><?= Helper::formatDate($item['deleted_at'], 'd/m/Y H:i') ?></td>
                            <td>
                                <div class="action-buttons">
                                    <form method="POST" style="display: inline;" onsubmit="return confirm('<?= $lang['thungrac']['confirm_restore'] ?>')">
                                        <input type="hidden" name="item_id" value="<?= $item['id'] ?>">
                                        <button type="submit" name="restore_item" class="btn btn-sm btn-success">
                                            <?= $lang['thungrac']['restore'] ?>
                                        </button>
                                    </form>
                                    <form method="POST" style="display: inline;" onsubmit="return confirm('<?= $lang['thungrac']['confirm_delete'] ?>')">
                                        <input type="hidden" name="item_id" value="<?= $item['id'] ?>">
                                        <button type="submit" name="delete_permanent" class="btn btn-sm btn-danger">
                                            <?= $lang['thungrac']['delete_permanent'] ?>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
        
        <?php if (isset($totalPages) && $totalPages > 1): ?>
        <div class="pagination">
            <div class="pagination-wrapper">
                <?php
                    $queryParams = $_GET;
                    unset($queryParams['page']);
                    $baseUrl = 'dashboard.php?p=' . SecureAccess::encryptPage('thungrac');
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
                (Tổng: <strong><?= number_format($totalTrash) ?></strong> mục)
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

