<div class="auth-wrap">
    <div class="auth-card">
        <div class="auth-logo">
            <span class="auth-logo-circle">
                <img src="<?= rtrim(BASE_URL, '/') . '/public/images/doan.png' ?>" alt="Avatar" class="auth-logo-avatar">
            </span>
            <h1><?= $lang['login']['title'] ?></h1>
            <p class="auth-subtitle"><?= $lang['login']['subtitle'] ?></p>
        </div>

        <div class="auth-alert auth-alert-success" id="loginSuccessAlert" hidden>
            <span id="loginSuccessText"></span>
        </div>
        <div class="auth-alert auth-alert-error" id="loginErrorAlert" hidden>
            <span id="loginErrorText"></span>
        </div>

        <form id="loginForm">
            <input type="hidden" name="login_request" value="1">
            <div class="auth-field">
                <label><?= $lang['login']['username_label'] ?></label>
                <div class="auth-input">
                    <span class="auth-input-icon">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                            <circle cx="12" cy="7" r="4"></circle>
                        </svg>
                    </span>
                    <input type="text" name="username" autocomplete="username" required placeholder="<?= $lang['login']['username_placeholder'] ?>">
                </div>
            </div>
            <div class="auth-field">
                <label><?= $lang['login']['password_label'] ?></label>
                <div class="auth-input">
                    <span class="auth-input-icon">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
                            <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                        </svg>
                    </span>
                    <input type="password" name="password" autocomplete="current-password" required placeholder="••••••••">
                </div>
            </div>
            <button type="submit" class="btn btn-primary auth-submit" id="loginSubmitBtn">
                <span class="btn-text"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 12h14"></path><path d="M12 5l7 7-7 7"></path></svg><?= $lang['login']['submit'] ?></span>
                <span class="btn-loader" aria-hidden="true"></span>
            </button>
        </form>

        <div class="auth-links">
            <a href="<?= PublicAccess::buildUrl('forgot-password') ?>" class="auth-link auth-link-underline">
                <?= $lang['login']['forgot_password'] ?>
            </a>
        </div>

        <a href="<?= PublicAccess::buildUrl('forgot-password') ?>" class="auth-forgot-btn">
            <?= $lang['login']['forgot_password_cta'] ?? 'Lấy lại mật khẩu' ?>
        </a>
    </div>
</div>

