<?php
require_once __DIR__ . '/../includes/config.php';
checkRole(['admin']);

$reportHeader = ['schoolName' => 'ຝ່າຍ ICT', 'logoData' => ''];

try {
    $reportSettings = $pdo->query("SELECT school_name, logo_path FROM settings LIMIT 1")->fetch(PDO::FETCH_ASSOC) ?: [];
    $reportHeader['schoolName'] = $reportSettings['school_name'] ?? $reportHeader['schoolName'];
    $reportLogoPath = assetPath($reportSettings['logo_path'] ?? '');
    if ($reportLogoPath !== '' && is_file($reportLogoPath)) {
        $reportLogoInfo = getimagesize($reportLogoPath);
        if ($reportLogoInfo && in_array($reportLogoInfo['mime'], ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true)) {
            $reportHeader['logoData'] = 'data:' . $reportLogoInfo['mime'] . ';base64,' . base64_encode(file_get_contents($reportLogoPath));
        }
    }
} catch (Throwable $error) {
    error_log('Admin Items report header error: ' . $error->getMessage());
}

header('Content-Type: application/json; charset=utf-8');
echo json_encode($reportHeader, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE);
