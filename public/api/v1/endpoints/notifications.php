<?php

require_once ROOT_PATH . 'core/Auth.php';
require_once ROOT_PATH . 'core/PushNotification.php';

function handleNotificationsRequest(string $method, ?string $id, array $data): array
{
    switch (strtoupper($method)) {
        case 'POST':
            if ($id === 'disable' || ($data['action'] ?? '') === 'disable') {
                return disablePushToken($data);
            }
            return registerPushToken($data);

        case 'DELETE':
            return disablePushToken($data);
    }

    http_response_code(400);
    return [
        'success' => false,
        'error' => 'Invalid notifications request',
    ];
}

function registerPushToken(array $data): array
{
    $auth = new Auth();
    if (!$auth->isUserLoggedIn()) {
        http_response_code(401);
        return [
            'success' => false,
            'error' => 'Unauthorized. Please login first.',
        ];
    }

    $studentId = (int)($_SESSION['user_id'] ?? 0);
    $token = trim($data['token'] ?? '');
    $platform = isset($data['platform']) ? substr((string)$data['platform'], 0, 32) : null;
    $deviceInfo = isset($data['device_info']) && is_array($data['device_info']) ? $data['device_info'] : [];

    if ($token === '') {
        http_response_code(400);
        return [
            'success' => false,
            'error' => 'Missing device token',
        ];
    }

    $saved = PushNotification::registerToken($studentId, $token, $platform, $deviceInfo);
    if ($saved) {
        return [
            'success' => true,
            'message' => 'Push token registered',
        ];
    }

    http_response_code(500);
    return [
        'success' => false,
        'error' => 'Could not store device token',
    ];
}

function disablePushToken(array $data): array
{
    $auth = new Auth();
    if (!$auth->isUserLoggedIn()) {
        http_response_code(401);
        return [
            'success' => false,
            'error' => 'Unauthorized. Please login first.',
        ];
    }

    $studentId = (int)($_SESSION['user_id'] ?? 0);
    $token = isset($data['token']) ? trim((string)$data['token']) : null;

    $result = PushNotification::deactivateTokensByStudent($studentId, $token);
    if ($result) {
        return [
            'success' => true,
            'message' => 'Push notifications disabled',
        ];
    }

    http_response_code(500);
    return [
        'success' => false,
        'error' => 'Could not update notification preference',
    ];
}

