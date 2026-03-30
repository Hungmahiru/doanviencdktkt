<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../core/Database.php';
require_once __DIR__ . '/../core/Auth.php';
require_once __DIR__ . '/../core/Controller.php';
require_once __DIR__ . '/../core/Encrypt.php';
require_once __DIR__ . '/../core/Helper.php';
require_once __DIR__ . '/secure-access.php';

$lang = require_once __DIR__ . '/../config/lang_admin.php';

// Bắt đầu output buffering ngay từ đầu để có thể redirect sau
if (ob_get_level() === 0) {
    ob_start();
}

$auth = new Auth();
$auth->requireAdmin();

$page = SecureAccess::getCurrentPage();
$adminUser = $_SESSION['admin_user'] ?? '';
$adminUrl = 'dashboard.php';

if (isset($_GET['action']) && $_GET['action'] === 'logout') {
    $auth->logout();
    header('Location: ' . SecureAccess::buildUrl());
    exit();
}

if ($page === 'khoa') {
    $db = Database::getInstance()->getConnection();
    
    if (isset($_GET['export_excel'])) {
        ob_clean();
        $khoas = $db->query("SELECT id, ten_khoa FROM khoa ORDER BY ten_khoa")->fetchAll();
        
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=khoa_export_' . date('Y-m-d') . '.csv');
        
        $output = fopen('php://output', 'w');
        fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
        
        fputcsv($output, ['ID', 'Tên Khoa']);
        
        foreach ($khoas as $khoa) {
            fputcsv($output, [$khoa['id'], $khoa['ten_khoa']]);
        }
        
        fclose($output);
        exit();
    }
    
    if (isset($_GET['download_template'])) {
        ob_clean();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=khoa_template.csv');
        
        $output = fopen('php://output', 'w');
        fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
        
        fputcsv($output, ['ten_khoa']);
        fputcsv($output, ['Công nghệ thông tin']);
        fputcsv($output, ['Kinh tế']);
        fputcsv($output, ['Kế toán']);
        fputcsv($output, ['Quản trị kinh doanh']);
        fputcsv($output, ['Marketing']);
        
        fclose($output);
        exit();
    }
}

if ($page === 'lop') {
    $db = Database::getInstance()->getConnection();
    
    if (isset($_GET['export_excel'])) {
        ob_clean();
        $lops = $db->query("SELECT l.id, l.ten_lop, k.ten_khoa, l.nam_batdau, l.nam_ketthuc 
                            FROM lop l 
                            LEFT JOIN khoa k ON l.id_khoa = k.id 
                            ORDER BY k.ten_khoa, l.ten_lop")->fetchAll();
        
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=lop_export_' . date('Y-m-d') . '.csv');
        
        $output = fopen('php://output', 'w');
        fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
        
        fputcsv($output, ['ten_lop', 'ten_khoa', 'nam_batdau', 'nam_ketthuc']);
        
        foreach ($lops as $lop) {
            fputcsv($output, [
                $lop['ten_lop'],
                $lop['ten_khoa'] ?? '',
                $lop['nam_batdau'] ?? '',
                $lop['nam_ketthuc'] ?? ''
            ]);
        }
        
        fclose($output);
        exit();
    }
    
    if (isset($_GET['download_template'])) {
        ob_clean();
        $khoas = $db->query("SELECT ten_khoa FROM khoa ORDER BY ten_khoa LIMIT 5")->fetchAll();
        
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=lop_template.csv');
        
        $output = fopen('php://output', 'w');
        fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
        
        fputcsv($output, ['ten_lop', 'ten_khoa']);
        
        if (!empty($khoas)) {
            foreach ($khoas as $index => $khoa) {
                $tenKhoa = $khoa['ten_khoa'];
                fputcsv($output, [$tenKhoa . ' K' . (47 + $index), $tenKhoa]);
            }
        } else {
            fputcsv($output, ['CNTT K47', 'Công nghệ thông tin']);
            fputcsv($output, ['Kinh tế K47', 'Kinh tế']);
            fputcsv($output, ['Kế toán K47', 'Kế toán']);
        }
        
        fclose($output);
        exit();
    }
}

if ($page === 'activities') {
    $db = Database::getInstance()->getConnection();

    if (isset($_GET['export_excel'])) {
        if (function_exists('ob_get_level') && ob_get_level() > 0) {
            ob_clean();
        }
        $activities = $db->query("SELECT ten_hoatdong, ngay_dienra, mota, diem FROM hoatdong ORDER BY ngay_dienra DESC")->fetchAll();

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=hoatdong_export_' . date('Y-m-d') . '.csv');

        $output = fopen('php://output', 'w');
        fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));
        fputcsv($output, ['ten_hoatdong', 'ngay_dienra', 'mota', 'diem']);

        foreach ($activities as $row) {
            fputcsv($output, [
                $row['ten_hoatdong'] ?? '',
                $row['ngay_dienra'] ?? '',
                $row['mota'] ?? '',
                $row['diem'] ?? ''
            ]);
        }

        fclose($output);
        exit();
    }

    if (isset($_GET['download_template'])) {
        if (function_exists('ob_get_level') && ob_get_level() > 0) {
            ob_clean();
        }

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=hoatdong_template.csv');

        $output = fopen('php://output', 'w');
        fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));
        fputcsv($output, ['ten_hoatdong', 'ngay_dienra', 'mota', 'diem']);

        $samples = $db->query("SELECT ten_hoatdong, ngay_dienra, mota, diem FROM hoatdong ORDER BY ngay_dienra DESC LIMIT 3")->fetchAll();

        if (!empty($samples)) {
            foreach ($samples as $sample) {
                fputcsv($output, [
                    $sample['ten_hoatdong'] ?? '',
                    $sample['ngay_dienra'] ?? '',
                    $sample['mota'] ?? '',
                    $sample['diem'] ?? ''
                ]);
            }
        } else {
            fputcsv($output, ['Tình nguyện mùa hè xanh', '2024-08-15', 'Tham gia chiến dịch tình nguyện tại địa phương', '5']);
            fputcsv($output, ['Hiến máu nhân đạo', '2024-09-05', 'Đăng ký tham gia hiến máu tình nguyện', '3']);
            fputcsv($output, ['Hội thảo kỹ năng', '2024-10-20', 'Tập huấn kỹ năng mềm cho đoàn viên', '4']);
        }

        fclose($output);
        exit();
    }
}

if ($page === 'users') {
    $db = Database::getInstance()->getConnection();

    if (isset($_GET['export_excel'])) {
        ob_clean();
        $stmt = $db->query("SELECT sv.ma_sinhvien, sv.hoten, sv.ngay_sinh, sv.gioi_tinh, l.ten_lop, k.ten_khoa, sv.email, sv.sdt, sv.trang_thai FROM sinhvien sv LEFT JOIN lop l ON sv.id_lop = l.id LEFT JOIN khoa k ON l.id_khoa = k.id ORDER BY sv.hoten");

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=sinhvien_export_' . date('Y-m-d') . '.csv');

        $output = fopen('php://output', 'w');
        fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));
        fputcsv($output, ['ma_sinhvien', 'hoten', 'ngay_sinh', 'gioi_tinh', 'ten_lop', 'ten_khoa', 'email', 'sdt', 'trang_thai']);

        foreach ($stmt as $row) {
            fputcsv($output, [
                $row['ma_sinhvien'],
                $row['hoten'],
                $row['ngay_sinh'],
                $row['gioi_tinh'],
                $row['ten_lop'] ?? '',
                $row['ten_khoa'] ?? '',
                $row['email'] ?? '',
                $row['sdt'] ?? '',
                $row['trang_thai'] ?? ''
            ]);
        }

        fclose($output);
        exit();
    }

    if (isset($_GET['download_template'])) {
        ob_clean();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=sinhvien_template.csv');

        $output = fopen('php://output', 'w');
        fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));
        fputcsv($output, ['ma_sinhvien', 'hoten', 'ngay_sinh', 'gioi_tinh', 'email', 'sdt', 'password', 'trang_thai']);

        $samples = $db->query("SELECT l.ten_lop, k.ten_khoa FROM lop l LEFT JOIN khoa k ON l.id_khoa = k.id ORDER BY k.ten_khoa, l.ten_lop LIMIT 3")->fetchAll();

        if (!empty($samples)) {
            foreach ($samples as $index => $sample) {
                $code = 'SV' . str_pad($index + 1, 3, '0', STR_PAD_LEFT);
                $name = 'Sinh viên ' . ($index + 1);
                $date = '2003-01-0' . ($index + 1);
                $gender = $index % 2 === 0 ? 'Nam' : 'Nữ';

                fputcsv($output, [
                    $code,
                    $name,
                    $date,
                    $gender,
                    strtolower(str_replace(' ', '', $name)) . '@example.com',
                    '090000000' . $index,
                    $code,
                    'dang_hoc'
                ]);
            }
        } else {
            fputcsv($output, ['SV001', 'Nguyễn Văn A', '2003-01-15', 'Nam', 'vana@example.com', '0912345678', 'SV001', 'dang_hoc']);
            fputcsv($output, ['SV002', 'Trần Thị B', '2003-03-20', 'Nữ', 'thib@example.com', '0923456789', 'SV002', 'tot_nghiep']);
        }

        fclose($output);
        exit();
    }
}

if ($page === 'diem') {
    $db = Database::getInstance()->getConnection();

    if (isset($_GET['export_excel'])) {
        ob_clean();
        $stmt = $db->query("SELECT s.ma_sinhvien, s.hoten, d.nam_hoc, d.diem, d.ghi_chu FROM diem_doanvien d LEFT JOIN sinhvien s ON d.id_sinhvien = s.id ORDER BY d.nam_hoc DESC, s.hoten ASC");

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=diem_doanvien_export_' . date('Y-m-d') . '.csv');

        $output = fopen('php://output', 'w');
        fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));
        fputcsv($output, ['ma_sinhvien', 'ho_ten', 'nam_hoc', 'diem', 'ghi_chu']);

        foreach ($stmt as $row) {
            fputcsv($output, [
                $row['ma_sinhvien'] ?? '',
                $row['hoten'] ?? '',
                $row['nam_hoc'] ?? '',
                $row['diem'] ?? '',
                $row['ghi_chu'] ?? ''
            ]);
        }

        fclose($output);
        exit();
    }

    if (isset($_GET['download_template'])) {
        ob_clean();

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=diem_doanvien_template.csv');

        $output = fopen('php://output', 'w');
        fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));
        fputcsv($output, ['ma_sinhvien', 'nam_hoc', 'diem', 'ghi_chu']);
        fputcsv($output, ['SV001', '2024-2025', '85', 'Tham gia đầy đủ']);
        fputcsv($output, ['SV002', '2024-2025', '78', 'Hoàn thành tốt']);

        fclose($output);
        exit();
    }
}

if ($page === 'thamgia') {
    $db = Database::getInstance()->getConnection();

    if (isset($_GET['export_excel'])) {
        ob_clean();
        $stmt = $db->query("SELECT sv.ma_sinhvien, sv.hoten, hd.ten_hoatdong, tg.ngay_thamgia, tg.trang_thai, tg.ghi_chu FROM thamgia tg LEFT JOIN sinhvien sv ON tg.id_sinhvien = sv.id LEFT JOIN hoatdong hd ON tg.id_hoatdong = hd.id ORDER BY tg.ngay_thamgia DESC, sv.hoten ASC");

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=thamgia_export_' . date('Y-m-d') . '.csv');

        $output = fopen('php://output', 'w');
        fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));
        fputcsv($output, ['ma_sinhvien', 'ho_ten', 'ten_hoatdong', 'ngay_thamgia', 'trang_thai', 'ghi_chu']);

        foreach ($stmt as $row) {
            fputcsv($output, [
                $row['ma_sinhvien'] ?? '',
                $row['hoten'] ?? '',
                $row['ten_hoatdong'] ?? '',
                $row['ngay_thamgia'] ?? '',
                $row['trang_thai'] ?? '',
                $row['ghi_chu'] ?? ''
            ]);
        }

        fclose($output);
        exit();
    }

    if (isset($_GET['download_template'])) {
        ob_clean();

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=thamgia_template.csv');

        $output = fopen('php://output', 'w');
        fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));
        fputcsv($output, ['ma_sinhvien', 'ten_hoatdong', 'ngay_thamgia', 'trang_thai', 'ghi_chu']);

        $activitySamples = $db->query("SELECT ten_hoatdong, ngay_dienra FROM hoatdong ORDER BY ngay_dienra DESC LIMIT 3")->fetchAll();
        if (empty($activitySamples)) {
            $activitySamples = [
                ['ten_hoatdong' => 'Tình nguyện mùa hè xanh', 'ngay_dienra' => date('Y-m-d')],
                ['ten_hoatdong' => 'Hiến máu nhân đạo', 'ngay_dienra' => date('Y-m-d', strtotime('+7 days'))]
            ];
        }

        foreach ($activitySamples as $index => $activity) {
            $code = 'SV' . str_pad($index + 1, 3, '0', STR_PAD_LEFT);
            $statusSample = $index % 3 === 0 ? 'approved' : ($index % 3 === 1 ? 'pending' : 'rejected');
            fputcsv($output, [
                $code,
                $activity['ten_hoatdong'],
                $activity['ngay_dienra'] ?? date('Y-m-d'),
                $statusSample,
                'Ghi chú minh họa'
            ]);
        }

        fclose($output);
        exit();
    }
}

if ($page === 'khenthuong') {
    $db = Database::getInstance()->getConnection();

    if (isset($_GET['export_excel'])) {
        ob_clean();

        $stmt = $db->query("SELECT k.id, s.ma_sinhvien, s.hoten, k.loai, k.ly_do, k.ngay FROM khenthuong k LEFT JOIN sinhvien s ON k.id_sinhvien = s.id ORDER BY k.ngay DESC, s.hoten ASC");

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=khenthuong_export_' . date('Y-m-d') . '.csv');

        $output = fopen('php://output', 'w');
        fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));
        fputcsv($output, ['ma_sinhvien', 'hoten', 'loai', 'ly_do', 'ngay']);

        foreach ($stmt as $row) {
            fputcsv($output, [
                $row['ma_sinhvien'] ?? '',
                $row['hoten'] ?? '',
                $row['loai'] ?? '',
                $row['ly_do'] ?? '',
                $row['ngay'] ?? ''
            ]);
        }

        fclose($output);
        exit();
    }

    if (isset($_GET['download_template'])) {
        ob_clean();

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=khenthuong_template.csv');

        $output = fopen('php://output', 'w');
        fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));
        fputcsv($output, ['ma_sinhvien', 'hoten (tham khảo)', 'loai', 'ly_do', 'ngay']);
        fputcsv($output, ['SV001', 'Nguyễn Văn A', 'Khen thưởng', 'Thành tích học tập xuất sắc', '2024-01-15']);
        fputcsv($output, ['SV002', 'Trần Thị B', 'Kỷ luật', 'Vi phạm nội quy', '2024-02-10']);

        fclose($output);
        exit();
    }
}

if ($page === 'news') {
    $db = Database::getInstance()->getConnection();

    if (isset($_GET['export_excel'])) {
        ob_clean();

        $stmt = $db->query("SELECT title, content, is_visible, upload_date FROM tintuc ORDER BY upload_date DESC, title ASC");

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=tintuc_export_' . date('Y-m-d') . '.csv');

        $output = fopen('php://output', 'w');
        fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));
        fputcsv($output, ['title', 'content', 'visible', 'date']);

        foreach ($stmt as $row) {
            fputcsv($output, [
                $row['title'] ?? '',
                $row['content'] ?? '',
                (int)($row['is_visible'] ?? 0),
                $row['upload_date'] ?? ''
            ]);
        }

        fclose($output);
        exit();
    }

    if (isset($_GET['download_template'])) {
        ob_clean();

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=tintuc_template.csv');

        $output = fopen('php://output', 'w');
        fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));
        fputcsv($output, ['title', 'content', 'visible', 'date']);
        fputcsv($output, ['Chào năm học mới', 'Nội dung bài viết...', '1', date('Y-m-d')]);
        fputcsv($output, ['Hội thảo công nghệ', 'Thông tin hội thảo...', '0', date('Y-m-d')]);

        fclose($output);
        exit();
    }
}

if ($page === 'documents') {
    $db = Database::getInstance()->getConnection();

    if (isset($_GET['export_excel'])) {
        ob_clean();

        $stmt = $db->query("SELECT tieu_de, noi_dung, hien_thi, ngay_dang FROM tai_lieu ORDER BY ngay_dang DESC, tieu_de ASC");

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=tai_lieu_export_' . date('Y-m-d') . '.csv');

        $output = fopen('php://output', 'w');
        fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));
        fputcsv($output, ['title', 'content', 'visible', 'date']);

        foreach ($stmt as $row) {
            fputcsv($output, [
                $row['tieu_de'] ?? '',
                $row['noi_dung'] ?? '',
                (int)($row['hien_thi'] ?? 0),
                $row['ngay_dang'] ?? ''
            ]);
        }

        fclose($output);
        exit();
    }

    if (isset($_GET['download_template'])) {
        ob_clean();

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=tai_lieu_template.csv');

        $output = fopen('php://output', 'w');
        fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));
        fputcsv($output, ['title', 'content', 'visible', 'date']);
        fputcsv($output, ['Cẩm nang tân sinh viên', 'Nội dung tài liệu...', '1', date('Y-m-d')]);
        fputcsv($output, ['Hướng dẫn tham gia CLB', 'Chi tiết hướng dẫn...', '0', date('Y-m-d')]);

        fclose($output);
        exit();
    }
}

if ($page === 'doanphi') {
    $db = Database::getInstance()->getConnection();

    if (isset($_GET['export_excel'])) {
        ob_clean();

        $stmt = $db->query("SELECT d.id, s.ma_sinhvien, s.hoten, d.so_tien, d.ngay_dong, d.trang_thai FROM doanphi d LEFT JOIN sinhvien s ON d.id_sinhvien = s.id ORDER BY d.ngay_dong DESC, s.hoten ASC");

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=doanphi_export_' . date('Y-m-d') . '.csv');

        $output = fopen('php://output', 'w');
        fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));
        fputcsv($output, ['ma_sinhvien', 'hoten', 'so_tien', 'ngay_dong', 'trang_thai']);

        foreach ($stmt as $row) {
            fputcsv($output, [
                $row['ma_sinhvien'] ?? '',
                $row['hoten'] ?? '',
                $row['so_tien'] ?? '',
                $row['ngay_dong'] ?? '',
                $row['trang_thai'] ?? ''
            ]);
        }

        fclose($output);
        exit();
    }

    if (isset($_GET['download_template'])) {
        ob_clean();

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=doanphi_template.csv');

        $output = fopen('php://output', 'w');
        fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));
        fputcsv($output, ['ma_sinhvien', 'so_tien', 'ngay_dong', 'trang_thai']);
        fputcsv($output, ['SV001', '50000', date('Y-m-d'), 'da_dong']);
        fputcsv($output, ['SV002', '50000', date('Y-m-d'), 'chua_dong']);

        fclose($output);
        exit();
    }
}

if ($page === 'banch') {
    $db = Database::getInstance()->getConnection();

    if (isset($_GET['export_excel'])) {
        ob_clean();

        $stmt = $db->query('SELECT hoten, ngay_sinh, chuc_vu, sdt FROM banch ORDER BY hoten ASC');

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=banch_export_' . date('Y-m-d') . '.csv');

        $output = fopen('php://output', 'w');
        fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));
        fputcsv($output, ['hoten', 'ngay_sinh', 'chuc_vu', 'sdt']);

        foreach ($stmt as $row) {
            fputcsv($output, [
                $row['hoten'] ?? '',
                $row['ngay_sinh'] ?? '',
                $row['chuc_vu'] ?? '',
                $row['sdt'] ?? ''
            ]);
        }

        fclose($output);
        exit();
    }

    if (isset($_GET['download_template'])) {
        ob_clean();

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=banch_template.csv');

        $output = fopen('php://output', 'w');
        fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));
        fputcsv($output, ['hoten', 'ngay_sinh', 'chuc_vu', 'sdt']);
        fputcsv($output, ['Nguyễn Văn A', '1999-05-01', 'Bí thư', '0901234567']);
        fputcsv($output, ['Trần Thị B', '2000-02-15', 'Phó bí thư', '0909876543']);

        fclose($output);
        exit();
    }
}
