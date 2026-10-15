<?php
require_once __DIR__ . '/../includes/config.php';
checkRole(['admin']);

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit();
}

if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Invalid security token']);
    exit();
}

$categoryName = trim($_POST['cate_name'] ?? '');
if ($categoryName === '') {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'ກະລຸນາປ້ອນຊື່ໝວດໝູ່']);
    exit();
}

try {
    $statement = $pdo->prepare('INSERT INTO category (cate_name) VALUES (?)');
    $statement->execute([$categoryName]);

    echo json_encode([
        'success' => true,
        'category' => [
            'cate_id' => (int)$pdo->lastInsertId(),
            'cate_name' => $categoryName,
        ],
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $error) {
    error_log('Add Category API Error: ' . $error->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'ບໍ່ສາມາດເພີ່ມໝວດໝູ່ໄດ້']);
}