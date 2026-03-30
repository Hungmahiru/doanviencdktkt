<?php
/**
 * Membership Fees (Đoàn phí) API Endpoint
 */

function handleMembershipFeesRequest(string $method, ?string $id, array $data): array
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
            // Get membership fees for logged in user
            $stmt = $db->prepare("
                SELECT 
                    d.id,
                    d.so_tien,
                    d.ngay_dong,
                    d.trang_thai
                FROM doanphi d
                WHERE d.id_sinhvien = ?
                ORDER BY d.ngay_dong DESC, d.id DESC
            ");
            $stmt->execute([$userId]);
            $fees = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Calculate summary
            $totalPaid = 0;
            $totalUnpaid = 0;
            $paidCount = 0;
            $unpaidCount = 0;
            
            foreach ($fees as $fee) {
                $amount = (float)$fee['so_tien'];
                if ($fee['trang_thai'] === 'da_dong') {
                    $totalPaid += $amount;
                    $paidCount++;
                } else {
                    $totalUnpaid += $amount;
                    $unpaidCount++;
                }
            }
            
            // Format data for mobile app
            $formattedFees = [];
            foreach ($fees as $fee) {
                $feeData = [
                    'id' => $fee['id'],
                    'so_tien' => (float)$fee['so_tien'],
                    'ngay_dong' => $fee['ngay_dong'],
                    'trang_thai' => $fee['trang_thai'],
                    'trang_thai_text' => $fee['trang_thai'] === 'da_dong' ? 'Đã đóng' : 'Chưa đóng',
                ];
                $formattedFees[] = $feeData;
            }
            
            return [
                'success' => true,
                'data' => $formattedFees,
                'summary' => [
                    'total_records' => count($fees),
                    'total_paid' => $totalPaid,
                    'total_unpaid' => $totalUnpaid,
                    'paid_count' => $paidCount,
                    'unpaid_count' => $unpaidCount,
                ]
            ];
            
        default:
            http_response_code(405);
            return [
                'success' => false,
                'error' => 'Method not allowed'
            ];
    }
}

