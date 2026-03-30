<?php
require_once __DIR__ . '/../../core/Model.php';

class ExcelModel extends Model {
    
    public function saveImportLog($fileName, $recordsImported, $errors) {
        $stmt = $this->db->prepare("INSERT INTO import_logs (file_name, records_imported, errors, imported_by) 
                                    VALUES (?, ?, ?, ?)");
        return $stmt->execute([
            $fileName,
            $recordsImported,
            json_encode($errors),
            $_SESSION['admin_id'] ?? null
        ]);
    }
    
    public function getImportHistory($limit = 20) {
        $stmt = $this->db->prepare("SELECT * FROM import_logs ORDER BY created_at DESC LIMIT ?");
        $stmt->execute([$limit]);
        return $stmt->fetchAll();
    }
}

