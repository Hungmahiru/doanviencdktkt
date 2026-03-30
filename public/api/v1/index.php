<?php
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../core/Database.php';
require_once __DIR__ . '/../../secure-access.php';

header('Content-Type: application/json; charset=utf-8');

$defaultOrigin = 'http://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
$origin = $_SERVER['HTTP_ORIGIN'] ?? $defaultOrigin;
header("Access-Control-Allow-Origin: {$origin}");
header('Vary: Origin');
header('Access-Control-Allow-Credentials: true');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With, X-Session-Token');
header('Access-Control-Expose-Headers: X-Session-Token');
header('Access-Control-Max-Age: 86400');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    if (isset($_SERVER['HTTP_ACCESS_CONTROL_REQUEST_METHOD'])) {
        header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
    }
    if (isset($_SERVER['HTTP_ACCESS_CONTROL_REQUEST_HEADERS'])) {
        header("Access-Control-Allow-Headers: {$_SERVER['HTTP_ACCESS_CONTROL_REQUEST_HEADERS']}");
    }
    http_response_code(200);
    exit;
}

if (defined('ROOT_PATH')) {
    $debugFile = ROOT_PATH . 'storage/logs/api-debug.log';
    $debugInfo = [
        'timestamp' => date('c'),
        'method' => $_SERVER['REQUEST_METHOD'] ?? 'UNKNOWN',
        'uri' => $_SERVER['REQUEST_URI'] ?? '',
        'path_info' => $_SERVER['PATH_INFO'] ?? '',
        'query_string' => $_SERVER['QUERY_STRING'] ?? '',
        'headers' => getallheaders(),
        'body' => file_get_contents('php://input')
    ];
    @file_put_contents($debugFile, json_encode($debugInfo, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL . PHP_EOL, FILE_APPEND);
}

$requestUri = $_SERVER['REQUEST_URI'] ?? '';
$requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$pathInfo = parse_url($requestUri, PHP_URL_PATH);
$queryString = $_SERVER['QUERY_STRING'] ?? '';

$possibleBasePaths = [
    '/CDKTKT/public/api/v1',
    '/public/api/v1',
    '/api/v1'
];

$pathInfo = trim($pathInfo, '/');
foreach ($possibleBasePaths as $basePath) {
    $basePathTrimmed = trim($basePath, '/');
    if (strpos($pathInfo, $basePathTrimmed) === 0) {
        $pathInfo = substr($pathInfo, strlen($basePathTrimmed));
        break;
    }
}
$pathInfo = trim($pathInfo, '/');

if (strpos($pathInfo, 'index.php') === 0) {
    $pathInfo = substr($pathInfo, strlen('index.php'));
}
$pathInfo = trim($pathInfo, '/');

$segments = $pathInfo !== '' ? explode('/', $pathInfo) : [];
$resource = $segments[0] ?? '';
$id = $segments[1] ?? null;

if (defined('ROOT_PATH')) {
    $debugFile = ROOT_PATH . 'storage/logs/api-debug.log';
    $routeDebug = [
        'parsed_path' => $pathInfo,
        'segments' => $segments,
        'resource' => $resource,
        'id' => $id,
        'method' => $requestMethod
    ];
    @file_put_contents($debugFile, "ROUTE DEBUG:\n" . json_encode($routeDebug, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL . PHP_EOL, FILE_APPEND);
}

$rawBody = file_get_contents('php://input');
$requestData = [];
if ($rawBody !== '') {
    $decoded = json_decode($rawBody, true);
    if (json_last_error() === JSON_ERROR_NONE) {
        $requestData = $decoded;
    }
}

// Route to appropriate handler
$response = null;

try {
    // Debug: Log what resource we're trying to route
    if (defined('ROOT_PATH')) {
        $debugFile = ROOT_PATH . 'storage/logs/api-debug.log';
        @file_put_contents($debugFile, "ROUTING TO RESOURCE: '{$resource}'\n", FILE_APPEND);
    }
    
    switch ($resource) {
        case 'news':
            require_once __DIR__ . '/endpoints/news.php';
            $response = handleNewsRequest($requestMethod, $id, $requestData);
            break;
            
        case 'activities':
            require_once __DIR__ . '/endpoints/activities.php';
            $response = handleActivitiesRequest($requestMethod, $id, $requestData);
            break;
            
        case 'documents':
            require_once __DIR__ . '/endpoints/documents.php';
            $response = handleDocumentsRequest($requestMethod, $id, $requestData);
            break;
            
        case 'students':
            require_once __DIR__ . '/endpoints/students.php';
            $response = handleStudentsRequest($requestMethod, $id, $requestData);
            break;
            
        case 'training-scores':
        case 'diem':
            require_once __DIR__ . '/endpoints/training-scores.php';
            $response = handleTrainingScoresRequest($requestMethod, $id, $requestData);
            break;
            
        case 'rewards':
        case 'khenthuong':
            require_once __DIR__ . '/endpoints/rewards.php';
            $response = handleRewardsRequest($requestMethod, $id, $requestData);
            break;
            
        case 'executive-committee':
        case 'banch':
        case 'bch':
            require_once __DIR__ . '/endpoints/executive-committee.php';
            $response = handleExecutiveCommitteeRequest($requestMethod, $id, $requestData);
            break;
            
        case 'membership-fees':
        case 'doanphi':
            require_once __DIR__ . '/endpoints/membership-fees.php';
            $response = handleMembershipFeesRequest($requestMethod, $id, $requestData);
            break;

        case 'notifications':
            require_once __DIR__ . '/endpoints/notifications.php';
            $response = handleNotificationsRequest($requestMethod, $id, $requestData);
            break;
            
        case 'chatbot':
            require_once __DIR__ . '/endpoints/chatbot.php';
            $response = handleChatbotRequest($requestMethod, $id, $requestData);
            break;
            
        case 'auth':
            try {
                require_once __DIR__ . '/endpoints/auth.php';
                $response = handleAuthRequest($requestMethod, $id, $requestData);
            } catch (Exception $e) {
                if (defined('ROOT_PATH')) {
                    $debugFile = ROOT_PATH . 'storage/logs/api-debug.log';
                    @file_put_contents($debugFile, "AUTH ERROR: " . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n\n", FILE_APPEND);
                }
                http_response_code(500);
                $response = [
                    'success' => false,
                    'error' => 'Internal server error',
                    'message' => $e->getMessage()
                ];
            }
            break;
            
        case '':
        case 'index':
            $response = [
                'success' => true,
                'message' => 'CDKTKT API v1',
                'version' => '1.0.0',
                'endpoints' => [
                    'POST /api/v1/auth' => 'Đăng nhập/Đăng xuất/Kiểm tra (action: login/logout/check)',
                    'GET /api/v1/news' => 'Lấy danh sách tin tức',
                    'GET /api/v1/news/{id}' => 'Lấy chi tiết tin tức',
                    'GET /api/v1/activities' => 'Lấy danh sách hoạt động',
                    'GET /api/v1/activities/{id}' => 'Lấy chi tiết hoạt động',
                    'GET /api/v1/documents' => 'Lấy danh sách tài liệu',
                    'GET /api/v1/documents/{id}' => 'Lấy chi tiết tài liệu',
                    'GET /api/v1/students/{code}' => 'Tra cứu sinh viên',
                    'GET /api/v1/training-scores' => 'Lấy điểm rèn luyện (cần đăng nhập)',
                    'GET /api/v1/rewards' => 'Lấy danh sách khen thưởng/kỷ luật (cần đăng nhập)',
                    'GET /api/v1/rewards/{id}' => 'Lấy chi tiết khen thưởng/kỷ luật (cần đăng nhập)',
                    'GET /api/v1/executive-committee' => 'Lấy danh sách Ban Chấp hành',
                    'GET /api/v1/executive-committee/{id}' => 'Lấy chi tiết thành viên Ban Chấp hành',
                    'GET /api/v1/membership-fees' => 'Lấy danh sách đoàn phí (cần đăng nhập)',
                    'POST /api/v1/chatbot' => 'Gửi câu hỏi đến chatbot'
                ]
            ];
            break;
            
        default:
            http_response_code(404);
            $response = [
                'success' => false,
                'error' => 'Endpoint not found',
                'resource' => $resource
            ];
            break;
    }
} catch (Throwable $e) {
    http_response_code(500);
    error_log('API v1 error: ' . $e->getMessage());
    $response = [
        'success' => false,
        'error' => 'Internal server error',
        'message' => $e->getMessage()
    ];
}

if (defined('ROOT_PATH')) {
    $debugFile = ROOT_PATH . 'storage/logs/api-debug.log';
    $responseDebug = [
        'response' => $response,
        'http_code' => http_response_code()
    ];
    @file_put_contents($debugFile, "RESPONSE:\n" . json_encode($responseDebug, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n\n", FILE_APPEND);
}

if ($response !== null) {
    echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
}

