<?php
/**
 * Executive Committee (Ban Chấp hành) API Endpoint
 */

function handleExecutiveCommitteeRequest(string $method, ?string $id, array $data): array
{
    $db = Database::getInstance()->getConnection();
    
    switch ($method) {
        case 'GET':
            // Get list of executive committee members
            if ($id !== null && $id !== '') {
                // Get single member
                $stmt = $db->prepare("
                    SELECT 
                        b.id,
                        b.hoten,
                        b.ngay_sinh,
                        b.chuc_vu,
                        b.sdt,
                        b.image_av
                    FROM banch b
                    WHERE b.id = ?
                ");
                $stmt->execute([$id]);
                $member = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if (!$member) {
                    http_response_code(404);
                    return [
                        'success' => false,
                        'error' => 'Member not found'
                    ];
                }
                
                // Format data for mobile app
                $memberData = [
                    'id' => $member['id'],
                    'hoten' => $member['hoten'] ?? '',
                    'ngay_sinh' => $member['ngay_sinh'] ?? '',
                    'chuc_vu' => $member['chuc_vu'] ?? '',
                    'sdt' => $member['sdt'] ?? '',
                    'anh' => $member['image_av'] ?? '',
                ];
                
                // Add full URL for avatar if exists
                if (!empty($memberData['anh'])) {
                    $memberData['avatar_url'] = rtrim(BASE_URL, '/') . '/public/uploads/' . ltrim($memberData['anh'], '/');
                }
                
                return [
                    'success' => true,
                    'data' => $memberData
                ];
            } else {
                // Get all members
                $stmt = $db->prepare("
                    SELECT 
                        b.id,
                        b.hoten,
                        b.ngay_sinh,
                        b.chuc_vu,
                        b.sdt,
                        b.image_av
                    FROM banch b
                    ORDER BY 
                        CASE b.chuc_vu
                            WHEN 'Bí thư' THEN 1
                            WHEN 'Phó Bí thư' THEN 2
                            WHEN 'Ủy viên' THEN 3
                            ELSE 4
                        END,
                        b.hoten ASC
                ");
                $stmt->execute();
                $members = $stmt->fetchAll(PDO::FETCH_ASSOC);
                
                // Format data for mobile app
                $formattedMembers = [];
                foreach ($members as $member) {
                    $memberData = [
                        'id' => $member['id'],
                        'hoten' => $member['hoten'] ?? '',
                        'ngay_sinh' => $member['ngay_sinh'] ?? '',
                        'chuc_vu' => $member['chuc_vu'] ?? '',
                        'sdt' => $member['sdt'] ?? '',
                        'anh' => $member['image_av'] ?? '',
                    ];
                    
                    // Add full URL for avatar if exists
                    if (!empty($memberData['anh'])) {
                        $memberData['avatar_url'] = rtrim(BASE_URL, '/') . '/public/uploads/' . ltrim($memberData['anh'], '/');
                    }
                    
                    $formattedMembers[] = $memberData;
                }
                
                return [
                    'success' => true,
                    'data' => $formattedMembers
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

