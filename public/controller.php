<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../core/Database.php';
require_once __DIR__ . '/../core/Auth.php';
require_once __DIR__ . '/../core/Encrypt.php';
require_once __DIR__ . '/../core/Helper.php';
require_once __DIR__ . '/secure-access.php';

$lang = require_once __DIR__ . '/../config/lang.php';

$auth = new Auth();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login_request'])) {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    header('Content-Type: application/json; charset=utf-8');

    if ($username === '' || $password === '') {
        http_response_code(400);
        echo json_encode([
            'status' => 'error',
            'message' => $lang['login']['error_empty'] ?? 'Vui lòng nhập đầy đủ thông tin.'
        ], JSON_UNESCAPED_UNICODE);
        exit();
    }

    if ($auth->loginUser($username, $password)) {
        echo json_encode([
            'status' => 'success',
            'message' => $lang['login']['success_message'] ?? 'Đăng nhập thành công!',
            'redirect' => PublicAccess::buildUrl('home')
        ], JSON_UNESCAPED_UNICODE);
        exit();
    }

    http_response_code(401);
    echo json_encode([
        'status' => 'error',
        'message' => $lang['login']['error'] ?? 'Sai thông tin đăng nhập.'
    ], JSON_UNESCAPED_UNICODE);
    exit();
}

if (isset($_GET['action'])) {
    if ($_GET['action'] === 'logout') {
        $auth->logout();
        header('Location: index.php');
        exit();
    }
}

$page = PublicAccess::getCurrentPage();
$isLoggedIn = $auth->isUserLoggedIn();

if ($page === 'login' && $isLoggedIn) {
    header('Location: ' . PublicAccess::buildUrl('home'));
    exit();
}
