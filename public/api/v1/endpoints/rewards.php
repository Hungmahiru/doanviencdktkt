<?php
/**
 * Rewards & Discipline API Endpoint
 */

function handleRewardsRequest(string $method, ?string $id, array $data): array
{
    // Check if user is logged in
    $userId = (int)($_SESSION['user_id'] ?? 0);
    if ($userId === 0) {
        http_response_code(401);
        return [
            'success' => false,
            'error' => 'Unauthorized. Please login first.'
        ];
    }
    
    $db = Database::getInstance()->getConnection();
    
    switch ($method) {
        case 'GET':
            // Get rewards/discipline records for logged in user
            // If id is provided, get single record
            if ($id !== null && $id !== '') {
                $stmt = $db->prepare("
                    SELECT k.id, k.loai, k.ly_do, k.ngay
                    FROM khenthuong k
                    WHERE k.id = ? AND k.id_sinhvien = ?
                ");
                $stmt->execute([$id, $userId]);
                $item = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if (!$item) {
                    http_response_code(404);
                    return [
                        'success' => false,
                        'error' => 'Record not found'
                    ];
                }
                
                return [
                    'success' => true,
                    'data' => $item
                ];
            } else {
                // Get all records for logged in user
                $stmt = $db->prepare("
                    SELECT k.id, k.loai, k.ly_do, k.ngay
                    FROM khenthuong k
                    WHERE k.id_sinhvien = ?
                    ORDER BY k.ngay DESC, k.id DESC
                ");
                $stmt->execute([$userId]);
                $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
                
                return [
                    'success' => true,
                    'data' => $items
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

