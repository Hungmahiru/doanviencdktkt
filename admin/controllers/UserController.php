<?php
require_once __DIR__ . '/../../core/Controller.php';
require_once __DIR__ . '/../../core/Helper.php';
require_once __DIR__ . '/../../core/Encrypt.php';
require_once __DIR__ . '/../models/UserModel.php';

class UserController extends Controller {
    private $userModel;
    private $statusOptions = ['dang_hoc', 'tot_nghiep', 'bi_duoi'];
    
    public function __construct() {
        parent::__construct();
        $this->userModel = new UserModel();
    }
    
    public function getAllUsers() {
        return $this->userModel->getAll();
    }
    
    public function getUserById($id) {
        return $this->userModel->getById($id);
    }
    
    public function createUser($data) {
        $classId = $data['id_lop'] ?? null;
        $desiredStatus = $data['trang_thai'] ?? 'auto';
        $data['trang_thai'] = $this->determineStatus($classId, $desiredStatus);
        if (!empty($data['password'])) {
            $data['password'] = Encrypt::hashPassword($data['password']);
        }
        if (empty($data['anh'])) {
            unset($data['anh']);
        }
        $data['username'] = $this->buildUsername($data['hoten'] ?? '', $data['ma_sinhvien'] ?? '', null);
        return $this->userModel->create($data);
    }
    
    public function updateUser($id, $data) {
        $currentUser = $this->getUserById($id);
        if (!$currentUser) {
            return false;
        }
        if (isset($data['id_lop']) && (int)$data['id_lop'] === 0) {
            unset($data['id_lop']);
        }
        if (isset($data['trang_thai'])) {
            $classId = $data['id_lop'] ?? ($currentUser['id_lop'] ?? null);
            $data['trang_thai'] = $this->determineStatus($classId, $data['trang_thai']);
        }
        if (isset($data['password']) && empty($data['password'])) {
            unset($data['password']);
        } elseif (!empty($data['password'])) {
            $data['password'] = Encrypt::hashPassword($data['password']);
        }
        $shouldRefreshUsername = false;
        if (isset($data['hoten']) && trim((string)$data['hoten']) !== trim((string)($currentUser['hoten'] ?? ''))) {
            $shouldRefreshUsername = true;
        }
        if (empty($currentUser['username'])) {
            $shouldRefreshUsername = true;
        }

        if ($shouldRefreshUsername) {
            $fullName = $data['hoten'] ?? ($currentUser['hoten'] ?? '');
            $fallback = $data['ma_sinhvien'] ?? ($currentUser['ma_sinhvien'] ?? '');
            $data['username'] = $this->buildUsername($fullName, $fallback, (int)$id);
        }
        if (isset($data['anh']) && $data['anh'] !== '') {
            if (!empty($currentUser['anh'])) {
                Helper::deleteUpload('public/uploads/' . ltrim($currentUser['anh'], '/'));
            }
        } else {
            unset($data['anh']);
        }
        return $this->userModel->update($id, $data);
    }
    
    public function deleteUser($id) {
        $user = $this->getUserById($id);
        if ($user) {
            if (!empty($user['anh'])) {
                Helper::deleteUpload('public/uploads/' . ltrim($user['anh'], '/'));
            }
            $stmt = $this->db->prepare("INSERT INTO thungrac (table_name, deleted_data) VALUES (?, ?)");
            $stmt->execute(['sinhvien', json_encode($user)]);
        }

        $relatedTables = [
            'thamgia' => 'id_sinhvien',
            'diem_doanvien' => 'id_sinhvien',
            'khenthuong' => 'id_sinhvien',
            'doanphi' => 'id_sinhvien'
        ];

        foreach ($relatedTables as $table => $column) {
            try {
                $stmt = $this->db->prepare("DELETE FROM {$table} WHERE {$column} = ?");
                $stmt->execute([(int)$id]);
            } catch (PDOException $e) {
                error_log("Failed to cascade delete {$table} for student {$id}: " . $e->getMessage());
            }
        }

        return $this->userModel->delete($id);
    }
    
    public function syncUsernames(): void {
        $stmt = $this->db->query("SELECT id, hoten, ma_sinhvien, username FROM sinhvien");
        $rows = $stmt->fetchAll();
        foreach ($rows as $row) {
            $id = (int)($row['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $hoten = (string)($row['hoten'] ?? '');
            $code = (string)($row['ma_sinhvien'] ?? '');
            $currentUsername = (string)($row['username'] ?? '');
            $generated = $this->buildUsername($hoten, $code, $id);
            if ($currentUsername !== $generated) {
                $this->userModel->update($id, ['username' => $generated]);
            }
        }
    }

    public function searchUsers($keyword) {
        return $this->userModel->search($keyword);
    }

    private function determineStatus($classId, $desiredStatus = 'auto') {
        $desiredStatus = $desiredStatus ?? 'auto';
        $desiredStatus = trim(strtolower($desiredStatus));

        if (in_array($desiredStatus, $this->statusOptions, true)) {
            return $desiredStatus;
        }

        $classId = (int)$classId;
        if ($classId <= 0) {
            return 'dang_hoc';
        }

        $stmt = $this->db->prepare("SELECT nam_batdau, nam_ketthuc FROM lop WHERE id = ? LIMIT 1");
        $stmt->execute([$classId]);
        $class = $stmt->fetch();
        if ($class) {
            $currentYear = (int)date('Y');
            $endYear = isset($class['nam_ketthuc']) ? (int)$class['nam_ketthuc'] : null;
            if ($endYear && $endYear !== 0 && $endYear <= $currentYear) {
                return 'tot_nghiep';
            }
        }

        return 'dang_hoc';
    }

    private function buildUsername(string $fullName, string $fallbackCode, ?int $excludeId = null): string {
        $base = Helper::generateUsername($fullName);
        if ($base === '') {
            $fallback = Helper::removeDiacritics($fallbackCode);
            $fallback = preg_replace('/[^A-Za-z0-9]/', '', $fallback ?? '');
            $base = $fallback !== '' ? ucfirst(strtolower($fallback)) : 'Student';
        }

        $base = preg_replace('/[^A-Za-z0-9]/', '', $base ?? '');
        if ($base === '') {
            $base = 'Student';
        }

        $maxLength = 50;
        $base = substr($base, 0, $maxLength);

        return $this->makeUniqueUsername($base, $excludeId, $maxLength);
    }

    private function makeUniqueUsername(string $base, ?int $excludeId, int $maxLength): string {
        $candidate = $base;
        $suffix = 1;
        while ($this->usernameExists($candidate, $excludeId)) {
            $suffixString = (string)$suffix;
            $allowedLength = $maxLength - strlen($suffixString);
            $truncatedBase = $allowedLength > 0 ? substr($base, 0, $allowedLength) : substr($base, 0, $maxLength - 1);
            $candidate = $truncatedBase . $suffixString;
            $suffix++;
        }
        return $candidate;
    }

    private function usernameExists(string $username, ?int $excludeId = null): bool {
        $sql = "SELECT COUNT(*) FROM sinhvien WHERE username = ?";
        $params = [$username];
        if ($excludeId !== null) {
            $sql .= " AND id <> ?";
            $params[] = (int)$excludeId;
        }
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return ((int)$stmt->fetchColumn()) > 0;
    }
}

?>

