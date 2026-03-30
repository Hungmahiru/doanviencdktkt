<?php
$db = Database::getInstance()->getConnection();
$userId = (int)($_SESSION['user_id'] ?? 0);
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    // Check student status first
    $checkStmt = $db->prepare("SELECT trang_thai FROM sinhvien WHERE id = ?");
    $checkStmt->execute([$userId]);
    $statusCheck = $checkStmt->fetch();
    $studentStatus = strtolower(trim($statusCheck['trang_thai'] ?? 'dang_hoc'));
    
    // Only allow update if student is still studying
    if ($studentStatus === 'dang_hoc') {
        $data = [
            'email' => Helper::sanitize($_POST['email'] ?? ''),
            'sdt' => Helper::sanitize($_POST['sdt'] ?? '')
        ];

        $birthdayInput = trim((string)($_POST['ngay_sinh'] ?? ''));
        if ($birthdayInput !== '') {
            $timestamp = strtotime($birthdayInput);
            if ($timestamp !== false) {
                $data['ngay_sinh'] = date('Y-m-d', $timestamp);
            }
        }

        if (!empty($_POST['new_password'])) {
            $newPassword = $_POST['new_password'];
            if (strlen($newPassword) < 8) {
                $errors[] = 'Mật khẩu phải có ít nhất 8 ký tự.';
            } elseif (!preg_match('/[!@#$%^&*()_+\-=\[\]{};\':"\\|,.<>\/?]/', $newPassword)) {
                $errors[] = 'Mật khẩu phải có ít nhất 1 ký tự đặc biệt.';
            } else {
                $data['password'] = Encrypt::hashPassword($newPassword);
            }
        }

        if (isset($_FILES['avatar']) && $_FILES['avatar']['error'] === 0) {
            $upload = Helper::uploadFile($_FILES['avatar'], UPLOAD_PATH, ['jpg', 'jpeg', 'png']);
            if ($upload['success']) {
                $data['anh'] = $upload['filename'];
            }
        }

        $fields = [];
        foreach (array_keys($data) as $key) {
            $fields[] = "{$key} = ?";
        }

        if (!empty($fields)) {
            $sql = "UPDATE sinhvien SET " . implode(', ', $fields) . " WHERE id = ?";
            $stmt = $db->prepare($sql);
            $stmt->execute(array_merge(array_values($data), [$userId]));
            $success = $lang['profile']['success'];
        }
    } else {
        $errors[] = $lang['profile']['error_not_studying'] ?? 'Bạn không còn là sinh viên đang học, không thể cập nhật thông tin.';
    }
}

$stmt = $db->prepare("SELECT sv.*, l.ten_lop, l.nam_batdau, l.nam_ketthuc, k.ten_khoa FROM sinhvien sv LEFT JOIN lop l ON sv.id_lop = l.id LEFT JOIN khoa k ON l.id_khoa = k.id WHERE sv.id = ?");
$stmt->execute([$userId]);
$user = $stmt->fetch();

$avatarFile = trim((string)($user['anh'] ?? ''));
$avatarUrl = $avatarFile !== '' ? rtrim(BASE_URL, '/') . '/public/uploads/' . ltrim($avatarFile, '/') : '';

$fullName = trim((string)($user['hoten'] ?? ''));
$initials = '';
if ($fullName !== '') {
    $parts = preg_split('/\s+/u', $fullName, -1, PREG_SPLIT_NO_EMPTY);
    if (!empty($parts)) {
        $initials = mb_strtoupper(mb_substr(end($parts), 0, 1, 'UTF-8'), 'UTF-8');
    }
}

$birthdayDisplay = Helper::formatDate($user['ngay_sinh'] ?? '', 'd/m/Y');
$birthdayValue = '';
if (!empty($user['ngay_sinh'])) {
    $timestamp = strtotime($user['ngay_sinh']);
    if ($timestamp !== false) {
        $birthdayValue = date('Y-m-d', $timestamp);
    }
}

$classParts = [];
if (!empty($user['ten_lop'])) {
    $classParts[] = $user['ten_lop'];
}
if (!empty($user['ten_khoa'])) {
    $classParts[] = $user['ten_khoa'];
}
$classLabel = !empty($classParts) ? implode(' · ', $classParts) : ($lang['profile']['class_placeholder'] ?? 'Chưa cập nhật');

// Format khóa học từ năm bắt đầu và năm kết thúc
$khoaHocLabel = '';
$namBatDau = !empty($user['nam_batdau']) ? (int)$user['nam_batdau'] : null;
$namKetThuc = !empty($user['nam_ketthuc']) ? (int)$user['nam_ketthuc'] : null;

if ($namBatDau && $namBatDau > 0) {
    if ($namKetThuc && $namKetThuc > 0 && $namKetThuc !== $namBatDau) {
        $khoaHocLabel = "Khóa {$namBatDau}-{$namKetThuc}";
    } else {
        $khoaHocLabel = "Khóa {$namBatDau}";
    }
}

$studentCode = $user['ma_sinhvien'] ?? '';
$emailValue = $user['email'] ?? '';
$phoneValue = $user['sdt'] ?? '';

// Get student status
$studentStatus = strtolower(trim($user['trang_thai'] ?? 'dang_hoc'));
$isStudying = ($studentStatus === 'dang_hoc');

// Status labels
$statusLabels = [
    'dang_hoc' => $lang['profile']['status_studying'] ?? 'Đang học',
    'tot_nghiep' => $lang['profile']['status_graduated'] ?? 'Đã tốt nghiệp',
    'bi_duoi' => $lang['profile']['status_expelled'] ?? 'Đã bỏ học',
    'da_nghi' => $lang['profile']['status_left'] ?? 'Đã nghỉ học'
];
$statusLabel = $statusLabels[$studentStatus] ?? $statusLabels['dang_hoc'];

// Status badge classes
$statusBadgeClasses = [
    'dang_hoc' => 'badge-success',
    'tot_nghiep' => 'badge-warning',
    'bi_duoi' => 'badge-danger',
    'da_nghi' => 'badge-secondary'
];
$statusBadgeClass = $statusBadgeClasses[$studentStatus] ?? $statusBadgeClasses['dang_hoc'];
?>

<div class="profile-wrapper">
    <div class="container">
        <section class="profile-hero">
            <div class="profile-hero-avatar">
                <?php if ($avatarUrl !== ''): ?>
                    <img src="<?= htmlspecialchars($avatarUrl, ENT_QUOTES, 'UTF-8') ?>" alt="Avatar">
                <?php else: ?>
                    <span class="profile-hero-initials"><?= htmlspecialchars($initials ?: '?', ENT_QUOTES, 'UTF-8') ?></span>
                <?php endif; ?>
            </div>
            <div class="profile-hero-meta">
                <div class="profile-hero-heading">
                    <h1><?= $lang['profile']['title'] ?></h1>
                    <?php if (!empty($lang['profile']['subtitle'])): ?>
                        <p><?= $lang['profile']['subtitle'] ?></p>
                    <?php endif; ?>
                </div>
                <div class="profile-hero-tags">
                    <?php if ($studentCode !== ''): ?>
                        <span class="profile-tag"><?= $lang['profile']['student_code'] ?>: <strong><?= htmlspecialchars($studentCode, ENT_QUOTES, 'UTF-8') ?></strong></span>
                    <?php endif; ?>
                    <span class="profile-tag"><?= $lang['profile']['fullname'] ?>: <strong><?= htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8') ?></strong></span>
                    <span class="profile-tag"><?= $lang['profile']['birthday'] ?>: <strong><?= $birthdayDisplay ?: ($lang['profile']['birthday_placeholder'] ?? 'Chưa cập nhật') ?></strong></span>
                    <span class="profile-tag"><?= $lang['profile']['class'] ?>: <strong><?= htmlspecialchars($classLabel, ENT_QUOTES, 'UTF-8') ?></strong></span>
                    <?php if (!empty($khoaHocLabel)): ?>
                        <span class="profile-tag"><?= $lang['profile']['khoa_hoc'] ?? 'Khóa học' ?>: <strong><?= htmlspecialchars($khoaHocLabel, ENT_QUOTES, 'UTF-8') ?></strong></span>
                    <?php endif; ?>
                    <span class="profile-tag">
                        <?= $lang['profile']['status'] ?? 'Trạng thái' ?>: 
                        <span class="badge <?= htmlspecialchars($statusBadgeClass, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($statusLabel, ENT_QUOTES, 'UTF-8') ?></span>
                    </span>
                </div>
            </div>
        </section>

        <?php if (isset($success)): ?>
            <div class="profile-alert success"><?= $success ?></div>
        <?php endif; ?>
        
        <?php if (isset($errors) && !empty($errors)): ?>
            <div class="profile-alert error">
                <?php foreach ($errors as $error): ?>
                    <div><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        
        <?php if (!$isStudying): ?>
            <div class="profile-alert warning">
                <?= $lang['profile']['warning_not_studying'] ?? 'Bạn không còn là sinh viên đang học. Một số thông tin không thể chỉnh sửa.' ?>
            </div>
        <?php endif; ?>

        <form method="POST" enctype="multipart/form-data" class="profile-form">
            <div class="profile-form-section">
                <div class="profile-form-section-header">
                    <h2><?= $lang['profile']['contact_section'] ?? 'Thông tin liên hệ' ?></h2>
                    <?php if (!empty($lang['profile']['contact_section_hint'] ?? '')): ?>
                        <p><?= $lang['profile']['contact_section_hint'] ?></p>
                    <?php endif; ?>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label><?= $lang['profile']['email'] ?></label>
                        <input type="email" name="email" value="<?= htmlspecialchars($emailValue, ENT_QUOTES, 'UTF-8') ?>" class="form-control" <?= $isStudying ? 'required' : 'disabled' ?>>
                        <?php if (!$isStudying): ?>
                            <small class="form-text text-muted"><?= $lang['profile']['field_disabled_reason'] ?? 'Không thể chỉnh sửa vì bạn không còn là sinh viên đang học' ?></small>
                        <?php endif; ?>
                    </div>
                    <div class="form-group">
                        <label><?= $lang['profile']['phone'] ?></label>
                        <input type="text" name="sdt" value="<?= htmlspecialchars($phoneValue, ENT_QUOTES, 'UTF-8') ?>" class="form-control" <?= $isStudying ? '' : 'disabled' ?>>
                        <?php if (!$isStudying): ?>
                            <small class="form-text text-muted"><?= $lang['profile']['field_disabled_reason'] ?? 'Không thể chỉnh sửa vì bạn không còn là sinh viên đang học' ?></small>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label><?= $lang['profile']['birthday'] ?></label>
                        <input type="date" name="ngay_sinh" value="<?= htmlspecialchars($birthdayValue, ENT_QUOTES, 'UTF-8') ?>" class="form-control" <?= $isStudying ? '' : 'disabled' ?>>
                        <?php if (!$isStudying): ?>
                            <small class="form-text text-muted"><?= $lang['profile']['field_disabled_reason'] ?? 'Không thể chỉnh sửa vì bạn không còn là sinh viên đang học' ?></small>
                        <?php endif; ?>
                    </div>
                    <div class="form-group">
                        <label><?= $lang['profile']['class'] ?></label>
                        <input type="text" value="<?= htmlspecialchars($classLabel, ENT_QUOTES, 'UTF-8') ?>" class="form-control" disabled>
                    </div>
                </div>
                <div class="form-group">
                    <label><?= $lang['profile']['avatar'] ?></label>
                    <div class="profile-avatar-upload">
                        <input type="file" name="avatar" accept="image/*" class="form-control">
                        <small><?= $lang['profile']['avatar_help'] ?? '' ?></small>
                    </div>
                </div>
            </div>

            <div class="profile-form-section">
                <div class="profile-form-section-header">
                    <h2><?= $lang['profile']['security_section'] ?? 'Bảo mật tài khoản' ?></h2>
                    <?php if (!empty($lang['profile']['security_section_hint'] ?? '')): ?>
                        <p><?= $lang['profile']['security_section_hint'] ?></p>
                    <?php endif; ?>
                </div>
                <div class="form-group">
                    <label><?= $lang['profile']['new_password'] ?></label>
                    <input type="password" name="new_password" id="newPasswordInput" class="form-control" placeholder="••••••••" minlength="8" pattern=".*[!@#$%^&*()_+\-=\[\]{};':&quot;\\|,.<>\/?].*" title="Mật khẩu phải có ít nhất 8 ký tự và có ít nhất 1 ký tự đặc biệt">
                    <small class="form-text text-muted">Mật khẩu phải có ít nhất 8 ký tự và có ít nhất 1 ký tự đặc biệt (!@#$%^&*...)</small>
                </div>
            </div>

            <div class="profile-form-footer">
                <button type="submit" name="update_profile" class="btn btn-primary profile-submit" <?= $isStudying ? '' : 'disabled' ?>>
                    <?= $lang['profile']['save_cta'] ?? $lang['profile']['update'] ?>
                </button>
                <?php if (!$isStudying): ?>
                    <small class="d-block mt-2 text-muted"><?= $lang['profile']['submit_disabled_reason'] ?? 'Nút lưu bị vô hiệu hóa vì bạn không còn là sinh viên đang học' ?></small>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>
