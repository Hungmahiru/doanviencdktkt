<?php
session_start();

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['message' => 'Method Not Allowed']);
    exit;
}

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../../core/Auth.php';
require_once __DIR__ . '/../../core/Helper.php';
require_once __DIR__ . '/../../admin/controllers/MailController.php';

$lang = require __DIR__ . '/../../config/lang.php';

$auth = new Auth();
if (!$auth->isUserLoggedIn()) {
    http_response_code(401);
    echo json_encode(['message' => 'Bạn cần đăng nhập để tham gia hoạt động']);
    exit;
}

$payload = json_decode(file_get_contents('php://input'), true);
$activityId = (int)($payload['activity_id'] ?? 0);
if ($activityId <= 0) {
    http_response_code(400);
    echo json_encode(['message' => 'Hoạt động không hợp lệ']);
    exit;
}

$db = Database::getInstance()->getConnection();
$userId = (int)$_SESSION['user_id'];

$activityStmt = $db->prepare('SELECT id, ten_hoatdong, ngay_dienra, diem FROM hoatdong WHERE id = ? LIMIT 1');
$activityStmt->execute([$activityId]);
$activity = $activityStmt->fetch();

if (!$activity) {
    http_response_code(404);
    echo json_encode(['message' => 'Hoạt động không tồn tại']);
    exit;
}

$studentStmt = $db->prepare('SELECT hoten, email, ma_sinhvien FROM sinhvien WHERE id = ? LIMIT 1');
$studentStmt->execute([$userId]);
$student = $studentStmt->fetch();

if (!$student) {
    http_response_code(404);
    echo json_encode(['message' => 'Không tìm thấy thông tin sinh viên']);
    exit;
}

$existingStmt = $db->prepare('SELECT * FROM thamgia WHERE id_sinhvien = ? AND id_hoatdong = ? LIMIT 1');
$existingStmt->execute([$userId, $activityId]);
$existing = $existingStmt->fetch();

$today = date('Y-m-d');
$confirmationCode = strtoupper(bin2hex(random_bytes(3)));
$status = 'pending';

try {
    if ($existing) {
        $note = trim($existing['ghi_chu'] ?? '');
        $note = preg_replace('/^Mã xác nhận:.*/m', '', $note ?? '');
        $note = trim(preg_replace('/\n{2,}/', "\n", $note));
        if ($note !== '') {
            $note .= "\n";
        }
        $note .= 'Mã xác nhận: ' . $confirmationCode;

        $updateStmt = $db->prepare('UPDATE thamgia SET ngay_thamgia = ?, trang_thai = ?, ghi_chu = ? WHERE id = ?');
        $updateStmt->execute([$today, $status, $note, $existing['id']]);
    } else {
        $note = 'Mã xác nhận: ' . $confirmationCode;
        $insertStmt = $db->prepare('INSERT INTO thamgia (id_sinhvien, id_hoatdong, ngay_thamgia, trang_thai, ghi_chu) VALUES (?, ?, ?, ?, ?)');
        $insertStmt->execute([$userId, $activityId, $today, $status, $note]);
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['message' => 'Không thể lưu thông tin tham gia hoạt động']);
    exit;
}

$emailSent = false;
if (!empty($student['email'])) {
    $mailController = new MailController();
    ob_start();
    ?>
    <p><?= htmlspecialchars($lang['activities']['email_greeting'] ?? 'Chào') ?> <?= htmlspecialchars($student['hoten']) ?>,</p>
    <p><?= htmlspecialchars($lang['activities']['email_body_intro'] ?? 'Bạn vừa đăng ký tham gia hoạt động') ?> <strong><?= htmlspecialchars($activity['ten_hoatdong']) ?></strong> <?= $lang['activities']['email_body_date'] ?? 'diễn ra vào ngày' ?> <strong><?= date('d/m/Y', strtotime($activity['ngay_dienra'])) ?></strong>.</p>
    <p><?= $lang['activities']['email_code_label'] ?? 'Mã xác nhận của bạn là' ?>: <strong><?= $confirmationCode ?></strong></p>
    <p><?= $lang['activities']['email_status_line'] ?? 'Trạng thái hiện tại: Đang chờ duyệt. Chúng tôi sẽ thông báo khi có cập nhật.' ?></p>
    <p><?= $lang['activities']['email_signature'] ?? 'Trân trọng,<br>Ban tổ chức CDKTKT' ?></p>
    <?php
    $body = ob_get_clean();
    $subject = ($lang['activities']['email_subject_prefix'] ?? 'Xác nhận đăng ký hoạt động: ') . $activity['ten_hoatdong'];
    $emailSent = $mailController->sendEmail($student['email'], $subject, $body);
}

$response = [
    'message' => $emailSent
        ? ($lang['activities']['join_success_email'] ?? 'Đăng ký thành công. Vui lòng kiểm tra email để xem mã xác nhận.')
        : ($lang['activities']['join_success'] ?? 'Đăng ký thành công. Hệ thống sẽ thông báo khi có cập nhật.'),
    'status' => $status,
    'status_label' => $lang['activities']['status_pending'] ?? 'Chờ duyệt',
    'status_class' => 'status-pending',
    'button_label' => $lang['activities']['pending_label'] ?? 'Đang chờ duyệt',
    'joined_text' => ($lang['activities']['joined_on'] ?? 'Đăng ký ngày') . ' ' . date('d/m/Y'),
    'code' => $confirmationCode,
    'email_sent' => $emailSent
];

echo json_encode($response);
