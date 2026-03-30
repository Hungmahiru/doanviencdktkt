<?php
require_once __DIR__ . '/../../config/config.php';

header('Content-Type: application/json');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($method, ['POST', 'GET'], true)) {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit;
}

$apiKey = $_ENV['GEMINI_API_KEY'] ?? '';
if ($apiKey === '') {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Missing API key']);
    exit;
}

$promptSource = $method === 'POST' ? $_POST : $_GET;
$prompt = trim($promptSource['prompt'] ?? '');
if ($prompt === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Missing prompt']);
    exit;
}

$parts = [['text' => $prompt]];

if (!empty($_FILES['image']) && $_FILES['image']['error'] === 0) {
    $mime = mime_content_type($_FILES['image']['tmp_name']);
    $data = base64_encode(file_get_contents($_FILES['image']['tmp_name']));
    if ($data !== false) {
        $parts[] = ['inline_data' => ['mime_type' => $mime, 'data' => $data]];
    }
}

$payload = ['contents' => [['parts' => $parts]]];

$model = trim($_ENV['GEMINI_MODEL'] ?? '');
if ($model === '') {
    $model = 'gemini-1.5-flash';
}
$baseUrlRaw = trim($_ENV['GEMINI_BASE_URL'] ?? '');
$baseUrl = rtrim($baseUrlRaw !== '' ? $baseUrlRaw : 'https://generativelanguage.googleapis.com/v1', '/');
$endpoint = $baseUrl . '/models/' . rawurlencode($model) . ':generateContent?key=' . urlencode($apiKey);

$ch = curl_init($endpoint);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlErr = curl_error($ch);
curl_close($ch);

if ($response === false) {
    http_response_code(500);
    error_log('Gemini request failed: ' . $curlErr);
    echo json_encode(['success' => false, 'error' => 'Không thể kết nối tới Gemini.']);
    exit;
}

$data = json_decode($response, true);
if ($data === null && json_last_error() !== JSON_ERROR_NONE) {
    http_response_code(500);
    error_log('Gemini JSON decode error: ' . json_last_error_msg() . ' | Response: ' . $response);
    echo json_encode(['success' => false, 'error' => 'Phản hồi không hợp lệ từ Gemini.']);
    exit;
}

if ($httpCode >= 400) {
    $message = $data['error']['message'] ?? 'Request failed';
    http_response_code(500);
    error_log('Gemini HTTP error ' . $httpCode . ': ' . $message);
    echo json_encode(['success' => false, 'error' => $message]);
    exit;
}

$text = '';
if (!empty($data['candidates'][0]['content']['parts'])) {
    foreach ($data['candidates'][0]['content']['parts'] as $part) {
        if (!empty($part['text'])) {
            $text .= $part['text'];
        }
    }
}

$text = trim($text);
if ($text === '') {
    http_response_code(500);
    error_log('Gemini empty content: ' . $response);
    echo json_encode(['success' => false, 'error' => 'Gemini không trả về nội dung.']);
    exit;
}

echo json_encode(['success' => true, 'text' => $text]);

