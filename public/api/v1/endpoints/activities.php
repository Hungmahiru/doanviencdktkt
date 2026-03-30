<?php
/**
 * Activities API Endpoint
 */

function handleActivitiesRequest(string $method, ?string $id, array $data): array
{
    $db = Database::getInstance()->getConnection();
    
    switch ($method) {
        case 'GET':
            if ($id !== null) {
                // Get single activity
                $stmt = $db->prepare("
                    SELECT h.id,
                           h.ten_hoatdong,
                           h.ngay_dienra,
                           h.diem,
                           h.mota,
                           COALESCE(stats.total_participants, 0) AS so_nguoi_thamgia,
                           COALESCE(stats.approved_participants, 0) AS so_nguoi_duyet
                    FROM hoatdong h
                    LEFT JOIN (
                        SELECT id_hoatdong,
                               COUNT(*) AS total_participants,
                               SUM(CASE WHEN trang_thai = 'approved' THEN 1 ELSE 0 END) AS approved_participants
                        FROM thamgia
                        GROUP BY id_hoatdong
                    ) stats ON stats.id_hoatdong = h.id
                    WHERE h.id = ?
                ");
                $stmt->execute([(int)$id]);
                $item = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if (!$item) {
                    http_response_code(404);
                    return [
                        'success' => false,
                        'error' => 'Activity not found'
                    ];
                }
                
                return [
                    'success' => true,
                    'data' => $item
                ];
            } else {
                // Get list of activities
                $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 10;
                $limit = min(max($limit, 1), 100);
                $offset = isset($_GET['offset']) ? (int)$_GET['offset'] : 0;
                $offset = max($offset, 0);
                
                $currentUserId = (int)($_SESSION['user_id'] ?? 0);
                if ($currentUserId === 0 && isset($_GET['student_id'])) {
                    $currentUserId = (int)$_GET['student_id'];
                }
                
                $items = [];
                if ($currentUserId > 0) {
                    $stmt = $db->prepare("
                        SELECT h.id,
                               h.ten_hoatdong,
                               h.ngay_dienra,
                               h.diem,
                               h.mota,
                               COALESCE(t.trang_thai, 'not_joined') AS trang_thai
                        FROM hoatdong h
                        LEFT JOIN thamgia t ON t.id_hoatdong = h.id AND t.id_sinhvien = ?
                        ORDER BY h.ngay_dienra DESC, h.id DESC 
                        LIMIT ? OFFSET ?
                    ");
                    $stmt->execute([$currentUserId, $limit, $offset]);
                    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
                } else {
                    $stmt = $db->prepare("
                        SELECT h.id,
                               h.ten_hoatdong,
                               h.ngay_dienra,
                               h.diem,
                               h.mota,
                               'not_joined' AS trang_thai
                        FROM hoatdong h
                        ORDER BY h.ngay_dienra DESC, h.id DESC 
                        LIMIT ? OFFSET ?
                    ");
                    $stmt->execute([$limit, $offset]);
                    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
                }
                
                // Get total count
                $countStmt = $db->query("SELECT COUNT(*) FROM hoatdong");
                $total = $countStmt->fetchColumn();
                
                return [
                    'success' => true,
                    'data' => $items,
                    'pagination' => [
                        'limit' => $limit,
                        'offset' => $offset,
                        'total' => (int)$total
                    ]
                ];
            }
        
        case 'POST':
            if ($id === 'register') {
                return registerForActivity($data);
            }
            
            http_response_code(400);
            return [
                'success' => false,
                'error' => 'Invalid action'
            ];
            
        default:
            http_response_code(405);
            return [
                'success' => false,
                'error' => 'Method not allowed'
            ];
    }
}

function registerForActivity(array $data): array
{
    require_once __DIR__ . '/../../../../core/Auth.php';
    require_once __DIR__ . '/../../../../core/Helper.php';
    require_once __DIR__ . '/../../../../admin/controllers/MailController.php';
    
    $db = Database::getInstance()->getConnection();
    $auth = new Auth();
    
    if (!$auth->isUserLoggedIn()) {
        http_response_code(401);
        return [
            'success' => false,
            'error' => 'Unauthorized. Please login first.'
        ];
    }
    
    $activityId = (int)($data['activity_id'] ?? 0);
    if ($activityId <= 0) {
        http_response_code(400);
        return [
            'success' => false,
            'error' => 'Invalid activity id'
        ];
    }
    
    $userId = (int)($_SESSION['user_id'] ?? 0);
    $activityStmt = $db->prepare('SELECT id, ten_hoatdong, ngay_dienra, diem FROM hoatdong WHERE id = ? LIMIT 1');
    $activityStmt->execute([$activityId]);
    $activity = $activityStmt->fetch();
    
    if (!$activity) {
        http_response_code(404);
        return [
            'success' => false,
            'error' => 'Hoạt động không tồn tại'
        ];
    }
    
    $studentStmt = $db->prepare('SELECT hoten, email, ma_sinhvien FROM sinhvien WHERE id = ? LIMIT 1');
    $studentStmt->execute([$userId]);
    $student = $studentStmt->fetch();
    
    if (!$student) {
        http_response_code(404);
        return [
            'success' => false,
            'error' => 'Không tìm thấy thông tin sinh viên'
        ];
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
        return [
            'success' => false,
            'error' => 'Không thể lưu thông tin tham gia hoạt động'
        ];
    }
    
    $emailSent = false;
    if (!empty($student['email'])) {
        $mailController = new MailController();
        $subject = 'Xác nhận đăng ký hoạt động: ' . ($activity['ten_hoatdong'] ?? '');
        $body = '
            <p>Chào ' . htmlspecialchars($student['hoten'] ?? '', ENT_QUOTES, 'UTF-8') . ',</p>
            <p>Bạn vừa đăng ký tham gia hoạt động <strong>' . htmlspecialchars($activity['ten_hoatdong'] ?? '', ENT_QUOTES, 'UTF-8') . '</strong> diễn ra vào ngày <strong>' . date('d/m/Y', strtotime($activity['ngay_dienra'])) . '</strong>.</p>
            <p>Mã xác nhận của bạn là: <strong>' . $confirmationCode . '</strong></p>
            <p>Trạng thái hiện tại: Đang chờ duyệt. Chúng tôi sẽ thông báo khi có cập nhật.</p>
            <p>Trân trọng,<br>Ban tổ chức CDKTKT</p>
        ';
        $emailSent = $mailController->sendEmail($student['email'], $subject, $body);
    }
    
    return [
        'success' => true,
        'message' => $emailSent
            ? 'Đăng ký thành công. Vui lòng kiểm tra email để xem mã xác nhận.'
            : 'Đăng ký thành công. Hệ thống sẽ thông báo khi có cập nhật.',
        'status' => $status,
        'code' => $confirmationCode,
        'email_sent' => $emailSent
    ];
}

