<div class="chatbot-trigger" id="chatbotTrigger">
    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
        <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path>
    </svg>
</div>

<div class="chatbot-container" id="chatbotContainer">
    <div class="chatbot-header">
        <h3><?= $lang['chatbot']['title'] ?></h3>
        <button class="chatbot-close" id="chatbotClose">&times;</button>
    </div>
    <div class="chatbot-messages" id="chatbotMessages"></div>
    <div class="chatbot-input">
        <input type="text" id="chatbotInput" placeholder="<?= $lang['chatbot']['placeholder'] ?>">
        <button id="chatbotSend"><?= $lang['chatbot']['send'] ?></button>
    </div>
</div>

<?php
$chatbotTrainingData = [];
$chatbotTrainingFile = ROOT_PATH . 'storage/chatbot/training.json';
if (is_file($chatbotTrainingFile)) {
    $raw = file_get_contents($chatbotTrainingFile);
    if ($raw !== false) {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            $chatbotTrainingData = array_values(array_filter($decoded, function ($item) {
                return is_array($item) && isset($item['response']);
            }));
        }
    }
}
?>
<script>
window.chatbotTrainingData = <?= json_encode($chatbotTrainingData, JSON_UNESCAPED_UNICODE) ?>;
window.chatbotApiEndpoint = 'api/chatbot.php';
window.chatbotLang = {
    generating: <?= json_encode($lang['chatbot']['generating'], JSON_UNESCAPED_UNICODE) ?>,
    send: <?= json_encode($lang['chatbot']['send'], JSON_UNESCAPED_UNICODE) ?>,
    error: <?= json_encode($lang['chatbot']['error'], JSON_UNESCAPED_UNICODE) ?>,
    emptyPrompt: <?= json_encode($lang['chatbot']['empty_prompt'], JSON_UNESCAPED_UNICODE) ?>,
    viewDetail: <?= json_encode($lang['chatbot']['view_detail'] ?? 'Xem chi tiết', JSON_UNESCAPED_UNICODE) ?>,
    viewDocument: <?= json_encode($lang['chatbot']['view_document'] ?? 'Xem tài liệu', JSON_UNESCAPED_UNICODE) ?>,
    viewActivity: <?= json_encode($lang['chatbot']['view_activity'] ?? 'Xem hoạt động', JSON_UNESCAPED_UNICODE) ?>,
    askNavigate: <?= json_encode($lang['chatbot']['ask_navigate'] ?? 'Bạn có muốn tôi mở trang này không?', JSON_UNESCAPED_UNICODE) ?>,
    confirmNavigate: <?= json_encode($lang['chatbot']['confirm_navigate'] ?? 'Bạn có muốn tôi mở trang này không?', JSON_UNESCAPED_UNICODE) ?>,
    cancelNavigate: <?= json_encode($lang['chatbot']['cancel_navigate'] ?? 'Okay, mình sẽ không mở trang đó.', JSON_UNESCAPED_UNICODE) ?>,
    navigating: <?= json_encode($lang['chatbot']['navigating'] ?? 'Mình đã mở trang cho bạn.', JSON_UNESCAPED_UNICODE) ?>,
    yes: <?= json_encode($lang['chatbot']['yes'] ?? 'Có', JSON_UNESCAPED_UNICODE) ?>,
    no: <?= json_encode($lang['chatbot']['no'] ?? 'Không', JSON_UNESCAPED_UNICODE) ?>,
    newsLabel: <?= json_encode($lang['chatbot']['news_label'] ?? 'Tin tức', JSON_UNESCAPED_UNICODE) ?>,
    documentLabel: <?= json_encode($lang['chatbot']['document_label'] ?? 'Tài liệu', JSON_UNESCAPED_UNICODE) ?>,
    activityLabel: <?= json_encode($lang['chatbot']['activity_label'] ?? 'Hoạt động', JSON_UNESCAPED_UNICODE) ?>,
    studentLabel: <?= json_encode($lang['chatbot']['student_label'] ?? 'Sinh viên', JSON_UNESCAPED_UNICODE) ?>,
    viewStudent: <?= json_encode($lang['chatbot']['view_student'] ?? 'Xem sinh viên', JSON_UNESCAPED_UNICODE) ?>,
    noLinkAvailable: <?= json_encode($lang['chatbot']['no_link_available'] ?? 'Thông tin đã hiển thị trong cuộc trò chuyện, không có trang riêng để mở.', JSON_UNESCAPED_UNICODE) ?>
};
window.chatbotBaseUrl = <?= json_encode(BASE_URL, JSON_UNESCAPED_UNICODE) ?>;
window.chatbotNewsPath = <?= json_encode(PublicAccess::buildUrl('news'), JSON_UNESCAPED_UNICODE) ?>;
window.chatbotDocumentsPath = <?= json_encode(PublicAccess::buildUrl('documents'), JSON_UNESCAPED_UNICODE) ?>;
window.chatbotActivitiesPath = <?= json_encode(PublicAccess::buildUrl('activities'), JSON_UNESCAPED_UNICODE) ?>;
window.chatbotIsLoggedIn = <?= json_encode($isLoggedIn, JSON_UNESCAPED_UNICODE) ?>;
</script>
