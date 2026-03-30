<?php
use PhpOffice\PhpSpreadsheet\IOFactory;

if (!class_exists(IOFactory::class)) {
    $vendorAutoload = ROOT_PATH . 'vendor/autoload.php';
    if (file_exists($vendorAutoload)) {
        require_once $vendorAutoload;
    }
}

$db = Database::getInstance()->getConnection();
require_once __DIR__ . '/../controllers/UserController.php';
require_once __DIR__ . '/../controllers/MailController.php';
$userController = new UserController();
$userController->syncUsernames();
$mailController = new MailController();

$queueStudentEmail = function ($email, $subject, $body) use ($mailController) {
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return;
    }
    register_shutdown_function(function () use ($mailController, $email, $subject, $body) {
        try {
            $mailController->sendEmail($email, $subject, $body);
        } catch (\Throwable $e) {
            error_log('student email send failed: ' . $e->getMessage());
        }
    });
};

$studentLoginUrl = BASE_URL . 'public/index.php?page=login';
$currentYear = date('Y');

$lopList = $db->query("SELECT l.id, l.ten_lop, k.ten_khoa FROM lop l LEFT JOIN khoa k ON l.id_khoa = k.id ORDER BY k.ten_khoa, l.ten_lop")->fetchAll();
$khoaList = $db->query("SELECT id, ten_khoa FROM khoa ORDER BY ten_khoa")->fetchAll();
$assistantDefaultClass = $lopList[0] ?? null;
$assistantDefaultClassId = $assistantDefaultClass['id'] ?? null;
$assistantDefaultClassLabel = $assistantDefaultClass ? trim(($assistantDefaultClass['ten_khoa'] ? $assistantDefaultClass['ten_khoa'] . ' - ' : '') . $assistantDefaultClass['ten_lop']) : '';
$geminiEnabled = !empty($_ENV['GEMINI_API_KEY'] ?? '');

$autoStatusStmt = $db->prepare("UPDATE sinhvien sv
    LEFT JOIN lop l ON sv.id_lop = l.id
    SET sv.trang_thai = CASE
        WHEN sv.trang_thai = 'bi_duoi' THEN sv.trang_thai
        WHEN l.nam_ketthuc IS NOT NULL AND l.nam_ketthuc <> 0 AND l.nam_ketthuc <= YEAR(CURDATE()) THEN 'tot_nghiep'
        ELSE 'dang_hoc'
    END
    WHERE sv.trang_thai IS NULL OR sv.trang_thai IN ('dang_hoc','tot_nghiep')");
$autoStatusStmt->execute();

$statusOptions = [
    'dang_hoc' => $lang['users']['status_active'],
    'tot_nghiep' => $lang['users']['status_graduated'],
    'bi_duoi' => $lang['users']['status_expelled']
];

$statusBadges = [
    'dang_hoc' => 'badge-success',
    'tot_nghiep' => 'badge-warning',
    'bi_duoi' => 'badge-danger'
];

$normalizeAvatarValue = function ($value) {
    if (!is_string($value)) {
        return '';
    }
    $trimmed = trim($value);
    if ($trimmed === '') {
        return '';
    }
    if (preg_match('#^https?://#i', $trimmed)) {
        return $trimmed;
    }
    $path = preg_replace('#^https?://[^/]+/#i', '', $trimmed);
    $path = str_replace('\\', '/', $path);
    $path = preg_replace('#^(?:public/)+#i', '', $path);
    $path = preg_replace('#^(?:uploads/)+#i', '', $path);
    return basename($path);
};

$buildAvatarUrl = function ($value) use ($normalizeAvatarValue) {
    if (!is_string($value)) {
        return '';
    }
    $trimmed = trim($value);
    if ($trimmed === '') {
        return '';
    }
    if (preg_match('#^https?://#i', $trimmed)) {
        return $trimmed;
    }
    $filename = $normalizeAvatarValue($trimmed);
    if ($filename === '') {
        return '';
    }
    // Đảm bảo BASE_URL có dấu / ở cuối trước khi ghép với public/uploads/
    $baseUrl = rtrim(BASE_URL, '/') . '/';
    return $baseUrl . 'public/uploads/' . ltrim($filename, '/');
};

$findClassId = function ($tenLop, $tenKhoa = '') use ($lopList) {
    $lopName = mb_strtolower(trim($tenLop));
    $khoaName = mb_strtolower(trim($tenKhoa));
    foreach ($lopList as $lop) {
        if (mb_strtolower(trim($lop['ten_lop'])) === $lopName) {
            if ($khoaName === '') {
                return $lop['id'];
            }
            if (mb_strtolower(trim($lop['ten_khoa'] ?? '')) === $khoaName) {
                return $lop['id'];
            }
        }
    }
    return null;
};

$normalizeGender = function ($value) {
    $val = mb_strtolower(trim($value));
    if (in_array($val, ['nam', 'male', 'm'])) {
        return 'Nam';
    }
    if (in_array($val, ['nữ', 'nu', 'female', 'f'])) {
        return 'Nữ';
    }
    return 'Nam';
};

$normalizeDate = function ($value) {
    $trim = trim($value);
    if ($trim === '') {
        return null;
    }
    $timestamp = strtotime($trim);
    if ($timestamp === false) {
        return null;
    }
    return date('Y-m-d', $timestamp);
};

$studentExists = function ($code) use ($db) {
    $stmt = $db->prepare("SELECT id FROM sinhvien WHERE ma_sinhvien = ? LIMIT 1");
    $stmt->execute([$code]);
    return $stmt->fetchColumn();
};

$errors = [];
$importWarnings = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    error_log('POST request received. POST keys: ' . implode(', ', array_keys($_POST)));
    
    $validatePassword = function($password) {
        if (strlen($password) < 8) {
            return 'Mật khẩu phải có ít nhất 8 ký tự.';
        }
        if (!preg_match('/[!@#$%^&*()_+\-=\[\]{};\':"\\|,.<>\/?]/', $password)) {
            return 'Mật khẩu phải có ít nhất 1 ký tự đặc biệt.';
        }
        return null;
    };

    if (isset($_POST['add_user'])) {
        error_log('Add user form submitted');
        
        $maSinhvien = Helper::sanitize($_POST['ma_sinhvien'] ?? '');
        $hoTen = Helper::sanitize($_POST['hoten'] ?? '');
        $ngaySinh = $normalizeDate($_POST['ngay_sinh'] ?? '');
        $gioiTinh = $normalizeGender($_POST['gioi_tinh'] ?? '');
        $idLop = (int)($_POST['id_lop'] ?? 0);
        $email = Helper::sanitize($_POST['email'] ?? '');
        $sdt = Helper::sanitize($_POST['sdt'] ?? '');
        $password = $_POST['password'] ?? '';
        $statusInput = $_POST['trang_thai'] ?? 'auto';
        
        error_log('Form data - maSinhvien: ' . $maSinhvien . ', hoTen: ' . $hoTen . ', idLop: ' . $idLop . ', ngaySinh: ' . $ngaySinh);
        
        if ($maSinhvien === '' || $hoTen === '' || empty($ngaySinh) || $idLop === 0) {
            error_log('Validation failed - missing required fields');
            $errors[] = $lang['users']['error_required'];
        } elseif ($studentExists($maSinhvien)) {
            error_log('Validation failed - student code already exists: ' . $maSinhvien);
            $errors[] = $lang['users']['error_exists'];
        }
        
        if ($password !== '') {
            $passwordError = $validatePassword($password);
            if ($passwordError !== null) {
                $errors[] = $passwordError;
            }
        }

        $avatarFilename = '';
        // Ảnh đại diện là tùy chọn - chỉ upload nếu có file và không bắt buộc phải thành công
        if (empty($errors) && isset($_FILES['anh']) && $_FILES['anh']['error'] !== UPLOAD_ERR_NO_FILE) {
            error_log('Attempting to upload avatar file. Error code: ' . $_FILES['anh']['error']);
            $upload = Helper::uploadFile($_FILES['anh'], UPLOAD_PATH, ['jpg', 'jpeg', 'png']);
            if ($upload['success']) {
                $avatarFilename = $upload['filename'];
                error_log('Avatar upload successful: ' . $avatarFilename);
            } else {
                // Chỉ log warning, không chặn việc thêm sinh viên nếu upload ảnh fail
                error_log('Avatar upload failed: ' . ($upload['message'] ?? 'Unknown error'));
                // Không thêm error vào $errors - ảnh là tùy chọn
            }
        } else {
            error_log('No avatar file uploaded (optional)');
        }

        if (empty($errors)) {
            try {
            $plainPassword = $password !== '' ? $password : $maSinhvien;
            if ($password === '') {
                $passwordError = $validatePassword($plainPassword);
                if ($passwordError !== null) {
                    $errors[] = 'Mã sinh viên không đáp ứng yêu cầu mật khẩu. ' . $passwordError . ' Vui lòng nhập mật khẩu riêng.';
                }
            }
            $data = [
                'ma_sinhvien' => $maSinhvien,
                'hoten' => $hoTen,
                'username' => Helper::generateUsername($hoTen),
                'ngay_sinh' => $ngaySinh,
                'gioi_tinh' => $gioiTinh,
                'id_lop' => $idLop,
                'email' => $email,
                'sdt' => $sdt,
                'password' => $plainPassword,
                'trang_thai' => $statusInput
            ];
            if ($avatarFilename !== '') {
                $data['anh'] = $avatarFilename;
            }
            $created = $userController->createUser($data);
                error_log('createUser result: ' . var_export($created, true));
                error_log('Data being inserted: ' . json_encode($data));
                
                // Kiểm tra xem sinh viên đã được insert chưa
                $checkStmt = $db->prepare("SELECT id FROM sinhvien WHERE ma_sinhvien = ? LIMIT 1");
                $checkStmt->execute([$maSinhvien]);
                $insertedId = $checkStmt->fetchColumn();
                error_log('Inserted student ID: ' . var_export($insertedId, true));
                
                if ($created === true || $created > 0 || $insertedId !== false) {
                    error_log('Checking email send conditions - send_email POST: ' . var_export($_POST['send_email'] ?? 'NOT SET', true) . ', email: ' . $email);
                    
                    if (!empty($_POST['send_email']) && $_POST['send_email'] === '1' && !empty($email)) {
                        error_log('Sending email to: ' . $email);
                        $usernameGenerated = Helper::generateUsername($hoTen);
                        $usernameLookup = $db->prepare("SELECT username FROM sinhvien WHERE ma_sinhvien = ? LIMIT 1");
                        $usernameLookup->execute([$maSinhvien]);
                        $usernameFromDb = $usernameLookup->fetchColumn();
                        if (!empty($usernameFromDb)) {
                            $usernameGenerated = $usernameFromDb;
                        }
                        $subject = str_replace(
                            ['{ma_sinhvien}', '{hoten}', '{username}'],
                            [$maSinhvien, $hoTen, $usernameGenerated],
                            $lang['users']['import_email_subject']
                        );
                        $body = str_replace(
                            ['{hoten}', '{ma_sinhvien}', '{username}', '{password}', '{login_url}', '{year}'],
                            [$hoTen, $maSinhvien, $usernameGenerated, $plainPassword, $studentLoginUrl, $currentYear],
                            $lang['users']['import_email_body']
                        );
                        $emailResult = $queueStudentEmail($email, $subject, $body);
                        error_log('Email queued result: ' . var_export($emailResult, true));
                    } else {
                        error_log('Email not sent - send_email checkbox not checked or email empty');
                        if (!empty($email)) {
                            error_log('Note: Email exists (' . $email . ') but send_email checkbox was not checked');
                        }
                    }
                    // Đảm bảo thông báo có giá trị
                    $successMsg = $lang['users']['success_add'] ?? 'Đã thêm sinh viên thành công.';
                    
                    // Debug: Log message
                    error_log('Setting success message: ' . $successMsg);
                    
                    // Lưu vào session
                    $_SESSION['user_success_message'] = $successMsg;
                    
                    // Reset tất cả filter sau khi thêm thành công để hiển thị sinh viên mới
                    $redirectUrl = SecureAccess::buildUrl('dashboard.php', ['p' => SecureAccess::encryptPage('users')]);
                    
                    // Clean output buffer và redirect
                    $obLevel = ob_get_level();
                    if ($obLevel > 0) {
                        // Clean tất cả output buffers
                        for ($i = 0; $i < $obLevel; $i++) {
                            ob_end_clean();
                        }
                    }
                    
                    // Nếu vẫn có output, dùng JavaScript redirect
                    if (ob_get_level() > 0 || headers_sent()) {
                        echo '<script>window.location.href = ' . json_encode($redirectUrl) . ';</script>';
                        echo '<noscript><meta http-equiv="refresh" content="0;url=' . htmlspecialchars($redirectUrl) . '"></noscript>';
                        exit();
                    }
                    
                    header('Location: ' . $redirectUrl);
                    exit();
                } else {
                    $dbError = $db->errorInfo();
                    $errorMsg = 'Không thể thêm sinh viên. ';
                    if (!empty($dbError[2])) {
                        $errorMsg .= 'Lỗi: ' . $dbError[2];
                        error_log('Database error creating user: ' . $dbError[2]);
                    } else {
                        error_log('createUser returned false but no database error');
                    }
                    $errors[] = $errorMsg;
                }
            } catch (\Exception $e) {
                error_log('Error creating user: ' . $e->getMessage());
                $errors[] = 'Lỗi khi thêm sinh viên: ' . $e->getMessage();
            } catch (\Error $e) {
                error_log('Fatal error creating user: ' . $e->getMessage());
                $errors[] = 'Lỗi nghiêm trọng khi thêm sinh viên. Vui lòng liên hệ quản trị viên.';
            }
        }
        
        if (!empty($errors)) {
            error_log('Errors found when adding user: ' . implode(', ', $errors));
            $_SESSION['user_error_messages'] = $errors;
            // Giữ lại dữ liệu form trong session để hiển thị lại
            $_SESSION['user_form_data'] = $_POST;
            $redirectUrl = SecureAccess::buildUrl('dashboard.php', ['p' => SecureAccess::encryptPage('users')]);
            
            // Clean output buffer và redirect
            $obLevel = ob_get_level();
            if ($obLevel > 0) {
                // Clean tất cả output buffers
                for ($i = 0; $i < $obLevel; $i++) {
                    ob_end_clean();
                }
            }
            
            // Nếu vẫn có output, dùng JavaScript redirect
            if (ob_get_level() > 0 || headers_sent()) {
                echo '<script>window.location.href = ' . json_encode($redirectUrl) . ';</script>';
                echo '<noscript><meta http-equiv="refresh" content="0;url=' . htmlspecialchars($redirectUrl) . '"></noscript>';
                exit();
            }
            
            header('Location: ' . $redirectUrl);
            exit();
        }
    }

    if (isset($_POST['update_user'])) {
        $userId = (int)($_POST['user_id'] ?? 0);
        $maSinhvien = Helper::sanitize($_POST['ma_sinhvien'] ?? '');
        $hoTen = Helper::sanitize($_POST['hoten'] ?? '');
        $ngaySinh = $normalizeDate($_POST['ngay_sinh'] ?? '');
        $gioiTinh = $normalizeGender($_POST['gioi_tinh'] ?? '');
        $idLop = (int)($_POST['id_lop'] ?? 0);
        $email = Helper::sanitize($_POST['email'] ?? '');
        $sdt = Helper::sanitize($_POST['sdt'] ?? '');
        $statusInput = $_POST['trang_thai'] ?? 'auto';
        $password = $_POST['password'] ?? '';

        if ($userId <= 0 || $maSinhvien === '' || $hoTen === '' || empty($ngaySinh) || $idLop === 0) {
            $errors[] = $lang['users']['error_required'];
        } else {
            $existingId = $studentExists($maSinhvien);
            if ($existingId && (int)$existingId !== $userId) {
                $errors[] = $lang['users']['error_exists'];
            }
        }
        
        if ($password !== '') {
            $passwordError = $validatePassword($password);
            if ($passwordError !== null) {
                $errors[] = $passwordError;
            }
        }

        $avatarFilename = null;
        if (empty($errors) && isset($_FILES['anh']) && $_FILES['anh']['error'] !== UPLOAD_ERR_NO_FILE) {
            $upload = Helper::uploadFile($_FILES['anh'], UPLOAD_PATH, ['jpg', 'jpeg', 'png']);
            if ($upload['success']) {
                $avatarFilename = $upload['filename'];
            } else {
                $errors[] = $lang['users']['error_avatar_upload'];
            }
        }

        if (empty($errors)) {
                $data = [
                    'ma_sinhvien' => $maSinhvien,
                    'hoten' => $hoTen,
                    'ngay_sinh' => $ngaySinh,
                    'gioi_tinh' => $gioiTinh,
                    'id_lop' => $idLop,
                    'email' => $email,
                    'sdt' => $sdt,
                    'trang_thai' => $statusInput,
                    'password' => $password
                ];
                if ($avatarFilename !== null) {
                    $data['anh'] = $avatarFilename;
                }
                $updated = $userController->updateUser($userId, $data);
                if ($updated) {
                    $success = $lang['users']['success_update'];
                } else {
                    $errors[] = $lang['common']['error'];
                }
            }
        }
    }

    if (isset($_POST['export_selected'])) {
        if (!empty($_POST['selected_ids']) && is_array($_POST['selected_ids'])) {
            $selectedIds = array_map('intval', $_POST['selected_ids']);
            $placeholders = implode(',', array_fill(0, count($selectedIds), '?'));
            
            $stmt = $db->prepare("SELECT sv.ma_sinhvien, sv.hoten, sv.ngay_sinh, sv.gioi_tinh, l.ten_lop, k.ten_khoa, sv.email, sv.sdt, sv.trang_thai FROM sinhvien sv LEFT JOIN lop l ON sv.id_lop = l.id LEFT JOIN khoa k ON l.id_khoa = k.id WHERE sv.id IN ($placeholders) ORDER BY k.ten_khoa, l.ten_lop, sv.ma_sinhvien");
            $stmt->execute($selectedIds);
            $students = $stmt->fetchAll();
            
            if (!empty($students)) {
                ob_clean();
                header('Content-Type: text/csv; charset=utf-8');
                header('Content-Disposition: attachment; filename=sinhvien_export_selected_' . date('Y-m-d') . '.csv');
                
                $output = fopen('php://output', 'w');
                fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
                
                fputcsv($output, ['ma_sinhvien', 'hoten', 'ngay_sinh', 'gioi_tinh', 'ten_lop', 'ten_khoa', 'email', 'sdt', 'trang_thai']);
                
                foreach ($students as $student) {
                    fputcsv($output, [
                        $student['ma_sinhvien'],
                        $student['hoten'],
                        $student['ngay_sinh'],
                        $student['gioi_tinh'],
                        $student['ten_lop'] ?? '',
                        $student['ten_khoa'] ?? '',
                        $student['email'] ?? '',
                        $student['sdt'] ?? '',
                        $student['trang_thai'] ?? ''
                    ]);
                }
                
                fclose($output);
                exit();
            }
        }
        $errors[] = 'Vui lòng chọn ít nhất một sinh viên để xuất Excel';
    }
    
    if (isset($_POST['delete_selected']) && !empty($_POST['selected_ids']) && is_array($_POST['selected_ids'])) {
        $deleted = 0;
        foreach ($_POST['selected_ids'] as $id) {
            $userId = (int)$id;
            if ($userId > 0) {
                $userController->deleteUser($userId);
                $deleted++;
            }
        }
        if ($deleted > 0) {
            $success = str_replace('{count}', $deleted, $lang['users']['success_delete_selected']);
        }
    }

    if (isset($_POST['delete_user'])) {
        $userController->deleteUser((int)$_POST['user_id']);
        $success = $lang['users']['success_delete'];
    }

    if (isset($_POST['send_password_selected'])) {
        $passwordDefault = trim($_POST['password_default'] ?? '');
        $selectedRaw = $_POST['send_selected_ids'] ?? '';
        $selectedIds = array_filter(array_map('intval', explode(',', $selectedRaw)));

        if ($passwordDefault === '' || empty($selectedIds)) {
            $errors[] = $lang['users']['error_send_password_required'];
        } else {
            $passwordError = $validatePassword($passwordDefault);
            if ($passwordError !== null) {
                $errors[] = $passwordError;
            }
        }
        
        if (empty($errors)) {
            $placeholders = implode(',', array_fill(0, count($selectedIds), '?'));
            $stmt = $db->prepare("SELECT id, ma_sinhvien, hoten, username, email FROM sinhvien WHERE id IN ($placeholders)");
            $stmt->execute($selectedIds);
            $students = $stmt->fetchAll();

            $sentCount = 0;
            $skippedCount = 0;

            foreach ($students as $student) {
                $email = trim($student['email'] ?? '');
                if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $skippedCount++;
                    continue;
                }

                $userController->updateUser((int)$student['id'], ['password' => $passwordDefault]);

                $generatedUsername = $student['username'] ?? Helper::generateUsername($student['hoten']);
                $subject = str_replace(
                    ['{ma_sinhvien}', '{hoten}', '{username}'],
                    [$student['ma_sinhvien'], $student['hoten'], $generatedUsername],
                    $lang['users']['import_email_subject']
                );
                $body = str_replace(
                    ['{hoten}', '{ma_sinhvien}', '{username}', '{password}', '{login_url}', '{year}'],
                    [$student['hoten'], $student['ma_sinhvien'], $generatedUsername, $passwordDefault, $studentLoginUrl, $currentYear],
                    $lang['users']['import_email_body']
                );
                $queueStudentEmail($email, $subject, $body);
                $sentCount++;
            }

            if ($sentCount > 0) {
                $success = str_replace('{count}', $sentCount, $lang['users']['success_send_password']);
            }
            if ($skippedCount > 0 || $sentCount === 0) {
                $errors[] = $lang['users']['error_send_password_email'];
            }
        }
    }

    if (isset($_POST['update_status_user'])) {
        $userId = (int)($_POST['user_id'] ?? 0);
        $statusInput = $_POST['trang_thai'] ?? 'auto';
        if ($userId > 0) {
            $userController->updateUser($userId, ['trang_thai' => $statusInput]);
            $success = $lang['users']['success_status_update'];
        }
    }

    if (isset($_POST['import_excel']) && isset($_FILES['excel_file'])) {
        $selectedImportClass = (int)($_POST['import_id_lop'] ?? 0);
        $defaultImportPassword = trim($_POST['import_password'] ?? '');

        if ($selectedImportClass <= 0) {
            $errors[] = $lang['users']['import_class_required'];
        }
        
        if ($defaultImportPassword !== '') {
            $passwordError = $validatePassword($defaultImportPassword);
            if ($passwordError !== null) {
                $errors[] = $passwordError;
            }
        }

        if (empty($errors)) {
            $file = $_FILES['excel_file'];
            if ($file['error'] !== 0) {
                $errors[] = $lang['users']['import_invalid_type'];
            } elseif ((int)$file['size'] <= 0) {
                $errors[] = $lang['users']['import_invalid_type'];
            } else {
                // Sử dụng Helper::readSpreadsheet() để tận dụng fallback CSV parsing đã sửa
                $rows = Helper::readSpreadsheet($file, $importWarnings, $importErrorMessage);
                
                if (empty($rows)) {
                    $errors[] = $importErrorMessage ?? $lang['users']['import_invalid_type'];
                } else {
                    // Loại bỏ các dòng header trống
                    while (!empty($rows) && count(array_filter($rows[0], static fn($v) => trim((string)$v) !== '')) === 0) {
                        array_shift($rows);
                    }

                    if (empty($rows)) {
                        $errors[] = $lang['users']['import_invalid_type'];
                    } else {
                        $header = array_shift($rows);

                        $headerNormalizedRaw = [];
                        foreach ($header as $idx => $value) {
                            $cleanValue = (string)$value;
                            if (substr($cleanValue, 0, 3) === "\xEF\xBB\xBF") {
                                $cleanValue = substr($cleanValue, 3);
                            }
                            $headerNormalizedRaw[$idx] = trim(str_replace("\xC2\xA0", ' ', $cleanValue));
                        }
                        $header = $headerNormalizedRaw;

                        $normalizeKey = static function ($value) {
                            $value = (string)$value;
                            if ($value === '') {
                                return '';
                            }
                            $value = preg_replace('/\x{FEFF}/u', '', $value);
                            $value = strtolower(trim($value));
                            if ($value === '') {
                                return '';
                            }
                            $normalized = function_exists('iconv')
                                ? iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value)
                                : $value;
                            if ($normalized === false || $normalized === null) {
                                $normalized = $value;
                            }
                            return preg_replace('/[^a-z0-9]+/i', '', $normalized) ?? '';
                        };

                        $normalizedIndex = [];
                        foreach ($header as $index => $column) {
                            $normalizedHeader = $normalizeKey($column);
                            if ($normalizedHeader === '') {
                                $normalizedHeader = $normalizeKey(trim(str_replace("\xC2\xA0", ' ', (string)$column)));
                            }
                            if ($normalizedHeader !== '' && !isset($normalizedIndex[$normalizedHeader])) {
                                $normalizedIndex[$normalizedHeader] = $index;
                            }
                        }

                        // Map các cột có thể có
                        $colMap = [
                            'masinhvien' => $normalizedIndex['masinhvien'] ?? $normalizedIndex['masv'] ?? $normalizedIndex['mssv'] ?? $normalizedIndex['ma'] ?? null,
                            'hoten' => $normalizedIndex['hoten'] ?? $normalizedIndex['ten'] ?? $normalizedIndex['hovaten'] ?? $normalizedIndex['hovten'] ?? null,
                            'ngaysinh' => $normalizedIndex['ngaysinh'] ?? $normalizedIndex['sinh'] ?? $normalizedIndex['birthday'] ?? null,
                            'gioitinh' => $normalizedIndex['gioitinh'] ?? $normalizedIndex['gt'] ?? $normalizedIndex['gender'] ?? null,
                            'email' => $normalizedIndex['email'] ?? $normalizedIndex['mail'] ?? null,
                            'sdt' => $normalizedIndex['sdt'] ?? $normalizedIndex['phone'] ?? $normalizedIndex['dienthoai'] ?? null,
                        ];

                        // Kiểm tra cột bắt buộc
                        if ($colMap['masinhvien'] === null || $colMap['hoten'] === null) {
                            $errors[] = $lang['users']['import_missing_columns'] ?? 'File Excel thiếu cột mã sinh viên hoặc họ tên.';
                        } else {
                            // Bắt đầu insert dữ liệu
                            $successCount = 0;
                            $errorCount = 0;
                            $duplicateCount = 0;
                            $errorMessages = [];

                            // Tăng giới hạn thời gian và bộ nhớ để xử lý file lớn
                            @set_time_limit(300); // 5 phút
                            @ini_set('memory_limit', '256M');

                            try {
                                foreach ($rows as $rowIndex => $row) {
                                    try {
                                        $maSinhvien = trim($row[$colMap['masinhvien']] ?? '');
                                        $hoTen = trim($row[$colMap['hoten']] ?? '');

                                        if (empty($maSinhvien) || empty($hoTen)) {
                                            $errorCount++;
                                            continue;
                                        }

                                        // Kiểm tra trùng lặp
                                        if ($studentExists($maSinhvien)) {
                                            $duplicateCount++;
                                            continue;
                                        }

                                        // Lấy các giá trị khác
                                        $ngaySinh = null;
                                        if ($colMap['ngaysinh'] !== null && isset($row[$colMap['ngaysinh']])) {
                                            $ngaySinh = $normalizeDate($row[$colMap['ngaysinh']]);
                                        }

                                        $gioiTinh = 'Nam';
                                        if ($colMap['gioitinh'] !== null && isset($row[$colMap['gioitinh']])) {
                                            $gioiTinh = $normalizeGender($row[$colMap['gioitinh']]);
                                        }

                                        $email = '';
                                        if ($colMap['email'] !== null && isset($row[$colMap['email']])) {
                                            $email = trim($row[$colMap['email']]);
                                        }

                                        $sdt = '';
                                        if ($colMap['sdt'] !== null && isset($row[$colMap['sdt']])) {
                                            $sdt = trim($row[$colMap['sdt']]);
                                        }

                                        // Sử dụng lớp được chọn từ form
                                        $idLop = $selectedImportClass;

                                        // Sử dụng mật khẩu mặc định từ form hoặc mã sinh viên
                                        $plainPassword = $defaultImportPassword !== '' ? $defaultImportPassword : $maSinhvien;
                                        if ($defaultImportPassword === '') {
                                            $passwordError = $validatePassword($plainPassword);
                                            if ($passwordError !== null) {
                                                $errorCount++;
                                                $errorMessages[] = "Dòng " . ($rowIndex + 2) . " (Mã SV: {$maSinhvien}): Mã sinh viên không đáp ứng yêu cầu mật khẩu. " . $passwordError . " Vui lòng nhập mật khẩu mặc định.";
                                                continue;
                                            }
                                        }

                                        // Tạo dữ liệu để insert
                                        $data = [
                                            'ma_sinhvien' => $maSinhvien,
                                            'hoten' => $hoTen,
                                            'username' => Helper::generateUsername($hoTen),
                                            'ngay_sinh' => $ngaySinh ?? date('Y-m-d'),
                                            'gioi_tinh' => $gioiTinh,
                                            'id_lop' => $idLop,
                                            'email' => $email,
                                            'sdt' => $sdt,
                                            'password' => $plainPassword,
                                            'trang_thai' => 'active'
                                        ];

                                        // Insert vào database
                                        $created = $userController->createUser($data);

                                        if ($created === true || $created > 0) {
                                            $successCount++;
                                        } else {
                                            $errorCount++;
                                            $errorMessages[] = "Dòng " . ($rowIndex + 2) . ": Không thể thêm sinh viên $maSinhvien";
                                        }
                                    } catch (\Exception $e) {
                                        $errorCount++;
                                        error_log('Error importing row ' . ($rowIndex + 2) . ': ' . $e->getMessage());
                                        $errorMessages[] = "Dòng " . ($rowIndex + 2) . ": " . $e->getMessage();
                                    }
                                }

                                // Hiển thị kết quả
                                if ($successCount > 0) {
                                    $_SESSION['user_success_message'] = "Đã nhập thành công $successCount sinh viên.";
                                    if ($duplicateCount > 0) {
                                        $_SESSION['user_success_message'] .= " Bỏ qua $duplicateCount sinh viên trùng lặp.";
                                    }
                                    if ($errorCount > 0) {
                                        $_SESSION['user_warning_message'] = "Có $errorCount dòng bị lỗi: " . implode(', ', array_slice($errorMessages, 0, 5));
                                    }
                                } else {
                                    if ($errorCount > 0) {
                                        $errors[] = "Không thể nhập dữ liệu. Có $errorCount lỗi.";
                                        if (!empty($errorMessages)) {
                                            $errors = array_merge($errors, array_slice($errorMessages, 0, 10));
                                        }
                                    } else {
                                        $errors[] = "Không có dữ liệu hợp lệ để nhập.";
                                    }
                                }

                                // Redirect sau khi import
                                if (!empty($errors)) {
                                    $_SESSION['user_error_messages'] = $errors;
                                }
                                
                                $redirectUrl = SecureAccess::buildUrl('dashboard.php', ['p' => SecureAccess::encryptPage('users')]);
                                
                                // Clean output buffer và redirect
                                $obLevel = ob_get_level();
                                if ($obLevel > 0) {
                                    // Clean tất cả output buffers
                                    for ($i = 0; $i < $obLevel; $i++) {
                                        ob_end_clean();
                                    }
                                }
                                
                                // Nếu vẫn có output, dùng JavaScript redirect
                                if (ob_get_level() > 0 || headers_sent()) {
                                    echo '<script>window.location.href = ' . json_encode($redirectUrl) . ';</script>';
                                    echo '<noscript><meta http-equiv="refresh" content="0;url=' . htmlspecialchars($redirectUrl) . '"></noscript>';
                                    exit();
                                }
                                
                                header('Location: ' . $redirectUrl);
                                exit();

                            } catch (\Exception $e) {
                                error_log('Fatal error importing Excel: ' . $e->getMessage());
                                $errors[] = 'Lỗi khi nhập dữ liệu: ' . $e->getMessage();
                            }
                        }
                    }
                }
            }
        }
    }

$keyword = trim($_GET['search'] ?? '');
$letterInput = strtoupper(trim($_GET['letter'] ?? ''));
$letter = $letterInput !== '' ? substr($letterInput, 0, 1) : '';
$khoaFilter = $_GET['khoa_filter'] ?? 'all';
$lopFilter = $_GET['lop_filter'] ?? 'all';
$genderFilter = $_GET['gender_filter'] ?? 'all';
$statusFilter = $_GET['status_filter'] ?? 'all';

$params = [];
$conditions = [];

if ($keyword !== '') {
    $conditions[] = '(sv.hoten LIKE ? OR sv.ma_sinhvien LIKE ? OR sv.email LIKE ? OR l.ten_lop LIKE ? OR k.ten_khoa LIKE ?)';
    $params[] = '%' . $keyword . '%';
    $params[] = '%' . $keyword . '%';
    $params[] = '%' . $keyword . '%';
    $params[] = '%' . $keyword . '%';
    $params[] = '%' . $keyword . '%';
}

if ($letter !== '') {
    $conditions[] = 'sv.hoten LIKE ?';
    $params[] = $letter . '%';
}

if ($khoaFilter !== '' && $khoaFilter !== 'all') {
    $conditions[] = 'k.id = ?';
    $params[] = (int)$khoaFilter;
}

if ($lopFilter !== '' && $lopFilter !== 'all') {
    $conditions[] = 'l.id = ?';
    $params[] = (int)$lopFilter;
}

if ($genderFilter !== '' && $genderFilter !== 'all') {
    $conditions[] = 'sv.gioi_tinh = ?';
    $params[] = $genderFilter;
}

if ($statusFilter !== '' && $statusFilter !== 'all') {
    $conditions[] = 'sv.trang_thai = ?';
    $params[] = $statusFilter;
}

// Phân trang
$perPage = 20;
$currentPage = max(1, (int)($_GET['page'] ?? 1));
$offset = ($currentPage - 1) * $perPage;

try {
    // Đếm tổng số bản ghi
    $countSql = "SELECT COUNT(*) FROM sinhvien sv LEFT JOIN lop l ON sv.id_lop = l.id LEFT JOIN khoa k ON l.id_khoa = k.id";
    if (!empty($conditions)) {
        $countSql .= ' WHERE ' . implode(' AND ', $conditions);
    }
    $countStmt = $db->prepare($countSql);
    $countStmt->execute($params);
    $totalUsers = (int)$countStmt->fetchColumn();
    
    // Lấy dữ liệu có phân trang
    $sql = "SELECT sv.*, l.ten_lop, k.ten_khoa FROM sinhvien sv LEFT JOIN lop l ON sv.id_lop = l.id LEFT JOIN khoa k ON l.id_khoa = k.id";
    if (!empty($conditions)) {
        $sql .= ' WHERE ' . implode(' AND ', $conditions);
    }
    $sql .= ' ORDER BY k.ten_khoa ASC, l.ten_lop ASC, sv.ma_sinhvien ASC';
    $sql .= ' LIMIT ? OFFSET ?';
    
    $params[] = $perPage;
    $params[] = $offset;

    // Debug: Log query
    error_log('Users query: ' . $sql);
    error_log('Query params: ' . json_encode($params));

    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $users = $stmt->fetchAll();
    
    // Tính số trang
    $totalPages = max(1, ceil($totalUsers / $perPage));
    
    // Debug: Log results
    error_log('Total users found: ' . $totalUsers . ', Page: ' . $currentPage . '/' . $totalPages);
} catch (\Exception $e) {
    error_log('Error fetching users: ' . $e->getMessage());
    $users = [];
    $totalUsers = 0;
    $totalPages = 1;
    $currentPage = 1;
    if (!isset($errors) || !is_array($errors)) {
        $errors = [];
    }
    $errors[] = 'Lỗi khi tải danh sách sinh viên: ' . $e->getMessage();
}
$letters = range('A', 'Z');
$isFilterActive = ($keyword !== '' || $letter !== '' || ($khoaFilter !== '' && $khoaFilter !== 'all') || ($lopFilter !== '' && $lopFilter !== 'all') || ($genderFilter !== '' && $genderFilter !== 'all') || ($statusFilter !== '' && $statusFilter !== 'all'));
?>
<div class="page-header">
    <h2><?= $lang['users']['title'] ?></h2>
    <div class="header-tools">
        <button type="button" class="ai-helper-btn" onclick="openStudentChatbot()">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M12 3a9 9 0 0 0-9 9 9 9 0 0 0 9 9 9 9 0 0 0 9-9 9 9 0 0 0-9-9zm0 4a2 2 0 1 1 0 4 2 2 0 0 1 0-4zm0 12a6 6 0 0 1-5.196-3h10.392A6 6 0 0 1 12 19z"></path>
            </svg>
            AI Chatbot
        </button>
        <div class="quick-actions">
            <button class="quick-actions-btn" type="button" onclick="toggleQuickActions(event, 'usersActions')">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <line x1="4" y1="6" x2="20" y2="6"></line>
                    <line x1="4" y1="12" x2="20" y2="12"></line>
                    <line x1="4" y1="18" x2="14" y2="18"></line>
                </svg>
                <?= $lang['users']['quick_actions'] ?>
            </button>
            <div class="quick-actions-menu" id="usersActions">
            <button type="button" onclick="showModal('addUserModal')">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <line x1="12" y1="5" x2="12" y2="19"></line>
                    <line x1="5" y1="12" x2="19" y2="12"></line>
                </svg>
                <?= $lang['users']['quick_add_single'] ?>
            </button>
            <button type="button" onclick="showModal('importModal')">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                    <polyline points="17 8 12 3 7 8"></polyline>
                    <line x1="12" y1="3" x2="12" y2="15"></line>
                </svg>
                <?= $lang['users']['quick_import'] ?>
            </button>
            <button type="button" class="disabled" id="sendPasswordSelected" data-default="<?= $lang['users']['quick_send_password'] ?>" onclick="openSendPasswordModal()">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M12 11a4 4 0 1 0-4-4"></path>
                    <path d="M21 21v-2a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4v2"></path>
                    <polyline points="16 11 18 13 22 9"></polyline>
                </svg>
                <?= $lang['users']['quick_send_password'] ?>
            </button>
            <a href="dashboard.php?p=<?= SecureAccess::encryptPage('users') ?>&export_excel=1">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                    <polyline points="7 10 12 15 17 10"></polyline>
                    <line x1="12" y1="15" x2="12" y2="3"></line>
                </svg>
                Xuất Excel tất cả
            </a>
            <button type="button" class="disabled" id="exportSelectedUsers" onclick="exportSelectedUsers()">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                    <polyline points="7 10 12 15 17 10"></polyline>
                    <line x1="12" y1="15" x2="12" y2="3"></line>
                </svg>
                <span class="quick-action-label">Xuất Excel đã chọn</span>
            </button>
            <button type="button" class="danger disabled" id="deleteSelectedUsers" data-default="<?= $lang['users']['quick_delete'] ?>" onclick="deleteSelectedUsers()">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <polyline points="3 6 5 6 21 6"></polyline>
                    <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
                </svg>
                <?= $lang['users']['quick_delete'] ?>
            </button>
            </div>
        </div>
    </div>
</div>

<div class="filter-bar">
    <button type="button" class="filter-toggle <?= $isFilterActive ? 'active' : '' ?>" onclick="toggleFilter(event, 'usersFilter')">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M3 4h18"></path>
            <path d="M8 8h8"></path>
            <path d="M10 12h4"></path>
            <path d="M12 16h0"></path>
        </svg>
        <?= $lang['users']['filter_toggle'] ?>
    </button>
    <div class="filter-panel" id="usersFilter" onclick="event.stopPropagation();">
        <form method="GET">
            <input type="hidden" name="page" value="users">
            <div class="form-row">
                <div class="form-group">
                    <label><?= $lang['users']['search_label'] ?></label>
                    <input type="text" name="search" value="<?= htmlspecialchars($keyword) ?>" placeholder="<?= $lang['users']['search_placeholder'] ?>">
                </div>
                <div class="form-group">
                    <label><?= $lang['users']['khoa_filter'] ?></label>
                    <select name="khoa_filter">
                        <option value="all"><?= $lang['users']['khoa_filter_all'] ?></option>
                        <?php foreach ($khoaList as $khoa): ?>
                            <option value="<?= $khoa['id'] ?>" <?= ($khoaFilter == $khoa['id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($khoa['ten_khoa']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label><?= $lang['users']['lop_filter'] ?></label>
                    <select name="lop_filter">
                        <option value="all"><?= $lang['users']['lop_filter_all'] ?></option>
                        <?php foreach ($lopList as $lop): ?>
                            <option value="<?= $lop['id'] ?>" <?= ($lopFilter == $lop['id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars(($lop['ten_khoa'] ? $lop['ten_khoa'] . ' - ' : '') . $lop['ten_lop']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label><?= $lang['users']['gender_filter'] ?></label>
                    <select name="gender_filter">
                        <option value="all" <?= $genderFilter === 'all' ? 'selected' : '' ?>><?= $lang['users']['gender_all'] ?></option>
                        <option value="Nam" <?= $genderFilter === 'Nam' ? 'selected' : '' ?>><?= $lang['users']['gender_male'] ?></option>
                        <option value="Nữ" <?= $genderFilter === 'Nữ' ? 'selected' : '' ?>><?= $lang['users']['gender_female'] ?></option>
                    </select>
                </div>
                <div class="form-group">
                    <label><?= $lang['users']['status_filter'] ?></label>
                    <select name="status_filter">
                        <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>><?= htmlspecialchars($lang['users']['status_all']) ?></option>
                        <?php foreach ($statusOptions as $key => $label): ?>
                            <option value="<?= $key ?>" <?= $statusFilter === $key ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="alphabet-filter">
                <button type="submit" name="letter" value="" class="<?= $letter === '' ? 'active' : '' ?>"><?= $lang['users']['letter_all'] ?></button>
                <?php foreach ($letters as $char): ?>
                    <button type="submit" name="letter" value="<?= $char ?>" class="<?= $letter === $char ? 'active' : '' ?>"><?= $char ?></button>
                <?php endforeach; ?>
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary"><?= $lang['users']['filter_apply'] ?></button>
                <a href="dashboard.php?p=<?= SecureAccess::encryptPage('users') ?>" class="btn btn-secondary"><?= $lang['users']['filter_reset'] ?></a>
            </div>
        </form>
    </div>
</div>

<?php 
// Khởi tạo biến messages
$success = null;
$importWarnings = $importWarnings ?? [];

// Debug: Check session
error_log('Checking session for user_success_message: ' . (isset($_SESSION['user_success_message']) ? 'exists' : 'not exists'));

// Lấy success message từ session
if (isset($_SESSION['user_success_message'])) {
    $success = $_SESSION['user_success_message'];
    error_log('Found success message in session: ' . $success);
    unset($_SESSION['user_success_message']);
}

// Lấy warning message từ session
if (isset($_SESSION['user_warning_message'])) {
    $importWarnings[] = $_SESSION['user_warning_message'];
    unset($_SESSION['user_warning_message']);
}

// Lấy error messages từ session
if (isset($_SESSION['user_error_messages'])) {
    error_log('Found error messages in session: ' . json_encode($_SESSION['user_error_messages']));
    if (!isset($errors) || !is_array($errors)) {
        $errors = [];
    }
    $errors = array_merge($errors, $_SESSION['user_error_messages']);
    unset($_SESSION['user_error_messages']);
} else {
    error_log('No error messages in session');
}
?>
<?php if (!empty($success)): ?>
    <div class="alert alert-success">
        <strong>Thành công!</strong> <?= htmlspecialchars($success) ?>
    </div>
<?php endif; ?>

<?php if (!empty($importWarnings)): ?>
    <div class="alert alert-warning">
        <?php foreach ($importWarnings as $warning): ?>
            <div><?= $warning ?></div>
        <?php endforeach; ?>
    </div>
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
            <input type="checkbox" id="selectAllUsers" onchange="toggleSelectAllUsers(this)">
            <span><?= sprintf($lang['users']['select_all'], $totalUsers) ?></span>
        </label>
    </div>
    <div class="card-body">
        <form method="POST" id="bulkUsersForm">
            <input type="hidden" name="delete_selected" value="1">
        <form method="POST" id="exportForm" style="display: none;">
            <input type="hidden" name="export_selected" value="1">
        </form>
            <div class="table-responsive">
                <table class="data-table data-table-compact">
                <thead>
                    <tr>
                        <th width="50"><input type="checkbox" disabled></th>
                        <th><?= $lang['users']['avatar'] ?></th>
                        <th><?= $lang['users']['student_code'] ?></th>
                        <th><?= $lang['users']['username'] ?></th>
                        <th><?= $lang['users']['fullname'] ?></th>
                        <th><?= $lang['users']['birthday'] ?></th>
                        <th><?= $lang['users']['gender'] ?></th>
                        <th><?= $lang['users']['class'] ?></th>
                        <th><?= $lang['users']['department'] ?></th>
                        <th><?= $lang['users']['status'] ?></th>
                        <th><?= $lang['users']['email'] ?></th>
                        <th><?= $lang['users']['phone'] ?></th>
                        <th><?= $lang['users']['actions'] ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($users)): ?>
                        <tr>
                            <td colspan="13" class="empty-state"><?= $lang['users']['empty_state'] ?></td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($users as $user): ?>
                            <?php
                                $usernameDisplay = $user['username'] ?? '';
                                if ($usernameDisplay === '' && !empty($user['hoten'])) {
                                    $usernameDisplay = Helper::generateUsername($user['hoten']);
                                }
                            ?>
                            <tr>
                                <td data-label="<?= htmlspecialchars($lang['users']['column_select'] ?? 'Chọn') ?>">
                                    <input type="checkbox" name="selected_ids[]" value="<?= $user['id'] ?>" class="user-checkbox" onchange="updateDeleteButtonUsers(); syncCheckboxesUsers(this)" data-user-id="<?= $user['id'] ?>">
                                </td>
                                <td data-label="<?= htmlspecialchars($lang['users']['avatar']) ?>">
                                    <?php
                                        $avatarUrl = $buildAvatarUrl($user['anh'] ?? '');
                                    ?>
                                    <?php if ($avatarUrl !== ''): ?>
                                        <img src="<?= htmlspecialchars($avatarUrl) ?>" alt="<?= htmlspecialchars($user['hoten']) ?>" class="table-avatar">
                                    <?php else: ?>
                                        <div class="table-avatar-placeholder"><?= strtoupper(mb_substr($user['hoten'] ?? '', 0, 1)) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td data-label="<?= htmlspecialchars($lang['users']['student_code']) ?>"><?= htmlspecialchars($user['ma_sinhvien']) ?></td>
                                <td data-label="<?= htmlspecialchars($lang['users']['username']) ?>"><?= htmlspecialchars($usernameDisplay) ?></td>
                                <td data-label="<?= htmlspecialchars($lang['users']['fullname']) ?>"><?= htmlspecialchars($user['hoten']) ?></td>
                                <td data-label="<?= htmlspecialchars($lang['users']['birthday']) ?>"><?= Helper::formatDate($user['ngay_sinh']) ?></td>
                                <td data-label="<?= htmlspecialchars($lang['users']['gender']) ?>"><?= htmlspecialchars($user['gioi_tinh']) ?></td>
                                <td data-label="<?= htmlspecialchars($lang['users']['class']) ?>"><?= htmlspecialchars($user['ten_lop'] ?? '') ?></td>
                                <td data-label="<?= htmlspecialchars($lang['users']['department']) ?>"><?= htmlspecialchars($user['ten_khoa'] ?? '') ?></td>
                                <?php
                                    $statusKey = $user['trang_thai'] ?? 'dang_hoc';
                                    if (!isset($statusOptions[$statusKey])) {
                                        $statusKey = 'dang_hoc';
                                    }
                                    $statusLabel = $statusOptions[$statusKey];
                                    $statusBadge = $statusBadges[$statusKey] ?? 'badge-success';
                                ?>
                                <td data-label="<?= htmlspecialchars($lang['users']['status']) ?>">
                                    <div class="status-cell">
                                        <span class="badge <?= $statusBadge ?>"><?= htmlspecialchars($statusLabel) ?></span>
                                        <form method="POST" class="status-form">
                                            <input type="hidden" name="user_id" value="<?= $user['id'] ?>">
                                            <select name="trang_thai" class="status-select" onchange="this.form.submit()">
                                                <option value="auto"><?= htmlspecialchars($lang['users']['status_auto']) ?></option>
                                                <?php foreach ($statusOptions as $key => $label): ?>
                                                    <option value="<?= $key ?>" <?= $statusKey === $key ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <input type="hidden" name="update_status_user" value="1">
                                        </form>
                                    </div>
                                </td>
                                <td data-label="<?= htmlspecialchars($lang['users']['email']) ?>"><?= htmlspecialchars($user['email'] ?? '') ?></td>
                                <td data-label="<?= htmlspecialchars($lang['users']['phone']) ?>"><?= htmlspecialchars($user['sdt'] ?? '') ?></td>
                                <td data-label="<?= htmlspecialchars($lang['users']['actions']) ?>">
                                    <div class="action-buttons">
                                        <button
                                            class="btn-icon btn-edit"
                                            type="button"
                                            title="<?= $lang['users']['edit'] ?>"
                                            onclick="openEditUserModal(this)"
                                            data-id="<?= $user['id'] ?>"
                                            data-code="<?= htmlspecialchars($user['ma_sinhvien'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                            data-name="<?= htmlspecialchars($user['hoten'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                            data-birthday="<?= htmlspecialchars($user['ngay_sinh'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                            data-gender="<?= htmlspecialchars($user['gioi_tinh'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                            data-id-lop="<?= htmlspecialchars($user['id_lop'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                            data-email="<?= htmlspecialchars($user['email'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                            data-phone="<?= htmlspecialchars($user['sdt'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                            data-status="<?= htmlspecialchars($user['trang_thai'] ?? 'auto', ENT_QUOTES, 'UTF-8') ?>"
                                            data-avatar="<?= htmlspecialchars($buildAvatarUrl($user['anh'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                        >
                                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path>
                                                <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path>
                                            </svg>
                                        </button>
                                        <form method="POST" style="display: inline;" onsubmit="return confirm('<?= $lang['users']['confirm_delete'] ?>')">
                                            <input type="hidden" name="user_id" value="<?= $user['id'] ?>">
                                            <button type="submit" name="delete_user" class="btn-icon btn-delete" title="<?= $lang['users']['delete'] ?>">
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
        
        <?php if ($totalPages > 1): ?>
        <div class="pagination">
            <div class="pagination-wrapper">
                <?php
                    $queryParams = $_GET;
                    unset($queryParams['page']);
                    $baseUrl = 'dashboard.php?p=' . SecureAccess::encryptPage('users');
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
                (Tổng: <strong><?= number_format($totalUsers) ?></strong> sinh viên)
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<div id="addUserModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3><?= $lang['users']['add_title'] ?></h3>
            <button class="modal-close" onclick="closeModal('addUserModal')">&times;</button>
        </div>
        <form method="POST" class="modal-body" enctype="multipart/form-data">
            <div class="form-row">
                <div class="form-group">
                    <label><?= $lang['users']['student_code'] ?></label>
                    <input type="text" name="ma_sinhvien" required>
                </div>
                <div class="form-group">
                    <label><?= $lang['users']['fullname'] ?></label>
                    <input type="text" name="hoten" required>
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label><?= $lang['users']['birthday'] ?></label>
                    <input type="date" name="ngay_sinh" required>
                </div>
                <div class="form-group">
                    <label><?= $lang['users']['gender'] ?></label>
                    <select name="gioi_tinh" required>
                        <option value="Nam"><?= $lang['users']['gender_male'] ?></option>
                        <option value="Nữ"><?= $lang['users']['gender_female'] ?></option>
                    </select>
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label><?= $lang['users']['class'] ?></label>
                    <select name="id_lop" required>
                        <option value=""><?= $lang['users']['class_select'] ?></option>
                        <?php foreach ($lopList as $lop): ?>
                            <option value="<?= $lop['id'] ?>">
                                <?= htmlspecialchars(($lop['ten_khoa'] ? $lop['ten_khoa'] . ' - ' : '') . $lop['ten_lop']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label><?= $lang['users']['phone'] ?></label>
                    <input type="text" name="sdt">
                </div>
            </div>
            <div class="form-group">
                <label><?= $lang['users']['email'] ?></label>
                <input type="email" name="email">
            </div>
            <div class="form-group">
                <label><?= $lang['users']['status'] ?></label>
                <select name="trang_thai">
                    <option value="auto" selected><?= htmlspecialchars($lang['users']['status_auto']) ?></option>
                    <?php foreach ($statusOptions as $key => $label): ?>
                        <option value="<?= $key ?>"><?= htmlspecialchars($label) ?></option>
                    <?php endforeach; ?>
                </select>
                <small class="input-hint"><?= htmlspecialchars($lang['users']['status_note']) ?></small>
            </div>
            <div class="form-group">
                <label><?= $lang['users']['password'] ?></label>
                <input type="password" name="password" id="addUserPassword" autocomplete="new-password" required minlength="8" pattern=".*[!@#$%^&*()_+\-=\[\]{};':&quot;\\|,.<>\/?].*" title="Mật khẩu phải có ít nhất 8 ký tự và có ít nhất 1 ký tự đặc biệt">
                <small class="input-hint">Mật khẩu phải có ít nhất 8 ký tự và có ít nhất 1 ký tự đặc biệt (!@#$%^&*...)</small>
            </div>
            <div class="form-group">
                <label><?= $lang['users']['avatar'] ?></label>
                <input type="file" name="anh" accept="image/*">
                <small class="input-hint"><?= htmlspecialchars($lang['users']['avatar_note']) ?></small>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('addUserModal')"><?= $lang['users']['cancel'] ?></button>
                <button type="submit" name="add_user" class="btn btn-primary"><?= $lang['users']['submit'] ?></button>
            </div>
        </form>
    </div>
</div>

<div id="editUserModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3><?= $lang['users']['edit_title'] ?></h3>
            <button class="modal-close" onclick="closeModal('editUserModal')">&times;</button>
        </div>
        <form method="POST" class="modal-body" id="editUserForm" enctype="multipart/form-data">
            <input type="hidden" name="update_user" value="1">
            <input type="hidden" name="user_id" value="">
            <div class="form-row">
                <div class="form-group">
                    <label><?= $lang['users']['student_code'] ?></label>
                    <input type="text" name="ma_sinhvien" required>
                </div>
                <div class="form-group">
                    <label><?= $lang['users']['fullname'] ?></label>
                    <input type="text" name="hoten" required>
                </div>
            </div>
            <input type="hidden" name="username" value="">
            <div class="form-row">
                <div class="form-group">
                    <label><?= $lang['users']['birthday'] ?></label>
                    <input type="date" name="ngay_sinh" required>
                </div>
                <div class="form-group">
                    <label><?= $lang['users']['gender'] ?></label>
                    <select name="gioi_tinh" required>
                        <option value="Nam"><?= $lang['users']['gender_male'] ?></option>
                        <option value="Nữ"><?= $lang['users']['gender_female'] ?></option>
                    </select>
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label><?= $lang['users']['class'] ?></label>
                    <select name="id_lop" required>
                        <option value=""><?= $lang['users']['class_select'] ?></option>
                        <?php foreach ($lopList as $lop): ?>
                            <option value="<?= $lop['id'] ?>">
                                <?= htmlspecialchars(($lop['ten_khoa'] ? $lop['ten_khoa'] . ' - ' : '') . $lop['ten_lop']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label><?= $lang['users']['phone'] ?></label>
                    <input type="text" name="sdt">
                </div>
            </div>
            <div class="form-group">
                <label><?= $lang['users']['email'] ?></label>
                <input type="email" name="email">
            </div>
            <div class="form-group">
                <label class="checkbox-label">
                    <input type="checkbox" name="send_email" value="1">
                    <span><?= htmlspecialchars($lang['users']['add_send_email_label']) ?></span>
                </label>
                <small class="input-hint"><?= htmlspecialchars($lang['users']['add_send_email_hint']) ?></small>
            </div>
            <div class="form-group">
                <label><?= $lang['users']['status'] ?></label>
                <select name="trang_thai">
                    <option value="auto"><?= htmlspecialchars($lang['users']['status_auto']) ?></option>
                    <?php foreach ($statusOptions as $key => $label): ?>
                        <option value="<?= $key ?>"><?= htmlspecialchars($label) ?></option>
                    <?php endforeach; ?>
                </select>
                <small class="input-hint"><?= htmlspecialchars($lang['users']['status_note']) ?></small>
            </div>
            <div class="form-group">
                <label><?= $lang['users']['password'] ?></label>
                <input type="password" name="password" id="editUserPassword" autocomplete="new-password" placeholder="<?= htmlspecialchars($lang['users']['password_hint_update']) ?>" minlength="8" pattern=".*[!@#$%^&*()_+\-=\[\]{};':&quot;\\|,.<>\/?].*" title="Mật khẩu phải có ít nhất 8 ký tự và có ít nhất 1 ký tự đặc biệt">
                <small class="input-hint">Để trống nếu không muốn thay đổi. Nếu nhập, mật khẩu phải có ít nhất 8 ký tự và có ít nhất 1 ký tự đặc biệt (!@#$%^&*...)</small>
            </div>
            <div class="form-group">
                <label><?= $lang['users']['avatar'] ?></label>
                <div class="avatar-preview-wrapper">
                    <img id="editUserAvatarPreview" class="table-avatar hidden" alt="<?= $lang['users']['avatar_current'] ?>">
                    <div id="editUserAvatarFallback" class="table-avatar-placeholder hidden">?</div>
                </div>
                <input type="file" name="anh" accept="image/*">
                <small class="input-hint"><?= htmlspecialchars($lang['users']['avatar_note']) ?></small>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('editUserModal')"><?= $lang['users']['cancel'] ?></button>
                <button type="submit" class="btn btn-primary"><?= $lang['users']['update_submit'] ?></button>
            </div>
        </form>
    </div>
</div>

<div id="importModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3><?= $lang['users']['import_title'] ?></h3>
            <button class="modal-close" onclick="closeModal('importModal')">&times;</button>
        </div>
        <form method="POST" enctype="multipart/form-data" class="modal-body">
            <div class="alert alert-info">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <circle cx="12" cy="12" r="10"></circle>
                    <line x1="12" y1="16" x2="12" y2="12"></line>
                    <line x1="12" y1="8" x2="12.01" y2="8"></line>
                </svg>
                <div>
                    <strong><?= $lang['users']['import_guide_title'] ?></strong>
                    <p><?= $lang['users']['import_instruction'] ?></p>
                    <p><small><?= $lang['users']['import_note'] ?></small></p>
                    <a href="dashboard.php?p=<?= SecureAccess::encryptPage('users') ?>&download_template=1" class="download-link">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                            <polyline points="7 10 12 15 17 10"></polyline>
                            <line x1="12" y1="15" x2="12" y2="3"></line>
                        </svg>
                        <?= $lang['users']['download_template'] ?>
                    </a>
                </div>
            </div>
            <div class="form-group">
                <label><?= $lang['users']['import_file_label'] ?></label>
                <input type="file" name="excel_file" accept=".csv" required class="form-control">
                <small><?= $lang['users']['import_file_hint'] ?></small>
            </div>
            <div class="form-group">
                <label><?= $lang['users']['import_class_label'] ?></label>
                <select name="import_id_lop" required>
                    <option value=""><?= htmlspecialchars($lang['users']['class_select']) ?></option>
                    <?php foreach ($lopList as $lop): ?>
                        <?php
                            $optionValue = (int)$lop['id'];
                            $selected = isset($_POST['import_id_lop']) && (int)$_POST['import_id_lop'] === $optionValue ? 'selected' : '';
                        ?>
                        <option value="<?= $optionValue ?>" <?= $selected ?>>
                            <?= htmlspecialchars(($lop['ten_khoa'] ? $lop['ten_khoa'] . ' - ' : '') . $lop['ten_lop']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <small class="input-hint"><?= htmlspecialchars($lang['users']['import_class_hint']) ?></small>
            </div>
            <div class="form-group">
                <label><?= $lang['users']['import_password_label'] ?></label>
                <input type="text" name="import_password" id="importPasswordInput" value="<?= htmlspecialchars($_POST['import_password'] ?? '') ?>" placeholder="<?= htmlspecialchars($lang['users']['import_password_hint']) ?>" minlength="8" pattern=".*[!@#$%^&*()_+\-=\[\]{};':&quot;\\|,.<>\/?].*" title="Mật khẩu phải có ít nhất 8 ký tự và có ít nhất 1 ký tự đặc biệt">
                <small class="input-hint">Nếu để trống sẽ dùng mã sinh viên làm mật khẩu. Nếu nhập, mật khẩu phải có ít nhất 8 ký tự và có ít nhất 1 ký tự đặc biệt (!@#$%^&*...)</small>
            </div>
            <p class="input-hint"><?= htmlspecialchars($lang['users']['import_send_email_hint']) ?></p>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('importModal')"><?= $lang['users']['cancel'] ?></button>
                <button type="submit" name="import_excel" class="btn btn-primary"><?= $lang['users']['import_submit'] ?></button>
            </div>
        </form>
    </div>
</div>

<div id="sendPasswordModal" class="modal">
    <div class="modal-content modal-send-email">
        <div class="modal-header">
            <h3><?= $lang['users']['send_password_modal_title'] ?></h3>
            <button class="modal-close" onclick="closeModal('sendPasswordModal')">&times;</button>
        </div>
        <form method="POST" class="modal-body send-email-form" id="sendPasswordForm" data-mode="password"
            data-password-intro="<?= htmlspecialchars($lang['users']['send_password_intro']) ?>"
            data-notice-intro="<?= htmlspecialchars($lang['users']['send_notice_intro']) ?>">
            <input type="hidden" name="send_password_selected" value="1">
            <input type="hidden" name="send_selected_ids" id="sendSelectedIds">
            <div class="alert" id="sendPasswordStatus" style="display:none"></div>
            <div class="send-email-intro">
                <div class="send-email-icon">📩</div>
                <div>
                    <p class="intro-text"><?= htmlspecialchars($lang['users']['send_password_intro']) ?></p>
                </div>
            </div>
            <div class="modal-tabs" role="tablist">
                <button type="button" class="modal-tab active" data-target="password" aria-selected="true"><?= htmlspecialchars($lang['users']['send_tab_password']) ?></button>
                <button type="button" class="modal-tab" data-target="notice" aria-selected="false"><?= htmlspecialchars($lang['users']['send_tab_notice']) ?></button>
            </div>
            <div class="modal-tab-panels">
                <div class="modal-tab-panel active" data-panel="password">
                    <div class="form-group">
                        <label><?= $lang['users']['send_password_label'] ?></label>
                        <input type="text" name="password_default" id="sendPasswordInput" placeholder="<?= htmlspecialchars($lang['users']['send_password_placeholder']) ?>" required minlength="8" pattern=".*[!@#$%^&*()_+\-=\[\]{};':&quot;\\|,.<>\/?].*" title="Mật khẩu phải có ít nhất 8 ký tự và có ít nhất 1 ký tự đặc biệt">
                        <small class="input-hint">Mật khẩu phải có ít nhất 8 ký tự và có ít nhất 1 ký tự đặc biệt (!@#$%^&*...)</small>
                    </div>
                </div>
                <div class="modal-tab-panel" data-panel="notice" hidden>
                    <p class="input-hint notice-hint"><?= htmlspecialchars($lang['users']['send_notice_intro']) ?></p>
                    <div class="form-group">
                        <label><?= $lang['users']['send_notice_subject_label'] ?></label>
                        <input type="text" name="email_subject" id="sendEmailSubject" placeholder="<?= htmlspecialchars($lang['users']['send_notice_subject_placeholder']) ?>">
                    </div>
                    <div class="form-group">
                        <label><?= $lang['users']['send_notice_message_label'] ?></label>
                        <textarea name="email_message" id="sendEmailMessage" rows="6" placeholder="<?= htmlspecialchars($lang['users']['send_notice_message_placeholder']) ?>"></textarea>
                        <small class="input-hint"><?= htmlspecialchars($lang['users']['send_notice_hint']) ?></small>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('sendPasswordModal')"><?= $lang['users']['cancel'] ?></button>
                <button type="submit" class="btn btn-primary" id="sendEmailSubmit"
                    data-password-text="<?= htmlspecialchars($lang['users']['send_password_submit']) ?>"
                    data-notice-text="<?= htmlspecialchars($lang['users']['send_notice_submit']) ?>">
                    <?= $lang['users']['send_password_submit'] ?>
                </button>
            </div>
        </form>
    </div>
</div>

<div id="aiChatbotModal" class="modal">
    <div class="modal-content modal-chatbot">
        <div class="modal-header">
            <h3>AI Chatbot</h3>
            <button class="modal-close" onclick="closeStudentChatbot()">&times;</button>
        </div>
        <div class="modal-body chatbot-body">
            <div class="chatbot-surface">
                <div id="chatbotHistory" class="chatbot-history"></div>
                <div id="chatbotStatus" class="chatbot-status" style="display:none"></div>
            </div>
            <form id="chatbotForm" class="chatbot-form" enctype="multipart/form-data">
                <div id="chatbotAttachmentPreview" class="chatbot-attachment-preview"></div>
                <div class="chatbot-input-bar">
                    <div class="chatbot-input-chip" data-tooltip="Tải ảnh minh họa">
                        <input type="file" id="chatbotAttachment" name="chatbot_attachment[]" accept="image/*" multiple>
                        <span class="chip-icon">🖼️</span>
                        <span class="chip-label">Ảnh</span>
                    </div>
                    <div class="chatbot-textarea-wrapper">
                        <textarea id="chatbotInput" class="chatbot-textarea" rows="2" placeholder="Ví dụ: thêm sinh viên Hoàng mã SV123 lớp CNTT..."></textarea>
                        <button type="button" class="chatbot-paste-btn" title="Dán nội dung đã sao chép" onclick="pasteChatbotClipboard()">📋</button>
                    </div>
                    <button type="submit" class="chatbot-send-btn" title="Gửi yêu cầu">
                        <span class="send-icon">➤</span>
                    </button>
                </div>
                <div class="chatbot-actions">
                    <button type="button" class="chatbot-reset-btn" onclick="resetChatbotConversation()">Xóa hội thoại</button>
                </div>
            </form>
            <div id="chatbotError" class="chatbot-error" style="display:none"></div>
        </div>
    </div>
</div>

<script>
 function toggleSelectAllUsers(checkbox) {
    const rows = document.querySelectorAll('.user-checkbox');
    rows.forEach(cb => {
        cb.checked = checkbox.checked;
    });
    updateDeleteButtonUsers();
}

function updateDeleteButtonUsers() {
    const selected = document.querySelectorAll('.user-checkbox:checked');
    const button = document.getElementById('deleteSelectedUsers');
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

    const sendButton = document.getElementById('sendPasswordSelected');
    if (sendButton) {
        if (selected.length > 0) {
            sendButton.classList.remove('disabled');
            sendButton.disabled = false;
            sendButton.style.pointerEvents = 'auto';
        } else {
            sendButton.classList.add('disabled');
            sendButton.disabled = true;
            sendButton.style.pointerEvents = 'none';
        }
    }
    
    const exportBtn = document.getElementById('exportSelectedUsers');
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

function syncCheckboxesUsers(checkbox) {
    const userId = checkbox.dataset.userId;
    const exportForm = document.getElementById('exportForm');
    const deleteForm = document.getElementById('bulkUsersForm');
    
    let exportCheckbox = exportForm.querySelector(`input[value="${userId}"]`);
    let deleteCheckbox = deleteForm.querySelector(`input[value="${userId}"]`);
    
    if (!exportCheckbox) {
        exportCheckbox = document.createElement('input');
        exportCheckbox.type = 'checkbox';
        exportCheckbox.name = 'selected_ids[]';
        exportCheckbox.value = userId;
        exportCheckbox.checked = checkbox.checked;
        exportForm.appendChild(exportCheckbox);
    } else {
        exportCheckbox.checked = checkbox.checked;
    }
    
    if (deleteCheckbox) {
        deleteCheckbox.checked = checkbox.checked;
    }
}

function exportSelectedUsers() {
    const exportBtn = document.getElementById('exportSelectedUsers');
    if (!exportBtn || exportBtn.classList.contains('disabled')) {
        return;
    }
    const checkboxes = document.querySelectorAll('.user-checkbox:checked');
    if (checkboxes.length === 0) {
        alert('Vui lòng chọn ít nhất một sinh viên để xuất Excel');
        return;
    }
    document.getElementById('exportForm').submit();
}

document.addEventListener('DOMContentLoaded', function() {
    const checkboxes = document.querySelectorAll('.user-checkbox');
    checkboxes.forEach(cb => {
        syncCheckboxesUsers(cb);
    });
});

function deleteSelectedUsers() {
    const button = document.getElementById('deleteSelectedUsers');
    if (!button || button.classList.contains('disabled')) {
        return;
    }
    if (confirm('<?= $lang['users']['confirm_delete'] ?>')) {
        document.getElementById('bulkUsersForm').submit();
    }
}

function openEditUserModal(button) {
    if (!button) {
        return;
    }
    const modalId = 'editUserModal';
    const modal = document.getElementById(modalId);
    const form = document.getElementById('editUserForm');
    if (!modal || !form) {
        return;
    }

    form.reset();

    const setValue = (selector, value) => {
        const field = form.querySelector(selector);
        if (field) {
            field.value = value != null ? value : '';
        }
    };

    setValue('input[name="user_id"]', button.dataset.id || '');
    setValue('input[name="ma_sinhvien"]', button.dataset.code || '');
    setValue('input[name="hoten"]', button.dataset.name || '');
    setValue('input[name="ngay_sinh"]', button.dataset.birthday || '');
    setValue('input[name="email"]', button.dataset.email || '');
    setValue('input[name="sdt"]', button.dataset.phone || '');

    const genderSelect = form.querySelector('select[name="gioi_tinh"]');
    if (genderSelect) {
        const gender = (button.dataset.gender || 'Nam').trim();
        genderSelect.value = gender === 'Nữ' ? 'Nữ' : 'Nam';
    }

    const classSelect = form.querySelector('select[name="id_lop"]');
    if (classSelect) {
        // Lấy giá trị từ data-id-lop (với dấu gạch ngang, JavaScript sẽ convert thành idLop)
        const classValue = button.dataset.idLop || button.dataset.class || '';
        const hasOption = Array.from(classSelect.options).some(opt => opt.value === classValue);
        if (hasOption && classValue) {
            classSelect.value = classValue;
        } else {
            classSelect.value = '';
        }
    }

    const statusSelect = form.querySelector('select[name="trang_thai"]');
    if (statusSelect) {
        const statusValue = button.dataset.status || 'auto';
        const hasStatus = Array.from(statusSelect.options).some(opt => opt.value === statusValue);
        statusSelect.value = hasStatus ? statusValue : 'auto';
    }

    const avatar = (button.dataset.avatar || '').trim();
    const previewImg = form.querySelector('#editUserAvatarPreview');
    const fallback = form.querySelector('#editUserAvatarFallback');
    if (previewImg) {
        if (avatar !== '') {
            previewImg.src = avatar;
            previewImg.classList.remove('hidden');
        } else {
            previewImg.src = '';
            previewImg.classList.add('hidden');
        }
    }
    if (fallback) {
        if (avatar === '') {
            const name = (button.dataset.name || '').trim();
            const initial = name !== '' ? Array.from(name)[0].toUpperCase() : '?';
            fallback.textContent = initial;
            fallback.classList.remove('hidden');
        } else {
            fallback.classList.add('hidden');
        }
    }

    if (typeof showModal === 'function') {
        showModal(modalId);
    } else {
        modal.classList.add('active');
    }

    requestAnimationFrame(() => {
        const focusField = form.querySelector('input[name="hoten"]');
        if (focusField) {
            focusField.focus();
        }
    });

    const codeField = form.querySelector('input[name="ma_sinhvien"]');
    if (codeField) {
        codeField.dataset.originalCode = normalizeStudentCode(button.dataset.code || '');
        requestAnimationFrame(() => {
            codeField.dispatchEvent(new Event('input'));
        });
    }
}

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

window.toggleQuickActions = window.toggleQuickActions || toggleQuickActions;
window.toggleFilter = window.toggleFilter || toggleFilter;

document.addEventListener('click', function() {
    document.querySelectorAll('.quick-actions-menu').forEach(menu => menu.classList.remove('active'));
    document.querySelectorAll('.filter-panel').forEach(panel => panel.classList.remove('active'));
});

function collectSelectedUserIds() {
    return Array.from(document.querySelectorAll('.user-checkbox:checked')).map(cb => cb.value);
}

function openSendPasswordModal() {
    const ids = collectSelectedUserIds();
    if (!ids.length) {
        alert('<?= addslashes($lang['users']['error_send_email_selection'] ?? 'Vui lòng chọn sinh viên trước khi gửi email.') ?>');
        return;
    }
    const form = document.getElementById('sendPasswordForm');
    const hiddenField = document.getElementById('sendSelectedIds');
    if (!form || !hiddenField) {
        return;
    }

    form.reset();
    setSendEmailMode('password');
    hiddenField.value = ids.join(',');

    const statusBox = document.getElementById('sendPasswordStatus');
    if (statusBox) {
        statusBox.style.display = 'none';
        statusBox.className = 'alert';
        statusBox.textContent = '';
    }

    document.querySelectorAll('.quick-actions-menu').forEach(menu => menu.classList.remove('active'));
    showModal('sendPasswordModal');
}

function setSendEmailMode(mode) {
    const form = document.getElementById('sendPasswordForm');
    if (!form) {
        return;
    }
    const tabs = form.querySelectorAll('.modal-tab');
    const panels = form.querySelectorAll('.modal-tab-panel');
    const submitBtn = document.getElementById('sendEmailSubmit');
    const passwordInput = document.getElementById('sendPasswordInput');
    const subjectInput = document.getElementById('sendEmailSubject');
    const messageInput = document.getElementById('sendEmailMessage');
    const introText = form.querySelector('.send-email-intro .intro-text');
    const introIcon = form.querySelector('.send-email-icon');

    const normalizedMode = mode === 'notice' ? 'notice' : 'password';
    form.dataset.mode = normalizedMode;

    tabs.forEach(tab => {
        const target = tab.dataset.target || 'password';
        const isActive = target === normalizedMode;
        tab.classList.toggle('active', isActive);
        tab.setAttribute('aria-selected', isActive ? 'true' : 'false');
    });

    panels.forEach(panel => {
        const panelKey = panel.dataset.panel || 'password';
        const isActive = panelKey === normalizedMode;
        panel.classList.toggle('active', isActive);
        panel.toggleAttribute('hidden', !isActive);
    });

    if (introText) {
        if (normalizedMode === 'notice') {
            introText.textContent = form.dataset.noticeIntro || introText.textContent;
        } else {
            introText.textContent = form.dataset.passwordIntro || introText.textContent;
        }
    }
    if (introIcon) {
        introIcon.textContent = normalizedMode === 'notice' ? '📢' : '📩';
    }

    if (submitBtn) {
        const text = normalizedMode === 'notice'
            ? (submitBtn.dataset.noticeText || submitBtn.textContent)
            : (submitBtn.dataset.passwordText || submitBtn.textContent);
        submitBtn.textContent = text;
    }
    if (passwordInput) {
        const isPassword = normalizedMode === 'password';
        passwordInput.required = isPassword;
        passwordInput.toggleAttribute('disabled', !isPassword);
        if (isPassword) {
            requestAnimationFrame(() => passwordInput.focus());
        }
    }
    if (subjectInput) {
        const isNotice = normalizedMode === 'notice';
        subjectInput.required = isNotice;
        subjectInput.toggleAttribute('disabled', !isNotice);
        if (isNotice) {
            requestAnimationFrame(() => subjectInput.focus());
        }
    }
    if (messageInput) {
        const isNotice = normalizedMode === 'notice';
        messageInput.required = isNotice;
        messageInput.toggleAttribute('disabled', !isNotice);
    }
}

function initSendEmailModalTabs() {
    const form = document.getElementById('sendPasswordForm');
    if (!form) {
        return;
    }
    const tabs = form.querySelectorAll('.modal-tab');
    tabs.forEach(tab => {
        tab.addEventListener('click', function() {
            const target = this.dataset.target || 'password';
            setSendEmailMode(target);
        });
    });
    setSendEmailMode(form.dataset.mode || 'password');
}

const assistantApiUrl = "<?= SecureAccess::buildUrl('api/students_assistant.php') ?>";
const geminiAvailable = <?= $geminiEnabled ? 'true' : 'false' ?>;
const assistantConfig = {
    classes: <?= json_encode(array_map(function ($item) {
        return [
            'id' => $item['id'],
            'label' => trim(($item['ten_khoa'] ? $item['ten_khoa'] . ' - ' : '') . $item['ten_lop']),
            'name' => $item['ten_lop']
        ];
    }, $lopList), JSON_UNESCAPED_UNICODE) ?>,
    status: <?= json_encode($statusOptions, JSON_UNESCAPED_UNICODE) ?>,
    defaultClassId: <?= json_encode($assistantDefaultClassId) ?>,
    defaultClassLabel: <?= json_encode($assistantDefaultClassLabel, JSON_UNESCAPED_UNICODE) ?>
};

const usersData = <?= json_encode(array_map(function ($user) {
    return [
        'id' => $user['id'],
        'ma_sinhvien' => strtolower(preg_replace('/[^A-Za-z0-9]/', '', $user['ma_sinhvien'] ?? '')),
        'email' => $user['email'] ?? ''
    ];
}, $users ?? []), JSON_UNESCAPED_UNICODE) ?>;
window.usersData = usersData;

const geminiApiUrl = "<?= SecureAccess::buildUrl('api/gemini.php') ?>";
const geminiSystemPrompt = `
# Vai trò
Bạn là AI chuyên xử lý yêu cầu quản lý sinh viên. Bạn chỉ được trả về JSON hợp lệ, không trả lời bằng văn bản thuần.

## Danh sách hành động
- add_student
- update_student
- delete_student
- search_student
- filter_student
- ask_question
- ask_user
- unknown

## Định dạng JSON bắt buộc
Thêm sinh viên: { "action": "add_student", "data": { "name": "", "id": "", "major": "", "class": "", "birth": "", "phone": "", "email": "" } }
Sửa sinh viên: { "action": "update_student", "id": "", "data": { "name": "", "major": "", "class": "", "birth": "", "phone": "", "email": "" } }
Xoá sinh viên: { "action": "delete_student", "id": "" }
Tìm sinh viên: { "action": "search_student", "keyword": "" }
Lọc sinh viên: { "action": "filter_student", "filter": { "major": "", "class": "", "birth_year": "", "min_age": "", "max_age": "" } }
Trả lời câu hỏi: { "action": "ask_question", "question": "" }
Hỏi lại người dùng: { "action": "ask_user", "question": "" }
Không hiểu yêu cầu: { "action": "unknown" }

## Hiểu và sửa lỗi chính tả
- Tự động chuẩn hoá, sửa lỗi chính tả, viết tắt, câu lộn xộn.
- Ví dụ: "xoaa 55" → xoá sinh viên 55; "tm hung" → tìm sinh viên tên Hùng; "thên sv toan 77 cntt" → thêm sinh viên Toàn mã 77 lớp CNTT.
- Nhận diện từ khoá dù viết sai: thêm/them/add/tao moi/tm sv; xoa/xoaa/delete/del/remove; sua/update/upd/chinh; tim/tm/search/src/kiem; hỏi/bao nhiêu/lớp nào/ngành gì.
`;

const chatbotState = {
    history: [],
    loading: false,
    pendingEmail: null
};

function openStudentChatbot() {
    const modal = document.getElementById('aiChatbotModal');
    if (modal) {
        modal.classList.add('active');
        const input = document.getElementById('chatbotInput');
        if (input) {
            input.focus();
        }
    }
}

function closeStudentChatbot() {
    const modal = document.getElementById('aiChatbotModal');
    if (modal) {
        modal.classList.remove('active');
    }
    chatbotState.pendingEmail = null;
}

window.openStudentChatbot = window.openStudentChatbot || openStudentChatbot;
window.closeStudentChatbot = window.closeStudentChatbot || closeStudentChatbot;

function resetChatbotConversation() {
    chatbotState.history = [];
    chatbotState.pendingEmail = null;
    renderChatbotHistory();
    clearChatbotStatus();
    const input = document.getElementById('chatbotInput');
    if (input) {
        input.focus();
    }
    const attachment = document.getElementById('chatbotAttachment');
    if (attachment) {
        attachment.value = '';
        updateChatbotAttachmentPreview();
    }
}

function addChatbotEntry(role, text) {
    chatbotState.history.push({ role, text, time: new Date() });
    if (chatbotState.history.length > 60) {
        chatbotState.history.shift();
    }
    renderChatbotHistory();
}

function renderChatbotHistory() {
    const container = document.getElementById('chatbotHistory');
    if (!container) {
        return;
    }
    if (chatbotState.history.length === 0) {
        container.innerHTML = `
            <div class="chatbot-default-message">
                <div class="chatbot-default-avatar">AI</div>
                <div class="chatbot-default-bubble">
                    <span>Chào bạn, mình có thể hỗ trợ gì cho bạn hôm nay?</span>
                </div>
            </div>
        `;
        return;
    }
    container.innerHTML = chatbotState.history.map((entry, index) => {
        const roleClass = entry.role === 'assistant' ? 'assistant' : 'user';
        const title = entry.role === 'assistant' ? 'AI' : 'Bạn';
        const avatarLabel = entry.role === 'assistant' ? 'AI' : 'B';
        return `
            <div class="chatbot-message ${roleClass}" data-index="${index}">
                <div class="chatbot-message-avatar">${avatarLabel}</div>
                <div class="chatbot-message-content">
                    <div class="chatbot-message-header">
                        <div class="chatbot-message-title">${title}</div>
                        <button type="button" class="chatbot-insert-btn" data-index="${index}">Dán vào ô nhập</button>
                    </div>
                    <div class="chatbot-message-bubble">
                        <div class="chatbot-message-text">${escapeMultiline(entry.text)}</div>
                    </div>
                </div>
            </div>
        `;
    }).join('');
    container.scrollTop = container.scrollHeight;
    bindChatbotHistoryActions();
}

function setChatbotStatus(message, type = 'info') {
    const box = document.getElementById('chatbotStatus');
    if (!box) {
       return;
    }
    box.textContent = message;
    box.className = `chatbot-status ${type}`;
    box.style.display = 'block';
}

function clearChatbotStatus() {
    const box = document.getElementById('chatbotStatus');
    if (!box) {
        return;
    }
    box.textContent = '';
    box.className = 'chatbot-status';
    box.style.display = 'none';
}

function handleChatbotError(message) {
    setChatbotStatus(message, 'error');
}

function handleChatbotSuccess(message) {
    clearChatbotStatus();
}

function bindChatbotHistoryActions() {
    const buttons = document.querySelectorAll('.chatbot-insert-btn');
    if (!buttons.length) {
        return;
    }
    buttons.forEach(button => {
        button.addEventListener('click', function() {
            const index = parseInt(this.dataset.index, 10);
            if (Number.isNaN(index) || !chatbotState.history[index]) {
                return;
            }
            insertChatbotMessage(chatbotState.history[index].text);
        });
    });
}

function insertChatbotMessage(text) {
    insertIntoChatbotInput(text);
}

function insertIntoChatbotInput(text) {
    const input = document.getElementById('chatbotInput');
    if (!input) {
        return;
    }
    input.value = text || '';
    input.focus();
    input.setSelectionRange(input.value.length, input.value.length);
}

function pasteChatbotClipboard() {
    const input = document.getElementById('chatbotInput');
    if (!input || !navigator.clipboard) {
        return;
    }
    navigator.clipboard.readText()
        .then(content => insertIntoChatbotInput(content))
        .catch(() => handleChatbotError('Không thể đọc nội dung clipboard.'));
}

function handleChatbotPaste(event) {
    const attachment = document.getElementById('chatbotAttachment');
    if (!event.clipboardData || !attachment) {
        return;
    }
    const items = event.clipboardData.items || [];
    const images = Array.from(items)
        .filter(item => item.kind === 'file' && item.type.startsWith('image/'))
        .map(item => item.getAsFile())
        .filter(Boolean);
    if (!images.length) {
        return;
    }
    event.preventDefault();
    const transfer = new DataTransfer();
    Array.from(attachment.files || []).forEach(file => transfer.items.add(file));
    images.forEach(file => transfer.items.add(file));
    attachment.files = transfer.files;
    updateChatbotAttachmentPreview();
    setChatbotStatus(`Đã dán ${images.length} hình ảnh từ clipboard.`, 'info');
}

function updateChatbotAttachmentPreview() {
    const preview = document.getElementById('chatbotAttachmentPreview');
    const attachment = document.getElementById('chatbotAttachment');
    if (!preview || !attachment) {
        return;
    }
    const files = Array.from(attachment.files || []);
    preview.innerHTML = '';
    if (files.length === 0) {
        preview.style.display = 'none';
        return;
    }
    preview.style.display = 'flex';
    files.forEach((file, index) => {
        const item = document.createElement('div');
        item.className = 'chatbot-preview-item';
        item.dataset.index = index;

        const thumb = document.createElement('div');
        thumb.className = 'chatbot-preview-thumb';

        if (file.type && file.type.startsWith('image/')) {
            const img = document.createElement('img');
            img.alt = file.name;
            const reader = new FileReader();
            reader.onload = function(event) {
                img.src = event.target?.result || '';
            };
            reader.readAsDataURL(file);
            thumb.appendChild(img);
        } else {
            thumb.textContent = file.name;
        }

        const info = document.createElement('div');
        info.className = 'chatbot-preview-name';
        info.textContent = file.name;

        const removeBtn = document.createElement('button');
        removeBtn.type = 'button';
        removeBtn.className = 'chatbot-preview-remove';
        removeBtn.dataset.index = index;
        removeBtn.title = 'Xóa ảnh này';
        removeBtn.innerHTML = '&times;';
        removeBtn.addEventListener('click', function() {
            const idx = parseInt(this.dataset.index, 10);
            removeChatbotAttachment(idx);
        });

        item.appendChild(thumb);
        item.appendChild(info);
        item.appendChild(removeBtn);
        preview.appendChild(item);
    });
}

function removeChatbotAttachment(index) {
    const attachment = document.getElementById('chatbotAttachment');
    if (!attachment) {
        return;
    }
    const files = Array.from(attachment.files || []);
    if (index < 0 || index >= files.length) {
        return;
    }
    const transfer = new DataTransfer();
    files.forEach((file, idx) => {
        if (idx !== index) {
            transfer.items.add(file);
        }
    });
    attachment.files = transfer.files;
    updateChatbotAttachmentPreview();
    setChatbotStatus('Đã xóa ảnh đính kèm.', 'info');
}

function buildChatbotPrompt(userText) {
    const recent = chatbotState.history.slice(-8).map(entry => {
        const label = entry.role === 'assistant' ? 'AI' : 'Người dùng';
        return `${label}: ${entry.text}`;
    }).join('\n');
    const historyText = recent || 'Không có lịch sử hội thoại.';
    return `${geminiSystemPrompt}\n\n## Lịch sử hội thoại gần nhất\n${historyText}\n\n## Yêu cầu mới\n${userText.trim()}`;
}

function submitChatbotRequest(userText) {
    clearChatbotStatus();
    chatbotState.loading = true;
    setChatbotStatus('Đang gửi yêu cầu tới AI...', 'info');
    const formData = new FormData();
    formData.append('prompt', buildChatbotPrompt(userText));
    fetch(geminiApiUrl, { method: 'POST', body: formData })
        .then(response => response.json())
        .then(res => {
            chatbotState.loading = false;
            if (!res || !res.success || !res.text) {
                throw new Error(res && res.error ? res.error : 'AI không phản hồi.');
            }
            handleChatbotResponse(res.text);
        })
        .catch(error => {
            chatbotState.loading = false;
            handleChatbotError(error.message || 'Không thể kết nối tới AI.');
        });
}

function handleChatbotResponse(responseText) {
    clearChatbotStatus();
    const sanitized = sanitizeChatbotResponse(responseText);
    const candidate = (sanitized && sanitized.trim().startsWith('{'))
        ? sanitized
        : responseText.trim();
    let formatted = candidate;
    let parsed = null;
    try {
        if (!candidate.startsWith('{')) {
            throw new Error('Invalid JSON payload');
        }
        parsed = JSON.parse(candidate);
        handleChatbotSuccess('Nhận phản hồi thành công.');
        formatted = formatChatbotJson(parsed);
    } catch (error) {
        handleChatbotError('AI trả về dữ liệu không đúng JSON.');
        formatted = formatChatbotRaw(candidate || responseText);
    }
    if (parsed && (parsed.action || '').toLowerCase() === 'unknown') {
        processChatbotAction(parsed);
        return;
    }
    addChatbotEntry('assistant', formatted);
    if (parsed) {
        processChatbotAction(parsed);
    }
}

function sanitizeChatbotResponse(raw) {
    if (!raw) {
        return '';
    }
    let text = raw.trim();
    const codeFence = text.match(/```(?:json)?\s*([\s\S]*?)```/i);
    if (codeFence && codeFence[1]) {
        text = codeFence[1].trim();
    } else {
        const firstBrace = text.indexOf('{');
        const lastBrace = text.lastIndexOf('}');
        if (firstBrace !== -1 && lastBrace !== -1 && lastBrace > firstBrace) {
            text = text.slice(firstBrace, lastBrace + 1);
        }
    }
    return text;
}

function formatChatbotJson(parsed) {
    if (!parsed || typeof parsed !== 'object') {
        return formatChatbotRaw(parsed);
    }
    const lines = [];
    const action = (parsed.action || '').toLowerCase();
    const promptOnlyActions = ['ask_question', 'ask_user'];
    if (promptOnlyActions.includes(action)) {
        return parsed.question || parsed.message || formatChatbotRaw(parsed);
    }
    const ignoreActionDisplay = ['ask_question', 'ask_user'];
    if (action && !ignoreActionDisplay.includes(action)) {
        const actionLabel = translateChatbotAction(action);
        if (actionLabel) {
            lines.push(`Hành động: ${actionLabel}`);
        }
    }
    if (parsed.question) {
        lines.push(`Yêu cầu bổ sung: ${parsed.question}`);
    }
    if (parsed.keyword) {
        lines.push(`Từ khóa: ${parsed.keyword}`);
    }
    if (parsed.id && action !== 'delete_student') {
        lines.push(`Mã sinh viên: ${parsed.id}`);
    }
    if (parsed.name) {
        lines.push(`Họ tên: ${parsed.name}`);
    }
    if (parsed.data && typeof parsed.data === 'object') {
        lines.push('Chi tiết:');
        lines.push(...formatChatbotObject(parsed.data, '  '));
    }
    if (parsed.filter && typeof parsed.filter === 'object') {
        lines.push('Bộ lọc:');
        lines.push(...formatChatbotObject(parsed.filter, '  '));
    }
    if (parsed.codes && Array.isArray(parsed.codes)) {
        lines.push(`Danh sách mã: ${parsed.codes.join(', ')}`);
    }
    if (parsed.ids && Array.isArray(parsed.ids)) {
        lines.push(`Danh sách ID: ${parsed.ids.join(', ')}`);
    }
    if (parsed.message && !action) {
        lines.push(parsed.message);
    }
    if (lines.length === 0) {
        return formatChatbotRaw(parsed);
    }
    return lines.join('\n');
}

function escapeMultiline(value) {
    const html = escapeHtml(value);
    return html.replace(/\r?\n/g, '<br>');
}

function formatChatbotRaw(value) {
    if (value == null) {
        return '';
    }
    if (typeof value === 'string') {
        const trimmed = value.trim();
        return trimmed;
    }
    try {
        return JSON.stringify(value, null, 2);
    } catch (error) {
        return String(value);
    }
}

function translateChatbotAction(action) {
    switch (action) {
        case 'add_student':
            return 'Thêm sinh viên';
        case 'update_student':
            return 'Cập nhật sinh viên';
        case 'delete_student':
            return 'Xóa sinh viên';
        case 'search_student':
            return 'Tìm kiếm sinh viên';
        case 'filter_student':
            return 'Lọc danh sách sinh viên';
        case 'ask_question':
            return 'Hỏi lại người dùng';
        case 'ask_user':
            return 'Yêu cầu người dùng bổ sung thông tin';
        case 'unknown':
            return '';
        default:
            return action;
    }
}

function formatChatbotObject(value, indent = '') {
    const lines = [];
    if (!value || typeof value !== 'object') {
        return lines;
    }
    Object.entries(value).forEach(([key, child]) => {
        const label = translateChatbotKey(key);
        if (child == null || child === '') {
            return;
        }
        if (Array.isArray(child)) {
            if (child.length === 0) {
                return;
            }
            lines.push(`${indent}${label}:`);
            child.forEach((item, index) => {
                if (typeof item === 'object') {
                    lines.push(`${indent}  - Mục ${index + 1}:`);
                    lines.push(...formatChatbotObject(item, `${indent}    `));
                } else {
                    lines.push(`${indent}  - ${item}`);
                }
            });
            return;
        }
        if (typeof child === 'object') {
            lines.push(`${indent}${label}:`);
            lines.push(...formatChatbotObject(child, `${indent}  `));
            return;
        }
        lines.push(`${indent}${label}: ${child}`);
    });
    return lines;
}

function translateChatbotKey(key) {
    const map = {
        id: 'Mã sinh viên',
        code: 'Mã sinh viên',
        name: 'Họ tên',
        full_name: 'Họ tên',
        class: 'Lớp',
        class_name: 'Lớp',
        class_id: 'Mã lớp',
        major: 'Ngành/Khoa',
        faculty: 'Khoa',
        birth: 'Ngày sinh',
        phone: 'Số điện thoại',
        email: 'Email',
        status: 'Trạng thái',
        gender: 'Giới tính',
        question: 'Câu hỏi',
        keyword: 'Từ khóa',
        filter: 'Bộ lọc',
        min_age: 'Tuổi tối thiểu',
        max_age: 'Tuổi tối đa',
        birth_year: 'Năm sinh',
        message: 'Ghi chú'
    };
    return map[key] || key;
}

function processChatbotAction(payload) {
    if (!payload || typeof payload !== 'object') {
        attemptFallbackFromUserInput();
        return;
    }
    const action = (payload.action || '').toLowerCase();
    switch (action) {
        case 'add_student':
            handleChatbotAddStudent(payload.data || {});
            break;
        case 'update_student':
            handleChatbotUpdateStudent(payload.id || payload.code || payload.data?.id || '', payload.data || {});
            break;
        case 'delete_student':
            handleChatbotDeleteStudent(payload.id || payload.code || payload.ids || payload.codes || []);
            break;
        case 'search_student':
            handleChatbotSearchStudent(payload.keyword || payload.data || payload.filter || payload);
            break;
        case 'filter_student':
            handleChatbotSearchStudent(payload.filter || payload);
            break;
        case 'ask_question':
        case 'ask_user':
            // Nội dung đã được hiển thị trong bong bóng chính, không cần thêm tin nhắn phụ
            break;
        default:
            if (attemptFallbackFromUserInput()) {
                break;
            }
            if (action) {
                addChatbotEntry('assistant', `Hành động ${action} chưa được hỗ trợ trong chatbot.`);
            } else {
                addChatbotEntry('assistant', 'Mình chưa chắc yêu cầu này. Bạn có thể mô tả rõ hơn nhé.');
            }
            break;
    }
}

function handleChatbotAddStudent(data) {
    const code = (data.id || data.code || data.student_id || '').trim();
    const name = (data.name || data.full_name || '').trim();
    if (!code || !name) {
        addChatbotEntry('assistant', 'Cần mã sinh viên và họ tên để thêm mới.');
        return;
    }
    let classId = '';
    if (data.class_id) {
        classId = String(data.class_id);
    }
    if (!classId && (data.class || data.class_name)) {
        classId = safeResolveClassId(data.class || data.class_name, data.major || data.faculty || '');
    }
    if (!classId && assistantConfig.defaultClassId) {
        classId = assistantConfig.defaultClassId;
    }
    if (!classId && Array.isArray(assistantConfig.classes) && assistantConfig.classes.length > 0) {
        classId = assistantConfig.classes[0].id;
    }
    if (!classId) {
        addChatbotEntry('assistant', 'Bạn hãy cho mình biết lớp của sinh viên để mình thêm vào nhé.');
        return;
    }
    const formData = new FormData();
    formData.append('action', 'add');
    formData.append('ma_sinhvien', code);
    formData.append('hoten', name);
    formData.append('id_lop', classId);
    if (data.birth) {
        formData.append('ngay_sinh', data.birth);
    }
    const gender = (typeof mapGenderValue === 'function') ? mapGenderValue(data.gender) : '';
    if (gender) {
        formData.append('gioi_tinh', gender);
    }
    if (data.email) {
        formData.append('email', data.email);
    }
    if (data.phone) {
        formData.append('sdt', data.phone);
    }
    if (data.password) {
        formData.append('password', data.password);
    }
    const status = typeof resolveStatusKey === 'function' ? resolveStatusKey(data.status) : '';
    if (status) {
        formData.append('trang_thai', status);
    }
    sendChatbotApi(formData, {
        pending: `Đang thêm sinh viên ${code}...`,
        onSuccess: (res) => {
            const className = getClassLabelById(classId);
            const details = [
                res.message || 'Đã thêm sinh viên thành công.',
                className ? `Lớp: ${className}` : ''
            ].filter(Boolean).join('\n');
            addChatbotEntry('assistant', details);
            refreshUsersPage();
        }
    });
}

function handleChatbotUpdateStudent(code, data) {
    const studentCode = (code || '').trim();
    if (!studentCode) {
        addChatbotEntry('assistant', 'Cần mã sinh viên để cập nhật dữ liệu.');
        return;
    }
    const formData = new FormData();
    formData.append('action', 'update_by_code');
    formData.append('ma_sinhvien', studentCode);
    let hasUpdate = false;
    if (data.name) {
        formData.append('hoten', data.name);
        hasUpdate = true;
    }
    if (data.birth) {
        formData.append('ngay_sinh', data.birth);
        hasUpdate = true;
    }
    const gender = (typeof mapGenderValue === 'function') ? mapGenderValue(data.gender) : '';
    if (gender) {
        formData.append('gioi_tinh', gender);
        hasUpdate = true;
    }
    if (data.class || data.class_name || data.class_id || data.major || data.faculty) {
        const classId = data.class_id
            ? String(data.class_id)
            : safeResolveClassId(data.class || data.class_name || '', data.major || data.faculty || '');
        if (classId) {
            formData.append('id_lop', classId);
            hasUpdate = true;
        }
    }
    if (data.email) {
        formData.append('email', data.email);
        hasUpdate = true;
    }
    if (data.phone) {
        formData.append('sdt', data.phone);
        hasUpdate = true;
    }
    const status = typeof resolveStatusKey === 'function' ? resolveStatusKey(data.status) : '';
    if (status) {
        formData.append('trang_thai', status);
        hasUpdate = true;
    }
    if (data.password) {
        formData.append('password', data.password);
        hasUpdate = true;
    }
    if (!hasUpdate) {
        addChatbotEntry('assistant', 'Bạn hãy cho mình biết thông tin cần cập nhật (email, số điện thoại, lớp...).');
        return;
    }
    sendChatbotApi(formData, {
        pending: `Đang cập nhật sinh viên ${studentCode}...`,
        onSuccess: (res) => {
            addChatbotEntry('assistant', res.message || 'Đã cập nhật sinh viên.');
            refreshUsersPage();
        }
    });
}

function handleChatbotDeleteStudent(data) {
    let codes = [];
    if (Array.isArray(data)) {
        codes = data;
    } else if (typeof data === 'string') {
        codes = data.split(/[\s,;]+/);
    } else if (typeof data === 'object' && data.id) {
        codes = [data.id];
    }
    codes = codes.map(code => code && code.toString().trim()).filter(Boolean);
    if (codes.length === 0) {
        addChatbotEntry('assistant', 'Bạn hãy cho mình biết mã sinh viên cần xóa.');
        return;
    }
    const formData = new FormData();
    formData.append('action', 'delete_by_code');
    codes.forEach(code => formData.append('codes[]', code));
    formData.append('confirm', '1');
    sendChatbotApi(formData, {
        pending: `Đang xóa ${codes.length} sinh viên...`,
        onSuccess: (res) => {
            addChatbotEntry('assistant', res.message || 'Đã xóa sinh viên.');
            refreshUsersPage();
        }
    });
}

function handleChatbotSearchStudent(payload) {
    const formData = new FormData();
    formData.append('action', 'search');
    if (typeof payload === 'string') {
        const value = payload.trim();
        if (isPossibleStudentCode(value)) {
            formData.append('ma_sinhvien', value.replace(/\s+/g, ''));
        } else {
            formData.append('hoten', value);
        }
    } else if (payload && typeof payload === 'object') {
        if (payload.keyword) {
            const keyword = payload.keyword.trim();
            if (isPossibleStudentCode(keyword)) {
                formData.append('ma_sinhvien', keyword.replace(/\s+/g, ''));
            } else {
                formData.append('hoten', keyword);
            }
        }
        if (payload.id || payload.code) {
            formData.append('ma_sinhvien', (payload.id || payload.code).toString().trim());
        }
        const filter = payload.filter || payload;
        if (filter.name) formData.append('hoten', filter.name);
        if (filter.email) formData.append('email', filter.email);
        if (filter.phone) formData.append('sdt', filter.phone);
        if (filter.status) {
            const status = typeof resolveStatusKey === 'function' ? resolveStatusKey(filter.status) : '';
            if (status) {
                formData.append('trang_thai', status);
            }
        }
        if (filter.class || filter.class_name || filter.class_id || filter.faculty) {
            const classId = filter.class_id
                ? String(filter.class_id)
                : safeResolveClassId(filter.class || filter.class_name || '', filter.faculty || filter.major || '');
            if (classId) {
                formData.append('id_lop', classId);
            }
        }
    }
    sendChatbotApi(formData, {
        pending: 'Đang tìm kiếm trong cơ sở dữ liệu...',
        onSuccess: (res) => {
            const list = Array.isArray(res.data) ? res.data : [];
            if (list.length === 0) {
                addChatbotEntry('assistant', 'Không tìm thấy sinh viên nào phù hợp với yêu cầu.');
                return;
            }
            const lines = list.slice(0, 5).map(item => {
                const parts = [
                    `${item.ma_sinhvien || '---'} - ${item.hoten || 'Không rõ'}`,
                    item.ten_lop ? `Lớp: ${item.ten_lop}` : '',
                    item.ten_khoa ? `Khoa: ${item.ten_khoa}` : '',
                    item.email ? `Email: ${item.email}` : '',
                    item.sdt ? `SĐT: ${item.sdt}` : ''
                ].filter(Boolean);
                return parts.join('\n');
            });
            let response = `Tìm thấy ${list.length} sinh viên.\n${lines.join('\n\n')}`;
            if (list.length > 5) {
                response += `\n... (đang hiển thị 5 kết quả đầu tiên)`;
            }
            addChatbotEntry('assistant', response);
        }
    });
}

function sendChatbotApi(formData, options = {}) {
    const { pending, onSuccess, onError } = options;
    if (pending) {
        setChatbotStatus(pending, 'info');
    }
    fetch(assistantApiUrl, { method: 'POST', body: formData })
        .then(response => response.json())
        .then(res => {
            clearChatbotStatus();
            if (res && res.success) {
                if (typeof onSuccess === 'function') {
                    onSuccess(res);
                }
            } else {
                const message = res && res.message ? res.message : 'Không thể thực hiện yêu cầu.';
                if (typeof onError === 'function') {
                    onError(res);
                } else {
                    addChatbotEntry('assistant', message);
                }
            }
        })
        .catch(() => {
            setChatbotStatus('Không thể kết nối tới máy chủ.', 'error');
        });
}

function isPossibleStudentCode(value) {
    if (!value) {
        return false;
    }
    const cleaned = value.toString().trim();
    if (cleaned === '') {
        return false;
    }
    const withoutSpaces = cleaned.replace(/\s+/g, '');
    if (withoutSpaces.length < 4) {
        return false;
    }
    return /^[a-z0-9]+$/i.test(withoutSpaces);
}

function handleChatbotSendPassword(codes, password) {
    const formData = new FormData();
    formData.append('action', 'send_password');
    formData.append('password', password || '');
    const resolved = resolveStudentIdsFromCodes(codes);
    if (resolved.length === 0) {
        addChatbotEntry('assistant', 'Không tìm thấy sinh viên nào khớp với mã đã cung cấp.');
        return;
    }
    resolved.forEach(id => formData.append('ids[]', id));
    const codesDisplay = codes.join(', ');
    sendChatbotApi(formData, {
        pending: `Đang cập nhật mật khẩu và gửi email cho: ${codesDisplay}...`,
        onSuccess: (res) => {
            const message = res.message || `Đã gửi mật khẩu mới tới sinh viên: ${codesDisplay}.`;
            addChatbotEntry('assistant', message);
        },
        onError: (res) => {
            addChatbotEntry('assistant', res && res.message ? res.message : 'Không thể gửi mật khẩu cho sinh viên.');
        }
    });
}

function handleChatbotSendEmail(userText, override = null) {
    const hasOverride = override && typeof override === 'object';
    const description = hasOverride
        ? { keywordIndex: 0, afterKeyword: override.rawText ?? override.description ?? '' }
        : extractEmailDescription(userText);

    if (!description || (!hasOverride && description.keywordIndex === -1)) {
        chatbotState.pendingEmail = null;
        addChatbotEntry('assistant', '📧 Bạn hãy cho mình biết nội dung thông báo muốn gửi.');
        return;
    }

    const rawText = hasOverride && typeof override.rawText === 'string'
        ? override.rawText
        : (description.afterKeyword || '');

    const audienceInfo = hasOverride && typeof override.sendToAll === 'boolean'
        ? { sendToAll: override.sendToAll, subject: override.subject || '' }
        : parseEmailAudience(rawText);

    let subject = hasOverride && override.subject ? override.subject : (audienceInfo.subject || buildEmailSubject(rawText));
    let body = hasOverride && override.body ? override.body : buildEmailBody(rawText);
    const sendToAll = hasOverride && typeof override.sendToAll === 'boolean' ? override.sendToAll : audienceInfo.sendToAll;

    let codes = hasOverride && Array.isArray(override.codes) ? override.codes : extractAllStudentCodes(userText);
    codes = Array.from(new Set((codes || []).map(code => code && code.toString().trim()).filter(Boolean)));

    if (!sendToAll && codes.length === 0) {
        chatbotState.pendingEmail = {
            rawText,
            subject,
            sendToAll: false
        };
        addChatbotEntry('assistant', formatEmailMissingTargetsMessage(false));
        return;
    }

    const ids = sendToAll ? [] : resolveStudentIdsFromCodes(codes);
    if (!sendToAll && codes.length > 0 && ids.length === 0) {
        chatbotState.pendingEmail = {
            rawText,
            subject,
            sendToAll: false
        };
        addChatbotEntry('assistant', '📧 Không tìm thấy sinh viên nào khớp với mã đã cung cấp để gửi thông báo. Bạn có thể kiểm tra lại mã hoặc nhập "gửi cho tất cả".');
        return;
    }

    const formData = new FormData();
    formData.append('action', 'email');
    formData.append('subject', subject);
    formData.append('message', body);

    if (sendToAll) {
        formData.append('all', '1');
    } else {
        ids.forEach(id => formData.append('ids[]', id));
    }

    chatbotState.pendingEmail = null;

    const displayTarget = sendToAll ? 'tất cả sinh viên' : codes.join(', ');
    sendChatbotApi(formData, {
        pending: sendToAll
            ? 'Đang gửi thông báo tới tất cả sinh viên...'
            : `Đang gửi thông báo tới sinh viên: ${displayTarget}...`,
        onSuccess: (res) => {
            addChatbotEntry('assistant', formatEmailSuccessMessage(res, displayTarget, subject));
        },
        onError: (res) => {
            chatbotState.pendingEmail = {
                rawText,
                subject,
                sendToAll
            };
            const detail = res && res.message ? res.message : '';
            addChatbotEntry('assistant', formatEmailErrorMessage(detail, displayTarget));
        }
    });
}

function attemptFallbackFromUserInput() {
    const latest = getLastUserMessage();
    if (!latest) {
        return false;
    }
    const normalized = normalizeKeywordJs(latest);
    const emailKeywordDetected =
        normalized.includes('gui thong bao') ||
        normalized.includes('gui email') ||
        normalized.includes('gui mail') ||
        normalized.includes('gui message') ||
        normalized.startsWith('thong bao') ||
        normalized.includes('thong bao ') ||
        normalized.startsWith('email') ||
        normalized.startsWith('mail') ||
        normalized.startsWith('message');

    if (chatbotState.pendingEmail && !emailKeywordDetected) {
        const pending = chatbotState.pendingEmail;
        const codes = extractAllStudentCodes(latest);
        const wantsAll = normalized.includes('tat ca') || normalized.includes('toan bo') || normalized.includes('all');
        if (codes.length > 0 || wantsAll) {
            handleChatbotSendEmail(latest, {
                rawText: pending.rawText || '',
                subject: pending.subject || '',
                sendToAll: wantsAll ? true : !!pending.sendToAll,
                codes
            });
            return true;
        }
    }

    // Add student fallback
    if (/(them|thêm)\b/.test(normalized) && /(sinhvien|sinh vien|sv)\b/.test(normalized)) {
        const codes = extractAllStudentCodes(latest);
        if (codes.length > 0) {
            const className = extractClassFromText(latest);
            const name = extractStudentNameFromText(latest, codes[0], className);
            if (name) {
                handleChatbotAddStudent({
                    id: codes[0],
                    name,
                    class: className
                });
                return true;
            }
        }
    }

    if (emailKeywordDetected) {
        handleChatbotSendEmail(latest);
        return true;
    }

    if (/gui|gửi/.test(normalized)) {
        if (/(mk|mat khau|mật khẩu|password)/.test(normalized)) {
            const codes = extractAllStudentCodes(latest);
            if (codes.length === 0) {
                addChatbotEntry('assistant', 'Bạn hãy cho mình biết mã sinh viên cần gửi mật khẩu.');
                return true;
            }
            const password = extractPasswordFromText(latest) || codes[0];
            handleChatbotSendPassword(codes, password);
            return true;
        }
    }

    if (normalized.includes('gioi tinh')) {
        const code = extractStudentCode(latest);
        const gender = extractGenderFromText(latest);
        if (!code) {
            addChatbotEntry('assistant', 'Bạn hãy cho mình biết mã sinh viên cần đổi giới tính.');
            return true;
        }
        if (!gender) {
            addChatbotEntry('assistant', 'Bạn hãy cho mình biết giới tính muốn cập nhật (nam hoặc nữ).');
            return true;
        }
        handleChatbotUpdateStudent(code, { gender });
        return true;
    }

    // Search student fallback
    if (/(tim|tìm|search|xem|kiem|kiếm)\b/.test(normalized)) {
        const code = extractStudentCode(latest);
        if (code) {
            handleChatbotSearchStudent(code);
            return true;
        }
        const nameMatch = latest.replace(/^(tìm|tim|search|xem|kiếm|kiem)\s+/i, '').trim();
        if (nameMatch) {
            handleChatbotSearchStudent(nameMatch);
            return true;
        }
    }

    // Update status fallback
    if (/(sua|sửa|cap nhat|cập nhật|doi|đổi|chinh|chỉnh)/.test(normalized) && /(trang thai|trạng thái|status)/.test(normalized)) {
        const code = extractStudentCode(latest);
        const status = extractStatusFromText(latest);
        if (code && status) {
            handleChatbotUpdateStudent(code, { status });
            return true;
        }
    }

    return false;
}

function extractStudentCode(text) {
    if (!text) {
        return '';
    }
    const match = text.match(/([A-Za-z]{2,}\s*\d{4,}[A-Za-z0-9]*)/);
    if (match && match[1]) {
        return match[1].replace(/\s+/g, '');
    }
    return '';
}

function resolveStudentIdsFromCodes(codes) {
    const ids = [];
    const normalizedCodes = codes.map(code => normalizeStudentCodeJs(code));
    (window.usersData || []).forEach(user => {
        if (!user) return;
        const code = normalizeStudentCodeJs(user.ma_sinhvien || '');
        if (code && normalizedCodes.includes(code)) {
            ids.push(parseInt(user.id, 10));
        }
    });
    return Array.from(new Set(ids));
}

function extractClassFromText(text) {
    if (!text) {
        return '';
    }
    const match = text.match(/lớp\s+([A-Za-z0-9\-\s]+)/i);
    if (match && match[1]) {
        return match[1].trim();
    }
    const matchAlt = text.match(/class\s+([A-Za-z0-9\-\s]+)/i);
    if (matchAlt && matchAlt[1]) {
        return matchAlt[1].trim();
    }
    return '';
}

function extractStudentNameFromText(text, code, className) {
    if (!text) {
        return '';
    }
    let name = text;
    name = name.replace(/th(ê|e)m\s+(sinh viên|sinhvien|sv)/i, '');
    if (code) {
        const codePattern = new RegExp(code.replace(/[-\/\\^$*+?.()|[\]{}]/g, '\\$&'), 'i');
        name = name.replace(codePattern, '');
    }
    if (className) {
        const classPattern = new RegExp('lớp\\s+' + className.replace(/[-\/\\^$*+?.()|[\]{}]/g, '\\$&'), 'i');
        name = name.replace(classPattern, '');
    }
    name = name.replace(/[,\.]/g, ' ');
    name = name.replace(/\s+/g, ' ').trim();
    return name;
}

function extractAllStudentCodes(text) {
    if (!text) {
        return [];
    }
    const codes = [];
    const regex = /([A-Za-z]{2,}\s*\d{4,}[A-Za-z0-9]*)/g;
    let match;
    while ((match = regex.exec(text)) !== null) {
        codes.push(match[1].replace(/\s+/g, ''));
    }
    return Array.from(new Set(codes));
}

function extractPasswordFromText(text) {
    if (!text) {
        return '';
    }
    const match = text.match(/(?:mk|mat khau|mật khẩu|password)\s*[:\-]?\s*(?:moi|mới)?\s*([A-Za-z0-9@#$%_\-\.]{4,})/i);
    if (match && match[1]) {
        return match[1].trim();
    }
    return '';
}

function extractEmailDescription(text) {
    if (!text) {
        return null;
    }
    const patterns = [
        /(gửi|gui)\s+(?:email|mail|thông báo|thong bao|message)/i,
        /(?:email|mail|message)\s+(?:cho|toi|tới|den|đến)/i,
        /thông báo/i,
        /thong bao/i
    ];
    let match = null;
    for (const pattern of patterns) {
        match = text.match(pattern);
        if (match) {
            break;
        }
    }
    if (!match) {
        return { keywordIndex: -1, afterKeyword: '' };
    }
    const start = (match.index || 0) + match[0].length;
    return {
        keywordIndex: match.index || 0,
        afterKeyword: text.slice(start).trim()
    };
}

function parseEmailAudience(text) {
    const normalized = normalizeKeywordJs(text || '');
    const audience = {
        sendToAll: false,
        subject: ''
    };
    if (normalized.includes('tat ca') || normalized.includes('toan bo') || normalized.includes('all')) {
        audience.sendToAll = true;
    }
    const subjectMatch = text.match(/(chủ đề|subject)\s*[:\-]?\s*(.+)$/i);
    if (subjectMatch && subjectMatch[2]) {
        audience.subject = subjectMatch[2].trim();
    }
    return audience;
}

function buildEmailSubject(raw) {
    if (!raw || raw.trim() === '') {
        return 'Thông báo từ hệ thống';
    }
    const firstSentence = raw.split(/[.!?\n]/)[0] || raw;
    return firstSentence.trim().slice(0, 120);
}

function buildEmailBody(raw) {
    if (!raw || raw.trim() === '') {
        return 'Xin chào,<br><br>Đây là thông báo từ hệ thống quản lý sinh viên.<br><br>Trân trọng.';
    }
    return raw
        .split('\n')
        .map(line => line.trim())
        .filter(line => line !== '')
        .map(line => escapeHtml(line))
        .join('<br>');
}

function formatEmailSuccessMessage(result, targetLabel, subject) {
    const lines = ['📬 Đã gửi thông báo thành công.'];
    if (subject) {
        lines.push(`• Chủ đề: ${subject}`);
    }
    if (targetLabel) {
        lines.push(`• Người nhận: ${targetLabel}`);
    }
    const items = Array.isArray(result?.results) ? result.results : [];
    if (items.length > 0) {
        const successCount = items.filter(item => item && item.status).length;
        const failedItems = items.filter(item => item && !item.status && item.email);
        lines.push(`• Kết quả: ${successCount}/${items.length} email gửi thành công.`);
        if (failedItems.length > 0) {
            const failedList = failedItems.map(item => item.email).join(', ');
            lines.push(`• Chưa gửi được: ${failedList}`);
        }
    } else if (result?.message) {
        lines.push(`• Ghi chú: ${result.message}`);
    }
    return lines.join('\n');
}

function formatEmailMissingTargetsMessage(pendingAll = false) {
    return pendingAll
        ? '📧 Bạn muốn gửi cho tất cả sinh viên hay chỉ một số mã? Vui lòng nhập "gửi cho tất cả" hoặc cung cấp danh sách mã sinh viên.'
        : '📧 Bạn hãy cung cấp mã sinh viên hoặc nhập "gửi cho tất cả" để mình gửi thông báo.';
}

function formatEmailErrorMessage(message, targetLabel = '') {
    const lines = ['⚠️ Không thể gửi thông báo.'];
    if (targetLabel) {
        lines.push(`• Người nhận: ${targetLabel}`);
    }
    if (message) {
        lines.push(`• Chi tiết: ${message}`);
    }
    lines.push('• Bạn có thể kiểm tra lại cấu hình email hoặc thử lại sau ít phút.');
    return lines.join('\n');
}

function extractStatusFromText(text) {
    const normalized = normalizeKeywordJs(text);
    if (normalized.includes('tot nghiep') || normalized.includes('da tot nghiep')) {
        return 'tot_nghiep';
    }
    if (normalized.includes('dang hoc')) {
        return 'dang_hoc';
    }
    if (normalized.includes('bi duoi')) {
        return 'bi_duoi';
    }
    return '';
}

function extractGenderFromText(text) {
    const normalized = normalizeKeywordJs(text);
    if (!normalized) {
        return '';
    }
    if (normalized.includes('nu') || normalized.includes('female')) {
        return 'Nữ';
    }
    if (normalized.includes('nam') || normalized.includes('male')) {
        return 'Nam';
    }
    return '';
}

function getLastUserMessage() {
    for (let i = chatbotState.history.length - 1; i >= 0; i--) {
        const entry = chatbotState.history[i];
        if (entry.role === 'user' && entry.text) {
            return entry.text;
        }
    }
    return '';
}

function getClassLabelById(id) {
    const classes = assistantConfig.classes || [];
    const found = classes.find(item => String(item.id) === String(id));
    return found ? found.label : '';
}

function safeResolveClassId(classValue, facultyValue = '') {
    if (typeof resolveClassIdFromInput === 'function') {
        return resolveClassIdFromInput(classValue, facultyValue);
    }
    const classKey = normalizeKeywordJs(classValue);
    const facultyKey = normalizeKeywordJs(facultyValue);
    if (!classKey) {
        return '';
    }
    for (const item of assistantConfig.classes || []) {
        const labelKey = normalizeKeywordJs(item.label);
        const nameKey = normalizeKeywordJs(item.name);
        const matchesClass = classKey ? (labelKey.includes(classKey) || nameKey.includes(classKey)) : true;
        const matchesFaculty = facultyKey ? labelKey.includes(facultyKey) : true;
        if (matchesClass && matchesFaculty) {
            return item.id;
        }
    }
    return '';
}

function normalizeKeywordJs(value) {
    if (value == null) {
        return '';
    }
    return value
        .toString()
        .toLowerCase()
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .replace(/[^a-z0-9\s]/g, ' ')
        .replace(/\s+/g, ' ')
        .trim();
}

function normalizeStudentCodeJs(value) {
    if (value == null) {
        return '';
    }
    return value
        .toString()
        .toLowerCase()
        .replace(/[^a-z0-9]/g, '')
        .trim();
}

function initializeChatbot() {
    const form = document.getElementById('chatbotForm');
    const input = document.getElementById('chatbotInput');
    const modal = document.getElementById('aiChatbotModal');

    renderChatbotHistory();

    if (modal) {
        modal.addEventListener('click', function(event) {
            if (event.target === modal) {
                closeStudentChatbot();
            }
        });
    }

    if (form && input) {
        form.addEventListener('submit', function(event) {
            event.preventDefault();
            const value = input.value.trim();
            if (value === '') {
                return;
            }
            addChatbotEntry('user', value);
            input.value = '';
            const attachment = document.getElementById('chatbotAttachment');
            if (attachment) {
                attachment.value = '';
                updateChatbotAttachmentPreview();
            }
            submitChatbotRequest(value);
        });

        input.addEventListener('keydown', function(event) {
            if (event.key === 'Enter' && !event.shiftKey) {
                event.preventDefault();
                form.dispatchEvent(new Event('submit', { cancelable: true }));
            }
        });
        input.addEventListener('paste', handleChatbotPaste);
    }

    const attachmentInput = document.getElementById('chatbotAttachment');
    if (attachmentInput) {
        attachmentInput.addEventListener('change', updateChatbotAttachmentPreview);
    }
}

document.addEventListener('DOMContentLoaded', function() {
    const sendPasswordForm = document.getElementById('sendPasswordForm');
    const sendButton = document.getElementById('sendPasswordSelected');
    if (sendButton) {
        sendButton.disabled = sendButton.classList.contains('disabled');
        sendButton.style.pointerEvents = sendButton.disabled ? 'none' : 'auto';
    }
    if (sendPasswordForm) {
        initSendEmailModalTabs();
        const apiUrl = '<?= SecureAccess::buildUrl('api/students_assistant.php') ?>';
        sendPasswordForm.addEventListener('submit', async function(event) {
            event.preventDefault();

            const mode = sendPasswordForm.dataset.mode || 'password';
            const submitBtn = document.getElementById('sendEmailSubmit');
            const statusBox = document.getElementById('sendPasswordStatus');
            const processingText = mode === 'notice'
                ? '<?= addslashes($lang['users']['send_notice_processing'] ?? 'Đang gửi thông báo...') ?>'
                : '<?= addslashes($lang['users']['send_password_processing'] ?? 'Đang gửi mật khẩu...') ?>';

            if (statusBox) {
                statusBox.style.display = 'block';
                statusBox.className = 'alert alert-info';
                statusBox.textContent = processingText;
            }
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.textContent = processingText;
            }

            const formData = new FormData(sendPasswordForm);
            const selectedIds = (formData.get('send_selected_ids') || '')
                .split(',')
                .map(id => id.trim())
                .filter(id => id !== '');

            const restoreSubmitState = () => {
                if (submitBtn) {
                    submitBtn.disabled = false;
                    const currentMode = sendPasswordForm.dataset.mode || mode;
                    setSendEmailMode(currentMode);
                }
            };

            if (!selectedIds.length) {
                if (statusBox) {
                    statusBox.className = 'alert alert-danger';
                    statusBox.textContent = '<?= addslashes($lang['users']['error_send_email_selection'] ?? 'Vui lòng chọn sinh viên trước khi gửi email.') ?>';
                }
                restoreSubmitState();
                return;
            }

            try {
                let result;
                if (mode === 'notice') {
                    const subject = (formData.get('email_subject') || '').trim();
                    const messageBody = (formData.get('email_message') || '').trim();
                    if (!subject || !messageBody) {
                        if (statusBox) {
                            statusBox.className = 'alert alert-danger';
                            statusBox.textContent = '<?= addslashes($lang['users']['error_send_notice_required'] ?? 'Vui lòng nhập tiêu đề và nội dung thông báo.') ?>';
                        }
                        restoreSubmitState();
                        return;
                    }

                    const payload = new FormData();
                    payload.append('action', 'email');
                    payload.append('subject', subject);
                    payload.append('message', messageBody);
                    selectedIds.forEach(id => payload.append('ids[]', id));

                    const response = await fetch(apiUrl, { method: 'POST', body: payload });
                    result = await response.json();
                } else {
                    const password = (formData.get('password_default') || '').trim();
                    if (!password) {
                        if (statusBox) {
                            statusBox.className = 'alert alert-danger';
                            statusBox.textContent = '<?= addslashes($lang['users']['error_send_password_required'] ?? 'Vui lòng nhập mật khẩu muốn gửi.') ?>';
                        }
                        restoreSubmitState();
                        return;
                    }

                    const payload = new URLSearchParams();
                    payload.append('action', 'send_password');
                    payload.append('password', password);
                    payload.append('ids', selectedIds.join(','));

                    const response = await fetch(apiUrl, {
                        method: 'POST',
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        body: payload
                    });
                    result = await response.json();
                }

                if (statusBox) {
                    if (result && result.success) {
                        statusBox.className = 'alert alert-success';
                        statusBox.textContent = result.message || (mode === 'notice'
                            ? '<?= addslashes($lang['users']['send_notice_success'] ?? 'Đã gửi thông báo thành công.') ?>'
                            : '<?= addslashes($lang['users']['send_password_success_short'] ?? 'Đã gửi mật khẩu thành công.') ?>');
                    } else {
                        statusBox.className = 'alert alert-danger';
                        statusBox.textContent = (result && result.message) || (mode === 'notice'
                            ? '<?= addslashes($lang['users']['error_send_notice_failed'] ?? 'Không thể gửi thông báo.') ?>'
                            : '<?= addslashes($lang['users']['error_send_password_email'] ?? 'Gửi email thất bại.') ?>');
                    }
                }

                if (result && result.success) {
                    setTimeout(() => {
                        closeModal('sendPasswordModal');
                        sendPasswordForm.reset();
                        setSendEmailMode('password');
                        if (statusBox) {
                            statusBox.style.display = 'none';
                        }
                    }, 1200);
                }
            } catch (error) {
                if (statusBox) {
                    statusBox.className = 'alert alert-danger';
                    statusBox.textContent = mode === 'notice'
                        ? '<?= addslashes($lang['users']['error_send_notice_failed'] ?? 'Không thể gửi thông báo.') ?>'
                        : '<?= addslashes($lang['users']['error_send_password_email'] ?? 'Không thể gửi email.') ?>';
                }
            } finally {
                restoreSubmitState();
            }
        });
    }

    initializeChatbot();
});

function refreshUsersPage() {
    setTimeout(() => {
        window.location.reload();
    }, 800);
}

function escapeHtml(value) {
    const div = document.createElement('div');
    div.textContent = value == null ? '' : String(value);
    return div.innerHTML;
}

function normalizeStudentCode(value) {
    if (!value) {
        return '';
    }
    return value.toLowerCase().replace(/[^a-z0-9]/gi, '');
}

function setupStudentCodeValidation() {
    const existingCodes = new Set((window.usersData || []).map(user => user.ma_sinhvien));

    const addModal = document.querySelector('#addUserModal');
    if (addModal) {
        const form = addModal.querySelector('form');
        const codeInput = form ? form.querySelector('input[name="ma_sinhvien"]') : null;
        if (codeInput) {
            let hint = codeInput.parentElement.querySelector('.duplicate-hint');
            if (!hint) {
                hint = document.createElement('small');
                hint.className = 'input-hint duplicate-hint';
                codeInput.parentElement.appendChild(hint);
            }
            const validate = () => {
                const normalized = normalizeStudentCode(codeInput.value);
                const exists = normalized !== '' && existingCodes.has(normalized);
                codeInput.setCustomValidity(exists ? '<?= addslashes($lang['users']['error_exists'] ?? 'Mã sinh viên đã tồn tại.') ?>' : '');
                hint.textContent = exists ? '<?= addslashes($lang['users']['error_exists'] ?? 'Mã sinh viên đã tồn tại.') ?>' : '';
            };
            codeInput.addEventListener('input', validate);
            form.addEventListener('submit', validate);
        }
    }

    const editModal = document.querySelector('#editUserModal');
    if (editModal) {
        const form = editModal.querySelector('form');
        const codeInput = form ? form.querySelector('input[name="ma_sinhvien"]') : null;
        if (codeInput) {
            let hint = codeInput.parentElement.querySelector('.duplicate-hint');
            if (!hint) {
                hint = document.createElement('small');
                hint.className = 'input-hint duplicate-hint';
                codeInput.parentElement.appendChild(hint);
            }
            const validate = () => {
                const normalized = normalizeStudentCode(codeInput.value);
                const currentIdField = form.querySelector('input[name="user_id"]');
                const currentId = currentIdField ? parseInt(currentIdField.value || '0', 10) : 0;
                const exists = normalized !== '' && window.usersData.some(user => user.ma_sinhvien === normalized && parseInt(user.id, 10) !== currentId);
                codeInput.setCustomValidity(exists ? '<?= addslashes($lang['users']['error_exists'] ?? 'Mã sinh viên đã tồn tại.') ?>' : '');
                hint.textContent = exists ? '<?= addslashes($lang['users']['error_exists'] ?? 'Mã sinh viên đã tồn tại.') ?>' : '';
            };
            codeInput.addEventListener('input', validate);
            form.addEventListener('submit', validate);
        }
    }
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', setupStudentCodeValidation);
} else {
    setupStudentCodeValidation();
}

</script>
