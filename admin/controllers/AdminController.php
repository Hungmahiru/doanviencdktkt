<?php
require_once __DIR__ . '/../../core/Controller.php';

class AdminController extends Controller {
    
    public function getDashboardStats() {
        $stats = [];
        
        $stmt = $this->db->query("SELECT COUNT(*) as count FROM sinhvien");
        $stats['total_students'] = $stmt->fetch()['count'];
        
        $stmt = $this->db->query("SELECT COUNT(*) as count FROM hoatdong");
        $stats['total_activities'] = $stmt->fetch()['count'];
        
        $stmt = $this->db->query("SELECT COUNT(*) as count FROM tintuc");
        $stats['total_news'] = $stmt->fetch()['count'];
        
        $stmt = $this->db->query("SELECT COUNT(*) as count FROM thamgia WHERE trang_thai = 'pending'");
        $stats['pending_registrations'] = $stmt->fetch()['count'];
        
        return $stats;
    }
    
    public function getRecentActivities($limit = 10) {
        $stmt = $this->db->prepare("SELECT * FROM hoatdong ORDER BY ngay_dienra DESC LIMIT ?");
        $stmt->execute([$limit]);
        return $stmt->fetchAll();
    }
}

