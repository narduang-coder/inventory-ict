<?php
require_once __DIR__ . '/../includes/config.php';
checkRole(['user']);

$assetIdInput = $_GET['id'] ?? null;
$assetId = is_scalar($assetIdInput)
    ? filter_var((string)$assetIdInput, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : false;
$userId = (int)($_SESSION['user_id'] ?? 0);

if ($assetId === false || $userId <= 0) {
    http_response_code(404);
    exit('Image not found');
}

$departmentStmt = $pdo->prepare('SELECT department FROM users WHERE id = ? LIMIT 1');
$departmentStmt->execute([$userId]);
$department = $departmentStmt->fetchColumn();

if (!is_string($department) || $department === '' || $department === 'ບໍ່ລະບຸພະແນກ') {
    http_response_code(404);
    exit('Image not found');
}

$imageStmt = $pdo->prepare(
    'SELECT image_data, image_mime FROM fixed_assets
     WHERE id = ? AND is_active = 1 AND department = ? LIMIT 1'
);
$imageStmt->execute([$assetId, $department]);
$image = $imageStmt->fetch(PDO::FETCH_ASSOC);
$allowedImageTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
$imageData = $image['image_data'] ?? null;

if (is_resource($imageData)) {
    $imageData = stream_get_contents($imageData);
}

if (!is_string($imageData) || $imageData === '' ||
    !in_array($image['image_mime'] ?? '', $allowedImageTypes, true)) {
    http_response_code(404);
    exit('Image not found');
}

header('Content-Type: ' . $image['image_mime']);
header('Content-Length: ' . strlen($imageData));
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
echo $imageData;
