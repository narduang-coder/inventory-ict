<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/attachments.php';
checkRole(['user']);

$user_id = (int)($_SESSION['user_id'] ?? 0);
$departmentStmt = $pdo->prepare('SELECT department FROM users WHERE id = ? LIMIT 1');
$departmentStmt->execute([$user_id]);
$departmentValue = $departmentStmt->fetchColumn();
$user_department = is_string($departmentValue) ? $departmentValue : '';

$message = '';
$message_type = '';

// 1. ຈັດການຄຳຂໍສົ່ງຄືນ fixed asset
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'submit_return') {
    if (function_exists('requirePostCsrf')) {
        requirePostCsrf();
    }
    
    $fixed_asset_input = $_POST['fixed_asset_id'] ?? null;
    $fixed_asset_id = is_scalar($fixed_asset_input)
        ? filter_var((string)$fixed_asset_input, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
        : false;
    $quantity_input = $_POST['quantity'] ?? null;
    $quantity = is_scalar($quantity_input)
        ? filter_var((string)$quantity_input, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
        : false;
    $item_condition = $_POST['item_condition'] ?? 'good';
    $item_condition = is_string($item_condition) ? $item_condition : '';
    $reason = is_string($_POST['reason'] ?? null) ? trim($_POST['reason']) : '';

    if ($fixed_asset_id !== false && $quantity !== false && in_array($item_condition, ['good', 'damaged'], true)) {
        try {
            $pdo->beginTransaction();
            $assetStmt = $pdo->prepare(
                'SELECT id, asset_tag, quantity FROM fixed_assets
                 WHERE id = ? AND is_active = 1 AND department = ? FOR UPDATE'
            );
            $assetStmt->execute([$fixed_asset_id, $user_department]);
            $asset = $assetStmt->fetch(PDO::FETCH_ASSOC);

            if (!$asset) {
                $pdo->rollBack();
                $message = 'ບໍ່ພົບຊັບສິນໃນພະແນກຂອງທ່ານ';
                $message_type = "warning";
            } else {
                $pendingStmt = $pdo->prepare(
                    "SELECT quantity FROM return_requests
                     WHERE fixed_asset_id = ? AND status = 'pending' FOR UPDATE"
                );
                $pendingStmt->execute([$fixed_asset_id]);
                $pendingQuantity = array_sum(array_map('intval', $pendingStmt->fetchAll(PDO::FETCH_COLUMN)));
                $availableQuantity = max(0, (int)$asset['quantity'] - $pendingQuantity);

                if ($quantity > $availableQuantity) {
                    $pdo->rollBack();
                    $message = "ຈຳນວນເກີນຍອດທີ່ສາມາດສົ່ງຄືນໄດ້ ({$availableQuantity})";
                    $message_type = "warning";
                } else {
                    $stmtInsert = $pdo->prepare("
                        INSERT INTO return_requests
                            (user_id, department, item_id, fixed_asset_id, asset_code, quantity, item_condition, reason, status, created_at)
                        VALUES (?, ?, NULL, ?, ?, ?, ?, ?, 'pending', NOW())
                    ");
                    $stmtInsert->execute([
                        $user_id,
                        $user_department,
                        $fixed_asset_id,
                        $asset['asset_tag'],
                        $quantity,
                        $item_condition,
                        $reason,
                    ]);
                    $return_request_id = (int)$pdo->lastInsertId();
                    uploadReturnRequestAttachments(
                        $_FILES['return_attachments'] ?? [],
                        $return_request_id,
                        $user_id
                    );
                    $pdo->commit();

                    $message = "ສົ່ງຄຳຂໍສົ່ງຄືນຊັບສິນສຳເລັດແລ້ວ!";
                    $message_type = "success";
                }
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log("Return Request Error: " . $e->getMessage());
            $message = "ເກີດຂໍ້ຜິດພາດ ກະລຸນາລອງໃໝ່";
            $message_type = "error";
        } catch (RuntimeException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $message = $e->getMessage();
            $message_type = "warning";
        }
    } else {
        $message = "ກະລຸນາປ້ອນຂໍ້ມູນໃຫ້ຄົບຖ້ວນ";
        $message_type = "warning";
    }
}

// 2. ດຶງຊັບສິນຖາວອນຂອງພະແນກທີ່ຍັງສາມາດສົ່ງຄືນ
$available_items = [];
if (isset($pdo)) {
    try {
        $stmtItems = $pdo->prepare("
            SELECT
                fa.id AS fixed_asset_id,
                fa.asset_tag,
                fa.name AS asset_name,
                fa.brand,
                fa.model,
                fa.asset_category,
                fa.quantity - COALESCE(pending_returns.pending_quantity, 0) AS available_quantity
            FROM fixed_assets fa
            LEFT JOIN (
                SELECT fixed_asset_id, SUM(quantity) AS pending_quantity
                FROM return_requests
                WHERE fixed_asset_id IS NOT NULL AND status = 'pending'
                GROUP BY fixed_asset_id
            ) pending_returns ON pending_returns.fixed_asset_id = fa.id
            WHERE fa.is_active = 1
              AND fa.department = ?
              AND fa.quantity > COALESCE(pending_returns.pending_quantity, 0)
            ORDER BY fa.name ASC, fa.asset_tag ASC
        ");
        $stmtItems->execute([$user_department]);
        $available_items = $stmtItems->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log('User Return Fetch Error: ' . $e->getMessage());
        $message = 'ບໍ່ສາມາດສະແດງລາຍການສົ່ງຄືນໄດ້';
        $message_type = 'error';
    }
}

// 3. ດຶງປະຫວັດການສົ່ງຄືນ ແບ່ງໜ້າລະ 10 ລາຍການ
$return_history = [];
$return_history_attachments = [];
$return_history_page_size = 10;
$return_history_total = 0;
$return_history_page_input = $_GET['return_page'] ?? 1;
$return_history_page = is_scalar($return_history_page_input)
    ? filter_var((string)$return_history_page_input, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : false;
$return_history_page = $return_history_page !== false ? $return_history_page : 1;
$return_history_page_count = 1;
$return_history_offset = 0;
if (!empty($user_id) && isset($pdo)) {
    try {
        $historyCountStmt = $pdo->prepare('SELECT COUNT(*) FROM return_requests WHERE user_id = ?');
        $historyCountStmt->execute([$user_id]);
        $return_history_total = (int)$historyCountStmt->fetchColumn();
        $return_history_page_count = max(1, (int)ceil($return_history_total / $return_history_page_size));
        $return_history_page = min($return_history_page, $return_history_page_count);
        $return_history_offset = ($return_history_page - 1) * $return_history_page_size;

        $stmtHistory = $pdo->prepare("
            SELECT rr.*,
                   COALESCE(fa.name, i.name) AS item_name,
                   COALESCE(fa.asset_tag, rr.asset_code, i.item_code) AS item_code,
                   COALESCE(i.unit, 'ອັນ') AS unit,
                   fa.asset_category, fa.brand, fa.model
            FROM return_requests rr
            LEFT JOIN items i ON rr.item_id = i.id
            LEFT JOIN fixed_assets fa ON rr.fixed_asset_id = fa.id
            WHERE rr.user_id = ?
            ORDER BY rr.created_at DESC, rr.id DESC
            LIMIT {$return_history_page_size} OFFSET {$return_history_offset}
        ");
        $stmtHistory->execute([$user_id]);
        $return_history = $stmtHistory->fetchAll(PDO::FETCH_ASSOC);

        if ($return_history) {
            $returnIds = array_map('intval', array_column($return_history, 'id'));
            $placeholders = implode(',', array_fill(0, count($returnIds), '?'));
            $attachmentStmt = $pdo->prepare(
                "SELECT id, return_request_id
                 FROM return_request_attachments
                 WHERE return_request_id IN ({$placeholders})
                 ORDER BY id"
            );
            $attachmentStmt->execute($returnIds);
            foreach ($attachmentStmt->fetchAll(PDO::FETCH_ASSOC) as $attachment) {
                $return_history_attachments[(int)$attachment['return_request_id']][] = (int)$attachment['id'];
            }
        }
    } catch (PDOException $e) {
        error_log('User Return History Fetch Error: ' . $e->getMessage());
    }
}
?>

<!-- Notification Message -->
<?php if (!empty($message)): ?>
    <div class="mb-6 p-4 rounded-xl border text-sm flex items-center gap-3 <?php 
        echo $message_type === 'success' ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 
            ($message_type === 'warning' ? 'bg-amber-50 border-amber-200 text-amber-800' : 'bg-rose-50 border-rose-200 text-rose-800'); 
    ?>">
        <i class="fas <?php 
            echo $message_type === 'success' ? 'fa-circle-check text-emerald-600' : 
                ($message_type === 'warning' ? 'fa-triangle-exclamation text-amber-600' : 'fa-circle-xmark text-rose-600'); 
        ?> text-lg"></i>
        <span><?php echo htmlspecialchars($message); ?></span>
    </div>
<?php endif; ?>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-8">
    <!-- ຟອມສົ່ງຄືນ -->
    <div class="lg:col-span-1 bg-white p-6 rounded-2xl border border-slate-200/80 shadow-sm h-fit">
        <h3 class="text-base font-bold text-slate-800 mb-4 flex items-center gap-2 border-b border-slate-100 pb-3">
            <i class="fas fa-paper-plane text-amber-500"></i>
            ຟອມສົ່ງຄືນຊັບສິນຖາວອນ
        </h3>

        <form action="" method="POST" enctype="multipart/form-data" class="space-y-4">
            <?php if (function_exists('generateCSRFToken')): ?>
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(generateCSRFToken()); ?>">
            <?php endif; ?>
            <input type="hidden" name="action" value="submit_return">

            <div>
                <label for="returnFixedAssetSelect" class="block text-xs font-semibold text-slate-600 mb-1.5 uppercase">ເລືອກຊັບສິນທີ່ຈະສົ່ງຄືນ <span class="text-red-500">*</span></label>
                <select id="returnFixedAssetSelect" name="fixed_asset_id" required class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm focus:outline-none focus:border-indigo-500 transition-all">
                    <option value="">-- ເລືອກອຸປະກອນ ຊຄທ --</option>
                    <?php foreach ($available_items as $item): ?>
                        <option value="<?php echo (int)$item['fixed_asset_id']; ?>"
                                data-asset-tag="<?php echo htmlspecialchars($item['asset_tag'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                                data-available="<?php echo (int)$item['available_quantity']; ?>">
                            [<?php echo htmlspecialchars($item['asset_tag'] ?: '-'); ?>] <?php echo htmlspecialchars($item['asset_name']); ?>
                            <?php if (!empty($item['brand']) || !empty($item['model'])): ?>
                                - <?php echo htmlspecialchars(trim(($item['brand'] ?? '') . ' ' . ($item['model'] ?? ''))); ?>
                            <?php endif; ?>
                            <?php if (!empty($item['asset_category'])): ?> (<?php echo htmlspecialchars($item['asset_category']); ?>)<?php endif; ?>
                            (ເຫຼືອ <?php echo number_format($item['available_quantity']); ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if (!$available_items): ?>
                    <p class="mt-1 text-xs text-slate-500">ບໍ່ມີຊັບສິນທີ່ຍັງສາມາດສົ່ງຄືນໄດ້</p>
                <?php endif; ?>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1.5 uppercase">ລະຫັດ asset / ຊຄທ (Asset Code)</label>
                <input type="text" id="returnAssetCode" readonly placeholder="ລະຫັດຈະສະແດງເມື່ອເລືອກຊັບສິນ" class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm font-mono">
            </div>

            <div>
                <label for="returnQuantityInput" class="block text-xs font-semibold text-slate-600 mb-1.5 uppercase">ຈຳນວນທີ່ສົ່ງຄືນ <span class="text-red-500">*</span></label>
                <input type="number" id="returnQuantityInput" name="quantity" min="1" max="0" value="1" required disabled
                       class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm focus:outline-none focus:border-indigo-500 transition-all">
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1.5 uppercase">ສະພາບຂອງອຸປະກອນ <span class="text-red-500">*</span></label>
                <select name="item_condition" required class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm focus:outline-none focus:border-indigo-500 transition-all">
                    <option value="good">ດີ / ບໍ່ໄດ້ໃຊ້ງານ</option>
                    <option value="damaged">ເປ່ເພ / ຊຳລຸດ</option>
                </select>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1.5 uppercase">ເຫດຜົນການສົ່ງຄືນ / ໝາຍເຫດ</label>
                <textarea name="reason" rows="3" placeholder="ລະບຸເຫດຜົນ..." class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm focus:outline-none focus:border-indigo-500 transition-all"></textarea>
            </div>

            <div>
                <label for="returnAttachments" class="block text-xs font-semibold text-slate-600 mb-1.5 uppercase">ຮູບປະກອບຄຳຂໍ</label>
                <input type="file" id="returnAttachments" name="return_attachments[]" multiple
                       accept=".jpg,.jpeg,.png,.gif,.webp,image/jpeg,image/png,image/gif,image/webp"
                       class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm">
                <p class="mt-1 text-xs text-slate-500">ແນບໄດ້ສູງສຸດ 5 ຮູບ, ຮູບລະບໍ່ເກີນ 10 MB (JPG, PNG, GIF, WEBP)</p>
                <p id="returnAttachmentNames" class="mt-1 text-xs text-slate-600" aria-live="polite"></p>
            </div>

            <button type="submit" class="w-full bg-amber-500 hover:bg-amber-600 text-white font-semibold py-2.5 px-4 rounded-xl transition-all shadow-sm flex items-center justify-center gap-2 text-sm">
                <i class="fas fa-arrow-rotate-left"></i> ສົ່ງຄຳຂໍສົ່ງຄືນ
            </button>
        </form>
    </div>

    <!-- ຕາຕະລາງປະຫວັດ -->
    <div class="lg:col-span-2 bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-hidden">
        <div class="p-5 border-b border-slate-100">
            <h3 class="text-base font-bold text-slate-800 flex items-center gap-2">
                <i class="fas fa-clock-rotate-left text-indigo-600"></i>
                ປະຫວັດການສົ່ງຄືນ
            </h3>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm text-slate-600">
                <thead class="bg-slate-50 text-slate-500 text-xs uppercase font-semibold border-b border-slate-200">
                    <tr>
                        <th class="px-5 py-3.5">ວັນທີສົ່ງຄືນ</th>
                        <th class="px-5 py-3.5">ລະຫັດ asset</th>
                        <th class="px-5 py-3.5">ອຸປະກອນ</th>
                        <th class="px-5 py-3.5 text-center">ຈຳນວນ</th>
                        <th class="px-5 py-3.5 text-center">ສະພາບ</th>
                        <th class="px-5 py-3.5 text-center">ສະຖານະ</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (count($return_history) > 0): ?>
                        <?php foreach ($return_history as $ret): ?>
                            <tr class="hover:bg-slate-50 transition-colors">
                                <td class="px-5 py-4 text-xs font-medium text-slate-500">
                                    <?php echo date('d/m/Y H:i', strtotime($ret['created_at'])); ?>
                                </td>
                                <td class="px-5 py-4">
                                    <?php if (!empty($ret['asset_code'])): ?>
                                        <span class="inline-flex items-center gap-1 bg-emerald-50 text-emerald-700 border border-emerald-200 px-2 py-0.5 rounded font-mono text-xs font-bold">
                                            <i class="fas fa-barcode"></i> <?php echo htmlspecialchars($ret['asset_code']); ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-slate-400 italic text-xs">-</span>
                                    <?php endif; ?>
                                    <?php if (!empty($ret['return_destination'])): ?>
                                        <div class="mt-1 text-xs text-slate-500">ປາຍທາງ: <?php echo htmlspecialchars($ret['return_destination']); ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="px-5 py-4">
                                    <div class="font-semibold text-slate-800"><?php echo htmlspecialchars($ret['item_name'] ?? 'ລຶບແລ້ວ'); ?></div>
                                    <?php if (!empty($ret['fixed_asset_id'])): ?>
                                        <span class="text-xs text-slate-400">
                                            <?php echo htmlspecialchars(trim(($ret['brand'] ?? '') . ' ' . ($ret['model'] ?? ''))); ?>
                                            <?php if (!empty($ret['asset_category'])): ?> · <?php echo htmlspecialchars($ret['asset_category']); ?><?php endif; ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-xs font-mono text-slate-400"><?php echo htmlspecialchars($ret['item_code'] ?? '-'); ?></span>
                                    <?php endif; ?>
                                    <?php foreach ($return_history_attachments[(int)$ret['id']] ?? [] as $attachmentId): ?>
                                        <a href="<?php echo htmlspecialchars(APP_BASE_URL . '/api/get_return_attachment.php?id=' . $attachmentId, ENT_QUOTES, 'UTF-8'); ?>"
                                           target="_blank" rel="noopener noreferrer"
                                           class="mt-1 mr-2 inline-flex items-center gap-1 text-xs text-indigo-600 hover:text-indigo-800">
                                            <i class="fas fa-image"></i> ເບິ່ງຮູບ
                                        </a>
                                    <?php endforeach; ?>
                                </td>
                                <td class="px-5 py-4 text-center font-bold text-slate-800">
                                    <?php echo number_format($ret['quantity']) . ' ' . htmlspecialchars($ret['unit'] ?? ''); ?>
                                </td>
                                <td class="px-5 py-4 text-center">
                                    <?php 
                                        $is_damaged = ($ret['item_condition'] === 'damaged' || $ret['item_condition'] === 'broken');
                                        $bg_class = $is_damaged ? 'bg-amber-50 text-amber-700 border-amber-200' : 'bg-emerald-50 text-emerald-700 border-emerald-200';
                                        $status_text = $is_damaged ? 'ເປ່ເພ / ຊຳລຸດ' : 'ດີ / ປົກກະຕິ';
                                    ?>
                                    <span class="px-2.5 py-0.5 text-xs font-medium border rounded-md <?php echo $bg_class; ?>">
                                        <?php echo $status_text; ?>
                                    </span>
                                </td>
                                <td class="px-5 py-4 text-center">
                                    <?php if (in_array($ret['status'], ['approved', 'disposed', 'completed', 'cleared'])): ?>
                                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-700 border border-emerald-200 shadow-sm">
                                            <i class="fas fa-check-circle text-xs"></i> ກວດເຊັກສຳເລັດ
                                        </span>
                                    <?php elseif ($ret['status'] === 'rejected'): ?>
                                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-rose-100 text-rose-700 border border-rose-200">
                                            <i class="fas fa-times-circle text-xs"></i> ຖືກປະຕິເສດ
                                        </span>
                                    <?php else: ?>
                                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-amber-100 text-amber-700 border border-amber-200 animate-pulse">
                                            <i class="fas fa-clock text-xs"></i> ລໍຖ້າກວດເຊັກ
                                        </span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6" class="px-5 py-12 text-center text-slate-400">ບໍ່ມີປະຫວັດການສົ່ງຄືນ</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php if ($return_history_total > 0): ?>
            <div class="flex flex-col sm:flex-row items-center justify-between gap-3 border-t border-slate-100 p-4 text-sm">
                <span class="text-slate-500">
                    ສະແດງ <?php echo number_format($return_history_offset + 1); ?>-<?php echo number_format(min($return_history_offset + count($return_history), $return_history_total)); ?>
                    ຈາກ <?php echo number_format($return_history_total); ?> ລາຍການ (10 ລາຍການ/ໜ້າ)
                </span>
                <?php if ($return_history_page_count > 1): ?>
                    <nav class="flex items-center gap-2" aria-label="Pagination">
                        <?php if ($return_history_page > 1): ?>
                            <a href="?user=returns&amp;return_page=<?php echo $return_history_page - 1; ?>"
                               class="rounded-lg border border-slate-200 px-3 py-1.5 text-slate-600 hover:bg-slate-50">ໜ້າກ່ອນ</a>
                        <?php else: ?>
                            <span class="rounded-lg border border-slate-100 px-3 py-1.5 text-slate-300" aria-disabled="true">ໜ້າກ່ອນ</span>
                        <?php endif; ?>
                        <span class="min-w-[5rem] text-center text-slate-600">ໜ້າ <?php echo $return_history_page; ?> / <?php echo $return_history_page_count; ?></span>
                        <?php if ($return_history_page < $return_history_page_count): ?>
                            <a href="?user=returns&amp;return_page=<?php echo $return_history_page + 1; ?>"
                               class="rounded-lg border border-slate-200 px-3 py-1.5 text-slate-600 hover:bg-slate-50">ຖັດໄປ</a>
                        <?php else: ?>
                            <span class="rounded-lg border border-slate-100 px-3 py-1.5 text-slate-300" aria-disabled="true">ຖັດໄປ</span>
                        <?php endif; ?>
                    </nav>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const itemSelect = document.getElementById('returnFixedAssetSelect');
    const assetInput = document.getElementById('returnAssetCode');
    const quantityInput = document.getElementById('returnQuantityInput');
    const attachmentsInput = document.getElementById('returnAttachments');
    const attachmentNames = document.getElementById('returnAttachmentNames');

    function syncFixedAssetSelection() {
        if (!itemSelect || !assetInput || !quantityInput) return;
        const option = itemSelect.options[itemSelect.selectedIndex];
        const available = Number.parseInt(option && option.dataset.available, 10) || 0;
        assetInput.value = option && option.dataset.assetTag ? option.dataset.assetTag : '';
        quantityInput.max = String(available);
        quantityInput.disabled = available <= 0;
        if (available > 0) {
            const quantity = Number.parseInt(quantityInput.value, 10) || 1;
            quantityInput.value = String(Math.min(Math.max(quantity, 1), available));
        }
    }

    if (itemSelect && assetInput && quantityInput) {
        itemSelect.addEventListener('change', syncFixedAssetSelection);
        syncFixedAssetSelection();
    }

    if (attachmentsInput && attachmentNames) {
        attachmentsInput.addEventListener('change', function () {
            attachmentNames.textContent = Array.from(attachmentsInput.files)
                .map(function (file) { return file.name; })
                .join(', ');
        });
    }
});
</script>
