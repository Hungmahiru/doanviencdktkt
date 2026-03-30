<?php
$db = Database::getInstance()->getConnection();

$errors = [];
$success = null;
$importWarnings = [];
$importErrorMessage = null;

$letters = range('A', 'Z');
$keyword = trim($_GET['search'] ?? '');
$typeFilter = $_GET['type'] ?? 'all';
$letter = strtoupper($_GET['letter'] ?? '');
$fromDate = $_GET['from'] ?? '';
$toDate = $_GET['to'] ?? '';

$moveToTrash = function ($record) use ($db) {
    $stmt = $db->prepare('INSERT INTO thungrac (table_name, deleted_data) VALUES (?, ?)');
    $stmt->execute(['khenthuong', json_encode($record, JSON_UNESCAPED_UNICODE)]);
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_khenthuong'])) {
        $studentId = (int)($_POST['id_sinhvien'] ?? 0);
        $type = $_POST['loai'] ?? 'Khen thưởng';
        $reason = Helper::sanitize($_POST['ly_do'] ?? '');
        $date = $_POST['ngay'] ?? '';

        if ($studentId === 0 || $reason === '' || $date === '') {
            $errors[] = $lang['common']['required'];
        } else {
            $studentStmt = $db->prepare('SELECT id FROM sinhvien WHERE id = ? LIMIT 1');
            $studentStmt->execute([$studentId]);
            if ($studentStmt->fetchColumn()) {
                try {
                    $stmt = $db->prepare('INSERT INTO khenthuong (id_sinhvien, loai, ly_do, ngay) VALUES (?, ?, ?, ?)');
                    $stmt->execute([$studentId, $type, $reason, $date]);
                    
                    // Lưu thông báo vào session và redirect
                    $successMsg = $lang['khenthuong']['success_add'] ?? 'Đã thêm khen thưởng/kỷ luật thành công.';
                    $_SESSION['khenthuong_success_message'] = $successMsg;
                    
                    // Clean output buffer và redirect
                    while (ob_get_level() > 0) {
                        ob_end_clean();
                    }
                    
                    $redirectUrl = SecureAccess::buildUrl('dashboard.php', ['p' => SecureAccess::encryptPage('khenthuong')]);
                    
                    // Thử redirect bằng header
                    if (!headers_sent()) {
                        session_write_close();
                        header('Location: ' . $redirectUrl);
                        exit;
                    } else {
                        // Fallback: JavaScript redirect nếu headers đã được gửi
                        echo '<script>window.location.href = ' . json_encode($redirectUrl) . ';</script>';
                        echo '<noscript><meta http-equiv="refresh" content="0;url=' . htmlspecialchars($redirectUrl, ENT_QUOTES, 'UTF-8') . '"></noscript>';
                        exit;
                    }
                } catch (\Exception $e) {
                    error_log('Error adding khenthuong: ' . $e->getMessage());
                    $errors[] = 'Lỗi khi thêm khen thưởng/kỷ luật: ' . $e->getMessage();
                } catch (\Error $e) {
                    error_log('Fatal error adding khenthuong: ' . $e->getMessage());
                    $errors[] = 'Lỗi nghiêm trọng khi thêm khen thưởng/kỷ luật. Vui lòng liên hệ quản trị viên.';
                }
            } else {
                $errors[] = str_replace('{code}', '', $lang['khenthuong']['student_not_found']);
            }
        }
    }

    if (isset($_POST['update_khenthuong'])) {
        $recordId = (int)($_POST['khenthuong_id'] ?? 0);
        $studentId = (int)($_POST['id_sinhvien'] ?? 0);
        $type = $_POST['loai'] ?? 'Khen thưởng';
        $reason = Helper::sanitize($_POST['ly_do'] ?? '');
        $date = $_POST['ngay'] ?? '';

        if ($recordId <= 0 || $studentId === 0 || $reason === '' || $date === '') {
            $errors[] = $lang['common']['required'];
        } else {
            $studentStmt = $db->prepare('SELECT id FROM sinhvien WHERE id = ? LIMIT 1');
            $studentStmt->execute([$studentId]);
            if (!$studentStmt->fetchColumn()) {
                $errors[] = str_replace('{code}', '', $lang['khenthuong']['student_not_found']);
            } else {
                $typeNormalized = ($type === 'Kỷ luật') ? 'Kỷ luật' : 'Khen thưởng';
                $timestamp = strtotime($date);
                if ($timestamp === false) {
                    $errors[] = str_replace('{line}', '-', $lang['khenthuong']['invalid_date']);
                } else {
                    try {
                        $formattedDate = date('Y-m-d', $timestamp);
                        $updateStmt = $db->prepare('UPDATE khenthuong SET id_sinhvien = ?, loai = ?, ly_do = ?, ngay = ? WHERE id = ?');
                        $updateStmt->execute([$studentId, $typeNormalized, $reason, $formattedDate, $recordId]);
                        
                        // Lưu thông báo vào session và redirect
                        $successMsg = $lang['khenthuong']['success_update'] ?? 'Đã cập nhật khen thưởng/kỷ luật thành công.';
                        $_SESSION['khenthuong_success_message'] = $successMsg;
                        
                        // Clean output buffer và redirect
                        while (ob_get_level() > 0) {
                            ob_end_clean();
                        }
                        
                        $redirectUrl = SecureAccess::buildUrl('dashboard.php', ['p' => SecureAccess::encryptPage('khenthuong')]);
                        
                        // Thử redirect bằng header
                        if (!headers_sent()) {
                            session_write_close();
                            header('Location: ' . $redirectUrl);
                            exit;
                        } else {
                            // Fallback: JavaScript redirect nếu headers đã được gửi
                            echo '<script>window.location.href = ' . json_encode($redirectUrl) . ';</script>';
                            echo '<noscript><meta http-equiv="refresh" content="0;url=' . htmlspecialchars($redirectUrl, ENT_QUOTES, 'UTF-8') . '"></noscript>';
                            exit;
                        }
                    } catch (\Exception $e) {
                        error_log('Error updating khenthuong: ' . $e->getMessage());
                        $errors[] = 'Lỗi khi cập nhật khen thưởng/kỷ luật: ' . $e->getMessage();
                    } catch (\Error $e) {
                        error_log('Fatal error updating khenthuong: ' . $e->getMessage());
                        $errors[] = 'Lỗi nghiêm trọng khi cập nhật khen thưởng/kỷ luật. Vui lòng liên hệ quản trị viên.';
                    }
                }
            }
        }
    }

    if (isset($_POST['delete_khenthuong'])) {
        $recordId = (int)($_POST['khenthuong_id'] ?? 0);
        if ($recordId > 0) {
            $recordStmt = $db->prepare('SELECT k.*, s.ma_sinhvien, s.hoten FROM khenthuong k LEFT JOIN sinhvien s ON k.id_sinhvien = s.id WHERE k.id = ?');
            $recordStmt->execute([$recordId]);
            $record = $recordStmt->fetch();
            if ($record) {
                try {
                    $moveToTrash($record);
                    $deleteStmt = $db->prepare('DELETE FROM khenthuong WHERE id = ?');
                    $deleteStmt->execute([$recordId]);
                    
                    // Lưu thông báo vào session và redirect
                    $successMsg = $lang['khenthuong']['success_delete'] ?? 'Đã xóa khen thưởng/kỷ luật thành công.';
                    $_SESSION['khenthuong_success_message'] = $successMsg;
                    
                    // Clean output buffer và redirect
                    while (ob_get_level() > 0) {
                        ob_end_clean();
                    }
                    
                    $redirectUrl = SecureAccess::buildUrl('dashboard.php', ['p' => SecureAccess::encryptPage('khenthuong')]);
                    
                    // Thử redirect bằng header
                    if (!headers_sent()) {
                        session_write_close();
                        header('Location: ' . $redirectUrl);
                        exit;
                    } else {
                        // Fallback: JavaScript redirect nếu headers đã được gửi
                        echo '<script>window.location.href = ' . json_encode($redirectUrl) . ';</script>';
                        echo '<noscript><meta http-equiv="refresh" content="0;url=' . htmlspecialchars($redirectUrl, ENT_QUOTES, 'UTF-8') . '"></noscript>';
                        exit;
                    }
                } catch (\Exception $e) {
                    error_log('Error deleting khenthuong: ' . $e->getMessage());
                    $errors[] = 'Lỗi khi xóa khen thưởng/kỷ luật: ' . $e->getMessage();
                } catch (\Error $e) {
                    error_log('Fatal error deleting khenthuong: ' . $e->getMessage());
                    $errors[] = 'Lỗi nghiêm trọng khi xóa khen thưởng/kỷ luật. Vui lòng liên hệ quản trị viên.';
                }
            }
        }
    }

    if (isset($_POST['export_selected'])) {
        if (!empty($_POST['selected_ids']) && is_array($_POST['selected_ids'])) {
            $selectedIds = array_map('intval', $_POST['selected_ids']);
            $placeholders = implode(',', array_fill(0, count($selectedIds), '?'));
            
            $stmt = $db->prepare("SELECT k.id, sv.ma_sinhvien, sv.hoten, k.loai, k.ly_do, k.ngay FROM khenthuong k LEFT JOIN sinhvien sv ON k.id_sinhvien = sv.id WHERE k.id IN ($placeholders) ORDER BY k.ngay DESC");
            $stmt->execute($selectedIds);
            $records = $stmt->fetchAll();
            
            if (!empty($records)) {
                ob_clean();
                header('Content-Type: text/csv; charset=utf-8');
                header('Content-Disposition: attachment; filename=khenthuong_export_selected_' . date('Y-m-d') . '.csv');
                
                $output = fopen('php://output', 'w');
                fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
                
                fputcsv($output, ['ID', 'Mã SV', 'Họ Tên', 'Loại', 'Lý Do', 'Ngày']);
                
                foreach ($records as $record) {
                    fputcsv($output, [
                        $record['id'],
                        $record['ma_sinhvien'] ?? '',
                        $record['hoten'] ?? '',
                        $record['loai'],
                        $record['ly_do'],
                        $record['ngay']
                    ]);
                }
                
                fclose($output);
                exit();
            }
        }
        $errors[] = 'Vui lòng chọn ít nhất một bản ghi khen thưởng/kỷ luật để xuất Excel';
    }
    
    if (isset($_POST['delete_selected']) && !empty($_POST['selected_ids']) && is_array($_POST['selected_ids'])) {
        $deleted = 0;
        foreach ($_POST['selected_ids'] as $id) {
            $recordId = (int)$id;
            if ($recordId > 0) {
                $recordStmt = $db->prepare('SELECT k.*, s.ma_sinhvien, s.hoten FROM khenthuong k LEFT JOIN sinhvien s ON k.id_sinhvien = s.id WHERE k.id = ?');
                $recordStmt->execute([$recordId]);
                $record = $recordStmt->fetch();
                if ($record) {
                    $moveToTrash($record);
                    $deleteStmt = $db->prepare('DELETE FROM khenthuong WHERE id = ?');
                    $deleteStmt->execute([$recordId]);
                    $deleted++;
                }
            }
        }
        if ($deleted > 0) {
            // Lưu thông báo vào session và redirect
            $successMsg = str_replace('{count}', $deleted, $lang['khenthuong']['success_delete_selected'] ?? 'Đã xóa {count} khen thưởng/kỷ luật thành công.');
            $_SESSION['khenthuong_success_message'] = $successMsg;
            
            // Clean output buffer và redirect
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            
            $redirectUrl = SecureAccess::buildUrl('dashboard.php', ['p' => SecureAccess::encryptPage('khenthuong')]);
            
            // Thử redirect bằng header
            if (!headers_sent()) {
                session_write_close();
                header('Location: ' . $redirectUrl);
                exit;
            } else {
                // Fallback: JavaScript redirect nếu headers đã được gửi
                echo '<script>window.location.href = ' . json_encode($redirectUrl) . ';</script>';
                echo '<noscript><meta http-equiv="refresh" content="0;url=' . htmlspecialchars($redirectUrl, ENT_QUOTES, 'UTF-8') . '"></noscript>';
                exit;
            }
        }
    }

    if (isset($_POST['import_excel']) && isset($_FILES['excel_file'])) {
        $file = $_FILES['excel_file'];
        $rows = Helper::readSpreadsheet($file, $importWarnings, $importErrorMessage);
        if (empty($rows)) {
            $errors[] = $importErrorMessage ?? ($lang['khenthuong']['import_invalid_type'] ?? 'Không thể import file.');
            $_SESSION['khenthuong_error_messages'] = $errors;
        } else {
            $header = array_shift($rows);
            $header = Helper::normalizeSpreadsheetHeader($header);
            $headerIndex = Helper::buildSpreadsheetHeaderIndex($header);

            $colMaSv = Helper::resolveSpreadsheetColumn($headerIndex, ['ma_sinhvien', 'masinhvien', 'studentcode'], $header);
            $colLoai = Helper::resolveSpreadsheetColumn($headerIndex, ['loai', 'type'], $header);
            $colLyDo = Helper::resolveSpreadsheetColumn($headerIndex, ['ly_do', 'lydo', 'reason'], $header);
            $colNgay = Helper::resolveSpreadsheetColumn($headerIndex, ['ngay', 'date'], $header);
            $colGhiChu = Helper::resolveSpreadsheetColumn($headerIndex, ['ghi_chu', 'ghichu', 'note'], $header);

            if ($colMaSv === null || $colLoai === null || $colLyDo === null) {
                $errors[] = $lang['khenthuong']['import_missing'] ?? 'Thiếu cột mã sinh viên, loại hoặc lý do.';
                $_SESSION['khenthuong_error_messages'] = $errors;
            } else {
                 $count = 0;
                 $missingStudents = [];
                 $duplicateCount = 0;
                 $duplicateSamples = [];
                 $stmtStudent = $db->prepare('SELECT id FROM sinhvien WHERE ma_sinhvien = ? LIMIT 1');
 
                 $availableColumns = [];
                 try {
                     $columnsStmt = $db->query("SHOW COLUMNS FROM khenthuong");
                     if ($columnsStmt) {
                         $availableColumns = $columnsStmt->fetchAll(PDO::FETCH_COLUMN);
                     }
                 } catch (\Throwable $e) {
                     $availableColumns = [];
                 }
                 $hasGhiChuColumn = in_array('ghi_chu', $availableColumns, true);

                 if ($hasGhiChuColumn) {
                     $stmtInsert = $db->prepare('INSERT INTO khenthuong (id_sinhvien, loai, ly_do, ngay, ghi_chu) VALUES (?, ?, ?, ?, ?)');
                 } else {
                     $stmtInsert = $db->prepare('INSERT INTO khenthuong (id_sinhvien, loai, ly_do, ngay) VALUES (?, ?, ?, ?)');
                 }
                 $existsStmt = $db->prepare('SELECT id FROM khenthuong WHERE id_sinhvien = ? AND loai = ? AND ngay = ? LIMIT 1');

                 foreach ($rows as $row) {
                     $code = Helper::sanitize(Helper::ensureUtf8($row[$colMaSv] ?? ''));
                     $loai = Helper::sanitize(Helper::ensureUtf8($row[$colLoai] ?? ''));
                     $lyDo = Helper::sanitize(Helper::ensureUtf8($row[$colLyDo] ?? ''));
                     if ($code === '' || $loai === '' || $lyDo === '') {
                         continue;
                     }
 
                     $stmtStudent->execute([$code]);
                     $student = $stmtStudent->fetch();
                     if (!$student) {
                         if (count($missingStudents) < 5) {
                             $missingStudents[] = $code;
                         }
                         continue;
                     }

                     $ngay = date('Y-m-d');
                     if ($colNgay !== null) {
                         $value = trim(Helper::ensureUtf8($row[$colNgay] ?? ''));
                         if ($value !== '') {
                             $timestamp = strtotime($value);
                             if ($timestamp !== false) {
                                 $ngay = date('Y-m-d', $timestamp);
                             }
                         }
                     }

                     $existsStmt->execute([$student['id'], $loai, $ngay]);
                     if ($existsStmt->fetchColumn()) {
                         $duplicateCount++;
                         if (count($duplicateSamples) < 5) {
                             $duplicateSamples[] = $code . ' (' . $loai . ' - ' . date('d/m/Y', strtotime($ngay)) . ')';
                         }
                         continue;
                     }

                    if ($hasGhiChuColumn) {
                        $ghiChu = $colGhiChu !== null ? Helper::sanitize(Helper::ensureUtf8($row[$colGhiChu] ?? '')) : '';
                        $stmtInsert->execute([$student['id'], $loai, $lyDo, $ngay, $ghiChu]);
                    } else {
                        $stmtInsert->execute([$student['id'], $loai, $lyDo, $ngay]);
                    }
                    $count++;
                 }
 
                 if ($count > 0) {
                     $successMsg = str_replace('{count}', $count, $lang['khenthuong']['import_success'] ?? "Đã import {$count} bản ghi.");
                     $_SESSION['khenthuong_success_message'] = $successMsg;
                 } else {
                     $errorMsg = $lang['khenthuong']['import_empty'] ?? 'Không có bản ghi hợp lệ.';
                     $_SESSION['khenthuong_error_messages'] = [$errorMsg];
                 }
 
                 if (!empty($missingStudents)) {
                     $importWarnings[] = 'Bỏ qua một số dòng vì không tìm thấy sinh viên: ' . implode(', ', array_unique($missingStudents));
                 }
                 if ($duplicateCount > 0) {
                     $message = 'Bỏ qua ' . $duplicateCount . ' dòng vì bản ghi đã tồn tại.';
                     if (!empty($duplicateSamples)) {
                         $message .= ' Ví dụ: ' . implode(', ', $duplicateSamples);
                     }
                     $importWarnings[] = $message;
                 }
                 
                 if (!empty($importWarnings)) {
                     $_SESSION['khenthuong_import_warnings'] = $importWarnings;
                 }
                 
                 // Chỉ redirect nếu không có errors (errors đã được set trước đó nếu có)
                 if (empty($errors)) {
                     // Clean output buffer và redirect
                     while (ob_get_level() > 0) {
                         ob_end_clean();
                     }
                     
                     $redirectUrl = SecureAccess::buildUrl('dashboard.php', ['p' => SecureAccess::encryptPage('khenthuong')]);
                     
                     // Thử redirect bằng header
                     if (!headers_sent()) {
                         session_write_close();
                         header('Location: ' . $redirectUrl);
                         exit;
                     } else {
                         // Fallback: JavaScript redirect nếu headers đã được gửi
                         echo '<script>window.location.href = ' . json_encode($redirectUrl) . ';</script>';
                         echo '<noscript><meta http-equiv="refresh" content="0;url=' . htmlspecialchars($redirectUrl, ENT_QUOTES, 'UTF-8') . '"></noscript>';
                         exit;
                     }
                 }
             }
         }
         
         // Nếu có errors, lưu vào session và redirect
         if (!empty($errors)) {
             $_SESSION['khenthuong_error_messages'] = array_merge($_SESSION['khenthuong_error_messages'] ?? [], $errors);
             
             // Clean output buffer và redirect
             while (ob_get_level() > 0) {
                 ob_end_clean();
             }
             
             $redirectUrl = SecureAccess::buildUrl('dashboard.php', ['p' => SecureAccess::encryptPage('khenthuong')]);
             
             // Thử redirect bằng header
             if (!headers_sent()) {
                 session_write_close();
                 header('Location: ' . $redirectUrl);
                 exit;
             } else {
                 // Fallback: JavaScript redirect nếu headers đã được gửi
                 echo '<script>window.location.href = ' . json_encode($redirectUrl) . ';</script>';
                 echo '<noscript><meta http-equiv="refresh" content="0;url=' . htmlspecialchars($redirectUrl, ENT_QUOTES, 'UTF-8') . '"></noscript>';
                 exit;
             }
         }
     }
 }

$conditions = [];
$params = [];

if ($keyword !== '') {
    $conditions[] = '(s.ma_sinhvien LIKE ? OR s.hoten LIKE ? OR k.ly_do LIKE ?)';
    $keywordParam = '%' . $keyword . '%';
    $params[] = $keywordParam;
    $params[] = $keywordParam;
    $params[] = $keywordParam;
}

if ($typeFilter !== 'all') {
    $conditions[] = 'k.loai = ?';
    $params[] = $typeFilter === 'discipline' ? 'Kỷ luật' : 'Khen thưởng';
}

if ($letter !== '' && in_array($letter, $letters, true)) {
    $conditions[] = 's.hoten LIKE ?';
    $params[] = $letter . '%';
}

if ($fromDate !== '') {
    $conditions[] = 'k.ngay >= ?';
    $params[] = $fromDate;
}

if ($toDate !== '') {
    $conditions[] = 'k.ngay <= ?';
    $params[] = $toDate;
}

// Phân trang
$perPage = 20;
$currentPage = max(1, (int)($_GET['page'] ?? 1));
$offset = ($currentPage - 1) * $perPage;

try {
    // Đếm tổng số bản ghi
    $countQuery = 'SELECT COUNT(*) FROM khenthuong k LEFT JOIN sinhvien s ON k.id_sinhvien = s.id';
    if (!empty($conditions)) {
        $countQuery .= ' WHERE ' . implode(' AND ', $conditions);
    }
    $countStmt = $db->prepare($countQuery);
    $countStmt->execute($params);
    $totalRecords = (int)$countStmt->fetchColumn();
    
    // Lấy dữ liệu có phân trang
    $query = 'SELECT k.*, s.ma_sinhvien, s.hoten FROM khenthuong k LEFT JOIN sinhvien s ON k.id_sinhvien = s.id';
    if (!empty($conditions)) {
        $query .= ' WHERE ' . implode(' AND ', $conditions);
    }
    $query .= ' ORDER BY k.id DESC';
    $query .= ' LIMIT ? OFFSET ?';
    
    $params[] = $perPage;
    $params[] = $offset;
    
    $stmt = $db->prepare($query);
    $stmt->execute($params);
    $records = $stmt->fetchAll();
    
    // Tính số trang
    $totalPages = max(1, ceil($totalRecords / $perPage));
} catch (\Exception $e) {
    error_log('Error fetching khenthuong: ' . $e->getMessage());
    $records = [];
    $totalRecords = 0;
    $totalPages = 1;
    $currentPage = 1;
    if (!isset($errors) || !is_array($errors)) {
        $errors = [];
    }
    $errors[] = 'Lỗi khi tải danh sách khen thưởng/kỷ luật: ' . $e->getMessage();
}
$students = $db->query('SELECT id, ma_sinhvien, hoten FROM sinhvien ORDER BY hoten')->fetchAll();
$studentOptionsList = array_map(function ($student) {
    return [
        'id' => (int)$student['id'],
        'code' => $student['ma_sinhvien'],
        'name' => $student['hoten'],
        'search' => strtolower($student['ma_sinhvien'] . ' ' . $student['hoten'])
    ];
}, $students);
$isFilterActive = ($keyword !== '' || $typeFilter !== 'all' || $letter !== '' || $fromDate !== '' || $toDate !== '');

// Load thông báo từ session
if (isset($_SESSION['khenthuong_success_message'])) {
    $success = $_SESSION['khenthuong_success_message'];
    unset($_SESSION['khenthuong_success_message']);
}
if (isset($_SESSION['khenthuong_import_warnings'])) {
    $importWarnings = array_merge($importWarnings ?? [], $_SESSION['khenthuong_import_warnings']);
    unset($_SESSION['khenthuong_import_warnings']);
}
if (isset($_SESSION['khenthuong_error_messages'])) {
    $errors = array_merge($errors, $_SESSION['khenthuong_error_messages']);
    unset($_SESSION['khenthuong_error_messages']);
}
?>

<div class="page-header">
    <h2><?= $lang['khenthuong']['title'] ?></h2>
    <div class="quick-actions">
        <button class="quick-actions-btn" type="button" onclick="toggleQuickActions(event, 'khenthuongActions')">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <line x1="4" y1="6" x2="20" y2="6"></line>
                <line x1="4" y1="12" x2="20" y2="12"></line>
                <line x1="4" y1="18" x2="14" y2="18"></line>
            </svg>
            <?= $lang['khenthuong']['quick_actions'] ?>
        </button>
        <div class="quick-actions-menu" id="khenthuongActions">
            <button type="button" onclick="showModal('addKhenthuongModal')">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <line x1="12" y1="5" x2="12" y2="19"></line>
                    <line x1="5" y1="12" x2="19" y2="12"></line>
                </svg>
                <?= $lang['khenthuong']['quick_add_single'] ?>
            </button>
            <button type="button" onclick="showModal('importKhenthuongModal')">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                    <polyline points="17 8 12 3 7 8"></polyline>
                    <line x1="12" y1="3" x2="12" y2="15"></line>
                </svg>
                <?= $lang['khenthuong']['quick_import'] ?>
            </button>
            <a href="dashboard.php?p=<?= SecureAccess::encryptPage('khenthuong') ?>&export_excel=1">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                    <polyline points="7 10 12 15 17 10"></polyline>
                    <line x1="12" y1="15" x2="12" y2="3"></line>
                </svg>
                Xuất Excel tất cả
            </a>
            <button type="button" class="disabled" id="exportSelectedKhenthuong" onclick="exportSelectedKhenthuong()">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                    <polyline points="7 10 12 15 17 10"></polyline>
                    <line x1="12" y1="15" x2="12" y2="3"></line>
                </svg>
                <span class="quick-action-label">Xuất Excel đã chọn</span>
            </button>
            <button type="button" class="danger disabled" id="deleteSelectedKhenthuong" data-default="<?= $lang['khenthuong']['quick_delete'] ?>" onclick="deleteSelectedKhenthuong()">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <polyline points="3 6 5 6 21 6"></polyline>
                    <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
                </svg>
                <?= $lang['khenthuong']['quick_delete'] ?>
            </button>
        </div>
    </div>
</div>

<div class="filter-bar">
    <button type="button" class="filter-toggle <?= $isFilterActive ? 'active' : '' ?>" onclick="toggleFilter(event, 'khenthuongFilter')">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M3 4h18"></path>
            <path d="M8 8h8"></path>
            <path d="M10 12h4"></path>
            <path d="M12 16h0"></path>
        </svg>
        <?= $lang['khenthuong']['filter_toggle'] ?>
    </button>
    <div class="filter-panel" id="khenthuongFilter" onclick="event.stopPropagation();">
        <form method="GET">
            <div class="form-group">
                <label><?= $lang['khenthuong']['filter_toggle'] ?></label>
                <input type="text" name="search" value="<?= htmlspecialchars($keyword) ?>" placeholder="<?= $lang['khenthuong']['search_placeholder'] ?>">
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label><?= $lang['khenthuong']['type_filter'] ?></label>
                    <select name="type">
                        <option value="all" <?= $typeFilter === 'all' ? 'selected' : '' ?>><?= $lang['khenthuong']['type_all'] ?></option>
                        <option value="reward" <?= $typeFilter === 'reward' ? 'selected' : '' ?>><?= $lang['khenthuong']['type_reward'] ?></option>
                        <option value="discipline" <?= $typeFilter === 'discipline' ? 'selected' : '' ?>><?= $lang['khenthuong']['type_discipline'] ?></option>
                    </select>
                </div>
                <div class="form-group">
                    <label><?= $lang['khenthuong']['date_from'] ?></label>
                    <input type="date" name="from" value="<?= htmlspecialchars($fromDate) ?>">
                </div>
                <div class="form-group">
                    <label><?= $lang['khenthuong']['date_to'] ?></label>
                    <input type="date" name="to" value="<?= htmlspecialchars($toDate) ?>">
                </div>
            </div>
            <div class="alphabet-filter">
                <button type="submit" name="letter" value="" class="<?= $letter === '' ? 'active' : '' ?>"><?= $lang['khenthuong']['alphabet_all'] ?></button>
                <?php foreach ($letters as $char): ?>
                    <button type="submit" name="letter" value="<?= $char ?>" class="<?= $letter === $char ? 'active' : '' ?>"><?= $char ?></button>
                <?php endforeach; ?>
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary"><?= $lang['khenthuong']['filter_apply'] ?></button>
                <a href="dashboard.php?p=<?= SecureAccess::encryptPage('khenthuong') ?>" class="btn btn-secondary"><?= $lang['khenthuong']['filter_reset'] ?></a>
            </div>
        </form>
    </div>
</div>

<?php if (!empty($success)): ?>
    <div class="alert alert-success">
        <strong>Thành công!</strong> <?= htmlspecialchars($success) ?>
    </div>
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
        <strong><?= $lang['khenthuong']['errors_title'] ?></strong>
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
            <input type="checkbox" id="selectAllKhenthuong" onchange="toggleSelectAllKhenthuong(this)">
            <span><?= str_replace('{count}', $totalRecords ?? 0, $lang['khenthuong']['select_all']) ?></span>
        </label>
    </div>
    <div class="card-body">
        <form method="POST" id="khenthuongBulkForm">
            <input type="hidden" name="delete_selected" value="1">
            <div class="table-responsive">
                <table class="data-table data-table-compact">
                    <thead>
                        <tr>
                            <th width="50"><input type="checkbox" disabled></th>
                            <th><?= $lang['khenthuong']['student_code'] ?></th>
                            <th><?= $lang['khenthuong']['student_name'] ?></th>
                            <th><?= $lang['khenthuong']['type'] ?></th>
                            <th><?= $lang['khenthuong']['reason'] ?></th>
                            <th><?= $lang['khenthuong']['date'] ?></th>
                            <th><?= $lang['khenthuong']['actions'] ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($records)): ?>
                            <tr>
                                <td colspan="7" class="empty-state"><?= $lang['khenthuong']['empty_state'] ?></td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($records as $item): ?>
                                <tr>
                                    <td>
                                        <input type="checkbox" name="selected_ids[]" value="<?= $item['id'] ?>" class="khenthuong-checkbox" onchange="updateDeleteButtonKhenthuong(); syncCheckboxesKhenthuong(this)" data-khenthuong-id="<?= $item['id'] ?>">
                                    </td>
                                    <td><?= htmlspecialchars($item['ma_sinhvien'] ?? '') ?></td>
                                    <td><?= htmlspecialchars($item['hoten'] ?? '') ?></td>
                                    <td>
                                        <span class="badge <?= ($item['loai'] === 'Khen thưởng') ? 'badge-success' : 'badge-warning' ?>"><?= htmlspecialchars($item['loai']) ?></span>
                                    </td>
                                    <td><?= htmlspecialchars(mb_strimwidth($item['ly_do'], 0, 80, '…', 'UTF-8')) ?></td>
                                    <td><?= Helper::formatDate($item['ngay']) ?></td>
                                    <td>
                                        <div class="action-buttons">
                                            <button
                                                type="button"
                                                class="btn-icon btn-edit"
                                                onclick="openEditKhenthuongModal(this)"
                                                data-id="<?= $item['id'] ?>"
                                                data-student="<?= (int)($item['id_sinhvien'] ?? 0) ?>"
                                                data-type="<?= htmlspecialchars($item['loai'] ?? 'Khen thưởng', ENT_QUOTES, 'UTF-8') ?>"
                                                data-reason="<?= htmlspecialchars($item['ly_do'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                data-date="<?= htmlspecialchars($item['ngay'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                            >
                                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path>
                                                    <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path>
                                                </svg>
                                            </button>
                                            <button type="button" class="btn-icon btn-delete" onclick="deleteSingleKhenthuong(<?= $item['id'] ?>)" title="<?= $lang['khenthuong']['delete'] ?>">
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
                    $baseUrl = 'dashboard.php?p=' . SecureAccess::encryptPage('khenthuong');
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

<form method="POST" id="deleteKhenthuongForm" style="display: none;">
    <input type="hidden" name="khenthuong_id" id="deleteKhenthuongId">
    <input type="hidden" name="delete_khenthuong" value="1">
</form>

<div id="addKhenthuongModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3><?= $lang['khenthuong']['add_title'] ?></h3>
            <button class="modal-close" onclick="closeModal('addKhenthuongModal')">&times;</button>
        </div>
        <form method="POST" class="modal-body">
            <div class="form-group">
                <label><?= $lang['khenthuong']['student'] ?></label>
                <div class="student-autocomplete-wrapper" data-name="id_sinhvien">
                    <input type="hidden" name="id_sinhvien" value="">
                    <input type="text"
                           class="student-autocomplete"
                           placeholder="<?= htmlspecialchars($lang['khenthuong']['student_search']) ?>"
                           autocomplete="off"
                           required>
                    <div class="student-autocomplete-list" role="listbox"></div>
                </div>
            </div>
            <div class="form-group">
                <label><?= $lang['khenthuong']['type'] ?></label>
                <select name="loai" required>
                    <option value="Khen thưởng"><?= $lang['khenthuong']['type_reward'] ?></option>
                    <option value="Kỷ luật"><?= $lang['khenthuong']['type_discipline'] ?></option>
                </select>
            </div>
            <div class="form-group">
                <label><?= $lang['khenthuong']['reason'] ?></label>
                <textarea name="ly_do" rows="4" required></textarea>
            </div>
            <div class="form-group">
                <label><?= $lang['khenthuong']['date'] ?></label>
                <input type="date" name="ngay" required>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('addKhenthuongModal')"><?= $lang['khenthuong']['cancel'] ?></button>
                <button type="submit" name="add_khenthuong" class="btn btn-primary"><?= $lang['khenthuong']['submit'] ?></button>
            </div>
        </form>
    </div>
</div>

<div id="editKhenthuongModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3><?= $lang['khenthuong']['edit_title'] ?></h3>
            <button class="modal-close" onclick="closeModal('editKhenthuongModal')">&times;</button>
        </div>
        <form method="POST" class="modal-body" id="editKhenthuongForm">
            <input type="hidden" name="update_khenthuong" value="1">
            <input type="hidden" name="khenthuong_id" value="">
            <div class="form-group">
                <label><?= $lang['khenthuong']['student'] ?></label>
                <div class="student-autocomplete-wrapper" data-name="id_sinhvien">
                    <input type="hidden" name="id_sinhvien" value="">
                    <input type="text"
                           class="student-autocomplete"
                           placeholder="<?= htmlspecialchars($lang['khenthuong']['student_search']) ?>"
                           autocomplete="off"
                           required>
                    <div class="student-autocomplete-list" role="listbox"></div>
                </div>
            </div>
            <div class="form-group">
                <label><?= $lang['khenthuong']['type'] ?></label>
                <select name="loai" required>
                    <option value="Khen thưởng"><?= $lang['khenthuong']['type_reward'] ?></option>
                    <option value="Kỷ luật"><?= $lang['khenthuong']['type_discipline'] ?></option>
                </select>
            </div>
            <div class="form-group">
                <label><?= $lang['khenthuong']['reason'] ?></label>
                <textarea name="ly_do" rows="4" required></textarea>
            </div>
            <div class="form-group">
                <label><?= $lang['khenthuong']['date'] ?></label>
                <input type="date" name="ngay" required>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('editKhenthuongModal')"><?= $lang['khenthuong']['cancel'] ?></button>
                <button type="submit" class="btn btn-primary"><?= $lang['khenthuong']['update_submit'] ?></button>
            </div>
        </form>
    </div>
</div>

<div id="importKhenthuongModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3><?= $lang['khenthuong']['import_title'] ?></h3>
            <button class="modal-close" onclick="closeModal('importKhenthuongModal')">&times;</button>
        </div>
        <form method="POST" enctype="multipart/form-data" class="modal-body">
            <div class="alert alert-info">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <circle cx="12" cy="12" r="10"></circle>
                    <line x1="12" y1="16" x2="12" y2="12"></line>
                    <line x1="12" y1="8" x2="12.01" y2="8"></line>
                </svg>
                <div>
                    <strong><?= $lang['khenthuong']['import_instruction'] ?></strong>
                    <p><?= $lang['khenthuong']['import_note'] ?></p>
                    <a href="dashboard.php?p=<?= SecureAccess::encryptPage('khenthuong') ?>&download_template=1" class="download-link">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                            <polyline points="7 10 12 15 17 10"></polyline>
                            <line x1="12" y1="15" x2="12" y2="3"></line>
                        </svg>
                        <?= $lang['khenthuong']['download_template'] ?>
                    </a>
                </div>
            </div>
            <div class="form-group">
                <label><?= $lang['khenthuong']['import_file_label'] ?></label>
                <input type="file" name="excel_file" accept=".csv" required class="form-control">
                <small><?= $lang['khenthuong']['import_file_hint'] ?></small>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('importKhenthuongModal')"><?= $lang['khenthuong']['cancel'] ?></button>
                <button type="submit" name="import_excel" class="btn btn-primary"><?= $lang['khenthuong']['import_submit'] ?></button>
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
function toggleSelectAllKhenthuong(source) {
    const checkboxes = document.querySelectorAll('.khenthuong-checkbox');
    checkboxes.forEach(cb => {
        cb.checked = source.checked;
    });
    updateDeleteButtonKhenthuong();
}

function updateDeleteButtonKhenthuong() {
    const selected = document.querySelectorAll('.khenthuong-checkbox:checked');
    const deleteBtn = document.getElementById('deleteSelectedKhenthuong');
    const exportBtn = document.getElementById('exportSelectedKhenthuong');
    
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

function syncCheckboxesKhenthuong(checkbox) {
    const khenthuongId = checkbox.dataset.khenthuongId;
    const exportForm = document.getElementById('exportForm');
    const deleteForm = document.getElementById('khenthuongBulkForm');
    
    let exportCheckbox = exportForm.querySelector(`input[value="${khenthuongId}"]`);
    let deleteCheckbox = deleteForm.querySelector(`input[value="${khenthuongId}"]`);
    
    if (!exportCheckbox) {
        exportCheckbox = document.createElement('input');
        exportCheckbox.type = 'checkbox';
        exportCheckbox.name = 'selected_ids[]';
        exportCheckbox.value = khenthuongId;
        exportCheckbox.checked = checkbox.checked;
        exportForm.appendChild(exportCheckbox);
    } else {
        exportCheckbox.checked = checkbox.checked;
    }
    
    if (deleteCheckbox) {
        deleteCheckbox.checked = checkbox.checked;
    }
}

function exportSelectedKhenthuong() {
    const exportBtn = document.getElementById('exportSelectedKhenthuong');
    if (!exportBtn || exportBtn.classList.contains('disabled')) {
        return;
    }
    const checkboxes = document.querySelectorAll('.khenthuong-checkbox:checked');
    if (checkboxes.length === 0) {
        alert('Vui lòng chọn ít nhất một bản ghi khen thưởng/kỷ luật để xuất Excel');
        return;
    }
    document.getElementById('exportForm').submit();
}

document.addEventListener('DOMContentLoaded', function() {
    const checkboxes = document.querySelectorAll('.khenthuong-checkbox');
    checkboxes.forEach(cb => {
        syncCheckboxesKhenthuong(cb);
    });
});

function deleteSelectedKhenthuong() {
    const button = document.getElementById('deleteSelectedKhenthuong');
    if (!button || button.classList.contains('disabled')) {
        return;
    }
    if (confirm('<?= $lang['khenthuong']['confirm_delete_selected'] ?>')) {
        document.getElementById('khenthuongBulkForm').submit();
    }
}

function deleteSingleKhenthuong(id) {
    if (confirm('<?= $lang['khenthuong']['confirm_delete'] ?>')) {
        document.getElementById('deleteKhenthuongId').value = id;
        document.getElementById('deleteKhenthuongForm').submit();
    }
}

function openEditKhenthuongModal(button) {
    if (!button) {
        return;
    }
    const form = document.getElementById('editKhenthuongForm');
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

    setValue('input[name="khenthuong_id"]', button.dataset.id || '');
    const studentWrapper = form.querySelector('.student-autocomplete-wrapper');
    setStudentSelection(studentWrapper, button.dataset.student || '');
    setValue('select[name="loai"]', button.dataset.type || 'Khen thưởng');
    setValue('textarea[name="ly_do"]', button.dataset.reason || '');
    setValue('input[name="ngay"]', button.dataset.date || '');

    if (typeof showModal === 'function') {
        showModal('editKhenthuongModal');
    } else {
        document.getElementById('editKhenthuongModal').classList.add('active');
    }
}

function setStudentSelection(wrapper, studentId) {
    if (!wrapper) {
        return;
    }
    const hidden = wrapper.querySelector('input[type="hidden"][name="id_sinhvien"]');
    const input = wrapper.querySelector('.student-autocomplete');
    if (!hidden || !input) {
        return;
    }
    const student = studentOptionsMap[parseInt(studentId, 10)] || null;
    if (student) {
        hidden.value = student.id;
        input.value = `${student.code} - ${student.name}`;
        input.dataset.lastValid = input.value;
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
            empty.textContent = '<?= addslashes($lang['khenthuong']['student_no_results']) ?>';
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
                        input.setCustomValidity('<?= addslashes($lang['khenthuong']['student_invalid']) ?>');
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
                input.setCustomValidity('<?= addslashes($lang['khenthuong']['student_invalid']) ?>');
                input.reportValidity();
            }
        });
    }

    wrapper.dataset.initialized = 'true';
}

document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('.student-autocomplete-wrapper').forEach(function(wrapper) {
        initStudentAutocomplete(wrapper);
    });
});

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
</script>

