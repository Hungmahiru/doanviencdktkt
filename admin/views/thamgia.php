<?php
require_once ROOT_PATH . 'admin/controllers/MailController.php';
$db = Database::getInstance()->getConnection();
$mailController = new MailController();

$errors = [];
$success = null;

$statusLabels = [
    'pending' => $lang['thamgia']['status_pending'],
    'approved' => $lang['thamgia']['status_approved'],
    'rejected' => $lang['thamgia']['status_rejected']
];

$statusKeys = array_keys($statusLabels);

$activities = $db->query('SELECT id, ten_hoatdong, ngay_dienra FROM hoatdong ORDER BY ten_hoatdong')->fetchAll();
$allStudents = $db->query('SELECT id, ma_sinhvien, hoten, trang_thai, email FROM sinhvien ORDER BY hoten')->fetchAll();

$studentMap = [];
foreach ($allStudents as $student) {
    $studentMap[$student['id']] = $student;
    $studentMap[strtolower($student['ma_sinhvien'])] = $student;
}

$students = array_values(array_filter($allStudents, function ($student) {
    return strtolower($student['trang_thai'] ?? '') === 'dang_hoc';
}));

$activityMap = [];
foreach ($activities as $activity) {
    $activityMap[$activity['id']] = $activity;
    $activityMap[strtolower($activity['ten_hoatdong'])] = $activity;
}

$getStudentInfo = function (int $studentId) use (&$studentMap, $db) {
    if (isset($studentMap[$studentId])) {
        return $studentMap[$studentId];
    }
    $stmt = $db->prepare('SELECT id, ma_sinhvien, hoten, trang_thai, email FROM sinhvien WHERE id = ? LIMIT 1');
    $stmt->execute([$studentId]);
    $student = $stmt->fetch();
    if ($student) {
        $studentMap[$studentId] = $student;
    }
    return $student;
};

$getActivityInfo = function (int $activityId) use (&$activityMap, $db) {
    if (isset($activityMap[$activityId])) {
        return $activityMap[$activityId];
    }
    $stmt = $db->prepare('SELECT id, ten_hoatdong, ngay_dienra, diem FROM hoatdong WHERE id = ? LIMIT 1');
    $stmt->execute([$activityId]);
    $activity = $stmt->fetch();
    if ($activity) {
        $activityMap[$activityId] = $activity;
    }
    return $activity;
};

$moveToTrash = function ($record) use ($db) {
    $stmt = $db->prepare('INSERT INTO thungrac (table_name, deleted_data) VALUES (?, ?)');
    $stmt->execute(['thamgia', json_encode($record, JSON_UNESCAPED_UNICODE)]);
};

$awardActivityPoints = function ($record, $pointsOverride = null) use ($db) {
    if (!$record) {
        return;
    }
    $studentId = (int)($record['id_sinhvien'] ?? 0);
    if ($studentId <= 0) {
        return;
    }
    $points = $pointsOverride !== null ? $pointsOverride : ($record['diem'] ?? 0);
    $points = is_numeric($points) ? (int)$points : 0;
    if ($points <= 0) {
        $points = 1;
    }
    $activityDate = $record['ngay_dienra'] ?? $record['ngay_thamgia'] ?? date('Y-m-d');
    $timestamp = strtotime($activityDate ?: 'now');
    if ($timestamp === false) {
        $timestamp = time();
    }
    $year = (int)date('Y', $timestamp);
    $month = (int)date('n', $timestamp);
    $academicYear = ($month >= 8)
        ? ($year . '-' . ($year + 1))
        : (($year - 1) . '-' . $year);
    $activityName = $record['ten_hoatdong'] ?? 'Hoạt động Đoàn';
    $noteLine = '+' . $points . ' điểm từ hoạt động ' . $activityName . ' (' . date('d/m/Y', $timestamp) . ')';

    $scoreStmt = $db->prepare('SELECT id, diem, ghi_chu FROM diem_doanvien WHERE id_sinhvien = ? AND nam_hoc = ? LIMIT 1');
    $scoreStmt->execute([$studentId, $academicYear]);
    $existing = $scoreStmt->fetch();
    if ($existing) {
        $currentScore = is_numeric($existing['diem']) ? (int)$existing['diem'] : 0;
        $newScore = min(100, $currentScore + $points);
        $existingNote = trim($existing['ghi_chu'] ?? '');
        $updatedNote = $existingNote !== '' ? $existingNote . "\n" . $noteLine : $noteLine;
        $updateStmt = $db->prepare('UPDATE diem_doanvien SET diem = ?, ghi_chu = ? WHERE id = ?');
        $updateStmt->execute([$newScore, $updatedNote, $existing['id']]);
    } else {
        $insertStmt = $db->prepare('INSERT INTO diem_doanvien (id_sinhvien, nam_hoc, diem, ghi_chu) VALUES (?, ?, ?, ?)');
        $insertStmt->execute([$studentId, $academicYear, min(100, $points), $noteLine]);
    }
};

$deductActivityPoints = function ($record, $pointsOverride = null) use ($db) {
    if (!$record) {
        return;
    }
    $studentId = (int)($record['id_sinhvien'] ?? 0);
    if ($studentId <= 0) {
        return;
    }
    $points = $pointsOverride !== null ? $pointsOverride : ($record['diem'] ?? 0);
    $points = is_numeric($points) ? (int)$points : 0;
    if ($points <= 0) {
        $points = 1;
    }
    $activityDate = $record['ngay_dienra'] ?? $record['ngay_thamgia'] ?? date('Y-m-d');
    $timestamp = strtotime($activityDate ?: 'now');
    if ($timestamp === false) {
        $timestamp = time();
    }
    $year = (int)date('Y', $timestamp);
    $month = (int)date('n', $timestamp);
    $academicYear = ($month >= 8)
        ? ($year . '-' . ($year + 1))
        : (($year - 1) . '-' . $year);
    $activityName = $record['ten_hoatdong'] ?? 'Hoạt động Đoàn';
    $noteLine = '+' . $points . ' điểm từ hoạt động ' . $activityName . ' (' . date('d/m/Y', $timestamp) . ')';

    $scoreStmt = $db->prepare('SELECT id, diem, ghi_chu FROM diem_doanvien WHERE id_sinhvien = ? AND nam_hoc = ? LIMIT 1');
    $scoreStmt->execute([$studentId, $academicYear]);
    $existing = $scoreStmt->fetch();
    if ($existing) {
        $currentScore = is_numeric($existing['diem']) ? (int)$existing['diem'] : 0;
        $newScore = max(0, $currentScore - $points);
        $existingNote = trim($existing['ghi_chu'] ?? '');
        $updatedNote = '';
        if ($existingNote !== '') {
            $lines = preg_split("/\r\n|\n|\r/", $existingNote);
            $lines = array_map('trim', array_filter($lines, static function ($value) {
                return $value !== '';
            }));
            $removed = false;
            $filtered = [];
            foreach ($lines as $line) {
                if (!$removed && $line === $noteLine) {
                    $removed = true;
                    continue;
                }
                $filtered[] = $line;
            }
            $updatedNote = implode("\n", $filtered);
        }
        if ($newScore <= 0 && $updatedNote === '') {
            $deleteStmt = $db->prepare('DELETE FROM diem_doanvien WHERE id = ?');
            $deleteStmt->execute([$existing['id']]);
        } else {
            $updateStmt = $db->prepare('UPDATE diem_doanvien SET diem = ?, ghi_chu = ? WHERE id = ?');
            $updateStmt->execute([$newScore, $updatedNote, $existing['id']]);
        }
    }
};

$sendApprovalEmail = function (?array $studentInfo, ?array $activityInfo) use ($mailController) {
    if (!$studentInfo || empty($studentInfo['email'])) {
        return;
    }

    $studentName = $studentInfo['hoten'] ?? $studentInfo['ma_sinhvien'] ?? '';
    $activityName = trim($activityInfo['ten_hoatdong'] ?? '');
    if ($activityName === '') {
        $activityName = 'Hoạt động Đoàn';
    }
    $activityDateText = '';
    if (!empty($activityInfo['ngay_dienra'])) {
        $timestamp = strtotime($activityInfo['ngay_dienra']);
        if ($timestamp !== false) {
            $activityDateText = date('d/m/Y', $timestamp);
        }
    }

    $subject = 'Thông báo duyệt tham gia hoạt động: ' . $activityName;
    $body = '<p>Chào ' . htmlspecialchars($studentName, ENT_QUOTES, 'UTF-8') . ',</p>'
        . '<p>Đăng ký tham gia hoạt động <strong>' . htmlspecialchars($activityName, ENT_QUOTES, 'UTF-8') . '</strong> của bạn đã được duyệt.</p>';
    if ($activityDateText !== '') {
        $body .= '<p>Hoạt động dự kiến diễn ra vào ngày <strong>' . $activityDateText . '</strong>.</p>';
    }
    $body .= '<p>Cảm ơn bạn đã tham gia!</p>'
        . '<p>Trân trọng,<br>Ban tổ chức CDKTKT</p>';

    $mailController->sendEmail($studentInfo['email'], $subject, $body);
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_thamgia'])) {
        $studentId = (int)($_POST['id_sinhvien'] ?? 0);
        $activityId = (int)($_POST['id_hoatdong'] ?? 0);
        $joinedAt = $_POST['ngay_thamgia'] ?? '';
        $status = $_POST['trang_thai'] ?? 'pending';
        $note = Helper::sanitize($_POST['ghi_chu'] ?? '');

        if ($studentId === 0 || $activityId === 0 || $joinedAt === '') {
            $errors[] = $lang['thamgia']['error_required'];
        } elseif (!isset($studentMap[$studentId]) || !isset($activityMap[$activityId])) {
            $errors[] = $lang['thamgia']['error_not_found'];
        } else {
            if (!in_array($status, $statusKeys, true)) {
                $status = 'pending';
            }
            $dateValue = date('Y-m-d', strtotime($joinedAt));
            $sql = 'INSERT INTO thamgia (id_sinhvien, id_hoatdong, ngay_thamgia, trang_thai, ghi_chu) VALUES (?, ?, ?, ?, ?)';
            $checkStmt = $db->prepare('SELECT id FROM thamgia WHERE id_sinhvien = ? AND id_hoatdong = ? LIMIT 1');
            $checkStmt->execute([$studentId, $activityId]);
            $existing = $checkStmt->fetch();
            if ($existing) {
                $updateStmt = $db->prepare('UPDATE thamgia SET ngay_thamgia = ?, trang_thai = ?, ghi_chu = ? WHERE id = ?');
                $updateStmt->execute([$dateValue, $status, $note, $existing['id']]);
            } else {
                $stmt = $db->prepare($sql);
                $stmt->execute([$studentId, $activityId, $dateValue, $status, $note]);
            }
            if ($status === 'approved') {
                $studentInfo = $getStudentInfo($studentId);
                $activityInfo = $getActivityInfo($activityId);
                $sendApprovalEmail($studentInfo, $activityInfo);
            }
            $success = $lang['thamgia']['success_add'];
        }
    }

    if (isset($_POST['update_thamgia'])) {
        $recordId = (int)($_POST['thamgia_id'] ?? 0);
        $studentId = (int)($_POST['id_sinhvien'] ?? 0);
        $activityId = (int)($_POST['id_hoatdong'] ?? 0);
        $joinedAt = $_POST['ngay_thamgia'] ?? '';
        $status = $_POST['trang_thai'] ?? 'pending';
        $note = Helper::sanitize($_POST['ghi_chu'] ?? '');

        if ($recordId <= 0 || $studentId === 0 || $activityId === 0 || $joinedAt === '') {
            $errors[] = $lang['thamgia']['error_required'];
        } elseif (!isset($studentMap[$studentId]) || !isset($activityMap[$activityId])) {
            $errors[] = $lang['thamgia']['error_not_found'];
        } else {
            if (!in_array($status, $statusKeys, true)) {
                $status = 'pending';
            }
            $timestamp = strtotime($joinedAt);
            if ($timestamp === false) {
                $errors[] = $lang['thamgia']['error_required'];
            } else {
                $dateValue = date('Y-m-d', $timestamp);
                $recordStmt = $db->prepare('SELECT tg.*, hd.ten_hoatdong, hd.ngay_dienra, hd.diem FROM thamgia tg LEFT JOIN hoatdong hd ON tg.id_hoatdong = hd.id WHERE tg.id = ?');
                $recordStmt->execute([$recordId]);
                $original = $recordStmt->fetch();
                if (!$original) {
                    $errors[] = $lang['thamgia']['error_not_found'];
                } else {
                    $activityStmt = $db->prepare('SELECT ten_hoatdong, ngay_dienra, diem FROM hoatdong WHERE id = ? LIMIT 1');
                    $activityStmt->execute([$activityId]);
                    $activityInfo = $activityStmt->fetch();
                    if (!$activityInfo) {
                        $errors[] = $lang['thamgia']['error_not_found'];
                    } else {
                        $updateStmt = $db->prepare('UPDATE thamgia SET id_sinhvien = ?, id_hoatdong = ?, ngay_thamgia = ?, trang_thai = ?, ghi_chu = ? WHERE id = ?');
                        $updateStmt->execute([$studentId, $activityId, $dateValue, $status, $note, $recordId]);

                        $wasApproved = ($original['trang_thai'] ?? '') === 'approved';
                        if ($wasApproved) {
                            $deductActivityPoints($original);
                        }
                        if ($status === 'approved') {
                            $awardActivityPoints([
                                'id_sinhvien' => $studentId,
                                'ten_hoatdong' => $activityInfo['ten_hoatdong'],
                                'ngay_dienra' => $activityInfo['ngay_dienra'],
                                'ngay_thamgia' => $dateValue,
                                'diem' => $activityInfo['diem']
                            ]);
                            if (!$wasApproved) {
                                $studentInfo = $getStudentInfo($studentId);
                                $sendApprovalEmail($studentInfo, $activityInfo);
                            }
                        }
                        $success = $lang['thamgia']['success_update'];
                    }
                }
            }
        }
    }

    if (isset($_POST['delete_thamgia'])) {
        $recordId = (int)($_POST['thamgia_id'] ?? 0);
        if ($recordId > 0) {
            $recordStmt = $db->prepare('SELECT tg.*, sv.ma_sinhvien, sv.hoten, hd.ten_hoatdong, hd.ngay_dienra, hd.diem FROM thamgia tg LEFT JOIN sinhvien sv ON tg.id_sinhvien = sv.id LEFT JOIN hoatdong hd ON tg.id_hoatdong = hd.id WHERE tg.id = ?');
            $recordStmt->execute([$recordId]);
            $record = $recordStmt->fetch();
            if ($record) {
                $moveToTrash($record);
                if (($record['trang_thai'] ?? '') === 'approved') {
                    $deductActivityPoints($record);
                }
                $deleteStmt = $db->prepare('DELETE FROM thamgia WHERE id = ?');
                $deleteStmt->execute([$recordId]);
                $success = $lang['thamgia']['success_delete'];
            }
        }
    }

    if (!empty($_POST['selected_ids']) && is_array($_POST['selected_ids'])) {
        $bulkAction = $_POST['bulk_action'] ?? '';
        $allowedActions = ['delete', 'approve', 'reject'];
        if (in_array($bulkAction, $allowedActions, true)) {
            $recordStmt = $db->prepare('SELECT tg.*, sv.ma_sinhvien, sv.hoten, hd.ten_hoatdong, hd.ngay_dienra, hd.diem FROM thamgia tg LEFT JOIN sinhvien sv ON tg.id_sinhvien = sv.id LEFT JOIN hoatdong hd ON tg.id_hoatdong = hd.id WHERE tg.id = ?');
            $deleteStmt = $db->prepare('DELETE FROM thamgia WHERE id = ?');
            $approveStmt = $db->prepare("UPDATE thamgia SET trang_thai = 'approved', ngay_duyet = NOW() WHERE id = ?");
            $rejectStmt = $db->prepare("UPDATE thamgia SET trang_thai = 'rejected', ngay_duyet = NOW() WHERE id = ?");
            $processed = 0;
            foreach ($_POST['selected_ids'] as $id) {
                $recordId = (int)$id;
                if ($recordId <= 0) {
                    continue;
                }
                $recordStmt->execute([$recordId]);
                $record = $recordStmt->fetch();
                if (!$record) {
                    continue;
                }
                if ($bulkAction === 'delete') {
                    $moveToTrash($record);
                    if (($record['trang_thai'] ?? '') === 'approved') {
                        $deductActivityPoints($record);
                    }
                    $deleteStmt->execute([$recordId]);
                    if ($deleteStmt->rowCount() > 0) {
                        $processed++;
                    }
                } elseif ($bulkAction === 'approve') {
                    if ($record['trang_thai'] !== 'approved') {
                        $approveStmt->execute([$recordId]);
                        if ($approveStmt->rowCount() > 0) {
                            $processed++;
                            $awardActivityPoints($record);
                            $studentInfo = $getStudentInfo((int)($record['id_sinhvien'] ?? 0));
                            $activityInfo = [
                                'ten_hoatdong' => $record['ten_hoatdong'] ?? '',
                                'ngay_dienra' => $record['ngay_dienra'] ?? ''
                            ];
                            $sendApprovalEmail($studentInfo, $activityInfo);
                        }
                    }
                } else { // reject
                    if ($record['trang_thai'] !== 'rejected') {
                        $rejectStmt->execute([$recordId]);
                        if ($rejectStmt->rowCount() > 0) {
                            $processed++;
                        }
                    }
                }
            }
            if ($processed > 0) {
                if ($bulkAction === 'delete') {
                    $success = str_replace('{count}', $processed, $lang['thamgia']['success_delete_selected']);
                } elseif ($bulkAction === 'approve') {
                    $success = str_replace('{count}', $processed, $lang['thamgia']['success_approve_selected']);
                } else {
                    $success = str_replace('{count}', $processed, $lang['thamgia']['success_reject_selected']);
                }
            }
        }
    }

    if (isset($_POST['import_excel']) && isset($_FILES['excel_file'])) {
        $file = $_FILES['excel_file'];
        if ($file['error'] === 0) {
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            if ($ext === 'csv') {
                $handle = fopen($file['tmp_name'], 'r');
                if ($handle) {
                    $header = fgetcsv($handle);
                    if ($header) {
                        $map = [];
                        foreach ($header as $index => $column) {
                            $key = strtolower(trim($column));
                            if ($key !== '') {
                                $map[$key] = $index;
                            }
                        }
                        $required = ['ma_sinhvien', 'ten_hoatdong'];
                        $missing = array_diff($required, array_keys($map));
                        if (empty($missing)) {
                            $count = 0;
                            $line = 1;
                            $checkStmt = $db->prepare('SELECT id FROM thamgia WHERE id_sinhvien = ? AND id_hoatdong = ? LIMIT 1');
                            $insertStmt = $db->prepare('INSERT INTO thamgia (id_sinhvien, id_hoatdong, ngay_thamgia, trang_thai, ghi_chu) VALUES (?, ?, ?, ?, ?)');
                            $updateStmt = $db->prepare('UPDATE thamgia SET ngay_thamgia = ?, trang_thai = ?, ghi_chu = ? WHERE id = ?');
                            $studentStmt = $db->prepare('SELECT id, ma_sinhvien, hoten FROM sinhvien WHERE ma_sinhvien = ? LIMIT 1');
                            $activityByIdStmt = $db->prepare('SELECT id, ten_hoatdong FROM hoatdong WHERE id = ? LIMIT 1');
                            $activityByNameStmt = $db->prepare('SELECT id, ten_hoatdong FROM hoatdong WHERE ten_hoatdong = ? LIMIT 1');
                            while (($row = fgetcsv($handle)) !== false) {
                                $line++;
                                $studentCode = Helper::sanitize($row[$map['ma_sinhvien']] ?? '');
                                $activityValue = Helper::sanitize($row[$map['ten_hoatdong']] ?? '');
                                if ($studentCode === '' || $activityValue === '') {
                                    continue;
                                }
                                $studentStmt->execute([$studentCode]);
                                $student = $studentStmt->fetch();
                                if (!$student) {
                                    continue;
                                }
                                $activity = null;
                                if (ctype_digit($activityValue)) {
                                    $activityByIdStmt->execute([(int)$activityValue]);
                                    $activity = $activityByIdStmt->fetch();
                                }
                                if (!$activity) {
                                    $activityByNameStmt->execute([$activityValue]);
                                    $activity = $activityByNameStmt->fetch();
                                }
                                if (!$activity) {
                                    continue;
                                }
                                $dateRaw = $map['ngay_thamgia'] ?? null;
                                $dateValue = date('Y-m-d');
                                if ($dateRaw !== null) {
                                    $candidate = trim($row[$map['ngay_thamgia']] ?? '');
                                    if ($candidate !== '') {
                                        $timestamp = strtotime($candidate);
                                        if ($timestamp !== false) {
                                            $dateValue = date('Y-m-d', $timestamp);
                                        }
                                    }
                                }
                                $statusValue = 'pending';
                                if (isset($map['trang_thai'])) {
                                    $rawStatus = strtolower(trim($row[$map['trang_thai']] ?? ''));
                                    if (in_array($rawStatus, $statusKeys, true)) {
                                        $statusValue = $rawStatus;
                                    } elseif ($rawStatus === 'approved' || $rawStatus === 'duyet') {
                                        $statusValue = 'approved';
                                    } elseif ($rawStatus === 'rejected' || $rawStatus === 'tu_choi') {
                                        $statusValue = 'rejected';
                                    }
                                }
                                $noteValue = isset($map['ghi_chu']) ? Helper::sanitize($row[$map['ghi_chu']] ?? '') : '';
                                $checkStmt->execute([$student['id'], $activity['id']]);
                                $existing = $checkStmt->fetch();
                                if ($existing) {
                                    $updateStmt->execute([$dateValue, $statusValue, $noteValue, $existing['id']]);
                                } else {
                                    $insertStmt->execute([$student['id'], $activity['id'], $dateValue, $statusValue, $noteValue]);
                                }
                                $count++;
                            }
                            if ($count > 0) {
                                $success = str_replace('{count}', $count, $lang['thamgia']['success_import']);
                            }
                        } else {
                            $errors[] = $lang['thamgia']['import_missing'];
                        }
                    }
                    fclose($handle);
                }
            } else {
                $errors[] = $lang['thamgia']['import_invalid_type'];
            }
        }
    }
}

$keyword = trim($_GET['search'] ?? '');
$activityFilter = $_GET['activity'] ?? 'all';
$statusFilter = $_GET['status'] ?? 'all';

$query = 'SELECT tg.id, tg.id_sinhvien, tg.id_hoatdong, tg.ngay_thamgia, tg.trang_thai, tg.ghi_chu, sv.ma_sinhvien, sv.hoten, hd.ten_hoatdong, hd.ngay_dienra 
          FROM thamgia tg 
          LEFT JOIN sinhvien sv ON tg.id_sinhvien = sv.id 
          LEFT JOIN hoatdong hd ON tg.id_hoatdong = hd.id';
$conditions = [];
$params = [];

if ($keyword !== '') {
    $conditions[] = '(sv.ma_sinhvien LIKE ? OR sv.hoten LIKE ? OR hd.ten_hoatdong LIKE ?)';
    $params[] = '%' . $keyword . '%';
    $params[] = '%' . $keyword . '%';
    $params[] = '%' . $keyword . '%';
}

if ($activityFilter !== 'all' && ctype_digit((string)$activityFilter)) {
    $conditions[] = 'tg.id_hoatdong = ?';
    $params[] = (int)$activityFilter;
}

if ($statusFilter !== 'all' && in_array($statusFilter, $statusKeys, true)) {
    $conditions[] = 'tg.trang_thai = ?';
    $params[] = $statusFilter;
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
    $countQuery = 'SELECT COUNT(*) FROM thamgia tg LEFT JOIN sinhvien sv ON tg.id_sinhvien = sv.id LEFT JOIN hoatdong hd ON tg.id_hoatdong = hd.id';
    if (!empty($conditions)) {
        $countQuery .= ' WHERE ' . implode(' AND ', $conditions);
    }
    $countStmt = $db->prepare($countQuery);
    $countStmt->execute($params);
    $totalRecords = (int)$countStmt->fetchColumn();
    
    // Lấy dữ liệu có phân trang
    $query .= ' ORDER BY tg.id DESC';
    $query .= ' LIMIT ? OFFSET ?';
    
    $params[] = $perPage;
    $params[] = $offset;
    
    $stmt = $db->prepare($query);
    $stmt->execute($params);
    $records = $stmt->fetchAll();
    
    // Tính số trang
    $totalPages = max(1, ceil($totalRecords / $perPage));
} catch (\Exception $e) {
    error_log('Error fetching thamgia: ' . $e->getMessage());
    $records = [];
    $totalRecords = 0;
    $totalPages = 1;
    $currentPage = 1;
    if (!isset($errors) || !is_array($errors)) {
        $errors = [];
    }
    $errors[] = 'Lỗi khi tải danh sách tham gia: ' . $e->getMessage();
}
?>

<div class="page-header">
    <h2><?= $lang['thamgia']['title'] ?></h2>
    <div class="quick-actions">
        <button class="quick-actions-btn" type="button" onclick="toggleQuickActions(event, 'thamgiaActions')">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <line x1="4" y1="6" x2="20" y2="6"></line>
                <line x1="4" y1="12" x2="20" y2="12"></line>
                <line x1="4" y1="18" x2="14" y2="18"></line>
            </svg>
            <?= $lang['thamgia']['quick_actions'] ?>
        </button>
        <div class="quick-actions-menu" id="thamgiaActions">
            <a href="dashboard.php?p=<?= SecureAccess::encryptPage('thamgia') ?>&export_excel=1">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                    <polyline points="7 10 12 15 17 10"></polyline>
                    <line x1="12" y1="15" x2="12" y2="3"></line>
                </svg>
                Xuất Excel tất cả
            </a>
            <button type="button" class="disabled" id="exportSelectedThamgia" onclick="exportSelectedThamgia()">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                    <polyline points="7 10 12 15 17 10"></polyline>
                    <line x1="12" y1="15" x2="12" y2="3"></line>
                </svg>
                <span class="quick-action-label">Xuất Excel đã chọn</span>
            </button>
            <button type="button" class="disabled" id="approveSelectedThamgia" data-default="<?= $lang['thamgia']['quick_approve_selected'] ?>" onclick="bulkUpdateThamgia('approve')">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <polyline points="20 6 9 17 4 12"></polyline>
                </svg>
                <span class="quick-action-label"><?= $lang['thamgia']['quick_approve_selected'] ?></span>
            </button>
            <button type="button" class="disabled" id="rejectSelectedThamgia" data-default="<?= $lang['thamgia']['quick_reject_selected'] ?>" onclick="bulkUpdateThamgia('reject')">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <line x1="18" y1="6" x2="6" y2="18"></line>
                    <line x1="6" y1="6" x2="18" y2="18"></line>
                </svg>
                <span class="quick-action-label"><?= $lang['thamgia']['quick_reject_selected'] ?></span>
            </button>
            <button type="button" class="danger disabled" id="deleteSelectedThamgia" data-default="<?= $lang['thamgia']['quick_delete'] ?>" onclick="deleteSelectedThamgia()">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <polyline points="3 6 5 6 21 6"></polyline>
                    <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
                </svg>
                <span class="quick-action-label"><?= $lang['thamgia']['quick_delete'] ?></span>
            </button>
        </div>
    </div>
</div>

<?php $isFilterActive = ($keyword !== '' || ($activityFilter !== 'all') || ($statusFilter !== 'all')); ?>
<div class="filter-bar">
    <button type="button" class="filter-toggle <?= $isFilterActive ? 'active' : '' ?>" onclick="toggleFilter(event, 'thamgiaFilter')">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M3 4h18"></path>
            <path d="M8 8h8"></path>
            <path d="M10 12h4"></path>
            <path d="M12 16h0"></path>
        </svg>
        <?= $lang['activities']['filter_toggle'] ?>
    </button>
    <div class="filter-panel" id="thamgiaFilter" onclick="event.stopPropagation();">
        <form method="GET">
            <input type="hidden" name="page" value="thamgia">
            <div class="form-row">
                <div class="form-group">
                    <label><?= $lang['thamgia']['filter_keyword'] ?></label>
                    <input type="text" name="search" value="<?= htmlspecialchars($keyword) ?>" placeholder="<?= $lang['thamgia']['search_placeholder'] ?>">
                </div>
                <div class="form-group">
                    <label><?= $lang['thamgia']['filter_activity'] ?></label>
                    <select name="activity">
                        <option value="all"><?= $lang['thamgia']['activity_all'] ?></option>
                        <?php foreach ($activities as $activity): ?>
                            <option value="<?= $activity['id'] ?>" <?= $activityFilter == $activity['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($activity['ten_hoatdong']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label><?= $lang['thamgia']['filter_status'] ?></label>
                    <select name="status">
                        <option value="all"><?= $lang['thamgia']['status_all'] ?></option>
                        <?php foreach ($statusLabels as $key => $label): ?>
                            <option value="<?= $key ?>" <?= $statusFilter === $key ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary"><?= $lang['thamgia']['filter_apply'] ?></button>
                <a href="dashboard.php?p=<?= SecureAccess::encryptPage('thamgia') ?>" class="btn btn-secondary"><?= $lang['thamgia']['filter_reset'] ?></a>
            </div>
        </form>
    </div>
</div>

<?php if ($success): ?>
    <div class="alert alert-success"><?= $success ?></div>
<?php endif; ?>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger">
        <?php foreach ($errors as $error): ?>
            <div><?= $error ?></div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <label class="checkbox-label">
            <input type="checkbox" id="selectAllThamgia" onchange="toggleSelectAllThamgia(this)">
            <span><?= sprintf($lang['thamgia']['select_all'], $totalRecords ?? 0) ?></span>
        </label>
    </div>
    <div class="card-body">
        <form method="POST" id="thamgiaBulkForm">
            <input type="hidden" name="bulk_action" id="thamgiaBulkAction" value="">
            <div class="table-responsive">
                <table class="data-table data-table-compact">
                    <thead>
                        <tr>
                            <th width="50"><input type="checkbox" disabled></th>
                            <th><?= $lang['users']['student_code'] ?></th>
                            <th><?= $lang['users']['fullname'] ?></th>
                            <th><?= $lang['thamgia']['activity'] ?></th>
                            <th><?= $lang['thamgia']['date'] ?></th>
                            <th><?= $lang['thamgia']['status'] ?></th>
                            <th><?= $lang['thamgia']['note'] ?></th>
                            <th><?= $lang['thamgia']['actions'] ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($records)): ?>
                            <tr>
                                <td colspan="8" class="empty-state"><?= $lang['thamgia']['empty_state'] ?></td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($records as $record): ?>
                                <?php
                                    $statusKey = $record['trang_thai'] ?? 'pending';
                                    if (!isset($statusLabels[$statusKey])) {
                                        $statusKey = 'pending';
                                    }
                                    $statusClass = $statusKey === 'approved' ? 'badge-success' : ($statusKey === 'rejected' ? 'badge-danger' : 'badge-warning');
                                    $statusLabel = $statusLabels[$statusKey];
                                ?>
                                <tr>
                                    <td>
                                        <input type="checkbox" name="selected_ids[]" value="<?= $record['id'] ?>" class="thamgia-checkbox" onchange="updateDeleteButtonThamgia(); syncCheckboxesThamgia(this)" data-thamgia-id="<?= $record['id'] ?>">
                                    </td>
                                    <td><?= htmlspecialchars($record['ma_sinhvien'] ?? '') ?></td>
                                    <td><?= htmlspecialchars($record['hoten'] ?? '') ?></td>
                                    <td><?= htmlspecialchars($record['ten_hoatdong'] ?? '') ?></td>
                                    <td><?= $record['ngay_thamgia'] ? Helper::formatDate($record['ngay_thamgia']) : '' ?></td>
                                    <td><span class="badge <?= $statusClass ?>"><?= htmlspecialchars($statusLabel) ?></span></td>
                                    <td><?= htmlspecialchars($record['ghi_chu'] ?? '') ?></td>
                                    <td>
                                        <div class="action-buttons">
                                            <button
                                                type="button"
                                                class="btn-icon btn-edit"
                                                onclick="openEditThamgiaModal(this)"
                                                data-id="<?= $record['id'] ?>"
                                                data-student="<?= (int)($record['id_sinhvien'] ?? 0) ?>"
                                                data-student-code="<?= htmlspecialchars($record['ma_sinhvien'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                data-student-name="<?= htmlspecialchars($record['hoten'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                data-activity="<?= (int)($record['id_hoatdong'] ?? 0) ?>"
                                                data-date="<?= htmlspecialchars($record['ngay_thamgia'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                data-status="<?= htmlspecialchars($statusKey, ENT_QUOTES, 'UTF-8') ?>"
                                                data-note="<?= htmlspecialchars($record['ghi_chu'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                            >
                                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path>
                                                    <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path>
                                                </svg>
                                            </button>
                                            <form method="POST" onsubmit="return confirm('<?= $lang['thamgia']['confirm_delete'] ?>')">
                                                <input type="hidden" name="thamgia_id" value="<?= $record['id'] ?>">
                                                <button type="submit" name="delete_thamgia" class="btn-icon btn-delete" title="<?= $lang['thamgia']['delete'] ?>">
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
                    $baseUrl = 'dashboard.php?p=' . SecureAccess::encryptPage('thamgia');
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

<div id="addThamgiaModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3><?= $lang['thamgia']['add_title'] ?></h3>
            <button class="modal-close" onclick="closeModal('addThamgiaModal')">&times;</button>
        </div>
        <form method="POST" class="modal-body">
            <div class="form-group">
                <label><?= $lang['thamgia']['student'] ?></label>
                <select name="id_sinhvien" required>
                    <option value=""><?= $lang['thamgia']['student_select'] ?></option>
                    <?php foreach ($students as $student): ?>
                        <option value="<?= $student['id'] ?>"><?= htmlspecialchars($student['ma_sinhvien'] . ' - ' . $student['hoten']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label><?= $lang['thamgia']['activity'] ?></label>
                <select name="id_hoatdong" required>
                    <option value=""><?= $lang['thamgia']['activity_select'] ?></option>
                    <?php foreach ($activities as $activity): ?>
                        <option value="<?= $activity['id'] ?>"><?= htmlspecialchars($activity['ten_hoatdong']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label><?= $lang['thamgia']['date'] ?></label>
                <input type="date" name="ngay_thamgia" value="<?= date('Y-m-d') ?>" required>
            </div>
            <div class="form-group">
                <label><?= $lang['thamgia']['status'] ?></label>
                <select name="trang_thai">
                    <?php foreach ($statusLabels as $key => $label): ?>
                        <option value="<?= $key ?>"><?= htmlspecialchars($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label><?= $lang['thamgia']['note'] ?></label>
                <textarea name="ghi_chu" rows="2"></textarea>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('addThamgiaModal')"><?= $lang['thamgia']['cancel'] ?></button>
                <button type="submit" name="add_thamgia" class="btn btn-primary"><?= $lang['thamgia']['submit'] ?></button>
            </div>
        </form>
    </div>
</div>

<div id="editThamgiaModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3><?= $lang['thamgia']['edit_title'] ?></h3>
            <button class="modal-close" onclick="closeModal('editThamgiaModal')">&times;</button>
        </div>
        <form method="POST" class="modal-body" id="editThamgiaForm">
            <input type="hidden" name="update_thamgia" value="1">
            <input type="hidden" name="thamgia_id" value="">
            <div class="form-group">
                <label><?= $lang['thamgia']['student'] ?></label>
                <select name="id_sinhvien" required>
                    <option value=""><?= $lang['thamgia']['student_select'] ?></option>
                    <?php foreach ($students as $student): ?>
                        <option value="<?= $student['id'] ?>"><?= htmlspecialchars($student['ma_sinhvien'] . ' - ' . $student['hoten']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label><?= $lang['thamgia']['activity'] ?></label>
                <select name="id_hoatdong" required>
                    <option value=""><?= $lang['thamgia']['activity_select'] ?></option>
                    <?php foreach ($activities as $activity): ?>
                        <option value="<?= $activity['id'] ?>"><?= htmlspecialchars($activity['ten_hoatdong']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label><?= $lang['thamgia']['date'] ?></label>
                <input type="date" name="ngay_thamgia" required>
            </div>
            <div class="form-group">
                <label><?= $lang['thamgia']['status'] ?></label>
                <select name="trang_thai">
                    <?php foreach ($statusKeys as $key): ?>
                        <option value="<?= $key ?>"><?= htmlspecialchars($statusLabels[$key]) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label><?= $lang['thamgia']['note'] ?></label>
                <textarea name="ghi_chu" rows="3"></textarea>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('editThamgiaModal')"><?= $lang['thamgia']['cancel'] ?></button>
                <button type="submit" class="btn btn-primary"><?= $lang['thamgia']['update_submit'] ?></button>
            </div>
        </form>
    </div>
</div>

<div id="importThamgiaModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3><?= $lang['thamgia']['import_title'] ?></h3>
            <button class="modal-close" onclick="closeModal('importThamgiaModal')">&times;</button>
        </div>
        <form method="POST" enctype="multipart/form-data" class="modal-body">
            <div class="alert alert-info">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <circle cx="12" cy="12" r="10"></circle>
                    <line x1="12" y1="16" x2="12" y2="12"></line>
                    <line x1="12" y1="8" x2="12.01" y2="8"></line>
                </svg>
                <div>
                    <strong><?= $lang['thamgia']['import_instruction'] ?></strong>
                    <p><small><?= $lang['thamgia']['import_note'] ?></small></p>
                    <a href="dashboard.php?p=<?= SecureAccess::encryptPage('thamgia') ?>&download_template=1" class="download-link">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                            <polyline points="7 10 12 15 17 10"></polyline>
                            <line x1="12" y1="15" x2="12" y2="3"></line>
                        </svg>
                        <?= $lang['thamgia']['download_template'] ?>
                    </a>
                </div>
            </div>
            <div class="form-group">
                <label><?= $lang['thamgia']['import_file_label'] ?></label>
                <input type="file" name="excel_file" accept=".csv" required>
                <small><?= $lang['thamgia']['import_file_hint'] ?></small>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('importThamgiaModal')"><?= $lang['thamgia']['cancel'] ?></button>
                <button type="submit" name="import_excel" class="btn btn-primary"><?= $lang['thamgia']['import_submit'] ?></button>
            </div>
        </form>
    </div>
</div>

<script>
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

function toggleSelectAllThamgia(source) {
    const boxes = document.querySelectorAll('.thamgia-checkbox');
    boxes.forEach(cb => cb.checked = source.checked);
    updateDeleteButtonThamgia();
}

function updateDeleteButtonThamgia() {
    const selected = document.querySelectorAll('.thamgia-checkbox:checked');
    const count = selected.length;
    const buttons = [
        document.getElementById('deleteSelectedThamgia'),
        document.getElementById('approveSelectedThamgia'),
        document.getElementById('rejectSelectedThamgia')
    ];
    buttons.forEach(btn => {
        if (!btn) {
            return;
        }
        const defaultText = btn.dataset.default;
        const label = btn.querySelector('.quick-action-label');
        if (!defaultText || !label) {
            return;
        }
        if (count > 0) {
            btn.classList.remove('disabled');
            label.textContent = `${defaultText} (${count})`;
        } else {
            btn.classList.add('disabled');
            label.textContent = defaultText;
        }
    });
    
    const exportBtn = document.getElementById('exportSelectedThamgia');
    if (exportBtn) {
        const exportLabel = exportBtn.querySelector('.quick-action-label');
        if (exportLabel) {
            if (count > 0) {
                exportBtn.classList.remove('disabled');
                exportLabel.textContent = `Xuất Excel đã chọn (${count})`;
            } else {
                exportBtn.classList.add('disabled');
                exportLabel.textContent = 'Xuất Excel đã chọn';
            }
        }
    }
}

function syncCheckboxesThamgia(checkbox) {
    const thamgiaId = checkbox.dataset.thamgiaId;
    const exportForm = document.getElementById('exportForm');
    const deleteForm = document.getElementById('thamgiaBulkForm');
    
    let exportCheckbox = exportForm.querySelector(`input[value="${thamgiaId}"]`);
    let deleteCheckbox = deleteForm.querySelector(`input[value="${thamgiaId}"]`);
    
    if (!exportCheckbox) {
        exportCheckbox = document.createElement('input');
        exportCheckbox.type = 'checkbox';
        exportCheckbox.name = 'selected_ids[]';
        exportCheckbox.value = thamgiaId;
        exportCheckbox.checked = checkbox.checked;
        exportForm.appendChild(exportCheckbox);
    } else {
        exportCheckbox.checked = checkbox.checked;
    }
    
    if (deleteCheckbox) {
        deleteCheckbox.checked = checkbox.checked;
    }
}

function exportSelectedThamgia() {
    const exportBtn = document.getElementById('exportSelectedThamgia');
    if (!exportBtn || exportBtn.classList.contains('disabled')) {
        return;
    }
    const checkboxes = document.querySelectorAll('.thamgia-checkbox:checked');
    if (checkboxes.length === 0) {
        alert('Vui lòng chọn ít nhất một bản ghi tham gia để xuất Excel');
        return;
    }
    document.getElementById('exportForm').submit();
}

document.addEventListener('DOMContentLoaded', function() {
    const checkboxes = document.querySelectorAll('.thamgia-checkbox');
    checkboxes.forEach(cb => {
        syncCheckboxesThamgia(cb);
    });
});

function deleteSelectedThamgia() {
    const button = document.getElementById('deleteSelectedThamgia');
    if (!button || button.classList.contains('disabled')) {
        return;
    }
    if (!confirm('<?= $lang['thamgia']['confirm_delete'] ?>')) {
        return;
    }
    const actionInput = document.getElementById('thamgiaBulkAction');
    if (actionInput) {
        actionInput.value = 'delete';
    }
    document.getElementById('thamgiaBulkForm').submit();
}

function bulkUpdateThamgia(action) {
    const button = action === 'approve'
        ? document.getElementById('approveSelectedThamgia')
        : document.getElementById('rejectSelectedThamgia');
    if (!button || button.classList.contains('disabled')) {
        return;
    }
    const actionInput = document.getElementById('thamgiaBulkAction');
    if (actionInput) {
        actionInput.value = action;
    }
    document.getElementById('thamgiaBulkForm').submit();
}

function cleanupTempStudentOptions(select) {
    if (!select) {
        return;
    }
    Array.from(select.options).forEach(option => {
        if (option.dataset && option.dataset.tempOption === 'true') {
            option.remove();
        }
    });
}

function ensureStudentOption(select, value, label) {
    if (!select || !value) {
        return;
    }
    let option = Array.from(select.options).find(opt => opt.value === value);
    if (!option && label) {
        option = document.createElement('option');
        option.value = value;
        option.textContent = label;
        option.dataset.tempOption = 'true';
        select.appendChild(option);
    }
    if (option) {
        option.selected = true;
    }
}

function openEditThamgiaModal(button) {
    if (!button) {
        return;
    }
    const form = document.getElementById('editThamgiaForm');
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

    const studentSelect = form.querySelector('select[name="id_sinhvien"]');
    cleanupTempStudentOptions(studentSelect);

    setValue('input[name="thamgia_id"]', button.dataset.id || '');
    const studentLabelParts = [];
    if (button.dataset.studentCode) {
        studentLabelParts.push(button.dataset.studentCode);
    }
    if (button.dataset.studentName) {
        studentLabelParts.push(button.dataset.studentName);
    }
    const studentLabel = studentLabelParts.join(' - ');
    ensureStudentOption(studentSelect, button.dataset.student || '', studentLabel);
    setValue('select[name="id_hoatdong"]', button.dataset.activity || '');
    setValue('input[name="ngay_thamgia"]', button.dataset.date || '');
    setValue('select[name="trang_thai"]', button.dataset.status || 'pending');
    setValue('textarea[name="ghi_chu"]', button.dataset.note || '');

    if (typeof showModal === 'function') {
        showModal('editThamgiaModal');
    } else {
        document.getElementById('editThamgiaModal').classList.add('active');
    }
}

document.addEventListener('click', function() {
    document.querySelectorAll('.quick-actions-menu').forEach(menu => menu.classList.remove('active'));
    document.querySelectorAll('.filter-panel').forEach(panel => panel.classList.remove('active'));
});
</script>

