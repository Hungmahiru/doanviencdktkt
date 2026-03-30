<?php

class PushNotification
{
    private static ?PDO $db = null;
    private static bool $tableChecked = false;

    private static function getDb(): PDO
    {
        if (!self::$db) {
            self::$db = Database::getInstance()->getConnection();
        }
        return self::$db;
    }

    private static function ensureTable(): void
    {
        if (self::$tableChecked) {
            return;
        }

        $sql = "
            CREATE TABLE IF NOT EXISTS push_tokens (
                id INT AUTO_INCREMENT PRIMARY KEY,
                student_id INT NULL,
                token VARCHAR(255) NOT NULL UNIQUE,
                platform VARCHAR(32) NULL,
                device_info TEXT NULL,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                last_used DATETIME NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_student (student_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ";

        self::getDb()->exec($sql);
        self::$tableChecked = true;
    }

    public static function registerToken(int $studentId, string $token, ?string $platform = null, array $deviceInfo = []): bool
    {
        $token = trim($token);
        if ($token === '') {
            return false;
        }

        self::ensureTable();

        $deviceInfoJson = !empty($deviceInfo) ? json_encode($deviceInfo, JSON_UNESCAPED_UNICODE) : null;

        $sql = "
            INSERT INTO push_tokens (student_id, token, platform, device_info, last_used, is_active)
            VALUES (:student_id, :token, :platform, :device_info, NOW(), 1)
            ON DUPLICATE KEY UPDATE
                student_id = VALUES(student_id),
                platform = VALUES(platform),
                device_info = VALUES(device_info),
                is_active = 1,
                last_used = NOW()
        ";

        $stmt = self::getDb()->prepare($sql);
        return $stmt->execute([
            ':student_id' => $studentId > 0 ? $studentId : null,
            ':token' => $token,
            ':platform' => $platform,
            ':device_info' => $deviceInfoJson,
        ]);
    }

    public static function getTokens(?array $studentIds = null): array
    {
        self::ensureTable();

        if (!empty($studentIds)) {
            $studentIds = array_filter(array_map('intval', $studentIds));
        }

        if (!empty($studentIds)) {
            $placeholders = implode(',', array_fill(0, count($studentIds), '?'));
            $stmt = self::getDb()->prepare("SELECT token FROM push_tokens WHERE is_active = 1 AND token <> '' AND student_id IN ($placeholders)");
            $stmt->execute($studentIds);
        } else {
            $stmt = self::getDb()->query("SELECT token FROM push_tokens WHERE is_active = 1 AND token <> ''");
        }

        return $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
    }

    public static function notifyAll(string $title, string $body, array $data = []): array
    {
        $tokens = self::getTokens();
        return self::sendToTokens($tokens, $title, $body, $data);
    }

    public static function notifyStudents(array $studentIds, string $title, string $body, array $data = []): array
    {
        if (empty($studentIds)) {
            return ['success' => false, 'message' => 'No recipients'];
        }

        $tokens = self::getTokens($studentIds);
        return self::sendToTokens($tokens, $title, $body, $data);
    }

    private static function sendToTokens(array $tokens, string $title, string $body, array $data = []): array
    {
        $tokens = array_values(array_unique(array_filter($tokens)));
        if (empty($tokens)) {
            return ['success' => false, 'message' => 'No tokens available'];
        }

        $chunks = array_chunk($tokens, 95);
        $results = [];
        $errors = [];

        foreach ($chunks as $chunk) {
            $messages = array_map(static function ($token) use ($title, $body, $data) {
                return [
                    'to' => $token,
                    'sound' => 'default',
                    'title' => $title,
                    'body' => $body,
                    'data' => $data,
                ];
            }, $chunk);

            $result = self::sendExpoMessages($messages, $chunk);
            $results[] = $result;
            if (!empty($result['errors'])) {
                $errors = array_merge($errors, $result['errors']);
            }
        }

        $logMessage = [
            'title' => $title,
            'body' => $body,
            'data' => $data,
            'chunks' => count($chunks),
            'token_count' => count($tokens),
            'errors' => $errors,
            'timestamp' => date('c'),
        ];
        self::log(json_encode($logMessage, JSON_UNESCAPED_UNICODE));

        return [
            'success' => empty($errors),
            'sent_batches' => count($chunks),
            'errors' => $errors,
        ];
    }

    private static function sendExpoMessages(array $messages, array $tokens): array
    {
        if (empty($messages)) {
            return ['success' => false, 'errors' => ['No messages']];
        }

        $headers = [
            'Content-Type: application/json',
            'Accept: application/json',
        ];
        if (defined('EXPO_PUSH_ACCESS_TOKEN') && EXPO_PUSH_ACCESS_TOKEN !== '') {
            $headers[] = 'Authorization: Bearer ' . EXPO_PUSH_ACCESS_TOKEN;
        }

        $ch = curl_init('https://exp.host/--/api/v2/push/send');
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($messages, JSON_UNESCAPED_UNICODE));
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);

        $responseBody = curl_exec($ch);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($curlError) {
            self::log('Expo push error: ' . $curlError);
            return ['success' => false, 'errors' => [$curlError]];
        }

        $decoded = json_decode($responseBody, true);
        if (!is_array($decoded)) {
            self::log('Invalid Expo response: ' . $responseBody);
            return ['success' => false, 'errors' => ['Invalid Expo response']];
        }

        $errors = [];
        $invalidTokens = [];
        $dataItems = $decoded['data'] ?? [];
        foreach ($dataItems as $index => $item) {
            if (($item['status'] ?? '') === 'error') {
                $error = $item['message'] ?? 'Unknown error';
                $errors[] = $error;
                $details = $item['details']['error'] ?? '';
                if (in_array($details, ['DeviceNotRegistered', 'InvalidCredentials', 'MessageTooBig'], true) && isset($tokens[$index])) {
                    $invalidTokens[] = $tokens[$index];
                }
            }
        }

        if (!empty($invalidTokens)) {
            self::disableTokens($invalidTokens);
        }

        return [
            'success' => empty($errors),
            'errors' => $errors,
            'raw' => $decoded,
        ];
    }

    public static function deactivateTokensByStudent(int $studentId, ?string $token = null): bool
    {
        if ($studentId <= 0) {
            return false;
        }

        self::ensureTable();

        if ($token !== null && $token !== '') {
            $stmt = self::getDb()->prepare("UPDATE push_tokens SET is_active = 0, last_used = NOW() WHERE student_id = ? AND token = ?");
            return $stmt->execute([$studentId, $token]);
        }

        $stmt = self::getDb()->prepare("UPDATE push_tokens SET is_active = 0, last_used = NOW() WHERE student_id = ?");
        return $stmt->execute([$studentId]);
    }

    private static function disableTokens(array $tokens): void
    {
        if (empty($tokens)) {
            return;
        }
        self::ensureTable();
        $tokens = array_values(array_unique(array_filter($tokens)));
        $placeholders = implode(',', array_fill(0, count($tokens), '?'));
        $stmt = self::getDb()->prepare("UPDATE push_tokens SET is_active = 0 WHERE token IN ($placeholders)");
        $stmt->execute($tokens);
    }

    private static function log(string $message): void
    {
        if (!defined('ROOT_PATH')) {
            return;
        }
        $logFile = ROOT_PATH . 'storage/logs/push.log';
        @file_put_contents($logFile, '[' . date('c') . '] ' . $message . PHP_EOL, FILE_APPEND);
    }
}

