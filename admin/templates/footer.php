<footer class="admin-footer">
    <div class="footer-content">
        <div class="footer-left">
            <p><?= $lang['footer']['copyright'] ?></p>
        </div>
        <div class="footer-right">
            <span class="footer-developer">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                    <circle cx="12" cy="7" r="4"></circle>
                </svg>
                <?= $lang['footer']['developer'] ?>: <strong><?= $lang['footer']['developer_name'] ?></strong>
            </span>
            <span class="footer-separator">|</span>
            <span class="footer-email">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path>
                    <polyline points="22,6 12,13 2,6"></polyline>
                </svg>
                <?= $lang['footer']['email'] ?>: <strong><?= $lang['footer']['email_address'] ?></strong>
            </span>
        </div>
    </div>
</footer>

