<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/secure-access.php';

$hashEnabled = SecureAccess::isHashEnabled();
$validHash = SecureAccess::getAdminHash();
$requestHash = $_GET['hash'] ?? '';

if ($hashEnabled) {
    if ($requestHash === '') {
        header('Location: ' . BASE_URL);
        exit();
    }

    if ($requestHash !== $validHash) {
        http_response_code(404);
        die('404 Not Found');
    }
} else {
    if ($requestHash !== '') {
        $params = $_GET;
        unset($params['hash']);
        $query = http_build_query($params);
        $target = SecureAccess::getAdminBaseUrl() . 'dashboard.php';
        if (!empty($query)) {
            $target .= '?' . $query;
        }
        header('Location: ' . $target);
        exit();
    }
}

require_once 'controller.php';
require_once 'templates/layout.php';
