<?php
require_once ROOT_PATH . 'core/PushNotification.php';

$db = Database::getInstance()->getConnection();

$errors = [];
$success = null;

$letters = range('A', 'Z');
$keyword = trim($_GET['search'] ?? '');
$statusFilter = $_GET['status'] ?? 'all';
$letter = strtoupper($_GET['letter'] ?? '');
$fromDate = $_GET['from'] ?? '';
$toDate = $_GET['to'] ?? '';

$moveToTrash = function ($record) use ($db) {
    $stmt = $db->prepare('INSERT INTO thungrac (table_name, deleted_data) VALUES (?, ?)');
    $stmt->execute(['tintuc', json_encode($record, JSON_UNESCAPED_UNICODE)]);
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_news'])) {
        $title = Helper::sanitize($_POST['title'] ?? '');
        $content = Helper::sanitize($_POST['content'] ?? '');
        $visible = isset($_POST['is_visible']) ? 1 : 0;

        if ($title === '' || $content === '') {
            $errors[] = $lang['common']['required'];
        } else {
            $imagePath = '';
            if (isset($_FILES['image']) && $_FILES['image']['error'] === 0) {
                $upload = Helper::uploadFile($_FILES['image'], UPLOAD_PATH, ['jpg', 'jpeg', 'png']);
                if ($upload['success']) {
                    $imagePath = $upload['filename'];
                }
            }

            $stmt = $db->prepare('INSERT INTO tintuc (title, content, image, is_visible, user_id) VALUES (?, ?, ?, ?, ?)');
            $stmt->execute([$title, $content, $imagePath, $visible, $_SESSION['admin_id'] ?? null]);
            $success = $lang['news']['success_add'];

            if ($visible) {
                $newsId = (int)$db->lastInsertId();
                PushNotification::notifyAll(
                    'Tin tức mới',
                    $title,
                    [
                        'type' => 'news',
                        'news_id' => $newsId,
                    ]
                );
            }
        }
    }

    if (isset($_POST['update_news'])) {
        $newsId = (int)($_POST['news_id'] ?? 0);
        $title = Helper::sanitize($_POST['title'] ?? '');
        $content = Helper::sanitize($_POST['content'] ?? '');
        $visible = isset($_POST['is_visible']) ? 1 : 0;
        $currentImage = Helper::sanitize($_POST['current_image'] ?? '');

        if ($newsId <= 0) {
            $errors[] = $lang['news']['not_found'] ?? 'Tin tức không tồn tại.';
        } elseif ($title === '' || $content === '') {
            $errors[] = $lang['common']['required'];
        } else {
            $recordStmt = $db->prepare('SELECT * FROM tintuc WHERE id = ?');
            $recordStmt->execute([$newsId]);
            $existing = $recordStmt->fetch();
            if (!$existing) {
                $errors[] = $lang['news']['not_found'] ?? 'Tin tức không tồn tại.';
            } else {
                $imagePath = $existing['image'] ?? '';
                if (isset($_FILES['image']) && $_FILES['image']['error'] === 0) {
                    $upload = Helper::uploadFile($_FILES['image'], UPLOAD_PATH, ['jpg', 'jpeg', 'png']);
                    if ($upload['success']) {
                        $imagePath = $upload['filename'];
                    }
                } elseif ($currentImage !== '') {
                    $imagePath = $currentImage;
                } else {
                    $imagePath = '';
                }

                $updateStmt = $db->prepare('UPDATE tintuc SET title = ?, content = ?, image = ?, is_visible = ?, user_id = ? WHERE id = ?');
                $updateStmt->execute([$title, $content, $imagePath, $visible, $_SESSION['admin_id'] ?? null, $newsId]);
                $success = $lang['news']['success_update'];
            }
        }
    }

    if (isset($_POST['delete_news'])) {
        $newsId = (int)($_POST['news_id'] ?? 0);
        if ($newsId > 0) {
            $recordStmt = $db->prepare('SELECT * FROM tintuc WHERE id = ?');
            $recordStmt->execute([$newsId]);
            $record = $recordStmt->fetch();
            if ($record) {
                $moveToTrash($record);
                $deleteStmt = $db->prepare('DELETE FROM tintuc WHERE id = ?');
                $deleteStmt->execute([$newsId]);
                $success = $lang['news']['success_delete'];
            }
        }
    }

    if (isset($_POST['delete_selected']) && !empty($_POST['selected_ids']) && is_array($_POST['selected_ids'])) {
        $deleted = 0;
        foreach ($_POST['selected_ids'] as $id) {
            $newsId = (int)$id;
            if ($newsId > 0) {
                $recordStmt = $db->prepare('SELECT * FROM tintuc WHERE id = ?');
                $recordStmt->execute([$newsId]);
                $record = $recordStmt->fetch();
                if ($record) {
                    $moveToTrash($record);
                    $deleteStmt = $db->prepare('DELETE FROM tintuc WHERE id = ?');
                    $deleteStmt->execute([$newsId]);
                    $deleted++;
                }
            }
        }
        if ($deleted > 0) {
            $success = str_replace('{count}', $deleted, $lang['news']['success_delete_selected']);
        }
    }

}

$conditions = [];
$params = [];

if ($keyword !== '') {
    $conditions[] = '(title LIKE ? OR content LIKE ?)';
    $keywordParam = '%' . $keyword . '%';
    $params[] = $keywordParam;
    $params[] = $keywordParam;
}

if ($statusFilter !== 'all') {
    $conditions[] = 'is_visible = ?';
    $params[] = $statusFilter === 'visible' ? 1 : 0;
}

if ($letter !== '' && in_array($letter, $letters, true)) {
    $conditions[] = 'title LIKE ?';
    $params[] = $letter . '%';
}

if ($fromDate !== '') {
    $conditions[] = 'DATE(upload_date) >= ?';
    $params[] = $fromDate;
}

if ($toDate !== '') {
    $conditions[] = 'DATE(upload_date) <= ?';
    $params[] = $toDate;
}

// Phân trang
$perPage = 20;
$currentPage = max(1, (int)($_GET['page'] ?? 1));
$offset = ($currentPage - 1) * $perPage;

try {
    // Đếm tổng số bản ghi
    $countQuery = 'SELECT COUNT(*) FROM tintuc';
    if (!empty($conditions)) {
        $countQuery .= ' WHERE ' . implode(' AND ', $conditions);
    }
    $countStmt = $db->prepare($countQuery);
    $countStmt->execute($params);
    $totalNews = (int)$countStmt->fetchColumn();
    
    // Lấy dữ liệu có phân trang
    $query = 'SELECT * FROM tintuc';
    if (!empty($conditions)) {
        $query .= ' WHERE ' . implode(' AND ', $conditions);
    }
    $query .= ' ORDER BY id DESC';
    $query .= ' LIMIT ? OFFSET ?';
    
    $params[] = $perPage;
    $params[] = $offset;
    
    $stmt = $db->prepare($query);
    $stmt->execute($params);
    $newsItems = $stmt->fetchAll();
    
    // Tính số trang
    $totalPages = max(1, ceil($totalNews / $perPage));
} catch (\Exception $e) {
    error_log('Error fetching news: ' . $e->getMessage());
    $newsItems = [];
    $totalNews = 0;
    $totalPages = 1;
    $currentPage = 1;
    if (!isset($errors) || !is_array($errors)) {
        $errors = [];
    }
    $errors[] = 'Lỗi khi tải danh sách tin tức: ' . $e->getMessage();
}
$isFilterActive = ($keyword !== '' || $statusFilter !== 'all' || $letter !== '' || $fromDate !== '' || $toDate !== '');
?>

<div class="page-header">
    <h2><?= $lang['news']['title'] ?></h2>
    <div class="quick-actions">
        <button class="quick-actions-btn" type="button" onclick="toggleQuickActions(event, 'newsActions')">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <line x1="4" y1="6" x2="20" y2="6"></line>
                <line x1="4" y1="12" x2="20" y2="12"></line>
                <line x1="4" y1="18" x2="14" y2="18"></line>
            </svg>
            <?= $lang['news']['quick_actions'] ?>
        </button>
        <div class="quick-actions-menu" id="newsActions">
            <button type="button" onclick="openAddNewsModal()">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <line x1="12" y1="5" x2="12" y2="19"></line>
                    <line x1="5" y1="12" x2="19" y2="12"></line>
                </svg>
                <?= $lang['news']['quick_add_single'] ?>
            </button>
            <button type="button" class="danger disabled" id="deleteSelectedNews" data-default="<?= $lang['news']['quick_delete'] ?>" onclick="deleteSelectedNews()">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <polyline points="3 6 5 6 21 6"></polyline>
                    <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
                </svg>
                <?= $lang['news']['quick_delete'] ?>
            </button>
        </div>
    </div>
</div>

<div class="filter-bar">
    <button type="button" class="filter-toggle <?= $isFilterActive ? 'active' : '' ?>" onclick="toggleFilter(event, 'newsFilter')">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M3 4h18"></path>
            <path d="M8 8h8"></path>
            <path d="M10 12h4"></path>
            <path d="M12 16h0"></path>
        </svg>
        <?= $lang['news']['filter_toggle'] ?>
    </button>
    <div class="filter-panel" id="newsFilter" onclick="event.stopPropagation();">
        <form method="GET">
            <div class="form-group">
                <label><?= $lang['news']['filter_toggle'] ?></label>
                <input type="text" name="search" value="<?= htmlspecialchars($keyword) ?>" placeholder="<?= $lang['news']['search_placeholder'] ?>">
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label><?= $lang['news']['status_filter'] ?></label>
                    <select name="status">
                        <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>><?= $lang['news']['status_all'] ?></option>
                        <option value="visible" <?= $statusFilter === 'visible' ? 'selected' : '' ?>><?= $lang['news']['status_visible'] ?></option>
                        <option value="hidden" <?= $statusFilter === 'hidden' ? 'selected' : '' ?>><?= $lang['news']['status_hidden'] ?></option>
                    </select>
                </div>
                <div class="form-group">
                    <label><?= $lang['news']['date_from'] ?></label>
                    <input type="date" name="from" value="<?= htmlspecialchars($fromDate) ?>">
                </div>
                <div class="form-group">
                    <label><?= $lang['news']['date_to'] ?></label>
                    <input type="date" name="to" value="<?= htmlspecialchars($toDate) ?>">
                </div>
            </div>
            <div class="alphabet-filter">
                <button type="submit" name="letter" value="" class="<?= $letter === '' ? 'active' : '' ?>"><?= $lang['news']['alphabet_all'] ?></button>
                <?php foreach ($letters as $char): ?>
                    <button type="submit" name="letter" value="<?= $char ?>" class="<?= $letter === $char ? 'active' : '' ?>"><?= $char ?></button>
                <?php endforeach; ?>
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary"><?= $lang['news']['filter_apply'] ?></button>
                <a href="dashboard.php?p=<?= SecureAccess::encryptPage('news') ?>" class="btn btn-secondary"><?= $lang['news']['filter_reset'] ?></a>
            </div>
        </form>
    </div>
</div>

<?php if ($success): ?>
    <div class="alert alert-success"><?= $success ?></div>
<?php endif; ?>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger">
        <strong><?= $lang['news']['errors_title'] ?></strong>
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
            <input type="checkbox" id="selectAllNews" onchange="toggleSelectAllNews(this)">
            <span><?= str_replace('{count}', $totalNews, $lang['news']['select_all']) ?></span>
        </label>
    </div>
    <div class="card-body">
        <form method="POST" id="newsBulkForm">
            <input type="hidden" name="delete_selected" value="1">
            <div class="table-responsive">
                <table class="data-table data-table-compact">
                    <thead>
                        <tr>
                            <th width="50"><input type="checkbox" disabled></th>
                            <th><?= $lang['news']['image'] ?></th>
                            <th><?= $lang['news']['title_field'] ?></th>
                            <th><?= $lang['news']['date'] ?></th>
                            <th><?= $lang['news']['visible'] ?></th>
                            <th><?= $lang['news']['actions'] ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($newsItems)): ?>
                            <tr>
                                <td colspan="6" class="empty-state"><?= $lang['news']['empty_state'] ?></td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($newsItems as $item): ?>
                                <tr>
                                    <td>
                                        <input type="checkbox" name="selected_ids[]" value="<?= $item['id'] ?>" class="news-checkbox" onchange="updateDeleteButtonNews()">
                                    </td>
                                    <td data-label="<?= $lang['news']['image'] ?>">
                                        <?php if (!empty($item['image'])): ?>
                                            <img src="<?= rtrim(BASE_URL, '/') . '/public/uploads/' . ltrim($item['image'], '/') ?>"
                                                 alt="<?= htmlspecialchars($item['title'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                 class="table-avatar">
                                        <?php else: ?>
                                            <div class="table-avatar-placeholder"><?= strtoupper(mb_substr($item['title'] ?? '', 0, 1, 'UTF-8')) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= htmlspecialchars($item['title']) ?></td>
                                    <td><?= Helper::formatDate($item['upload_date']) ?></td>
                                    <td>
                                        <span class="badge <?= $item['is_visible'] ? 'badge-success' : 'badge-danger' ?>"><?= $item['is_visible'] ? $lang['news']['status_visible'] : $lang['news']['status_hidden'] ?></span>
                                    </td>
                                    <td data-label="<?= $lang['news']['actions'] ?>">
                                        <button
                                            type="button"
                                            class="btn-icon btn-edit"
                                            title="<?= $lang['news']['edit'] ?>"
                                            onclick="openEditNewsModal(this)"
                                            data-id="<?= $item['id'] ?>"
                                            data-title="<?= htmlspecialchars($item['title']) ?>"
                                            data-content="<?= htmlspecialchars(base64_encode($item['content'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                            data-visible="<?= $item['is_visible'] ? '1' : '0' ?>"
                                            data-image="<?= htmlspecialchars($item['image'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                        >
                                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <path d="M12 20h9"></path>
                                                <path d="M16.5 3.5a2.121 2.121 0 1 1 3 3L7 19l-4 1 1-4 12.5-12.5z"></path>
                                            </svg>
                                        </button>
                                        <button type="button" class="btn-icon btn-delete" onclick="deleteSingleNews(<?= $item['id'] ?>)" title="<?= $lang['news']['delete'] ?>">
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
                    $baseUrl = 'dashboard.php?p=' . SecureAccess::encryptPage('news');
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
                (Tổng: <strong><?= number_format($totalNews) ?></strong> tin tức)
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<form method="POST" id="deleteNewsForm" style="display: none;">
    <input type="hidden" name="news_id" id="deleteNewsId">
    <input type="hidden" name="delete_news" value="1">
</form>

<div id="addNewsModal" class="modal">
    <div class="modal-content modal-large" id="addNewsModalContent">
        <div class="modal-header">
            <h3 id="newsModalTitle"><?= $lang['news']['add_title'] ?></h3>
            <button class="modal-close" onclick="closeNewsModal()">&times;</button>
        </div>
        <form method="POST" enctype="multipart/form-data" class="modal-body">
            <input type="hidden" name="news_id" id="newsIdInput" value="">
            <input type="hidden" name="current_image" id="newsCurrentImageInput" value="">
            <div class="form-group">
                <label><?= $lang['news']['title_field'] ?></label>
                <input type="text" name="title" id="newsTitleInput" required>
            </div>
            <div class="form-group">
                <div class="label-inline">
                    <label><?= $lang['news']['content'] ?></label>
                    <button type="button" class="ai-helper-btn" onclick="showModal('aiSupportModal')">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M4 4h16M4 12h16M4 20h16" />
                        </svg>
                        AI hỗ trợ
                    </button>
                </div>
                <div class="editor-toolbar" id="newsToolbar">
                    <select id="newsFont">
                        <option value="Times New Roman">Times New Roman</option>
                        <option value="Arial">Arial</option>
                        <option value="Tahoma">Tahoma</option>
                        <option value="Verdana">Verdana</option>
                        <option value="Georgia">Georgia</option>
                    </select>
                    <select id="newsSize">
                        <option value="1">10</option>
                        <option value="2">12</option>
                        <option value="3" selected>14</option>
                        <option value="4">18</option>
                        <option value="5">24</option>
                    </select>
                    <button type="button" class="editor-button" data-command="bold">B</button>
                    <button type="button" class="editor-button" data-command="italic">I</button>
                    <button type="button" class="editor-button" data-command="underline">U</button>
                    <button type="button" class="editor-button" data-command="strikeThrough">S</button>
                    <button type="button" class="editor-button" data-command="justifyLeft">
                        <svg viewBox="0 0 24 24"><path d="M4 6h16M4 10h10M4 14h16M4 18h10" fill="none" stroke="currentColor" stroke-width="2"/></svg>
                    </button>
                    <button type="button" class="editor-button" data-command="justifyCenter">
                        <svg viewBox="0 0 24 24"><path d="M6 6h12M4 10h16M6 14h12M4 18h16" fill="none" stroke="currentColor" stroke-width="2"/></svg>
                    </button>
                    <button type="button" class="editor-button" data-command="justifyRight">
                        <svg viewBox="0 0 24 24"><path d="M4 6h16M8 10h12M4 14h16M8 18h12" fill="none" stroke="currentColor" stroke-width="2"/></svg>
                    </button>
                    <button type="button" class="editor-button" data-command="justifyFull">
                        <svg viewBox="0 0 24 24"><path d="M4 6h16M4 10h16M4 14h16M4 18h16" fill="none" stroke="currentColor" stroke-width="2"/></svg>
                    </button>
                    <button type="button" class="editor-button" data-command="insertUnorderedList">
                        <svg viewBox="0 0 24 24"><path d="M7 6h13M7 12h13M7 18h13" fill="none" stroke="currentColor" stroke-width="2"/><circle cx="4" cy="6" r="1.5"/><circle cx="4" cy="12" r="1.5"/><circle cx="4" cy="18" r="1.5"/></svg>
                    </button>
                    <button type="button" class="editor-button" data-command="insertOrderedList">
                        <svg viewBox="0 0 24 24"><path d="M7 6h13M7 12h13M7 18h13" fill="none" stroke="currentColor" stroke-width="2"/><path d="M4 5.5v3M3 5.5h2M3 8.5h2M3 11.5h2l-2 2h2M3 16.5h2l-2 2h2" fill="none" stroke="currentColor" stroke-width="1.6"/></svg>
                    </button>
                    <input type="color" id="newsColor">
                    <input type="color" id="newsHighlight">
                    <span class="editor-divider"></span>
                    <button type="button" class="editor-button" id="insertTableBtn">
                        <svg viewBox="0 0 24 24"><path d="M3 3h18v18H3z" fill="none" stroke="currentColor" stroke-width="2"/><path d="M3 9h18M3 15h18M9 3v18M15 3v18" fill="none" stroke="currentColor" stroke-width="2"/></svg>
                    </button>
                </div>
                <div class="rich-editor" id="newsEditor" contenteditable="true" data-placeholder="<?= $lang['news']['editor_placeholder'] ?>"></div>
                <textarea name="content" id="newsContentInput" style="display:none;"></textarea>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label><?= $lang['news']['image'] ?></label>
                    <input type="file" name="image" id="newsImageInput" accept="image/*">
                    <small class="input-hint" id="newsImageHint" style="display:none;"><?= $lang['news']['keep_image_hint'] ?></small>
                    <div class="current-file-preview" id="newsCurrentImageWrapper" style="display:none;">
                        <span id="newsCurrentImageName"></span>
                    </div>
                </div>
                <div class="form-group">
                    <label><?= $lang['news']['visible'] ?></label>
                    <label class="checkbox-label">
                        <input type="checkbox" name="is_visible" id="newsVisibleInput" checked>
                        <span><?= $lang['news']['status_visible'] ?></span>
                    </label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeNewsModal()"><?= $lang['news']['cancel'] ?></button>
                <button type="submit" name="add_news" id="newsSubmitBtn" class="btn btn-primary"><?= $lang['news']['submit'] ?></button>
            </div>
        </form>
    </div>
</div>

<div id="aiSupportModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3><?= $lang['news']['ai_title'] ?></h3>
            <button class="modal-close" onclick="closeModal('aiSupportModal')">&times;</button>
        </div>
        <div class="modal-body">
            <p class="ai-description"><?= $lang['news']['ai_description'] ?></p>
            <div class="ai-chat" id="aiChat"></div>
            <div class="ai-compose">
                <textarea id="aiPrompt" placeholder="<?= $lang['news']['ai_placeholder'] ?>"></textarea>
                <div class="ai-actions">
                    <label class="ai-upload">
                        <input type="file" id="aiFile" accept="image/*" hidden>
                        <svg viewBox="0 0 24 24"><path d="M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2" fill="none" stroke="currentColor" stroke-width="2"/><polyline points="7 9 12 4 17 9" fill="none" stroke="currentColor" stroke-width="2"/><line x1="12" y1="4" x2="12" y2="16" fill="none" stroke="currentColor" stroke-width="2"/></svg>
                        <?= $lang['news']['ai_upload'] ?>
                    </label>
                    <button type="button" class="ai-send" id="aiSend">
                        <svg viewBox="0 0 24 24"><path d="M4 4l16 8-16 8 4-8z" fill="currentColor"/></svg>
                        <?= $lang['news']['ai_send'] ?>
                    </button>
                </div>
            </div>
            <div class="ai-preview" id="aiPreview"></div>
            <div class="ai-response" id="aiResponsePreview"></div>
        </div>
    </div>
</div>

<script>
function toggleSelectAllNews(source) {
    const checkboxes = document.querySelectorAll('.news-checkbox');
    checkboxes.forEach(cb => {
        cb.checked = source.checked;
    });
    updateDeleteButtonNews();
}

function updateDeleteButtonNews() {
    const selected = document.querySelectorAll('.news-checkbox:checked');
    const button = document.getElementById('deleteSelectedNews');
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

function deleteSelectedNews() {
    const button = document.getElementById('deleteSelectedNews');
    if (!button || button.classList.contains('disabled')) {
        return;
    }
    if (confirm('<?= $lang['news']['confirm_delete_selected'] ?>')) {
        document.getElementById('newsBulkForm').submit();
    }
}

function deleteSingleNews(id) {
    if (confirm('<?= $lang['news']['confirm_delete'] ?>')) {
        document.getElementById('deleteNewsId').value = id;
        document.getElementById('deleteNewsForm').submit();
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

const newsEditor = document.getElementById('newsEditor');
const newsContentInput = document.getElementById('newsContentInput');
const newsModal = document.getElementById('addNewsModal');
const newsModalTitle = document.getElementById('newsModalTitle');
const newsForm = document.querySelector('#addNewsModal form');
const newsSubmitBtn = document.getElementById('newsSubmitBtn');
const newsIdInput = document.getElementById('newsIdInput');
const newsCurrentImageInput = document.getElementById('newsCurrentImageInput');
const newsTitleInput = document.getElementById('newsTitleInput');
const newsImageInput = document.getElementById('newsImageInput');
const newsImageHint = document.getElementById('newsImageHint');
const newsCurrentImageWrapper = document.getElementById('newsCurrentImageWrapper');
const newsCurrentImageName = document.getElementById('newsCurrentImageName');
const newsVisibleInput = document.getElementById('newsVisibleInput');
const newsToolbar = document.getElementById('newsToolbar');
const newsFont = document.getElementById('newsFont');
const newsSize = document.getElementById('newsSize');
const newsColor = document.getElementById('newsColor');
const newsHighlight = document.getElementById('newsHighlight');
const insertTableBtn = document.getElementById('insertTableBtn');
const newsLang = {
    addTitle: "<?= addslashes($lang['news']['add_title']) ?>",
    editTitle: "<?= addslashes($lang['news']['edit_title']) ?>",
    submitAdd: "<?= addslashes($lang['news']['submit']) ?>",
    submitUpdate: "<?= addslashes($lang['news']['submit_update']) ?>"
};

function decodeBase64Unicode(value) {
    if (!value) {
        return '';
    }
    try {
        const decoded = atob(value);
        const escaped = decoded.split('').map(char => {
            const hex = char.charCodeAt(0).toString(16).padStart(2, '0');
            return `%${hex}`;
        }).join('');
        return decodeURIComponent(escaped);
    } catch (error) {
        return '';
    }
}

function setNewsEditorContent(html) {
    if (!newsEditor || !newsContentInput) {
        return;
    }
    newsEditor.innerHTML = html || '';
    newsContentInput.value = (html || '').trim();
    newsEditor.classList.remove('editor-error');
}

function updateNewsImageInfo(imagePath) {
    if (!newsCurrentImageWrapper || !newsCurrentImageName) {
        return;
    }
    if (imagePath) {
        newsCurrentImageWrapper.style.display = 'block';
        newsCurrentImageName.textContent = imagePath;
        if (newsImageHint) {
            newsImageHint.style.display = 'block';
        }
    } else {
        newsCurrentImageWrapper.style.display = 'none';
        newsCurrentImageName.textContent = '';
        if (newsImageHint) {
            newsImageHint.style.display = 'none';
        }
    }
}

function resetNewsFormMode() {
    if (newsForm) {
        newsForm.reset();
    }
    if (newsSubmitBtn) {
        newsSubmitBtn.name = 'add_news';
        newsSubmitBtn.textContent = newsLang.submitAdd;
    }
    if (newsModalTitle) {
        newsModalTitle.textContent = newsLang.addTitle;
    }
    if (newsIdInput) {
        newsIdInput.value = '';
    }
    if (newsCurrentImageInput) {
        newsCurrentImageInput.value = '';
    }
    setNewsEditorContent('');
    updateNewsImageInfo('');
    if (newsVisibleInput) {
        newsVisibleInput.checked = true;
    }
}

function ensureModalVisible(modalId) {
    if (typeof showModal === 'function') {
        showModal(modalId);
    } else {
        const modal = document.getElementById(modalId);
        if (modal) {
            modal.classList.add('active');
        }
    }
}

function ensureModalHidden(modalId) {
    if (typeof closeModal === 'function') {
        closeModal(modalId);
    } else {
        const modal = document.getElementById(modalId);
        if (modal) {
            modal.classList.remove('active');
        }
    }
}

function openAddNewsModal() {
    resetNewsFormMode();
    ensureModalVisible('addNewsModal');
}

function openEditNewsModal(trigger) {
    if (!trigger) {
        return;
    }
    resetNewsFormMode();
    const id = trigger.getAttribute('data-id') || '';
    const title = trigger.getAttribute('data-title') || '';
    const contentEncoded = trigger.getAttribute('data-content') || '';
    const visible = trigger.getAttribute('data-visible') === '1';
    const imagePath = trigger.getAttribute('data-image') || '';

    if (newsModalTitle) {
        newsModalTitle.textContent = newsLang.editTitle;
    }
    if (newsSubmitBtn) {
        newsSubmitBtn.name = 'update_news';
        newsSubmitBtn.textContent = newsLang.submitUpdate;
    }
    if (newsIdInput) {
        newsIdInput.value = id;
    }
    if (newsTitleInput) {
        newsTitleInput.value = title;
    }
    setNewsEditorContent(decodeBase64Unicode(contentEncoded));
    if (newsVisibleInput) {
        newsVisibleInput.checked = visible;
    }
    if (newsCurrentImageInput) {
        newsCurrentImageInput.value = imagePath;
    }
    updateNewsImageInfo(imagePath);
    ensureModalVisible('addNewsModal');
}

function closeNewsModal() {
    ensureModalHidden('addNewsModal');
    resetNewsFormMode();
}

if (newsModal) {
    newsModal.addEventListener('click', function (event) {
        if (event.target === newsModal) {
            closeNewsModal();
        }
    });
}

window.openAddNewsModal = openAddNewsModal;
window.openEditNewsModal = openEditNewsModal;
window.closeNewsModal = closeNewsModal;
resetNewsFormMode();
if (newsToolbar && newsEditor) {
    newsToolbar.addEventListener('click', function (e) {
        const btn = e.target.closest('.editor-button');
        if (!btn) {
            return;
        }
        document.execCommand(btn.dataset.command, false, null);
        newsEditor.focus();
    });
}
if (newsFont && newsEditor) {
    newsFont.addEventListener('change', function () {
        document.execCommand('fontName', false, this.value);
        newsEditor.focus();
    });
}
if (newsSize && newsEditor) {
    newsSize.addEventListener('change', function () {
        document.execCommand('fontSize', false, this.value);
        newsEditor.focus();
    });
}
if (newsColor && newsEditor) {
    newsColor.addEventListener('change', function () {
        document.execCommand('foreColor', false, this.value);
        newsEditor.focus();
    });
}
if (newsHighlight && newsEditor) {
    newsHighlight.addEventListener('change', function () {
        document.execCommand('hiliteColor', false, this.value);
        newsEditor.focus();
    });
}
if (insertTableBtn && newsEditor) {
    insertTableBtn.addEventListener('click', function () {
        const rows = prompt('Nhập số hàng (1-10):', '2');
        const cols = prompt('Nhập số cột (1-6):', '2');
        const r = Math.min(Math.max(parseInt(rows, 10) || 0, 1), 10);
        const c = Math.min(Math.max(parseInt(cols, 10) || 0, 1), 6);
        let html = '<table style="width: 100%; border-collapse: collapse;" border="1">';
        for (let i = 0; i < r; i++) {
            html += '<tr>';
            for (let j = 0; j < c; j++) {
                html += '<td style="padding: 0.5rem;">&nbsp;</td>';
            }
            html += '</tr>';
        }
        html += '</table>';
        document.execCommand('insertHTML', false, html);
        newsEditor.focus();
    });
}
if (newsForm && newsEditor && newsContentInput) {
    newsEditor.addEventListener('input', function () {
        newsEditor.classList.remove('editor-error');
        newsContentInput.value = newsEditor.innerHTML.trim();
    });
    newsForm.addEventListener('submit', function (e) {
        newsContentInput.value = newsEditor.innerHTML.trim();
        if (newsContentInput.value === '') {
            e.preventDefault();
            newsEditor.classList.add('editor-error');
            newsEditor.focus();
        }
    });
}

const aiPrompt = document.getElementById('aiPrompt');
const aiFile = document.getElementById('aiFile');
const aiSend = document.getElementById('aiSend');
const aiChat = document.getElementById('aiChat');
const aiPreview = document.getElementById('aiPreview');
const aiResponsePreview = document.getElementById('aiResponsePreview');
let aiImageFile = null;
let aiLastResponse = '';

const aiIntroMessage = `✅ 1. Tự động tìm tin tức mới nhất

ChatGPT (GEMINI – là mình đây) có thể tự động tìm tin tức mới nhất theo yêu cầu của bạn nếu bạn nói:

"Tìm giúp tôi tin tức mới nhất về chứng khoán Việt Nam"

"Lọc tin nóng về công nghệ 24h qua"

Mình sẽ dùng web search (nếu bạn yêu cầu) để lấy tin mới nhất và gửi bạn bản tổng hợp.

✅ 2. Tự động căn chỉnh, chọn màu chữ, định dạng nội dung

Nếu bạn muốn ChatGPT tự động format văn bản để dán vào hệ thống CMS giống ảnh trên, mình có thể:

Tự chèn in đậm, in nghiêng, gạch chân
Tạo bullet list, căn trái / giữa / phải
Tạo màu chữ (nếu hệ thống hỗ trợ, ví dụ HTML, Markdown hoặc BBCode)
Tóm tắt và chọn lọc nội dung theo yêu cầu

Ví dụ:

"Tạo bài viết tin tức công nghệ hôm nay, chữ tiêu đề màu xanh, hàng đầu in đậm, nội dung căn đều."

Mình làm được.

✅ 3. Lọc – chọn lọc theo yêu cầu

Bạn có thể yêu cầu:

Lọc tin theo lĩnh vực (công nghệ, giải trí, tài chính…)
Lọc theo độ uy tín
Lọc theo ngày
Chỉ lấy tin quan trọng nhất
Xuất ra dạng bản tin, bài viết, HTML, Markdown…

✅ 4. Có làm được với "Chat Gemini" không?

Gemini (của Google) cũng có thể làm một phần, nhưng tùy phiên bản và quyền truy cập:

Gemini không phải lúc nào cũng hỗ trợ web search trực tiếp, còn ChatGPT (mình) thì có.
Gemini không tự căn chỉnh định dạng chi tiết như màu chữ cho CMS (trừ khi dùng HTML hoặc Markdown).
ChatGPT thường mạnh hơn về tạo nội dung + định dạng + tự động hoá.`;

if (aiChat && !aiChat.dataset.initialized) {
    appendAiMessage('assistant', aiIntroMessage);
    aiChat.dataset.initialized = 'true';
}

function insertHtmlAtCaret(editable, html) {
    if (!editable) {
        return;
    }
    editable.focus();
    const selection = window.getSelection();
    let range;
    if (!selection || selection.rangeCount === 0 || !editable.contains(selection.anchorNode)) {
        range = document.createRange();
        range.selectNodeContents(editable);
        range.collapse(false);
        selection.removeAllRanges();
        selection.addRange(range);
    } else {
        range = selection.getRangeAt(0);
    }
    range.deleteContents();
    const temp = document.createElement('div');
    temp.innerHTML = html;
    const frag = document.createDocumentFragment();
    let node;
    let lastNode = null;
    while ((node = temp.firstChild)) {
        lastNode = frag.appendChild(node);
    }
    range.insertNode(frag);
    if (lastNode) {
        range = range.cloneRange();
        range.setStartAfter(lastNode);
        range.collapse(true);
        selection.removeAllRanges();
        selection.addRange(range);
    }
    editable.dispatchEvent(new Event('input'));
}

function insertAiContent(text) {
    if (!newsEditor || !text) {
        return;
    }
    const html = text.replace(/\n/g, '<br>');
    insertHtmlAtCaret(newsEditor, html);
}

function appendAiMessage(type, text) {
    if (!aiChat) {
        return;
    }
    const item = document.createElement('div');
    item.className = 'ai-message ' + type;
    item.innerHTML = text.replace(/\n/g, '<br>');
    aiChat.appendChild(item);
    aiChat.scrollTop = aiChat.scrollHeight;
}

if (aiSend && aiPrompt && aiChat) {
    aiSend.addEventListener('click', async function () {
        const prompt = aiPrompt.value.trim();
        if (prompt === '' && !aiImageFile) {
            return;
        }
        appendAiMessage('user', prompt);
        const formData = new FormData();
        formData.append('prompt', prompt);
        if (aiImageFile) {
            formData.append('image', aiImageFile);
        }
        aiPrompt.value = '';
        aiImageFile = null;
        if (aiFile) {
            aiFile.value = '';
        }
        if (aiPreview) {
            aiPreview.innerHTML = '';
        }
        const loadingId = 'ai-loading-' + Date.now();
        appendAiMessage('assistant', '<span id="' + loadingId + '">...</span>');
        try {
        const response = await fetch("<?= SecureAccess::buildUrl('api/gemini.php') ?>", { method: 'POST', body: formData });
            const data = await response.json();
            const loadingNode = document.getElementById(loadingId);
            if (loadingNode) {
                loadingNode.parentElement.remove();
            }
            if (data && data.success && data.text) {
                appendAiMessage('assistant', data.text);
                aiLastResponse = data.text;
                renderAiResponsePreview(data.text);
            } else {
                appendAiMessage('assistant', '<?= $lang['news']['ai_error'] ?>');
                renderAiResponsePreview('');
            }
        } catch (error) {
            const loadingNode = document.getElementById(loadingId);
            if (loadingNode) {
                loadingNode.parentElement.remove();
            }
            appendAiMessage('assistant', '<?= $lang['news']['ai_error'] ?>');
            renderAiResponsePreview('');
        }
    });
}

if (aiPrompt) {
    aiPrompt.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            if (aiSend) {
                aiSend.click();
            }
        }
    });
    aiPrompt.addEventListener('paste', function (e) {
        const items = (e.clipboardData || window.clipboardData).items;
        if (!items) {
            return;
        }
        for (let i = 0; i < items.length; i++) {
            const item = items[i];
            if (item.kind === 'file' && item.type.startsWith('image/')) {
                const file = item.getAsFile();
                if (file) {
                    aiImageFile = file;
                    renderImagePreview(file);
                }
            }
        }
    });
}

if (aiFile) {
    aiFile.addEventListener('change', function () {
        if (aiFile.files && aiFile.files[0]) {
            aiImageFile = aiFile.files[0];
            renderImagePreview(aiImageFile);
        } else {
            aiImageFile = null;
            if (aiPreview) {
                aiPreview.innerHTML = '';
            }
        }
    });
}

function renderImagePreview(file) {
    if (!aiPreview) {
        return;
    }
    aiPreview.innerHTML = '';
    const url = URL.createObjectURL(file);
    aiPreview.innerHTML = `
        <div class="ai-preview-item">
            <img src="${url}" alt="preview">
            <button type="button" class="ai-preview-remove" title="<?= $lang['news']['ai_remove_image'] ?>">×</button>
        </div>
    `;
    const removeBtn = aiPreview.querySelector('.ai-preview-remove');
    if (removeBtn) {
        removeBtn.addEventListener('click', function () {
            aiImageFile = null;
            aiPreview.innerHTML = '';
            if (aiFile) {
                aiFile.value = '';
            }
        });
    }
}

function renderAiResponsePreview(text) {
    if (!aiResponsePreview) {
        return;
    }
    if (!text) {
        aiResponsePreview.innerHTML = '';
        return;
    }
    const escaped = text
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/\n/g, '<br>');
    aiResponsePreview.innerHTML = `
        <div class="ai-preview-card">
            <div class="ai-preview-content">${escaped}</div>
            <div class="ai-preview-actions">
                <button type="button" class="ai-insert"><?= $lang['news']['ai_insert'] ?></button>
                <button type="button" class="ai-skip"><?= $lang['news']['ai_skip'] ?></button>
            </div>
        </div>
    `;
    const insertBtn = aiResponsePreview.querySelector('.ai-insert');
    const skipBtn = aiResponsePreview.querySelector('.ai-skip');
    if (insertBtn) {
        insertBtn.addEventListener('click', function () {
            insertAiContent(aiLastResponse);
            aiLastResponse = '';
            aiResponsePreview.innerHTML = '';
        });
    }
    if (skipBtn) {
        skipBtn.addEventListener('click', function () {
            aiLastResponse = '';
            aiResponsePreview.innerHTML = '';
        });
    }
}
</script>

