<?php
class Database {
    private static $instance = null;
    private $conn;
    
    private function __construct() {
        try {
            $this->conn = new PDO(
                "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET,
                DB_USER,
                DB_PASS,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false
                ]
            );
            $this->initDatabase();
        } catch(PDOException $e) {
            error_log("Connection failed: " . $e->getMessage());
            die("Database connection failed");
        }
    }
    
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    public function getConnection() {
        return $this->conn;
    }
    
    private function initDatabase() {
        $tables = [
            "CREATE TABLE IF NOT EXISTS `admin` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `user` varchar(50) NOT NULL,
                `passwords` varchar(255) NOT NULL,
                `rol` enum('Admin') NOT NULL DEFAULT 'Admin',
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
            
            "CREATE TABLE IF NOT EXISTS `banch` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `hoten` varchar(255) NOT NULL,
                `ngay_sinh` date NOT NULL,
                `chuc_vu` varchar(100) NOT NULL,
                `sdt` varchar(20) NOT NULL,
                `image_av` varchar(255) DEFAULT NULL,
                `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
                `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
                PRIMARY KEY (`id`),
                KEY `idx_hoten` (`hoten`),
                KEY `idx_chuc_vu` (`chuc_vu`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            
            "CREATE TABLE IF NOT EXISTS `diem_doanvien` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `id_sinhvien` int(11) NOT NULL,
                `nam_hoc` varchar(10) NOT NULL,
                `diem` int(11) DEFAULT NULL CHECK (`diem` between 0 and 100),
                `ghi_chu` text DEFAULT NULL,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
            
            "CREATE TABLE IF NOT EXISTS `doanphi` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `id_sinhvien` int(11) NOT NULL,
                `so_tien` decimal(10, 2) NOT NULL,
                `ngay_dong` date NOT NULL,
                `trang_thai` enum('chua_dong', 'da_dong') DEFAULT 'chua_dong',
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
            
            "CREATE TABLE IF NOT EXISTS `email_config` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `smtp_host` varchar(255) NOT NULL,
                `smtp_port` int(11) NOT NULL DEFAULT 587,
                `smtp_username` varchar(255) NOT NULL,
                `smtp_password` varchar(255) NOT NULL,
                `smtp_secure` enum('tls', 'ssl') DEFAULT 'tls',
                `from_email` varchar(255) NOT NULL,
                `from_name` varchar(255) NOT NULL,
                `is_active` tinyint(1) DEFAULT 1,
                `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
                `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
            
            "CREATE TABLE IF NOT EXISTS `email_logs` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `to_email` varchar(255) NOT NULL,
                `subject` varchar(500) NOT NULL,
                `message` text NOT NULL,
                `status` enum('success', 'failed') DEFAULT 'success',
                `error_message` text DEFAULT NULL,
                `sent_at` timestamp NOT NULL DEFAULT current_timestamp(),
                `sent_by` int(11) DEFAULT NULL,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
            
            "CREATE TABLE IF NOT EXISTS `hoatdong` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `ten_hoatdong` varchar(255) NOT NULL,
                `ngay_dienra` date NOT NULL,
                `mota` text DEFAULT NULL,
                `diem` int(11) NOT NULL DEFAULT 1,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
            
            "CREATE TABLE IF NOT EXISTS `khenthuong` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `id_sinhvien` int(11) NOT NULL,
                `loai` enum('Khen thưởng', 'Kỷ luật') NOT NULL,
                `ly_do` text NOT NULL,
                `ngay` date NOT NULL,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
            
            "CREATE TABLE IF NOT EXISTS `khoa` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `ten_khoa` varchar(100) NOT NULL,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
            
            "CREATE TABLE IF NOT EXISTS `kyluat` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `id_sinhvien` int(11) NOT NULL,
                `loai` varchar(50) NOT NULL,
                `ly_do` text NOT NULL,
                `ngay` date NOT NULL,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
            
            "CREATE TABLE IF NOT EXISTS `lop` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `ten_lop` varchar(100) NOT NULL,
                `id_khoa` int(11) NOT NULL,
                `nam_batdau` year NULL DEFAULT NULL,
                `nam_ketthuc` year NULL DEFAULT NULL,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
            
            "CREATE TABLE IF NOT EXISTS `password_tokens` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `ma_sinhvien` varchar(50) NOT NULL,
                `token` varchar(255) NOT NULL,
                `password_plain` varchar(255) NOT NULL,
                `expires_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
                `used` tinyint(1) DEFAULT 0,
                `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
            
            "CREATE TABLE IF NOT EXISTS `pdf_documents` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `file_name` varchar(255) NOT NULL,
                `upload_date` timestamp NOT NULL DEFAULT current_timestamp(),
                `user_id` int(11) NOT NULL,
                `file_path` varchar(255) NOT NULL,
                `is_visible` tinyint(1) DEFAULT 1,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
            
            "CREATE TABLE IF NOT EXISTS `sinhvien` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `ma_sinhvien` varchar(50) NOT NULL,
                `hoten` varchar(100) NOT NULL,
                `ngay_sinh` date NOT NULL,
                `gioi_tinh` enum('Nam', 'Nữ') NOT NULL,
                `anh` varchar(255) DEFAULT NULL,
                `id_lop` varchar(50) CHARACTER SET utf8 COLLATE utf8_general_ci NOT NULL,
                `username` varchar(50) DEFAULT NULL,
                `email` varchar(100) DEFAULT NULL,
                `sdt` varchar(15) DEFAULT NULL,
                `password` varchar(255) DEFAULT NULL,
                `role` enum('admin', 'mod', 'member') DEFAULT 'member',
                `trang_thai` enum('dang_hoc','tot_nghiep','bi_duoi') DEFAULT 'dang_hoc',
                `ngay_dangky` timestamp NULL DEFAULT current_timestamp(),
                `lan_dangnhap_cuoi` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",

            "CREATE TABLE IF NOT EXISTS `app_settings` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `setting_key` varchar(100) NOT NULL,
                `setting_value` text DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unique_setting_key` (`setting_key`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
            
            "CREATE TABLE IF NOT EXISTS `sinhvien_hoatdong` (
                `id_sinhvien` int(11) NOT NULL,
                `id_hoatdong` int(11) NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
            
            "CREATE TABLE IF NOT EXISTS `tai_lieu` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `tieu_de` varchar(255) NOT NULL,
                `noi_dung` text NOT NULL,
                `hinh_anh` varchar(255) DEFAULT NULL,
                `ngay_dang` timestamp NOT NULL DEFAULT current_timestamp(),
                `hien_thi` tinyint(1) DEFAULT 1,
                `user_id` int(11) NOT NULL,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
            
            "CREATE TABLE IF NOT EXISTS `thamgia` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `id_sinhvien` int(11) NOT NULL,
                `id_hoatdong` int(11) NOT NULL,
                `ngay_thamgia` date NOT NULL DEFAULT curdate(),
                `trang_thai` enum('pending', 'approved', 'rejected') DEFAULT 'pending',
                `ngay_duyet` datetime DEFAULT NULL,
                `ghi_chu` text DEFAULT NULL,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
            
            "CREATE TABLE IF NOT EXISTS `thungrac` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `table_name` varchar(50) NOT NULL,
                `deleted_data` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
                `deleted_at` timestamp NOT NULL DEFAULT current_timestamp(),
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
            
            "CREATE TABLE IF NOT EXISTS `tintuc` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `title` varchar(255) NOT NULL,
                `content` text NOT NULL,
                `image` varchar(255) DEFAULT NULL,
                `upload_date` timestamp NOT NULL DEFAULT current_timestamp(),
                `is_visible` tinyint(1) DEFAULT 1,
                `user_id` int(11) NOT NULL,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
            
            "CREATE TABLE IF NOT EXISTS `chatbot_logs` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `user_id` int(11) NOT NULL,
                `message` text NOT NULL,
                `response` text NOT NULL,
                `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
                PRIMARY KEY (`id`),
                KEY `idx_user_id` (`user_id`),
                KEY `idx_created_at` (`created_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci"
        ];
        
        foreach ($tables as $sql) {
            try {
                $this->conn->exec($sql);
            } catch(PDOException $e) {
                error_log("Table creation error: " . $e->getMessage());
            }
        }

        $alterStatements = [
            "ALTER TABLE `lop` ADD COLUMN IF NOT EXISTS `nam_batdau` YEAR NULL DEFAULT NULL AFTER `id_khoa`",
            "ALTER TABLE `lop` ADD COLUMN IF NOT EXISTS `nam_ketthuc` YEAR NULL DEFAULT NULL AFTER `nam_batdau`",
            "ALTER TABLE `sinhvien` ADD COLUMN IF NOT EXISTS `trang_thai` ENUM('dang_hoc','tot_nghiep','bi_duoi') DEFAULT 'dang_hoc' AFTER `role`",
            "ALTER TABLE `diem_doanvien` ADD COLUMN IF NOT EXISTS `ghi_chu` TEXT DEFAULT NULL AFTER `diem`",
            "ALTER TABLE `sinhvien` MODIFY COLUMN `ngay_sinh` DATE NULL DEFAULT NULL"
        ];

        foreach ($alterStatements as $alterSql) {
            try {
                $this->conn->exec($alterSql);
            } catch (PDOException $e) {
                error_log("Table alter error: " . $e->getMessage());
            }
        }
    }
}

