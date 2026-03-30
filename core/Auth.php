<?php
require_once ROOT_PATH . 'admin/secure-access.php';

class Auth {
    private $db;
    
    public function __construct() {
        $this->db = Database::getInstance()->getConnection();
    }
    
    public function loginAdmin($username, $password) {
        $stmt = $this->db->prepare("SELECT * FROM admin WHERE user = ?");
        $stmt->execute([$username]);
        $admin = $stmt->fetch();
        
        if ($admin && password_verify($password, $admin['passwords'])) {
            $_SESSION['admin_id'] = $admin['id'];
            $_SESSION['admin_user'] = $admin['user'];
            $_SESSION['admin_role'] = $admin['rol'];
            return true;
        }
        return false;
    }
    
    public function loginUser($username, $password) {
        $username = trim($username ?? '');
        $stmt = $this->db->prepare("SELECT * FROM sinhvien WHERE (username = ? OR email = ? OR ma_sinhvien = ?)");
        $stmt->execute([$username, $username, $username]);
        error_log('[LOGIN] Query with username=' . $username . ' returned ' . ($stmt->rowCount()) . ' row(s)');
        $user = $stmt->fetch();
        
        if ($user) {
            $storedPassword = $user['password'] ?? '';
            $isHashedMatch = $storedPassword !== '' && password_verify($password, $storedPassword);
            $isPlainMatch = $storedPassword !== '' && !$isHashedMatch && hash_equals($storedPassword, $password);

            if ($isHashedMatch || $isPlainMatch) {
                if ($isPlainMatch) {
                    $newHash = password_hash($password, PASSWORD_BCRYPT);
                    $updatePasswordStmt = $this->db->prepare('UPDATE sinhvien SET password = ? WHERE id = ?');
                    $updatePasswordStmt->execute([$newHash, $user['id']]);
                }

                $_SESSION['user_id'] = $user['id'];
                $_SESSION['user_name'] = $user['hoten'];
                $_SESSION['user_role'] = $user['role'];
                $_SESSION['login_success'] = true;
                
                $stmt = $this->db->prepare("UPDATE sinhvien SET lan_dangnhap_cuoi = NOW() WHERE id = ?");
                $stmt->execute([$user['id']]);
                
                return true;
            }

            error_log('[LOGIN] Password mismatch for user ID ' . $user['id']);
        } else {
            error_log('[LOGIN] Username/email/student code not found: ' . $username);
        }
        return false;
    }
    
    public function isAdminLoggedIn() {
        return isset($_SESSION['admin_id']);
    }
    
    public function isUserLoggedIn() {
        return isset($_SESSION['user_id']);
    }
    
    public function getCurrentUser() {
        if (!$this->isUserLoggedIn()) {
            return null;
        }
        
        $userId = (int)($_SESSION['user_id'] ?? 0);
        if ($userId === 0) {
            return null;
        }
        
        $stmt = $this->db->prepare("SELECT id, username, email, ma_sinhvien, hoten, role FROM sinhvien WHERE id = ?");
        $stmt->execute([$userId]);
        $user = $stmt->fetch();
        
        if ($user) {
            return [
                'id' => $user['id'],
                'username' => $user['username'] ?? '',
                'email' => $user['email'] ?? '',
                'ma_sinhvien' => $user['ma_sinhvien'] ?? '',
                'name' => $user['hoten'] ?? '',
                'role' => $user['role'] ?? '',
            ];
        }
        
        return null;
    }
    
    public function logout() {
        session_destroy();
        session_start();
    }
    
    public function requireAdmin() {
        if (!$this->isAdminLoggedIn()) {
            header('Location: ' . SecureAccess::getAdminBaseUrl());
            exit();
        }
    }
    
    public function requireUser() {
        if (!$this->isUserLoggedIn()) {
            header('Location: ' . Encrypt::encryptPath('public/index.php') . '?login=required');
            exit();
        }
    }
}

