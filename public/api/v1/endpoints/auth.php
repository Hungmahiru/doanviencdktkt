<?php
/**
 * Auth API Endpoint
 */

// Path: public/api/v1/endpoints/auth.php -> core/Auth.php
// Need to go up 4 levels: endpoints -> v1 -> api -> public -> root
require_once __DIR__ . '/../../../../core/Auth.php';

function handleAuthRequest(string $method, ?string $id, array $data): array
{
    try {
        $auth = new Auth();
    } catch (Exception $e) {
        if (defined('ROOT_PATH')) {
            $debugFile = ROOT_PATH . 'storage/logs/api-debug.log';
            @file_put_contents($debugFile, "AUTH CLASS ERROR: " . $e->getMessage() . "\n", FILE_APPEND);
        }
        http_response_code(500);
        return [
            'success' => false,
            'error' => 'Failed to initialize auth',
            'message' => $e->getMessage()
        ];
    }
    
    switch ($method) {
        case 'POST':
            $action = $data['action'] ?? '';
            
            if ($action === 'login') {
                $username = trim($data['username'] ?? '');
                $password = trim($data['password'] ?? '');
                
                if (defined('ROOT_PATH')) {
                    $debugFile = ROOT_PATH . 'storage/logs/api-debug.log';
                    @file_put_contents($debugFile, "LOGIN ATTEMPT: username={$username}\n", FILE_APPEND);
                }
                
                if ($username === '' || $password === '') {
                    http_response_code(400);
                    return [
                        'success' => false,
                        'error' => 'Username and password are required'
                    ];
                }
                
                try {
                    $loginResult = $auth->loginUser($username, $password);
                    
                    if (defined('ROOT_PATH')) {
                        $debugFile = ROOT_PATH . 'storage/logs/api-debug.log';
                        @file_put_contents($debugFile, "LOGIN RESULT: " . ($loginResult ? 'SUCCESS' : 'FAILED') . "\n", FILE_APPEND);
                    }
                    
                    if ($loginResult) {
                        $user = $auth->getCurrentUser();
                        if (defined('ROOT_PATH')) {
                            $debugFile = ROOT_PATH . 'storage/logs/api-debug.log';
                            @file_put_contents($debugFile, "USER DATA: " . json_encode($user, JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND);
                        }
                        $sessionToken = session_id();
                        header('X-Session-Token: ' . $sessionToken);
                        return [
                            'success' => true,
                            'message' => 'Đăng nhập thành công',
                            'data' => [
                                'id' => $user['id'] ?? null,
                                'username' => $user['username'] ?? $username,
                                'name' => $user['name'] ?? '',
                                'ma_sinhvien' => $user['ma_sinhvien'] ?? null,
                            ],
                            'session_token' => $sessionToken
                        ];
                    } else {
                        http_response_code(401);
                        return [
                            'success' => false,
                            'error' => 'Sai thông tin đăng nhập'
                        ];
                    }
                } catch (Exception $e) {
                    if (defined('ROOT_PATH')) {
                        $debugFile = ROOT_PATH . 'storage/logs/api-debug.log';
                        @file_put_contents($debugFile, "LOGIN EXCEPTION: " . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n", FILE_APPEND);
                    }
                    http_response_code(500);
                    return [
                        'success' => false,
                        'error' => 'Login error',
                        'message' => $e->getMessage()
                    ];
                }
            } elseif ($action === 'forgot_password' || $action === 'forgot') {
                $contact = trim($data['email'] ?? $data['contact'] ?? '');
                $note = trim($data['note'] ?? '');
                
                if ($contact === '') {
                    http_response_code(400);
                    return [
                        'success' => false,
                        'error' => 'Email hoặc mã sinh viên là bắt buộc'
                    ];
                }
                
                $db = Database::getInstance()->getConnection();
                $stmt = $db->prepare("SELECT id, hoten, email, ma_sinhvien FROM sinhvien WHERE email = ? OR ma_sinhvien = ? OR username = ? LIMIT 1");
                $stmt->execute([$contact, $contact, $contact]);
                $student = $stmt->fetch();
                
                if (!$student) {
                    http_response_code(404);
                    return [
                        'success' => false,
                        'error' => 'Không tìm thấy tài khoản với thông tin cung cấp'
                    ];
                }
                
                if (empty($student['email'])) {
                    http_response_code(400);
                    return [
                        'success' => false,
                        'error' => 'Tài khoản này chưa có email. Vui lòng liên hệ Ban Chấp hành để được hỗ trợ'
                    ];
                }
                
                $newPassword = substr(bin2hex(random_bytes(8)), 0, 10);
                $hash = password_hash($newPassword, PASSWORD_BCRYPT);
                $updateStmt = $db->prepare("UPDATE sinhvien SET password = ? WHERE id = ?");
                $updateStmt->execute([$hash, $student['id']]);
                
                require_once __DIR__ . '/../../../../admin/controllers/MailController.php';
                $mailController = new MailController();
                
                $subject = 'Khôi phục mật khẩu hệ thống CDKTKT';
                $greeting = 'Chào ' . htmlspecialchars($student['hoten'] ?? '', ENT_QUOTES, 'UTF-8') . ',';
                $noteHtml = $note !== '' ? '<p>Ghi chú của bạn: ' . nl2br(htmlspecialchars($note, ENT_QUOTES, 'UTF-8')) . '</p>' : '';
                
                $message = '
                    <p>' . $greeting . '</p>
                    <p>Bạn vừa yêu cầu cấp lại mật khẩu cho tài khoản hệ thống CDKTKT.</p>
                    <p>Mật khẩu tạm thời của bạn là: <strong>' . htmlspecialchars($newPassword, ENT_QUOTES, 'UTF-8') . '</strong></p>
                    <p>Vui lòng đăng nhập và đổi lại mật khẩu ngay sau khi truy cập.</p>
                    ' . $noteHtml . '
                    <p>Trân trọng,<br>Ban quản trị CDKTKT</p>
                ';
                
                if ($mailController->sendEmail($student['email'], $subject, $message)) {
                    return [
                        'success' => true,
                        'message' => 'Đã gửi mật khẩu mới tới email của bạn. Vui lòng kiểm tra hộp thư (kể cả thư rác)'
                    ];
                } else {
                    http_response_code(500);
                    return [
                        'success' => false,
                        'error' => 'Không thể gửi email ngay lúc này. Vui lòng thử lại sau hoặc liên hệ Ban Chấp hành'
                    ];
                }
            } elseif ($action === 'logout') {
                $auth->logout();
                return [
                    'success' => true,
                    'message' => 'Đăng xuất thành công'
                ];
            } elseif ($action === 'check') {
                if ($auth->isUserLoggedIn()) {
                    $user = $auth->getCurrentUser();
                    return [
                        'success' => true,
                        'authenticated' => true,
                        'data' => [
                            'id' => $user['id'] ?? null,
                            'username' => $user['username'] ?? '',
                            'name' => $user['name'] ?? '',
                            'ma_sinhvien' => $user['ma_sinhvien'] ?? null,
                        ]
                    ];
                } else {
                    return [
                        'success' => true,
                        'authenticated' => false
                    ];
                }
            } elseif ($action === 'profile' || $action === 'get_profile') {
                // Get full user profile
                if (!$auth->isUserLoggedIn()) {
                    http_response_code(401);
                    return [
                        'success' => false,
                        'error' => 'Unauthorized. Please login first.'
                    ];
                }
                
                $userId = (int)($_SESSION['user_id'] ?? 0);
                if ($userId === 0) {
                    http_response_code(401);
                    return [
                        'success' => false,
                        'error' => 'Unauthorized. Please login first.'
                    ];
                }
                
                $db = Database::getInstance()->getConnection();
                $stmt = $db->prepare("
                    SELECT 
                        s.id,
                        s.username,
                        s.email,
                        s.ma_sinhvien,
                        s.hoten,
                        s.ngay_sinh,
                        s.gioi_tinh,
                        s.sdt,
                        s.anh,
                        s.role,
                        s.trang_thai,
                        l.ten_lop,
                        l.nam_batdau,
                        l.nam_ketthuc,
                        k.ten_khoa
                    FROM sinhvien s
                    LEFT JOIN lop l ON s.id_lop = l.id
                    LEFT JOIN khoa k ON l.id_khoa = k.id
                    WHERE s.id = ?
                ");
                $stmt->execute([$userId]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if (!$user) {
                    http_response_code(404);
                    return [
                        'success' => false,
                        'error' => 'User not found'
                    ];
                }
                
                // Format data for mobile app
                $trangThai = strtolower(trim($user['trang_thai'] ?? 'dang_hoc'));
                $trangThaiText = '';
                switch ($trangThai) {
                    case 'dang_hoc':
                        $trangThaiText = 'Đang học';
                        break;
                    case 'tot_nghiep':
                        $trangThaiText = 'Đã tốt nghiệp';
                        break;
                    case 'bi_duoi':
                        $trangThaiText = 'Đã bỏ học';
                        break;
                    case 'da_nghi':
                        $trangThaiText = 'Đã nghỉ học';
                        break;
                    default:
                        $trangThaiText = 'Đang học';
                        $trangThai = 'dang_hoc';
                }
                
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
                
                $profileData = [
                    'id' => $user['id'],
                    'username' => $user['username'] ?? '',
                    'email' => $user['email'] ?? '',
                    'ma_sinhvien' => $user['ma_sinhvien'] ?? '',
                    'hoten' => $user['hoten'] ?? '',
                    'ngay_sinh' => $user['ngay_sinh'] ?? '',
                    'gioi_tinh' => $user['gioi_tinh'] ?? '',
                    'sdt' => $user['sdt'] ?? '',
                    'anh' => $user['anh'] ?? '',
                    'role' => $user['role'] ?? '',
                    'trang_thai' => $trangThai,
                    'trang_thai_text' => $trangThaiText,
                    'ten_lop' => $user['ten_lop'] ?? '',
                    'ten_khoa' => $user['ten_khoa'] ?? '',
                    'khoa_hoc' => $khoaHocLabel,
                    'nam_batdau' => $namBatDau,
                    'nam_ketthuc' => $namKetThuc,
                ];
                
                // Add full URL for avatar if exists
                if (!empty($profileData['anh'])) {
                    $profileData['avatar_url'] = rtrim(BASE_URL, '/') . '/public/uploads/' . ltrim($profileData['anh'], '/');
                }
                
                return [
                    'success' => true,
                    'data' => $profileData
                ];
            } else {
                http_response_code(400);
                return [
                    'success' => false,
                    'error' => 'Invalid action. Use: login, logout, check, or profile'
                ];
            }
            
        default:
            http_response_code(405);
            return [
                'success' => false,
                'error' => 'Method not allowed. Use POST.'
            ];
    }
}

