<?php
require_once __DIR__ . '/../includes/config.php';
checkRole(['user']);

$userId = (int)($_SESSION['user_id'] ?? 0);
$departmentStmt = $pdo->prepare('SELECT department FROM users WHERE id = ? LIMIT 1');
$departmentStmt->execute([$userId]);
$departmentValue = $departmentStmt->fetchColumn();
$userDepartment = is_string($departmentValue) ? $departmentValue : '';

$assets = [];
$totalAssetValue = 0.0;
$message = '';
$messageType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_custodian') {
    requirePostCsrf();

    $assetId = filter_var($_POST['asset_id'] ?? null, FILTER_VALIDATE_INT);
    $custodian = is_string($_POST['custodian'] ?? null) ? trim($_POST['custodian']) : '';

    if (!$assetId || $custodian === '' || mb_strlen($custodian) > 200) {
        $message = 'ກະລຸນາລະບຸຊື່ຜູ້ນຳໃຊ້ໃຫ້ຖືກຕ້ອງ (ບໍ່ເກີນ 200 ຕົວອັກສອນ)';
        $messageType = 'error';
    } elseif ($userDepartment === '' || $userDepartment === 'ບໍ່ລະບຸພະແນກ') {
        $message = 'ບໍ່ສາມາດບັນທຶກໄດ້ ເນື່ອງຈາກບໍ່ພົບພະແນກຂອງບັນຊີ';
        $messageType = 'error';
    } else {
        try {
            $updateStmt = $pdo->prepare(
                'UPDATE fixed_assets SET custodian = ?
                 WHERE id = ? AND is_active = 1 AND department = ?'
            );
            $updateStmt->execute([$custodian, $assetId, $userDepartment]);

            if ($updateStmt->rowCount() > 0) {
                $message = 'ບັນທຶກຜູ້ນຳໃຊ້ສຳເລັດແລ້ວ';
                $messageType = 'success';
            } else {
                $checkStmt = $pdo->prepare(
                    'SELECT 1 FROM fixed_assets
                     WHERE id = ? AND is_active = 1 AND department = ? LIMIT 1'
                );
                $checkStmt->execute([$assetId, $userDepartment]);
                if ($checkStmt->fetchColumn()) {
                    $message = 'ບັນທຶກຜູ້ນຳໃຊ້ສຳເລັດແລ້ວ';
                    $messageType = 'success';
                } else {
                    $message = 'ບໍ່ພົບຊັບສິນຖາວອນນີ້ໃນພະແນກຂອງທ່ານ';
                    $messageType = 'error';
                }
            }
        } catch (PDOException $e) {
            error_log('User fixed asset custodian update failed: ' . $e->getMessage());
            $message = 'ບໍ່ສາມາດບັນທຶກຜູ້ນຳໃຊ້ໄດ້ ກະລຸນາລອງໃໝ່';
            $messageType = 'error';
        }
    }
}

if ($userDepartment !== '' && $userDepartment !== 'ບໍ່ລະບຸພະແນກ') {
    $stmt = $pdo->prepare(
        'SELECT id, asset_tag, name, serial_number, brand, model, asset_category, quantity,
                purchase_cost, acquired_date, department, location, custodian, asset_condition, remark,
                CASE WHEN image_data IS NOT NULL AND image_mime IS NOT NULL THEN 1 ELSE 0 END AS has_image
         FROM fixed_assets
         WHERE is_active = 1 AND department = ?
         ORDER BY name ASC, id DESC'
    );
    $stmt->execute([$userDepartment]);
    $assets = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$totalAssetValue = array_sum(array_map(static function ($asset) {
    return (float)$asset['purchase_cost'];
}, $assets));
$conditionLabels = [
    'good' => 'ດີ',
    'fair' => 'ພໍໃຊ້ໄດ້',
    'repair' => 'ສ້ອມແປງ',
    'damaged' => 'ເປ່ເພ/ຊຳຣຸດ',
];
?>

<div class="mb-6">
    <h1 class="text-2xl font-bold text-gray-800">ຊຄທ ຂອງພະແນກ</h1>
    <p class="mt-1 text-gray-600">
        ພະແນກ: <?php echo htmlspecialchars($userDepartment, ENT_QUOTES, 'UTF-8'); ?>
    </p>
</div>

<?php if ($message !== ''): ?>
    <div class="mb-4 rounded-lg border p-4 <?php echo $messageType === 'success' ? 'border-green-200 bg-green-50 text-green-700' : 'border-red-200 bg-red-50 text-red-700'; ?>">
        <?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?>
    </div>
<?php endif; ?>

<div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2">
    <div class="rounded-xl border bg-white p-4 shadow-sm">
        <p class="text-sm text-gray-500">ຈຳນວນ ຊຄທ</p>
        <p class="text-2xl font-bold text-gray-800"><?php echo number_format(count($assets)); ?></p>
    </div>
    <div class="rounded-xl border bg-white p-4 shadow-sm">
        <p class="text-sm text-gray-500">ລວມມູນຄ່າ</p>
        <p class="text-2xl font-bold text-emerald-700">
            <?php echo htmlspecialchars(formatCurrency($totalAssetValue), ENT_QUOTES, 'UTF-8'); ?>
        </p>
    </div>
</div>

<div class="mb-4 rounded-xl border bg-white p-4 shadow-sm">
    <label for="fixedAssetSearch" class="sr-only">ຄົ້ນຫາ ຊຄທ</label>
    <div class="relative max-w-lg">
        <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
        <input id="fixedAssetSearch" type="search" oninput="filterFixedAssets()"
               placeholder="ຄົ້ນຫາລະຫັດ, ຊື່, Brand/Model, ປະເພດ ຫຼືສະຖານທີ່"
               class="w-full rounded-lg border border-gray-300 py-2 pl-10 pr-3 focus:border-blue-500 focus:outline-none">
    </div>
</div>

<div class="overflow-x-auto rounded-xl border bg-white shadow-sm">
    <table class="w-full text-left text-sm">
        <thead class="bg-gray-50 text-gray-600">
            <tr>
                <th class="px-4 py-3">ຮູບພາບ</th>
                <th class="px-4 py-3">ລະຫັດ ຊຄທ</th>
                <th class="px-4 py-3">ຊື່ອຸປະກອນ</th>
                <th class="px-4 py-3">Brand</th>
                <th class="px-4 py-3">Model</th>
                <th class="px-4 py-3">Serial Number</th>
                <th class="px-4 py-3">ປະເພດ</th>
                <th class="px-4 py-3 text-center">ຈຳນວນ</th>
                <th class="px-4 py-3">ລາຄາ</th>
                <th class="px-4 py-3">ວັນທີ</th>
                <th class="px-4 py-3">ພະແນກ/ສະຖານທີ່</th>
                <th class="px-4 py-3">ຜູ້ນຳໃຊ້</th>
                <th class="px-4 py-3">ສະພາບ</th>
            </tr>
        </thead>
        <tbody id="fixedAssetTableBody">
            <?php foreach ($assets as $asset): ?>
                <?php
                $searchText = implode(' ', [
                    $asset['asset_tag'] ?? '',
                    $asset['name'],
                    $asset['serial_number'] ?? '',
                    $asset['brand'] ?? '',
                    $asset['model'] ?? '',
                    $asset['asset_category'] ?? '',
                    $asset['location'] ?? '',
                    $asset['custodian'] ?? '',
                ]);
                ?>
                <tr class="fixed-asset-row border-t hover:bg-gray-50"
                    data-search="<?php echo htmlspecialchars(mb_strtolower($searchText), ENT_QUOTES, 'UTF-8'); ?>">
                    <td class="px-4 py-3">
                        <?php if (!empty($asset['has_image'])): ?>
                            <img src="api/user_fixed_asset_image.php?id=<?php echo (int)$asset['id']; ?>"
                                 alt="<?php echo htmlspecialchars($asset['name'], ENT_QUOTES, 'UTF-8'); ?>"
                                 loading="lazy"
                                 class="h-14 w-14 rounded-lg border border-gray-200 object-cover">
                        <?php else: ?>
                            <div class="flex h-14 w-14 items-center justify-center rounded-lg border border-gray-200 bg-gray-50 text-gray-400" aria-label="ບໍ່ມີຮູບພາບ">
                                <i class="fas fa-image"></i>
                            </div>
                        <?php endif; ?>
                    </td>
                    <td class="whitespace-nowrap px-4 py-3 font-mono font-semibold text-blue-700">
                        <?php echo htmlspecialchars($asset['asset_tag'] ?? '', ENT_QUOTES, 'UTF-8'); ?>
                    </td>
                    <td class="px-4 py-3">
                        <div class="font-medium text-gray-800"><?php echo htmlspecialchars($asset['name'], ENT_QUOTES, 'UTF-8'); ?></div>
                    </td>
                    <td class="px-4 py-3"><?php echo htmlspecialchars($asset['brand'] ?: '-', ENT_QUOTES, 'UTF-8'); ?></td>
                    <td class="px-4 py-3"><?php echo htmlspecialchars($asset['model'] ?: '-', ENT_QUOTES, 'UTF-8'); ?></td>
                    <td class="px-4 py-3"><?php echo htmlspecialchars($asset['serial_number'] ?? '-', ENT_QUOTES, 'UTF-8'); ?></td>
                    <td class="px-4 py-3"><?php echo htmlspecialchars($asset['asset_category'] ?: '-', ENT_QUOTES, 'UTF-8'); ?></td>
                    <td class="px-4 py-3 text-center font-semibold"><?php echo number_format((int)($asset['quantity'] ?? 1)); ?></td>
                    <td class="whitespace-nowrap px-4 py-3">
                        <?php echo htmlspecialchars(formatCurrency($asset['purchase_cost']), ENT_QUOTES, 'UTF-8'); ?>
                    </td>
                    <td class="whitespace-nowrap px-4 py-3">
                        <?php echo !empty($asset['acquired_date']) ? date('d/m/Y', strtotime($asset['acquired_date'])) : '-'; ?>
                    </td>
                    <td class="px-4 py-3">
                        <div><?php echo htmlspecialchars($asset['department'], ENT_QUOTES, 'UTF-8'); ?></div>
                        <div><?php echo htmlspecialchars($asset['location'] ?: '-', ENT_QUOTES, 'UTF-8'); ?></div>
                    </td>
                    <td class="min-w-64 px-4 py-3">
                        <form method="POST" class="flex items-center gap-2">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(generateCSRFToken(), ENT_QUOTES, 'UTF-8'); ?>">
                            <input type="hidden" name="action" value="update_custodian">
                            <input type="hidden" name="asset_id" value="<?php echo (int)$asset['id']; ?>">
                            <input type="text" name="custodian" required maxlength="200"
                                   value="<?php echo htmlspecialchars($asset['custodian'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                                   placeholder="ລະບຸຊື່ຜູ້ນຳໃຊ້"
                                   aria-label="ຜູ້ນຳໃຊ້ຂອງລະຫັດ <?php echo htmlspecialchars($asset['asset_tag'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                                   class="min-w-0 flex-1 rounded-lg border border-gray-300 px-2 py-1.5 focus:border-blue-500 focus:outline-none">
                            <button type="submit" class="rounded-lg bg-blue-600 px-3 py-1.5 text-white hover:bg-blue-700" title="ບັນທຶກຜູ້ນຳໃຊ້">
                                <i class="fas fa-save"></i>
                            </button>
                        </form>
                    </td>
                    <td class="whitespace-nowrap px-4 py-3">
                        <?php echo htmlspecialchars($conditionLabels[$asset['asset_condition']] ?? $asset['asset_condition'], ENT_QUOTES, 'UTF-8'); ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$assets): ?>
                <tr><td colspan="13" class="px-4 py-10 text-center text-gray-500">ບໍ່ມີຂໍ້ມູນ ຊຄທ ສຳລັບພະແນກນີ້</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<script>
function filterFixedAssets() {
    const query = document.getElementById('fixedAssetSearch').value.toLocaleLowerCase();
    document.querySelectorAll('.fixed-asset-row').forEach(function (row) {
        row.hidden = !row.dataset.search.includes(query);
    });
}
</script>
