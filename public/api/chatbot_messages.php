<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../../core/Auth.php';
require_once __DIR__ . '/../secure-access.php';

header('Content-Type: application/json; charset=utf-8');

$auth = new Auth();
$isLoggedIn = $auth->isUserLoggedIn();
$userId = $isLoggedIn ? (int)($_SESSION['user_id'] ?? 0) : 0;

if (!$isLoggedIn || $userId <= 0) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Cần đăng nhập']);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    $db = Database::getInstance()->getConnection();
    
    if ($method === 'GET') {
        $stmt = $db->prepare("SELECT message, response, created_at FROM chatbot_logs WHERE user_id = ? ORDER BY created_at ASC LIMIT 100");
        $stmt->execute([$userId]);
        $messages = $stmt->fetchAll();
        
        $conversation = [];
        foreach ($messages as $msg) {
            $conversation[] = [
                'sender' => 'user',
                'text' => $msg['message'] ?? ''
            ];
            $conversation[] = [
                'sender' => 'bot',
                'text' => $msg['response'] ?? ''
            ];
        }
        
        echo json_encode([
            'success' => true,
            'conversation' => $conversation
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    
    if ($method === 'POST') {
        $rawBody = file_get_contents('php://input');
        $payload = json_decode($rawBody, true);
        
        if (!is_array($payload)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Invalid payload']);
            exit;
        }
        
        $message = trim($payload['message'] ?? '');
        $response = trim($payload['response'] ?? '');
        
        if ($message === '' || $response === '') {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Missing message or response']);
            exit;
        }
        
        $stmt = $db->prepare("INSERT INTO chatbot_logs (user_id, message, response) VALUES (?, ?, ?)");
        $stmt->execute([$userId, $message, $response]);
        
        echo json_encode(['success' => true]);
        exit;
    }
    
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
} catch (Exception $e) {
    http_response_code(500);
    error_log('chatbot_messages error: ' . $e->getMessage());
    echo json_encode(['success' => false, 'error' => 'Server error']);
}

