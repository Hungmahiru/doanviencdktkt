<?php
/**
 * News API Endpoint
 */

function handleNewsRequest(string $method, ?string $id, array $data): array
{
    $db = Database::getInstance()->getConnection();
    
    switch ($method) {
        case 'GET':
            if ($id !== null) {
                // Get single news item
                $stmt = $db->prepare("
                    SELECT id, title, content, upload_date, is_visible,
                        CASE 
                            WHEN image IS NOT NULL AND image <> '' THEN CONCAT('public/uploads/', image)
                            ELSE NULL
                        END AS image_path
                    FROM tintuc 
                    WHERE id = ? AND is_visible = 1
                ");
                $stmt->execute([(int)$id]);
                $item = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if (!$item) {
                    http_response_code(404);
                    return [
                        'success' => false,
                        'error' => 'News not found'
                    ];
                }
                
                return [
                    'success' => true,
                    'data' => $item
                ];
            } else {
                // Get list of news
                $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 10;
                $limit = min(max($limit, 1), 100); // Limit between 1 and 100
                $offset = isset($_GET['offset']) ? (int)$_GET['offset'] : 0;
                $offset = max($offset, 0);
                
                $stmt = $db->prepare("
                    SELECT id, title, upload_date, is_visible,
                        CASE 
                            WHEN image IS NOT NULL AND image <> '' THEN CONCAT('public/uploads/', image)
                            ELSE NULL
                        END AS image_path
                    FROM tintuc 
                    WHERE is_visible = 1 
                    ORDER BY upload_date DESC 
                    LIMIT ? OFFSET ?
                ");
                $stmt->execute([$limit, $offset]);
                $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
                
                // Get total count
                $countStmt = $db->query("SELECT COUNT(*) FROM tintuc WHERE is_visible = 1");
                $total = $countStmt->fetchColumn();
                
                return [
                    'success' => true,
                    'data' => $items,
                    'pagination' => [
                        'limit' => $limit,
                        'offset' => $offset,
                        'total' => (int)$total
                    ]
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

