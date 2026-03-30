<?php
/**
 * Students API Endpoint
 */

function handleStudentsRequest(string $method, ?string $id, array $data): array
{
    $db = Database::getInstance()->getConnection();
    
    switch ($method) {
        case 'GET':
            if ($id !== null) {
                // Get student by code
                $stmt = $db->prepare("
                    SELECT 
                        id,
                        ma_sinhvien,
                        hoten,
                        ngay_sinh,
                        gioi_tinh,
                        id_lop,
                        email,
                        sdt,
                        trang_thai
                    FROM sinhvien 
                    WHERE UPPER(ma_sinhvien) = UPPER(?)
                    LIMIT 1
                ");
                $stmt->execute([$id]);
                $item = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if (!$item) {
                    http_response_code(404);
                    return [
                        'success' => false,
                        'error' => 'Student not found'
                    ];
                }
                
                return [
                    'success' => true,
                    'data' => $item
                ];
            } else {
                http_response_code(400);
                return [
                    'success' => false,
                    'error' => 'Student code is required. Use GET /api/v1/students/{code}'
                ];
            }
            
        default:
            http_response_code(405);
            return [
                'success' => false,
                'error' => 'Method not allowed'
            ];
    }
}

