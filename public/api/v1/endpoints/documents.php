<?php
/**
 * Documents API Endpoint
 */

function handleDocumentsRequest(string $method, ?string $id, array $data): array
{
    $db = Database::getInstance()->getConnection();
    
    switch ($method) {
        case 'GET':
            if ($id !== null) {
                // Get single document
                $stmt = $db->prepare("
                    SELECT id, tieu_de, ngay_dang, noi_dung, hinh_anh, hien_thi 
                    FROM tai_lieu 
                    WHERE id = ? AND hien_thi = 1
                ");
                $stmt->execute([(int)$id]);
                $item = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if (!$item) {
                    http_response_code(404);
                    return [
                        'success' => false,
                        'error' => 'Document not found'
                    ];
                }
                
                // Map field names for mobile app compatibility
                $item['file_name'] = $item['tieu_de'] ?? '';
                $item['upload_date'] = $item['ngay_dang'] ?? '';
                $item['content'] = $item['noi_dung'] ?? '';
                
                // Build file URL if exists - detect file type
                if (!empty($item['hinh_anh'])) {
                    // Check if it's already a full URL (http:// or https://)
                    if (strpos($item['hinh_anh'], 'http://') === 0 || strpos($item['hinh_anh'], 'https://') === 0) {
                        // Already a full URL, use it directly
                        $filePath = $item['hinh_anh'];
                    } else {
                        // Check if path already contains public/uploads/ or public/
                        $cleanPath = ltrim($item['hinh_anh'], '/');
                        if (strpos($cleanPath, 'public/uploads/') === 0 || strpos($cleanPath, 'public/') === 0) {
                            // Path already has public/uploads/ or public/, use it directly
                            $filePath = rtrim(BASE_URL, '/') . '/' . $cleanPath;
                        } else {
                            // Add public/uploads/ prefix
                            $filePath = rtrim(BASE_URL, '/') . '/public/uploads/' . $cleanPath;
                        }
                    }
                    $lowerPath = strtolower($item['hinh_anh']);
                    
                    // Check if it's a PDF file - more comprehensive check
                    $isPdf = (
                        strpos($lowerPath, '.pdf') !== false || 
                        strpos($lowerPath, '/pdf/') !== false ||
                        strpos($lowerPath, 'pdf/') !== false ||
                        preg_match('/\.pdf$/i', $lowerPath)
                    );
                    
                    if ($isPdf) {
                        // PDF file - only set file_url, NOT image_url
                        $item['file_url'] = $filePath;
                        // Explicitly unset image_url if it exists
                        unset($item['image_url']);
                    } else {
                        // It's an image file
                        $item['image_url'] = $filePath;
                        $item['file_url'] = $filePath; // Also set as file_url for compatibility
                    }
                }
                
                return [
                    'success' => true,
                    'data' => $item
                ];
            } else {
                // Get list of documents
                $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 10;
                $limit = min(max($limit, 1), 100);
                $offset = isset($_GET['offset']) ? (int)$_GET['offset'] : 0;
                $offset = max($offset, 0);
                
                $stmt = $db->prepare("
                    SELECT id, tieu_de, ngay_dang, hinh_anh, noi_dung, hien_thi 
                    FROM tai_lieu 
                    WHERE hien_thi = 1 
                    ORDER BY ngay_dang DESC 
                    LIMIT ? OFFSET ?
                ");
                $stmt->execute([$limit, $offset]);
                $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
                
                // Build file URLs and map field names for mobile app
                foreach ($items as &$item) {
                    // Map field names for mobile app compatibility
                    $item['file_name'] = $item['tieu_de'] ?? '';
                    $item['upload_date'] = $item['ngay_dang'] ?? '';
                    $item['content'] = $item['noi_dung'] ?? '';
                    
                    // Build file URL if exists - detect file type
                    if (!empty($item['hinh_anh'])) {
                        // Check if it's already a full URL (http:// or https://)
                        if (strpos($item['hinh_anh'], 'http://') === 0 || strpos($item['hinh_anh'], 'https://') === 0) {
                            // Already a full URL, use it directly
                            $filePath = $item['hinh_anh'];
                        } else {
                            // Check if path already contains public/uploads/ or public/
                            $cleanPath = ltrim($item['hinh_anh'], '/');
                            if (strpos($cleanPath, 'public/uploads/') === 0 || strpos($cleanPath, 'public/') === 0) {
                                // Path already has public/uploads/ or public/, use it directly
                                $filePath = rtrim(BASE_URL, '/') . '/' . $cleanPath;
                            } else {
                                // Add public/uploads/ prefix
                                $filePath = rtrim(BASE_URL, '/') . '/public/uploads/' . $cleanPath;
                            }
                        }
                        $lowerPath = strtolower($item['hinh_anh']);
                        
                        // Check if it's a PDF file - more comprehensive check
                        $isPdf = (
                            strpos($lowerPath, '.pdf') !== false || 
                            strpos($lowerPath, '/pdf/') !== false ||
                            strpos($lowerPath, 'pdf/') !== false ||
                            preg_match('/\.pdf$/i', $lowerPath)
                        );
                        
                        if ($isPdf) {
                            // PDF file - only set file_url, NOT image_url
                            $item['file_url'] = $filePath;
                            // Explicitly unset image_url if it exists
                            unset($item['image_url']);
                        } else {
                            // It's an image file
                            $item['image_url'] = $filePath;
                            $item['file_url'] = $filePath; // Also set as file_url for compatibility
                        }
                    }
                }
                unset($item);
                
                // Get total count
                $countStmt = $db->query("SELECT COUNT(*) FROM tai_lieu WHERE hien_thi = 1");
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

