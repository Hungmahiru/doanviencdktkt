<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../../core/Auth.php';
require_once __DIR__ . '/../controllers/UserController.php';
require_once __DIR__ . '/../controllers/MailController.php';
require_once __DIR__ . '/../secure-access.php';
require_once __DIR__ . '/../../core/Helper.php';
$lang = require __DIR__ . '/../../config/lang_admin.php';

$auth = new Auth();
$auth->requireAdmin();

header('Content-Type: application/json; charset=UTF-8');

$db = Database::getInstance()->getConnection();
$userController = new UserController();
$mailController = new MailController();

$queueEmail = function (string $email, string $subject, string $body) use ($mailController): bool {
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    register_shutdown_function(function () use ($mailController, $email, $subject, $body) {
        try {
            $mailController->sendEmail($email, $subject, $body);
        } catch (Throwable $e) {
            error_log('students_assistant queue email failed: ' . $e->getMessage());
        }
    });

    return true;
};

$studentLoginUrl = BASE_URL . 'public/index.php?page=login';
$currentYear = date('Y');

$action = $_POST['action'] ?? ($_GET['action'] ?? '');

if ($action === '') {
    echo json_encode(['success' => false, 'message' => 'Thiếu tham số action']);
    exit();
}

try {
    switch ($action) {
        case 'search':
            $filters = [
                'ma_sinhvien' => trim($_POST['ma_sinhvien'] ?? ''),
                'hoten' => trim($_POST['hoten'] ?? ''),
                'ngay_sinh' => trim($_POST['ngay_sinh'] ?? ''),
                'id_lop' => trim($_POST['id_lop'] ?? ''),
                'email' => trim($_POST['email'] ?? ''),
                'sdt' => trim($_POST['sdt'] ?? ''),
                'trang_thai' => trim($_POST['trang_thai'] ?? '')
            ];

            $conditions = [];
            $params = [];
            if ($filters['ma_sinhvien'] !== '') {
                $conditions[] = 'sv.ma_sinhvien LIKE ?';
                $params[] = '%' . $filters['ma_sinhvien'] . '%';
            }
            if ($filters['hoten'] !== '') {
                $conditions[] = 'sv.hoten LIKE ?';
                $params[] = '%' . $filters['hoten'] . '%';
            }
            if ($filters['ngay_sinh'] !== '') {
                $conditions[] = 'sv.ngay_sinh = ?';
                $params[] = $filters['ngay_sinh'];
            }
            if ($filters['id_lop'] !== '' && $filters['id_lop'] !== 'all') {
                $conditions[] = 'sv.id_lop = ?';
                $params[] = $filters['id_lop'];
            }
            if ($filters['email'] !== '') {
                $conditions[] = 'sv.email LIKE ?';
                $params[] = '%' . $filters['email'] . '%';
            }
            if ($filters['sdt'] !== '') {
                $conditions[] = 'sv.sdt LIKE ?';
                $params[] = '%' . $filters['sdt'] . '%';
            }
            if ($filters['trang_thai'] !== '' && $filters['trang_thai'] !== 'all') {
                $conditions[] = 'sv.trang_thai = ?';
                $params[] = $filters['trang_thai'];
            }

            $sql = "SELECT sv.*, l.ten_lop, k.ten_khoa, l.nam_batdau, l.nam_ketthuc
                    FROM sinhvien sv
                    LEFT JOIN lop l ON sv.id_lop = l.id
                    LEFT JOIN khoa k ON l.id_khoa = k.id";
            if (!empty($conditions)) {
                $sql .= ' WHERE ' . implode(' AND ', $conditions);
            }
            $sql .= ' ORDER BY sv.hoten ASC';

            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            $results = $stmt->fetchAll();

            echo json_encode(['success' => true, 'data' => $results]);
            break;

        case 'add':
            $data = [
                'ma_sinhvien' => Helper::sanitize($_POST['ma_sinhvien'] ?? ''),
                'hoten' => Helper::sanitize($_POST['hoten'] ?? ''),
                'ngay_sinh' => $_POST['ngay_sinh'] ?? '',
                'gioi_tinh' => $_POST['gioi_tinh'] ?? 'Nam',
                'id_lop' => (int)($_POST['id_lop'] ?? 0),
                'email' => Helper::sanitize($_POST['email'] ?? ''),
                'sdt' => Helper::sanitize($_POST['sdt'] ?? ''),
                'password' => $_POST['password'] ?? '',
                'trang_thai' => $_POST['trang_thai'] ?? 'auto'
            ];

            if ($data['ma_sinhvien'] === '' || $data['hoten'] === '') {
                echo json_encode(['success' => false, 'message' => 'Vui lòng cung cấp tối thiểu mã sinh viên và họ tên.']);
                break;
            }

            $normalizeDate = function ($value) {
                $trim = trim($value);
                if ($trim === '') {
                    return null;
                }
                $timestamp = strtotime($trim);
                if ($timestamp === false) {
                    return false;
                }
                return date('Y-m-d', $timestamp);
            };

            $data['ngay_sinh'] = $normalizeDate($data['ngay_sinh']);

            if ($data['ngay_sinh'] === false) {
                echo json_encode(['success' => false, 'message' => 'Ngày sinh không hợp lệ.']);
                break;
            }

            if ($data['id_lop'] === 0) {
                $defaultClassStmt = $db->query("SELECT id FROM lop ORDER BY id ASC LIMIT 1");
                $defaultClassId = (int)$defaultClassStmt->fetchColumn();
                if ($defaultClassId > 0) {
                    $data['id_lop'] = $defaultClassId;
                }
            }

            if ($data['id_lop'] === 0) {
                echo json_encode(['success' => false, 'message' => 'Vui lòng chọn lớp cho sinh viên.']);
                break;
            }

            if ($data['password'] === '') {
                $data['password'] = $data['ma_sinhvien'];
            }

            $result = $userController->createUser($data);
            echo json_encode(['success' => (bool)$result, 'message' => $result ? 'Thêm sinh viên thành công.' : 'Không thể thêm sinh viên.']);
            break;

        case 'update':
            $userId = (int)($_POST['id'] ?? 0);
            if ($userId <= 0) {
                echo json_encode(['success' => false, 'message' => 'Thiếu ID sinh viên.']);
                break;
            }

            $updateData = [];
            $fields = ['hoten', 'email', 'sdt'];
            foreach ($fields as $field) {
                if (isset($_POST[$field])) {
                    $updateData[$field] = Helper::sanitize($_POST[$field]);
                }
            }

            if (isset($_POST['gioi_tinh'])) {
                $updateData['gioi_tinh'] = $_POST['gioi_tinh'] === 'Nữ' ? 'Nữ' : 'Nam';
            }

            if (isset($_POST['ngay_sinh']) && $_POST['ngay_sinh'] !== '') {
                $timestamp = strtotime($_POST['ngay_sinh']);
                if ($timestamp !== false) {
                    $updateData['ngay_sinh'] = date('Y-m-d', $timestamp);
                }
            }

            if (isset($_POST['id_lop'])) {
                $updateData['id_lop'] = (int)$_POST['id_lop'];
            }

            if (isset($_POST['trang_thai'])) {
                $updateData['trang_thai'] = $_POST['trang_thai'];
            }

            if (isset($_POST['password']) && $_POST['password'] !== '') {
                $updateData['password'] = $_POST['password'];
            }

            if (empty($updateData)) {
                echo json_encode(['success' => false, 'message' => 'Không có dữ liệu cần cập nhật.']);
                break;
            }

            $result = $userController->updateUser($userId, $updateData);
            echo json_encode(['success' => (bool)$result, 'message' => $result ? 'Đã cập nhật sinh viên.' : 'Không thể cập nhật sinh viên.']);
            break;

        case 'update_by_code':
            $code = trim($_POST['ma_sinhvien'] ?? '');
            if ($code === '') {
                echo json_encode(['success' => false, 'message' => 'Thiếu mã sinh viên để cập nhật.']);
                break;
            }
            $stmt = $db->prepare("SELECT id FROM sinhvien WHERE ma_sinhvien = ? LIMIT 1");
            $stmt->execute([$code]);
            $userId = (int)$stmt->fetchColumn();
            if ($userId <= 0) {
                echo json_encode(['success' => false, 'message' => "Không tìm thấy sinh viên có mã {$code}."]);
                break;
            }
            $updateData = [];
            $stringFields = ['hoten', 'email', 'sdt'];
            foreach ($stringFields as $field) {
                if (isset($_POST[$field]) && $_POST[$field] !== '') {
                    $updateData[$field] = Helper::sanitize($_POST[$field]);
                }
            }
            if (isset($_POST['gioi_tinh']) && $_POST['gioi_tinh'] !== '') {
                $updateData['gioi_tinh'] = $_POST['gioi_tinh'] === 'Nữ' ? 'Nữ' : 'Nam';
            }
            if (isset($_POST['ngay_sinh']) && $_POST['ngay_sinh'] !== '') {
                $timestamp = strtotime($_POST['ngay_sinh']);
                if ($timestamp !== false) {
                    $updateData['ngay_sinh'] = date('Y-m-d', $timestamp);
                }
            }
            if (isset($_POST['id_lop']) && $_POST['id_lop'] !== '') {
                $updateData['id_lop'] = (int)$_POST['id_lop'];
            }
            if (isset($_POST['trang_thai']) && $_POST['trang_thai'] !== '') {
                $updateData['trang_thai'] = $_POST['trang_thai'];
            }
            if (isset($_POST['password']) && $_POST['password'] !== '') {
                $updateData['password'] = $_POST['password'];
            }
            if (empty($updateData)) {
                echo json_encode(['success' => false, 'message' => 'Không có dữ liệu cần cập nhật.']);
                break;
            }
            $result = $userController->updateUser($userId, $updateData);
            echo json_encode(['success' => (bool)$result, 'message' => $result ? 'Đã cập nhật sinh viên.' : 'Không thể cập nhật sinh viên.']);
            break;

        case 'delete':
            $ids = $_POST['ids'] ?? [];
            if (!is_array($ids) || empty($ids)) {
                echo json_encode(['success' => false, 'message' => 'Không có sinh viên nào được chọn.']);
                break;
            }
            $ids = array_map('intval', $ids);

            if (!isset($_POST['confirm']) || $_POST['confirm'] !== '1') {
                $placeholders = implode(',', array_fill(0, count($ids), '?'));
                $stmt = $db->prepare("SELECT sv.*, l.ten_lop, k.ten_khoa FROM sinhvien sv LEFT JOIN lop l ON sv.id_lop = l.id LEFT JOIN khoa k ON l.id_khoa = k.id WHERE sv.id IN ($placeholders)");
                $stmt->execute($ids);
                $records = $stmt->fetchAll();
                echo json_encode(['success' => true, 'preview' => $records, 'message' => 'Xác nhận trước khi xóa.']);
                break;
            }

            $deleted = 0;
            foreach ($ids as $id) {
                if ($id > 0 && $userController->deleteUser($id)) {
                    $deleted++;
                }
            }
            echo json_encode(['success' => true, 'message' => "Đã xóa {$deleted} sinh viên."]);
            break;

        case 'delete_by_code':
            $rawCodes = $_POST['codes'] ?? [];
            if (is_string($rawCodes)) {
                $rawCodes = explode(',', $rawCodes);
            }
            if (!is_array($rawCodes) || empty($rawCodes)) {
                echo json_encode(['success' => false, 'message' => 'Vui lòng cung cấp danh sách mã sinh viên cần xóa.']);
                break;
            }
            $codes = array_values(array_unique(array_filter(array_map('trim', $rawCodes))));
            if (empty($codes)) {
                echo json_encode(['success' => false, 'message' => 'Danh sách mã sinh viên không hợp lệ.']);
                break;
            }

            $placeholders = implode(',', array_fill(0, count($codes), '?'));
            $stmt = $db->prepare("SELECT id, ma_sinhvien, hoten, email FROM sinhvien WHERE ma_sinhvien IN ($placeholders)");
            $stmt->execute($codes);
            $records = $stmt->fetchAll();
            if (empty($records)) {
                echo json_encode(['success' => false, 'message' => 'Không tìm thấy sinh viên nào khớp với danh sách cung cấp.']);
                break;
            }

            $ids = array_map('intval', array_column($records, 'id'));
            if (!isset($_POST['confirm']) || $_POST['confirm'] !== '1') {
                echo json_encode(['success' => true, 'preview' => $records, 'message' => 'Xác nhận trước khi xóa.']);
                break;
            }

            $deleted = 0;
            foreach ($ids as $id) {
                if ($id > 0 && $userController->deleteUser($id)) {
                    $deleted++;
                }
            }
            echo json_encode(['success' => true, 'message' => "Đã xóa {$deleted} sinh viên."]);
            break;

        case 'email':
            $ids = $_POST['ids'] ?? [];
            $sendAll = isset($_POST['all']) && $_POST['all'] === '1';
            $subject = trim($_POST['subject'] ?? '');
            $message = trim($_POST['message'] ?? '');

            if ($subject === '' || $message === '') {
                echo json_encode(['success' => false, 'message' => 'Vui lòng nhập tiêu đề và nội dung email.']);
                break;
            }

            if ($sendAll) {
                $stmt = $db->query("SELECT email FROM sinhvien WHERE email IS NOT NULL AND email <> ''");
                $emails = array_column($stmt->fetchAll(), 'email');
            } else {
                if (!is_array($ids) || empty($ids)) {
                    echo json_encode(['success' => false, 'message' => 'Không có sinh viên nào được chọn.']);
                    break;
                }
                $ids = array_map('intval', $ids);
                $placeholders = implode(',', array_fill(0, count($ids), '?'));
                $stmt = $db->prepare("SELECT email FROM sinhvien WHERE id IN ($placeholders) AND email IS NOT NULL AND email <> ''");
                $stmt->execute($ids);
                $emails = array_column($stmt->fetchAll(), 'email');
            }

            if (empty($emails)) {
                echo json_encode(['success' => false, 'message' => 'Không tìm thấy email hợp lệ cho sinh viên được chọn.']);
                break;
            }

            $results = $mailController->sendBulkEmail($emails, $subject, nl2br($message));
            $successCount = 0;
            $failedEmails = [];
            foreach ($results as $row) {
                if (!empty($row['status'])) {
                    $successCount++;
                } else {
                    $failedEmails[] = $row['email'];
                }
            }

            $responseMessage = '';
            if ($successCount > 0) {
                $responseMessage = 'Đã gửi email tới ' . $successCount . ' sinh viên.';
            }
            if (!empty($failedEmails)) {
                $responseMessage .= ($responseMessage ? ' ' : '') . 'Không gửi được tới: ' . implode(', ', $failedEmails) . '. Vui lòng kiểm tra cấu hình SMTP hoặc địa chỉ email.';
            }

            echo json_encode([
                'success' => $successCount > 0,
                'results' => $results,
                'message' => $responseMessage !== '' ? $responseMessage : 'Không thể gửi email.'
            ]);
            break;

        case 'delete_list_preview':
            $rawList = $_POST['list'] ?? '';
            $entries = preg_split('/[\r\n,]+/', $rawList);
            $entries = array_unique(array_filter(array_map('trim', $entries), function ($value) {
                return $value !== '';
            }));

            if (empty($entries)) {
                echo json_encode(['success' => false, 'message' => 'Vui lòng nhập danh sách tên hoặc mã sinh viên.']);
                break;
            }

            $selectFields = "sv.id, sv.ma_sinhvien, sv.hoten, sv.ngay_sinh, sv.gioi_tinh, sv.email, sv.sdt, sv.trang_thai, sv.id_lop, l.ten_lop, k.ten_khoa, l.nam_batdau, l.nam_ketthuc";
            $sqlBase = "FROM sinhvien sv LEFT JOIN lop l ON sv.id_lop = l.id LEFT JOIN khoa k ON l.id_khoa = k.id";
            $stmtByCode = $db->prepare("SELECT $selectFields $sqlBase WHERE sv.ma_sinhvien = ?");
            $stmtByName = $db->prepare("SELECT $selectFields $sqlBase WHERE sv.hoten LIKE ? ORDER BY sv.hoten ASC");

            $results = [];
            $resultsById = [];
            $unmatched = [];

            foreach ($entries as $entry) {
                $found = false;

                // exact match by student code
                $stmtByCode->execute([$entry]);
                $rows = $stmtByCode->fetchAll();
                if (!empty($rows)) {
                    foreach ($rows as $row) {
                        $resultsById[$row['id']] = $row;
                    }
                    $found = true;
                }

                if (!$found) {
                    $stmtByName->execute(['%' . $entry . '%']);
                    $rows = $stmtByName->fetchAll();
                    if (!empty($rows)) {
                        foreach ($rows as $row) {
                            $resultsById[$row['id']] = $row;
                        }
                        $found = true;
                    }
                }

                if (!$found) {
                    $unmatched[] = $entry;
                }
            }

            $results = array_values($resultsById);
            $messageParts = [];
            $messageParts[] = 'Đã tìm thấy ' . count($results) . ' sinh viên phù hợp.';
            if (!empty($unmatched)) {
                $messageParts[] = 'Không tìm thấy: ' . implode(', ', $unmatched);
            }

            echo json_encode([
                'success' => true,
                'data' => $results,
                'unmatched' => $unmatched,
                'message' => implode(' ', $messageParts)
            ]);
            break;

        case 'send_password':
            $passwordDefault = trim($_POST['password'] ?? '');
            $idsInput = $_POST['ids'] ?? [];

            if ($passwordDefault === '') {
                echo json_encode(['success' => false, 'message' => $lang['users']['error_send_password_required'] ?? 'Thiếu mật khẩu mặc định.']);
                exit();
            }

            if (is_string($idsInput)) {
                $ids = array_filter(array_map('intval', explode(',', $idsInput)));
            } elseif (is_array($idsInput)) {
                $ids = array_filter(array_map('intval', $idsInput));
            } else {
                $ids = [];
            }

            if (empty($ids)) {
                echo json_encode(['success' => false, 'message' => $lang['users']['error_send_password_required'] ?? 'Chưa chọn sinh viên.']);
                exit();
            }

            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $stmt = $db->prepare("SELECT id, ma_sinhvien, hoten, username, email FROM sinhvien WHERE id IN ($placeholders)");
            $stmt->execute($ids);
            $students = $stmt->fetchAll();

            if (empty($students)) {
                echo json_encode(['success' => false, 'message' => $lang['users']['error_send_password_required'] ?? 'Không tìm thấy sinh viên.']);
                exit();
            }

            $sent = 0;
            $skipped = [];

            foreach ($students as $student) {
                $email = trim($student['email'] ?? '');
                $userController->updateUser((int)$student['id'], ['password' => $passwordDefault]);

                $generatedUsername = $student['username'] ?? Helper::generateUsername($student['hoten']);
                $subject = str_replace(
                    ['{ma_sinhvien}', '{hoten}', '{username}'],
                    [$student['ma_sinhvien'], $student['hoten'], $generatedUsername],
                    $lang['users']['import_email_subject'] ?? 'Thông tin tài khoản của bạn'
                );
                $body = str_replace(
                    ['{hoten}', '{ma_sinhvien}', '{username}', '{password}', '{login_url}', '{year}'],
                    [$student['hoten'], $student['ma_sinhvien'], $generatedUsername, $passwordDefault, $studentLoginUrl, $currentYear],
                    $lang['users']['import_email_body'] ?? ''
                );

                if ($queueEmail($email, $subject, $body)) {
                    $sent++;
                } else {
                    $skipped[] = $student['ma_sinhvien'];
                }
            }

            $messageParts = [];
            if ($sent > 0) {
                $messageParts[] = str_replace('{count}', $sent, $lang['users']['success_send_password'] ?? 'Đã xếp lịch gửi mật khẩu cho {count} sinh viên.');
            }
            if (!empty($skipped)) {
                $messageParts[] = ($lang['users']['error_send_password_email'] ?? 'Một số email không hợp lệ') . ': ' . implode(', ', $skipped);
            }
            if ($sent === 0 && empty($skipped)) {
                $messageParts[] = $lang['users']['error_send_password_email'] ?? 'Không có email hợp lệ.';
            }

            echo json_encode([
                'success' => $sent > 0,
                'sent' => $sent,
                'skipped' => $skipped,
                'message' => implode('\n', array_filter($messageParts))
            ]);
            exit();

        default:
            echo json_encode(['success' => false, 'message' => 'Action không hợp lệ.']);
            break;
    }
} catch (Exception $e) {
    error_log('students_assistant error: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Có lỗi xảy ra.']);
}


