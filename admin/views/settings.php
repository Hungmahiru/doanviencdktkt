<?php
require_once __DIR__ . '/../../core/Settings.php';

$db = Database::getInstance()->getConnection();
$errors = [];
$success = null;

$timezones = [
    'Asia/Ho_Chi_Minh' => 'Asia/Ho_Chi_Minh (GMT+7)',
    'Asia/Bangkok' => 'Asia/Bangkok (GMT+7)',
    'Asia/Singapore' => 'Asia/Singapore (GMT+8)',
    'Asia/Tokyo' => 'Asia/Tokyo (GMT+9)',
    'Europe/London' => 'Europe/London (GMT+0)',
    'UTC' => 'UTC'
];

$generalDefaults = [
    'site_name' => 'CDKTKT Admin',
    'site_description' => 'Hệ thống quản lý đoàn viên',
    'site_icon' => ''
];
$generalSettings = Settings::getMultiple(array_keys($generalDefaults), $generalDefaults);
$siteNameSetting = $generalSettings['site_name'] ?? $generalDefaults['site_name'];
$siteDescriptionSetting = $generalSettings['site_description'] ?? $generalDefaults['site_description'];
$siteIconSetting = $generalSettings['site_icon'] ?? '';

$uiDefaults = [
    'ui_primary_color' => '#2563eb',
    'ui_background_color' => '#f8fafc',
    'ui_card_background' => '#ffffff',
    'ui_sidebar_background' => '#ffffff',
    'ui_theme_mode' => 'light',
];
$uiSettings = Settings::getMultiple(array_keys($uiDefaults), $uiDefaults);
$uiPrimaryColor = $uiSettings['ui_primary_color'] ?? $uiDefaults['ui_primary_color'];
$uiBackgroundColor = $uiSettings['ui_background_color'] ?? $uiDefaults['ui_background_color'];
$uiCardBackground = $uiSettings['ui_card_background'] ?? $uiDefaults['ui_card_background'];
$uiSidebarBackground = $uiSettings['ui_sidebar_background'] ?? $uiDefaults['ui_sidebar_background'];
$uiThemeMode = $uiSettings['ui_theme_mode'] ?? $uiDefaults['ui_theme_mode'];

$timezoneSetting = $_ENV['TIMEZONE'] ?? 'Asia/Ho_Chi_Minh';
$hashEnabled = SecureAccess::isHashEnabled();
$adminRouteHash = $hashEnabled ? SecureAccess::getAdminHash() : '';
$sessionLifetime = $_ENV['SESSION_LIFETIME'] ?? 7200;
$geminiKey = $_ENV['GEMINI_API_KEY'] ?? '';
$geminiModel = $_ENV['GEMINI_MODEL'] ?? 'gemini-pro';
$geminiEndpoint = $_ENV['GEMINI_BASE_URL'] ?? '';
$geminiUnlocked = isset($_SESSION['gemini_unlocked']) && $_SESSION['gemini_unlocked'] === true;

$sanitizeColor = function ($value, $fallback) {
    $value = trim($value);
    return preg_match('/^#([0-9a-f]{3}){1,2}$/i', $value) ? $value : $fallback;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['save_general'])) {
        $siteNameInput = Helper::sanitize($_POST['site_name'] ?? '');
        $siteDescriptionInput = Helper::sanitize($_POST['site_description'] ?? '');
        $timezoneInput = $_POST['timezone'] ?? $timezoneSetting;

        $settingsToSave = [
            'site_name' => $siteNameInput !== '' ? $siteNameInput : $generalDefaults['site_name'],
            'site_description' => $siteDescriptionInput
        ];

        if (!empty($_POST['remove_icon']) && $siteIconSetting) {
            Helper::deleteUpload($siteIconSetting);
            $settingsToSave['site_icon'] = '';
            $siteIconSetting = '';
        }

        if (isset($_FILES['site_icon']) && $_FILES['site_icon']['error'] === 0) {
            $upload = Helper::uploadFile($_FILES['site_icon'], UPLOAD_PATH, ['png', 'jpg', 'jpeg', 'ico', 'svg']);
            if ($upload['success']) {
                if ($siteIconSetting) {
                    Helper::deleteUpload($siteIconSetting);
                }
                $settingsToSave['site_icon'] = $upload['filename'];
                $siteIconSetting = $upload['filename'];
            } else {
                $errors[] = $upload['message'] ?? $lang['settings']['error'];
            }
        }

        Settings::setMultiple($settingsToSave);
        $generalSettings = Settings::getMultiple(array_keys($generalDefaults), $generalDefaults);
        $siteNameSetting = $generalSettings['site_name'];
        $siteDescriptionSetting = $generalSettings['site_description'];
        $siteIconSetting = $generalSettings['site_icon'];

        if (!Helper::updateEnv('TIMEZONE', $timezoneInput)) {
            $errors[] = $lang['settings']['error'];
        } else {
            $timezoneSetting = $timezoneInput;
            date_default_timezone_set($timezoneInput);
        }

        if (empty($errors)) {
            $success = $lang['settings']['success'];
        }
    }

    if (isset($_POST['save_ui'])) {
        $primaryInput = $sanitizeColor($_POST['primary_color'] ?? $uiPrimaryColor, $uiPrimaryColor);
        $backgroundInput = $sanitizeColor($_POST['background_color'] ?? $uiBackgroundColor, $uiBackgroundColor);
        $cardInput = $sanitizeColor($_POST['card_color'] ?? $uiCardBackground, $uiCardBackground);
        $sidebarInput = $sanitizeColor($_POST['sidebar_color'] ?? $uiSidebarBackground, $uiSidebarBackground);
        $themeModeInput = in_array($_POST['theme_mode'] ?? 'light', ['light', 'dark'], true) ? $_POST['theme_mode'] : 'light';

        Settings::setMultiple([
            'ui_primary_color' => $primaryInput,
            'ui_background_color' => $backgroundInput,
            'ui_card_background' => $cardInput,
            'ui_sidebar_background' => $sidebarInput,
            'ui_theme_mode' => $themeModeInput
        ]);

        $uiSettings = Settings::getMultiple(array_keys($uiDefaults), $uiDefaults);
        $uiPrimaryColor = $uiSettings['ui_primary_color'];
        $uiBackgroundColor = $uiSettings['ui_background_color'];
        $uiCardBackground = $uiSettings['ui_card_background'];
        $uiSidebarBackground = $uiSettings['ui_sidebar_background'];
        $uiThemeMode = $uiSettings['ui_theme_mode'];

        $success = $lang['settings']['success'];
    }

    if (isset($_POST['unlock_gemini'])) {
        $passwordInput = $_POST['admin_password'] ?? '';
        $adminId = $_SESSION['admin_id'] ?? 0;
        if ($adminId > 0 && $passwordInput !== '') {
            $stmt = $db->prepare("SELECT passwords FROM admin WHERE id = ? LIMIT 1");
            $stmt->execute([$adminId]);
            $adminRow = $stmt->fetch();
            if ($adminRow && password_verify($passwordInput, $adminRow['passwords'])) {
                $_SESSION['gemini_unlocked'] = true;
                $geminiUnlocked = true;
                $success = $lang['settings']['gemini_unlock_success'] ?? $lang['settings']['success'];
            } else {
                $errors[] = $lang['settings']['gemini_unlock_failed'] ?? $lang['settings']['error'];
            }
        } else {
            $errors[] = $lang['settings']['gemini_unlock_failed'] ?? $lang['settings']['error'];
        }
    }

    if (isset($_POST['lock_gemini'])) {
        unset($_SESSION['gemini_unlocked']);
        $geminiUnlocked = false;
        $success = $lang['settings']['gemini_lock_success'] ?? $lang['settings']['success'];
    }

    if (isset($_POST['save_email'])) {
        $stmt = $db->prepare("SELECT id FROM email_config LIMIT 1");
        $stmt->execute();
        $existing = $stmt->fetch();

        $data = [
            'smtp_host' => Helper::sanitize($_POST['smtp_host'] ?? ''),
            'smtp_port' => (int)($_POST['smtp_port'] ?? 587),
            'smtp_username' => Helper::sanitize($_POST['smtp_username'] ?? ''),
            'smtp_password' => Helper::sanitize($_POST['smtp_password'] ?? ''),
            'from_email' => Helper::sanitize($_POST['from_email'] ?? ''),
            'from_name' => Helper::sanitize($_POST['from_name'] ?? '')
        ];

        if ($existing) {
            $fields = [];
            foreach (array_keys($data) as $key) {
                $fields[] = "{$key} = ?";
            }
            $sql = "UPDATE email_config SET " . implode(', ', $fields) . " WHERE id = ?";
            $updateStmt = $db->prepare($sql);
            $updateStmt->execute(array_merge(array_values($data), [$existing['id']]));
        } else {
            $keys = array_keys($data);
            $fields = implode(', ', $keys);
            $placeholders = implode(', ', array_fill(0, count($keys), '?'));
            $sql = "INSERT INTO email_config ({$fields}) VALUES ({$placeholders})";
            $insertStmt = $db->prepare($sql);
            $insertStmt->execute(array_values($data));
        }

        $emailConfig = $data;
        $envUpdates = [
            'SMTP_HOST' => $data['smtp_host'],
            'SMTP_PORT' => $data['smtp_port'],
            'SMTP_USERNAME' => $data['smtp_username'],
            'SMTP_PASSWORD' => $data['smtp_password'],
            'SMTP_SECURE' => $_ENV['SMTP_SECURE'] ?? 'tls',
            'FROM_EMAIL' => $data['from_email'],
            'FROM_NAME' => $data['from_name']
        ];

        $envOk = true;
        foreach ($envUpdates as $key => $value) {
            if (!Helper::updateEnv($key, $value)) {
                $envOk = false;
            }
        }

        if (!$envOk) {
            $errors[] = $lang['settings']['error_env_write'] ?? $lang['settings']['error'];
        }

        if ($envOk) {
            $success = $lang['settings']['success'];
        }
    }

    if (isset($_POST['save_security'])) {
        $previousRoute = $adminRouteHash;
        $hashInput = trim($_POST['admin_route_hash'] ?? '');
        $sessionInput = (int)($_POST['session_lifetime'] ?? $sessionLifetime);

        $hashUpdateOk = true;
        $hashSyncOk = true;
        $sessionUpdateOk = true;

        if ($hashInput !== '') {
            $sanitizedHash = strtolower(preg_replace('/[^a-z0-9]/', '', $hashInput));
            if ($sanitizedHash === 'admin') {
                $sanitizedHash = '';
            }

            if ($sanitizedHash === '') {
                $hashUpdateOk = Helper::updateEnv('ADMIN_ROUTE_HASH', '');
                if ($hashUpdateOk) {
                    $adminRouteHash = '';
                    SecureAccess::setAdminHash('');
                }
            } elseif (strlen($sanitizedHash) < 4) {
                $errors[] = $lang['settings']['admin_hash_invalid'];
                $hashUpdateOk = false;
            } else {
                $hashUpdateOk = Helper::updateEnv('ADMIN_ROUTE_HASH', $sanitizedHash);
                if ($hashUpdateOk) {
                    $adminRouteHash = $sanitizedHash;
                    SecureAccess::setAdminHash($sanitizedHash);
                }
            }
        } else {
            $hashUpdateOk = Helper::updateEnv('ADMIN_ROUTE_HASH', '');
            if ($hashUpdateOk) {
                $adminRouteHash = '';
                SecureAccess::setAdminHash('');
            }
        }

        if ($hashUpdateOk) {
            $blockedRaw = Settings::get('admin_route_blocklist', '[]');
            $blockedAliases = json_decode($blockedRaw, true);
            if (!is_array($blockedAliases)) {
                $blockedAliases = [];
            }

            $previousRouteSanitized = strtolower(trim($previousRoute));
            if ($previousRouteSanitized === 'admin') {
                $previousRouteSanitized = '';
            }

            $currentRouteSanitized = strtolower(trim($adminRouteHash ?? ''));
            if ($currentRouteSanitized === 'admin') {
                $currentRouteSanitized = '';
            }

            if ($previousRouteSanitized !== '' && $previousRouteSanitized !== $currentRouteSanitized) {
                $blockedAliases[] = $previousRouteSanitized;
            }

            $blockedAliases = array_map(function ($alias) {
                $alias = strtolower(trim((string)$alias));
                return preg_replace('/[^a-z0-9]/', '', $alias);
            }, $blockedAliases);
            $blockedAliases = array_values(array_filter(array_unique($blockedAliases), function ($alias) use ($currentRouteSanitized) {
                if ($alias === '' || $alias === $currentRouteSanitized || $alias === 'admin') {
                    return false;
                }
                return true;
            }));

            if (count($blockedAliases) > 10) {
                $blockedAliases = array_slice($blockedAliases, -10);
            }

            Settings::set('admin_route_blocklist', json_encode($blockedAliases, JSON_UNESCAPED_UNICODE));
        }

        if ($hashUpdateOk) {
            $hashSyncOk = Helper::syncAdminRouteRewrite($adminRouteHash ?? '');
            if (!$hashSyncOk) {
                $errors[] = $lang['settings']['error_htaccess_write'] ?? $lang['settings']['error'];
            }
        }

        if ($sessionInput > 0) {
            $sessionUpdateOk = Helper::updateEnv('SESSION_LIFETIME', $sessionInput);
            if ($sessionUpdateOk) {
                $sessionLifetime = $sessionInput;
                ini_set('session.gc_maxlifetime', $sessionInput);
            }
        }

        if (!$hashUpdateOk || !$sessionUpdateOk) {
            $errors[] = $lang['settings']['error_env_write'] ?? $lang['settings']['error'];
        }

        if (empty($errors)) {
            $success = $lang['settings']['success'];
        }
    }

    if (isset($_POST['save_gemini'])) {
        if (!$geminiUnlocked) {
            $errors[] = $lang['settings']['gemini_unlock_required'] ?? $lang['settings']['error'];
        } else {
            $apiKey = trim($_POST['gemini_api_key'] ?? '');
            $model = trim($_POST['gemini_model'] ?? 'gemini-pro');
            $endpoint = trim($_POST['gemini_base_url'] ?? '');

            if ($apiKey !== '') {
                Helper::updateEnv('GEMINI_API_KEY', $apiKey);
                $geminiKey = $apiKey;
            } else {
                Helper::updateEnv('GEMINI_API_KEY', '');
                $geminiKey = '';
            }

            Helper::updateEnv('GEMINI_MODEL', $model);
            Helper::updateEnv('GEMINI_BASE_URL', $endpoint);
            $geminiModel = $model;
            $geminiEndpoint = $endpoint;
            $success = $lang['settings']['success'];
        }
    }
}

$stmt = $db->query("SELECT * FROM email_config LIMIT 1");
$emailConfig = $stmt->fetch() ?: [];
$siteIconUrl = $siteIconSetting ? rtrim(BASE_URL, '/') . '/public/uploads/' . ltrim($siteIconSetting, '/') : '';
$hashEnabled = SecureAccess::isHashEnabled();
$adminRouteHash = $hashEnabled ? SecureAccess::getAdminHash() : '';
$adminAccessUrl = SecureAccess::getAdminBaseUrl();
?>

<div class="page-header">
    <h2><?= $lang['settings']['title'] ?></h2>
</div>

<?php if (!empty($success)): ?>
    <div class="alert alert-success"><?= $success ?></div>
<?php endif; ?>

<?php if (!empty($errors)): ?>
    <div class="alert alert-warning">
        <ul>
            <?php foreach ($errors as $error): ?>
                <li><?= htmlspecialchars($error) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div class="settings-grid">
    <div class="card">
        <div class="card-header">
            <h3>
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <circle cx="12" cy="12" r="10"></circle>
                    <line x1="2" y1="12" x2="22" y2="12"></line>
                    <path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"></path>
                </svg>
                <?= $lang['settings']['general'] ?>
            </h3>
        </div>
        <div class="card-body">
            <form method="POST" enctype="multipart/form-data">
                <div class="form-group">
                    <label><?= $lang['settings']['site_name'] ?></label>
                    <input type="text" name="site_name" value="<?= htmlspecialchars($siteNameSetting) ?>" class="form-control">
                </div>
                <div class="form-group">
                    <label><?= $lang['settings']['site_description'] ?></label>
                    <input type="text" name="site_description" value="<?= htmlspecialchars($siteDescriptionSetting) ?>" class="form-control">
                </div>
                <div class="form-group">
                    <label><?= $lang['settings']['timezone'] ?></label>
                    <select name="timezone" class="form-control">
                        <?php foreach ($timezones as $tz => $label): ?>
                            <option value="<?= $tz ?>" <?= $timezoneSetting === $tz ? 'selected' : '' ?>><?= $label ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label><?= $lang['settings']['site_icon'] ?></label>
                    <?php if ($siteIconUrl): ?>
                        <div class="favicon-preview">
                            <img src="<?= htmlspecialchars($siteIconUrl) ?>" alt="Favicon">
                            <label class="checkbox-label">
                                <input type="checkbox" name="remove_icon">
                                <span><?= $lang['settings']['site_icon_remove'] ?></span>
                            </label>
                        </div>
                    <?php endif; ?>
                    <input type="file" name="site_icon" accept=".png,.jpg,.jpeg,.ico,.svg">
                    <small class="input-hint"><?= $lang['settings']['site_icon_hint'] ?></small>
                </div>
                <button type="submit" name="save_general" class="btn btn-primary"><?= $lang['settings']['save'] ?></button>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3>
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path>
                    <polyline points="22,6 12,13 2,6"></polyline>
                </svg>
                <?= $lang['settings']['ui'] ?>
            </h3>
        </div>
        <div class="card-body">
            <form method="POST">
                <div class="form-row">
                    <div class="form-group">
                        <label><?= $lang['settings']['ui_primary_color'] ?></label>
                        <input type="color" name="primary_color" value="<?= htmlspecialchars($uiPrimaryColor) ?>">
                    </div>
                    <div class="form-group">
                        <label><?= $lang['settings']['ui_background_color'] ?></label>
                        <input type="color" name="background_color" value="<?= htmlspecialchars($uiBackgroundColor) ?>">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label><?= $lang['settings']['ui_card_color'] ?></label>
                        <input type="color" name="card_color" value="<?= htmlspecialchars($uiCardBackground) ?>">
                    </div>
                    <div class="form-group">
                        <label><?= $lang['settings']['ui_sidebar_color'] ?></label>
                        <input type="color" name="sidebar_color" value="<?= htmlspecialchars($uiSidebarBackground) ?>">
                    </div>
                </div>
                <div class="form-group">
                    <label><?= $lang['settings']['ui_theme_mode'] ?></label>
                    <select name="theme_mode">
                        <option value="light" <?= $uiThemeMode === 'light' ? 'selected' : '' ?>><?= $lang['settings']['ui_theme_light'] ?></option>
                        <option value="dark" <?= $uiThemeMode === 'dark' ? 'selected' : '' ?>><?= $lang['settings']['ui_theme_dark'] ?></option>
                    </select>
                    <small class="input-hint"><?= $lang['settings']['ui_hint'] ?></small>
                </div>
                <button type="submit" name="save_ui" class="btn btn-primary"><?= $lang['settings']['save'] ?></button>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3>
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path>
                    <polyline points="22,6 12,13 2,6"></polyline>
                </svg>
                <?= $lang['settings']['email'] ?>
            </h3>
        </div>
        <div class="card-body">
            <form method="POST">
                <div class="form-group">
                    <label><?= $lang['settings']['smtp_host'] ?></label>
                    <input type="text" name="smtp_host" value="<?= htmlspecialchars($emailConfig['smtp_host'] ?? 'smtp.gmail.com') ?>" class="form-control" required>
                </div>
                <div class="form-group">
                    <label><?= $lang['settings']['smtp_port'] ?></label>
                    <input type="number" name="smtp_port" value="<?= htmlspecialchars($emailConfig['smtp_port'] ?? '587') ?>" class="form-control" required>
                </div>
                <div class="form-group">
                    <label><?= $lang['settings']['smtp_username'] ?></label>
                    <input type="text" name="smtp_username" value="<?= htmlspecialchars($emailConfig['smtp_username'] ?? '') ?>" class="form-control" required>
                </div>
                <div class="form-group">
                    <label><?= $lang['settings']['smtp_password'] ?></label>
                    <input type="password" name="smtp_password" value="<?= htmlspecialchars($emailConfig['smtp_password'] ?? '') ?>" class="form-control" required>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label><?= $lang['settings']['from_email'] ?></label>
                        <input type="email" name="from_email" value="<?= htmlspecialchars($emailConfig['from_email'] ?? '') ?>" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label><?= $lang['settings']['from_name'] ?></label>
                        <input type="text" name="from_name" value="<?= htmlspecialchars($emailConfig['from_name'] ?? 'CDKTKT') ?>" class="form-control" required>
                    </div>
                </div>
                <button type="submit" name="save_email" class="btn btn-primary"><?= $lang['settings']['save'] ?></button>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3>
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
                    <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                </svg>
                <?= $lang['settings']['security'] ?>
            </h3>
        </div>
        <div class="card-body">
            <form method="POST">
                <div class="form-group">
                    <label><?= $lang['settings']['admin_hash'] ?></label>
                    <input type="text" name="admin_route_hash" value="<?= htmlspecialchars($adminRouteHash) ?>" class="form-control">
                    <small class="input-hint"><?= $lang['settings']['admin_hash_hint'] ?></small>
                </div>
                <div class="form-group">
                    <label><?= $lang['settings']['session_lifetime'] ?></label>
                    <input type="number" name="session_lifetime" value="<?= htmlspecialchars($sessionLifetime) ?>" class="form-control">
                    <small class="input-hint"><?= $lang['settings']['session_hint'] ?></small>
                </div>
                <button type="submit" name="save_security" class="btn btn-primary"><?= $lang['settings']['save'] ?></button>
            </form>
            <div class="info-box" style="margin-top: 1.5rem;">
                <p><strong><?= $lang['settings']['admin_url'] ?></strong></p>
                <code><?= htmlspecialchars($adminAccessUrl) ?></code>
                <p class="info-text"><?= $lang['settings']['admin_url_hint'] ?></p>
                <a href="<?= htmlspecialchars($adminAccessUrl) ?>" class="download-link" style="margin-top: 0.75rem; display: inline-flex; align-items: center; gap: 0.5rem;">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 12l2-2-2-2"/><path d="M7 10h10"/><path d="M21 12l-2 2 2 2"/><path d="M17 14H7"/><path d="M12 3v18"/></svg>
                    <?= $lang['settings']['admin_url_open'] ?>
                </a>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3>
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M12 1v4"></path>
                    <path d="M18.36 5.64l-2.83 2.83"></path>
                    <path d="M23 12h-4"></path>
                    <path d="M18.36 18.36l-2.83-2.83"></path>
                    <path d="M12 19v4"></path>
                    <path d="M8.47 15.53l-2.83 2.83"></path>
                    <path d="M5 12H1"></path>
                    <path d="M8.47 8.47L5.64 5.64"></path>
                </svg>
                <?= $lang['settings']['gemini'] ?>
            </h3>
        </div>
        <div class="card-body">
            <?php if (!$geminiUnlocked): ?>
                <p class="input-hint"><?= $lang['settings']['gemini_locked_message'] ?></p>
                <form method="POST" class="gemini-unlock-form">
                    <div class="form-group">
                        <label><?= $lang['settings']['gemini_unlock_label'] ?></label>
                        <input type="password" name="admin_password" class="form-control" placeholder="<?= $lang['settings']['gemini_unlock_placeholder'] ?>">
                        <small class="input-hint"><?= $lang['settings']['gemini_unlock_hint'] ?></small>
                    </div>
                    <button type="submit" name="unlock_gemini" class="btn btn-primary"><?= $lang['settings']['gemini_unlock_button'] ?></button>
                </form>
            <?php else: ?>
                <form method="POST" class="gemini-lock-form" style="margin-bottom: 1rem;">
                    <button type="submit" name="lock_gemini" class="btn btn-secondary"><?= $lang['settings']['gemini_lock_button'] ?></button>
                </form>
                <form method="POST">
                    <div class="form-group">
                        <label><?= $lang['settings']['gemini_api_key'] ?></label>
                        <input type="text" name="gemini_api_key" value="<?= htmlspecialchars($geminiKey) ?>" class="form-control">
                    </div>
                    <div class="form-group">
                        <label><?= $lang['settings']['gemini_model'] ?></label>
                        <input type="text" name="gemini_model" value="<?= htmlspecialchars($geminiModel) ?>" class="form-control">
                    </div>
                    <div class="form-group">
                        <label><?= $lang['settings']['gemini_endpoint'] ?></label>
                        <input type="text" name="gemini_base_url" value="<?= htmlspecialchars($geminiEndpoint) ?>" class="form-control">
                        <small class="input-hint"><?= $lang['settings']['gemini_note'] ?></small>
                    </div>
                    <button type="submit" name="save_gemini" class="btn btn-primary"><?= $lang['settings']['save'] ?></button>
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>
