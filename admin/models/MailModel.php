<?php
require_once __DIR__ . '/../../core/Model.php';

class MailModel extends Model {
    protected $table = 'email_logs';
    
    public function getEmailConfig() {
        $stmt = $this->db->query("SELECT * FROM email_config WHERE is_active = 1 LIMIT 1");
        return $stmt->fetch();
    }
    
    public function saveEmailConfig($data) {
        $stmt = $this->db->prepare("SELECT id FROM email_config WHERE is_active = 1 LIMIT 1");
        $stmt->execute();
        $existing = $stmt->fetch();
        
        if ($existing) {
            $fields = [];
            foreach (array_keys($data) as $key) {
                $fields[] = "{$key} = ?";
            }
            $sql = "UPDATE email_config SET " . implode(', ', $fields) . " WHERE id = ?";
            $stmt = $this->db->prepare($sql);
            return $stmt->execute(array_merge(array_values($data), [$existing['id']]));
        } else {
            $keys = array_keys($data);
            $fields = implode(', ', $keys);
            $placeholders = implode(', ', array_fill(0, count($keys), '?'));
            $sql = "INSERT INTO email_config ({$fields}) VALUES ({$placeholders})";
            $stmt = $this->db->prepare($sql);
            return $stmt->execute(array_values($data));
        }
    }
    
    public function getRecentLogs($limit = 50) {
        $stmt = $this->db->prepare("SELECT * FROM {$this->table} ORDER BY sent_at DESC LIMIT ?");
        $stmt->execute([$limit]);
        return $stmt->fetchAll();
    }
}

