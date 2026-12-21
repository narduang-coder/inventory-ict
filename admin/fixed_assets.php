<?php
require_once __DIR__ . '/../includes/config.php';
checkRole(['admin']);

try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS fixed_asset_history (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            fixed_asset_id INT UNSIGNED NOT NULL,
            action_type VARCHAR(30) NOT NULL,
            reference_no VARCHAR(60) NULL,
            item_id INT UNSIGNED NULL,
            issued_to VARCHAR(200) NULL,
            department VARCHAR(200) NULL,
            location VARCHAR(200) NULL,
            head_unit VARCHAR(200) NULL,
            quantity INT UNSIGNED NOT NULL DEFAULT 1,
            remark TEXT NULL,
            created_by INT UNSIGNED NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_fixed_asset_history_asset (fixed_asset_id),
            KEY idx_fixed_asset_history_action (action_type),
            KEY idx_fixed_asset_history_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $pdo->exec("ALTER TABLE fixed_asset_history MODIFY action_type ENUM('issued','transferred','created','updated','retired') NOT NULL");
} catch (PDOException $e) {
    error_log('Fixed asset history schema setup failed: ' . $e->getMessage());
}

// Ensure fixed-assets columns used by this page exist.
foreach ([
    "asset_category VARCHAR(200) NULL AFTER model",
    "quantity INT UNSIGNED NOT NULL DEFAULT 1 AFTER asset_category",
    "head_unit VARCHAR(200) NULL AFTER custodian",
    "image_data LONGBLOB NULL AFTER head_unit",
    "image_mime VARCHAR(100) NULL AFTER image_data",
    "image_name VARCHAR(255) NULL AFTER image_mime",
    "doc_data LONGBLOB NULL AFTER image_name",
    "doc_mime VARCHAR(100) NULL AFTER doc_data",
    "doc_name VARCHAR(255) NULL AFTER doc_mime",
] as $columnDefinition) {
    $columnName = explode(' ', trim($columnDefinition), 2)[0];
    if (!$pdo->query("SHOW COLUMNS FROM fixed_assets LIKE " . $pdo->quote($columnName))->fetch()) {
        try {
            $pdo->exec("ALTER TABLE fixed_assets ADD COLUMN " . $columnDefinition);
        } catch (PDOException $e) {
            error_log("Fixed assets schema migration skipped for {$columnName}: " . $e->getMessage());
        }
    }

}

function getFixedAssetUpload(array $files, string $field, array $allowed): ?array
{
    if (!isset($files[$field]) || (int)($files[$field]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    $file = $files[$field];
    if ((int)($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('ການອັບໂຫຼດໄຟລ໌ລົ້ມເຫຼວ');
    }
    if ((int)($file['size'] ?? 0) > 10 * 1024 * 1024 || !is_uploaded_file($file['tmp_name'])) {
        throw new RuntimeException('ໄຟລ໌ຕ້ອງບໍ່ໃຫຍ່ກວ່າ 10MB');
    }
    $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']) ?: '';
    if (!isset($allowed[$extension]) || $allowed[$extension] !== $mime) {
        throw new RuntimeException('ປະເພດໄຟລ໌ບໍ່ຖືກຕ້ອງ');
    }
    $data = file_get_contents($file['tmp_name']);
    if ($data === false) {
        throw new RuntimeException('ບໍ່ສາມາດອ່ານໄຟລ໌ໄດ້');
    }
    return ['data' => $data, 'mime' => $mime, 'name' => basename($file['name'])];
}

function recordFixedAssetHistory(PDO $pdo, int $assetId, string $action, array $asset, string $reference, string $remark = ''): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO fixed_asset_history
         (fixed_asset_id, action_type, reference_no, issued_to, department, location, head_unit, quantity, remark, created_by)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $assetId,
        $action,
        $reference,
        $asset['custodian'] ?? null,
        $asset['department'] ?? null,
        $asset['location'] ?? null,
        $asset['head_unit'] ?? null,
        (int)($asset['quantity'] ?? 1),
        $remark,
        (int)($_SESSION['user_id'] ?? 1),
    ]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_fixed_asset_location'])) {
        header('Content-Type: application/json; charset=utf-8');
        if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'ຄຳຂໍບໍ່ຖືກຕ້ອງ']);
            exit;
        }

        $locationName = trim($_POST['location_name'] ?? '');
        if ($locationName === '') {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'ກະລຸນາປ້ອນຊື່ສະຖານທີ່']);
            exit;
        }

        try {
            $checkStmt = $pdo->prepare('SELECT id FROM locations WHERE location_name = ? LIMIT 1');
            $checkStmt->execute([$locationName]);
            $existingLocationId = $checkStmt->fetchColumn();
            if ($existingLocationId !== false) {
                echo json_encode([
                    'success' => true,
                    'name' => (string)$locationName,
                    'message' => 'ສະຖານທີ່ນີ້ມີຢູ່ແລ້ວ',
                    'existing' => true,
                ]);
                exit;
            }

            $insertStmt = $pdo->prepare('INSERT INTO locations (location_name) VALUES (?)');
            $insertStmt->execute([$locationName]);
            echo json_encode([
                'success' => true,
                'name' => (string)$locationName,
                'message' => 'ເພີ່ມສະຖານທີ່ສຳເລັດ',
                'existing' => false,
            ]);
        } catch (Throwable $e) {
            error_log('Fixed asset location add failed: ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'ບໍ່ສາມາດເພີ່ມສະຖານທີ່ໄດ້']);
        }
        exit;
    } elseif (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        showAlert('ຄຳຂໍບໍ່ຖືກຕ້ອງກະລຸນາລອງໃໝ່', 'error');
    } elseif (isset($_POST['save_asset'])) {
        $id = (int)($_POST['asset_id'] ?? 0);
        $assetTag = trim($_POST['asset_tag'] ?? '');
        $name = trim($_POST['name'] ?? '');
        $serialNumber = trim($_POST['serial_number'] ?? '');
        $brand = trim($_POST['brand'] ?? '');
        $model = trim($_POST['model'] ?? '');
        $assetCategory = trim($_POST['asset_category'] ?? '');
        $quantity = filter_var($_POST['quantity'] ?? '1', FILTER_VALIDATE_INT);
        $purchaseCost = filter_var($_POST['purchase_cost'] ?? '0', FILTER_VALIDATE_FLOAT);
        $acquiredDate = trim($_POST['acquired_date'] ?? '');
        $department = is_string($_POST['department'] ?? null) ? trim($_POST['department']) : '';
        $location = trim($_POST['location'] ?? '');
        $custodian = trim($_POST['custodian'] ?? '');
        $headUnit = trim($_POST['head_unit'] ?? '');
        $condition = $_POST['asset_condition'] ?? 'good';
        $remark = trim($_POST['remark'] ?? '');
        $allowedConditions = ['good', 'fair', 'repair', 'damaged'];
        $departmentExists = false;
        if ($department !== '') {
            $departmentStmt = $pdo->prepare('SELECT dept_name FROM departments WHERE dept_name = ? LIMIT 1');
            $departmentStmt->execute([$department]);
            $departmentName = $departmentStmt->fetchColumn();
            $departmentExists = $departmentName !== false;
            if ($departmentExists) {
                $department = (string)$departmentName;
            }
        }
        $categoryExists = false;
        if ($assetCategory !== '') {
            $categoryStmt = $pdo->prepare('SELECT cate_name FROM category WHERE cate_name = ? LIMIT 1');
            $categoryStmt->execute([$assetCategory]);
            $categoryName = $categoryStmt->fetchColumn();
            $categoryExists = $categoryName !== false;
            if ($categoryExists) {
                $assetCategory = (string)$categoryName;
            }
        }
        $locationExists = false;
        if ($location !== '') {
            $locationStmt = $pdo->prepare('SELECT location_name FROM locations WHERE location_name = ? LIMIT 1');
            $locationStmt->execute([$location]);
            $locationName = $locationStmt->fetchColumn();
            $locationExists = $locationName !== false;
            if ($locationExists) {
                $location = (string)$locationName;
            }
        }

        if ($name === '' || !$departmentExists || !$categoryExists || !$locationExists || $quantity === false || $quantity < 1 ||
            $purchaseCost === false || $purchaseCost < 0 || !in_array($condition, $allowedConditions, true)) {
            showAlert('ກະລຸນາເລືອກພະແນກ ແລະ ລະບຸຊື່ ລາຄາ ແລະ ສະພາບອຸປະກອນໃຫ້ຖືກຕ້ອງ', 'error');
        } else {
            $dateObject = $acquiredDate !== '' ? DateTime::createFromFormat('!Y-m-d', $acquiredDate) : null;
            $dateErrors = $acquiredDate !== '' ? DateTime::getLastErrors() : false;
            if ($acquiredDate !== '' && (
                !$dateObject ||
                ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0)) ||
                $dateObject->format('Y-m-d') !== $acquiredDate
            )) {
                showAlert('ກະລຸນາລະບຸວັນທີໃຫ້ຖືກຕ້ອງ', 'error');
            } else {
                try {
                    $imageUpload = getFixedAssetUpload($_FILES, 'asset_image', [
                        'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png',
                        'gif' => 'image/gif', 'webp' => 'image/webp',
                    ]);
                    $documentUpload = getFixedAssetUpload($_FILES, 'asset_document', [
                        'pdf' => 'application/pdf',
                        'doc' => 'application/msword',
                        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                        'xls' => 'application/vnd.ms-excel',
                        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                        'txt' => 'text/plain',
                    ]);
                    if ($id > 0) {
                        $stmt = $pdo->prepare(
                            'UPDATE fixed_assets SET asset_tag = COALESCE(?, asset_tag), name = ?, serial_number = ?, brand = ?, model = ?,
                             asset_category = ?, quantity = ?,
                             purchase_cost = ?, acquired_date = ?, department = ?, location = ?, custodian = ?, asset_condition = ?, remark = ?
                             , head_unit = ?, image_data = COALESCE(?, image_data), image_mime = COALESCE(?, image_mime), image_name = COALESCE(?, image_name),
                             doc_data = COALESCE(?, doc_data), doc_mime = COALESCE(?, doc_mime), doc_name = COALESCE(?, doc_name)
                             WHERE id = ? AND is_active = 1'
                        );
                        $stmt->execute([
                            $assetTag !== '' ? $assetTag : null, $name,
                            $serialNumber !== '' ? $serialNumber : null, $brand, $model, $assetCategory, $quantity,
                            $purchaseCost, $acquiredDate !== '' ? $acquiredDate : null, $department, $location, $custodian,
                            $condition, $remark, $headUnit,
                            $imageUpload['data'] ?? null, $imageUpload['mime'] ?? null, $imageUpload['name'] ?? null,
                            $documentUpload['data'] ?? null, $documentUpload['mime'] ?? null, $documentUpload['name'] ?? null,
                            $id
                        ]);
                        if ($stmt->rowCount() === 0) {
                            $check = $pdo->prepare('SELECT id FROM fixed_assets WHERE id = ? AND is_active = 1');
                            $check->execute([$id]);
                            if (!$check->fetchColumn()) {
                                throw new RuntimeException('Asset record was not found.');
                            }
                        }
                        recordFixedAssetHistory($pdo, $id, 'updated', [
                            'custodian' => $custodian,
                            'department' => $department,
                            'location' => $location,
                            'head_unit' => $headUnit,
                            'quantity' => $quantity,
                        ], $assetTag, $remark);
                        showAlert('ແກ້ໄຂຂໍ້ມູນອຸປະກອນສຳເລັດແລ້ວ', 'success');
                    } else {
                        $pdo->beginTransaction();
                        $stmt = $pdo->prepare(
                            'INSERT INTO fixed_assets
                             (asset_tag, name, serial_number, brand, model, asset_category, quantity, purchase_cost, acquired_date,
                              department, location, custodian, head_unit, asset_condition, remark,
                              image_data, image_mime, image_name, doc_data, doc_mime, doc_name)
                             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                        );
                        $stmt->execute([
                            $assetTag !== '' ? $assetTag : null, $name,
                            $serialNumber !== '' ? $serialNumber : null, $brand, $model, $assetCategory, $quantity, $purchaseCost,
                            $acquiredDate !== '' ? $acquiredDate : null, $department, $location, $custodian, $headUnit,
                            $condition, $remark,
                            $imageUpload['data'] ?? null, $imageUpload['mime'] ?? null, $imageUpload['name'] ?? null,
                            $documentUpload['data'] ?? null, $documentUpload['mime'] ?? null, $documentUpload['name'] ?? null
                        ]);
                        $newId = (int)$pdo->lastInsertId();
                        if ($assetTag === '') {
                            $assetTag = 'FA-' . sprintf('%06d', $newId);
                            $pdo->prepare('UPDATE fixed_assets SET asset_tag = ? WHERE id = ?')
                                ->execute([$assetTag, $newId]);
                        }
                        recordFixedAssetHistory($pdo, $newId, 'created', [
                            'custodian' => $custodian,
                            'department' => $department,
                            'location' => $location,
                            'head_unit' => $headUnit,
                            'quantity' => $quantity,
                        ], $assetTag, $remark);
                        $pdo->commit();
                        showAlert('ເພີ່ມ ຊຄທ ສຳເລັດແລ້ວ', 'success');
                    }
                } catch (PDOException $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    error_log('Fixed assets save failed: ' . $e->getMessage());
                    if ($e->getCode() === '23000') {
                        showAlert('ລະຫັດ ຊຄທ ນີ້ມີຢູ່ໃນລະບົບແລ້ວ', 'error');
                    } else {
                        showAlert('ບໍ່ສາມາດບັນທຶກຂໍ້ມູນສິນຄ້າໄດ້ ກະລຸນາລອງໃໝ່', 'error');
                    }
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    error_log('Fixed assets save failed: ' . $e->getMessage());
                    showAlert('ບໍ່ສາມາດບັນທຶກຂໍ້ມູນສິນຄ້າໄດ້ ກະລຸນາລອງໃໝ່', 'error');
                }
            }
        }
    } elseif (isset($_POST['retire_asset'])) {
        $id = (int)($_POST['asset_id'] ?? 0);
        try {
            $assetStmt = $pdo->prepare(
                'SELECT asset_tag, custodian, department, location, head_unit, quantity
                 FROM fixed_assets WHERE id = ? AND is_active = 1'
            );
            $assetStmt->execute([$id]);
            $assetBeforeRetire = $assetStmt->fetch(PDO::FETCH_ASSOC);
            $stmt = $pdo->prepare('UPDATE fixed_assets SET is_active = 0 WHERE id = ? AND is_active = 1');
            $stmt->execute([$id]);
            if ($stmt->rowCount() === 1 && $assetBeforeRetire) {
                recordFixedAssetHistory(
                    $pdo,
                    $id,
                    'retired',
                    $assetBeforeRetire,
                    (string)$assetBeforeRetire['asset_tag'],
                    'ລຶບຊັບສິນອອກຈາກລາຍການ'
                );
            }
            showAlert($stmt->rowCount() === 1 ? 'ລຶບຊັບສິນອອກຈາກລາຍການແລ້ວ' : 'ບໍ່ພົບຂໍ້ມູນຊັບສິນ', $stmt->rowCount() === 1 ? 'success' : 'error');
        } catch (PDOException $e) {
            error_log('Fixed assets retirement failed: ' . $e->getMessage());
            showAlert('ບໍ່ສາມາດນຳອຸປະກອນອອກຈາກລາຍການໄດ້ ກະລຸນາລອງໃໝ່', 'error');
        }
    }

    echo '<script>window.location.href = "?admin=fixed_assets";</script>';
    exit();
}

$stmt = $pdo->query(
    'SELECT id, asset_tag, name, serial_number, brand, model, asset_category, quantity, purchase_cost, acquired_date,
            department, location, custodian, head_unit, asset_condition, remark,
            image_name, doc_name
     FROM fixed_assets WHERE is_active = 1 ORDER BY id DESC'
);
$assets = $stmt->fetchAll(PDO::FETCH_ASSOC);
$departments = $pdo->query('SELECT dept_name FROM departments ORDER BY dept_name ASC')->fetchAll(PDO::FETCH_COLUMN);
$categories = $pdo->query('SELECT cate_name FROM category ORDER BY cate_name ASC')->fetchAll(PDO::FETCH_COLUMN);
$locations = $pdo->query('SELECT location_name FROM locations ORDER BY location_name ASC')->fetchAll(PDO::FETCH_COLUMN);
$totalAssetValue = array_sum(array_map(static function ($asset) {
    return (float)$asset['purchase_cost'];
}, $assets));
$alert = getAlert();
?>

<div class="mb-6 flex flex-wrap items-center justify-between gap-4">
    <div>
        <h1 class="text-2xl font-bold text-gray-800">ຈັດການ ຊຄທ</h1>
        <p class="text-gray-600">ລະຫັດ ຊຄທ </p>
    </div>
    <div class="flex flex-wrap gap-2">
        <button type="button" onclick="openAssetModal()" class="rounded-lg bg-blue-600 px-4 py-2 font-medium text-white hover:bg-blue-700">
            <i class="fas fa-plus mr-2"></i>ເພີ່ມ ຊຄທ
        </button>
        <button type="button" onclick="window.exportFixedAssetInventoryCSV()" class="rounded-lg bg-emerald-600 px-4 py-2 font-medium text-white hover:bg-emerald-700">
            <i class="fas fa-file-csv mr-2"></i>CSV
        </button>
        <button type="button" onclick="window.exportFixedAssetInventoryPDF('<?php echo htmlspecialchars(appUrl('admin/items_export_header.php'), ENT_QUOTES, 'UTF-8'); ?>')" class="rounded-lg bg-rose-600 px-4 py-2 font-medium text-white hover:bg-rose-700">
            <i class="fas fa-file-pdf mr-2"></i>PDF
        </button>
         </div>
</div>

<?php if ($alert): ?>
    <div class="mb-4 rounded-lg border p-4 <?php echo ($alert['type'] ?? '') === 'success' ? 'border-green-200 bg-green-50 text-green-700' : 'border-red-200 bg-red-50 text-red-700'; ?>">
        <?php echo htmlspecialchars($alert['message'], ENT_QUOTES, 'UTF-8'); ?>
    </div>
<?php endif; ?>

<div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2">
    <div class="rounded-xl border bg-white p-4 shadow-sm">
        <p class="text-sm text-gray-500">ຊຄທ ທີ່ກຳລັງໃຊ້</p>
        <p class="text-2xl font-bold text-gray-800"><?php echo number_format(count($assets)); ?></p>
    </div>
    <div class="rounded-xl border bg-white p-4 shadow-sm">
        <p class="text-sm text-gray-500">ລວມມູນຄ່າ</p>
        <p class="text-2xl font-bold text-emerald-700"><?php echo htmlspecialchars(formatCurrency($totalAssetValue), ENT_QUOTES, 'UTF-8'); ?></p>
    </div>
</div>

<div class="mb-4 rounded-xl border bg-white p-4 shadow-sm">
    <div class="flex flex-col gap-3 md:flex-row md:items-end">
        <div class="relative max-w-lg flex-1">
            <label for="assetSearch" class="sr-only">ຄົ້ນຫາ ຊຄທ</label>
            <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
            <input id="assetSearch" type="search" oninput="filterAssets()" placeholder="ຄົ້ນຫາດ້ວຍລະຫັດ ຊື່ Serial Number ຫຼືຜູ້ນຳໃຊ້"
                   class="w-full rounded-lg border border-gray-300 py-2 pl-10 pr-3 focus:border-blue-500 focus:outline-none">
        </div>
        <label for="assetDepartmentFilter" class="w-full text-sm font-medium text-gray-700 md:max-w-xs">
            ກອງຕາມພະແນກ
            <select id="assetDepartmentFilter" onchange="filterAssets()" class="mt-1 w-full rounded-lg border border-gray-300 p-2 focus:border-blue-500 focus:outline-none">
                <option value="">ທຸກພະແນກ</option>
                <?php foreach ($departments as $departmentName): ?>
                    <option value="<?php echo htmlspecialchars($departmentName, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($departmentName, ENT_QUOTES, 'UTF-8'); ?></option>
                <?php endforeach; ?>
            </select>
        </label>
    </div>
</div>

<div class="overflow-x-auto rounded-xl border bg-white shadow-sm">
    <table class="w-full min-w-[1700px] table-fixed text-left text-sm">
        <colgroup>
            <col class="w-[100px]">
            <col class="w-[125px]">
            <col class="w-[120px]">
            <col class="w-[115px]">
            <col class="w-[125px]">
            <col class="w-[65px]">
            <col class="w-[115px]">
            <col class="w-[100px]">
            <col class="w-[165px]">
            <col class="w-[165px]">
            <col class="w-[120px]">
            <col class="w-[90px]">
            <col class="w-[95px]">
            <col class="w-[70px]">
            <col class="w-[130px]">
        </colgroup>
        <thead class="bg-gray-50 text-gray-600">
            <tr>
                <th class="whitespace-nowrap px-3 py-3">ລະຫັດ ຊຄທ</th>
                <th class="whitespace-nowrap px-3 py-3">ຊື່ອຸປະກອນ</th>
                <th class="whitespace-nowrap px-3 py-3">Serial Number</th>
                <th class="whitespace-nowrap px-3 py-3">ປະເພດ</th>
                <th class="whitespace-nowrap px-3 py-3">Brand / Model</th>
                <th class="whitespace-nowrap px-3 py-3">ຈຳນວນ</th>
                <th class="whitespace-nowrap px-3 py-3">ລາຄາ</th>
                <th class="whitespace-nowrap px-3 py-3">ວັນທີ</th>
                <th class="whitespace-nowrap px-3 py-3">ພະແນກ</th>
                <th class="whitespace-nowrap px-3 py-3">ສະຖານທີ່</th>
                <th class="whitespace-nowrap px-3 py-3">ຜູ້ນຳໃຊ້</th>
                <th class="whitespace-nowrap px-3 py-3">ຫົວໜ່ວຍ</th>
                <th class="whitespace-nowrap px-3 py-3">ຮູບ/ເອກະສານ</th>
                <th class="whitespace-nowrap px-3 py-3">QR Code</th>
                <th class="whitespace-nowrap px-3 py-3">ຈັດການ</th>
            </tr>
        </thead>
        <tbody id="assetTableBody">
            <?php foreach ($assets as $asset): ?>
                <?php
                $searchText = implode(' ', [
                    $asset['asset_tag'] ?? '', $asset['name'], $asset['serial_number'] ?? '',
                    $asset['brand'] ?? '', $asset['model'] ?? '', $asset['department'] ?? '',
                    $asset['custodian'] ?? '', $asset['asset_category'] ?? '', $asset['location'] ?? '', $asset['head_unit'] ?? ''
                ]);
                $assetJson = htmlspecialchars(
                    json_encode($asset, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT),
                    ENT_QUOTES,
                    'UTF-8'
                );
                $assetTagJson = htmlspecialchars(
                    json_encode((string)($asset['asset_tag'] ?? ''), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT),
                    ENT_QUOTES,
                    'UTF-8'
                );
                $assetNameJson = htmlspecialchars(
                    json_encode($asset['name'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT),
                    ENT_QUOTES,
                    'UTF-8'
                );
                $detailUrl = appUrl('/fixed_asset_detail.php?id=' . (int)$asset['id']);
                $detailUrlJson = htmlspecialchars(
                    json_encode($detailUrl, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT),
                    ENT_QUOTES,
                    'UTF-8'
                );
                ?>
                <tr class="asset-row border-t hover:bg-gray-50"
                    data-search="<?php echo htmlspecialchars(mb_strtolower($searchText), ENT_QUOTES, 'UTF-8'); ?>"
                    data-department="<?php echo htmlspecialchars($asset['department'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                    data-asset-tag="<?php echo htmlspecialchars($asset['asset_tag'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                    data-detail-url="<?php echo htmlspecialchars($detailUrl, ENT_QUOTES, 'UTF-8'); ?>">
                    <td class="whitespace-nowrap px-3 py-3 font-mono font-semibold text-blue-700"><?php echo htmlspecialchars($asset['asset_tag'] ?? '', ENT_QUOTES, 'UTF-8'); ?></td>
                    <td class="px-3 py-3">
                        <div class="font-medium text-gray-800"><?php echo htmlspecialchars($asset['name'], ENT_QUOTES, 'UTF-8'); ?></div>
                        <div class="text-xs text-gray-500"><?php echo htmlspecialchars(trim(($asset['brand'] ?? '') . ' ' . ($asset['model'] ?? '')), ENT_QUOTES, 'UTF-8'); ?></div>
                    </td>
                    <td class="whitespace-nowrap px-3 py-3"><?php echo htmlspecialchars($asset['serial_number'] ?? '-', ENT_QUOTES, 'UTF-8'); ?></td>
                    <td class="whitespace-nowrap px-3 py-3"><?php echo htmlspecialchars($asset['asset_category'] ?: '-', ENT_QUOTES, 'UTF-8'); ?></td>
                    <td class="px-3 py-3">
                        <div><?php echo htmlspecialchars($asset['brand'] ?: '-', ENT_QUOTES, 'UTF-8'); ?></div>
                        <div class="text-xs text-gray-500"><?php echo htmlspecialchars($asset['model'] ?: '-', ENT_QUOTES, 'UTF-8'); ?></div>
                    </td>
                    <td class="whitespace-nowrap px-3 py-3 font-semibold"><?php echo number_format((int)$asset['quantity']); ?></td>
                    <td class="whitespace-nowrap px-3 py-3"><?php echo htmlspecialchars(formatCurrency($asset['purchase_cost']), ENT_QUOTES, 'UTF-8'); ?></td>
                    <td class="whitespace-nowrap px-3 py-3"><?php echo !empty($asset['acquired_date']) ? date('d/m/Y', strtotime($asset['acquired_date'])) : '-'; ?></td>
                    <td class="px-3 py-3">
                        <div><?php echo htmlspecialchars($asset['department'] ?: '-', ENT_QUOTES, 'UTF-8'); ?></div>
                    </td>
                    <td class="px-3 py-3"><?php echo htmlspecialchars($asset['location'] ?: '-', ENT_QUOTES, 'UTF-8'); ?></td>
                    <td class="px-3 py-3"><?php echo htmlspecialchars($asset['custodian'] ?: '-', ENT_QUOTES, 'UTF-8'); ?></td>
                    <td class="px-3 py-3"><?php echo htmlspecialchars($asset['head_unit'] ?: '-', ENT_QUOTES, 'UTF-8'); ?></td>
                    <td class="px-3 py-3">
                        <?php if (!empty($asset['image_name'])): ?>
                            <a href="<?php echo htmlspecialchars(APP_BASE_URL . '/api/fixed_asset_blob.php?id=' . (int)$asset['id'] . '&type=image', ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener"
                               class="mr-2 inline-block rounded-lg align-middle" title="<?php echo htmlspecialchars($asset['image_name'], ENT_QUOTES, 'UTF-8'); ?>">
                                <img src="<?php echo htmlspecialchars(APP_BASE_URL . '/api/fixed_asset_blob.php?id=' . (int)$asset['id'] . '&type=image', ENT_QUOTES, 'UTF-8'); ?>"
                                     alt="<?php echo htmlspecialchars('ຮູບພາບ ' . $asset['name'], ENT_QUOTES, 'UTF-8'); ?>"
                                     loading="lazy"
                                     class="h-14 w-14 rounded-lg border border-gray-200 bg-white object-cover hover:ring-2 hover:ring-blue-400">
                            </a>
                        <?php endif; ?>
                        <?php if (!empty($asset['doc_name'])): ?>
                            <a href="<?php echo htmlspecialchars(APP_BASE_URL . '/api/fixed_asset_blob.php?id=' . (int)$asset['id'] . '&type=document&download=1', ENT_QUOTES, 'UTF-8'); ?>"
                               class="text-emerald-600 hover:text-emerald-800" title="<?php echo htmlspecialchars($asset['doc_name'], ENT_QUOTES, 'UTF-8'); ?>">
                                <i class="fas fa-file-alt"></i>
                            </a>
                        <?php endif; ?>
                        <?php if (empty($asset['image_name']) && empty($asset['doc_name'])): ?>-<?php endif; ?>
                    </td>
                    <td class="whitespace-nowrap px-3 py-3 text-center">
                        <?php if (!empty($asset['asset_tag'])): ?>
                            <button type="button" onclick='showFixedAssetQR(<?php echo $assetTagJson; ?>, <?php echo $assetNameJson; ?>, <?php echo $detailUrlJson; ?>)'
                                    class="text-blue-600 hover:text-blue-800" title="ເບິ່ງ QR Code">
                                <i class="fas fa-qrcode text-xl"></i>
                            </button>
                        <?php else: ?>
                            <span class="text-gray-400">-</span>
                        <?php endif; ?>
                    </td>
                    <td class="whitespace-nowrap px-3 py-3">
                        <?php if (!empty($asset['asset_tag'])): ?>
                            <button type="button" onclick='downloadFixedAssetBarcode(<?php echo $assetTagJson; ?>, "png")'
                                    class="mr-2 text-sky-600 hover:text-sky-800" title="ດາວໂຫຼດ Barcode PNG">
                                <i class="fas fa-download"></i>
                            </button>
                            <button type="button" onclick='showFixedAssetBarcode(<?php echo $assetTagJson; ?>, <?php echo $assetNameJson; ?>)'
                                    class="mr-2 text-green-600 hover:text-green-800" title="ເບິ່ງ/ພິມ Barcode">
                                <i class="fas fa-barcode"></i>
                            </button>
                        <?php endif; ?>
                        <button type="button" onclick='editAsset(<?php echo $assetJson; ?>)' class="mr-2 text-blue-600 hover:text-blue-800" title="ແກ້ໄຂ">
                            <i class="fas fa-edit"></i>
                        </button>
                        <form method="POST" class="inline" onsubmit="return confirm('ຢືນຢັນການລຶບຊັບສິນນີ້ອອກຈາກລາຍການຫຼືບໍ່?');">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(generateCSRFToken(), ENT_QUOTES, 'UTF-8'); ?>">
                            <input type="hidden" name="asset_id" value="<?php echo (int)$asset['id']; ?>">
                            <button type="submit" name="retire_asset"
                                    class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-red-50 text-red-600 hover:bg-red-100 hover:text-red-800"
                                    title="ລຶບຊັບສິນ" aria-label="ລຶບ ຊຄທ">
                                <i class="fas fa-trash-alt"></i>
                            </button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$assets): ?>
                <tr><td colspan="15" class="px-3 py-10 text-center text-gray-500">ຍັງບໍ່ມີຂໍ້ມູນ</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<div id="assetModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/50 p-4">
    <div class="max-h-[92vh] w-full max-w-3xl overflow-y-auto rounded-2xl bg-white p-6 shadow-2xl">
        <div class="mb-5 flex items-center justify-between border-b pb-3">
            <h2 id="assetModalTitle" class="text-xl font-bold text-gray-800">ເພີ່ມ ຊຄທ</h2>
            <button type="button" onclick="closeAssetModal()" class="text-gray-500 hover:text-gray-800" aria-label="Close">&times;</button>
        </div>
        <form method="POST" id="assetForm" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(generateCSRFToken(), ENT_QUOTES, 'UTF-8'); ?>">
            <input type="hidden" name="asset_id" id="asset_id">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <label class="text-sm font-medium text-gray-700">ຊື່ອຸປະກອນ<span class="text-red-500">*</span>
                    <input type="text" name="name" id="asset_name" required maxlength="200" class="mt-1 w-full rounded-lg border p-2">
                </label>
                <label class="text-sm font-medium text-gray-700">ລະຫັດ ຊຄທ<span class="text-red-500">*</span>
                    <input type="text" name="asset_tag" id="asset_tag" required maxlength="40" class="mt-1 w-full rounded-lg border p-2">
                </label>
                <label class="text-sm font-medium text-gray-700">Serial Number
                    <input type="text" name="serial_number" id="asset_serial_number" maxlength="100" class="mt-1 w-full rounded-lg border p-2">
                </label>
                <label class="text-sm font-medium text-gray-700">brand
                    <input type="text" name="brand" id="asset_brand" maxlength="100" class="mt-1 w-full rounded-lg border p-2">
                </label>
                <label class="text-sm font-medium text-gray-700">model
                    <input type="text" name="model" id="asset_model" maxlength="100" class="mt-1 w-full rounded-lg border p-2">
                </label>
                <label class="text-sm font-medium text-gray-700">ປະເພດ<span class="text-red-500">*</span>
                    <select name="asset_category" id="asset_category" required class="mt-1 w-full rounded-lg border p-2">
                        <option value="">-- ເລືອກປະເພດ --</option>
                        <?php foreach ($categories as $categoryName): ?>
                            <option value="<?php echo htmlspecialchars($categoryName, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($categoryName, ENT_QUOTES, 'UTF-8'); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="text-sm font-medium text-gray-700">ຈຳນວນ <span class="text-red-500">*</span>
                    <input type="number" name="quantity" id="asset_quantity" required min="1" step="1" value="1" class="mt-1 w-full rounded-lg border p-2">
                </label>
                <label class="text-sm font-medium text-gray-700">ລາຄາຊື້<span class="text-red-500">*</span>
                    <input type="number" name="purchase_cost" id="asset_purchase_cost" required min="0" step="0.01" value="0" class="mt-1 w-full rounded-lg border p-2">
                </label>
                <label class="text-sm font-medium text-gray-700">ວັນທີ
                    <input type="date" name="acquired_date" id="asset_acquired_date" class="mt-1 w-full rounded-lg border p-2">
                </label>
                <label class="text-sm font-medium text-gray-700">ພະແນກ<span class="text-red-500">*</span>
                    <select name="department" id="asset_department" required class="mt-1 w-full rounded-lg border p-2">
                        <option value="">-- ເລືອກພະແນກ --</option>
                        <?php foreach ($departments as $departmentName): ?>
                            <option value="<?php echo htmlspecialchars($departmentName, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($departmentName, ENT_QUOTES, 'UTF-8'); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <div class="text-sm font-medium text-gray-700">
                    <label for="asset_location">ສະຖານທີ່<span class="text-red-500">*</span></label>
                    <div class="mt-1 flex gap-2">
                        <select name="location" id="asset_location" required class="w-full rounded-lg border p-2">
                            <option value="">-- ເລືອກສະຖານທີ່ --</option>
                            <?php foreach ($locations as $locationName): ?>
                                <option value="<?php echo htmlspecialchars($locationName, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($locationName, ENT_QUOTES, 'UTF-8'); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button type="button" onclick="toggleFixedAssetLocationForm()" class="shrink-0 rounded-lg bg-emerald-600 px-3 text-white hover:bg-emerald-700" title="ເພີ່ມສະຖານທີ່ໃໝ່">
                            <i class="fas fa-plus"></i>
                        </button>
                    </div>
                    <div id="fixedAssetLocationForm" class="mt-2 hidden rounded-lg border border-emerald-200 bg-emerald-50 p-2">
                        <div class="flex gap-2">
                            <input type="text" id="newFixedAssetLocation" maxlength="200" placeholder="ຊື່ສະຖານທີ່ໃໝ່" class="min-w-0 flex-1 rounded-lg border p-2">
                            <button type="button" onclick="addFixedAssetLocation()" class="rounded-lg bg-emerald-600 px-3 py-2 text-sm text-white hover:bg-emerald-700">ບັນທຶກ</button>
                            <button type="button" onclick="toggleFixedAssetLocationForm(false)" class="rounded-lg border px-3 py-2 text-sm text-gray-600 hover:bg-white" title="ຍົກເລີກ">
                                <i class="fas fa-times"></i>
                            </button>
                        </div>
                        <p id="fixedAssetLocationStatus" class="mt-1 text-xs" role="status" aria-live="polite"></p>
                    </div>
                </div>
                <label class="text-sm font-medium text-gray-700" >ຜູ້ຮັບຜິດຊອບ/ນຳໃຊ້ 
                    <input type="text" name="custodian" id="asset_custodian" maxlength="200" readonly class="mt-1 w-full rounded-lg border border-gray-200 bg-gray-100 text-gray-500 cursor-not-allowed p-2">
                </label>
                <label class="text-sm font-medium text-gray-700">ຫົວໜ່ວຍ
                    <input type="text" name="head_unit" id="asset_head_unit" maxlength="200"  class="mt-1 w-full rounded-lg border p-2">
                </label> <br>
                <label class="text-sm font-medium text-gray-700">ຮູບພາບ
                    <input type="file" name="asset_image" accept=".jpg,.jpeg,.png,.gif,.webp" class="mt-1 w-full rounded-lg border p-2">
                </label>
                <label class="text-sm font-medium text-gray-700">ເອກະສານແນບ
                    <input type="file" name="asset_document" accept=".pdf,.doc,.docx,.xls,.xlsx,.txt" class="mt-1 w-full rounded-lg border p-2">
                </label>
                <label class="text-sm font-medium text-gray-700 md:col-span-2">ໝາຍເຫດ
                    <textarea name="remark" id="asset_remark" rows="3" class="mt-1 w-full rounded-lg border p-2"></textarea>
                </label>
            </div>
            <div class="mt-6 flex justify-end gap-3">
                <button type="button" onclick="closeAssetModal()" class="rounded-lg border px-4 py-2 text-gray-700 hover:bg-gray-50">ຍົກເລີກ</button>
                <button type="submit" name="save_asset" class="rounded-lg bg-blue-600 px-5 py-2 font-medium text-white hover:bg-blue-700">ບັນທຶກຂໍ້ມູນ</button>
            </div>
        </form>
    </div>
</div>

<div id="fixedAssetQRModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/50 p-4">
    <div class="w-full max-w-sm rounded-2xl bg-white p-6 text-center shadow-2xl">
        <div class="mb-3 flex items-center justify-between">
            <h2 class="text-lg font-bold text-gray-800"><i class="fas fa-qrcode mr-2 text-blue-500"></i>QR Code</h2>
            <button type="button" onclick="closeFixedAssetQR()" class="text-gray-500 hover:text-gray-800" aria-label="Close">&times;</button>
        </div>
        <label for="fixedAssetQRSize" class="mb-2 block text-left text-xs font-medium text-gray-600">ຂະໜາດ QR Code</label>
        <select id="fixedAssetQRSize" onchange="updateFixedAssetQR()" class="mb-3 w-full rounded-lg border p-2 text-sm">
            <option value="150">Small (150x150)</option>
            <option value="300" selected>Medium (300x300)</option>
            <option value="500">Large (500x500)</option>
            <option value="800">HD (800x800)</option>
        </select>
        <div class="mb-3 flex min-h-52 items-center justify-center rounded-xl border bg-gray-50 p-3">
            <img id="fixedAssetQRImage" src="" alt="Fixed asset QR Code" class="h-48 w-48 rounded-lg border bg-white object-contain p-2 shadow">
        </div>
        <p id="fixedAssetQRTag" class="inline-block rounded bg-gray-100 px-4 py-1 font-mono text-sm font-bold text-gray-700"></p>
        <p id="fixedAssetQRName" class="mt-2 text-sm text-gray-600"></p>
        <div class="mt-5 flex justify-center gap-3">
            <button type="button" onclick="downloadFixedAssetQR()" class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700">
                <i class="fas fa-download mr-1"></i>ດາວໂຫຼດ
            </button>
            <button type="button" onclick="printFixedAssetQR()" class="rounded-lg bg-green-600 px-4 py-2 text-sm font-medium text-white hover:bg-green-700">
                <i class="fas fa-print mr-1"></i>ພິມ
            </button>
        </div>
    </div>
</div>

<div id="fixedAssetBarcodeModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/50 p-4">
    <div class="w-full max-w-lg rounded-2xl bg-white p-6 text-center shadow-2xl">
        <div class="mb-4 flex items-center justify-between border-b pb-3">
            <h2 class="text-lg font-bold text-gray-800"><i class="fas fa-barcode mr-2 text-green-600"></i>Barcode (CODE128)</h2>
            <button type="button" onclick="closeFixedAssetBarcode()" class="text-gray-500 hover:text-gray-800" aria-label="Close">&times;</button>
        </div>
        <div class="overflow-x-auto rounded-lg border bg-white p-3">
            <svg id="fixedAssetBarcodePreview" class="mx-auto max-w-full" role="img" aria-label="Fixed asset barcode"></svg>
        </div>
        <p id="fixedAssetBarcodeName" class="mt-3 text-sm font-medium text-gray-700"></p>
        <div class="mt-5 flex flex-wrap justify-center gap-2">
            <button type="button" onclick="downloadFixedAssetBarcode(currentFixedAssetBarcode, 'png')" class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700">PNG</button>
            <button type="button" onclick="downloadFixedAssetBarcode(currentFixedAssetBarcode, 'svg')" class="rounded-lg bg-gray-700 px-4 py-2 text-sm font-medium text-white hover:bg-gray-800">SVG</button>
            <button type="button" onclick="printFixedAssetBarcode()" class="rounded-lg bg-green-600 px-4 py-2 text-sm font-medium text-white hover:bg-green-700">
                <i class="fas fa-print mr-1"></i>ພິມ
            </button>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js"></script>
<script src="<?php echo htmlspecialchars(rtrim(APP_BASE_URL, '/') . '/assets/js/reports/fixed_asset_inventory.js?v=' . filemtime(__DIR__ . '/../assets/js/reports/fixed_asset_inventory.js'), ENT_QUOTES, 'UTF-8'); ?>"></script>
<script>
let currentFixedAssetQRValue = '';
let currentFixedAssetQRName = '';
let currentFixedAssetBarcode = '';
let currentFixedAssetBarcodeName = '';
let fixedAssetQRDetailUrl = '';

function showFixedAssetQR(assetTag, name, detailUrl) {
    if (!assetTag) {
        alert('ບໍ່ມີລະຫັດຊັບສິນສຳລັບສ້າງ QR Code');
        return;
    }

    currentFixedAssetQRValue = assetTag;
    currentFixedAssetQRName = name;
    fixedAssetQRDetailUrl = detailUrl || '';
    document.getElementById('fixedAssetQRTag').textContent = assetTag;
    document.getElementById('fixedAssetQRName').textContent = name;
    updateFixedAssetQR();
    document.getElementById('fixedAssetQRModal').classList.remove('hidden');
    document.getElementById('fixedAssetQRModal').classList.add('flex');
}

function updateFixedAssetQR() {
    const size = document.getElementById('fixedAssetQRSize').value;
    const qrUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=' + size + 'x' + size +
        '&data=' + encodeURIComponent(fixedAssetQRDetailUrl || currentFixedAssetQRValue);
    document.getElementById('fixedAssetQRImage').src = qrUrl;
}

function closeFixedAssetQR() {
    const modal = document.getElementById('fixedAssetQRModal');
    modal.classList.add('hidden');
    modal.classList.remove('flex');
}

async function downloadFixedAssetQR() {
    const qrUrl = document.getElementById('fixedAssetQRImage').src;
    const fileName = 'qrcode_' + currentFixedAssetQRValue.replace(/[^a-zA-Z0-9._-]/g, '_') + '.png';
    try {
        const response = await fetch(qrUrl);
        if (!response.ok) throw new Error('QR download request failed');
        const blobUrl = URL.createObjectURL(await response.blob());
        const link = document.createElement('a');
        link.href = blobUrl;
        link.download = fileName;
        document.body.appendChild(link);
        link.click();
        link.remove();
        setTimeout(function () { URL.revokeObjectURL(blobUrl); }, 1000);
    } catch (error) {
        window.open(qrUrl, '_blank', 'noopener');
    }
}

function printFixedAssetQR() {
    const qrImage = document.getElementById('fixedAssetQRImage');
    const printWindow = printHtmlDocument(
        '<!DOCTYPE html><html><head><title>Asset QR Code</title>' +
        '<style>body{font-family:sans-serif;text-align:center;padding:20px}</style></head><body>' +
        '<img src="' + escapePrintHtml(qrImage.src) + '" style="max-width:300px" />' +
        '<p><strong>' + escapePrintHtml(currentFixedAssetQRValue) + '</strong></p>' +
        '<p>' + escapePrintHtml(currentFixedAssetQRName) + '</p></body></html>',
        { features: 'width=500,height=600', closeAfterPrint: true }
    );
    if (!printWindow) alert('ກະລຸນາອະນຸຍາດ popup ເພື່ອພິມ QR Code');
}

function showFixedAssetBarcode(assetTag, name) {
    if (!assetTag) {
        alert('ບໍ່ມີ Barcode');
        return;
    }
    if (typeof JsBarcode === 'undefined') {
        alert('ບໍ່ສາມາດໂຫຼດ Barcode generator ໄດ້');
        return;
    }

    currentFixedAssetBarcode = assetTag;
    currentFixedAssetBarcodeName = name;
    try {
        JsBarcode('#fixedAssetBarcodePreview', assetTag, {
            format: 'CODE128',
            lineColor: '#000000',
            width: 2,
            height: 80,
            displayValue: true,
            fontSize: 18,
            margin: 12
        });
        const svg = document.getElementById('fixedAssetBarcodePreview');
        svg.setAttribute('xmlns', 'http://www.w3.org/2000/svg');
        document.getElementById('fixedAssetBarcodeName').textContent = name;
        const modal = document.getElementById('fixedAssetBarcodeModal');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    } catch (error) {
        alert('ສ້າງ Barcode ບໍ່ສຳເລັດ: ' + error.message);
    }
}

function closeFixedAssetBarcode() {
    const modal = document.getElementById('fixedAssetBarcodeModal');
    modal.classList.add('hidden');
    modal.classList.remove('flex');
}

function downloadFixedAssetBarcode(assetTag, format) {
    if (typeof JsBarcode === 'undefined') {
        alert('ບໍ່ສາມາດໂຫຼດ Barcode generator ໄດ້');
        return;
    }

    try {
        const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        JsBarcode(svg, assetTag, {
            format: 'CODE128',
            lineColor: '#000000',
            width: 2,
            height: 80,
            displayValue: true,
            fontSize: 18,
            margin: 12
        });
        svg.setAttribute('xmlns', 'http://www.w3.org/2000/svg');
        const svgBlob = new Blob([new XMLSerializer().serializeToString(svg)], {
            type: 'image/svg+xml;charset=utf-8'
        });
        const fileName = 'barcode_' + assetTag.replace(/[^a-zA-Z0-9._-]/g, '_');
        if (format === 'svg') {
            downloadFixedAssetBlob(svgBlob, fileName + '.svg');
            return;
        }

        const imageUrl = URL.createObjectURL(svgBlob);
        const image = new Image();
        image.onload = function () {
            const canvas = document.createElement('canvas');
            canvas.width = image.naturalWidth;
            canvas.height = image.naturalHeight;
            const context = canvas.getContext('2d');
            if (!context) {
                URL.revokeObjectURL(imageUrl);
                alert('ສ້າງໄຟລ໌ PNG ບໍ່ສຳເລັດ');
                return;
            }
            context.drawImage(image, 0, 0);
            canvas.toBlob(function (blob) {
                URL.revokeObjectURL(imageUrl);
                if (blob) {
                    downloadFixedAssetBlob(blob, fileName + '.png');
                } else {
                    alert('ສ້າງໄຟລ໌ PNG ບໍ່ສຳເລັດ');
                }
            }, 'image/png');
        };
        image.onerror = function () {
            URL.revokeObjectURL(imageUrl);
            alert('ສ້າງໄຟລ໌ PNG ບໍ່ສຳເລັດ');
        };
        image.src = imageUrl;
    } catch (error) {
        alert('ສ້າງ Barcode ບໍ່ສຳເລັດ: ' + error.message);
    }
}

function downloadFixedAssetBlob(blob, fileName) {
    const objectUrl = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = objectUrl;
    link.download = fileName;
    document.body.appendChild(link);
    link.click();
    link.remove();
    setTimeout(function () { URL.revokeObjectURL(objectUrl); }, 1000);
}

function printFixedAssetBarcode() {
    const printWindow = openPrintWindow('width=600,height=400');
    if (!printWindow) {
        alert('ກະລຸນາອະນຸຍາດ popup ເພື່ອພິມ Barcode');
        return;
    }

    const printDocument = printWindow.document;
    printDocument.title = 'Barcode ' + currentFixedAssetBarcode;
    const style = printDocument.createElement('style');
    style.textContent = '@page{margin:12mm}body{font-family:Arial,sans-serif;text-align:center;padding:24px;color:#000}svg{max-width:100%;height:auto}';
    printDocument.head.appendChild(style);
    printDocument.body.appendChild(document.getElementById('fixedAssetBarcodePreview').cloneNode(true));
    const name = printDocument.createElement('p');
    name.textContent = currentFixedAssetBarcodeName;
    printDocument.body.appendChild(name);
    printExistingWindow(printWindow);
}

function openAssetModal() {
    document.getElementById('assetForm').reset();
    document.getElementById('asset_id').value = '';
    document.getElementById('assetModalTitle').textContent = 'ເພີ່ມ ຊຄທ';
    toggleFixedAssetLocationForm(false);
    const modal = document.getElementById('assetModal');
    modal.classList.remove('hidden');
    modal.classList.add('flex');
}

function editAsset(asset) {
    openAssetModal();
    document.getElementById('assetModalTitle').textContent = 'ແກ້ໄຂ ຊຄທ';
    document.getElementById('asset_id').value = asset.id || '';
    document.getElementById('asset_tag').value = asset.asset_tag || '';
    document.getElementById('asset_name').value = asset.name || '';
    document.getElementById('asset_serial_number').value = asset.serial_number || '';
    document.getElementById('asset_brand').value = asset.brand || '';
    document.getElementById('asset_model').value = asset.model || '';
    document.getElementById('asset_category').value = asset.asset_category || '';
    document.getElementById('asset_quantity').value = asset.quantity || '1';
    document.getElementById('asset_purchase_cost').value = asset.purchase_cost || '0';
    document.getElementById('asset_acquired_date').value = asset.acquired_date || '';
    document.getElementById('asset_department').value = asset.department || '';
    document.getElementById('asset_location').value = asset.location || '';
    document.getElementById('asset_custodian').value = asset.custodian || '';
    document.getElementById('asset_head_unit').value = asset.head_unit || '';
    document.getElementById('asset_condition').value = asset.asset_condition || 'good';
    document.getElementById('asset_remark').value = asset.remark || '';
}

function closeAssetModal() {
    const modal = document.getElementById('assetModal');
    modal.classList.add('hidden');
    modal.classList.remove('flex');
}

function toggleFixedAssetLocationForm(forceOpen) {
    const form = document.getElementById('fixedAssetLocationForm');
    const shouldOpen = typeof forceOpen === 'boolean' ? forceOpen : form.classList.contains('hidden');
    form.classList.toggle('hidden', !shouldOpen);
    if (shouldOpen) {
        document.getElementById('fixedAssetLocationStatus').textContent = '';
        document.getElementById('newFixedAssetLocation').value = '';
        document.getElementById('newFixedAssetLocation').focus();
    }
}

async function addFixedAssetLocation() {
    const input = document.getElementById('newFixedAssetLocation');
    const status = document.getElementById('fixedAssetLocationStatus');
    const locationName = input.value.trim();
    if (!locationName) {
        status.textContent = 'ກະລຸນາປ້ອນຊື່ສະຖານທີ່';
        status.className = 'mt-1 text-xs text-rose-600';
        input.focus();
        return;
    }

    status.textContent = 'ກຳລັງບັນທຶກ...';
    status.className = 'mt-1 text-xs text-gray-500';
    const formData = new FormData();
    formData.append('add_fixed_asset_location', '1');
    formData.append('location_name', locationName);
    formData.append('csrf_token', document.querySelector('#assetForm input[name="csrf_token"]').value);

    try {
        const response = await fetch(window.location.href, {
            method: 'POST',
            body: formData,
            headers: { 'Accept': 'application/json' },
            credentials: 'same-origin'
        });
        const result = await response.json();
        if (!response.ok || !result.success) {
            throw new Error(result.message || 'ບໍ່ສາມາດເພີ່ມສະຖານທີ່ໄດ້');
        }

        const select = document.getElementById('asset_location');
        let option = Array.from(select.options).find(function (item) {
            return item.value === result.name;
        });
        if (!option) {
            option = new Option(result.name, result.name);
            select.add(option);
        }
        select.value = result.name;
        status.textContent = result.message;
        status.className = 'mt-1 text-xs text-emerald-600';
        setTimeout(function () { toggleFixedAssetLocationForm(false); }, 500);
    } catch (error) {
        status.textContent = error.message;
        status.className = 'mt-1 text-xs text-rose-600';
    }
}

function filterAssets() {
    const query = document.getElementById('assetSearch').value.toLocaleLowerCase();
    const department = document.getElementById('assetDepartmentFilter').value;
    document.querySelectorAll('.asset-row').forEach(function (row) {
        const matchesSearch = row.dataset.search.includes(query);
        const matchesDepartment = department === '' || row.dataset.department === department;
        row.hidden = !matchesSearch || !matchesDepartment;
    });
}

document.getElementById('fixedAssetQRModal').addEventListener('click', function (event) {
    if (event.target === this) closeFixedAssetQR();
});
document.getElementById('fixedAssetBarcodeModal').addEventListener('click', function (event) {
    if (event.target === this) closeFixedAssetBarcode();
});
</script>
