<?php
require_once __DIR__ . '/../../controllers/MailController.php';
$mailController = new MailController();
$db = Database::getInstance()->getConnection();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_email'])) {
    $subject = Helper::sanitize($_POST['subject']);
    $message = Helper::sanitize($_POST['message']);
    
    if (isset($_POST['send_type']) && $_POST['send_type'] === 'all') {
        $stmt = $db->query("SELECT email FROM sinhvien WHERE email IS NOT NULL AND email != ''");
        $recipients = $stmt->fetchAll(PDO::FETCH_COLUMN);
        $results = $mailController->sendBulkEmail($recipients, $subject, $message);
        $success = str_replace('{count}', count($recipients), $lang['mail']['success_bulk']);
    } else {
        $to = Helper::sanitize($_POST['to_email']);
        if ($mailController->sendEmail($to, $subject, $message)) {
            $success = $lang['mail']['success'];
        } else {
            $error = $lang['mail']['error'];
        }
    }
}

$emailLogs = $mailController->getEmailLogs(20);
?>

<div class="page-header">
    <h2><?= $lang['mail']['title'] ?></h2>
</div>

<?php if (isset($success)): ?>
    <div class="alert alert-success"><?= $success ?></div>
<?php endif; ?>
<?php if (isset($error)): ?>
    <div class="alert alert-error"><?= $error ?></div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <h3><?= $lang['mail']['compose'] ?></h3>
    </div>
    <div class="card-body">
        <form method="POST" class="email-form">
            <div class="form-group">
                <label><?= $lang['mail']['send_type'] ?></label>
                <select name="send_type" id="sendType" class="form-control">
                    <option value="single"><?= $lang['mail']['send_single'] ?></option>
                    <option value="all"><?= $lang['mail']['send_all'] ?></option>
                </select>
            </div>
            
            <div class="form-group" id="toEmailGroup">
                <label><?= $lang['mail']['to_email'] ?></label>
                <input type="email" name="to_email" class="form-control">
            </div>
            
            <div class="form-group">
                <label><?= $lang['mail']['subject'] ?></label>
                <input type="text" name="subject" required class="form-control">
            </div>
            
            <div class="form-group">
                <label><?= $lang['mail']['message'] ?></label>
                <textarea name="message" rows="10" required class="form-control"></textarea>
            </div>
            
            <button type="submit" name="send_email" class="btn btn-primary">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <line x1="22" y1="2" x2="11" y2="13"></line>
                    <polygon points="22 2 15 22 11 13 2 9 22 2"></polygon>
                </svg>
                <?= $lang['mail']['send'] ?>
            </button>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h3><?= $lang['mail']['history'] ?></h3>
    </div>
    <div class="card-body">
        <table class="data-table">
            <thead>
                <tr>
                    <th><?= $lang['mail']['email'] ?></th>
                    <th><?= $lang['mail']['subject'] ?></th>
                    <th><?= $lang['mail']['time'] ?></th>
                    <th><?= $lang['mail']['status'] ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($emailLogs as $log): ?>
                    <tr>
                        <td><?= htmlspecialchars($log['to_email']) ?></td>
                        <td><?= htmlspecialchars($log['subject']) ?></td>
                        <td><?= Helper::formatDate($log['sent_at'], 'd/m/Y H:i') ?></td>
                        <td>
                            <span class="badge <?= $log['status'] === 'success' ? 'badge-success' : 'badge-danger' ?>">
                                <?= $log['status'] === 'success' ? $lang['mail']['status_success'] : $lang['mail']['status_failed'] ?>
                            </span>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
