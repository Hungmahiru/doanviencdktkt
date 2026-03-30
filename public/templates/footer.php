<footer class="footer">
    <div class="container">
        <div class="footer-content">
            <div class="footer-section">
                <h3><?= $lang['footer']['title'] ?></h3>
                <p><?= $lang['footer']['description'] ?></p>
            </div>
            <div class="footer-section">
                <h4><?= $lang['footer']['contact_title'] ?></h4>
                <p><?= $lang['footer']['email'] ?></p>
                <p><?= $lang['footer']['phone'] ?></p>
            </div>
            <div class="footer-section">
                <h4><?= $lang['footer']['links_title'] ?></h4>
                <div class="footer-links">
                    <a href="<?= PublicAccess::buildUrl('home') ?>"><?= $lang['menu']['home'] ?></a>
                    <a href="<?= PublicAccess::buildUrl('activities') ?>"><?= $lang['menu']['activities'] ?></a>
                    <a href="<?= PublicAccess::buildUrl('documents') ?>"><?= $lang['menu']['documents'] ?></a>
                </div>
            </div>
        </div>
        <div class="footer-bottom">
            <p><?= $lang['footer']['copyright'] ?></p>
        </div>
    </div>
</footer>
