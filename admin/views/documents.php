<?php
$db = Database::getInstance()->getConnection();

$errors = [];
$success = null;

$letters = range('A', 'Z');
$keyword = trim($_GET['search'] ?? '');
$statusFilter = $_GET['status'] ?? 'all';
$letter = strtoupper($_GET['letter'] ?? '');
$fromDate = $_GET['from'] ?? '';
$toDate = $_GET['to'] ?? '';
$pdfDirectory = UPLOAD_PATH . 'documents/pdf/';
$imageDirectory = UPLOAD_PATH . 'documents/images/';

$moveToTrash = function ($record) use ($db) {
    $stmt = $db->prepare('INSERT INTO thungrac (table_name, deleted_data) VALUES (?, ?)');
    $stmt->execute(['tai_lieu', json_encode($record, JSON_UNESCAPED_UNICODE)]);
};

$normalizeDocumentPath = function ($rawPath) {
    $path = trim((string)$rawPath);
    if ($path === '') {
        return '';
    }
    // Nếu đã là URL đầy đủ, trả về luôn
    if (preg_match('#^https?://#i', $path)) {
        return $path;
    }
    $path = str_replace('\\', '/', $path);
    // Loại bỏ các prefix không cần thiết: public/, uploads/, public/uploads/
    $path = preg_replace('#^(/?public/)?(uploads/)?#i', '', $path);
    $path = ltrim($path, '/');
    // Nếu path rỗng sau khi normalize, trả về rỗng
    if ($path === '') {
        return '';
    }
    // Đảm bảo đường dẫn bắt đầu từ public/uploads/
    return rtrim(BASE_URL, '/') . '/public/uploads/' . $path;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Debug: Log tất cả POST requests
    $postKeys = array_keys($_POST);
    $postKeysStr = !empty($postKeys) ? implode(', ', $postKeys) : 'EMPTY - Form validation may have failed';
    error_log("Document POST request - POST keys: {$postKeysStr}, FILES keys: " . implode(', ', array_keys($_FILES ?? [])));
    
    if (isset($_POST['add_document'])) {
        $title = Helper::sanitize($_POST['tieu_de'] ?? '');
        $visible = isset($_POST['is_visible']) ? 1 : 0;

        if ($title === '') {
            $errors[] = $lang['common']['required'];
        }

        if (!isset($_FILES['pdf_file']) || $_FILES['pdf_file']['error'] !== 0) {
            $errors[] = $lang['documents']['pdf_required'];
        }

        $pdfPath = '';
        $imagePath = '';

        if (empty($errors)) {
            $pdfUpload = Helper::uploadFile($_FILES['pdf_file'], $pdfDirectory, ['pdf']);
            if (!$pdfUpload['success']) {
                $errors[] = $pdfUpload['message'] ?? $lang['documents']['pdf_required'];
            } else {
                $pdfPath = 'documents/pdf/' . $pdfUpload['filename'];
            }
        }

        // Xử lý ảnh minh họa: ưu tiên upload file, nếu không có thì lấy từ URL
        if (empty($errors) && isset($_FILES['hinh_anh']) && $_FILES['hinh_anh']['error'] === 0) {
            $imageUpload = Helper::uploadFile($_FILES['hinh_anh'], $imageDirectory, ['jpg', 'jpeg', 'png']);
            if ($imageUpload['success']) {
                $imagePath = 'documents/images/' . $imageUpload['filename'];
                error_log("Document image uploaded successfully: {$imagePath}");
            } else {
                // Log lỗi upload nhưng không chặn việc lưu tài liệu (ảnh là optional)
                $uploadError = $imageUpload['message'] ?? 'Unknown error';
                error_log("Document image upload failed: {$uploadError}");
            }
        } elseif (isset($_FILES['hinh_anh']) && $_FILES['hinh_anh']['error'] !== 0) {
            // Log lỗi upload file
            $uploadErrorCode = $_FILES['hinh_anh']['error'];
            error_log("Document image upload error code: {$uploadErrorCode}");
        }
        
        // Nếu không upload file, kiểm tra URL ảnh
        if ($imagePath === '' && !empty($_POST['image_url'])) {
            $imageUrl = trim($_POST['image_url']);
            if ($imageUrl !== '') {
                // Nếu là URL đầy đủ, lưu nguyên
                if (preg_match('#^https?://#i', $imageUrl)) {
                    $imagePath = $imageUrl;
                } else {
                    // Nếu là đường dẫn tương đối, normalize
                    $imageUrl = ltrim($imageUrl, '/');
                    // Nếu đã có uploads/ ở đầu, giữ nguyên
                    if (strpos($imageUrl, 'uploads/') === 0) {
                        $imagePath = substr($imageUrl, strlen('uploads/'));
                    } elseif (strpos($imageUrl, 'public/uploads/') === 0) {
                        $imagePath = substr($imageUrl, strlen('public/uploads/'));
                    } else {
                        // Thêm vào uploads/ nếu chưa có
                        $imagePath = $imageUrl;
                    }
                }
            }
        }

        if (empty($errors)) {
            // Debug: Log giá trị trước khi lưu
            error_log("Document insert - title: '{$title}', imagePath: '{$imagePath}', pdfPath: '{$pdfPath}'");
            $stmt = $db->prepare('INSERT INTO tai_lieu (tieu_de, noi_dung, hinh_anh, hien_thi, user_id) VALUES (?, ?, ?, ?, ?)');
            $stmt->execute([$title, $pdfPath, $imagePath, $visible, $_SESSION['admin_id'] ?? null]);
            $success = $lang['documents']['success_add'];
        }
    }

    if (isset($_POST['update_document'])) {
        // Debug: Log POST data
        error_log("Document update POST - image_url: '" . ($_POST['image_url'] ?? 'NOT SET') . "', has_file: " . (isset($_FILES['hinh_anh']) ? 'YES' : 'NO'));
        
        $docId = (int)($_POST['document_id'] ?? 0);
        $title = Helper::sanitize($_POST['tieu_de'] ?? '');
        $visible = isset($_POST['is_visible']) ? 1 : 0;
        $currentPdf = Helper::sanitize($_POST['current_pdf'] ?? '');
        $currentImage = Helper::sanitize($_POST['current_image'] ?? '');

        if ($docId <= 0) {
            $errors[] = $lang['documents']['not_found'] ?? 'Tài liệu không tồn tại.';
        } elseif ($title === '') {
            $errors[] = $lang['common']['required'];
        } else {
            $recordStmt = $db->prepare('SELECT * FROM tai_lieu WHERE id = ?');
            $recordStmt->execute([$docId]);
            $existing = $recordStmt->fetch();
            if (!$existing) {
                $errors[] = $lang['documents']['not_found'] ?? 'Tài liệu không tồn tại.';
            } else {
                $pdfPath = $existing['noi_dung'] ?? '';
                if (isset($_FILES['pdf_file']) && $_FILES['pdf_file']['error'] === 0) {
                    $pdfUpload = Helper::uploadFile($_FILES['pdf_file'], $pdfDirectory, ['pdf']);
                    if (!$pdfUpload['success']) {
                        $errors[] = $pdfUpload['message'] ?? $lang['documents']['pdf_required'];
                    } else {
                        $pdfPath = 'documents/pdf/' . $pdfUpload['filename'];
                    }
                } elseif ($currentPdf !== '') {
                    $pdfPath = $currentPdf;
                } else {
                    $pdfPath = '';
                }

                $imagePath = $existing['hinh_anh'] ?? '';
                
                // Debug: Log trạng thái hiện tại
                error_log("Document update - existing hinh_anh: '" . $imagePath . "', currentImage: '" . $currentImage . "'");
                
                if (isset($_FILES['hinh_anh']) && $_FILES['hinh_anh']['error'] === 0) {
                    error_log("Document update - Uploading file");
                    $imageUpload = Helper::uploadFile($_FILES['hinh_anh'], $imageDirectory, ['jpg', 'jpeg', 'png']);
                    if ($imageUpload['success']) {
                        $imagePath = 'documents/images/' . $imageUpload['filename'];
                        error_log("Document update - File uploaded: {$imagePath}");
                    } else {
                        error_log("Document update - File upload failed: " . ($imageUpload['message'] ?? 'Unknown error'));
                    }
                } elseif (!empty($_POST['image_url'])) {
                    // Nếu không upload file, kiểm tra URL ảnh
                    error_log("Document update - Using image_url");
                    $imageUrl = trim($_POST['image_url']);
                    if ($imageUrl !== '') {
                        // Nếu là URL đầy đủ, lưu nguyên
                        if (preg_match('#^https?://#i', $imageUrl)) {
                            $imagePath = $imageUrl;
                            error_log("Document update - Full URL: {$imagePath}");
                        } else {
                            // Nếu là đường dẫn tương đối, normalize
                            $imageUrl = ltrim($imageUrl, '/');
                            // Nếu đã có uploads/ ở đầu, bỏ phần đó
                            if (strpos($imageUrl, 'uploads/') === 0) {
                                $imagePath = substr($imageUrl, strlen('uploads/'));
                            } elseif (strpos($imageUrl, 'public/uploads/') === 0) {
                                $imagePath = substr($imageUrl, strlen('public/uploads/'));
                            } else {
                                // Giữ nguyên nếu chưa có prefix
                                $imagePath = $imageUrl;
                            }
                            error_log("Document update - Relative path normalized: '{$imageUrl}' -> '{$imagePath}'");
                        }
                    } else {
                        error_log("Document update - image_url is empty after trim");
                    }
                } elseif ($currentImage !== '') {
                    $imagePath = $currentImage;
                    error_log("Document update - Keeping current image: {$imagePath}");
                } else {
                    $imagePath = '';
                    error_log("Document update - No image, setting to empty");
                }

                // Chỉ kiểm tra PDF required nếu không có PDF cũ và không upload PDF mới
                if (empty($errors) && $pdfPath === '' && $currentPdf === '') {
                    $errors[] = $lang['documents']['pdf_required'];
                }

                if (empty($errors)) {
                    // Debug: Log giá trị trước khi update
                    error_log("Document update - id: {$docId}, title: '{$title}', imagePath: '{$imagePath}', pdfPath: '{$pdfPath}', currentPdf: '{$currentPdf}'");
                    $updateStmt = $db->prepare('UPDATE tai_lieu SET tieu_de = ?, noi_dung = ?, hinh_anh = ?, hien_thi = ?, user_id = ? WHERE id = ?');
                    $updateStmt->execute([$title, $pdfPath, $imagePath, $visible, $_SESSION['admin_id'] ?? null, $docId]);
                    $success = $lang['documents']['success_update'];
                } else {
                    // Debug: Log lỗi validation
                    error_log("Document update - Validation errors: " . implode(', ', $errors));
                }
            }
        }
    }

    if (isset($_POST['delete_document'])) {
        $docId = (int)($_POST['doc_id'] ?? 0);
        if ($docId > 0) {
            $recordStmt = $db->prepare('SELECT * FROM tai_lieu WHERE id = ?');
            $recordStmt->execute([$docId]);
            $record = $recordStmt->fetch();
            if ($record) {
                $moveToTrash($record);
                $deleteStmt = $db->prepare('DELETE FROM tai_lieu WHERE id = ?');
                $deleteStmt->execute([$docId]);
                $success = $lang['documents']['success_delete'];
            }
        }
    }

    if (isset($_POST['delete_selected']) && !empty($_POST['selected_ids']) && is_array($_POST['selected_ids'])) {
        $deleted = 0;
        foreach ($_POST['selected_ids'] as $id) {
            $docId = (int)$id;
            if ($docId > 0) {
                $recordStmt = $db->prepare('SELECT * FROM tai_lieu WHERE id = ?');
                $recordStmt->execute([$docId]);
                $record = $recordStmt->fetch();
                if ($record) {
                    $moveToTrash($record);
                    $deleteStmt = $db->prepare('DELETE FROM tai_lieu WHERE id = ?');
                    $deleteStmt->execute([$docId]);
                    $deleted++;
                }
            }
        }
        if ($deleted > 0) {
            $success = str_replace('{count}', $deleted, $lang['documents']['success_delete_selected']);
        }
    }

}

$conditions = [];
$params = [];

if ($keyword !== '') {
    $conditions[] = 'tieu_de LIKE ?';
    $keywordParam = '%' . $keyword . '%';
    $params[] = $keywordParam;
}

if ($statusFilter !== 'all') {
    $conditions[] = 'hien_thi = ?';
    $params[] = $statusFilter === 'visible' ? 1 : 0;
}

if ($letter !== '' && in_array($letter, $letters, true)) {
    $conditions[] = 'tieu_de LIKE ?';
    $params[] = $letter . '%';
}

if ($fromDate !== '') {
    $conditions[] = 'DATE(ngay_dang) >= ?';
    $params[] = $fromDate;
}

if ($toDate !== '') {
    $conditions[] = 'DATE(ngay_dang) <= ?';
    $params[] = $toDate;
}

$query = 'SELECT * FROM tai_lieu';
if (!empty($conditions)) {
    $query .= ' WHERE ' . implode(' AND ', $conditions);
}
$query .= ' ORDER BY ngay_dang DESC, tieu_de ASC';

$stmt = $db->prepare($query);
$stmt->execute($params);
$documents = $stmt->fetchAll();
$totalDocuments = count($documents);
$isFilterActive = ($keyword !== '' || $statusFilter !== 'all' || $letter !== '' || $fromDate !== '' || $toDate !== '');
?>

<div class="page-header">
    <h2><?= $lang['documents']['title'] ?></h2>
    <div class="quick-actions">
        <button class="quick-actions-btn" type="button" onclick="toggleQuickActions(event, 'documentsActions')">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <line x1="4" y1="6" x2="20" y2="6"></line>
                <line x1="4" y1="12" x2="20" y2="12"></line>
                <line x1="4" y1="18" x2="14" y2="18"></line>
            </svg>
            <?= $lang['documents']['quick_actions'] ?>
        </button>
        <div class="quick-actions-menu" id="documentsActions">
            <button type="button" onclick="openAddDocumentModal()">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <line x1="12" y1="5" x2="12" y2="19"></line>
                    <line x1="5" y1="12" x2="19" y2="12"></line>
                </svg>
                <?= $lang['documents']['quick_add_single'] ?>
            </button>
            <button type="button" class="danger disabled" id="deleteSelectedDocuments" data-default="<?= $lang['documents']['quick_delete'] ?>" onclick="deleteSelectedDocuments()">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <polyline points="3 6 5 6 21 6"></polyline>
                    <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
                </svg>
                <?= $lang['documents']['quick_delete'] ?>
            </button>
        </div>
    </div>
</div>

<div class="filter-bar">
    <button type="button" class="filter-toggle <?= $isFilterActive ? 'active' : '' ?>" onclick="toggleFilter(event, 'documentsFilter')">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M3 4h18"></path>
            <path d="M8 8h8"></path>
            <path d="M10 12h4"></path>
            <path d="M12 16h0"></path>
        </svg>
        <?= $lang['documents']['filter_toggle'] ?>
    </button>
    <div class="filter-panel" id="documentsFilter" onclick="event.stopPropagation();">
        <form method="GET">
            <div class="form-group">
                <label><?= $lang['documents']['filter_toggle'] ?></label>
                <input type="text" name="search" value="<?= htmlspecialchars($keyword) ?>" placeholder="<?= $lang['documents']['search_placeholder'] ?>">
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label><?= $lang['documents']['status_filter'] ?></label>
                    <select name="status">
                        <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>><?= $lang['documents']['status_all'] ?></option>
                        <option value="visible" <?= $statusFilter === 'visible' ? 'selected' : '' ?>><?= $lang['documents']['status_visible'] ?></option>
                        <option value="hidden" <?= $statusFilter === 'hidden' ? 'selected' : '' ?>><?= $lang['documents']['status_hidden'] ?></option>
                    </select>
                </div>
                <div class="form-group">
                    <label><?= $lang['documents']['date_from'] ?></label>
                    <input type="date" name="from" value="<?= htmlspecialchars($fromDate) ?>">
                </div>
                <div class="form-group">
                    <label><?= $lang['documents']['date_to'] ?></label>
                    <input type="date" name="to" value="<?= htmlspecialchars($toDate) ?>">
                </div>
            </div>
                <div class="alphabet-filter">
                <button type="submit" name="letter" value="" class="<?= $letter === '' ? 'active' : '' ?>"><?= $lang['documents']['alphabet_all'] ?></button>
                <?php foreach ($letters as $char): ?>
                    <button type="submit" name="letter" value="<?= $char ?>" class="<?= $letter === $char ? 'active' : '' ?>"><?= $char ?></button>
                <?php endforeach; ?>
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary"><?= $lang['documents']['filter_apply'] ?></button>
                <a href="dashboard.php?p=<?= SecureAccess::encryptPage('documents') ?>" class="btn btn-secondary"><?= $lang['documents']['filter_reset'] ?></a>
            </div>
        </form>
    </div>
</div>

<?php if ($success): ?>
    <div class="alert alert-success"><?= $success ?></div>
<?php endif; ?>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger">
        <strong><?= $lang['documents']['errors_title'] ?></strong>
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
            <input type="checkbox" id="selectAllDocuments" onchange="toggleSelectAllDocuments(this)">
            <span><?= str_replace('{count}', $totalDocuments, $lang['documents']['select_all']) ?></span>
        </label>
    </div>
    <div class="card-body">
        <form method="POST" id="documentsBulkForm">
            <input type="hidden" name="delete_selected" value="1">
            <div class="table-responsive">
                <table class="data-table data-table-compact documents-table">
                    <thead>
                        <tr>
                            <th width="50"><input type="checkbox" disabled></th>
                            <th><?= $lang['documents']['title_field'] ?></th>
                            <th><?= $lang['documents']['image'] ?></th>
                            <th><?= $lang['documents']['pdf'] ?></th>
                            <th><?= $lang['documents']['date'] ?></th>
                            <th><?= $lang['documents']['visible'] ?></th>
                            <th><?= $lang['documents']['actions'] ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($documents)): ?>
                            <tr>
                                <td colspan="7" class="empty-state"><?= $lang['documents']['empty_state'] ?></td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($documents as $doc): ?>
                                <?php
                                    $coverUrl = '';
                                    $pdfUrl = '';
                                    // Xử lý hình ảnh minh họa
                                    if (!empty($doc['hinh_anh'])) {
                                        $rawImage = trim($doc['hinh_anh']);
                                        if ($rawImage !== '') {
                                            $coverUrl = $normalizeDocumentPath($rawImage);
                                            // Debug: Log để kiểm tra
                                            if ($coverUrl === '' || $coverUrl === null) {
                                                error_log("Document image normalize failed - raw: '{$rawImage}', doc_id: {$doc['id']}");
                                            }
                                        }
                                    } else {
                                        // Debug: Log nếu không có hinh_anh
                                        error_log("Document has no hinh_anh - doc_id: {$doc['id']}, title: '{$doc['tieu_de']}'");
                                    }
                                    // Xử lý PDF
                                    $rawPdf = $doc['file_pdf'] ?? $doc['noi_dung'] ?? '';
                                    if (!empty($rawPdf)) {
                                        $pdfUrl = $normalizeDocumentPath($rawPdf);
                                    }
                                ?>
                                <tr>
                                    <td>
                                        <input type="checkbox" name="selected_ids[]" value="<?= $doc['id'] ?>" class="documents-checkbox" onchange="updateDeleteButtonDocuments()">
                                    </td>
                                    <td>
                                        <div class="document-title">
                                            <strong><?= htmlspecialchars($doc['tieu_de']) ?></strong>
                                            <?php if ($pdfUrl): ?>
                                                <a href="<?= $pdfUrl ?>" target="_blank" class="document-download">
                                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                        <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                                                        <polyline points="7 10 12 15 17 10"></polyline>
                                                        <line x1="12" y1="15" x2="12" y2="3"></line>
                                                    </svg>
                                                    <?= $lang['documents']['pdf_button'] ?>
                                                </a>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td>
                                        <?php if ($coverUrl): ?>
                                            <div class="document-thumb">
                                                <img src="<?= htmlspecialchars($coverUrl) ?>" alt="<?= htmlspecialchars($doc['tieu_de']) ?>" onerror="this.parentElement.innerHTML='<span class=\'document-thumb placeholder\'>PDF</span>';">
                                            </div>
                                        <?php else: ?>
                                            <span class="document-thumb placeholder">PDF</span>
                                            <?php if (!empty($doc['hinh_anh'])): ?>
                                                <!-- Debug: Raw hinh_anh from DB: <?= htmlspecialchars($doc['hinh_anh']) ?> -->
                                                <!-- Debug: Normalized coverUrl: <?= htmlspecialchars($coverUrl) ?> -->
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="document-links">
                                            <?php if ($pdfUrl): ?>
                                                <a href="<?= $pdfUrl ?>" target="_blank" class="document-download">
                                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                        <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                                                        <polyline points="7 10 12 15 17 10"></polyline>
                                                        <line x1="12" y1="15" x2="12" y2="3"></line>
                                                    </svg>
                                                    <?= $lang['documents']['pdf_button'] ?>
                                                </a>
                                                <span class="document-file-name"><?= htmlspecialchars(basename(parse_url($pdfUrl, PHP_URL_PATH))) ?></span>
                                            <?php else: ?>
                                                <span class="document-placeholder"><?= $lang['documents']['pdf_missing'] ?></span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td><?= Helper::formatDate($doc['ngay_dang']) ?></td>
                                    <td>
                                        <span class="badge <?= $doc['hien_thi'] ? 'badge-success' : 'badge-danger' ?>"><?= $doc['hien_thi'] ? $lang['documents']['status_visible'] : $lang['documents']['status_hidden'] ?></span>
                                    </td>
                                    <td data-label="<?= $lang['documents']['actions'] ?>">
                                        <button
                                            type="button"
                                            class="btn-icon btn-edit"
                                            title="<?= $lang['documents']['edit'] ?>"
                                            onclick="openEditDocumentModal(this)"
                                            data-id="<?= $doc['id'] ?>"
                                            data-title="<?= htmlspecialchars($doc['tieu_de']) ?>"
                                            data-pdf="<?= htmlspecialchars($doc['noi_dung'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                            data-image="<?= htmlspecialchars($doc['hinh_anh'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                            data-visible="<?= $doc['hien_thi'] ? '1' : '0' ?>"
                                        >
                                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <path d="M12 20h9"></path>
                                                <path d="M16.5 3.5a2.121 2.121 0 1 1 3 3L7 19l-4 1 1-4 12.5-12.5z"></path>
                                            </svg>
                                        </button>
                                        <button type="button" class="btn-icon btn-delete" onclick="deleteSingleDocument(<?= $doc['id'] ?>)" title="<?= $lang['documents']['delete'] ?>">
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
    </div>
</div>

<form method="POST" id="deleteDocumentForm" style="display: none;">
    <input type="hidden" name="doc_id" id="deleteDocumentId">
    <input type="hidden" name="delete_document" value="1">
</form>

<div id="addDocumentModal" class="modal">
    <div class="modal-content modal-large" id="addDocumentModalContent">
        <div class="modal-header">
            <h3 id="documentModalTitle"><?= $lang['documents']['add_title'] ?></h3>
            <button class="modal-close" onclick="closeDocumentModal()">&times;</button>
        </div>
        <form method="POST" enctype="multipart/form-data" class="modal-body">
            <input type="hidden" name="document_id" id="documentIdInput" value="">
            <input type="hidden" name="current_pdf" id="documentCurrentPdfInput" value="">
            <input type="hidden" name="current_image" id="documentCurrentImageInput" value="">
            <div class="form-group">
                <label><?= $lang['documents']['title_field'] ?></label>
                <input type="text" name="tieu_de" id="documentTitleInput" required>
            </div>
            <div class="form-group">
                <label><?= $lang['documents']['content'] ?></label>
                <input type="file" name="pdf_file" id="documentPdfInput" accept="application/pdf">
                <small class="input-hint" id="documentPdfHint" style="display:none;"><?= $lang['documents']['keep_files_hint'] ?></small>
                <div class="current-file-preview" id="documentCurrentPdfWrapper" style="display:none;">
                    <span id="documentCurrentPdfName"></span>
                </div>
                <small class="input-hint" id="documentPdfRequired"><?= $lang['documents']['pdf_required'] ?></small>
            </div>
            <div class="form-group">
                <label><?= $lang['documents']['image'] ?></label>
                <div class="form-row" style="grid-template-columns: 1fr 1fr; gap: 1rem;">
                    <div>
                        <label style="font-size: 0.875rem; color: #64748b; margin-bottom: 0.5rem; display: block;">Upload ảnh</label>
                        <input type="file" name="hinh_anh" id="documentImageInput" accept="image/*">
                        <small class="input-hint" id="documentImageHint" style="display:none;"><?= $lang['documents']['keep_files_hint'] ?></small>
                        <div class="current-file-preview" id="documentCurrentImageWrapper" style="display:none;">
                            <span id="documentCurrentImageName"></span>
                        </div>
                    </div>
                    <div>
                        <label style="font-size: 0.875rem; color: #64748b; margin-bottom: 0.5rem; display: block;">Hoặc nhập URL ảnh</label>
                        <input type="text" name="image_url" id="documentImageUrlInput" placeholder="http://... hoặc đường dẫn tương đối">
                        <small class="input-hint">Nhập URL đầy đủ hoặc đường dẫn tương đối từ uploads/</small>
                    </div>
                </div>
            </div>
            <div class="form-group">
                <label><?= $lang['documents']['visible'] ?></label>
                <label class="checkbox-label">
                    <input type="checkbox" name="is_visible" id="documentVisibleInput" checked>
                    <span><?= $lang['documents']['status_visible'] ?></span>
                </label>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeDocumentModal()"><?= $lang['documents']['cancel'] ?></button>
                <button type="submit" name="add_document" id="documentSubmitBtn" class="btn btn-primary"><?= $lang['documents']['submit'] ?></button>
            </div>
        </form>
    </div>
</div>

<script>
function toggleSelectAllDocuments(source) {
    const checkboxes = document.querySelectorAll('.documents-checkbox');
    checkboxes.forEach(cb => {
        cb.checked = source.checked;
    });
    updateDeleteButtonDocuments();
}

function updateDeleteButtonDocuments() {
    const selected = document.querySelectorAll('.documents-checkbox:checked');
    const button = document.getElementById('deleteSelectedDocuments');
    if (!button) {
        return;
    }
    const defaultText = button.dataset.default;
    if (selected.length > 0) {
        button.classList.remove('disabled');
        button.innerHTML = `
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <polyline points="3 6 5 6 21 6"></polyline>
                <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
            </svg>
            ${defaultText} (${selected.length})`;
    } else {
        button.classList.add('disabled');
        button.innerHTML = `
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <polyline points="3 6 5 6 21 6"></polyline>
                <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
            </svg>
            ${defaultText}`;
    }
}

function deleteSelectedDocuments() {
    const button = document.getElementById('deleteSelectedDocuments');
    if (!button || button.classList.contains('disabled')) {
        return;
    }
    if (confirm('<?= $lang['documents']['confirm_delete_selected'] ?>')) {
        document.getElementById('documentsBulkForm').submit();
    }
}

function deleteSingleDocument(id) {
    if (confirm('<?= $lang['documents']['confirm_delete'] ?>')) {
        document.getElementById('deleteDocumentId').value = id;
        document.getElementById('deleteDocumentForm').submit();
    }
}

document.addEventListener('click', function () {
    document.querySelectorAll('.quick-actions-menu').forEach(menu => menu.classList.remove('active'));
    document.querySelectorAll('.filter-panel').forEach(panel => panel.classList.remove('active'));
});

const documentModal = document.getElementById('addDocumentModal');
const documentForm = document.querySelector('#addDocumentModal form');
const documentModalTitle = document.getElementById('documentModalTitle');
const documentSubmitBtn = document.getElementById('documentSubmitBtn');
const documentIdInput = document.getElementById('documentIdInput');
const documentTitleInput = document.getElementById('documentTitleInput');
const documentPdfInput = document.getElementById('documentPdfInput');
const documentImageInput = document.getElementById('documentImageInput');
const documentImageUrlInput = document.getElementById('documentImageUrlInput');
const documentCurrentPdfInput = document.getElementById('documentCurrentPdfInput');
const documentCurrentImageInput = document.getElementById('documentCurrentImageInput');
const documentVisibleInput = document.getElementById('documentVisibleInput');
const documentPdfHint = document.getElementById('documentPdfHint');
const documentImageHint = document.getElementById('documentImageHint');
const documentCurrentPdfWrapper = document.getElementById('documentCurrentPdfWrapper');
const documentCurrentPdfName = document.getElementById('documentCurrentPdfName');
const documentCurrentImageWrapper = document.getElementById('documentCurrentImageWrapper');
const documentCurrentImageName = document.getElementById('documentCurrentImageName');
const documentPdfRequired = document.getElementById('documentPdfRequired');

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

const documentLang = {
    addTitle: "<?= addslashes($lang['documents']['add_title']) ?>",
    editTitle: "<?= addslashes($lang['documents']['edit_title']) ?>",
    submitAdd: "<?= addslashes($lang['documents']['submit']) ?>",
    submitUpdate: "<?= addslashes($lang['documents']['submit_update']) ?>"
};

function updateDocumentFileInfo(wrapper, nameNode, value) {
    if (!wrapper || !nameNode) {
        return;
    }
    if (value) {
        wrapper.style.display = 'block';
        nameNode.textContent = value;
    } else {
        wrapper.style.display = 'none';
        nameNode.textContent = '';
    }
}

function toggleDocumentHints(isEditMode, hasExistingPdf) {
    if (documentPdfHint) {
        documentPdfHint.style.display = isEditMode ? 'block' : 'none';
    }
    if (documentImageHint) {
        documentImageHint.style.display = isEditMode ? 'block' : 'none';
    }
    if (documentPdfRequired) {
        documentPdfRequired.style.display = (!isEditMode || !hasExistingPdf) ? 'block' : 'none';
    }
}

function resetDocumentFormMode() {
    if (documentForm) {
        documentForm.reset();
    }
    if (documentModalTitle) {
        documentModalTitle.textContent = documentLang.addTitle;
    }
    if (documentSubmitBtn) {
        documentSubmitBtn.name = 'add_document';
        documentSubmitBtn.textContent = documentLang.submitAdd;
    }
    if (documentIdInput) {
        documentIdInput.value = '';
    }
    if (documentCurrentPdfInput) {
        documentCurrentPdfInput.value = '';
    }
    if (documentCurrentImageInput) {
        documentCurrentImageInput.value = '';
    }
    if (documentPdfInput) {
        documentPdfInput.value = '';
        documentPdfInput.required = false; // Tạm thời không required - sẽ validate ở server side
    }
    if (documentImageInput) {
        documentImageInput.value = '';
    }
    if (documentImageUrlInput) {
        documentImageUrlInput.value = '';
    }
    if (documentVisibleInput) {
        documentVisibleInput.checked = true;
    }
    toggleDocumentHints(false, false);
    updateDocumentFileInfo(documentCurrentPdfWrapper, documentCurrentPdfName, '');
    updateDocumentFileInfo(documentCurrentImageWrapper, documentCurrentImageName, '');
}

function openAddDocumentModal() {
    resetDocumentFormMode();
    ensureModalVisible('addDocumentModal');
}

function openEditDocumentModal(trigger) {
    if (!trigger) {
        return;
    }
    resetDocumentFormMode();
    const id = trigger.getAttribute('data-id') || '';
    const title = trigger.getAttribute('data-title') || '';
    const pdfPath = trigger.getAttribute('data-pdf') || '';
    const imagePath = trigger.getAttribute('data-image') || '';
    const visible = trigger.getAttribute('data-visible') === '1';
    
    // Debug: Log values
    console.log('Opening edit modal - id:', id, 'pdfPath:', pdfPath, 'imagePath:', imagePath);

    if (documentModalTitle) {
        documentModalTitle.textContent = documentLang.editTitle;
    }
    if (documentSubmitBtn) {
        documentSubmitBtn.name = 'update_document';
        documentSubmitBtn.textContent = documentLang.submitUpdate;
    }
    if (documentIdInput) {
        documentIdInput.value = id;
    }
    if (documentTitleInput) {
        documentTitleInput.value = title;
    }
    if (documentCurrentPdfInput) {
        documentCurrentPdfInput.value = pdfPath;
    }
    if (documentCurrentImageInput) {
        documentCurrentImageInput.value = imagePath;
    }
    if (documentPdfInput) {
        // Khi edit, nếu có PDF cũ thì không required
        if (pdfPath && pdfPath.trim() !== '') {
            documentPdfInput.required = false;
            console.log('Edit mode - PDF input NOT required, pdfPath:', pdfPath);
        } else {
            documentPdfInput.required = false; // Tạm thời không required để form có thể submit
            console.log('Edit mode - PDF input required set to false (no pdfPath)');
        }
        documentPdfInput.value = '';
    }
    if (documentImageInput) {
        documentImageInput.value = '';
    }
    if (documentImageUrlInput) {
        // Điền URL ảnh vào field nếu có
        if (imagePath) {
            // Nếu là URL đầy đủ, điền nguyên
            if (imagePath.match(/^https?:\/\//i)) {
                documentImageUrlInput.value = imagePath;
            } else {
                // Nếu là đường dẫn tương đối, thêm uploads/ nếu cần
                let urlValue = imagePath;
                if (!urlValue.startsWith('uploads/') && !urlValue.startsWith('public/uploads/')) {
                    urlValue = 'uploads/' + urlValue;
                }
                documentImageUrlInput.value = urlValue;
            }
        } else {
            documentImageUrlInput.value = '';
        }
    }
    if (documentVisibleInput) {
        documentVisibleInput.checked = visible;
    }
    toggleDocumentHints(true, Boolean(pdfPath));
    updateDocumentFileInfo(documentCurrentPdfWrapper, documentCurrentPdfName, pdfPath);
    updateDocumentFileInfo(documentCurrentImageWrapper, documentCurrentImageName, imagePath);
    ensureModalVisible('addDocumentModal');
}

function closeDocumentModal() {
    ensureModalHidden('addDocumentModal');
    resetDocumentFormMode();
}

if (documentModal) {
    documentModal.addEventListener('click', function (event) {
        if (event.target === documentModal) {
            closeDocumentModal();
        }
    });
}

window.openAddDocumentModal = openAddDocumentModal;
window.openEditDocumentModal = openEditDocumentModal;
window.closeDocumentModal = closeDocumentModal;

// Debug: Thêm event listener để log form submit
if (documentForm) {
    documentForm.addEventListener('submit', function(e) {
        const formData = new FormData(documentForm);
        const postData = {};
        for (let [key, value] of formData.entries()) {
            postData[key] = value instanceof File ? 'FILE: ' + value.name : value;
        }
        console.log('Form submitting - POST data:', postData);
        console.log('Submit button name:', documentSubmitBtn ? documentSubmitBtn.name : 'NOT FOUND');
        console.log('PDF input required:', documentPdfInput ? documentPdfInput.required : 'NOT FOUND');
        console.log('PDF input value:', documentPdfInput ? (documentPdfInput.files.length > 0 ? 'FILE: ' + documentPdfInput.files[0].name : 'EMPTY') : 'NOT FOUND');
    });
}

resetDocumentFormMode();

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
</script>

