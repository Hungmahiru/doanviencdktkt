<?php
require_once __DIR__ . '/../../core/Model.php';

class UserModel extends Model {
    protected $table = 'sinhvien';
    
    public function search($keyword) {
        $stmt = $this->db->prepare("SELECT * FROM {$this->table} 
                                    WHERE hoten LIKE ? OR ma_sinhvien LIKE ? OR email LIKE ?");
        $searchTerm = "%{$keyword}%";
        $stmt->execute([$searchTerm, $searchTerm, $searchTerm]);
        return $stmt->fetchAll();
    }
    
    public function getByClass($classId) {
        $stmt = $this->db->prepare("SELECT * FROM {$this->table} WHERE id_lop = ?");
        $stmt->execute([$classId]);
        return $stmt->fetchAll();
    }
    
    public function getUserActivities($userId) {
        $stmt = $this->db->prepare("SELECT h.*, t.trang_thai, t.ngay_thamgia 
                                    FROM thamgia t 
                                    JOIN hoatdong h ON t.id_hoatdong = h.id 
                                    WHERE t.id_sinhvien = ?
                                    ORDER BY t.ngay_thamgia DESC");
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }
    
    public function getUserPoints($userId) {
        $stmt = $this->db->prepare("SELECT SUM(h.diem) as total 
                                    FROM thamgia t 
                                    JOIN hoatdong h ON t.id_hoatdong = h.id 
                                    WHERE t.id_sinhvien = ? AND t.trang_thai = 'approved'");
        $stmt->execute([$userId]);
        $result = $stmt->fetch();
        return $result['total'] ?? 0;
    }
}

