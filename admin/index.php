<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../core/Database.php';
require_once __DIR__ . '/../core/Auth.php';
require_once __DIR__ . '/../core/Encrypt.php';
require_once __DIR__ . '/../core/Helper.php';
require_once __DIR__ . '/secure-access.php';

$lang = require_once __DIR__ . '/../config/lang_admin.php';

$requestHash = $_GET['hash'] ?? '';
$hashEnabled = SecureAccess::isHashEnabled();
$adminHash = SecureAccess::getAdminHash();

if ($hashEnabled) {
    if ($requestHash === '') {
        header('Location: ' . BASE_URL);
        exit();
    }
    if ($requestHash !== $adminHash) {
        http_response_code(404);
        die('404 Not Found');
    }
} else {
    if ($requestHash !== '') {
        header('Location: ' . SecureAccess::getAdminBaseUrl());
        exit();
    }
}

$auth = new Auth();

if ($auth->isAdminLoggedIn()) {
    header('Location: ' . SecureAccess::buildUrl('dashboard.php'));
    exit();
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = Helper::sanitize($_POST['username']);
    $password = $_POST['password'];
    
    if ($auth->loginAdmin($username, $password)) {
        header('Location: ' . SecureAccess::buildUrl('dashboard.php'));
        exit();
    } else {
        $error = $lang['login']['error'];
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <base href="<?= SecureAccess::getAdminBaseUrl() ?>">
    <title><?= $lang['login']['title'] ?></title>
    <link rel="stylesheet" href="<?= SecureAccess::buildUrl('css/admin.css') ?>">
    <link rel="stylesheet" href="<?= SecureAccess::buildUrl('css/login.css') ?>">
</head>
<body class="login-page">
    <div class="background-animation">
        <div class="circle circle-1"></div>
        <div class="circle circle-2"></div>
        <div class="circle circle-3"></div>
        <div class="circle circle-4"></div>
        <div class="circle circle-5"></div>
    </div>

    <div class="login-wrapper">
        <div class="login-card">
            <div class="login-logo">
                <div class="logo-circle">
                    <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M12 2L2 7l10 5 10-5-10-5z"></path>
                        <path d="M2 17l10 5 10-5"></path>
                        <path d="M2 12l10 5 10-5"></path>
                    </svg>
                </div>
            </div>

            <div class="login-header">
                <h1><?= $lang['login']['title'] ?></h1>
                <p><?= $lang['login']['subtitle'] ?></p>
            </div>
            
            <?php if ($error): ?>
                <div class="alert alert-error">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="12" cy="12" r="10"></circle>
                        <line x1="12" y1="8" x2="12" y2="12"></line>
                        <line x1="12" y1="16" x2="12.01" y2="16"></line>
                    </svg>
                    <span><?= htmlspecialchars($error) ?></span>
                </div>
            <?php endif; ?>
            
            <form method="POST" action="" class="login-form" id="loginForm">
                <div class="form-group">
                    <label for="username">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                            <circle cx="12" cy="7" r="4"></circle>
                        </svg>
                        <?= $lang['login']['username'] ?>
                    </label>
                    <div class="input-wrapper">
                        <input type="text" id="username" name="username" required autocomplete="username">
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="password">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
                            <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                        </svg>
                        <?= $lang['login']['password'] ?>
                    </label>
                    <div class="input-wrapper password-wrapper">
                        <input type="password" id="password" name="password" required autocomplete="current-password">
                        <button type="button" class="toggle-password" onclick="togglePassword()">
                            <svg class="eye-open" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                <circle cx="12" cy="12" r="3"></circle>
                            </svg>
                            <svg class="eye-closed" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="display: none;">
                                <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"></path>
                                <line x1="1" y1="1" x2="23" y2="23"></line>
                            </svg>
                        </button>
                    </div>
                </div>
                
                <button type="submit" class="btn-submit" id="submitBtn">
                    <span class="btn-text"><?= $lang['login']['submit'] ?></span>
                    <span class="btn-loader" style="display: none;">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="12" cy="12" r="10"></circle>
                        </svg>
                    </span>
                    <svg class="btn-arrow" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <line x1="5" y1="12" x2="19" y2="12"></line>
                        <polyline points="12 5 19 12 12 19"></polyline>
                    </svg>
                </button>
            </form>

            <div class="login-footer">
                <p>Powered by CDKTKT</p>
            </div>
        </div>
    </div>
    
    <script src="<?= SecureAccess::buildUrl('js/admin.js') ?>"></script>
    <script src="<?= SecureAccess::buildUrl('js/login.js') ?>"></script>
</body>
</html>
