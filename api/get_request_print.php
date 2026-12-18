<?php
require_once __DIR__ . '/../includes/config.php';
requireAuthenticated();

if (!isset($_SESSION['user_id']) || !isset($_GET['id'])) {
    http_response_code(403);
    exit('Unauthorized access');
}

$req_id = intval($_GET['id']);
$user_id = $_SESSION['user_id'];

// ດຶງຂໍ້ມູນ Request
$stmt = $pdo->prepare("
    SELECT r.*, u.fullname, u.department 
    FROM requests r 
    JOIN users u ON r.user_id = u.id 
    WHERE r.id = ? AND (r.user_id = ? OR ? = 'admin')
");
$stmt->execute([$req_id, $user_id, $_SESSION['role'] ?? 'user']);
$req = $stmt->fetch();

if (!$req) {
    http_response_code(404);
    exit('Request not found');
}

// ດຶງລາຍການອຸປະກອນ
$stmtItems = $pdo->prepare("
    SELECT ri.*, i.name as item_name, i.unit, i.serial_number
    FROM request_items ri
    JOIN items i ON ri.item_id = i.id
    WHERE ri.request_id = ?
");
$stmtItems->execute([$req_id]);
$items = $stmtItems->fetchAll();

// ດຶງຂໍ້ມູນການຕັ້ງຄ່າ
$school_name = 'ລະບົບຈັດການສາງອຸປະກອນ';
try {
    $stmtSet = $pdo->query("SELECT * FROM settings LIMIT 1");
    if ($stmtSet) {
        $setting = $stmtSet->fetch();
        if ($setting && !empty($setting['school_name'])) {
            $school_name = $setting['school_name'];
        }
    }
} catch (Exception $e) {
    // ຂ້າມຖ້າບໍ່ມີ table settings
}
require __DIR__ . '/../reports/request_slip.php';
