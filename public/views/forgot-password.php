<?php
$success = null;
$error = null;
$submitted = false;
$contact = '';
$note = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submitted = true;
    $contact = trim($_POST['contact'] ?? '');
    $note = trim($_POST['note'] ?? '');
    $isAjax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

    if ($contact === '') {
        $error = $lang['forgot']['error_contact'] ?? 'Vui lòng nhập email hoặc mã sinh viên.';
    } else {
        $db = Database::getInstance()->getConnection();
        $stmt = $db->prepare("SELECT id, hoten, email, ma_sinhvien FROM sinhvien WHERE email = ? OR ma_sinhvien = ? OR username = ? LIMIT 1");
        $stmt->execute([$contact, $contact, $contact]);
        $student = $stmt->fetch();

        if (!$student) {
            $error = $lang['forgot']['error_not_found'] ?? 'Không tìm thấy tài khoản với thông tin cung cấp.';
        } elseif (empty($student['email'])) {
            $error = $lang['forgot']['error_no_email'] ?? 'Tài khoản này chưa có email. Vui lòng liên hệ Ban Chấp hành để được hỗ trợ.';
        } else {
            $specialChars = '!@#$%^&*()_+-=[]{}|;:,.<>?';
            $letters = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
            $numbers = '0123456789';
            $allChars = $letters . $numbers . $specialChars;
            
            $newPassword = '';
            $newPassword .= $letters[random_int(0, strlen($letters) - 1)];
            $newPassword .= $numbers[random_int(0, strlen($numbers) - 1)];
            $newPassword .= $specialChars[random_int(0, strlen($specialChars) - 1)];
            
            for ($i = 3; $i < 8; $i++) {
                $newPassword .= $allChars[random_int(0, strlen($allChars) - 1)];
            }
            
            $newPassword = str_shuffle($newPassword);
            $hash = password_hash($newPassword, PASSWORD_BCRYPT);
            $updateStmt = $db->prepare("UPDATE sinhvien SET password = ? WHERE id = ?");
            $updateStmt->execute([$hash, $student['id']]);

            require_once __DIR__ . '/../../admin/controllers/MailController.php';
            $mailController = new MailController();

            $subject = $lang['forgot']['email_subject'] ?? 'Khôi phục mật khẩu hệ thống CDKTKT';
            $greeting = sprintf($lang['forgot']['email_greeting'] ?? 'Chào %s,', htmlspecialchars($student['hoten'] ?? '', ENT_QUOTES, 'UTF-8'));
            $noteHtml = $note !== '' ? '<p>' . htmlspecialchars($lang['forgot']['email_note_label'] ?? 'Ghi chú của bạn:', ENT_QUOTES, 'UTF-8') . ' ' . nl2br(htmlspecialchars($note, ENT_QUOTES, 'UTF-8')) . '</p>' : '';

            $message = '
                <p>' . $greeting . '</p>
                <p>' . ($lang['forgot']['email_intro'] ?? 'Bạn vừa yêu cầu cấp lại mật khẩu cho tài khoản hệ thống CDKTKT.') . '</p>
                <p>' . sprintf($lang['forgot']['email_new_password'] ?? 'Mật khẩu tạm thời của bạn là: <strong>%s</strong>', htmlspecialchars($newPassword, ENT_QUOTES, 'UTF-8')) . '</p>
                <p>' . ($lang['forgot']['email_instruction'] ?? 'Vui lòng đăng nhập và đổi lại mật khẩu ngay sau khi truy cập.') . '</p>
                ' . $noteHtml . '
                <p>' . ($lang['forgot']['email_signature'] ?? 'Trân trọng,<br>Ban quản trị CDKTKT') . '</p>
            ';

            if ($mailController->sendEmail($student['email'], $subject, $message)) {
                $success = $lang['forgot']['success_sent'] ?? 'Đã gửi mật khẩu mới tới email của bạn. Vui lòng kiểm tra hộp thư (kể cả thư rác).';
            } else {
                $error = $lang['forgot']['error_send_failed'] ?? 'Không thể gửi email ngay lúc này. Vui lòng thử lại sau hoặc liên hệ Ban Chấp hành.';
            }
        }
    }

    if ($isAjax) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'status' => $success ? 'success' : 'error',
            'message' => $success ?? $error ?? ''
        ], JSON_UNESCAPED_UNICODE);
        exit();
    }
}
?>

<div class="auth-wrap">
    <div class="auth-card forgot-card">
        <div class="auth-logo">
            <span class="auth-logo-circle">
                <img src="<?= rtrim(BASE_URL, '/') . '/public/images/doan.png' ?>" alt="Avatar" class="auth-logo-avatar">
            </span>
            <h1><?= $lang['forgot']['title'] ?? 'Quên mật khẩu' ?></h1>
            <p class="auth-subtitle"><?= $lang['forgot']['subtitle'] ?? 'Nhập email hoặc mã sinh viên để gửi yêu cầu hỗ trợ đặt lại mật khẩu.' ?></p>
        </div>

        <div class="auth-alert auth-alert-success" id="forgotSuccessAlert" <?= $success ? '' : 'hidden' ?> <?= $success ? '' : 'style="display:none;"' ?>><span><?= htmlspecialchars($success ?? '') ?></span></div>
        <div class="auth-alert auth-alert-error" id="forgotErrorAlert" <?= $error ? '' : 'hidden' ?> <?= $error ? '' : 'style="display:none;"' ?>><span><?= htmlspecialchars($error ?? '') ?></span></div>

        <form method="POST" class="forgot-form">
            <div class="auth-field">
                <label><?= $lang['forgot']['contact_label'] ?? 'Email hoặc mã sinh viên' ?></label>
                <div class="auth-input">
                    <span class="auth-input-icon">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M4 4h16v16H4z" stroke-linejoin="round"></path>
                            <path d="M4 8l8 5 8-5" stroke-linejoin="round"></path>
                        </svg>
                    </span>
                    <input type="text" name="contact" value="<?= htmlspecialchars($submitted ? ($contact ?? '') : '') ?>" required>
                </div>
            </div>

            <div class="auth-field">
                <label><?= $lang['forgot']['note_label'] ?? 'Ghi chú (tùy chọn)' ?></label>
                <textarea name="note" rows="3" class="auth-textarea"><?= htmlspecialchars($submitted ? ($note ?? '') : '') ?></textarea>
            </div>

            <button type="submit" class="btn btn-primary auth-submit">
                <span class="btn-text"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 12h14"></path><path d="M12 5l7 7-7 7"></path></svg><?= $lang['forgot']['submit'] ?? 'Gửi yêu cầu' ?></span>
                <span class="btn-loader" aria-hidden="true"></span>
            </button>
        </form>

        <a href="<?= PublicAccess::buildUrl('login') ?>" class="auth-forgot-btn">
            &larr; <?= $lang['forgot']['back_to_login'] ?? 'Quay lại trang đăng nhập' ?>
        </a>
    </div>
</div>
