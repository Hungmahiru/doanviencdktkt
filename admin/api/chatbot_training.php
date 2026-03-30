<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../../core/Auth.php';
require_once __DIR__ . '/../../core/Helper.php';
require_once __DIR__ . '/../secure-access.php';

$auth = new Auth();
$auth->requireAdmin();

header('Content-Type: application/json; charset=UTF-8');

$storageDir = ROOT_PATH . 'storage/chatbot/';
$storageFile = $storageDir . 'training.json';

if (!is_dir($storageDir)) {
    @mkdir($storageDir, 0755, true);
}

if (!is_file($storageFile)) {
    file_put_contents($storageFile, json_encode([], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
}

/**
 * @return array<int,array<string,mixed>>
 */
function loadTrainingData(string $path): array
{
    if (!is_file($path)) {
        return [];
    }

    $content = file_get_contents($path);
    if ($content === false || $content === '') {
        return [];
    }

    $decoded = json_decode($content, true);
    if (!is_array($decoded)) {
        return [];
    }

    return array_values(array_filter($decoded, function ($item) {
        return is_array($item)
            && isset($item['id'], $item['response'])
            && is_string($item['id'])
            && trim($item['id']) !== ''
            && is_string($item['response'])
            && trim($item['response']) !== '';
    }));
}

/**
 * @param array<int,array<string,mixed>> $data
 */
function saveTrainingData(string $path, array $data): bool
{
    $handle = fopen($path, 'c+');
    if ($handle === false) {
        return false;
    }

    try {
        if (!flock($handle, LOCK_EX)) {
            fclose($handle);
            return false;
        }

        $encoded = json_encode(array_values($data), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if ($encoded === false) {
            flock($handle, LOCK_UN);
            fclose($handle);
            return false;
        }

        ftruncate($handle, 0);
        rewind($handle);
        $written = fwrite($handle, $encoded);
        fflush($handle);
        flock($handle, LOCK_UN);
        fclose($handle);

        return $written !== false;
    } catch (Throwable $e) {
        try {
            flock($handle, LOCK_UN);
        } catch (Throwable $inner) {
        }
        fclose($handle);
        error_log('chatbot_training save failed: ' . $e->getMessage());
        return false;
    }
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $data = loadTrainingData($storageFile);
    echo json_encode([
        'success' => true,
        'data' => $data,
    ], JSON_UNESCAPED_UNICODE);
    exit();
}

$action = $_POST['action'] ?? '';

try {
    $data = loadTrainingData($storageFile);

    if ($action === 'delete') {
        $id = trim($_POST['id'] ?? '');
        if ($id === '') {
            echo json_encode(['success' => false, 'message' => 'Thiếu mã huấn luyện.']);
            exit();
        }

        $filtered = array_values(array_filter($data, function ($item) use ($id) {
            return isset($item['id']) && $item['id'] !== $id;
        }));

        if (count($filtered) === count($data)) {
            echo json_encode(['success' => false, 'message' => 'Không tìm thấy mẫu huấn luyện.']);
            exit();
        }

        if (!saveTrainingData($storageFile, $filtered)) {
            echo json_encode(['success' => false, 'message' => 'Không thể xóa dữ liệu huấn luyện.']);
            exit();
        }

        echo json_encode(['success' => true]);
        exit();
    }

    if ($action === 'add') {
        $question = trim($_POST['question'] ?? '');
        $keywordsInput = trim($_POST['keywords'] ?? '');
        $response = trim($_POST['response'] ?? '');

        if ($response === '') {
            echo json_encode(['success' => false, 'message' => 'Vui lòng nhập câu trả lời.']);
            exit();
        }

        $keywords = array_values(array_filter(array_map(function ($keyword) {
            return mb_strtolower(trim($keyword), 'UTF-8');
        }, explode(',', $keywordsInput)), function ($value) {
            return $value !== '';
        }));

        if ($question === '' && empty($keywords)) {
            echo json_encode(['success' => false, 'message' => 'Hãy nhập ví dụ câu hỏi hoặc ít nhất một từ khóa.']);
            exit();
        }

        $entry = [
            'id' => str_replace('.', '', uniqid('kb_', true)),
            'question' => $question,
            'keywords' => $keywords,
            'response' => $response,
            'created_at' => date('c'),
        ];

        $data[] = $entry;

        if (!saveTrainingData($storageFile, $data)) {
            echo json_encode(['success' => false, 'message' => 'Không thể lưu dữ liệu huấn luyện.']);
            exit();
        }

        echo json_encode(['success' => true, 'data' => $entry]);
        exit();
    }

    echo json_encode(['success' => false, 'message' => 'Action không hợp lệ.']);
} catch (Throwable $e) {
    error_log('chatbot_training error: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Đã xảy ra lỗi máy chủ.']);
}


