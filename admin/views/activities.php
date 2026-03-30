<?php
require_once ROOT_PATH . 'core/PushNotification.php';
require_once ROOT_PATH . 'admin/controllers/MailController.php';

$db = Database::getInstance()->getConnection();
$mailController = new MailController();
$trashStmt = $db->prepare("INSERT INTO thungrac (table_name, deleted_data) VALUES (?, ?)");
$moveToTrash = function ($table, $data) use ($trashStmt) {
    $trashStmt->execute([$table, json_encode($data, JSON_UNESCAPED_UNICODE)]);
};

$deleteActivityCascade = function ($activityId) use ($db, $moveToTrash) {
    $activityStmt = $db->prepare("SELECT * FROM hoatdong WHERE id = ?");
    $activityStmt->execute([$activityId]);
    $activity = $activityStmt->fetch();
    if (!$activity) {
        return false;
    }

    $moveToTrash('hoatdong', $activity);

    $registrationStmt = $db->prepare("SELECT * FROM thamgia WHERE id_hoatdong = ?");
    $registrationStmt->execute([$activityId]);
    $registrations = $registrationStmt->fetchAll();

    $basePoints = is_numeric($activity['diem'] ?? null) ? (int)$activity['diem'] : 0;
    if ($basePoints <= 0) {
        $basePoints = 1;
    }
    $timestamp = strtotime($activity['ngay_dienra'] ?? 'now');
    if ($timestamp === false) {
        $timestamp = time();
    }
    $year = (int)date('Y', $timestamp);
    $month = (int)date('n', $timestamp);
    $academicYear = ($month >= 8)
        ? ($year . '-' . ($year + 1))
        : (($year - 1) . '-' . $year);
    $activityName = trim($activity['ten_hoatdong'] ?? '') !== '' ? $activity['ten_hoatdong'] : 'Đoàn';
    $noteLine = '+' . $basePoints . ' điểm từ hoạt động ' . $activityName . ' (' . date('d/m/Y', $timestamp) . ')';

    $pointsSelectStmt = $db->prepare('SELECT id, diem, ghi_chu FROM diem_doanvien WHERE id_sinhvien = ? AND nam_hoc = ? LIMIT 1');
    $pointsUpdateStmt = $db->prepare('UPDATE diem_doanvien SET diem = ?, ghi_chu = ? WHERE id = ?');
    $pointsDeleteStmt = $db->prepare('DELETE FROM diem_doanvien WHERE id = ?');

    if (!empty($registrations)) {
        foreach ($registrations as $registration) {
            $moveToTrash('thamgia', $registration);

            if (($registration['trang_thai'] ?? '') === 'approved') {
                $studentId = (int)($registration['id_sinhvien'] ?? 0);
                if ($studentId > 0) {
                    $pointsSelectStmt->execute([$studentId, $academicYear]);
                    $existingPoints = $pointsSelectStmt->fetch();
                    if ($existingPoints) {
                        $currentScore = is_numeric($existingPoints['diem']) ? (int)$existingPoints['diem'] : 0;
                        $newScore = max(0, $currentScore - $basePoints);
                        $existingNote = trim($existingPoints['ghi_chu'] ?? '');
                        $updatedNote = '';
                        if ($existingNote !== '') {
                            $noteLines = preg_split("/\r\n|\n|\r/", $existingNote);
                            $noteLines = array_map('trim', array_filter($noteLines, static function ($line) {
                                return trim($line) !== '';
                            }));
                            $removed = false;
                            $filteredLines = [];
                            foreach ($noteLines as $line) {
                                if (!$removed && $line === $noteLine) {
                                    $removed = true;
                                    continue;
                                }
                                $filteredLines[] = $line;
                            }
                            $updatedNote = implode("\n", $filteredLines);
                        }

                        if ($newScore <= 0 && $updatedNote === '') {
                            $pointsDeleteStmt->execute([$existingPoints['id']]);
                        } else {
                            $pointsUpdateStmt->execute([$newScore, $updatedNote, $existingPoints['id']]);
                        }
                    }
                }
            }
        }
        $deleteRegistrations = $db->prepare("DELETE FROM thamgia WHERE id_hoatdong = ?");
        $deleteRegistrations->execute([$activityId]);
    }

    $deleteActivity = $db->prepare("DELETE FROM hoatdong WHERE id = ?");
    $deleteActivity->execute([$activityId]);
    return true;
};

$awardActivityPoints = function ($studentId, $activityDate, $points, $activityName = '') use ($db) {
    $studentId = (int)$studentId;
    if ($studentId <= 0) {
        return;
    }
    $basePoints = is_numeric($points) ? (int)$points : 0;
    if ($basePoints <= 0) {
        $basePoints = 1;
    }
    $timestamp = strtotime($activityDate ?: 'now');
    if ($timestamp === false) {
        $timestamp = time();
    }
    $year = (int)date('Y', $timestamp);
    $month = (int)date('n', $timestamp);
    $academicYear = ($month >= 8)
        ? ($year . '-' . ($year + 1))
        : (($year - 1) . '-' . $year);
    $noteLine = '+' . $basePoints . ' điểm từ hoạt động ' . ($activityName ?: 'Đoàn') . ' (' . date('d/m/Y', $timestamp) . ')';

    $scoreStmt = $db->prepare('SELECT id, diem, ghi_chu FROM diem_doanvien WHERE id_sinhvien = ? AND nam_hoc = ? LIMIT 1');
    $scoreStmt->execute([$studentId, $academicYear]);
    $existing = $scoreStmt->fetch();
    if ($existing) {
        $currentScore = is_numeric($existing['diem']) ? (int)$existing['diem'] : 0;
        $newScore = min(100, $currentScore + $basePoints);
        $existingNote = trim($existing['ghi_chu'] ?? '');
        $updatedNote = $existingNote !== '' ? $existingNote . "\n" . $noteLine : $noteLine;
        $updateStmt = $db->prepare('UPDATE diem_doanvien SET diem = ?, ghi_chu = ? WHERE id = ?');
        $updateStmt->execute([$newScore, $updatedNote, $existing['id']]);
    } else {
        $insertStmt = $db->prepare('INSERT INTO diem_doanvien (id_sinhvien, nam_hoc, diem, ghi_chu) VALUES (?, ?, ?, ?)');
        $insertStmt->execute([$studentId, $academicYear, min(100, $basePoints), $noteLine]);
    }
};

$errors = [];
$importWarnings = [];
$importErrorMessage = null;
$exportFileName = 'activities_' . date('Ymd_His') . '.csv';

$normalizeDate = function ($value) {
    $trim = trim($value ?? '');
    if ($trim === '') {
        return null;
    }
    $timestamp = strtotime($trim);
    if ($timestamp === false) {
        return null;
    }
    return date('Y-m-d', $timestamp);
};

$normalizePoints = function ($value) {
    $points = is_numeric($value) ? (int)$value : 1;
    if ($points < 0) {
        $points = 0;
    }
    if ($points > 100) {
        $points = 100;
    }
    return $points;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_activity'])) {
        $data = [
            'ten_hoatdong' => Helper::sanitize($_POST['ten_hoatdong']),
            'ngay_dienra' => Helper::sanitize($_POST['ngay_dienra']),
            'mota' => Helper::sanitize($_POST['mota']),
            'diem' => (int)$_POST['diem']
        ];
        $stmt = $db->prepare("INSERT INTO hoatdong (ten_hoatdong, ngay_dienra, mota, diem) VALUES (?, ?, ?, ?)");
        $stmt->execute(array_values($data));
        $success = $lang['activities']['success_add'];

        PushNotification::notifyAll(
            'Hoạt động mới',
            $data['ten_hoatdong'],
            [
                'type' => 'activity',
                'activity_id' => (int)$db->lastInsertId(),
            ]
        );
    }

    if (isset($_POST['add_activities_list'])) {
        $activitiesList = $_POST['activities_list'] ?? [];
        $addedCount = 0;
        $errorsList = [];
        
        if (!empty($activitiesList) && is_array($activitiesList)) {
            $stmt = $db->prepare("INSERT INTO hoatdong (ten_hoatdong, ngay_dienra, mota, diem) VALUES (?, ?, ?, ?)");
            
            foreach ($activitiesList as $index => $activity) {
                $name = trim(Helper::sanitize($activity['ten_hoatdong'] ?? ''));
                $date = trim(Helper::sanitize($activity['ngay_dienra'] ?? ''));
                $description = trim(Helper::sanitize($activity['mota'] ?? ''));
                $points = isset($activity['diem']) ? (int)$activity['diem'] : 0;
                
                if ($name === '' || $date === '') {
                    $errorsList[] = "Dòng " . ($index + 1) . ": Thiếu tên hoặc ngày diễn ra";
                    continue;
                }
                
                if ($points < 0) {
                    $points = 0;
                }
                if ($points > 100) {
                    $points = 100;
                }
                
                try {
                    $stmt->execute([$name, $date, $description, $points]);
                    $addedCount++;
                    
                    PushNotification::notifyAll(
                        'Hoạt động mới',
                        $name,
                        [
                            'type' => 'activity',
                            'activity_id' => (int)$db->lastInsertId(),
                        ]
                    );
                } catch (Exception $e) {
                    $errorsList[] = "Dòng " . ($index + 1) . ": " . $e->getMessage();
                }
            }
            
            if ($addedCount > 0) {
                $success = "Đã thêm thành công {$addedCount} hoạt động";
                if (!empty($errorsList)) {
                    $success .= ". " . implode('; ', $errorsList);
                }
            } else {
                $errors = array_merge($errors ?? [], $errorsList);
            }
        } else {
            $errors[] = 'Không có dữ liệu hoạt động để thêm';
        }
    }

    if (isset($_POST['update_activity'])) {
        $activityId = (int)($_POST['activity_id'] ?? 0);
        $name = Helper::sanitize($_POST['ten_hoatdong'] ?? '');
        $date = Helper::sanitize($_POST['ngay_dienra'] ?? '');
        $description = Helper::sanitize($_POST['mota'] ?? '');
        $points = isset($_POST['diem']) ? (int)$_POST['diem'] : 0;
        if ($points < 0) {
            $points = 0;
        }
        if ($points > 100) {
            $points = 100;
        }

        if ($activityId <= 0 || $name === '' || $date === '') {
            $errors[] = $lang['common']['required'];
        } else {
            $stmt = $db->prepare("UPDATE hoatdong SET ten_hoatdong = ?, ngay_dienra = ?, mota = ?, diem = ? WHERE id = ?");
            $stmt->execute([$name, $date, $description, $points, $activityId]);
            $success = $lang['activities']['success_update'];
        }
    }
    
    if (isset($_POST['delete_activity'])) {
        $activityId = (int)($_POST['activity_id'] ?? 0);
        if ($activityId > 0 && $deleteActivityCascade($activityId)) {
            $success = $lang['activities']['success_delete'];
        }
    }

    if (isset($_POST['export_selected'])) {
        if (!empty($_POST['selected_ids']) && is_array($_POST['selected_ids'])) {
            $selectedIds = array_map('intval', $_POST['selected_ids']);
            $placeholders = implode(',', array_fill(0, count($selectedIds), '?'));
            
            $stmt = $db->prepare("SELECT id, ten_hoatdong, ngay_dienra, mota, diem FROM hoatdong WHERE id IN ($placeholders) ORDER BY ngay_dienra DESC");
            $stmt->execute($selectedIds);
            $activities = $stmt->fetchAll();
            
            if (!empty($activities)) {
                ob_clean();
                header('Content-Type: text/csv; charset=utf-8');
                header('Content-Disposition: attachment; filename=hoatdong_export_selected_' . date('Y-m-d') . '.csv');
                
                $output = fopen('php://output', 'w');
                fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
                
                fputcsv($output, ['ID', 'Tên Hoạt Động', 'Ngày Diễn Ra', 'Mô Tả', 'Điểm']);
                
                foreach ($activities as $activity) {
                    fputcsv($output, [
                        $activity['id'],
                        $activity['ten_hoatdong'],
                        $activity['ngay_dienra'],
                        $activity['mota'] ?? '',
                        $activity['diem']
                    ]);
                }
                
                fclose($output);
                exit();
            }
        }
        $errors[] = 'Vui lòng chọn ít nhất một hoạt động để xuất Excel';
    }
    
    if (isset($_POST['delete_selected']) && !empty($_POST['selected_ids']) && is_array($_POST['selected_ids'])) {
        $deleted = 0;
        foreach ($_POST['selected_ids'] as $activityId) {
            $id = (int)$activityId;
            if ($id > 0 && $deleteActivityCascade($id)) {
                $deleted++;
            }
        }
        if ($deleted > 0) {
            $success = str_replace('{count}', $deleted, $lang['activities']['success_delete_selected']);
        }
    }
    
    if (isset($_POST['approve_registration'])) {
        $registrationId = (int)($_POST['registration_id'] ?? 0);
        if ($registrationId > 0) {
            $infoStmt = $db->prepare("SELECT tg.id, tg.trang_thai, tg.id_sinhvien, tg.id_hoatdong, hd.ten_hoatdong, hd.ngay_dienra, hd.diem
                                      FROM thamgia tg
                                      LEFT JOIN hoatdong hd ON tg.id_hoatdong = hd.id
                                      WHERE tg.id = ? LIMIT 1");
            $infoStmt->execute([$registrationId]);
            $registration = $infoStmt->fetch();
            if ($registration) {
                if ($registration['trang_thai'] !== 'approved') {
                    $updateStmt = $db->prepare("UPDATE thamgia SET trang_thai = 'approved', ngay_duyet = NOW() WHERE id = ?");
                    $updateStmt->execute([$registrationId]);
                    $awardActivityPoints(
                        $registration['id_sinhvien'] ?? 0,
                        $registration['ngay_dienra'] ?? null,
                        $registration['diem'] ?? 1,
                        $registration['ten_hoatdong'] ?? ''
                    );

                    $studentInfo = null;
                    if (!empty($registration['id_sinhvien'])) {
                        $studentStmt = $db->prepare("SELECT hoten, email FROM sinhvien WHERE id = ? LIMIT 1");
                        $studentStmt->execute([$registration['id_sinhvien']]);
                        $studentInfo = $studentStmt->fetch();
                    }

                    if ($studentInfo && !empty($studentInfo['email'])) {
                        $activityName = $registration['ten_hoatdong'] ?? '';
                        $activityDate = '';
                        if (!empty($registration['ngay_dienra'])) {
                            $timestamp = strtotime($registration['ngay_dienra']);
                            if ($timestamp !== false) {
                                $activityDate = date('d/m/Y', $timestamp);
                            }
                        }
                        $subject = 'Thông báo duyệt tham gia hoạt động: ' . $activityName;
                        $bodyParts = [
                            '<p>Chào ' . htmlspecialchars($studentInfo['hoten'] ?? '', ENT_QUOTES, 'UTF-8') . ',</p>',
                            '<p>Đăng ký tham gia hoạt động <strong>' . htmlspecialchars($activityName, ENT_QUOTES, 'UTF-8') . '</strong> của bạn đã được <strong>DUYỆT</strong>.</p>',
                        ];
                        if ($activityDate !== '') {
                            $bodyParts[] = '<p>Thời gian diễn ra: <strong>' . $activityDate . '</strong>.</p>';
                        }
                        $bodyParts[] = '<p>Hẹn gặp bạn tại sự kiện!</p>';
                        $bodyParts[] = '<p>Trân trọng,<br>Ban tổ chức</p>';

                        $mailController->sendEmail(
                            $studentInfo['email'],
                            $subject,
                            implode("\n", $bodyParts)
                        );
                    }
                }
                $success = $lang['activities']['success_approve'];
            }
        }
    }

    if (isset($_POST['import_excel']) && isset($_FILES['excel_file'])) {
        $file = $_FILES['excel_file'];
        $rows = Helper::readSpreadsheet($file, $importWarnings, $importErrorMessage);
        if (empty($rows)) {
            $errors[] = $importErrorMessage ?? ($lang['activities']['import_invalid_type'] ?? 'Không thể import file.');
        } else {
            $header = array_shift($rows);
            $header = Helper::normalizeSpreadsheetHeader($header);
            $headerIndex = Helper::buildSpreadsheetHeaderIndex($header);

            $colName = Helper::resolveSpreadsheetColumn($headerIndex, ['tenhoatdong', 'ten_hoat_dong', 'ten', 'name'], $header);
            $colDate = Helper::resolveSpreadsheetColumn($headerIndex, ['ngay_dienra', 'ngaydienra', 'date', 'thoigian'], $header);
            $colPoint = Helper::resolveSpreadsheetColumn($headerIndex, ['diem', 'point', 'score'], $header);
            $colNote = Helper::resolveSpreadsheetColumn($headerIndex, ['ghi_chu', 'ghichu', 'note', 'mota'], $header);
            $colDescription = Helper::resolveSpreadsheetColumn($headerIndex, ['mo_ta', 'mota', 'description'], $header);
            $colKhoi = Helper::resolveSpreadsheetColumn($headerIndex, ['khoi', 'group', 'khoi_truong', 'khoi_to_chuc'], $header);
            $colDiaDiem = Helper::resolveSpreadsheetColumn($headerIndex, ['dia_diem', 'diadiem', 'location'], $header);
            $colHanDangKy = Helper::resolveSpreadsheetColumn($headerIndex, ['han_dangky', 'han_dang_ky', 'handangky', 'deadline'], $header);
            $colSoLuong = Helper::resolveSpreadsheetColumn($headerIndex, ['so_luong', 'soluong', 'limit'], $header);
            $colNguoiPhuTrach = Helper::resolveSpreadsheetColumn($headerIndex, ['nguoi_phu_trach', 'nguoiphutrach', 'phu_trach', 'contact'], $header);
            $colTrangThai = Helper::resolveSpreadsheetColumn($headerIndex, ['trang_thai', 'trangthai', 'status'], $header);
            $colGioMoCua = Helper::resolveSpreadsheetColumn($headerIndex, ['gio_mo_cua', 'giomocua', 'start_time', 'starttime'], $header);
            $colGioDongCua = Helper::resolveSpreadsheetColumn($headerIndex, ['gio_dong_cua', 'giodongcua', 'end_time', 'endtime'], $header);

            if ($colName === null || $colDate === null) {
                $errors[] = $lang['activities']['import_missing'] ?? 'Thiếu cột tên hoạt động hoặc ngày diễn ra.';
            } else {
                $count = 0;
                $invalidDates = 0;
                $duplicateCount = 0;
                $duplicateSamples = [];
                $existsStmt = $db->prepare('SELECT id FROM hoatdong WHERE LOWER(ten_hoatdong) = LOWER(?) AND ngay_dienra = ? LIMIT 1');
                $stmt = $db->prepare("INSERT INTO hoatdong (ten_hoatdong, ngay_dienra, mota, diem) VALUES (?, ?, ?, ?)");

                foreach ($rows as $row) {
                    $tenHoatdong = Helper::sanitize(Helper::ensureUtf8($row[$colName] ?? ''));
                    $ngayDienra = Helper::sanitize(Helper::ensureUtf8($row[$colDate] ?? ''));
                    if ($tenHoatdong === '' || $ngayDienra === '') {
                        continue;
                    }

                    $timestamp = strtotime($ngayDienra);
                    if ($timestamp === false) {
                        $invalidDates++;
                        continue;
                    }
                    $ngayFormatted = date('Y-m-d', $timestamp);

                    $existsStmt->execute([$tenHoatdong, $ngayFormatted]);
                    if ($existsStmt->fetchColumn()) {
                        $duplicateCount++;
                        if (count($duplicateSamples) < 5) {
                            $duplicateSamples[] = $tenHoatdong . ' (' . date('d/m/Y', strtotime($ngayFormatted)) . ')';
                        }
                        continue;
                    }

                    $diem = 0;
                    if ($colPoint !== null) {
                        $value = Helper::ensureUtf8($row[$colPoint] ?? '');
                        if ($value !== '' && is_numeric($value)) {
                            $diem = (int)$value;
                        }
                    }

                    $parts = [];
                    if ($colDescription !== null) {
                        $desc = Helper::sanitize(Helper::ensureUtf8($row[$colDescription] ?? ''));
                        if ($desc !== '') {
                            $parts[] = $desc;
                        }
                    }
                    if ($colNote !== null) {
                        $ghiChu = Helper::sanitize(Helper::ensureUtf8($row[$colNote] ?? ''));
                        if ($ghiChu !== '') {
                            $parts[] = $ghiChu;
                        }
                    }
                    if ($colDiaDiem !== null) {
                        $diaDiem = Helper::sanitize(Helper::ensureUtf8($row[$colDiaDiem] ?? ''));
                        if ($diaDiem !== '') {
                            $parts[] = 'Địa điểm: ' . $diaDiem;
                        }
                    }
                    if ($colKhoi !== null) {
                        $khoi = Helper::sanitize(Helper::ensureUtf8($row[$colKhoi] ?? ''));
                        if ($khoi !== '') {
                            $parts[] = 'Khối phụ trách: ' . $khoi;
                        }
                    }
                    if ($colNguoiPhuTrach !== null) {
                        $nguoiPhuTrach = Helper::sanitize(Helper::ensureUtf8($row[$colNguoiPhuTrach] ?? ''));
                        if ($nguoiPhuTrach !== '') {
                            $parts[] = 'Phụ trách: ' . $nguoiPhuTrach;
                        }
                    }
                    if ($colHanDangKy !== null) {
                        $hanDangky = Helper::sanitize(Helper::ensureUtf8($row[$colHanDangKy] ?? ''));
                        if ($hanDangky !== '') {
                            $deadlineTs = strtotime($hanDangky);
                            $deadlineFormatted = $deadlineTs !== false ? date('d/m/Y', $deadlineTs) : $hanDangky;
                            $parts[] = 'Hạn đăng ký: ' . $deadlineFormatted;
                        }
                    }
                    if ($colSoLuong !== null) {
                        $value = $row[$colSoLuong] ?? '';
                        if ($value !== '' && is_numeric($value)) {
                            $parts[] = 'Giới hạn: ' . (int)$value . ' người';
                        }
                    }
                    if ($colTrangThai !== null) {
                        $statusValue = Helper::sanitize(Helper::ensureUtf8($row[$colTrangThai] ?? ''));
                        if ($statusValue !== '') {
                            $parts[] = 'Trạng thái: ' . $statusValue;
                        }
                    }
                    if ($colGioMoCua !== null) {
                        $timeValue = trim($row[$colGioMoCua] ?? '');
                        if ($timeValue !== '') {
                            $timeTs = strtotime($timeValue);
                            $parts[] = 'Giờ bắt đầu: ' . ($timeTs !== false ? date('H:i', $timeTs) : $timeValue);
                        }
                    }
                    if ($colGioDongCua !== null) {
                        $timeValue = trim($row[$colGioDongCua] ?? '');
                        if ($timeValue !== '') {
                            $timeTs = strtotime($timeValue);
                            $parts[] = 'Giờ kết thúc: ' . ($timeTs !== false ? date('H:i', $timeTs) : $timeValue);
                        }
                    }

                    $description = implode("\n", array_filter($parts));

                    $stmt->execute([$tenHoatdong, $ngayFormatted, $description, $diem]);
                    $count++;
                }

                if ($count > 0) {
                    $success = str_replace('{count}', $count, $lang['activities']['import_success'] ?? "Đã import {$count} hoạt động.");
                } else {
                    $errors[] = $lang['activities']['import_empty'] ?? 'Không có hoạt động nào được import.';
                }

                if ($invalidDates > 0) {
                    $importWarnings[] = $lang['activities']['import_invalid_dates'] ?? ("Bỏ qua {$invalidDates} dòng vì ngày diễn ra không hợp lệ.");
                }
                if ($duplicateCount > 0) {
                    $message = "Bỏ qua {$duplicateCount} dòng vì hoạt động đã tồn tại.";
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
$dateFrom = trim($_GET['date_from'] ?? '');
$dateTo = trim($_GET['date_to'] ?? '');

$conditions = [];
$params = [];

if ($search !== '') {
    $conditions[] = 'ten_hoatdong LIKE ?';
    $params[] = '%' . $search . '%';
}

if ($dateFrom !== '') {
    $conditions[] = 'ngay_dienra >= ?';
    $params[] = $dateFrom;
}

if ($dateTo !== '') {
    $conditions[] = 'ngay_dienra <= ?';
    $params[] = $dateTo;
}

// Phân trang
$perPage = 20;
$currentPage = max(1, (int)($_GET['page'] ?? 1));
$offset = ($currentPage - 1) * $perPage;

try {
    // Đếm tổng số bản ghi
    $countSql = "SELECT COUNT(*) FROM hoatdong";
    if (!empty($conditions)) {
        $countSql .= ' WHERE ' . implode(' AND ', $conditions);
    }
    $countStmt = $db->prepare($countSql);
    $countStmt->execute($params);
    $totalActivities = (int)$countStmt->fetchColumn();
    
    // Lấy dữ liệu có phân trang
    $sql = "SELECT * FROM hoatdong";
    if (!empty($conditions)) {
        $sql .= ' WHERE ' . implode(' AND ', $conditions);
    }
    $sql .= ' ORDER BY id DESC';
    $sql .= ' LIMIT ? OFFSET ?';
    
    $params[] = $perPage;
    $params[] = $offset;
    
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $activities = $stmt->fetchAll();
    
    // Tính số trang
    $totalPages = max(1, ceil($totalActivities / $perPage));
} catch (\Exception $e) {
    error_log('Error fetching activities: ' . $e->getMessage());
    $activities = [];
    $totalActivities = 0;
    $totalPages = 1;
    $currentPage = 1;
    if (!isset($errors) || !is_array($errors)) {
        $errors = [];
    }
    $errors[] = 'Lỗi khi tải danh sách hoạt động: ' . $e->getMessage();
}
$registrations = $db->query("SELECT t.*, s.hoten, s.ma_sinhvien, h.ten_hoatdong 
                             FROM thamgia t 
                             JOIN sinhvien s ON t.id_sinhvien = s.id 
                             JOIN hoatdong h ON t.id_hoatdong = h.id 
                             WHERE t.trang_thai = 'pending' 
                             ORDER BY t.ngay_thamgia DESC")->fetchAll();
?>

<div class="page-header">
    <h2><?= $lang['activities']['title'] ?></h2>
    <div class="quick-actions">
        <button class="quick-actions-btn" type="button" onclick="toggleQuickActions(event, 'activityActions')">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <line x1="4" y1="6" x2="20" y2="6"></line>
                <line x1="4" y1="12" x2="20" y2="12"></line>
                <line x1="4" y1="18" x2="14" y2="18"></line>
            </svg>
            <?= $lang['activities']['quick_actions'] ?>
        </button>
        <div class="quick-actions-menu" id="activityActions">
            <button type="button" onclick="showModal('addActivityModal')">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <line x1="12" y1="5" x2="12" y2="19"></line>
                    <line x1="5" y1="12" x2="19" y2="12"></line>
                </svg>
                <?= $lang['activities']['quick_add'] ?>
            </button>
            <button type="button" onclick="showModal('addActivitiesListModal')">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M8 6h13"></path>
                    <path d="M8 12h13"></path>
                    <path d="M8 18h13"></path>
                    <path d="M3 6h.01"></path>
                    <path d="M3 12h.01"></path>
                    <path d="M3 18h.01"></path>
                </svg>
                Thêm nhiều hoạt động
            </button>
            <button type="button" onclick="showModal('importActivityModal')">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                    <polyline points="17 8 12 3 7 8"></polyline>
                    <line x1="12" y1="3" x2="12" y2="15"></line>
                </svg>
                <?= $lang['activities']['quick_import'] ?>
            </button>
            <a href="dashboard.php?p=<?= SecureAccess::encryptPage('activities') ?>&export_excel=1">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                    <polyline points="7 10 12 15 17 10"></polyline>
                    <line x1="12" y1="15" x2="12" y2="3"></line>
                </svg>
                Xuất Excel tất cả
            </a>
            <button type="button" class="disabled" id="exportSelectedActivities" onclick="exportSelectedActivities()">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                    <polyline points="7 10 12 15 17 10"></polyline>
                    <line x1="12" y1="15" x2="12" y2="3"></line>
                </svg>
                <span class="quick-action-label">Xuất Excel đã chọn</span>
            </button>
            <button type="button" class="danger disabled" id="deleteSelectedActivities" data-default="<?= $lang['activities']['quick_delete'] ?>" onclick="deleteSelectedActivities()">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <polyline points="3 6 5 6 21 6"></polyline>
                    <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
                </svg>
                <?= $lang['activities']['quick_delete'] ?>
            </button>
        </div>
    </div>
</div>

<?php $isFilterActive = ($search !== '' || $dateFrom !== '' || $dateTo !== ''); ?>
<div class="filter-bar">
    <button type="button" class="filter-toggle <?= $isFilterActive ? 'active' : '' ?>" onclick="toggleFilter(event, 'activitiesFilter')">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M3 4h18"></path>
            <path d="M8 8h8"></path>
            <path d="M10 12h4"></path>
            <path d="M12 16h0"></path>
        </svg>
        <?= $lang['activities']['filter_toggle'] ?>
    </button>
    <div class="filter-panel" id="activitiesFilter" onclick="event.stopPropagation();">
        <form method="GET">
            <input type="hidden" name="page" value="activities">
            <div class="form-row">
                <div class="form-group">
                    <label><?= $lang['activities']['search_label'] ?></label>
                    <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="<?= $lang['activities']['search_placeholder'] ?>">
                </div>
                <div class="form-group">
                    <label><?= $lang['activities']['date_from'] ?></label>
                    <input type="date" name="date_from" value="<?= htmlspecialchars($dateFrom) ?>">
                </div>
                <div class="form-group">
                    <label><?= $lang['activities']['date_to'] ?></label>
                    <input type="date" name="date_to" value="<?= htmlspecialchars($dateTo) ?>">
                </div>
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary"><?= $lang['activities']['filter_apply'] ?></button>
                <a href="dashboard.php?p=<?= SecureAccess::encryptPage('activities') ?>" class="btn btn-secondary"><?= $lang['activities']['filter_reset'] ?></a>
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

<?php if (!empty($registrations)): ?>
<div class="card">
    <div class="card-header">
        <h3><?= $lang['activities']['pending_title'] ?></h3>
    </div>
    <div class="card-body">
        <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th><?= $lang['activities']['student_code'] ?></th>
                    <th><?= $lang['activities']['student_name'] ?></th>
                    <th><?= $lang['activities']['name'] ?></th>
                    <th><?= $lang['activities']['register_date'] ?></th>
                    <th><?= $lang['activities']['actions'] ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($registrations as $reg): ?>
                    <tr>
                        <td><?= htmlspecialchars($reg['ma_sinhvien']) ?></td>
                        <td><?= htmlspecialchars($reg['hoten']) ?></td>
                        <td><?= htmlspecialchars($reg['ten_hoatdong']) ?></td>
                        <td><?= Helper::formatDate($reg['ngay_thamgia']) ?></td>
                        <td>
                            <form method="POST" style="display: inline;">
                                <input type="hidden" name="registration_id" value="<?= $reg['id'] ?>">
                                <button type="submit" name="approve_registration" class="btn btn-sm btn-success"><?= $lang['activities']['approve'] ?></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </div>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <label class="checkbox-label">
            <input type="checkbox" id="selectAllActivities" onchange="toggleSelectAllActivities(this)">
            <span><?= sprintf($lang['activities']['select_all'], $totalActivities ?? count($activities)) ?></span>
        </label>
    </div>
    <div class="card-body">
        <form method="POST" id="activitiesBulkForm">
            <input type="hidden" name="delete_selected" value="1">
        <form method="POST" id="exportForm" style="display: none;">
            <input type="hidden" name="export_selected" value="1">
        </form>
            <div class="table-responsive">
            <table class="data-table data-table-compact">
            <thead>
                <tr>
                    <th width="50"><input type="checkbox" disabled></th>
                    <th><?= $lang['activities']['name'] ?></th>
                    <th><?= $lang['activities']['date'] ?></th>
                    <th><?= $lang['activities']['description'] ?></th>
                    <th><?= $lang['activities']['points'] ?></th>
                    <th><?= $lang['activities']['actions'] ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($activities)): ?>
                    <tr>
                        <td colspan="6" class="empty-state"><?= $lang['activities']['empty_state'] ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($activities as $activity): ?>
                        <tr>
                            <td>
                                <input type="checkbox" name="selected_ids[]" value="<?= $activity['id'] ?>" class="activity-checkbox" onchange="updateDeleteButtonActivities(); syncCheckboxesActivities(this)" data-activity-id="<?= $activity['id'] ?>">
                            </td>
                            <td><?= htmlspecialchars($activity['ten_hoatdong']) ?></td>
                            <td><?= Helper::formatDate($activity['ngay_dienra']) ?></td>
                            <td><?= htmlspecialchars(substr($activity['mota'], 0, 50)) ?>...</td>
                            <td><span class="badge"><?= $activity['diem'] ?></span></td>
                            <td>
                                <div class="action-buttons">
                                    <button
                                        type="button"
                                        class="btn-icon btn-edit"
                                        onclick="openEditActivityModal(this)"
                                        data-id="<?= $activity['id'] ?>"
                                        data-name="<?= htmlspecialchars($activity['ten_hoatdong'], ENT_QUOTES, 'UTF-8') ?>"
                                        data-date="<?= htmlspecialchars($activity['ngay_dienra'], ENT_QUOTES, 'UTF-8') ?>"
                                        data-description="<?= htmlspecialchars($activity['mota'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                        data-points="<?= (int)$activity['diem'] ?>"
                                    >
                                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                            <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path>
                                            <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path>
                                        </svg>
                                    </button>
                                    <form method="POST" style="display: inline;" onsubmit="return confirm('<?= $lang['common']['confirm_delete'] ?>')">
                                        <input type="hidden" name="activity_id" value="<?= $activity['id'] ?>">
                                        <button type="submit" name="delete_activity" class="btn-icon btn-delete">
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
        
        <?php if (isset($totalPages) && $totalPages > 1): ?>
        <div class="pagination">
            <div class="pagination-wrapper">
                <?php
                    $queryParams = $_GET;
                    unset($queryParams['page']);
                    $baseUrl = 'dashboard.php?p=' . SecureAccess::encryptPage('activities');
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
                (Tổng: <strong><?= number_format($totalActivities) ?></strong> hoạt động)
            </div>
        </div>
        <?php endif; ?>
        <form method="POST" id="exportForm" style="display: none;">
            <input type="hidden" name="export_selected" value="1">
        </form>
    </div>
</div>

<div id="addActivityModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3><?= $lang['activities']['add_title'] ?></h3>
            <button class="modal-close" onclick="closeModal('addActivityModal')">&times;</button>
        </div>
        <form method="POST" class="modal-body">
            <div class="form-group">
                <label><?= $lang['activities']['name'] ?></label>
                <input type="text" name="ten_hoatdong" required>
            </div>
            <div class="form-group">
                <label><?= $lang['activities']['date'] ?></label>
                <input type="date" name="ngay_dienra" required>
            </div>
            <div class="form-group">
                <label><?= $lang['activities']['description'] ?></label>
                <textarea name="mota" rows="4"></textarea>
            </div>
            <div class="form-group">
                <label><?= $lang['activities']['points'] ?></label>
                <input type="number" name="diem" value="1" min="0" max="100" required>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('addActivityModal')"><?= $lang['activities']['cancel'] ?></button>
                <button type="submit" name="add_activity" class="btn btn-primary"><?= $lang['activities']['submit'] ?></button>
            </div>
        </form>
    </div>
</div>

<div id="editActivityModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3><?= $lang['activities']['edit_title'] ?></h3>
            <button class="modal-close" onclick="closeModal('editActivityModal')">&times;</button>
        </div>
        <form method="POST" class="modal-body" id="editActivityForm">
            <input type="hidden" name="update_activity" value="1">
            <input type="hidden" name="activity_id" value="">
            <div class="form-group">
                <label><?= $lang['activities']['name'] ?></label>
                <input type="text" name="ten_hoatdong" required>
            </div>
            <div class="form-group">
                <label><?= $lang['activities']['date'] ?></label>
                <input type="date" name="ngay_dienra" required>
            </div>
            <div class="form-group">
                <label><?= $lang['activities']['description'] ?></label>
                <textarea name="mota" rows="4"></textarea>
            </div>
            <div class="form-group">
                <label><?= $lang['activities']['points'] ?></label>
                <input type="number" name="diem" min="0" max="100" required>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('editActivityModal')"><?= $lang['activities']['cancel'] ?></button>
                <button type="submit" class="btn btn-primary"><?= $lang['activities']['update_submit'] ?></button>
            </div>
        </form>
    </div>
</div>

<div id="importActivityModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3><?= $lang['activities']['import_title'] ?></h3>
            <button class="modal-close" onclick="closeModal('importActivityModal')">&times;</button>
        </div>
        <form method="POST" enctype="multipart/form-data" class="modal-body">
            <div class="alert alert-info">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <circle cx="12" cy="12" r="10"></circle>
                    <line x1="12" y1="16" x2="12" y2="12"></line>
                    <line x1="12" y1="8" x2="12.01" y2="8"></line>
                </svg>
                <div>
                    <strong><?= $lang['activities']['import_instruction'] ?></strong>
                    <p><small><?= $lang['activities']['import_note'] ?></small></p>
                    <a href="dashboard.php?p=<?= SecureAccess::encryptPage('activities') ?>&download_template=1" class="download-link">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                            <polyline points="7 10 12 15 17 10"></polyline>
                            <line x1="12" y1="15" x2="12" y2="3"></line>
                        </svg>
                        <?= $lang['activities']['download_template'] ?>
                    </a>
                </div>
            </div>
            <div class="form-group">
                <label><?= $lang['activities']['import_file_label'] ?></label>
                <input type="file" name="excel_file" accept=".csv" required>
                <small><?= $lang['activities']['import_file_hint'] ?></small>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('importActivityModal')"><?= $lang['activities']['cancel'] ?></button>
                <button type="submit" name="import_excel" class="btn btn-primary"><?= $lang['activities']['import_submit'] ?></button>
            </div>
        </form>
    </div>
</div>

<div id="addActivitiesListModal" class="modal">
    <div class="modal-content modal-large">
        <div class="modal-header">
            <h3>Thêm nhiều hoạt động</h3>
            <button class="modal-close" onclick="closeModal('addActivitiesListModal')">&times;</button>
        </div>
        <form method="POST" class="modal-body" id="addActivitiesListForm">
            <div class="alert alert-info">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <circle cx="12" cy="12" r="10"></circle>
                    <line x1="12" y1="16" x2="12" y2="12"></line>
                    <line x1="12" y1="8" x2="12.01" y2="8"></line>
                </svg>
                <div>
                    <strong>Thêm nhiều hoạt động cùng lúc</strong>
                    <p><small>Bạn có thể thêm/xóa các dòng để nhập nhiều hoạt động. Mỗi dòng là một hoạt động.</small></p>
                </div>
            </div>
            <div id="activitiesListContainer">
                <div class="activity-list-item">
                    <div class="activity-list-header">
                        <span class="activity-list-number">1</span>
                        <button type="button" class="btn-icon btn-delete" onclick="removeActivityItem(this)" style="display: none;">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <polyline points="3 6 5 6 21 6"></polyline>
                                <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
                            </svg>
                        </button>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Tên hoạt động <span class="required">*</span></label>
                            <input type="text" name="activities_list[0][ten_hoatdong]" required>
                        </div>
                        <div class="form-group">
                            <label>Ngày diễn ra <span class="required">*</span></label>
                            <input type="date" name="activities_list[0][ngay_dienra]" required>
                        </div>
                        <div class="form-group">
                            <label>Điểm</label>
                            <input type="number" name="activities_list[0][diem]" value="1" min="0" max="100">
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Mô tả</label>
                        <textarea name="activities_list[0][mota]" rows="2"></textarea>
                    </div>
                </div>
            </div>
            <div class="form-actions">
                <button type="button" class="btn btn-secondary" onclick="addActivityItem()">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <line x1="12" y1="5" x2="12" y2="19"></line>
                        <line x1="5" y1="12" x2="19" y2="12"></line>
                    </svg>
                    Thêm dòng
                </button>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('addActivitiesListModal')">Hủy</button>
                <button type="submit" name="add_activities_list" class="btn btn-primary">Thêm tất cả</button>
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

function toggleSelectAllActivities(checkbox) {
    const boxes = document.querySelectorAll('.activity-checkbox');
    boxes.forEach(cb => cb.checked = checkbox.checked);
    updateDeleteButtonActivities();
}

function updateDeleteButtonActivities() {
    const selected = document.querySelectorAll('.activity-checkbox:checked');
    const deleteBtn = document.getElementById('deleteSelectedActivities');
    const exportBtn = document.getElementById('exportSelectedActivities');
    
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

function syncCheckboxesActivities(checkbox) {
    const activityId = checkbox.dataset.activityId;
    const exportForm = document.getElementById('exportForm');
    const deleteForm = document.getElementById('activitiesBulkForm');
    
    let exportCheckbox = exportForm.querySelector(`input[value="${activityId}"]`);
    let deleteCheckbox = deleteForm.querySelector(`input[value="${activityId}"]`);
    
    if (!exportCheckbox) {
        exportCheckbox = document.createElement('input');
        exportCheckbox.type = 'checkbox';
        exportCheckbox.name = 'selected_ids[]';
        exportCheckbox.value = activityId;
        exportCheckbox.checked = checkbox.checked;
        exportForm.appendChild(exportCheckbox);
    } else {
        exportCheckbox.checked = checkbox.checked;
    }
    
    if (deleteCheckbox) {
        deleteCheckbox.checked = checkbox.checked;
    }
}

function exportSelectedActivities() {
    const exportBtn = document.getElementById('exportSelectedActivities');
    if (!exportBtn || exportBtn.classList.contains('disabled')) {
        return;
    }
    const checkboxes = document.querySelectorAll('.activity-checkbox:checked');
    if (checkboxes.length === 0) {
        alert('Vui lòng chọn ít nhất một hoạt động để xuất Excel');
        return;
    }
    document.getElementById('exportForm').submit();
}

document.addEventListener('DOMContentLoaded', function() {
    const checkboxes = document.querySelectorAll('.activity-checkbox');
    checkboxes.forEach(cb => {
        syncCheckboxesActivities(cb);
    });
});

function deleteSelectedActivities() {
    const button = document.getElementById('deleteSelectedActivities');
    if (!button || button.classList.contains('disabled')) {
        return;
    }
    if (confirm('<?= $lang['common']['confirm_delete'] ?>')) {
        document.getElementById('activitiesBulkForm').submit();
    }
}

function openEditActivityModal(button) {
    if (!button) {
        return;
    }
    const form = document.getElementById('editActivityForm');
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

    setValue('input[name="activity_id"]', button.dataset.id || '');
    setValue('input[name="ten_hoatdong"]', button.dataset.name || '');
    setValue('input[name="ngay_dienra"]', button.dataset.date || '');
    setValue('textarea[name="mota"]', button.dataset.description || '');
    setValue('input[name="diem"]', button.dataset.points || 0);

    if (typeof showModal === 'function') {
        showModal('editActivityModal');
    } else {
        document.getElementById('editActivityModal').classList.add('active');
    }
}

document.addEventListener('click', function() {
    document.querySelectorAll('.quick-actions-menu').forEach(menu => menu.classList.remove('active'));
    document.querySelectorAll('.filter-panel').forEach(panel => panel.classList.remove('active'));
});

let activityItemIndex = 1;

function addActivityItem() {
    const container = document.getElementById('activitiesListContainer');
    const newItem = document.createElement('div');
    newItem.className = 'activity-list-item';
    newItem.innerHTML = `
        <div class="activity-list-header">
            <span class="activity-list-number">${activityItemIndex + 1}</span>
            <button type="button" class="btn-icon btn-delete" onclick="removeActivityItem(this)">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <polyline points="3 6 5 6 21 6"></polyline>
                    <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
                </svg>
            </button>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label>Tên hoạt động <span class="required">*</span></label>
                <input type="text" name="activities_list[${activityItemIndex}][ten_hoatdong]" required>
            </div>
            <div class="form-group">
                <label>Ngày diễn ra <span class="required">*</span></label>
                <input type="date" name="activities_list[${activityItemIndex}][ngay_dienra]" required>
            </div>
            <div class="form-group">
                <label>Điểm</label>
                <input type="number" name="activities_list[${activityItemIndex}][diem]" value="1" min="0" max="100">
            </div>
        </div>
        <div class="form-group">
            <label>Mô tả</label>
            <textarea name="activities_list[${activityItemIndex}][mota]" rows="2"></textarea>
        </div>
    `;
    container.appendChild(newItem);
    activityItemIndex++;
    updateActivityItemNumbers();
}

function removeActivityItem(button) {
    const item = button.closest('.activity-list-item');
    if (item && document.querySelectorAll('.activity-list-item').length > 1) {
        item.remove();
        updateActivityItemNumbers();
    }
}

function updateActivityItemNumbers() {
    const items = document.querySelectorAll('.activity-list-item');
    items.forEach((item, index) => {
        const numberSpan = item.querySelector('.activity-list-number');
        if (numberSpan) {
            numberSpan.textContent = index + 1;
        }
        const removeBtn = item.querySelector('.btn-delete');
        if (removeBtn) {
            removeBtn.style.display = items.length > 1 ? '' : 'none';
        }
    });
}

document.addEventListener('DOMContentLoaded', function() {
    updateActivityItemNumbers();
});
</script>

