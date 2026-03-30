<?php
require_once 'config/config.php';
require_once 'core/Database.php';

try {
    $db = Database::getInstance()->getConnection();
    
    $defaultPassword = password_hash('password', PASSWORD_BCRYPT);
    
    $stmt = $db->query("SELECT COUNT(*) as count FROM admin");
    $count = $stmt->fetch()['count'];
    
    if ($count == 0) {
        $stmt = $db->prepare("INSERT INTO admin (user, passwords, rol) VALUES (?, ?, 'Admin')");
        $stmt->execute(['admin', $defaultPassword]);
        echo "✓ Đã tạo tài khoản admin mặc định<br>";
        echo "Username: admin<br>";
        echo "Password: password<br>";
        echo "<strong>Vui lòng đổi mật khẩu ngay sau khi đăng nhập!</strong><br><br>";
    } else {
        echo "✓ Tài khoản admin đã tồn tại<br><br>";
    }
    
    $stmt = $db->query("SELECT COUNT(*) as count FROM khoa");
    $count = $stmt->fetch()['count'];
    
    if ($count == 0) {
        $khoas = [
            'Công nghệ thông tin',
            'Kinh tế',
            'Kế toán',
            'Quản trị kinh doanh',
            'Marketing'
        ];
        
        foreach ($khoas as $khoa) {
            $stmt = $db->prepare("INSERT INTO khoa (ten_khoa) VALUES (?)");
            $stmt->execute([$khoa]);
        }
        echo "✓ Đã thêm dữ liệu mẫu cho bảng khoa<br><br>";
    }
    
    echo "<h2>Khởi tạo database thành công!</h2>";
    echo "<p><a href='public/index.php'>Đi tới trang chủ</a> | <a href='admin/index.php'>Đi tới trang admin</a></p>";
    
} catch (Exception $e) {
    echo "<h2 style='color: red;'>Lỗi khởi tạo database!</h2>";
    echo "<p>" . $e->getMessage() . "</p>";
}

