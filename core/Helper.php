<?php
require_once __DIR__ . '/Settings.php';
require_once ROOT_PATH . 'vendor/autoload.php';

// Polyfill cho mime_content_type() nếu không tồn tại (cần cho PhpSpreadsheet)
if (!function_exists('mime_content_type')) {
    function mime_content_type($filename) {
        if (!is_file($filename)) {
            return false;
        }
        if (function_exists('finfo_file')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo === false) {
                return false;
            }
            $mime = finfo_file($finfo, $filename);
            finfo_close($finfo);
            return $mime;
        }
        // Fallback: dựa vào extension
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        $mimeTypes = [
            'csv' => 'text/csv',
            'xls' => 'application/vnd.ms-excel',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'pdf' => 'application/pdf',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
        ];
        return $mimeTypes[$ext] ?? 'application/octet-stream';
    }
}

use PhpOffice\PhpSpreadsheet\IOFactory;

class Helper {
    public static function uploadFile($file, $destination, $allowedTypes = []) {
        if (!isset($file['error']) || is_array($file['error'])) {
            return ['success' => false, 'message' => 'Invalid file'];
        }
        
        if ($file['error'] !== UPLOAD_ERR_OK) {
            return ['success' => false, 'message' => 'Upload error'];
        }
        
        if ($file['size'] > MAX_UPLOAD_SIZE) {
            return ['success' => false, 'message' => 'File too large'];
        }
        
        // Kiểm tra và sử dụng finfo nếu có, nếu không thì dùng mime_content_type() hoặc fallback
        $mimeType = '';
        if (class_exists('finfo') && function_exists('finfo_open')) {
            try {
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mimeType = $finfo->file($file['tmp_name']);
            } catch (\Throwable $e) {
                // Fallback nếu finfo fail
            }
        }
        
        // Nếu finfo không hoạt động, thử dùng mime_content_type()
        if (empty($mimeType) && function_exists('mime_content_type')) {
            $mimeType = mime_content_type($file['tmp_name']);
        }
        
        // Nếu vẫn không có, fallback về extension
        if (empty($mimeType)) {
            $ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
            $mimeTypeMap = [
                'jpg' => 'image/jpeg',
                'jpeg' => 'image/jpeg',
                'png' => 'image/png',
                'gif' => 'image/gif',
                'ico' => 'image/vnd.microsoft.icon',
                'svg' => 'image/svg+xml',
                'pdf' => 'application/pdf',
                'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'xls' => 'application/vnd.ms-excel',
                'csv' => 'text/csv',
            ];
            $mimeType = $mimeTypeMap[$ext] ?? 'application/octet-stream';
        }
        // Lấy extension từ filename trước
        $fileExt = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
        
        // Map MIME type sang extension
        $mimeToExt = [
            'image/jpeg' => ['jpg', 'jpeg'],
            'image/png' => ['png'],
            'image/gif' => ['gif'],
            'image/vnd.microsoft.icon' => ['ico'],
            'image/svg+xml' => ['svg'],
            'application/pdf' => ['pdf'],
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => ['xlsx'],
            'application/vnd.ms-excel' => ['xls'],
            'text/csv' => ['csv'],
        ];
        
        // Tìm extension từ MIME type
        $ext = null;
        if (!empty($mimeType) && isset($mimeToExt[$mimeType])) {
            $possibleExts = $mimeToExt[$mimeType];
            // Ưu tiên extension từ filename nếu khớp
            if (in_array($fileExt, $possibleExts)) {
                $ext = $fileExt;
            } else {
                $ext = $possibleExts[0]; // Lấy extension đầu tiên
            }
        } else if (!empty($fileExt)) {
            // Fallback: dùng extension từ filename nếu MIME type không nhận diện được
            $ext = $fileExt;
        }
        
        error_log('File upload - Original filename: ' . ($file['name'] ?? 'N/A') . ', Detected MIME: ' . $mimeType . ', File extension: ' . $fileExt . ', Final ext: ' . ($ext ?? 'NONE'));
        
        if (!$ext || (!empty($allowedTypes) && !in_array($ext, $allowedTypes))) {
            error_log('File type validation failed - ext: ' . ($ext ?? 'NONE') . ', allowed: ' . implode(', ', $allowedTypes));
            return ['success' => false, 'message' => 'Invalid file type. Allowed: ' . implode(', ', $allowedTypes) . '. Got: ' . ($ext ?? 'unknown')];
        }
        
        $filename = sprintf('%s_%s.%s', time(), bin2hex(random_bytes(8)), $ext);
        $filepath = $destination . $filename;
        
        if (!is_dir($destination)) {
            mkdir($destination, 0755, true);
        }
        
        if (!move_uploaded_file($file['tmp_name'], $filepath)) {
            return ['success' => false, 'message' => 'Failed to move file'];
        }
        
        return ['success' => true, 'filename' => $filename, 'path' => $filepath];
    }

    public static function deleteUpload($path) {
        if (!is_string($path) || trim($path) === '') {
            return;
        }

        $relative = str_replace(['\\', '..'], ['/', ''], trim($path));
        if ($relative === '') {
            return;
        }

        if (strpos($relative, 'public/uploads/') === 0) {
            $fullPath = ROOT_PATH . $relative;
        } else {
            $fullPath = UPLOAD_PATH . ltrim($relative, '/');
        }

        if (is_file($fullPath)) {
            @unlink($fullPath);
        }
    }
    
    public static function sanitize($data) {
        if (is_array($data)) {
            return array_map([self::class, 'sanitize'], $data);
        }
        return htmlspecialchars(strip_tags(trim($data)), ENT_QUOTES, 'UTF-8');
    }

    public static function removeDiacritics(string $value): string {
        $value = trim($value);
        if ($value === '') {
            return '';
        }

        $map = [
            'a' => 'àáạảãâầấậẩẫăằắặẳẵ',
            'A' => 'ÀÁẠẢÃÂẦẤẬẨẪĂẰẮẶẲẴ',
            'd' => 'đ',
            'D' => 'Đ',
            'e' => 'èéẹẻẽêềếệểễ',
            'E' => 'ÈÉẸẺẼÊỀẾỆỂỄ',
            'i' => 'ìíịỉĩ',
            'I' => 'ÌÍỊỈĨ',
            'o' => 'òóọỏõôồốộổỗơờớợởỡ',
            'O' => 'ÒÓỌỎÕÔỒỐỘỔỖƠỜỚỢỞỠ',
            'u' => 'ùúụủũưừứựửữ',
            'U' => 'ÙÚỤỦŨƯỪỨỰỬỮ',
            'y' => 'ỳýỵỷỹ',
            'Y' => 'ỲÝỴỶỸ',
        ];

        foreach ($map as $ascii => $chars) {
            $value = str_replace(preg_split('//u', $chars, -1, PREG_SPLIT_NO_EMPTY), $ascii, $value);
        }

        $value = preg_replace('/[^A-Za-z0-9\s]/u', ' ', $value);
        $value = preg_replace('/\s+/u', ' ', $value ?? '');

        return trim($value ?? '');
    }

    public static function generateUsername(string $fullName): string {
        $ascii = self::removeDiacritics($fullName);
        if ($ascii === '') {
            return '';
        }

        $parts = preg_split('/\s+/', $ascii, -1, PREG_SPLIT_NO_EMPTY);
        if (!$parts) {
            return '';
        }

        $segments = array_map(function ($part) {
            $lower = strtolower($part);
            return ucfirst($lower);
        }, $parts);

        $username = preg_replace('/[^A-Za-z0-9]/', '', implode('', $segments));
        return substr($username ?? '', 0, 50);
    }
    
    public static function validateEmail($email) {
        return filter_var($email, FILTER_VALIDATE_EMAIL);
    }
    
    public static function validatePhone($phone) {
        return preg_match('/^[0-9]{10,11}$/', $phone);
    }
    
    public static function formatDate($date, $format = 'd/m/Y') {
        if (empty($date) || $date === '0000-00-00') {
            return '';
        }
        $timestamp = strtotime($date);
        if ($timestamp === false) {
            return '';
        }
        return date($format, $timestamp);
    }

    public static function updateEnv(string $key, $value): bool {
        $envPath = ROOT_PATH . '.env';
        if (!is_file($envPath)) {
            return false;
        }

        if (!is_writable($envPath)) {
            @chmod($envPath, 0664);
        }

        if (!is_writable($envPath)) {
            return false;
        }

        $content = file_get_contents($envPath);
        if ($content === false) {
            return false;
        }

        $valueString = (string)$value;
        $valueString = str_replace('"', '\"', $valueString);
        $formatted = $key . '="' . $valueString . '"';

        $pattern = '/^' . preg_quote($key, '/') . '\s*=\s*.*$/m';
        if (preg_match($pattern, $content)) {
            $content = preg_replace($pattern, $formatted, $content);
        } else {
            if ($content !== '' && substr($content, -1) !== "\n") {
                $content .= PHP_EOL;
            }
            $content .= $formatted . PHP_EOL;
        }

        $written = file_put_contents($envPath, $content);
        if ($written === false) {
            return false;
        }

        $_ENV[$key] = $value;
        return true;
    }

    public static function syncAdminRouteRewrite(string $route): bool {
        $htaccessPath = ROOT_PATH . '.htaccess';
        if (!is_file($htaccessPath)) {
            return false;
        }

        if (!is_writable($htaccessPath)) {
            @chmod($htaccessPath, 0664);
        }

        if (!is_writable($htaccessPath)) {
            return false;
        }

        $content = file_get_contents($htaccessPath);
        if ($content === false) {
            return false;
        }

        $route = strtolower(trim($route));
        if ($route === 'admin') {
            $route = '';
        }

        $baseUrl = rtrim(BASE_URL, '/');
        $parsedBase = parse_url($baseUrl);
        $basePath = $parsedBase['path'] ?? '/';
        if ($basePath === '') {
            $basePath = '/';
        }
        if ($basePath[0] !== '/') {
            $basePath = '/' . $basePath;
        }
        if (substr($basePath, -1) !== '/') {
            $basePath .= '/';
        }

        $redirectTarget = $basePath;

        $blockedRaw = Settings::get('admin_route_blocklist', '[]');
        $blockedAliases = json_decode($blockedRaw, true);
        if (!is_array($blockedAliases)) {
            $blockedAliases = [];
        }
        $blockedAliases = array_map(function ($alias) {
            $alias = strtolower(trim((string)$alias));
            return preg_replace('/[^a-z0-9]/', '', $alias);
        }, $blockedAliases);
        $blockedAliases = array_values(array_filter(array_unique($blockedAliases), function ($alias) use ($route) {
            if ($alias === '' || $alias === $route) {
                return false;
            }
            return true;
        }));

        $redirectLines = [];
        $blockLines = [];
        if ($route !== '') {
            $patternRoute = preg_quote($route, '/');
            $blockLines[] = 'RewriteRule ^' . $patternRoute . '/?$ admin/index.php?hash=' . $route . ' [L,QSA]';
            $blockLines[] = 'RewriteRule ^' . $patternRoute . '/index\.php$ admin/index.php?hash=' . $route . ' [L,QSA]';
            $blockLines[] = 'RewriteRule ^' . $patternRoute . '/dashboard/?$ admin/dashboard.php?hash=' . $route . ' [L,QSA]';
            $blockLines[] = 'RewriteRule ^' . $patternRoute . '/dashboard\.php$ admin/dashboard.php?hash=' . $route . ' [L,QSA]';
            $blockLines[] = 'RewriteRule ^' . $patternRoute . '/(css|js|images|fonts|uploads|assets|vendor|storage)/(.*)$ admin/$1/$2 [L,QSA]';
            $blockLines[] = 'RewriteRule ^' . $patternRoute . '/api/(.*)$ admin/api/$1 [L,QSA]';
            $blockLines[] = 'RewriteRule ^' . $patternRoute . '/.*$ ' . $redirectTarget . ' [R=302,L]';
            $redirectLines[] = 'RedirectMatch 302 ^admin(?:/.*)?$ ' . $redirectTarget;
        } else {
            $blockLines[] = '# (default admin route)';
        }

        foreach ($blockedAliases as $blockedAlias) {
            $patternBlocked = preg_quote($blockedAlias, '/');
            if ($patternBlocked === '') {
                continue;
            }
            $redirectLines[] = 'RedirectMatch 302 ^' . $patternBlocked . '(?:/.*)?$ ' . $redirectTarget;
        }

        $blockContent = array_merge($redirectLines, $blockLines);
        $block = '# BEGIN ADMIN_ROUTE' . PHP_EOL
            . implode(PHP_EOL, $blockContent) . PHP_EOL
            . '# END ADMIN_ROUTE';

        $pattern = '/# BEGIN ADMIN_ROUTE.*?# END ADMIN_ROUTE/s';
        if (!preg_match($pattern, $content)) {
            return false;
        }

        $replacement = strtr($block, [
            '$' => '\$',
            '&' => '\&'
        ]);
        $updated = preg_replace($pattern, $replacement, $content, 1);
        if ($updated === null) {
            return false;
        }

        $written = file_put_contents($htaccessPath, $updated);
        return $written !== false;
    }
    
    public static function readSpreadsheet(array $file, array &$warnings = [], ?string &$errorMessage = null): array {
        $errorMessage = null;
        if (!is_array($file) || !isset($file['tmp_name'])) {
            $errorMessage = 'Tệp không hợp lệ.';
            return [];
        }
        if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            $errorMessage = 'Không thể tải tệp lên (mã lỗi ' . ($file['error'] ?? 'unknown') . ').';
            return [];
        }
        if (!is_file($file['tmp_name'])) {
            $errorMessage = 'Không tìm thấy tệp tạm.';
            return [];
        }

        $originalExt = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
        $ext = $originalExt;
        $formatMismatch = false;

        $detectedMime = function_exists('mime_content_type') ? (string)@mime_content_type($file['tmp_name']) : '';
        $signature = '';
        $fh = @fopen($file['tmp_name'], 'rb');
        if (is_resource($fh)) {
            $signature = (string)fread($fh, 4);
            fclose($fh);
        }
        $isZip = strncmp($signature, "PK\x03\x04", 4) === 0;
        $isSpreadsheetMime = $detectedMime !== '' && preg_match('/spreadsheet|excel|officedocument/i', $detectedMime);
        $isTextMime = $detectedMime !== '' && preg_match('/text|csv|plain/i', $detectedMime);

        if ($isZip || $isSpreadsheetMime) {
            if ($ext !== 'xlsx') {
                $ext = 'xlsx';
                $formatMismatch = true;
            }
        } elseif ($isTextMime && $ext !== 'csv') {
            $ext = 'csv';
            $formatMismatch = true;
        }

        if (in_array($ext, ['xlsm', 'xltx', 'xltm', 'xlam'], true)) {
            $ext = 'xlsx';
            $formatMismatch = true;
        } elseif (in_array($ext, ['tsv', 'txt'], true)) {
            $ext = 'csv';
            $formatMismatch = true;
        }

        $readerType = null;
        if ($ext === 'csv') {
            $readerType = 'Csv';
        } elseif ($ext === 'xlsx') {
            $readerType = 'Xlsx';
        } elseif ($ext === 'xls') {
            $readerType = 'Xls';
        }

        if ($readerType === null) {
            $errorMessage = 'Chỉ hỗ trợ import file CSV, XLSX hoặc XLS.';
            return [];
        }

        try {
            // Kiểm tra file có dữ liệu không (đặc biệt với CSV)
            if ($readerType === 'Csv') {
                $fileHandle = @fopen($file['tmp_name'], 'rb');
                if ($fileHandle === false) {
                    $errorMessage = 'Không thể mở file để đọc.';
                    return [];
                }
                $firstBytes = fread($fileHandle, 100);
                fclose($fileHandle);
                
                if ($firstBytes === false || trim($firstBytes) === '') {
                    $errorMessage = 'File CSV trống hoặc không có dữ liệu.';
                    return [];
                }
                
                error_log('CSV file check - First 100 bytes: ' . substr($firstBytes, 0, 100));
            }
            
            $reader = IOFactory::createReader($readerType);
            $reader->setReadDataOnly(true);
            
            if ($readerType === 'Csv') {
                // Cấu hình CSV reader
                if (method_exists($reader, 'setDelimiter')) {
                    $reader->setDelimiter(',');
                }
                if (method_exists($reader, 'setEnclosure')) {
                    $reader->setEnclosure('"');
                }
                if (method_exists($reader, 'setSheetIndex')) {
                    $reader->setSheetIndex(0);
                }
                // Thử detect input encoding
                if (method_exists($reader, 'setInputEncoding')) {
                    // Kiểm tra BOM UTF-8
                    $fileHandle = @fopen($file['tmp_name'], 'rb');
                    if ($fileHandle !== false) {
                        $bomCheck = fread($fileHandle, 3);
                        fclose($fileHandle);
                        if ($bomCheck === "\xEF\xBB\xBF") {
                            $reader->setInputEncoding('UTF-8');
                        } else {
                            // Thử UTF-8, nếu không được thì fallback về CP1252 hoặc auto
                            $reader->setInputEncoding('UTF-8');
                        }
                    }
                }
            }
            
            $spreadsheet = $reader->load($file['tmp_name']);
            $worksheet = $spreadsheet->getSheet(0);
            $rows = $worksheet->toArray(null, true, true, false);
        } catch (\PhpOffice\PhpSpreadsheet\Reader\Exception $e) {
            // Fallback: nếu CSV reader fail, thử parse CSV thủ công
            if ($readerType === 'Csv') {
                error_log('PhpSpreadsheet CSV reader failed, trying manual CSV parsing: ' . $e->getMessage());
                try {
                    $rows = self::parseCsvManually($file['tmp_name']);
                    if (!empty($rows)) {
                        error_log('Manual CSV parsing successful, got ' . count($rows) . ' rows');
                        $warnings[] = 'File được đọc bằng phương pháp thay thế.';
                    } else {
                        throw new \Exception('Manual CSV parsing returned empty');
                    }
                } catch (\Throwable $fallbackError) {
                    $errorMessage = 'Không thể đọc nội dung tệp CSV: ' . $e->getMessage() . '. Vui lòng kiểm tra file có đúng định dạng CSV (UTF-8, delimiter = dấu phẩy) không.';
                    error_log('PhpSpreadsheet Reader error: ' . $e->getMessage() . ' | Fallback error: ' . $fallbackError->getMessage() . ' | File: ' . ($file['name'] ?? 'unknown'));
                    return [];
                }
            } else {
                $errorMessage = 'Không thể đọc nội dung tệp: ' . $e->getMessage() . '. Vui lòng kiểm tra file có đúng định dạng CSV/Excel không.';
                error_log('PhpSpreadsheet Reader error: ' . $e->getMessage() . ' | File: ' . ($file['name'] ?? 'unknown') . ' | Type: ' . $readerType);
                return [];
            }
        } catch (\Throwable $e) {
            // Fallback: nếu CSV reader fail, thử parse CSV thủ công
            if ($readerType === 'Csv') {
                error_log('Spreadsheet read error, trying manual CSV parsing: ' . $e->getMessage());
                try {
                    $rows = self::parseCsvManually($file['tmp_name']);
                    if (!empty($rows)) {
                        error_log('Manual CSV parsing successful, got ' . count($rows) . ' rows');
                        $warnings[] = 'File được đọc bằng phương pháp thay thế.';
                    } else {
                        throw new \Exception('Manual CSV parsing returned empty');
                    }
                } catch (\Throwable $fallbackError) {
                    $errorMessage = 'Không thể đọc nội dung tệp CSV: ' . $e->getMessage() . '. Vui lòng kiểm tra file có đúng định dạng CSV (UTF-8, delimiter = dấu phẩy) không.';
                    error_log('Spreadsheet read error: ' . $e->getMessage() . ' | Fallback error: ' . $fallbackError->getMessage() . ' | File: ' . ($file['name'] ?? 'unknown') . ' | Type: ' . $readerType);
                    return [];
                }
            } else {
                $errorMessage = 'Không thể đọc nội dung tệp: ' . $e->getMessage() . '. Vui lòng kiểm tra file có đúng định dạng CSV/Excel không.';
                error_log('Spreadsheet read error: ' . $e->getMessage() . ' | File: ' . ($file['name'] ?? 'unknown') . ' | Type: ' . $readerType . ' | Trace: ' . substr($e->getTraceAsString(), 0, 500));
                return [];
            }
        }

        if (!is_array($rows)) {
            $errorMessage = 'Tệp không chứa dữ liệu.';
            return [];
        }

        $normalizer = static function ($value) {
            if (is_string($value)) {
                if (substr($value, 0, 3) === "\xEF\xBB\xBF") {
                    $value = substr($value, 3);
                }
                $value = str_replace("\xC2\xA0", ' ', $value);
            }
            if (is_scalar($value)) {
                return trim((string)$value);
            }
            return '';
        };

        $normalizedRows = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $normalizedRows[] = array_map($normalizer, $row);
        }

        while (!empty($normalizedRows) && count(array_filter($normalizedRows[0], static fn($v) => trim((string)$v) !== '')) === 0) {
            array_shift($normalizedRows);
        }

        if ($formatMismatch) {
            $warnings[] = sprintf('Phần mở rộng tệp không khớp nội dung, hệ thống đã đọc ở định dạng %s.', strtoupper($ext));
        }

        return $normalizedRows;
    }

    public static function normalizeSpreadsheetHeader(array $header): array {
        $result = [];
        foreach ($header as $idx => $value) {
            $cleanValue = (string)$value;
            if (substr($cleanValue, 0, 3) === "\xEF\xBB\xBF") {
                $cleanValue = substr($cleanValue, 3);
            }
            $result[$idx] = trim(str_replace("\xC2\xA0", ' ', $cleanValue));
        }
        return $result;
    }

    public static function buildSpreadsheetHeaderIndex(array $header): array {
        $index = [];
        foreach ($header as $idx => $value) {
            $normalized = self::normalizeSpreadsheetKey((string)$value);
            if ($normalized === '') {
                $normalized = self::normalizeSpreadsheetKey(trim(str_replace("\xC2\xA0", ' ', (string)$value)));
            }
            if ($normalized !== '' && !isset($index[$normalized])) {
                $index[$normalized] = $idx;
            }
        }
        return $index;
    }

    public static function resolveSpreadsheetColumn(array $index, array $candidates, array $headerOriginal = null): ?int {
        foreach ($candidates as $candidate) {
            $normalized = self::normalizeSpreadsheetKey((string)$candidate);
            if ($normalized !== '' && isset($index[$normalized])) {
                return $index[$normalized];
            }
        }

        if ($headerOriginal !== null) {
            foreach ($candidates as $candidate) {
                $candidateNormalized = self::normalizeSpreadsheetKey((string)$candidate);
                if ($candidateNormalized === '') {
                    continue;
                }
                foreach ($headerOriginal as $idx => $value) {
                    $headerNormalized = self::normalizeSpreadsheetKey((string)$value);
                    if ($headerNormalized === '') {
                        continue;
                    }
                    if (strpos($headerNormalized, $candidateNormalized) !== false || strpos($candidateNormalized, $headerNormalized) !== false) {
                        return $idx;
                    }
                }
            }
        }

        return null;
    }

    private static function normalizeSpreadsheetKey(string $value): string {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        $value = preg_replace('/\x{FEFF}/u', '', $value);
        $value = strtolower($value);
        if (function_exists('iconv')) {
            $converted = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
            if ($converted !== false && $converted !== null) {
                $value = $converted;
            }
        }
        $value = str_replace([' ', '-', '.', '/', '\\'], '', $value);
        return preg_replace('/[^a-z0-9_]+/i', '', $value) ?? '';
    }

    public static function generateSlug($string) {
        $string = strtolower($string);
        $string = preg_replace('/[^a-z0-9-]/', '-', $string);
        $string = preg_replace('/-+/', '-', $string);
        return trim($string, '-');
    }

    public static function ensureUtf8($value): string {
        if ($value === null) {
            return '';
        }
        if (is_string($value)) {
            if ($value === '') {
                return '';
            }
            if (preg_match('//u', $value)) {
                return $value;
            }
            if (function_exists('mb_detect_encoding')) {
                $encoding = mb_detect_encoding($value, ['UTF-8', 'UTF-16', 'UTF-32', 'ISO-8859-1', 'CP1258', 'CP1252'], true);
                if ($encoding) {
                    return mb_convert_encoding($value, 'UTF-8', $encoding);
                }
            }
            if (function_exists('iconv')) {
                $converted = @iconv('UTF-8', 'UTF-8//IGNORE', $value);
                if ($converted !== false) {
                    return $converted;
                }
            }
            return $value;
        }
        if (is_numeric($value)) {
            return (string)$value;
        }
        return '';
    }
    
    /**
     * Parse CSV file manually as fallback when PhpSpreadsheet fails
     */
    private static function parseCsvManually(string $filepath): array {
        $rows = [];
        $handle = @fopen($filepath, 'rb');
        if ($handle === false) {
            throw new \Exception('Cannot open CSV file');
        }
        
        // Skip BOM if present
        $bomCheck = fread($handle, 3);
        if ($bomCheck !== "\xEF\xBB\xBF") {
            rewind($handle);
        }
        
        $lineNumber = 0;
        while (($line = fgets($handle)) !== false) {
            $lineNumber++;
            $line = rtrim($line, "\r\n");
            if (trim($line) === '') {
                continue; // Skip empty lines
            }
            
            // Parse CSV line manually (handle quotes and commas)
            $columns = str_getcsv($line, ',', '"');
            
            // Clean up columns
            $columns = array_map(function($col) {
                // Remove BOM and non-breaking spaces
                $col = str_replace(["\xEF\xBB\xBF", "\xC2\xA0"], '', $col);
                return trim($col);
            }, $columns);
            
            if (!empty($columns)) {
                $rows[] = $columns;
            }
        }
        
        fclose($handle);
        
        if (empty($rows)) {
            throw new \Exception('CSV file is empty or has no valid data');
        }
        
        return $rows;
    }
}

