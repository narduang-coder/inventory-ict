<?php
require_once __DIR__ . '/../includes/config.php';
checkRole(['admin']);

$assetId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$type = $_GET['type'] ?? '';
if ($assetId === false || !in_array($type, ['image', 'document'], true)) {
    http_response_code(404);
    exit('File Not Found');
}

$isDocument = $type === 'document';
$stmt = $pdo->prepare($isDocument
    ? 'SELECT doc_data AS file_data, doc_mime AS file_mime, doc_name AS file_name FROM fixed_assets WHERE id = ? AND is_active = 1'
    : 'SELECT image_data AS file_data, image_mime AS file_mime, image_name AS file_name FROM fixed_assets WHERE id = ? AND is_active = 1');
$stmt->execute([$assetId]);
$file = $stmt->fetch(PDO::FETCH_ASSOC);
$allowedMimeTypes = $isDocument
    ? [
        'application/pdf',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.ms-excel',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'text/plain',
    ]
    : ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

if (!$file || !is_string($file['file_mime']) || !in_array($file['file_mime'], $allowedMimeTypes, true)) {
    http_response_code(404);
    exit('File Not Found');
}

$data = $file['file_data'];
if (is_resource($data)) {
    $data = stream_get_contents($data);
}
if (!is_string($data) || $data === '') {
    http_response_code(404);
    exit('File Not Found');
}

$name = basename((string)($file['file_name'] ?? ($isDocument ? 'document' : 'image')));
$fallbackName = preg_replace('/[^A-Za-z0-9._-]/', '_', $name);
$disposition = $isDocument || isset($_GET['download']) ? 'attachment' : 'inline';

header('Content-Type: ' . $file['file_mime']);
header('Content-Length: ' . strlen($data));
header('Content-Disposition: ' . $disposition . '; filename="' . ($fallbackName ?: 'file') . '"; filename*=UTF-8\'\'' . rawurlencode($name));
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
echo $data;
