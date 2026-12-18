<?php
require_once __DIR__ . '/../includes/config.php';
checkRole(['admin']);
// ============================================================
// 1. SESSION & HELPER FUNCTIONS
// ============================================================

$current_username  = $_SESSION['username'] ?? $_SESSION['user_name'] ?? $_SESSION['name'] ?? 'admin';
$current_user_role = $_SESSION['role'] ?? ($_SESSION['is_admin'] ?? false ? 'admin' : 'user');
$is_admin          = ($current_user_role === 'admin' || !empty($_SESSION['is_admin']));
$current_fullname  = $_SESSION['fullname'] ?? $_SESSION['name'] ?? '';

if (!function_exists('verifyCSRFToken')) {
    function verifyCSRFToken($token) {
        return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
    }
}

if (!function_exists('generateCSRFToken')) {
    function generateCSRFToken() {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }
}

if (!function_exists('showAlert')) {
    function showAlert($message, $type = 'info') {
        $_SESSION['flash_alert'] = ['message' => $message, 'type' => $type];
    }
}

if (!function_exists('getAlert')) {
    function getAlert() {
        if (isset($_SESSION['flash_alert'])) {
            $alert = $_SESSION['flash_alert'];
            unset($_SESSION['flash_alert']);
            return $alert;
        }
        return null;
    }
}

function recordLog($pdo, $item_id, $action_type, $details, $username) {
    try {
        $stmt = $pdo->prepare("INSERT INTO item_logs (item_id, action_type, details, created_by, created_at) VALUES (?, ?, ?, ?, NOW())");
        $stmt->execute([$item_id, $action_type, $details, $username]);
    } catch (Exception $e) {
        // ຂ້າມຖ້າຍັງບໍ່ມີ table item_logs
    }
}

// ============================================================
// 2. FORM PROCESSING (ປະມວນຜົນການກົດຊຳລະ & ຕັດສະຕັອກທັງໝົດ)
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['dispose_item'])) {
    $csrf_token = $_POST['csrf_token'] ?? '';
    if (!verifyCSRFToken($csrf_token)) {
        showAlert('ຂໍ້ມູນບໍ່ປອດໄພ (CSRF Token invalid)', 'error');
        echo '<script>window.location.href = "?admin=categories";</script>';
        exit();
    }

    $id             = (int)($_POST['item_id'] ?? 0);
    $fixedAssetId   = (int)($_POST['fixed_asset_id'] ?? 0);
    $request_id     = (int)($_POST['request_id'] ?? 0);
    $disposed_qty   = (int)($_POST['disposed_qty'] ?? 0);
    $note           = trim($_POST['note'] ?? '');
    
    if (!$is_admin) {
        showAlert('ທ່ານບໍ່ມີສິດປະຕິບັດການນີ້', 'error');
        echo '<script>window.location.href = "?admin=categories";</script>';
        exit();
    }

    if ($fixedAssetId > 0) {
        try {
            if ($request_id <= 0 || $disposed_qty <= 0) {
                throw new RuntimeException('Invalid fixed asset disposal request.');
            }

            $pdo->beginTransaction();

            $returnStmt = $pdo->prepare(
                'SELECT fixed_asset_id, quantity, item_condition, status
                 FROM return_requests WHERE id = ? FOR UPDATE'
            );
            $returnStmt->execute([$request_id]);
            $returnRequest = $returnStmt->fetch(PDO::FETCH_ASSOC);
            if (!$returnRequest ||
                (int)$returnRequest['fixed_asset_id'] !== $fixedAssetId ||
                $returnRequest['status'] !== 'approved' ||
                !in_array($returnRequest['item_condition'], ['damaged', 'broken'], true) ||
                (int)$returnRequest['quantity'] !== $disposed_qty) {
                throw new RuntimeException('The fixed asset return is no longer eligible for disposal.');
            }

            $assetStmt = $pdo->prepare(
                'SELECT id, asset_tag, name, quantity, department, location, custodian, head_unit
                 FROM fixed_assets WHERE id = ? AND is_active = 1 FOR UPDATE'
            );
            $assetStmt->execute([$fixedAssetId]);
            $asset = $assetStmt->fetch(PDO::FETCH_ASSOC);
            if (!$asset || (int)$asset['quantity'] < $disposed_qty) {
                throw new RuntimeException('Fixed asset quantity is insufficient or no longer active.');
            }

            $previousQuantity = (int)$asset['quantity'];
            $newQuantity = $previousQuantity - $disposed_qty;
            $assetUpdate = $pdo->prepare(
                'UPDATE fixed_assets SET quantity = ?, is_active = ? WHERE id = ? AND is_active = 1'
            );
            $assetUpdate->execute([$newQuantity, $newQuantity > 0 ? 1 : 0, $fixedAssetId]);
            if ($assetUpdate->rowCount() !== 1) {
                throw new RuntimeException('Fixed asset quantity could not be updated.');
            }

            $requestUpdate = $pdo->prepare(
                "UPDATE return_requests SET status = 'disposed'
                 WHERE id = ? AND fixed_asset_id = ? AND status = 'approved'"
            );
            $requestUpdate->execute([$request_id, $fixedAssetId]);
            if ($requestUpdate->rowCount() !== 1) {
                throw new RuntimeException('Return request could not be marked as disposed.');
            }

            $historyRemark = 'ສະສາງ fixed asset ຈາກຄຳຂໍ RETURN-' . $request_id .
                ' (Asset tag: ' . ($asset['asset_tag'] ?? '-') . ')';
            if ($note !== '') {
                $historyRemark .= ' - ' . $note;
            }
            $historyStmt = $pdo->prepare(
                "INSERT INTO fixed_asset_history
                    (fixed_asset_id, action_type, reference_no, issued_to, department, location,
                     head_unit, quantity, remark, created_by)
                 VALUES (?, 'retired', ?, ?, ?, ?, ?, ?, ?, ?)"
            );
            $historyStmt->execute([
                $fixedAssetId,
                'DISPOSE-' . $request_id,
                $asset['custodian'],
                $asset['department'],
                $asset['location'],
                $asset['head_unit'],
                $disposed_qty,
                $historyRemark,
                $_SESSION['user_id'] ?? null,
            ]);

            $pdo->commit();
            showAlert('ສະສາງອຸປະກອນຖາວອນ ແລະຫັກຈຳນວນອອກຈາກສະຕັອກສຳເລັດ', 'success');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Fixed asset disposal failed: ' . $e->getMessage());
            showAlert('ບໍ່ສາມາດສະສາງອຸປະກອນຖາວອນໄດ້ ກະລຸນາລອງໃໝ່', 'error');
        }

        echo '<script>window.location.href = "?admin=categories";</script>';
        exit();
    }
    
    try {
        if (!isset($pdo)) {
            throw new Exception('ບໍ່ສາມາດເຊື່ອມຕໍ່ຖານຂໍ້ມູນ');
        }

        $pdo->beginTransaction();

        $stmtSel = $pdo->prepare("SELECT id, name, quantity, damaged_quantity, item_code, (SELECT item_condition FROM return_requests WHERE id = ?) AS return_condition FROM items WHERE id = ? FOR UPDATE");
        $stmtSel->execute([$request_id, $id]);
        $item = $stmtSel->fetch(PDO::FETCH_ASSOC);

        if (!$item) {
            throw new Exception('ບໍ່ພົບອຸປະກອນ');
        }

        if ($disposed_qty <= 0) {
            showAlert('ຈຳນວນທີ່ຕ້ອງສະສາງບໍ່ຖືກຕ້ອງ', 'warning');
            echo '<script>window.location.href = "?admin=categories";</script>';
            exit();
        }

        $current_qty = (int)$item['quantity'];

        // ກວດສອບວ່າຈຳນວນໃນສະຕັອກພໍໃຫ້ລົບອອກຫຼືບໍ່
        if ($current_qty < $disposed_qty) {
            throw new Exception("ຈຳນວນອຸປະກອນໃນສະຕັອກເກົ່າບໍ່ພໍໃຫ້ລົບອອກ! (ມີຢູ່: {$current_qty} ອັນ)");
        }
        
        // ຕັດອອກຈາກຈຳນວນທັງໝົດທີ່ມີ (quantity)
        $new_qty     = max(0, $current_qty - $disposed_qty); 
        $new_damaged = max(0, (int)($item['damaged_quantity'] ?? 0) - $disposed_qty);
        $now         = date('Y-m-d H:i:s');
        $disposed_by_user     = $_SESSION['username'] ?? 'admin';
        $disposed_by_fullname = !empty($_SESSION['fullname']) ? $_SESSION['fullname'] : $disposed_by_user;

        // 1. ອັບເດດ items (ຕັດ quantity ທັງໝົດ ແລະ damaged_quantity ອອກ)
        $stmtUpd = $pdo->prepare("
            UPDATE items 
            SET quantity = ?,
                damaged_quantity = ?,
                last_disposed_at = ?,
                last_disposed_by = ? 
            WHERE id = ?
        ");
        $stmtUpd->execute([$new_qty, $new_damaged, $now, $disposed_by_fullname, $id]);

        // 2. ອັບເດດສະຖານະໃນ return_requests ເປັນ 'disposed' 
        if ($request_id > 0) {
            $stmtUpdReq = $pdo->prepare("UPDATE return_requests SET status = 'disposed' WHERE id = ?");
            $stmtUpdReq->execute([$request_id]);
        } else {
            $stmtUpdReq = $pdo->prepare("UPDATE return_requests SET status = 'disposed' WHERE item_id = ? AND item_condition IN ('damaged', 'broken') AND status = 'approved'");
            $stmtUpdReq->execute([$id]);
        }

        // 3. ບັນທຶກ disposal_history
        $stmtHist = $pdo->prepare("
            INSERT INTO disposal_history (
                item_id, item_code, item_name, 
                disposed_quantity, previous_quantity, new_quantity,
                disposed_by, disposed_by_fullname, note, disposed_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmtHist->execute([
            $id,
            $item['item_code'] ?? '',
            $item['name'] ?? '',
            $disposed_qty,
            $current_qty,
            $new_qty,
            $disposed_by_user,
            $disposed_by_fullname,
            $note,
            $now
        ]);

        // 4. ບັນທຶກ stock_movements
        $user_id_for_log = $_SESSION['user_id'] ?? 1;
        $remark_text     = !empty($note) ? "ຊຳລະ: " . $note : 'ຊຳລະ/ສະສາງອຸປະກອນຊຳຣຸດ';
        
        $stmtStockMove = $pdo->prepare("
            INSERT INTO stock_movements (
                item_id, movement_type, quantity, old_quantity, new_quantity, note, created_by, created_at
            ) VALUES (?, 'dispose', ?, ?, ?, ?, ?, ?)
        ");
        $stmtStockMove->execute([
            $id, $disposed_qty, $current_qty, $new_qty, $remark_text, $user_id_for_log, $now
        ]);

        recordLog($pdo, $id, 'DISPOSE', "ຊຳລະ/ສະສາງອຸປະກອນ '{$item['name']}' ຈຳນວນ {$disposed_qty} ", $disposed_by_fullname);

        $pdo->commit();

        showAlert("ຊຳລະ/ສະສາງອຸປະກອນຊຳລຸດ ແລະ ຕັດອອກຈາກຈຳນວນທັງໝົດທີ່ມີສຳເລັດ!", 'success');

    } catch (Exception $e) {
        if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
        error_log('Item disposal failed: ' . $e->getMessage());
        showAlert('ເກີດຂໍ້ຜິດພາດ ກະລຸນາລອງໃໝ່', 'error');
    }
    echo '<script>window.location.href = "?admin=categories";</script>';
    exit();
}

// ============================================================
// 3. FETCH DAMAGED/BROKEN RETURN REQUESTS READY FOR DISPOSAL
// ============================================================
$pending_damaged_requests = [];

if (isset($pdo)) {
    try {
        $stmtDamagedReq = $pdo->query("
            SELECT rr.*,
                   COALESCE(fa.name, i.name, 'ອຸປະກອນ') AS item_name,
                   COALESCE(fa.asset_tag, rr.asset_code, i.item_code, '-') AS item_code,
                   u.fullname AS requester_name
            FROM return_requests rr
            LEFT JOIN items i ON rr.item_id = i.id
            LEFT JOIN fixed_assets fa ON rr.fixed_asset_id = fa.id AND fa.is_active = 1
            LEFT JOIN users u ON rr.user_id = u.id
            WHERE ((rr.fixed_asset_id IS NOT NULL AND fa.id IS NOT NULL)
                OR (rr.fixed_asset_id IS NULL AND rr.item_id IS NOT NULL AND i.id IS NOT NULL))
              AND rr.item_condition IN ('damaged', 'broken')
              AND rr.status = 'approved'
            ORDER BY rr.id DESC
        ");
        $pending_damaged_requests = $stmtDamagedReq->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        showAlert('ເກີດຂໍ້ຜິດພາດ ກະລຸນາລອງໃໝ່', 'error');
    }
}
?>

<!-- Header Section -->
<div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
    <div class="flex items-start gap-3">
        <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-rose-50 text-rose-600">
            <i class="fas fa-box-open text-xl"></i>
        </span>
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-gray-900">ສະສາງອຸປະກອນຊຳຮຸດ</h1>
            <p class="mt-1 text-sm text-gray-500">ຈັດການອຸປະກອນທີ່ຖືກສົ່ງຄືນໃນສະພາບຊຳຮຸດ ຫຼື ເປ່ເພ</p>
        </div>
    </div>
    <div class="inline-flex items-center gap-2 self-start rounded-xl border border-gray-200 bg-white px-3 py-2 shadow-sm sm:self-auto">
        <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-indigo-50 text-indigo-600">
            <i class="fas fa-user-shield"></i>
        </span>
        <div>
            <p class="text-xs text-gray-400">ຜູ້ດຳເນີນການ</p>
            <p class="text-sm font-semibold text-gray-800"><?php echo htmlspecialchars($current_fullname ?: $current_username, ENT_QUOTES, 'UTF-8'); ?></p>
        </div>
    </div>
</div>

<!-- Flash Alert Notification -->
<?php
$alert = getAlert();
if ($alert): ?>
    <div role="status" class="mb-5 flex items-start gap-3 rounded-xl border p-4 shadow-sm <?php echo $alert['type'] === 'success' ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-rose-200 bg-rose-50 text-rose-800'; ?>">
        <i class="fas <?php echo $alert['type'] === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'; ?> mt-0.5"></i>
        <?php echo htmlspecialchars($alert['message']); ?>
    </div>
<?php endif; ?>

<!-- 🔔 ກ່ອງແຈ້ງເຕືອນຄຳຂໍສົ່ງຄືນອຸປະກອນຊຳຣຸດ/ເປ່ເພ -->
<section class="mb-6 overflow-hidden rounded-2xl border border-amber-200 bg-white shadow-sm">
    <div class="flex flex-col gap-3 border-b border-amber-100 bg-gradient-to-r from-amber-50 via-white to-orange-50 p-5 sm:flex-row sm:items-center sm:justify-between sm:px-6">
        <div class="flex items-center gap-3">
            <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-amber-100 text-amber-700">
                <i class="fas fa-triangle-exclamation"></i>
            </span>
            <div>
                <h2 class="font-bold text-gray-900">ລາຍການລໍຖ້າສະສາງ</h2>
                <p class="mt-0.5 text-xs text-gray-500">ອຸປະກອນສະພາບຊຳຮຸດ/ເປ່ເພທີ່ອະນຸມັດແລ້ວ</p>
            </div>
        </div>
        <?php if (!empty($pending_damaged_requests)): ?>
            <span class="inline-flex items-center gap-2 self-start rounded-full border border-amber-200 bg-white px-3 py-1.5 text-sm font-semibold text-amber-800 shadow-sm sm:self-auto">
                <span class="h-2 w-2 rounded-full bg-amber-500"></span>
                <?php echo number_format(count($pending_damaged_requests)); ?> ລາຍການ
            </span>
        <?php endif; ?>
    </div>

    <div class="p-4 sm:p-6">
        <?php if (!empty($pending_damaged_requests)): ?>
            <div class="space-y-3">
                <?php foreach ($pending_damaged_requests as $req): ?>
                    <?php
                    $isBroken = ($req['item_condition'] ?? '') === 'broken';
                    $conditionLabel = $isBroken ? 'ເປ່ເພໜັກ' : 'ຊຳຮຸດ';
                    $conditionClass = $isBroken
                        ? 'border-rose-200 bg-rose-50 text-rose-700'
                        : 'border-orange-200 bg-orange-50 text-orange-700';
                    ?>
                    <article class="flex flex-col gap-4 rounded-xl border border-gray-200 bg-white p-4 transition hover:border-amber-300 hover:shadow-md sm:flex-row sm:items-center sm:justify-between sm:p-5">
                        <div class="flex min-w-0 items-start gap-3">
                            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl <?php echo $isBroken ? 'bg-rose-50 text-rose-600' : 'bg-orange-50 text-orange-600'; ?>">
                                <i class="fas fa-screwdriver-wrench"></i>
                            </span>
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h3 class="font-semibold text-gray-900"><?php echo htmlspecialchars($req['item_name'], ENT_QUOTES, 'UTF-8'); ?></h3>
                                    <span class="rounded-md bg-gray-100 px-2 py-0.5 font-mono text-xs text-gray-500"><?php echo htmlspecialchars($req['item_code'] ?? '-', ENT_QUOTES, 'UTF-8'); ?></span>
                                    <?php if (!empty($req['fixed_asset_id'])): ?>
                                        <span class="rounded-full border border-indigo-100 bg-indigo-50 px-2 py-0.5 text-xs font-medium text-indigo-700">ຊັບສິນຖາວອນ</span>
                                    <?php endif; ?>
                                    <span class="inline-flex items-center rounded-full border px-2 py-0.5 text-xs font-semibold <?php echo $conditionClass; ?>"><?php echo $conditionLabel; ?></span>
                                </div>
                                <div class="mt-2 flex flex-wrap gap-x-5 gap-y-1.5 text-xs text-gray-500">
                                    <span class="inline-flex items-center gap-1.5"><i class="fas fa-user text-gray-400"></i><?php echo htmlspecialchars($req['requester_name'] ?? 'ບໍ່ລະບຸ', ENT_QUOTES, 'UTF-8'); ?></span>
                                    <span class="inline-flex items-center gap-1.5"><i class="fas fa-building text-gray-400"></i><?php echo htmlspecialchars($req['department'] ?? '-', ENT_QUOTES, 'UTF-8'); ?></span>
                                    <span class="inline-flex items-center gap-1.5"><i class="fas fa-boxes-stacked text-gray-400"></i>ຈຳນວນ <?php echo number_format((int)$req['quantity']); ?></span>
                                </div>
                            </div>
                        </div>
                        <button type="button" onclick="openDisposeModal(<?php echo (int)($req['item_id'] ?? 0); ?>, <?php echo (int)$req['id']; ?>, <?php echo htmlspecialchars(json_encode((string)($req['item_name'] ?? ''), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8'); ?>, <?php echo (int)$req['quantity']; ?>, <?php echo (int)($req['fixed_asset_id'] ?? 0); ?>)"
                                class="inline-flex shrink-0 items-center justify-center gap-2 rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-emerald-700 focus:outline-none focus:ring-4 focus:ring-emerald-100">
                            <i class="fas fa-box-archive"></i> ສະສາງ / ຕັດສະຕັອກ
                        </button>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="flex flex-col items-center rounded-xl border border-dashed border-gray-200 bg-gray-50 px-6 py-12 text-center">
                <span class="mb-3 flex h-14 w-14 items-center justify-center rounded-2xl bg-emerald-50 text-emerald-600">
                    <i class="fas fa-circle-check text-2xl"></i>
                </span>
                <p class="font-semibold text-gray-800">ບໍ່ມີລາຍການລໍຖ້າສະສາງ</p>
                <p class="mt-1 text-sm text-gray-500">ຄຳຂໍສົ່ງຄືນອຸປະກອນຊຳຮຸດ/ເປ່ເພທີ່ອະນຸມັດແລ້ວຈະສະແດງຢູ່ບ່ອນນີ້</p>
            </div>
        <?php endif; ?>
    </div>
</section>

<!-- Modal Dispose -->
<div id="disposeModal" class="fixed inset-0 z-50 hidden flex items-center justify-center bg-gray-950/50 p-4 backdrop-blur-sm">
    <div class="w-full max-w-lg rounded-2xl border border-gray-100 bg-white p-5 shadow-2xl sm:p-6">
        <div class="mb-5 flex items-start justify-between gap-3">
            <div class="flex items-start gap-3">
                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-rose-50 text-rose-600">
                    <i class="fas fa-box-archive text-lg"></i>
                </span>
                <div>
                    <h3 class="text-lg font-bold text-gray-900">ຢືນຢັນການສະສາງອຸປະກອນ</h3>
                    <p class="mt-1 text-sm text-gray-500">ກວດສອບຂໍ້ມູນກ່ອນຕັດຈຳນວນອອກຈາກສະຕັອກ</p>
                </div>
            </div>
            <button type="button" onclick="closeDisposeModal()" aria-label="ປິດ"
                    class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-gray-400 transition hover:bg-gray-100 hover:text-gray-700">
                <i class="fas fa-times"></i>
            </button>
        </div>

        <div class="mb-4 flex items-start justify-between gap-4 rounded-xl border border-rose-100 bg-rose-50/70 p-4">
            <div class="min-w-0">
                <p class="text-xs font-medium text-rose-700">ອຸປະກອນທີ່ຈະສະສາງ</p>
                <p id="disposeItemName" class="mt-1 break-words font-semibold text-gray-900"></p>
            </div>
            <div class="shrink-0 rounded-lg border border-rose-100 bg-white px-3 py-2 text-center shadow-sm">
                <p class="text-xs text-gray-500">ຈຳນວນ</p>
                <p id="disposeQty" class="mt-0.5 text-lg font-bold text-rose-600"></p>
            </div>
        </div>

        <div class="mb-4 grid grid-cols-1 gap-3 rounded-xl border border-gray-100 bg-gray-50 p-4 text-sm sm:grid-cols-2">
            <div>
                <p class="text-xs text-gray-500">ຜູ້ດຳເນີນການ</p>
                <p class="mt-1 font-semibold text-indigo-700"><?php echo htmlspecialchars($current_fullname ?: $current_username, ENT_QUOTES, 'UTF-8'); ?></p>
            </div>
            <div>
                <p class="text-xs text-gray-500">ຊື່ຜູ້ໃຊ້</p>
                <p class="mt-1 font-medium text-gray-700">@<?php echo htmlspecialchars($current_username, ENT_QUOTES, 'UTF-8'); ?></p>
            </div>
            <div class="sm:col-span-2">
                <p class="text-xs text-gray-500">ວັນທີ / ເວລາ</p>
                <p class="mt-1 font-medium text-gray-700"><?php echo date('d/m/Y H:i:s'); ?></p>
            </div>
        </div>

        <div role="alert" class="mb-4 flex items-start gap-2 rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs leading-relaxed text-amber-800">
            <i class="fas fa-triangle-exclamation mt-0.5 shrink-0"></i>
            <span>ເມື່ອຢືນຢັນແລ້ວ ຈຳນວນທີ່ສະສາງຈະຖືກຫັກອອກຈາກສະຕັອກທັນທີ.</span>
        </div>

        <div class="mb-5">
            <label for="disposeNote" class="mb-1.5 block text-sm font-medium text-gray-700">ໝາຍເຫດ <span class="font-normal text-gray-400">(ຖ້າມີ)</span></label>
            <textarea id="disposeNote" rows="3" class="w-full rounded-xl border border-gray-200 bg-white p-3 text-sm transition placeholder:text-gray-400 focus:border-emerald-400 focus:outline-none focus:ring-4 focus:ring-emerald-100" placeholder="ບັນທຶກເຫດຜົນການສະສາງ..."></textarea>
        </div>

        <form method="POST" id="disposeForm">
            <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
            <input type="hidden" name="item_id" id="dispose_id">
            <input type="hidden" name="fixed_asset_id" id="dispose_fixed_asset_id">
            <input type="hidden" name="request_id" id="dispose_request_id">
            <input type="hidden" name="disposed_qty" id="dispose_qty_hidden">
            <input type="hidden" name="dispose_item" value="1">
            <input type="hidden" name="note" id="dispose_note_hidden">
            
            <div class="flex flex-col-reverse justify-end gap-2 border-t border-gray-100 pt-4 sm:flex-row">
                <button type="button" onclick="closeDisposeModal()" class="rounded-xl border border-gray-200 bg-white px-4 py-2.5 text-sm font-medium text-gray-600 transition hover:bg-gray-50">ກັບຄືນ</button>
                <button type="button" onclick="submitDispose()" class="inline-flex items-center justify-center gap-2 rounded-xl bg-emerald-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-emerald-700 focus:outline-none focus:ring-4 focus:ring-emerald-100">
                    <i class="fas fa-check"></i> ຢືນຢັນສະສາງ
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function openDisposeModal(itemId, requestId, name, qty, fixedAssetId) {
    document.getElementById('dispose_id').value = itemId;
    document.getElementById('dispose_fixed_asset_id').value = fixedAssetId || '';
    document.getElementById('dispose_request_id').value = requestId;
    document.getElementById('dispose_qty_hidden').value = qty;
    document.getElementById('disposeItemName').textContent = '"' + name + '"';
    document.getElementById('disposeQty').textContent = qty;
    document.getElementById('disposeNote').value = '';
    document.getElementById('disposeModal').classList.remove('hidden');
}

function closeDisposeModal() {
    document.getElementById('disposeModal').classList.add('hidden');
}

function submitDispose() {
    const note = document.getElementById('disposeNote').value;
    document.getElementById('dispose_note_hidden').value = note;
    document.getElementById('disposeForm').submit();
}

document.getElementById('disposeModal').addEventListener('click', function(e) { 
    if (e.target === this) closeDisposeModal(); 
});
</script>
