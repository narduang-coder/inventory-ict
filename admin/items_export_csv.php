<?php
require_once __DIR__ . '/../includes/config.php';
checkRole(['admin']);

if (!verifyCSRFToken($_GET['token'] ?? '')) {
    http_response_code(403);
    exit('Unauthorized access');
}

$search = $_GET['search'] ?? '';
$category = $_GET['category'] ?? 'all';
$stock = $_GET['stock'] ?? 'all';

if (!is_string($search) || !is_string($category) || !is_string($stock)) {
    http_response_code(400);
    exit('Invalid export filters');
}

if (!in_array($stock, ['all', 'low', 'out'], true)) {
    http_response_code(400);
    exit('Invalid stock filter');
}

$where = ['i.is_active = 1'];
$params = [];

if ($category !== 'all') {
    $categoryId = filter_var($category, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($categoryId === false) {
        http_response_code(400);
        exit('Invalid category filter');
    }

    $where[] = 'i.cate_id = ?';
    $params[] = $categoryId;
}

if ($stock === 'low') {
    $where[] = 'i.quantity > 0 AND i.quantity <= i.min_quantity';
} elseif ($stock === 'out') {
    $where[] = 'i.quantity <= 0';
}

if ($search !== '') {
    $escapedSearch = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search);
    $searchPattern = '%' . $escapedSearch . '%';
    $searchColumns = [
        'i.name',
        'i.item_code',
        'i.serial_number',
        'i.barcode',
        'i.brand',
        'i.model',
        'i.origin',
        'i.remark',
    ];
    $where[] = '(' . implode(' OR ', array_map(static function ($column) {
        return $column . " LIKE ? ESCAPE '!'";
    }, $searchColumns)) . ')';
    foreach ($searchColumns as $_) {
        $params[] = $searchPattern;
    }
}

$stmt = $pdo->prepare("
    SELECT i.item_code, i.serial_number, i.name, c.cate_name, i.brand, i.model, i.unit,
        i.price_per_unit, i.quantity, i.min_quantity, i.barcode, i.import_date,
        i.manufacturing_year, i.service_tax, i.origin, i.warranty_years, i.remark
    FROM items i
    LEFT JOIN category c ON i.cate_id = c.cate_id
    WHERE " . implode(' AND ', $where) . "
    ORDER BY i.id
");
$stmt->execute($params);

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename=items_' . date('Y-m-d') . '.csv');
header('Pragma: no-cache');
header('Expires: 0');

$output = fopen('php://output', 'wb');
if ($output === false) {
    http_response_code(500);
    exit('Unable to create CSV output');
}

fwrite($output, "\xEF\xBB\xBF");
fputcsv($output, [
    'item_code', 'serial_number', 'name', 'category', 'brand', 'model', 'unit',
    'price_per_unit', 'quantity', 'min_quantity', 'barcode', 'import_date',
    'manufacturing_year', 'service_tax', 'origin', 'warranty_years', 'remark'
]);

while ($row = $stmt->fetch(PDO::FETCH_NUM)) {
    foreach ($row as &$value) {
        if (is_string($value) && preg_match('/^[\s]*[=+@-]/u', $value)) {
            $value = "'" . $value;
        }
    }
    unset($value);
    fputcsv($output, $row);
}

fclose($output);
