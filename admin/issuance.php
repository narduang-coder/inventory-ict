<?php
require_once __DIR__ . '/../includes/config.php';
checkRole(['admin']);

/**
 * Item Issuance & Transfer Management Module
 */

$current_user_id = $_SESSION['user_id'] ?? 1;

// Keep fixed-asset issuance history and current assignment in fixed_assets.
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
} catch (PDOException $e) {
    error_log('Fixed asset history table setup failed: ' . $e->getMessage());
}

// ------------------------------------------------------------
// 1. HANDLER: ເບີກອຸປະກອນ (Manual Issue)
// ------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_create_issuance'])) {
    requirePostCsrf();
    $item_id     = (int)$_POST['item_id'];
    $asset_code  = trim($_POST['asset_code'] ?? ''); 
    $issued_to   = trim($_POST['issued_to'] ?? '');
    $department  = trim($_POST['department'] ?? '');
    $qty         = (int)($_POST['quantity'] ?? 1);
    $issue_date  = $_POST['issue_date'] ?? date('Y-m-d');
    $return_date = !empty($_POST['expected_return_date']) ? $_POST['expected_return_date'] : null;
    $remark      = trim($_POST['remark'] ?? '');

    if ($item_id > 0 && !empty($issued_to) && $qty > 0) {
        try {
            $pdo->beginTransaction();

            $stCheck = $pdo->prepare("SELECT name, quantity, dept_id FROM items WHERE id = ?");
            $stCheck->execute([$item_id]);
            $item = $stCheck->fetch(PDO::FETCH_ASSOC);

            if (!$item || $item['quantity'] < $qty) {
                $pdo->rollBack();
                echo "<script>Swal.fire('ຜິດພາດ!', 'ຈຳນວນອຸປະກອນໃນຄັງບໍ່ພໍ! (ມີຢູ່: ".($item['quantity'] ?? 0).")', 'error');</script>";
            } else {
                $issue_code = 'ISS-' . date('Ym') . '-' . sprintf("%04d", rand(1, 9999));

                $stIss = $pdo->prepare("
                    INSERT INTO item_issuances 
                    (issue_code, asset_code, item_id, issued_to, department, quantity, issue_date, expected_return_date, status, remark, created_by, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'issued', ?, ?, NOW())
                ");
                $stIss->execute([$issue_code, $asset_code, $item_id, $issued_to, $department, $qty, $issue_date, $return_date, $remark, $current_user_id]);

                if ($asset_code !== '') {
                    $stFixedAsset = $pdo->prepare(
                        'SELECT id, location, head_unit FROM fixed_assets
                         WHERE is_active = 1 AND asset_tag = ? LIMIT 1'
                    );
                    $stFixedAsset->execute([$asset_code]);
                    $fixedAsset = $stFixedAsset->fetch(PDO::FETCH_ASSOC);
                    if ($fixedAsset) {
                        $stUpdateFixedAsset = $pdo->prepare(
                            'UPDATE fixed_assets
                             SET custodian = ?, department = ?, location = COALESCE(location, ?), updated_at = CURRENT_TIMESTAMP
                             WHERE id = ? AND is_active = 1'
                        );
                        $stUpdateFixedAsset->execute([$issued_to, $department, $department, (int)$fixedAsset['id']]);

                        $stHistory = $pdo->prepare(
                            'INSERT INTO fixed_asset_history
                             (fixed_asset_id, action_type, reference_no, item_id, issued_to, department, location, head_unit, quantity, remark, created_by)
                             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                        );
                        $stHistory->execute([
                            (int)$fixedAsset['id'], 'issued', $issue_code, $item_id, $issued_to, $department,
                            $fixedAsset['location'] ?? null, $fixedAsset['head_unit'] ?? null, $qty, $remark, $current_user_id
                        ]);
                    }
                }

                $stUpdate = $pdo->prepare("UPDATE items SET quantity = quantity - ? WHERE id = ?");
                $stUpdate->execute([$qty, $item_id]);

                $stMove = $pdo->prepare("
                    INSERT INTO stock_movements 
                    (item_id, movement_type, quantity, reference_no, note, created_by, created_at)
                    VALUES (?, 'issue', ?, ?, ?, ?, NOW())
                ");
                $note_text = "ເບີກໃຫ້: {$issued_to} (ພະແນກ: {$department})" . ($asset_code ? " [ລະຫັດ ຊຄທ
                : {$asset_code}]" : "") . ($remark ? " - {$remark}" : "");
                $stMove->execute([$item_id, $qty, $issue_code, $note_text, $current_user_id]);

                $pdo->commit();
                echo "<script>
                    Swal.fire('ສຳເລັດ!', 'ເບີກອຸປະກອນສຳເລັດ', 'success').then(() => {
                        window.location.href = '?admin=issuance';
                    });
                </script>";
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log($e->getMessage());
            echo "<script>Swal.fire('Error!', 'ບໍ່ສາມາດດຳເນີນການໄດ້', 'error');</script>";
        }
    }
}

// ------------------------------------------------------------
// 2. HANDLER: ຍົກຍ້າຍອຸປະກອນລະຫວ່າງພະແນກ
// ------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_transfer_item'])) {
    requirePostCsrf();
    $issuance_id     = (int)($_POST['issuance_id'] ?? 0);
    $item_id         = (int)$_POST['item_id'];
    $from_department = trim($_POST['from_department'] ?? '');
    $to_dept_id      = (int)($_POST['to_dept_id'] ?? 0);
    $qty             = (int)($_POST['transfer_quantity'] ?? 1);
    $remark          = trim($_POST['transfer_remark'] ?? '');

    $stDeptName = $pdo->prepare("SELECT dept_name FROM departments WHERE id = ?");
    $stDeptName->execute([$to_dept_id]);
    $toDept = $stDeptName->fetch(PDO::FETCH_ASSOC);
    $to_department = $toDept['dept_name'] ?? '';

    if ($to_dept_id > 0 && !empty($to_department) && $qty > 0) {
        try {
            $pdo->beginTransaction();

            $transfer_code = 'TRF-' . date('Ym') . '-' . sprintf("%04d", rand(1, 9999));

            $stMove = $pdo->prepare("
                INSERT INTO stock_movements 
                (item_id, movement_type, quantity, reference_no, note, created_by, created_at)
                VALUES (?, 'transfer', ?, ?, ?, ?, NOW())
            ");
            $note_text = "ຍົກຍ້າຍຈາກພະແນກ: [{$from_department}] ➔ ໄປພະແນກ: [{$to_department}]" . ($remark ? " | ໝາຍເຫດ: {$remark}" : "");
            $stMove->execute([$item_id, $qty, $transfer_code, $note_text, $current_user_id]);

            if ($issuance_id > 0) {
                $stUpIss = $pdo->prepare("
                    UPDATE item_issuances 
                    SET department = ?, status = 'transferred', remark = CONCAT(IFNULL(remark, ''), ' [ຍ້າຍໄປ: ', ?, ']') 
                    WHERE id = ?
                ");
                $stUpIss->execute([$to_department, $to_department, $issuance_id]);

                $stIssRecord = $pdo->prepare(
                    'SELECT asset_code, quantity, issued_to, remark FROM item_issuances WHERE id = ? LIMIT 1'
                );
                $stIssRecord->execute([$issuance_id]);
                $issuanceRecord = $stIssRecord->fetch(PDO::FETCH_ASSOC);
                $assetCode = trim($issuanceRecord['asset_code'] ?? '');
                if ($assetCode !== '') {
                    $stFixedAsset = $pdo->prepare(
                        'SELECT id, location, head_unit FROM fixed_assets
                         WHERE is_active = 1 AND asset_tag = ? LIMIT 1'
                    );
                    $stFixedAsset->execute([$assetCode]);
                    $fixedAsset = $stFixedAsset->fetch(PDO::FETCH_ASSOC);
                    if ($fixedAsset) {
                        $stUpdateFixedAsset = $pdo->prepare(
                            'UPDATE fixed_assets SET department = ?, updated_at = CURRENT_TIMESTAMP
                             WHERE id = ? AND is_active = 1'
                        );
                        $stUpdateFixedAsset->execute([$to_department, (int)$fixedAsset['id']]);
                        $stHistory = $pdo->prepare(
                            'INSERT INTO fixed_asset_history
                             (fixed_asset_id, action_type, reference_no, item_id, issued_to, department, location, head_unit, quantity, remark, created_by)
                             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                        );
                        $stHistory->execute([
                            (int)$fixedAsset['id'], 'transferred', $transfer_code, $item_id,
                            $issuanceRecord['issued_to'] ?? null, $to_department,
                            $fixedAsset['location'] ?? null, $fixedAsset['head_unit'] ?? null,
                            (int)($issuanceRecord['quantity'] ?? 1),
                            $remark !== '' ? $remark : ($issuanceRecord['remark'] ?? null),
                            $current_user_id
                        ]);
                    }
                }
            }

            $stUpItem = $pdo->prepare("UPDATE items SET dept_id = ? WHERE id = ?");
            $stUpItem->execute([$to_dept_id, $item_id]);

            $pdo->commit();
            echo "<script>
                Swal.fire('ສຳເລັດ!', 'ຍົກຍ້າຍອຸປະກອນ ແລະ ບັນທຶກປະຫວັດຮຽບຮ້ອຍແລ້ວ', 'success').then(() => {
                    window.location.href = '?admin=issuance';
                });
            </script>";
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log($e->getMessage());
            echo "<script>Swal.fire('Error!', 'ບໍ່ສາມາດດຳເນີນການໄດ້', 'error');</script>";
        }
    }
}

// ------------------------------------------------------------
// 3. FETCH DATA: ດຶງຂໍ້ມູນ Issuances ແລະ ດຶງ asset_code ຈາກ department_assets
// (ປັບປຸງ COLLATE ເພື່ອປ້ອງກັນ Illegal mix of collations error)
// ------------------------------------------------------------
$search = trim($_GET['search'] ?? '');
$categoryFilter = (int)($_GET['category'] ?? 0);
$params = [];

$sqlIssuances = "
    SELECT i.*, 
           itm.name as item_name, 
           itm.item_code, 
           itm.serial_number,
           itm.unit,
           itm.quantity as stock_qty,
           c.cate_name as category_name,
           u.fullname as approver_name,
           COALESCE(da.dept_asset_code, i.asset_code) AS display_asset_code
    FROM item_issuances i 
    LEFT JOIN items itm ON i.item_id = itm.id 
    LEFT JOIN category c ON itm.cate_id = c.cate_id
    LEFT JOIN users u ON i.created_by = u.id
    LEFT JOIN (
        SELECT 
            item_id, 
            department,
            GROUP_CONCAT(DISTINCT asset_code SEPARATOR ', ') AS dept_asset_code
        FROM department_assets
        GROUP BY item_id, department
    ) da ON i.item_id = da.item_id 
        AND (i.department COLLATE utf8mb4_unicode_ci) = (da.department COLLATE utf8mb4_unicode_ci)
";

if (!empty($search)) {
    $sqlIssuances .= " WHERE (i.issue_code COLLATE utf8mb4_unicode_ci LIKE ? 
                        OR i.asset_code COLLATE utf8mb4_unicode_ci LIKE ? 
                        OR da.dept_asset_code COLLATE utf8mb4_unicode_ci LIKE ?
                        OR itm.name COLLATE utf8mb4_unicode_ci LIKE ? 
                        OR itm.item_code COLLATE utf8mb4_unicode_ci LIKE ? 
                        OR itm.serial_number COLLATE utf8mb4_unicode_ci LIKE ? 
                        OR i.issued_to COLLATE utf8mb4_unicode_ci LIKE ? 
                        OR i.department COLLATE utf8mb4_unicode_ci LIKE ? 
                        OR u.fullname COLLATE utf8mb4_unicode_ci LIKE ?) ";
    $searchParam = "%{$search}%";
    $params = array_fill(0, 9, $searchParam);
}

if ($categoryFilter > 0) {
    $sqlIssuances .= empty($search) ? " WHERE itm.cate_id = ? " : " AND itm.cate_id = ? ";
    $params[] = $categoryFilter;
}

$sqlIssuances .= " ORDER BY i.id DESC";

$stmt = $pdo->prepare($sqlIssuances);
$stmt->execute($params);
$issuances = $stmt->fetchAll(PDO::FETCH_ASSOC);

$allItems = $pdo->query("SELECT i.id, i.name, i.item_code, i.serial_number, i.barcode, i.brand, i.model, i.quantity, i.unit, i.cate_id, c.cate_name
                         FROM items i
                         LEFT JOIN category c ON i.cate_id = c.cate_id
                         ORDER BY i.name ASC")->fetchAll(PDO::FETCH_ASSOC);
$itemCategories = $pdo->query("SELECT cate_id, cate_name FROM category ORDER BY cate_name ASC")->fetchAll(PDO::FETCH_ASSOC);
$allDepartments = $pdo->query("SELECT id, dept_name FROM departments ORDER BY dept_name ASC")->fetchAll(PDO::FETCH_ASSOC);
$assetHistorySearch = trim($_GET['asset_history_search'] ?? '');
$assetHistoryDepartment = trim($_GET['asset_history_department'] ?? '');
$assetHistoryDateFrom = trim($_GET['asset_history_date_from'] ?? '');
$assetHistoryDateTo = trim($_GET['asset_history_date_to'] ?? '');
$assetHistoryPage = max(1, (int)($_GET['asset_history_page'] ?? 1));
$assetHistoryPerPage = 15;
$assetHistoryParams = [];
$assetHistoryConditions = [];
if ($assetHistorySearch !== '') {
    $assetHistoryConditions[] = "(fa.asset_tag LIKE ? OR fa.name LIKE ? OR h.action_type LIKE ?
        OR h.issued_to LIKE ? OR h.department LIKE ? OR h.reference_no LIKE ?
        OR h.location LIKE ? OR h.remark LIKE ?)";
    $assetHistoryParams = array_fill(0, 8, '%' . $assetHistorySearch . '%');
}
if ($assetHistoryDepartment !== '') {
    $assetHistoryConditions[] = "h.department = ?";
    $assetHistoryParams[] = $assetHistoryDepartment;
}
if ($assetHistoryDateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $assetHistoryDateFrom)) {
    $assetHistoryConditions[] = "DATE(h.created_at) >= ?";
    $assetHistoryParams[] = $assetHistoryDateFrom;
}
if ($assetHistoryDateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $assetHistoryDateTo)) {
    $assetHistoryConditions[] = "DATE(h.created_at) <= ?";
    $assetHistoryParams[] = $assetHistoryDateTo;
}
$assetHistoryWhere = $assetHistoryConditions ? ' WHERE ' . implode(' AND ', $assetHistoryConditions) : '';

$assetHistoryCountStmt = $pdo->prepare(
    'SELECT COUNT(*) FROM fixed_asset_history h
     LEFT JOIN fixed_assets fa ON fa.id = h.fixed_asset_id' . $assetHistoryWhere
);
$assetHistoryCountStmt->execute($assetHistoryParams);
$assetHistoryTotal = (int)$assetHistoryCountStmt->fetchColumn();
$assetHistoryPages = max(1, (int)ceil($assetHistoryTotal / $assetHistoryPerPage));
$assetHistoryPage = min($assetHistoryPage, $assetHistoryPages);
$assetHistoryOffset = ($assetHistoryPage - 1) * $assetHistoryPerPage;

$assetHistoryStmt = $pdo->prepare(
    'SELECT h.*, fa.asset_tag, fa.name AS asset_name, u.fullname AS creator_name
     FROM fixed_asset_history h
     LEFT JOIN fixed_assets fa ON fa.id = h.fixed_asset_id
     LEFT JOIN users u ON u.id = h.created_by' .
    $assetHistoryWhere .
    ' ORDER BY h.created_at DESC, h.id DESC LIMIT ' . $assetHistoryPerPage . ' OFFSET ' . $assetHistoryOffset
);
$assetHistoryStmt->execute($assetHistoryParams);
$assetHistory = $assetHistoryStmt->fetchAll(PDO::FETCH_ASSOC);
?>

<div class="space-y-8">
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-gray-800 flex items-center gap-2">
                <i class="fas fa-boxes-packing text-indigo-600"></i>
                ຕິດຕາມການເບີກ-ຈ່າຍ ແລະ ຍົກຍ້າຍອຸປະກອນ
            </h1>
            <p class="text-sm text-gray-500">ປະຫວັດການເບີກ-ຈ່າຍ, ຍົກຍ້າຍອຸປະກອນ ແລະ ສະຖານະລະຫັດ ຊຄທ
                 ຈາກພະແນກ</p>
        </div>
    </div>

</div>

<div class="overflow-x-auto rounded-xl border bg-white shadow-sm">
    <div class="flex flex-col gap-3 border-b bg-gray-50 px-4 py-3 md:flex-row md:items-center md:justify-between">
        <h2 class="font-bold text-gray-800">
            <i class="fas fa-clock-rotate-left mr-2 text-indigo-600"></i>ປະຫວັດການເບີກ-ຍ້າຍອຸປະກອນ
        </h2>
        <form method="GET" class="flex flex-wrap items-center gap-2">
            <input type="hidden" name="admin" value="issuance">
            <select name="asset_history_department"
                    class="rounded-lg border border-gray-300 px-3 py-2 text-sm"
                    onchange="this.form.submit()">
                <option value="">ທຸກພະແນກ</option>
                <?php foreach ($allDepartments as $department): ?>
                    <option value="<?php echo htmlspecialchars($department['dept_name'], ENT_QUOTES, 'UTF-8'); ?>"
                            <?php echo $assetHistoryDepartment === $department['dept_name'] ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($department['dept_name'], ENT_QUOTES, 'UTF-8'); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <label class="flex items-center gap-1 text-xs text-gray-600">
                ຈາກ
                <input type="date" name="asset_history_date_from"
                       value="<?php echo htmlspecialchars($assetHistoryDateFrom, ENT_QUOTES, 'UTF-8'); ?>"
                       class="rounded-lg border border-gray-300 px-2 py-2 text-sm">
            </label>
            <label class="flex items-center gap-1 text-xs text-gray-600">
                ຫາ
                <input type="date" name="asset_history_date_to"
                       value="<?php echo htmlspecialchars($assetHistoryDateTo, ENT_QUOTES, 'UTF-8'); ?>"
                       class="rounded-lg border border-gray-300 px-2 py-2 text-sm">
            </label>
            <input type="search" name="asset_history_search"
                   value="<?php echo htmlspecialchars($assetHistorySearch, ENT_QUOTES, 'UTF-8'); ?>"
                   placeholder="ຄົ້ນຫາປະຫວັດ..."
                   class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm md:w-72">
            <button type="submit" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700">
                <i class="fas fa-search mr-1"></i>ຄົ້ນຫາ
            </button>
            <?php if ($assetHistorySearch !== '' || $assetHistoryDepartment !== '' || $assetHistoryDateFrom !== '' || $assetHistoryDateTo !== ''): ?>
                <a href="?admin=issuance" class="rounded-lg border px-3 py-2 text-sm text-gray-600 hover:bg-white">ລ້າງ</a>
            <?php endif; ?>
            <button type="button"
                    onclick="openAssetHistoryPDF()"
                    class="rounded-lg bg-red-600 px-4 py-2 text-sm font-medium text-white hover:bg-red-700">
                <i class="fas fa-file-pdf mr-1"></i>PDF
            </button>
        </form>
    </div>
    <table class="w-full text-left text-sm">
        <thead class="bg-gray-50 text-gray-600">
            <tr>
                <th class="px-4 py-3">ວັນທີ</th>
                <th class="px-4 py-3">ລະຫັດ ຊຄທ</th>
                <th class="px-4 py-3">ຊື່ອຸປະກອນ</th>
                <th class="px-4 py-3">ປະເພດ</th>
                <th class="px-4 py-3">ຜູ້ນຳໃຊ້</th>
                <th class="px-4 py-3">ພະແນກ</th>
                <th class="px-4 py-3">ຈຳນວນ</th>
                <th class="px-4 py-3">ເລກອ້າງອີງ</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($assetHistory as $history): ?>
                <tr class="border-t hover:bg-gray-50">
                    <td class="whitespace-nowrap px-4 py-3"><?php echo date('d/m/Y H:i', strtotime($history['created_at'])); ?></td>
                    <td class="px-4 py-3 font-mono font-semibold text-blue-700"><?php echo htmlspecialchars($history['asset_tag'] ?: '-', ENT_QUOTES, 'UTF-8'); ?></td>
                    <td class="px-4 py-3"><?php echo htmlspecialchars($history['asset_name'] ?: '-', ENT_QUOTES, 'UTF-8'); ?></td>
                    <td class="px-4 py-3">
                        <?php
                        $historyLabels = [
                            'issued' => 'ເບີກ/ຈ່າຍ',
                            'transferred' => 'ຍ້າຍພະແນກ',
                            'created' => 'ເພີ່ມຂໍ້ມູນ',
                            'updated' => 'ແກ້ໄຂຂໍ້ມູນ',
                            'retired' => 'ລຶບ/ນຳອອກ',
                        ];
                        echo htmlspecialchars($historyLabels[$history['action_type']] ?? $history['action_type'], ENT_QUOTES, 'UTF-8');
                        ?>
                    </td>
                    <td class="px-4 py-3"><?php echo htmlspecialchars($history['issued_to'] ?: '-', ENT_QUOTES, 'UTF-8'); ?></td>
                    <td class="px-4 py-3"><?php echo htmlspecialchars($history['department'] ?: '-', ENT_QUOTES, 'UTF-8'); ?></td>
                    <td class="px-4 py-3"><?php echo number_format((int)$history['quantity']); ?></td>
                    <td class="px-4 py-3 font-mono"><?php echo htmlspecialchars($history['reference_no'] ?: '-', ENT_QUOTES, 'UTF-8'); ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$assetHistory): ?>
                <tr><td colspan="8" class="px-4 py-8 text-center text-gray-500">ຍັງບໍ່ມີປະຫວັດການເບີກ/ຍ້າຍອຸປະກອນ</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
    <div class="flex flex-wrap items-center justify-between gap-3 border-t px-4 py-3 text-sm text-gray-600">
        <span>ທັງໝົດ <?php echo number_format($assetHistoryTotal); ?> ລາຍການ <?php echo $assetHistoryPage; ?>/<?php echo $assetHistoryPages; ?> | 15 ລາຍການ</span>
        <div class="flex gap-2">
            <?php if ($assetHistoryPage > 1): ?>
                <a href="?admin=issuance&amp;asset_history_page=<?php echo $assetHistoryPage - 1; ?>&amp;asset_history_search=<?php echo urlencode($assetHistorySearch); ?>&amp;asset_history_department=<?php echo urlencode($assetHistoryDepartment); ?>&amp;asset_history_date_from=<?php echo urlencode($assetHistoryDateFrom); ?>&amp;asset_history_date_to=<?php echo urlencode($assetHistoryDateTo); ?>"
                   class="rounded-lg border px-3 py-1.5 hover:bg-gray-50">ກ່ອນໜ້າ</a>
            <?php endif; ?>
            <?php if ($assetHistoryPage < $assetHistoryPages): ?>
                <a href="?admin=issuance&amp;asset_history_page=<?php echo $assetHistoryPage + 1; ?>&amp;asset_history_search=<?php echo urlencode($assetHistorySearch); ?>&amp;asset_history_department=<?php echo urlencode($assetHistoryDepartment); ?>&amp;asset_history_date_from=<?php echo urlencode($assetHistoryDateFrom); ?>&amp;asset_history_date_to=<?php echo urlencode($assetHistoryDateTo); ?>"
                   class="rounded-lg border px-3 py-1.5 hover:bg-gray-50">ຖັດໄປ</a>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Modal ຟອມເບີກອຸປະກອນ -->
<div id="issueModal" class="fixed inset-0 bg-black/50 backdrop-blur-sm z-50 flex items-center justify-center hidden p-4">
    <div class="bg-white rounded-2xl max-w-md w-full shadow-2xl overflow-hidden">
        <div class="p-5 bg-gradient-to-r from-indigo-600 to-purple-600 text-white flex justify-between items-center">
            <h3 class="text-lg font-bold flex items-center gap-2">
                <i class="fas fa-box-open"></i> ເບີກອຸປະກອນ
            </h3>
            <button onclick="closeIssueModal()" class="text-white/80 hover:text-white text-xl">
                <i class="fas fa-times"></i>
            </button>
        </div>

        <form method="POST" action="" class="p-6 space-y-4">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(generateCSRFToken()); ?>">
            <input type="hidden" name="action_create_issuance" value="1">

            <div>
                <label class="block text-xs font-bold text-gray-700 mb-1">ເລືອກອຸປະກອນ <span class="text-red-500">*</span></label>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 mb-2">
                    <input type="text" id="issueItemSearch" oninput="filterIssuanceItems('issue')" placeholder="ຄົ້ນຫາຊື່, ລະຫັດ, SN..." class="w-full border rounded-xl p-2.5 text-sm focus:ring-2 focus:ring-indigo-500 outline-none">
                    <select id="issueItemCategory" onchange="filterIssuanceItems('issue')" class="w-full border rounded-xl p-2.5 text-sm focus:ring-2 focus:ring-indigo-500 outline-none">
                        <option value="all">-- ທຸກໝວດໝູ່ --</option>
                        <?php foreach ($itemCategories as $category): ?>
                            <option value="<?php echo (int)$category['cate_id']; ?>"><?php echo htmlspecialchars($category['cate_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <select name="item_id" id="issueItemSelect" required class="w-full border rounded-xl p-2.5 text-sm focus:ring-2 focus:ring-indigo-500 outline-none">
                    <option value="">-- ເລືອກອຸປະກອນ --</option>
                    <?php foreach ($allItems as $itm): ?>
                        <option value="<?php echo $itm['id']; ?>"
                                data-search="<?php echo htmlspecialchars(strtolower(implode(' ', array_filter([$itm['name'], $itm['item_code'], $itm['serial_number'], $itm['barcode'], $itm['brand'], $itm['model']]))), ENT_QUOTES); ?>"
                                data-category="<?php echo (int)($itm['cate_id'] ?? 0); ?>">
                            <?php echo htmlspecialchars($itm['name']); ?> (ຄັງ: <?php echo $itm['quantity']; ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label class="block text-xs font-bold text-gray-700 mb-1">ລະຫັດ ຊຄທ
                     (Asset Code)</label>
                <input type="text" name="asset_code" placeholder="ຕົວຢ່າງ: TSG-2026-0012" class="w-full border rounded-xl p-2.5 text-sm focus:ring-2 focus:ring-indigo-500 outline-none">
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-bold text-gray-700 mb-1">ຜູ້ຮັບເບີກ <span class="text-red-500">*</span></label>
                    <input type="text" name="issued_to" required placeholder="ຊື່ຜູ້ຮັບ..." class="w-full border rounded-xl p-2.5 text-sm focus:ring-2 focus:ring-indigo-500 outline-none">
                </div>
                <div>
                    <label class="block text-xs font-bold text-gray-700 mb-1">ພະແນກ</label>
                    <input type="text" name="department" placeholder="ລະບຸພະແນກ..." class="w-full border rounded-xl p-2.5 text-sm focus:ring-2 focus:ring-indigo-500 outline-none">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-bold text-gray-700 mb-1">ຈຳນວນ</label>
                    <input type="number" name="quantity" min="1" value="1" required class="w-full border rounded-xl p-2.5 text-sm focus:ring-2 focus:ring-indigo-500 outline-none">
                </div>
                <div>
                    <label class="block text-xs font-bold text-gray-700 mb-1">ວັນທີເບີກ</label>
                    <input type="date" name="issue_date" value="<?php echo date('Y-m-d'); ?>" class="w-full border rounded-xl p-2.5 text-sm focus:ring-2 focus:ring-indigo-500 outline-none">
                </div>
            </div>

            <div>
                <label class="block text-xs font-bold text-gray-700 mb-1">ໝາຍເຫດ</label>
                <textarea name="remark" rows="2" placeholder="ໝາຍເຫດເພີ່ມເຕີມ..." class="w-full border rounded-xl p-2.5 text-sm focus:ring-2 focus:ring-indigo-500 outline-none"></textarea>
            </div>

            <div class="pt-3 flex justify-end gap-2 border-t">
                <button type="button" onclick="closeIssueModal()" class="px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-xl text-xs font-semibold">
                    ຍົກເລີກ
                </button>
                <button type="submit" class="px-5 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-bold shadow-md transition">
                    <i class="fas fa-check"></i> ຢືນຢັນການເບີກ
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal ຍົກຍ້າຍ -->
<div id="transferModal" class="fixed inset-0 bg-black/50 backdrop-blur-sm z-50 flex items-center justify-center hidden p-4">
    <div class="bg-white rounded-2xl max-w-lg w-full shadow-2xl overflow-hidden">
        <div class="p-5 bg-gradient-to-r from-purple-600 to-indigo-600 text-white flex justify-between items-center">
            <h3 class="text-lg font-bold flex items-center gap-2">
                <i class="fas fa-right-left"></i> ຍົກຍ້າຍອຸປະກອນລະຫວ່າງພະແນກ
            </h3>
            <button onclick="closeTransferModal()" class="text-white/80 hover:text-white text-xl">
                <i class="fas fa-times"></i>
            </button>
        </div>

        <form method="POST" action="" class="p-6 space-y-4">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(generateCSRFToken()); ?>">
            <input type="hidden" name="action_transfer_item" value="1">
            <input type="hidden" name="issuance_id" id="modal_issuance_id" value="">

            <div>
                <label class="block text-xs font-bold text-gray-700 mb-1">ເລືອກອຸປະກອນ</label>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 mb-2">
                    <input type="text" id="transferItemSearch" oninput="filterIssuanceItems('transfer')" placeholder="ຄົ້ນຫາຊື່, ລະຫັດ, SN..." class="w-full border rounded-xl p-2.5 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                    <select id="transferItemCategory" onchange="filterIssuanceItems('transfer')" class="w-full border rounded-xl p-2.5 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                        <option value="all">-- ທຸກໝວດໝູ່ --</option>
                        <?php foreach ($itemCategories as $category): ?>
                            <option value="<?php echo (int)$category['cate_id']; ?>"><?php echo htmlspecialchars($category['cate_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <select name="item_id" id="modal_item_id" class="w-full border rounded-xl p-2.5 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                    <option value="">-- ເລືອກອຸປະກອນ --</option>
                    <?php foreach ($allItems as $itm): ?>
                        <option value="<?php echo $itm['id']; ?>"
                                data-search="<?php echo htmlspecialchars(strtolower(implode(' ', array_filter([$itm['name'], $itm['item_code'], $itm['serial_number'], $itm['barcode'], $itm['brand'], $itm['model']]))), ENT_QUOTES); ?>"
                                data-category="<?php echo (int)($itm['cate_id'] ?? 0); ?>">
                            <?php echo htmlspecialchars($itm['name']); ?> (<?php echo htmlspecialchars($itm['item_code']); ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-bold text-gray-700 mb-1">ພະແນກປັດຈຸບັນ</label>
                    <input type="text" name="from_department" id="modal_from_dept" class="w-full border rounded-xl p-2.5 text-sm bg-gray-50 outline-none" placeholder="ລະບຸພະແນກຕົ້ນທາງ...">
                </div>

                <div>
                    <label class="block text-xs font-bold text-gray-700 mb-1">ຍ້າຍໄປພະແນກ <span class="text-red-500">*</span></label>
                    <select name="to_dept_id" id="modal_to_dept_id" required class="w-full border rounded-xl p-2.5 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                        <option value="">-- ເລືອກພະແນກ --</option>
                        <?php foreach ($allDepartments as $dept): ?>
                            <option value="<?php echo $dept['id']; ?>">
                                <?php echo htmlspecialchars($dept['dept_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div>
                <label class="block text-xs font-bold text-gray-700 mb-1">ຈຳນວນ</label>
                <input type="number" name="transfer_quantity" id="modal_quantity" min="1" value="1" readonly class="w-full border rounded-xl p-2.5 text-sm bg-gray-50 focus:ring-2 focus:ring-purple-500 outline-none">
            </div>

            <div>
                <label class="block text-xs font-bold text-gray-700 mb-1">ໝາຍເຫດ</label>
                <textarea name="transfer_remark" rows="2" placeholder="ເຫດຜົນການຍ້າຍ..." class="w-full border rounded-xl p-2.5 text-sm focus:ring-2 focus:ring-purple-500 outline-none"></textarea>
            </div>

            <div class="pt-3 flex justify-end gap-2 border-t">
                <button type="button" onclick="closeTransferModal()" class="px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-xl text-xs font-semibold">
                    ຍົກເລີກ
                </button>
                <button type="submit" class="px-5 py-2 bg-purple-600 hover:bg-purple-700 text-white rounded-xl text-xs font-bold shadow-md transition">
                    <i class="fas fa-check"></i> ຢືນຢັນການຍົກຍ້າຍ
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function openIssueModal() {
    document.getElementById('issueModal').classList.remove('hidden');
}

function closeIssueModal() {
    document.getElementById('issueModal').classList.add('hidden');
}

function openTransferModal() {
    document.getElementById('modal_issuance_id').value = '';
    document.getElementById('modal_from_dept').value = '';
    document.getElementById('modal_quantity').value = 1;
    document.getElementById('transferModal').classList.remove('hidden');
}

function openRowTransferModal(row) {
    document.getElementById('modal_issuance_id').value = row.id;
    document.getElementById('modal_item_id').value = row.item_id;
    document.getElementById('modal_from_dept').value = row.department || '';
    document.getElementById('modal_quantity').value = row.quantity || 1;
    document.getElementById('transferModal').classList.remove('hidden');
}

function filterIssuanceItems(type) {
    const prefix = type === 'transfer' ? 'transfer' : 'issue';
    const searchTerm = document.getElementById(`${prefix}ItemSearch`).value.toLowerCase().trim();
    const selectedCategory = document.getElementById(`${prefix}ItemCategory`).value;
    const itemSelect = document.getElementById(type === 'transfer' ? 'modal_item_id' : 'issueItemSelect');

    Array.from(itemSelect.options).forEach(option => {
        if (!option.value) {
            option.hidden = false;
            return;
        }

        const matchesSearch = (option.dataset.search || '').includes(searchTerm);
        const matchesCategory = selectedCategory === 'all' || option.dataset.category === selectedCategory;
        option.hidden = !(matchesSearch && matchesCategory);
    });
}
function exportIssuance(type) {
    void type;
}

function openAssetHistoryPDF() {
    const token = <?php echo json_encode(generateCSRFToken()); ?>;
    const url = new URL(window.location.href);
    url.searchParams.set('admin', 'issuance');
    url.searchParams.set('asset_history_pdf', '1');
    url.searchParams.set('token', token);
    url.searchParams.set(
        'asset_history_search',
        document.querySelector('input[name="asset_history_search"]')?.value.trim() || ''
    );
    url.searchParams.set(
        'asset_history_department',
        document.querySelector('select[name="asset_history_department"]')?.value || ''
    );
    url.searchParams.set(
        'asset_history_date_from',
        document.querySelector('input[name="asset_history_date_from"]')?.value || ''
    );
    url.searchParams.set(
        'asset_history_date_to',
        document.querySelector('input[name="asset_history_date_to"]')?.value || ''
    );
    window.open(url.toString(), '_blank');
}

function closeTransferModal() {
    document.getElementById('transferModal').classList.add('hidden');
}
</script>
