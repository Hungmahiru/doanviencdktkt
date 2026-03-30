<?php
// Polyfill cho mime_content_type() nếu không tồn tại (cần cho PhpSpreadsheet)
// Phải định nghĩa TRƯỚC khi autoload PhpSpreadsheet
if (!function_exists('mime_content_type')) {
    function mime_content_type($filename) {
        if (!is_file($filename)) {
            return false;
        }
        // Kiểm tra xem class finfo có tồn tại không (cần extension fileinfo)
        if (class_exists('finfo') && function_exists('finfo_open') && function_exists('finfo_file')) {
            try {
                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                if ($finfo !== false) {
                    $mime = finfo_file($finfo, $filename);
                    finfo_close($finfo);
                    if ($mime !== false && $mime !== '') {
                        return $mime;
                    }
                }
            } catch (\Throwable $e) {
                // Fallback nếu finfo fail
            }
        }
        // Fallback: dựa vào extension
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        $mimeTypes = [
            'csv' => 'text/csv',
            'xls' => 'application/vnd.ms-excel',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'pdf' => 'application/pdf',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
        ];
        return $mimeTypes[$ext] ?? 'application/octet-stream';
    }
}

if (file_exists(__DIR__ . '/../.env')) {
    $env = parse_ini_file(__DIR__ . '/../.env');
    foreach ($env as $key => $value) {
        $_ENV[$key] = $value;
    }
}

define('DB_HOST', $_ENV['DB_HOST'] ?? 'localhost');
define('DB_NAME', $_ENV['DB_NAME'] ?? 'cdktkt_cdktkt');
define('DB_USER', $_ENV['DB_USER'] ?? 'cdktkt_cdktkt');
define('DB_PASS', $_ENV['DB_PASS'] ?? 'cdktkt_cdktkt');
define('DB_CHARSET', $_ENV['DB_CHARSET'] ?? 'utf8mb4');

$defaultHost = $_SERVER['HTTP_HOST'] ?? 'localhost';
$isHttps = (
    (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
    || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')
);
$scheme = $isHttps ? 'https' : 'http';

// Auto-detect base path when the project is hosted under a subdirectory (e.g., /CDKTKT)
$detectedPath = '/';
$scriptName = $_SERVER['SCRIPT_NAME'] ?? '/';
$scriptDir = rtrim(str_replace('\\', '/', dirname($scriptName)), '/');
if ($scriptDir !== '' && $scriptDir !== '/' && $scriptDir !== '\\') {
    // Normalize and attempt to cut at known top-level app directories
    $lowerDir = strtolower($scriptDir);
    $cutPositions = [];
    foreach (['/admin', '/public', '/api', '/index.php'] as $marker) {
        $pos = strpos($lowerDir, $marker);
        if ($pos !== false) {
            $cutPositions[] = $pos;
        }
    }
    if (!empty($cutPositions)) {
        $minPos = min($cutPositions);
        $detectedPath = substr($scriptDir, 0, $minPos);
        if ($detectedPath === '') {
            $detectedPath = '/';
        }
    } else {
        $detectedPath = $scriptDir;
    }
}
// Ensure it starts with a single slash and has no trailing slash
$detectedPath = '/' . trim($detectedPath, '/');
if ($detectedPath === '//') {
    $detectedPath = '/';
}

$baseUrlFromEnv = $_ENV['BASE_URL'] ?? null;
$baseUrl = $baseUrlFromEnv ? rtrim($baseUrlFromEnv, '/') : ($scheme . '://' . $defaultHost . rtrim($detectedPath, '/'));
define('BASE_URL', rtrim($baseUrl, '/'));
define('ROOT_PATH', dirname(__DIR__) . '/');
define('UPLOAD_PATH', ROOT_PATH . 'public/uploads/');
define('MAX_UPLOAD_SIZE', $_ENV['MAX_UPLOAD_SIZE'] ?? 10485760);
define('EXPO_PUSH_ACCESS_TOKEN', $_ENV['EXPO_PUSH_ACCESS_TOKEN'] ?? '');

date_default_timezone_set($_ENV['TIMEZONE'] ?? 'Asia/Ho_Chi_Minh');

ini_set('session.gc_maxlifetime', $_ENV['SESSION_LIFETIME'] ?? 7200);

$authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? null;
if (!$authHeader && function_exists('getallheaders')) {
    $headers = getallheaders();
    foreach ($headers as $key => $value) {
        if (strcasecmp($key, 'Authorization') === 0) {
            $authHeader = $value;
            break;
        }
    }
}

$incomingSessionId = null;
if ($authHeader && preg_match('/Bearer\\s+([A-Za-z0-9,-]+)/', $authHeader, $matches)) {
    $incomingSessionId = $matches[1];
}

if (!$incomingSessionId && !empty($_SERVER['HTTP_X_SESSION_TOKEN'])) {
    $incomingSessionId = preg_replace('/[^A-Za-z0-9,-]/', '', $_SERVER['HTTP_X_SESSION_TOKEN']);
}

if (!$incomingSessionId && !empty($_GET['session_token'])) {
    $incomingSessionId = preg_replace('/[^A-Za-z0-9,-]/', '', $_GET['session_token']);
}

if ($incomingSessionId) {
    session_id($incomingSessionId);
}

session_start();

error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', ROOT_PATH . 'storage/logs/php_errors.log');

