<?php
$file = $_GET['file'] ?? '';

if (empty($file)) {
    http_response_code(400);
    die('File parameter is required');
}

$basePath = __DIR__ . '/uploads/';
$realBasePath = realpath($basePath);

$filePath = parse_url($file, PHP_URL_PATH);
$filePath = urldecode($filePath);
if (strpos($filePath, '/public/uploads/') !== false) {
    $relativePath = substr($filePath, strpos($filePath, '/public/uploads/') + strlen('/public/uploads/'));
} elseif (strpos($filePath, '/uploads/') !== false) {
    $relativePath = substr($filePath, strpos($filePath, '/uploads/') + strlen('/uploads/'));
} else {
    if (strpos($filePath, 'CDKTKT') !== false) {
        $parts = explode('CDKTKT', $filePath);
        if (isset($parts[1])) {
            $relativePath = ltrim($parts[1], '/');
            if (strpos($relativePath, 'public/uploads/') === 0) {
                $relativePath = substr($relativePath, strlen('public/uploads/'));
            } elseif (strpos($relativePath, 'uploads/') === 0) {
                $relativePath = substr($relativePath, strlen('uploads/'));
            }
        }
    }
}

if (empty($relativePath)) {
    http_response_code(400);
    die('Invalid file path');
}

$fullPath = $realBasePath . '/' . $relativePath;
$fullPath = realpath($fullPath);

if (!$fullPath || strpos($fullPath, $realBasePath) !== 0) {
    http_response_code(403);
    die('Access denied');
}

if (!file_exists($fullPath) || !is_file($fullPath)) {
    http_response_code(404);
    die('File not found');
}

$mimeType = mime_content_type($fullPath);
if ($mimeType !== 'application/pdf' && !preg_match('/\.pdf$/i', $fullPath)) {
    http_response_code(400);
    die('File is not a PDF');
}

$fileSize = filesize($fullPath);

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Range');
header('Access-Control-Expose-Headers: Content-Length, Content-Range');
header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="' . basename($fullPath) . '"');
header('Content-Length: ' . $fileSize);
header('Cache-Control: public, max-age=3600');
header('Pragma: public');
header('Accept-Ranges: bytes');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

if (ob_get_level()) {
    ob_end_clean();
}

readfile($fullPath);
exit;

