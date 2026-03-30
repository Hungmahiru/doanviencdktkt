<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../secure-access.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit;
}

$apiKey = $_ENV['GEMINI_API_KEY'] ?? '';
if ($apiKey === '') {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Gemini API key chưa được cấu hình.']);
    exit;
}

$rawBody = file_get_contents('php://input');
$payload = json_decode($rawBody, true);
if (!is_array($payload)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Invalid payload']);
    exit;
}

$prompt = trim((string)($payload['prompt'] ?? ''));
if ($prompt === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Missing prompt']);
    exit;
}

$contextSections = [];

$promptLower = mb_strtolower($prompt, 'UTF-8');
$promptAscii = $promptLower;
$transliterated = @iconv('UTF-8', 'ASCII//TRANSLIT', $promptLower);
if ($transliterated !== false) {
    $promptAscii = $transliterated;
}

$requestedCategories = [];
$categoryMap = [
    'activities' => ['hoạt động', 'hoat dong', 'activity', 'activities', 'hoat dong moi', 'hoạt động mới'],
    'news' => ['tin tức', 'tin tuc', 'news', 'tin tu', 'tin moi', 'tin mới', 'tin moi nhat', 'tin mới nhất'],
    'documents' => ['tài liệu', 'tai lieu', 'document', 'documents', 'tai lieu moi', 'tài liệu mới'],
    'training' => ['điểm rèn luyện', 'diem ren luyen', 'điểm', 'diem', 'training score', 'training scores', 'điểm rèn luyện của tôi', 'diem ren luyen cua toi']
];

foreach ($categoryMap as $category => $keywords) {
    foreach ($keywords as $keyword) {
        if (str_contains($promptLower, $keyword) || str_contains($promptAscii, $keyword)) {
            $requestedCategories[$category] = true;
            break;
        }
    }
}

$filterContext = !empty($requestedCategories);
$includeNews = isset($requestedCategories['news']);
$includeDocuments = isset($requestedCategories['documents']);
$includeActivities = isset($requestedCategories['activities']);
$includeTrainingScores = isset($requestedCategories['training']);

$studentPattern = '/(?:m[ãa]?\\s*)?(?:sinh\\s*vi[eê]n|sv|mssv|ma\\s*sv)\\s*(?:[:\\-#]?\\s*)?([a-z0-9\\-]{3,})/iu';
$studentCodeMatches = [];
preg_match_all($studentPattern, $prompt, $studentCodeMatches);
if (empty($studentCodeMatches[1])) {
    preg_match_all($studentPattern, $promptAscii, $studentCodeMatches);
}
$requestedStudentCodes = [];
if (!empty($studentCodeMatches[1])) {
    foreach ($studentCodeMatches[1] as $code) {
        $normalized = strtoupper(trim($code));
        if ($normalized !== '') {
            $requestedStudentCodes[$normalized] = true;
        }
    }
}
$requestedStudentCodes = array_slice(array_keys($requestedStudentCodes), 0, 3);
$includeStudents = !empty($requestedStudentCodes);
$includeCurrentUserProfile = false;

if (!$includeStudents) {
    $selfKeywords = [
        'của tôi',
        'cua toi',
        'của mình',
        'cua minh',
        'thông tin của tôi',
        'thong tin cua toi',
        'hồ sơ của tôi',
        'ho so cua toi',
        'profile của tôi',
        'profile cua toi',
    ];
    foreach ($selfKeywords as $phrase) {
        if (str_contains($promptLower, $phrase) || str_contains($promptAscii, $phrase)) {
            $includeCurrentUserProfile = true;
            break;
        }
    }
}

$activitySearchTerms = [];
$activityIdRequests = [];
if ($includeActivities) {
    $quotedPattern = '/["“”](.+?)["“”]/u';
    if (preg_match_all($quotedPattern, $prompt, $quoteMatches)) {
        foreach ($quoteMatches[1] as $term) {
            $term = trim($term);
            if (mb_strlen($term, 'UTF-8') >= 3) {
                $activitySearchTerms[] = $term;
            }
        }
    }

    $activityPhrasePattern = '/hoạt\s*động\s+(?:số|so|mã|ma|#)?\s*([0-9]{1,5}|[^\.,\n]+)/iu';
    if (preg_match_all($activityPhrasePattern, $prompt, $activityMatches)) {
        foreach ($activityMatches[1] as $match) {
            $match = trim($match);
            if ($match === '') {
                continue;
            }
            if (ctype_digit($match)) {
                $activityIdRequests[] = (int)$match;
            } elseif (mb_strlen($match, 'UTF-8') >= 3) {
                $activitySearchTerms[] = $match;
            }
        }
    }

    $activityIdPattern = '/#\s*([0-9]{1,5})/u';
    if (preg_match_all($activityIdPattern, $prompt, $idMatches)) {
        foreach ($idMatches[1] as $id) {
            $activityIdRequests[] = (int)$id;
        }
    }

    $activitySearchTerms = array_values(array_unique($activitySearchTerms));
    $activityIdRequests = array_values(array_unique(array_filter($activityIdRequests)));
}

$newsItems = [];
$documentItems = [];
$activityItems = [];
$studentItems = [];
$trainingItems = [];
$missingStudentCodes = [];
$hasActivityContext = false;
$latestActivitySummary = '';

$buildPublicUploadUrl = static function (?string $rawPath): string {
    $path = trim((string)$rawPath);
    if ($path === '') {
        return '';
    }
    if (preg_match('#^https?://#i', $path)) {
        return $path;
    }
    $path = str_replace('\\', '/', $path);
    $path = preg_replace('#^/?public/#i', '', $path);
    $path = preg_replace('#^/?uploads/#i', '', $path);
    return rtrim(BASE_URL, '/') . '/public/uploads/' . ltrim($path, '/');
};

try {
    $db = Database::getInstance()->getConnection();

    if ($includeNews) {
        $newsStmt = $db->query("SELECT id, title, upload_date FROM tintuc WHERE is_visible = 1 ORDER BY upload_date DESC LIMIT 5");
        $newsItems = $newsStmt ? $newsStmt->fetchAll() : [];
        if (!empty($newsItems)) {
            $newsLines = [];
            $now = time();
            foreach ($newsItems as $index => $item) {
                $date = '';
                $relativeTime = '';
                if (!empty($item['upload_date'])) {
                    $timestamp = strtotime($item['upload_date']);
                    if ($timestamp !== false) {
                        $date = date('d/m/Y', $timestamp);
                        $diff = $now - $timestamp;
                        $days = floor($diff / 86400);
                        if ($days === 0) {
                            $relativeTime = ' (hôm nay)';
                        } elseif ($days === 1) {
                            $relativeTime = ' (hôm qua)';
                        } elseif ($days < 7) {
                            $relativeTime = " ({$days} ngày trước)";
                        } elseif ($days < 30) {
                            $weeks = floor($days / 7);
                            $relativeTime = " ({$weeks} tuần trước)";
                        } elseif ($days < 365) {
                            $months = floor($days / 30);
                            $relativeTime = " ({$months} tháng trước)";
                        }
                    }
                }
                $label = $item['title'] ?? '';
                if ($label !== '') {
                    $dateText = $date !== '' ? "{$date}{$relativeTime}" : '';
                    $newsLines[] = sprintf(
                        '%s%s',
                        $dateText !== '' ? "{$dateText}: " : '',
                        $label
                    );
                    $newsItems[$index]['friendly_date'] = $date;
                    $newsItems[$index]['resolved_url'] = BASE_URL . PublicAccess::buildUrl('news', ['id' => (int)$item['id']]);
                }
            }
            if (!empty($newsLines)) {
                $contextSections[] = "Tin tức mới nhất:\n- " . implode("\n- ", $newsLines);
            }
        }
    }

    if ($includeDocuments) {
        $documentStmt = $db->query("SELECT id, tieu_de, ngay_dang, noi_dung, hinh_anh FROM tai_lieu WHERE hien_thi = 1 ORDER BY ngay_dang DESC LIMIT 5");
        $documentItems = $documentStmt ? $documentStmt->fetchAll() : [];
        if (!empty($documentItems)) {
            $documentLines = [];
            $now = time();
            foreach ($documentItems as $index => $item) {
                $date = '';
                $relativeTime = '';
                if (!empty($item['ngay_dang'])) {
                    $timestamp = strtotime($item['ngay_dang']);
                    if ($timestamp !== false) {
                        $date = date('d/m/Y', $timestamp);
                        $diff = $now - $timestamp;
                        $days = floor($diff / 86400);
                        if ($days === 0) {
                            $relativeTime = ' (hôm nay)';
                        } elseif ($days === 1) {
                            $relativeTime = ' (hôm qua)';
                        } elseif ($days < 7) {
                            $relativeTime = " ({$days} ngày trước)";
                        } elseif ($days < 30) {
                            $weeks = floor($days / 7);
                            $relativeTime = " ({$weeks} tuần trước)";
                        } elseif ($days < 365) {
                            $months = floor($days / 30);
                            $relativeTime = " ({$months} tháng trước)";
                        }
                    }
                }
                $label = $item['tieu_de'] ?? '';
                if ($label !== '') {
                    $dateText = $date !== '' ? "{$date}{$relativeTime}" : '';
                    $documentLines[] = sprintf(
                        '%s%s',
                        $dateText !== '' ? "{$dateText}: " : '',
                        $label
                    );
                    $documentItems[$index]['friendly_date'] = $date;
                    $documentItems[$index]['resolved_url'] = BASE_URL . PublicAccess::buildUrl('documents', ['id' => (int)$item['id']]);
                }
            }
            if (!empty($documentLines)) {
                $contextSections[] = "Tài liệu đang phát hành:\n- " . implode("\n- ", $documentLines);
            }
        }
    }

    if ($includeActivities) {
        $activityMap = [];
        $activityStmt = $db->query("SELECT id, ten_hoatdong, ngay_dienra, diem, mota FROM hoatdong ORDER BY ngay_dienra DESC, id DESC LIMIT 5");
        $latestActivities = $activityStmt ? $activityStmt->fetchAll() : [];
        foreach ($latestActivities as $row) {
            $row['resolved_url'] = BASE_URL . PublicAccess::buildUrl('activities', ['highlight' => (int)$row['id']]);
            $activityMap[(int)$row['id']] = $row;
        }

        if (!empty($activityIdRequests)) {
            $activityByIdStmt = $db->prepare("SELECT id, ten_hoatdong, ngay_dienra, diem, mota FROM hoatdong WHERE id = ? LIMIT 1");
            foreach ($activityIdRequests as $activityId) {
                $activityByIdStmt->execute([$activityId]);
                $row = $activityByIdStmt->fetch();
                if ($row) {
                    $row['resolved_url'] = BASE_URL . PublicAccess::buildUrl('activities', ['highlight' => (int)$row['id']]);
                    $activityMap[(int)$row['id']] = $row;
                }
            }
        }

        if (!empty($activitySearchTerms)) {
            $activitySearchStmt = $db->prepare("
                SELECT id, ten_hoatdong, ngay_dienra, diem, mota
                FROM hoatdong
                WHERE (LOWER(ten_hoatdong) LIKE ? OR LOWER(mota) LIKE ?)
                ORDER BY ngay_dienra DESC, id DESC
                LIMIT 5
            ");
            foreach ($activitySearchTerms as $term) {
                $like = '%' . mb_strtolower($term, 'UTF-8') . '%';
                $activitySearchStmt->execute([$like, $like]);
                $rows = $activitySearchStmt->fetchAll();
                foreach ($rows as $row) {
                    $row['resolved_url'] = BASE_URL . PublicAccess::buildUrl('activities', ['highlight' => (int)$row['id']]);
                    $activityMap[(int)$row['id']] = $row;
                }
            }
        }

        $activityItems = array_values($activityMap);
        usort($activityItems, static function ($a, $b) {
            $dateA = $a['ngay_dienra'] ?? '';
            $dateB = $b['ngay_dienra'] ?? '';
            if ($dateA === $dateB) {
                return ($b['id'] ?? 0) <=> ($a['id'] ?? 0);
            }
            return strcmp($dateB, $dateA);
        });

        if (!empty($activityItems)) {
            $latestActivity = $activityItems[0];
            $date = '';
            $relativeTime = '';
            $now = time();
            if (!empty($latestActivity['ngay_dienra'])) {
                $timestamp = strtotime($latestActivity['ngay_dienra']);
                if ($timestamp !== false) {
                    $date = date('d/m/Y', $timestamp);
                    $diff = $timestamp - $now;
                    $days = floor(abs($diff) / 86400);
                    if ($diff < 0) {
                        if ($days === 0) {
                            $relativeTime = ' (đã diễn ra hôm nay)';
                        } elseif ($days === 1) {
                            $relativeTime = ' (đã diễn ra hôm qua)';
                        } elseif ($days < 7) {
                            $relativeTime = " (đã diễn ra {$days} ngày trước)";
                        } elseif ($days < 30) {
                            $weeks = floor($days / 7);
                            $relativeTime = " (đã diễn ra {$weeks} tuần trước)";
                        } elseif ($days < 365) {
                            $months = floor($days / 30);
                            $relativeTime = " (đã diễn ra {$months} tháng trước)";
                        }
                    } else {
                        if ($days === 0) {
                            $relativeTime = ' (diễn ra hôm nay)';
                        } elseif ($days === 1) {
                            $relativeTime = ' (diễn ra ngày mai)';
                        } elseif ($days < 7) {
                            $relativeTime = " (diễn ra sau {$days} ngày)";
                        } elseif ($days < 30) {
                            $weeks = floor($days / 7);
                            $relativeTime = " (diễn ra sau {$weeks} tuần)";
                        } elseif ($days < 365) {
                            $months = floor($days / 30);
                            $relativeTime = " (diễn ra sau {$months} tháng)";
                        }
                    }
                }
            }
            $label = $latestActivity['ten_hoatdong'] ?? '';
            $score = isset($latestActivity['diem']) ? (float)$latestActivity['diem'] : null;
            $scoreText = ($score !== null && $score > 0) ? "+{$score} điểm" : '';
            $description = '';
            if (!empty($latestActivity['mota'])) {
                $description = strip_tags((string)$latestActivity['mota']);
                $description = preg_replace('/\s+/', ' ', $description);
                $description = trim($description);
            }
            $activityUrl = BASE_URL . PublicAccess::buildUrl('activities', ['highlight' => (int)$latestActivity['id']]);

            $dateText = $date !== '' ? "{$date}{$relativeTime}" : '';
            $activityLines = [
                "Tên: {$label}",
                $dateText !== '' ? "Diễn ra: {$dateText}" : null,
                $scoreText !== '' ? "Điểm thưởng: {$scoreText}" : null,
                $description !== '' ? "Mô tả: {$description}" : null
            ];
            $activityLines = array_values(array_filter($activityLines));
            if (!empty($activityLines)) {
                $contextTitle = (!empty($activitySearchTerms) || !empty($activityIdRequests))
                    ? 'Hoạt động liên quan:'
                    : 'Hoạt động mới nhất:';
                $contextSections[] = "{$contextTitle}\n- " . implode("\n- ", $activityLines);
                $hasActivityContext = true;
            }
            $latestActivitySummaryParts = [];
            if ($label !== '') {
                $latestActivitySummaryParts[] = $label;
            }
            if ($dateText !== '') {
                $latestActivitySummaryParts[] = "diễn ra {$dateText}";
            }
            if ($scoreText !== '') {
                $latestActivitySummaryParts[] = "điểm thưởng {$scoreText}";
            }
            if ($description !== '') {
                $latestActivitySummaryParts[] = $description;
            }
            $latestActivitySummary = implode('; ', $latestActivitySummaryParts);
            $activityItems[0]['friendly_date'] = $date;
            $activityItems[0]['friendly_score'] = $scoreText;
            $activityItems[0]['resolved_url'] = $activityUrl;
        }
    }

    if ($includeStudents || $includeCurrentUserProfile) {
        $studentByCodeStmt = $db->prepare("
            SELECT
                sv.id,
                sv.ma_sinhvien,
                sv.hoten,
                sv.ngay_sinh,
                sv.gioi_tinh,
                sv.email,
                sv.sdt,
                sv.trang_thai,
                l.ten_lop,
                k.ten_khoa
            FROM sinhvien sv
            LEFT JOIN lop l ON sv.id_lop = l.id
            LEFT JOIN khoa k ON l.id_khoa = k.id
            WHERE UPPER(sv.ma_sinhvien) = :code
            LIMIT 1
        ");
        $studentByIdStmt = $db->prepare("
            SELECT
                sv.id,
                sv.ma_sinhvien,
                sv.hoten,
                sv.ngay_sinh,
                sv.gioi_tinh,
                sv.email,
                sv.sdt,
                sv.trang_thai,
                l.ten_lop,
                k.ten_khoa
            FROM sinhvien sv
            LEFT JOIN lop l ON sv.id_lop = l.id
            LEFT JOIN khoa k ON l.id_khoa = k.id
            WHERE sv.id = ?
            LIMIT 1
        ");
        $studentLines = [];
        foreach ($requestedStudentCodes as $code) {
            $studentByCodeStmt->execute([':code' => $code]);
            $row = $studentByCodeStmt->fetch();
            if ($row) {
                $friendlyDob = '';
                if (!empty($row['ngay_sinh'])) {
                    $timestamp = strtotime($row['ngay_sinh']);
                    if ($timestamp !== false) {
                        $friendlyDob = date('d/m/Y', $timestamp);
                    }
                }
                $friendlyGender = '';
                if (!empty($row['gioi_tinh'])) {
                    $genderLower = mb_strtolower($row['gioi_tinh'], 'UTF-8');
                    if (in_array($genderLower, ['nam', 'male', 'm'], true)) {
                        $friendlyGender = 'Nam';
                    } elseif (in_array($genderLower, ['nữ', 'nu', 'female', 'f'], true)) {
                        $friendlyGender = 'Nữ';
                    } else {
                        $friendlyGender = $row['gioi_tinh'];
                    }
                }
                $classLabel = $row['ten_lop'] ?? $row['id_lop'] ?? '';
                $studentItems[] = [
                    'ma_sinhvien' => $row['ma_sinhvien'],
                    'hoten' => $row['hoten'],
                    'ngay_sinh' => $row['ngay_sinh'],
                    'friendly_birthdate' => $friendlyDob,
                    'gioi_tinh' => $row['gioi_tinh'],
                    'friendly_gender' => $friendlyGender,
                    'lop' => $classLabel,
                    'khoa' => $row['ten_khoa'] ?? '',
                    'email' => $row['email'],
                    'sdt' => $row['sdt'],
                    'trang_thai' => $row['trang_thai']
                ];

                $parts = [
                    "MSSV {$row['ma_sinhvien']}",
                    $row['hoten'] !== '' ? "Họ tên: {$row['hoten']}" : null,
                    $friendlyDob !== '' ? "Ngày sinh: {$friendlyDob}" : null,
                    $friendlyGender !== '' ? "Giới tính: {$friendlyGender}" : null,
                    $classLabel !== '' ? "Lớp: {$classLabel}" : null,
                    !empty($row['trang_thai']) ? "Trạng thái: {$row['trang_thai']}" : null
                ];
                $parts = array_values(array_filter($parts));
                if (!empty($parts)) {
                    $studentLines[] = implode(' | ', $parts);
                }
            } else {
                $missingStudentCodes[] = $code;
            }
        }

        if ($includeCurrentUserProfile) {
            $currentUserId = (int)($_SESSION['user_id'] ?? 0);
            if ($currentUserId > 0) {
                $studentByIdStmt->execute([$currentUserId]);
                $row = $studentByIdStmt->fetch();
                if ($row) {
                    $friendlyDob = '';
                    if (!empty($row['ngay_sinh'])) {
                        $timestamp = strtotime($row['ngay_sinh']);
                        if ($timestamp !== false) {
                            $friendlyDob = date('d/m/Y', $timestamp);
                        }
                    }
                    $friendlyGender = '';
                    if (!empty($row['gioi_tinh'])) {
                        $genderLower = mb_strtolower($row['gioi_tinh'], 'UTF-8');
                        if (in_array($genderLower, ['nam', 'male', 'm'], true)) {
                            $friendlyGender = 'Nam';
                        } elseif (in_array($genderLower, ['nữ', 'nu', 'female', 'f'], true)) {
                            $friendlyGender = 'Nữ';
                        } else {
                            $friendlyGender = $row['gioi_tinh'];
                        }
                    }
                    $classLabel = $row['ten_lop'] ?? $row['id_lop'] ?? '';

                    $studentItems[] = [
                        'ma_sinhvien' => $row['ma_sinhvien'],
                        'hoten' => $row['hoten'],
                        'ngay_sinh' => $row['ngay_sinh'],
                        'friendly_birthdate' => $friendlyDob,
                        'gioi_tinh' => $row['gioi_tinh'],
                        'friendly_gender' => $friendlyGender,
                        'lop' => $classLabel,
                        'khoa' => $row['ten_khoa'] ?? '',
                        'email' => $row['email'],
                        'sdt' => $row['sdt'],
                        'trang_thai' => $row['trang_thai'],
                        'own_profile' => true,
                    ];

                    $parts = [
                        "Thông tin của bạn",
                        $row['ma_sinhvien'] ? "MSSV {$row['ma_sinhvien']}" : null,
                        $row['hoten'] !== '' ? "Họ tên: {$row['hoten']}" : null,
                        $friendlyDob !== '' ? "Ngày sinh: {$friendlyDob}" : null,
                        $friendlyGender !== '' ? "Giới tính: {$friendlyGender}" : null,
                        $classLabel !== '' ? "Lớp: {$classLabel}" : null,
                        !empty($row['trang_thai']) ? "Trạng thái: {$row['trang_thai']}" : null
                    ];
                    $parts = array_values(array_filter($parts));
                    if (!empty($parts)) {
                        $studentLines[] = implode(' | ', $parts);
                    }
                }
            }
        }

        if (!empty($studentLines)) {
            $contextSections[] = "Tra cứu sinh viên:\n- " . implode("\n- ", $studentLines);
        }
        if (!empty($missingStudentCodes)) {
            $contextSections[] = "Không tìm thấy sinh viên với mã: " . implode(', ', $missingStudentCodes) . '.';
        }
    }

    if ($includeTrainingScores) {
        $userId = (int)($_SESSION['user_id'] ?? 0);
        if ($userId > 0) {
            $trainingStmt = $db->prepare("
                SELECT nam_hoc, diem, ghi_chu 
                FROM diem_doanvien 
                WHERE id_sinhvien = ? 
                ORDER BY nam_hoc DESC, id DESC 
                LIMIT 10
            ");
            $trainingStmt->execute([$userId]);
            $trainingItems = $trainingStmt->fetchAll();
            if (!empty($trainingItems)) {
                $trainingUrl = BASE_URL . PublicAccess::buildUrl('diem');
                $trainingLines = [];
                $totalScore = 0;
                $scoreCount = 0;
                $latestYear = '';
                $latestScore = null;
                
                foreach ($trainingItems as $index => $item) {
                    $year = $item['nam_hoc'] ?? '';
                    $score = isset($item['diem']) ? (float)$item['diem'] : null;
                    $note = !empty($item['ghi_chu']) ? trim((string)$item['ghi_chu']) : '';
                    
                    if ($index === 0) {
                        $latestYear = $year;
                        $latestScore = $score;
                    }
                    
                    if ($score !== null) {
                        $totalScore += $score;
                        $scoreCount++;
                    }
                    
                    $parts = [];
                    if ($year !== '') {
                        $parts[] = "Năm học: {$year}";
                    }
                    if ($score !== null) {
                        $parts[] = "Điểm: {$score}";
                    }
                    if ($note !== '') {
                        $parts[] = "Ghi chú: {$note}";
                    }
                    if (!empty($parts)) {
                        $trainingLines[] = implode(' | ', $parts);
                    }
                    $trainingItems[$index]['resolved_url'] = $trainingUrl;
                    $trainingItems[$index]['nam_hoc'] = $year;
                    $trainingItems[$index]['diem'] = $score;
                }
                
                $summaryParts = [];
                if ($latestYear !== '' && $latestScore !== null) {
                    $summaryParts[] = "Năm học mới nhất ({$latestYear}): {$latestScore} điểm";
                }
                if ($scoreCount > 0) {
                    $averageScore = round($totalScore / $scoreCount, 2);
                    $summaryParts[] = "Điểm trung bình: {$averageScore}";
                    $summaryParts[] = "Tổng số năm học có điểm: {$scoreCount}";
                }
                
                $summaryText = !empty($summaryParts) ? "\nTóm tắt: " . implode(' | ', $summaryParts) : '';
                
                if (!empty($trainingLines)) {
                    $contextSections[] = "Điểm rèn luyện:\n- " . implode("\n- ", $trainingLines) . $summaryText;
                }
            } else {
                $contextSections[] = "Chưa có dữ liệu điểm rèn luyện trong hệ thống.";
            }
        } else {
            $contextSections[] = "Bạn cần đăng nhập để xem điểm rèn luyện. Vui lòng đăng nhập và thử lại.";
        }
    }

    $debugPayload = [
        'timestamp' => date('c'),
        'prompt' => $prompt,
        'filter_context' => $filterContext,
        'requested_categories' => array_keys($requestedCategories),
        'requested_student_codes' => $requestedStudentCodes,
        'has_activity' => $hasActivityContext,
        'latest_activity_summary' => $latestActivitySummary,
        'activity_item' => $activityItems[0] ?? null,
        'students' => $studentItems,
        'missing_students' => $missingStudentCodes,
        'training_items' => $trainingItems
    ];
    $debugFile = ROOT_PATH . 'storage/logs/chatbot-debug.log';
    @file_put_contents($debugFile, json_encode($debugPayload, JSON_UNESCAPED_UNICODE) . PHP_EOL, FILE_APPEND);
} catch (Throwable $e) {
    error_log('chatbot context fetch failed: ' . $e->getMessage());
}

$internalContext = implode("\n\n", $contextSections);

$model = trim($_ENV['GEMINI_MODEL'] ?? '');
if ($model === '') {
    $model = 'gemini-1.5-flash';
}

$baseUrlRaw = trim($_ENV['GEMINI_BASE_URL'] ?? '');
$baseUrl = rtrim($baseUrlRaw !== '' ? $baseUrlRaw : 'https://generativelanguage.googleapis.com/v1', '/');
$endpoint = $baseUrl . '/models/' . rawurlencode($model) . ':generateContent?key=' . urlencode($apiKey);

$currentDateTime = date('d/m/Y H:i:s');
$currentDate = date('d/m/Y');
$currentDayOfWeek = date('l');
$dayOfWeekMap = [
    'Monday' => 'Thứ Hai',
    'Tuesday' => 'Thứ Ba',
    'Wednesday' => 'Thứ Tư',
    'Thursday' => 'Thứ Năm',
    'Friday' => 'Thứ Sáu',
    'Saturday' => 'Thứ Bảy',
    'Sunday' => 'Chủ Nhật'
];
$currentDayOfWeekVi = $dayOfWeekMap[$currentDayOfWeek] ?? $currentDayOfWeek;

$instruction = "Bạn là Trợ lý ảo CDKTKT. Hãy trả lời ngắn gọn, rõ ràng bằng tiếng Việt. Khi dữ liệu nội bộ được cung cấp, hãy ưu tiên dùng đúng các mục liên quan. Nếu không có dữ liệu phù hợp thì nói rõ là chưa có, không thêm mục khác. KHÔNG hiển thị URL. Sau khi trình bày, hãy hỏi người dùng có muốn mở trang chi tiết nào không và thông báo rằng bạn có thể mở giúp họ.";
$finalPrompt = $instruction;
$finalPrompt .= "\n\nThông tin thời gian hiện tại: Hôm nay là {$currentDayOfWeekVi}, ngày {$currentDate} (định dạng dd/mm/yyyy). Khi trình bày về ngày tháng, hãy sử dụng đúng định dạng dd/mm/yyyy và đảm bảo tính chính xác về thời gian.";
if ($internalContext !== '') {
    $finalPrompt .= "\n\nDữ liệu nội bộ cập nhật:\n{$internalContext}";
}
if ($hasActivityContext) {
    $finalPrompt .= "\n\nNếu người dùng hỏi về hoạt động, hãy sử dụng dữ liệu 'Hoạt động mới nhất'. Nếu câu hỏi không liên quan tới hoạt động thì không cần nhắc lại để tránh lan man.";
}
if ($includeStudents) {
    if (!empty($studentItems)) {
        $finalPrompt .= "\n\nCũng có dữ liệu tra cứu sinh viên. Hãy trình bày rõ từng sinh viên (MSSV, họ tên, ngày sinh, lớp, trạng thái, liên hệ) và nhắc người dùng nếu cần hỗ trợ thêm.";
    }
    if (!empty($missingStudentCodes)) {
        $finalPrompt .= "\n\nCác mã sinh viên không tìm thấy: " . implode(', ', $missingStudentCodes) . ". Hãy thông báo rõ ràng cho người dùng.";
    }
}
if ($includeTrainingScores) {
    $finalPrompt .= "\n\nNếu người dùng hỏi về điểm rèn luyện, hãy sử dụng dữ liệu 'Điểm rèn luyện' trong dữ liệu nội bộ. Trình bày rõ từng năm học, điểm số và ghi chú (nếu có). Nếu không có dữ liệu hoặc người dùng chưa đăng nhập, hãy thông báo rõ ràng.";
}
if ($filterContext) {
    $requestedLabels = [];
    if (isset($requestedCategories['news'])) {
        $requestedLabels[] = 'tin tức';
    }
    if (isset($requestedCategories['documents'])) {
        $requestedLabels[] = 'tài liệu';
    }
    if (isset($requestedCategories['activities'])) {
        $requestedLabels[] = 'hoạt động';
    }
    if (isset($requestedCategories['training'])) {
        $requestedLabels[] = 'điểm rèn luyện';
    }
    if (!empty($requestedLabels)) {
        $finalPrompt .= "\n\nNgười dùng CHỈ hỏi về: " . implode(', ', $requestedLabels) . ". Bạn chỉ được nói về những mục đó. Nếu không có dữ liệu phù hợp, hãy nói rõ là chưa có và đừng bổ sung chủ đề khác.";
    }
}
$finalPrompt .= "\n\nCâu hỏi của người dùng: {$prompt}\n\nNếu thông tin không có trong dữ liệu nội bộ, bạn vẫn có thể trả lời dựa trên hiểu biết chung của bạn.";

$requestBody = [
    'contents' => [
        [
            'parts' => [
                ['text' => $finalPrompt]
            ]
        ]
    ]
];

$curl = curl_init($endpoint);
curl_setopt($curl, CURLOPT_POST, true);
curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
curl_setopt($curl, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($requestBody));

$response = curl_exec($curl);
$httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
$error = curl_error($curl);
curl_close($curl);

if ($response === false) {
    http_response_code(500);
    error_log('chatbot Gemini request failed: ' . $error);
    echo json_encode(['success' => false, 'error' => 'Không thể kết nối tới máy chủ AI.']);
    exit;
}

$data = json_decode($response, true);
if ($data === null || !empty($data['error'])) {
    $message = $data['error']['message'] ?? 'Gemini API error';
    error_log('chatbot Gemini error: ' . $message . ' | Response: ' . $response);

    $manualSections = [];
    $addedSection = false;

    if ($includeActivities && !empty($activityItems)) {
        $activity = $activityItems[0];
        $manualSections[] = 'Hoạt động: ' . ($activity['ten_hoatdong'] ?? 'Không rõ tên') . '.';
        $addedSection = true;
    } elseif ($includeActivities) {
        $manualSections[] = 'Không tìm thấy hoạt động phù hợp.';
        $addedSection = true;
    }

    if ($includeNews) {
        if (!empty($newsItems)) {
            $newsNames = array_map(static function ($news) {
                return $news['title'] ?? '';
            }, array_slice($newsItems, 0, 5));
            $newsNames = array_values(array_filter($newsNames));
            if (!empty($newsNames)) {
                $manualSections[] = 'Tin tức: ' . implode(', ', $newsNames) . '.';
                $addedSection = true;
            }
        } else {
            $manualSections[] = 'Không tìm thấy tin tức phù hợp.';
            $addedSection = true;
        }
    }

    if ($includeDocuments) {
        if (!empty($documentItems)) {
            $docNames = array_map(static function ($doc) {
                return $doc['tieu_de'] ?? '';
            }, array_slice($documentItems, 0, 5));
            $docNames = array_values(array_filter($docNames));
            if (!empty($docNames)) {
                $manualSections[] = 'Tài liệu: ' . implode(', ', $docNames) . '.';
                $addedSection = true;
            }
        } else {
            $manualSections[] = 'Không tìm thấy tài liệu phù hợp.';
            $addedSection = true;
        }
    }

    if ($includeStudents) {
        if (!empty($studentItems)) {
            $studentNames = array_map(static function ($student) {
                if (!empty($student['hoten'])) {
                    return $student['hoten'];
                }
                return $student['ma_sinhvien'] ?? '';
            }, $studentItems);
            $studentNames = array_values(array_filter($studentNames));
            if (!empty($studentNames)) {
                $manualSections[] = 'Sinh viên: ' . implode(', ', $studentNames) . '.';
                $addedSection = true;
            }
        }
        if (!empty($missingStudentCodes)) {
            $manualSections[] = 'Không tìm thấy sinh viên với mã: ' . implode(', ', $missingStudentCodes) . '.';
            $addedSection = true;
        }
    }

    if ($includeTrainingScores) {
        if (!empty($trainingItems)) {
            $trainingSummary = [];
            foreach ($trainingItems as $item) {
                $year = $item['nam_hoc'] ?? '';
                $score = isset($item['diem']) ? (float)$item['diem'] : null;
                $parts = [];
                if ($year !== '') {
                    $parts[] = $year;
                }
                if ($score !== null) {
                    $parts[] = "{$score} điểm";
                }
                if (!empty($parts)) {
                    $trainingSummary[] = implode(': ', $parts);
                }
            }
            if (!empty($trainingSummary)) {
                $manualSections[] = 'Điểm rèn luyện: ' . implode(', ', $trainingSummary) . '.';
                $addedSection = true;
            }
        } else {
            $manualSections[] = 'Chưa có dữ liệu điểm rèn luyện hoặc bạn chưa đăng nhập.';
            $addedSection = true;
        }
    }

    if (!$addedSection) {
        $manualSections[] = 'Hiện chưa có dữ liệu phù hợp với yêu cầu.';
    }

    $manualSections[] = 'Bạn muốn mình mở mục nào không? Hãy nói hoặc gõ "Mở ..." nhé.';

    http_response_code(200);
    echo json_encode([
        'success' => true,
        'text' => implode("\n\n", $manualSections),
        'context' => [
            'news' => $newsItems,
            'documents' => $documentItems,
            'activities' => $activityItems,
            'students' => $studentItems,
            'missing_students' => $missingStudentCodes,
            'training' => $trainingItems ?? [],
            'latest_activity_summary' => $latestActivitySummary
        ],
        'error' => $message,
        'fallback' => true
    ]);
    exit;
}

$output = '';
if (!empty($data['candidates'][0]['content']['parts'])) {
    foreach ($data['candidates'][0]['content']['parts'] as $part) {
        if (!empty($part['text'])) {
            $output .= $part['text'];
        }
    }
}

$output = trim($output);
if ($output === '') {
    http_response_code(500);
    error_log('chatbot Gemini empty response: ' . $response);
    echo json_encode(['success' => false, 'error' => 'Gemini không trả về nội dung.']);
    exit;
}

echo json_encode([
    'success' => true,
    'text' => $output,
    'context' => [
        'news' => $newsItems ?? [],
        'documents' => $documentItems ?? [],
        'activities' => $activityItems ?? [],
        'students' => $studentItems ?? [],
        'missing_students' => $missingStudentCodes ?? [],
        'training' => $trainingItems ?? [],
        'latest_activity_summary' => $latestActivitySummary
    ]
]);
