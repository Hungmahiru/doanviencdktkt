<?php
require_once __DIR__ . '/../../core/Controller.php';
require_once __DIR__ . '/../../core/Helper.php';
require_once __DIR__ . '/../../core/Encrypt.php';

class ExcelController extends Controller {
    
    public function importStudents($filePath) {
        $config = include __DIR__ . '/../../config/excel.php';
        
        if (!file_exists($filePath)) {
            return ['success' => false, 'message' => 'File không tồn tại'];
        }
        
        $ext = pathinfo($filePath, PATHINFO_EXTENSION);
        if (!in_array($ext, $config['allowed_types'])) {
            return ['success' => false, 'message' => 'Định dạng file không hỗ trợ'];
        }
        
        $data = $this->readExcel($filePath);
        
        if (empty($data)) {
            return ['success' => false, 'message' => 'File không có dữ liệu'];
        }
        
        $imported = 0;
        $errors = [];
        $skippedDuplicates = 0;
        $skippedMissing = 0;

        foreach ($data as $index => $row) {
            try {
                $rawCode = $row['ma_sinhvien'] ?? '';
                $rawName = $row['hoten'] ?? '';
                $code = Helper::sanitize($rawCode);
                $name = Helper::sanitize($rawName);

                if ($code === '' || $name === '') {
                    $skippedMissing++;
                    $errors[] = "Dòng " . ($index + 2) . ": thiếu mã sinh viên hoặc họ tên.";
                    continue;
                }

                $checkStmt = $this->db->prepare("SELECT id FROM sinhvien WHERE ma_sinhvien = ? LIMIT 1");
                $checkStmt->execute([$code]);
                if ($checkStmt->fetchColumn()) {
                    $skippedDuplicates++;
                    $errors[] = "Dòng " . ($index + 2) . ": mã sinh viên {$code} đã tồn tại.";
                    continue;
                }

                $normalizedDate = Helper::sanitize($row['ngay_sinh'] ?? '');
                $timestamp = strtotime($normalizedDate);
                $dateValue = $timestamp !== false ? date('Y-m-d', $timestamp) : null;

                $genderRaw = Helper::sanitize($row['gioi_tinh'] ?? 'Nam');
                $gender = in_array(strtolower($genderRaw), ['nữ', 'nu', 'female', 'f'], true) ? 'Nữ' : 'Nam';

                $classValue = isset($row['id_lop']) ? trim((string)$row['id_lop']) : '';
                $classId = ctype_digit($classValue) ? (int)$classValue : null;
                if ($classId === 0) {
                    $classId = null;
                }

                $email = Helper::sanitize($row['email'] ?? '');
                $phone = Helper::sanitize($row['sdt'] ?? '');

                $studentData = [
                    'ma_sinhvien' => $code,
                    'hoten' => $name,
                    'ngay_sinh' => $dateValue,
                    'gioi_tinh' => $gender,
                    'id_lop' => $classId,
                    'email' => $email,
                    'sdt' => $phone,
                    'password' => Encrypt::hashPassword($code)
                ];

                $stmt = $this->db->prepare("INSERT INTO sinhvien (ma_sinhvien, hoten, ngay_sinh, gioi_tinh, id_lop, email, sdt, password) 
                                            VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute(array_values($studentData));
                $imported++;
            } catch (Exception $e) {
                $errors[] = "Dòng " . ($index + 2) . ": " . $e->getMessage();
            }
        }
        
        return [
            'success' => true,
            'imported' => $imported,
            'errors' => $errors,
            'skipped_duplicates' => $skippedDuplicates,
            'skipped_missing' => $skippedMissing
        ];
    }
    
    private function readExcel($filePath) {
        $ext = pathinfo($filePath, PATHINFO_EXTENSION);
        $data = [];
        
        if ($ext === 'csv') {
            if (($handle = fopen($filePath, 'r')) !== false) {
                $headers = fgetcsv($handle);
                if (!empty($headers)) {
                    $headers = array_map(static function ($value) {
                        return Helper::sanitize($value);
                    }, $headers);
                    while (($row = fgetcsv($handle)) !== false) {
                        $rowNormalized = [];
                        foreach ($row as $idx => $cell) {
                            $headerKey = $headers[$idx] ?? $idx;
                            $rowNormalized[$headerKey] = Helper::ensureUtf8($cell);
                        }
                        $data[] = $rowNormalized;
                    }
                }
                fclose($handle);
            }
        }
        
        return $data;
    }
    
    public function exportStudents() {
        $stmt = $this->db->query("SELECT ma_sinhvien, hoten, ngay_sinh, gioi_tinh, id_lop, email, sdt FROM sinhvien");
        $students = $stmt->fetchAll();
        
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=students_export_' . date('Y-m-d') . '.csv');
        
        $output = fopen('php://output', 'w');
        fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
        
        fputcsv($output, ['Mã SV', 'Họ tên', 'Ngày sinh', 'Giới tính', 'Lớp', 'Email', 'SĐT']);
        
        foreach ($students as $student) {
            fputcsv($output, $student);
        }
        
        fclose($output);
        exit();
    }
}

