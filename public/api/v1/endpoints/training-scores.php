<?php
/**
 * Training Scores API Endpoint
 */

function handleTrainingScoresRequest(string $method, ?string $id, array $data): array
{
    $userId = (int)($_SESSION['user_id'] ?? 0);
    if ($userId === 0) {
        http_response_code(401);
        return [
            'success' => false,
            'error' => 'Unauthorized. Please login first.'
        ];
    }

    if ($method !== 'GET') {
        http_response_code(405);
        return [
            'success' => false,
            'error' => 'Method not allowed'
        ];
    }

    $db = Database::getInstance()->getConnection();
    $yearParam = isset($_GET['year']) ? trim((string)$_GET['year']) : null;

    $activitiesByYear = getApprovedActivitiesGroupedByYear($db, $userId);

    if ($yearParam !== null && $yearParam !== '') {
        $matchedYear = resolveYearKey($yearParam, $activitiesByYear);
        $detailItems = $activitiesByYear[$matchedYear] ?? [];

        return [
            'success' => true,
            'year' => $matchedYear,
            'data' => array_map(static function (array $activity) {
                return [
                    'ten_hoatdong' => $activity['ten_hoatdong'],
                    'ngay_dienra' => $activity['ngay_dienra'],
                    'diem' => $activity['diem'],
                ];
            }, $detailItems),
        ];
    }

    $scoreStmt = $db->prepare("
        SELECT nam_hoc, diem, ghi_chu
        FROM diem_doanvien
        WHERE id_sinhvien = ?
        ORDER BY nam_hoc DESC, id DESC
    ");
    $scoreStmt->execute([$userId]);
    $items = $scoreStmt->fetchAll(PDO::FETCH_ASSOC);

    $totalScore = 0;
    $scoreCount = 0;
    foreach ($items as &$item) {
        $scoreValue = isset($item['diem']) ? (float)$item['diem'] : 0.0;
        $totalScore += $scoreValue;
        if ($item['diem'] !== null) {
            $scoreCount++;
        }
        $yearKey = $item['nam_hoc'] ?? '';
        $item['so_hoatdong'] = isset($activitiesByYear[$yearKey]) ? count($activitiesByYear[$yearKey]) : 0;
        $item['xeploai'] = classifyTrainingScore($scoreValue);
    }
    unset($item);

    $averageScore = $scoreCount > 0 ? round($totalScore / $scoreCount, 2) : null;

    return [
        'success' => true,
        'data' => $items,
        'summary' => [
            'total_records' => count($items),
            'average_score' => $averageScore,
            'total_score' => $totalScore
        ]
    ];
}

function getApprovedActivitiesGroupedByYear(PDO $db, int $studentId): array
{
    $stmt = $db->prepare("
        SELECT tg.id,
               tg.ngay_thamgia,
               hd.ten_hoatdong,
               hd.ngay_dienra,
               hd.diem
        FROM thamgia tg
        LEFT JOIN hoatdong hd ON tg.id_hoatdong = hd.id
        WHERE tg.id_sinhvien = ? AND tg.trang_thai = 'approved'
        ORDER BY COALESCE(hd.ngay_dienra, tg.ngay_thamgia) DESC, tg.id DESC
    ");
    $stmt->execute([$studentId]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $byYear = [];
    foreach ($rows as $row) {
        $date = $row['ngay_dienra'] ?? $row['ngay_thamgia'] ?? null;
        $academicYear = determineAcademicYear($date);
        if ($academicYear === null) {
            $academicYear = date('Y') . '-' . (date('Y') + 1);
        }

        $byYear[$academicYear][] = [
            'ten_hoatdong' => $row['ten_hoatdong'] ?? 'Hoạt động Đoàn',
            'ngay_dienra' => formatDisplayDate($date),
            'diem' => (int)($row['diem'] ?? 0),
        ];
    }

    return $byYear;
}

function determineAcademicYear(?string $date): ?string
{
    if (!$date) {
        return null;
    }
    $timestamp = strtotime($date);
    if ($timestamp === false) {
        return null;
    }
    $year = (int)date('Y', $timestamp);
    $month = (int)date('n', $timestamp);
    if ($month >= 8) {
        return $year . '-' . ($year + 1);
    }
    return ($year - 1) . '-' . $year;
}

function formatDisplayDate(?string $date): ?string
{
    if (!$date) {
        return null;
    }
    $timestamp = strtotime($date);
    if ($timestamp === false) {
        return null;
    }
    return date('d/m/Y', $timestamp);
}

function resolveYearKey(string $yearParam, array $activitiesByYear): string
{
    $yearParam = trim($yearParam);
    if ($yearParam === '') {
        return array_key_first($activitiesByYear) ?: date('Y') . '-' . (date('Y') + 1);
    }

    if (isset($activitiesByYear[$yearParam])) {
        return $yearParam;
    }

    if (preg_match('/^\d{4}$/', $yearParam)) {
        $year = (int)$yearParam;
        $forward = $year . '-' . ($year + 1);
        if (isset($activitiesByYear[$forward])) {
            return $forward;
        }
        $backward = ($year - 1) . '-' . $year;
        if (isset($activitiesByYear[$backward])) {
            return $backward;
        }
        return $forward;
    }

    foreach ($activitiesByYear as $yearKey => $_) {
        if (stripos($yearKey, $yearParam) !== false) {
            return $yearKey;
        }
    }

    return $yearParam;
}

function classifyTrainingScore(float $score): string
{
    if ($score >= 90) {
        return 'Xuất sắc';
    }
    if ($score >= 80) {
        return 'Tốt';
    }
    if ($score >= 65) {
        return 'Khá';
    }
    if ($score >= 50) {
        return 'Trung bình';
    }
    if ($score >= 35) {
        return 'Yếu';
    }
    return 'Kém';
}

