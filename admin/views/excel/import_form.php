<?php
require_once __DIR__ . '/../../controllers/ExcelController.php';
$excelController = new ExcelController();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['import_excel'])) {
    if (isset($_FILES['excel_file']) && $_FILES['excel_file']['error'] === 0) {
        $uploadPath = __DIR__ . '/../../uploads/excel_temp/';
        if (!is_dir($uploadPath)) {
            mkdir($uploadPath, 0755, true);
        }
        
        $fileName = time() . '_' . $_FILES['excel_file']['name'];
        $filePath = $uploadPath . $fileName;
        
        if (move_uploaded_file($_FILES['excel_file']['tmp_name'], $filePath)) {
            $result = $excelController->importStudents($filePath);
            
            if ($result['success']) {
                $success = str_replace('{count}', $result['imported'], $lang['excel']['success']);
                if (!empty($result['errors'])) {
                    $errors = $result['errors'];
                }
            } else {
                $error = $result['message'];
            }
            
            unlink($filePath);
        } else {
            $error = $lang['excel']['error'];
        }
    }
}
?>

<div class="page-header">
    <h2><?= $lang['excel']['title'] ?></h2>
</div>

<?php if (isset($success)): ?>
    <div class="alert alert-success"><?= $success ?></div>
<?php endif; ?>
<?php if (isset($error)): ?>
    <div class="alert alert-error"><?= $error ?></div>
<?php endif; ?>
<?php if (isset($errors) && !empty($errors)): ?>
    <div class="alert alert-warning">
        <strong><?= $lang['excel']['errors_title'] ?></strong>
        <ul>
            <?php foreach ($errors as $err): ?>
                <li><?= htmlspecialchars($err) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <h3><?= $lang['excel']['upload'] ?></h3>
    </div>
    <div class="card-body">
        <form method="POST" enctype="multipart/form-data">
            <div class="form-group">
                <label><?= $lang['excel']['file'] ?></label>
                <input type="file" name="excel_file" accept=".xlsx,.xls,.csv" required class="form-control">
                <small><?= $lang['excel']['file_support'] ?></small>
            </div>
            
            <button type="submit" name="import_excel" class="btn btn-primary">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                    <polyline points="17 8 12 3 7 8"></polyline>
                    <line x1="12" y1="3" x2="12" y2="15"></line>
                </svg>
                <?= $lang['excel']['import'] ?>
            </button>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h3><?= $lang['excel']['guide_title'] ?></h3>
    </div>
    <div class="card-body">
        <p><?= $lang['excel']['guide_text'] ?></p>
        <ol>
            <li><strong>ma_sinhvien</strong> - Mã sinh viên (bắt buộc)</li>
            <li><strong>hoten</strong> - Họ tên (bắt buộc)</li>
            <li><strong>ngay_sinh</strong> - Ngày sinh (định dạng: YYYY-MM-DD)</li>
            <li><strong>gioi_tinh</strong> - Giới tính (Nam/Nữ)</li>
            <li><strong>id_lop</strong> - Lớp</li>
            <li><strong>email</strong> - Email</li>
            <li><strong>sdt</strong> - Số điện thoại</li>
        </ol>
        <p>Mật khẩu mặc định sẽ là mã sinh viên.</p>
        
        <h4><?= $lang['excel']['guide_title'] ?></h4>
        <a href="?export_template=1" class="btn btn-secondary"><?= $lang['excel']['guide_template'] ?></a>
    </div>
</div>
