<?php
require_once __DIR__ . '/../includes/config.php';
checkRole(['admin', 'user']);

$attachmentIdInput = $_GET['id'] ?? null;
$attachmentId = is_scalar($attachmentIdInput)
    ? filter_var((string)$attachmentIdInput, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : false;
$userId = (int)($_SESSION['user_id'] ?? 0);
$isAdmin = ($_SESSION['role'] ?? null) === 'admin';

if ($attachmentId === false || $userId <= 0) {
    http_response_code(404);
    exit('Image not found');
}

$query = '
    SELECT attachment.mime_type, attachment.file_data
    FROM return_request_attachments attachment
    JOIN return_requests request ON request.id = attachment.return_request_id
    WHERE attachment.id = ?
';
$parameters = [(int)$attachmentId];
if (!$isAdmin) {
    $query .= ' AND request.user_id = ?';
    $parameters[] = $userId;
}

$stmt = $pdo->prepare($query);
$stmt->execute($parameters);
$attachment = $stmt->fetch(PDO::FETCH_ASSOC);
$allowedImageTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
$imageData = $attachment['file_data'] ?? null;

if (is_resource($imageData)) {
    $imageData = stream_get_contents($imageData);
}

if (!is_string($imageData) || $imageData === '' ||
    !in_array($attachment['mime_type'] ?? '', $allowedImageTypes, true)) {
    http_response_code(404);
    exit('Image not found');
}

header('Content-Type: ' . $attachment['mime_type']);
header('Content-Length: ' . strlen($imageData));
header('Content-Disposition: inline; filename="return-attachment-' . (int)$attachmentId . '"');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
echo $imageData;
