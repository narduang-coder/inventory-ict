<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/attachments.php';
checkRole(['admin']);
// admin_request.php - ຈັດການຄຳຂໍເບີກ ແລະ ຄຳຂໍສົ່ງຄືນອຸປະກອນ

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$stockMovementHasCondition = false;
try {
    $stockMovementHasCondition = (bool)$pdo->query("SHOW COLUMNS FROM stock_movements LIKE 'item_condition'")->fetch();
} catch (Exception $e) {
    $stockMovementHasCondition = false;
}

// ============================================================
// 1. ປະມວນຜົນຟອມ (Update Status & Stock Management)
// ============================================================
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    
    // ----------------------------------------------------
    // A. ຈັດການຄຳຂໍເບີກອຸປະກອນ (Requests Approval/Rejection)
    // ----------------------------------------------------
    if (isset($_POST['update_status'])) {
        $csrf_token = $_POST['csrf_token'] ?? '';
        if (function_exists('verifyCSRFToken') && !verifyCSRFToken($csrf_token)) {
            if (function_exists('showAlert')) showAlert('ຂໍ້ມູນບໍ່ປອດໄພ (CSRF Token Invalid)', 'error');
            echo '<script>window.location.href = "?admin=requests";</script>';
            exit();
        }

        $request_id = (int)($_POST['request_id'] ?? 0);
        $status     = $_POST['status'] ?? null;
        $admin_note = trim($_POST['admin_note'] ?? '');
        
        try {
            $pdo->beginTransaction();

            if ($status !== null && $request_id > 0) {
                $stmt = $pdo->prepare("UPDATE requests SET status = ?, admin_note = ? WHERE id = ?");
                $stmt->execute([$status, $admin_note, $request_id]);
            } else {
                throw new Exception("ຂໍ້ມູນຄຳຂໍບໍ່ຖືກຕ້ອງ!");
            }

            if ($status == 'approved') {
                $reqStmt = $pdo->prepare("SELECT r.*, u.fullname FROM requests r JOIN users u ON r.user_id = u.id WHERE r.id = ?");
                $reqStmt->execute([$request_id]);
                $requestData = $reqStmt->fetch(PDO::FETCH_ASSOC);

                if (!$requestData) {
                    throw new Exception("ບໍ່ພົບຂໍ້ມູນຄຳຂໍເບີກ #{$request_id}");
                }

                $itemsStmt = $pdo->prepare("SELECT item_id, quantity FROM request_items WHERE request_id = ?");
                $itemsStmt->execute([$request_id]);
                $requestedItems = $itemsStmt->fetchAll(PDO::FETCH_ASSOC);
                
                $checkStock = $pdo->prepare("SELECT quantity, name, serial_number FROM items WHERE id = ? FOR UPDATE");
                $stmtUpdateStock = $pdo->prepare("UPDATE items SET quantity = quantity - ? WHERE id = ?");

                $stmtMovement = $pdo->prepare("
                    INSERT INTO stock_movements (
                        item_id, movement_type, quantity, old_quantity, new_quantity, 
                        to_department, serial_number, note, created_by, created_at
                    ) VALUES (?, 'issue', ?, ?, ?, ?, ?, ?, ?, NOW())
                ");

                $stmtIssuance = $pdo->prepare("
                    INSERT INTO item_issuances (
                        issue_code, item_id, issued_to, department, quantity, issue_date, status, remark, created_by, created_at
                    ) VALUES (?, ?, ?, ?, ?, NOW(), 'issued', ?, ?, NOW())
                ");

                foreach ($requestedItems as $item) {
                    $checkStock->execute([$item['item_id']]);
                    $stock = $checkStock->fetch(PDO::FETCH_ASSOC);

                    $requested_qty = (int)$item['quantity'];
                    $current_qty   = $stock ? (int)$stock['quantity'] : 0;

                    if (!$stock || $current_qty < $requested_qty) {
                        $itemName = $stock['name'] ?? 'ID: '.$item['item_id'];
                        throw new Exception("ບໍ່ສາມາດອະນຸມັດໄດ້ ເນື່ອງຈາກອຸປະກອນ {$itemName} ມີບໍ່ພໍໃນສາງ (ມີຢູ່: {$current_qty} ອັນ)");
                    }

                    $old_qty = $current_qty;
                    $new_qty = $old_qty - $requested_qty;

                    $stmtUpdateStock->execute([$requested_qty, $item['item_id']]);

                    $dept = !empty($requestData['department']) ? $requestData['department'] : 'ບໍ່ລະບຸພະແນກ';
                    $note = "ເບີກຈ່າຍຕາມຄຳຂໍ ID: #{$request_id}" . ($admin_note ? " ({$admin_note})" : "");
                    
                    $stmtMovement->execute([
                        $item['item_id'],
                        $requested_qty,
                        $old_qty,
                        $new_qty,
                        $dept,
                        $stock['serial_number'] ?? null,
                        $note,
                        $_SESSION['user_id'] ?? null
                    ]);

                    $issue_code = 'ISS-' . date('Ym') . '-' . sprintf("%04d", rand(1, 9999));

                    $stmtIssuance->execute([
                        $issue_code,
                        $item['item_id'],
                        $requestData['fullname'],
                        $dept,
                        $requested_qty,
                        $note,
                        $_SESSION['user_id'] ?? null
                    ]);
                }
            }
           
            $pdo->commit();

            if (function_exists('showAlert')) showAlert('ອັບເດດສະຖານະສຳເລັດ', 'success');
            if (function_exists('logActivity')) logActivity("ອັບເດດສະຖານະຄຳຂໍ ID: {$request_id} ເປັນ: {$status}");
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if (function_exists('showAlert')) showAlert('ເກີດຂໍ້ຜິດພາດ ກະລຸນາລອງໃໝ່', 'error');
        }

        $current_tab = $_GET['tab'] ?? 'pending';
        echo "<script>window.location.href = '?admin=requests&tab={$current_tab}';</script>";
        exit();
    }

    // ----------------------------------------------------
    // B. ຈັດການການອະນຸມັດຮັບຄືນອຸປະກອນ (Return Requests Approval)
    // ----------------------------------------------------
    if (isset($_POST['action_approve_return'])) {
        $csrf_token = $_POST['csrf_token'] ?? '';
        if (function_exists('verifyCSRFToken') && !verifyCSRFToken($csrf_token)) {
            if (function_exists('showAlert')) showAlert('ຂໍ້ມູນບໍ່ປອດໄພ (CSRF Token Invalid)', 'error');
            echo '<script>window.location.href = "?admin=requests&tab=returns";</script>';
            exit();
        }

        $return_id  = (int)($_POST['return_id'] ?? 0);
        $admin_note = trim($_POST['admin_note'] ?? '');

        try {
            $pdo->beginTransaction();

            // 1. ດຶງຂໍ້ມູນຄຳຂໍສົ່ງຄືນ
            $stFetch = $pdo->prepare("
                SELECT r.*, i.item_code, i.serial_number AS item_serial,
                       fa.name AS fixed_asset_name, fa.asset_tag AS fixed_asset_tag,
                       fa.quantity AS fixed_asset_quantity, fa.department AS fixed_asset_department
                FROM return_requests r 
                LEFT JOIN items i ON r.item_id = i.id 
                LEFT JOIN fixed_assets fa ON r.fixed_asset_id = fa.id
                WHERE r.id = ? AND r.status = 'pending'
                FOR UPDATE
            ");
            $stFetch->execute([$return_id]);
            $returnReq = $stFetch->fetch(PDO::FETCH_ASSOC);

            if ($returnReq) {
                // 2. ອັບເດດສະຖານະຄຳຂໍສົ່ງຄືນເປັນ 'approved'
                $stApprove = $pdo->prepare("
                    UPDATE return_requests 
                    SET status = 'approved', reason = CONCAT(IFNULL(reason, ''), ' [ໝາຍເຫດ Admin: ', ?, ']')
                    WHERE id = ?
                ");
                $stApprove->execute([$admin_note, $return_id]);

                if (!empty($returnReq['fixed_asset_id'])) {
                    $return_destination = is_string($_POST['return_destination'] ?? null)
                        ? trim($_POST['return_destination'])
                        : '';
                    if ($return_destination === '' || mb_strlen($return_destination) > 200 ||
                        $return_destination === $returnReq['department']) {
                        throw new RuntimeException('ກະລຸນາລະບຸປາຍທາງຮັບຄືນໃຫ້ຖືກຕ້ອງ');
                    }

                    $stFixedAsset = $pdo->prepare(
                        'SELECT * FROM fixed_assets
                         WHERE id = ? AND department = ? AND is_active = 1 FOR UPDATE'
                    );
                    $stFixedAsset->execute([$returnReq['fixed_asset_id'], $returnReq['department']]);
                    $fixedAsset = $stFixedAsset->fetch(PDO::FETCH_ASSOC);
                    $return_qty = (int)$returnReq['quantity'];
                    if (!$fixedAsset || (int)$fixedAsset['quantity'] < $return_qty) {
                        throw new RuntimeException('ຈຳນວນຊັບສິນບໍ່ພໍ ຫຼືຊັບສິນຖືກຍ້າຍແລ້ວ');
                    }

                    if ((int)$fixedAsset['quantity'] === $return_qty) {
                        $stMoveAsset = $pdo->prepare(
                            'UPDATE fixed_assets
                             SET department = ?, location = NULL, custodian = NULL, head_unit = NULL, asset_condition = ?
                             WHERE id = ?'
                        );
                        $stMoveAsset->execute([$return_destination, $returnReq['item_condition'], $fixedAsset['id']]);
                        $destinationAssetId = (int)$fixedAsset['id'];
                    } else {
                        $stReduceAsset = $pdo->prepare(
                            'UPDATE fixed_assets SET quantity = quantity - ? WHERE id = ?'
                        );
                        $stReduceAsset->execute([$return_qty, $fixedAsset['id']]);

                        $stCreateDestinationAsset = $pdo->prepare(
                            'INSERT INTO fixed_assets
                                (asset_tag, name, serial_number, brand, model, asset_category, quantity,
                                 purchase_cost, acquired_date, department, location, custodian, head_unit,
                                 image_data, image_mime, image_name, doc_data, doc_mime, doc_name,
                                 asset_condition, remark, is_active)
                             SELECT NULL, name, serial_number, brand, model, asset_category, ?,
                                    purchase_cost, acquired_date, ?, NULL, NULL, NULL,
                                    image_data, image_mime, image_name, doc_data, doc_mime, doc_name,
                                    ?, remark, 1
                             FROM fixed_assets WHERE id = ?'
                        );
                        $stCreateDestinationAsset->execute([
                            $return_qty,
                            $return_destination,
                            $returnReq['item_condition'],
                            $fixedAsset['id'],
                        ]);
                        $destinationAssetId = (int)$pdo->lastInsertId();
                    }

                    $historyRemark = 'ຮັບຄືນຈາກ ' . $returnReq['department'] .
                        ' (Asset tag: ' . ($returnReq['asset_code'] ?? '-') . ')';
                    if ($admin_note !== '') {
                        $historyRemark .= ' - ' . $admin_note;
                    }
                    $stFixedAssetHistory = $pdo->prepare(
                        "INSERT INTO fixed_asset_history
                            (fixed_asset_id, action_type, reference_no, issued_to, department, location,
                             head_unit, quantity, remark, created_by)
                         VALUES (?, 'transferred', ?, NULL, ?, NULL, NULL, ?, ?, ?)"
                    );
                    $stFixedAssetHistory->execute([
                        $destinationAssetId,
                        'RETURN-' . $return_id,
                        $return_destination,
                        $return_qty,
                        $historyRemark,
                        $_SESSION['user_id'] ?? null,
                    ]);

                    $stDestination = $pdo->prepare(
                        'UPDATE return_requests SET return_destination = ?, fixed_asset_id = ? WHERE id = ?'
                    );
                    $stDestination->execute([$return_destination, $destinationAssetId, $return_id]);
                    $msg_status = 'ອະນຸມັດຄືນ ແລະຍ້າຍຊັບສິນໄປ ' . $return_destination . ' ສຳເລັດ';
                } else {
                // 3. ຄົ້ນຫາ item_id ເກົ່າ ໂດຍໃຊ້ item_code (ເຊັ່ນ: 002) ຫຼື item_id ທີ່ສົ່ງມາ
                $target_item_id = $returnReq['item_id'];
                if (!empty($returnReq['item_code'])) {
                    $stCheckCode = $pdo->prepare("SELECT id FROM items WHERE item_code = ? LIMIT 1");
                    $stCheckCode->execute([$returnReq['item_code']]);
                    $foundItem = $stCheckCode->fetch(PDO::FETCH_ASSOC);
                    if ($foundItem) {
                        $target_item_id = $foundItem['id'];
                    }
                }

                // 4. ດຶງຈຳນວນເດີມທີ່ມີຢູ່ໃນ items
                $stGetStock = $pdo->prepare("SELECT quantity, serial_number FROM items WHERE id = ? FOR UPDATE");
                $stGetStock->execute([$target_item_id]);
                $itemStock = $stGetStock->fetch(PDO::FETCH_ASSOC);

                if (!$itemStock) {
                    throw new Exception("ບໍ່ພົບຂໍ້ມູນອຸປະກອນໃນສາງທີ່ລະຫັດກົງກັນ!");
                }

                // 5. ບວກຈຳນວນອຸປະກອນຮັບຄືນ ເຂົ້າໃນ quantity (ສະຕັອກເກົ່າ) ທຸກກໍລະນີ
                $return_qty = (int)$returnReq['quantity'];
                $old_qty    = (int)($itemStock['quantity'] ?? 0);
                $new_qty    = $old_qty + $return_qty;

                $stStock = $pdo->prepare("UPDATE items SET quantity = quantity + ? WHERE id = ?");
                $stStock->execute([$return_qty, $target_item_id]);
                
                $msg_status = "ອະນຸມັດຮັບຄືນ ແລະ ບວກເຂົ້າສະຕັອກເກົ່າສຳເລັດ";

                // 6. ກຳນົດ Serial Number
                $serial_number = $returnReq['serial_number'] ?? $returnReq['item_serial'] ?? ($itemStock['serial_number'] ?? null);

                // 7. ບັນທຶກປະຫວັດການເຄື່ອນໄຫວລົງ stock_movements
                $note = "ຮັບຄືນອຸປະກອນລະຫັດ: {$returnReq['item_code']} ຈາກພະແນກ: {$returnReq['department']} (ສະພາບ: {$returnReq['item_condition']})" . ($admin_note ? " - {$admin_note}" : "");
                if ($stockMovementHasCondition) {
                    $stMovement = $pdo->prepare("
                        INSERT INTO stock_movements (
                            item_id, movement_type, item_condition, quantity, old_quantity, new_quantity, 
                            from_department, serial_number, note, created_by, created_at
                        ) VALUES (?, 'return', ?, ?, ?, ?, ?, ?, ?, ?, NOW())
                    ");
                    $stMovement->execute([
                        $target_item_id,
                        $returnReq['item_condition'] ?? null,
                        $return_qty,
                        $old_qty,
                        $new_qty,
                        $returnReq['department'],
                        $serial_number,
                        $note,
                        $_SESSION['user_id'] ?? null
                    ]);
                } else {
                    $stMovement = $pdo->prepare("
                        INSERT INTO stock_movements (
                            item_id, movement_type, quantity, old_quantity, new_quantity, 
                            from_department, serial_number, note, created_by, created_at
                        ) VALUES (?, 'return', ?, ?, ?, ?, ?, ?, ?, NOW())
                    ");
                    $stMovement->execute([
                        $target_item_id,
                        $return_qty,
                        $old_qty,
                        $new_qty,
                        $returnReq['department'],
                        $serial_number,
                        $note,
                        $_SESSION['user_id'] ?? null
                    ]);
                }

                // 8. ອັບເດດສະຖານະໃນ item_issuances ເປັນ 'returned'
                if (!empty($returnReq['issuance_id'])) {
                    $stIssuance = $pdo->prepare("UPDATE item_issuances SET status = 'returned' WHERE id = ?");
                    $stIssuance->execute([$returnReq['issuance_id']]);
                } else {
                    $stIssuance = $pdo->prepare("
                        UPDATE item_issuances 
                        SET status = 'returned' 
                        WHERE item_id = ? AND status = 'issued' 
                        ORDER BY id DESC LIMIT 1
                    ");
                    $stIssuance->execute([$target_item_id]);
                }
                }

                $pdo->commit();
                if (function_exists('showAlert')) showAlert($msg_status, 'success');
            } else {
                $pdo->rollBack();
                if (function_exists('showAlert')) showAlert('ບໍ່ພົບຂໍ້ມູນ ຫຼື ຄຳຂໍຖືກດຳເນີນການໄປແລ້ວ', 'error');
            }
        } catch (Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Return approval failed: ' . $e->getMessage());
            if (function_exists('showAlert')) showAlert('ເກີດຂໍ້ຜິດພາດ ກະລຸນາລອງໃໝ່', 'error');
        }

        $return_page = max(1, (int)($_POST['return_page'] ?? 1));
        $return_search = trim($_POST['return_search'] ?? '');
        $redirect_url = '?admin=requests&tab=returns&return_page=' . $return_page . '&return_search=' . rawurlencode($return_search);
        echo '<script>window.location.href = ' . json_encode($redirect_url) . ';</script>';
        exit();
    }

    if (isset($_POST['action_reject_return'])) {
        $csrf_token = $_POST['csrf_token'] ?? '';
        if (function_exists('verifyCSRFToken') && !verifyCSRFToken($csrf_token)) {
            if (function_exists('showAlert')) showAlert('ຂໍ້ມູນບໍ່ປອດໄພ (CSRF Token Invalid)', 'error');
            echo '<script>window.location.href = "?admin=requests&tab=returns";</script>';
            exit();
        }

        $return_id = (int)($_POST['return_id'] ?? 0);
        $admin_note = trim($_POST['admin_note'] ?? '');
        try {
            $stmt = $pdo->prepare("\n                UPDATE return_requests\n                SET status = 'rejected',\n                    reason = CONCAT(IFNULL(reason, ''), IF(? = '', '', CONCAT(' [Admin rejected: ', ?, ']')))\n                WHERE id = ? AND status = 'pending'\n            ");
            $stmt->execute([$admin_note, $admin_note, $return_id]);
            if ($stmt->rowCount() !== 1) {
                throw new RuntimeException('Return request not found or already processed');
            }
            if (function_exists('showAlert')) showAlert('ປະຕິເສດຄຳຂໍສົ່ງຄືນສຳເລັດ', 'success');
        } catch (Exception $e) {
            if (function_exists('showAlert')) showAlert('ບໍ່ສາມາດປະຕິເສດຄຳຂໍໄດ້ ລາຍການອາດຖືກດຳເນີນການແລ້ວ', 'error');
        }

        $return_page = max(1, (int)($_POST['return_page'] ?? 1));
        $return_search = trim($_POST['return_search'] ?? '');
        $redirect_url = '?admin=requests&tab=returns&return_page=' . $return_page . '&return_search=' . rawurlencode($return_search);
        echo '<script>window.location.href = ' . json_encode($redirect_url) . ';</script>';
        exit();
    }
}

// ============================================================
// 2. ດຶງຂໍ້ມູນຄຳຂໍ
// ============================================================
$pending  = $pdo->query("SELECT r.*, u.fullname FROM requests r JOIN users u ON r.user_id = u.id WHERE r.status = 'pending' ORDER BY r.created_at DESC")->fetchAll(PDO::FETCH_ASSOC);
$approved_search = trim($_GET['approved_search'] ?? '');
$approved_page = max(1, (int)($_GET['approved_page'] ?? 1));
$approved_page_size = 10;
$approved_where = "WHERE r.status = 'approved'";
$approved_params = [];
if ($approved_search !== '') {
    $approved_where .= " AND (CAST(r.id AS CHAR) LIKE ? OR u.fullname LIKE ? OR r.purpose LIKE ? OR r.department LIKE ?)";
    $approved_like = '%' . $approved_search . '%';
    $approved_params = array_fill(0, 4, $approved_like);
}
$approvedCountStmt = $pdo->prepare("SELECT COUNT(*) FROM requests r JOIN users u ON r.user_id = u.id {$approved_where}");
$approvedCountStmt->execute($approved_params);
$approved_total = (int)$approvedCountStmt->fetchColumn();
$approved_page_count = max(1, (int)ceil($approved_total / $approved_page_size));
$approved_page = min($approved_page, $approved_page_count);
$approved_offset = ($approved_page - 1) * $approved_page_size;
$approvedStmt = $pdo->prepare("SELECT r.*, u.fullname FROM requests r JOIN users u ON r.user_id = u.id {$approved_where} ORDER BY r.created_at DESC LIMIT {$approved_page_size} OFFSET {$approved_offset}");
$approvedStmt->execute($approved_params);
$approved = $approvedStmt->fetchAll(PDO::FETCH_ASSOC);
$rejected = $pdo->query("SELECT r.*, u.fullname FROM requests r JOIN users u ON r.user_id = u.id WHERE r.status = 'rejected' ORDER BY r.created_at DESC LIMIT 20")->fetchAll(PDO::FETCH_ASSOC);

$return_search = trim($_GET['return_search'] ?? '');
$return_page = max(1, (int)($_GET['return_page'] ?? 1));
$return_page_size = 10;
$return_departments = $pdo->query(
    "SELECT dept_name FROM departments
     WHERE dept_name IS NOT NULL AND TRIM(dept_name) <> ''
     ORDER BY dept_name ASC"
)->fetchAll(PDO::FETCH_COLUMN);
$return_where = "WHERE rr.status = 'pending'";
$return_params = [];
if ($return_search !== '') {
    $return_where .= " AND (u.fullname LIKE ? OR rr.department LIKE ? OR i.name LIKE ? OR i.item_code LIKE ?
        OR i.serial_number LIKE ? OR fa.name LIKE ? OR fa.asset_tag LIKE ? OR fa.serial_number LIKE ? OR rr.reason LIKE ?)";
    $search_like = '%' . $return_search . '%';
    $return_params = array_fill(0, 9, $search_like);
}

$returnCountStmt = $pdo->prepare("\n    SELECT COUNT(*)\n    FROM return_requests rr\n    LEFT JOIN items i ON rr.item_id = i.id\n    LEFT JOIN fixed_assets fa ON rr.fixed_asset_id = fa.id\n    LEFT JOIN users u ON rr.user_id = u.id\n    {$return_where}\n");
$returnCountStmt->execute($return_params);
$return_total = (int)$returnCountStmt->fetchColumn();
$return_page_count = max(1, (int)ceil($return_total / $return_page_size));
$return_page = min($return_page, $return_page_count);
$return_offset = ($return_page - 1) * $return_page_size;

$sqlReturns = "
    SELECT 
        rr.*,
        COALESCE(fa.name, i.name, 'ຊັບສິນ') AS item_name,
        COALESCE(fa.asset_tag, rr.asset_code, i.item_code, '-') AS item_code,
        COALESCE(fa.serial_number, i.serial_number) AS serial_number,
        COALESCE(i.unit, 'ອັນ') AS unit,
        fa.brand AS fixed_asset_brand,
        fa.model AS fixed_asset_model,
        fa.asset_category,
        u.fullname as user_name
    FROM return_requests rr
    LEFT JOIN items i ON rr.item_id = i.id
    LEFT JOIN fixed_assets fa ON rr.fixed_asset_id = fa.id
    LEFT JOIN users u ON rr.user_id = u.id
    {$return_where}
    ORDER BY rr.created_at DESC
    LIMIT {$return_page_size} OFFSET {$return_offset}
";
$returnStmt = $pdo->prepare($sqlReturns);
$returnStmt->execute($return_params);
$return_requests = $returnStmt->fetchAll(PDO::FETCH_ASSOC);
$return_request_attachments = [];
if ($return_requests) {
    $returnIds = array_map('intval', array_column($return_requests, 'id'));
    $placeholders = implode(',', array_fill(0, count($returnIds), '?'));
    $returnAttachmentStmt = $pdo->prepare(
        "SELECT id, return_request_id
         FROM return_request_attachments
         WHERE return_request_id IN ({$placeholders})
         ORDER BY id"
    );
    $returnAttachmentStmt->execute($returnIds);
    foreach ($returnAttachmentStmt->fetchAll(PDO::FETCH_ASSOC) as $attachment) {
        $return_request_attachments[(int)$attachment['return_request_id']][] = (int)$attachment['id'];
    }
}

function getRequestItems($pdo, $request_id) {
    $stmt = $pdo->prepare("SELECT ri.*, i.name, i.unit, i.serial_number FROM request_items ri JOIN items i ON ri.item_id = i.id WHERE ri.request_id = ?");
    $stmt->execute([$request_id]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$all_requests_detail = [];
$all_list = array_merge($pending, $approved, $rejected);
$attachmentStmt = $pdo->prepare("SELECT id, original_filename, file_path, mime_type, file_size FROM request_attachments WHERE request_id = ? ORDER BY id ASC");
foreach ($all_list as $req) {
    $items = getRequestItems($pdo, $req['id']);
    $attachmentStmt->execute([$req['id']]);
    $attachments = $attachmentStmt->fetchAll(PDO::FETCH_ASSOC);
    $formatted_date = function_exists('formatDate') ? formatDate($req['request_date']) : $req['request_date'];
    
    $all_requests_detail[$req['id']] = [
        'id'           => $req['id'],
        'fullname'     => $req['fullname'],
        'department'   => $req['department'] ?? '',
        'purpose'      => $req['purpose'],
        'status'       => $req['status'],
        'request_date' => $formatted_date,
        'admin_note'   => $req['admin_note'] ?? '',
        'items'        => $items,
        'attachments'  => $attachments
    ];
}

$tab = isset($_GET['tab']) ? $_GET['tab'] : 'pending';
?>

<div class="mb-6">
    <h1 class="text-2xl font-bold text-gray-800">ຈັດການຄຳຂໍເບີກ ແລະ ສົ່ງຄືນອຸປະກອນ</h1>
    <p class="text-gray-600">ອະນຸມັດ ຫຼື ປະຕິເສດຄຳຂໍເບີກ ແລະ ອະນຸມັດຮັບຄືນອຸປະກອນ</p>
</div>

<?php if (function_exists('getAlert')): ?>
    <?php $alert = getAlert(); if ($alert): ?>
        <div class="p-4 mb-4 rounded-lg <?php echo $alert['type'] == 'success' ? 'bg-green-100 text-green-700 border border-green-200' : 'bg-red-100 text-red-700 border border-red-200'; ?>">
            <i class="fas <?php echo $alert['type'] == 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'; ?> mr-2"></i>
            <?php echo htmlspecialchars($alert['message']); ?>
        </div>
    <?php endif; ?>
<?php endif; ?>

<!-- Tabs -->
<div class="flex border-b mb-6 overflow-x-auto">
    <button onclick="switchTab('pending')" class="px-4 py-2 font-medium whitespace-nowrap <?php echo $tab == 'pending' ? 'text-blue-600 border-b-2 border-blue-600' : 'text-gray-500 hover:text-gray-700'; ?>">
        ລໍຖ້າອະນຸມັດເບີກ (<?php echo count($pending); ?>)
    </button>
    <button onclick="switchTab('returns')" class="px-4 py-2 font-medium whitespace-nowrap <?php echo $tab == 'returns' ? 'text-blue-600 border-b-2 border-blue-600' : 'text-gray-500 hover:text-gray-700'; ?>">
        <i class="fas fa-rotate-left mr-1"></i>ຄຳຂໍສົ່ງຄືນ (<?php echo $return_total; ?>)
    </button>
    <button onclick="switchTab('approved')" class="px-4 py-2 font-medium whitespace-nowrap <?php echo $tab == 'approved' ? 'text-blue-600 border-b-2 border-blue-600' : 'text-gray-500 hover:text-gray-700'; ?>">
        ອະນຸມັດເບີກແລ້ວ (<?php echo $approved_total; ?>)
    </button>
    <button onclick="switchTab('rejected')" class="px-4 py-2 font-medium whitespace-nowrap <?php echo $tab == 'rejected' ? 'text-blue-600 border-b-2 border-blue-600' : 'text-gray-500 hover:text-gray-700'; ?>">
        ປະຕິເສດເບີກ (<?php echo count($rejected); ?>)
    </button>
</div>

<!-- 1. ລໍຖ້າອະນຸມັດເບີກ -->
<div id="tab-pending" class="<?php echo $tab != 'pending' ? 'hidden' : ''; ?>">
    <?php if (count($pending) > 0): ?>
        <?php foreach ($pending as $request): 
            $request_items = $all_requests_detail[$request['id']]['items'] ?? [];
            $display_date  = function_exists('formatDate') ? formatDate($request['request_date']) : $request['request_date'];
        ?>
            <div class="card mb-4 p-4 bg-white rounded-xl shadow-sm border">
                <div class="flex flex-wrap justify-between items-start gap-4">
                    <div>
                        <div class="flex items-center gap-2 mb-1">
                            <span class="text-sm font-medium text-gray-500">#<?php echo $request['id']; ?></span>
                            <span class="text-xs px-2 py-1 bg-yellow-100 text-yellow-800 rounded-full">ລໍຖ້າອະນຸມັດ</span>
                        </div>
                        <h3 class="text-lg font-bold text-gray-800"><?php echo htmlspecialchars($request['fullname']); ?></h3>
                        <p class="text-xs text-indigo-700 mt-1"><i class="fas fa-building mr-1"></i>ພະແນກ: <?php echo htmlspecialchars($request['department'] ?? 'ບໍ່ລະບຸ'); ?></p>
                        <p class="text-sm text-gray-600"><?php echo htmlspecialchars($request['purpose']); ?></p>
                        <p class="text-xs text-gray-400 mt-1">ວັນທີ: <?php echo htmlspecialchars($display_date); ?></p>
                    </div>
                    <div class="flex gap-2">
                        <button onclick="showRequestDetail(<?php echo $request['id']; ?>)" class="text-blue-600 hover:text-blue-800 flex items-center gap-1 text-sm font-medium">
                            <i class="fas fa-eye"></i> ເບິ່ງລາຍລະອຽດ
                        </button>
                    </div>
                </div>
                
                <div class="mt-3 pt-3 border-t">
                    <div class="flex flex-wrap gap-2">
                        <?php foreach ($request_items as $item): ?>
                            <span class="text-xs bg-gray-100 px-2 py-1 rounded">
                                <?php echo htmlspecialchars($item['name']); ?>
                                <?php if (!empty($item['serial_number'])): ?>
                                    <span class="font-mono text-gray-500">(SN: <?php echo htmlspecialchars($item['serial_number']); ?>)</span>
                                <?php endif; ?>
                                - <?php echo (int)$item['quantity']; ?> <?php echo htmlspecialchars($item['unit']); ?>
                            </span>
                        <?php endforeach; ?>
                    </div>
                    
                    <div class="mt-3 flex flex-wrap gap-2">
                        <button onclick="updateStatus(<?php echo $request['id']; ?>, 'approved')" class="px-4 py-2 bg-green-500 text-white rounded-lg hover:bg-green-600 text-sm">
                            <i class="fas fa-check mr-1"></i>ອະນຸມັດ
                        </button>
                        <button onclick="updateStatus(<?php echo $request['id']; ?>, 'rejected')" class="px-4 py-2 bg-red-500 text-white rounded-lg hover:bg-red-600 text-sm">
                            <i class="fas fa-times mr-1"></i>ປະຕິເສດ
                        </button>
                        <button type="button" onclick="printRequestDraft(<?php echo $request['id']; ?>)" class="px-4 py-2 bg-slate-100 text-slate-700 rounded-lg hover:bg-slate-200 text-sm border border-slate-200">
                            <i class="fas fa-print mr-1"></i>ພິມໃບເບີກ
                        </button>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    <?php else: ?>
        <div class="text-center py-12 text-gray-500">
            <i class="fas fa-check-circle text-4xl text-green-500 mb-3 block"></i>
            <p>ບໍ່ມີຄຳຂໍເບີກທີ່ລໍຖ້າອະນຸມັດ</p>
        </div>
    <?php endif; ?>
</div>

<!-- 2. ຄຳຂໍສົ່ງຄືນອຸປະກອນ -->
<div id="tab-returns" class="<?php echo $tab != 'returns' ? 'hidden' : ''; ?>">
    <section class="overflow-hidden rounded-2xl border border-amber-200 bg-white shadow-sm">
        <div class="border-b border-amber-100 bg-gradient-to-r from-amber-50 via-white to-orange-50 p-5 sm:p-6">
            <div class="flex flex-col gap-5 lg:flex-row lg:items-center lg:justify-between">
                <div class="flex items-start gap-3">
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-amber-100 text-amber-700 shadow-sm">
                        <i class="fas fa-rotate-left text-lg"></i>
                    </span>
                    <div>
                        <h3 class="text-lg font-bold text-gray-900">ຄຳຂໍສົ່ງຄືນອຸປະກອນ</h3>
                        <p class="mt-1 text-sm text-gray-500">ກວດສອບລາຍການທີ່ລໍຖ້າການອະນຸມັດ</p>
                    </div>
                </div>
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
                    <span class="inline-flex items-center justify-center gap-2 rounded-full border border-amber-200 bg-white px-3 py-2 text-sm font-semibold text-amber-800 shadow-sm">
                        <span class="h-2 w-2 rounded-full bg-amber-500"></span>
                        <?php echo number_format($return_total); ?> ລາຍການລໍຖ້າ
                    </span>
                    <form method="GET" class="flex items-center gap-2">
                    <input type="hidden" name="admin" value="requests">
                    <input type="hidden" name="tab" value="returns">
                    <input type="hidden" name="return_page" value="1">
                    <label class="sr-only" for="returnSearch">ຄົ້ນຫາຄຳຂໍສົ່ງຄືນ</label>
                    <input id="returnSearch" type="search" name="return_search" value="<?php echo htmlspecialchars($return_search, ENT_QUOTES, 'UTF-8'); ?>" placeholder="ຄົ້ນຫາຊື່, ອຸປະກອນ, ພະແນກ..." class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm shadow-sm transition placeholder:text-gray-400 focus:border-amber-400 focus:outline-none focus:ring-4 focus:ring-amber-100 sm:w-72">
                    <button type="submit" class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-amber-600 text-white shadow-sm transition hover:bg-amber-700 focus:outline-none focus:ring-4 focus:ring-amber-200" title="ຄົ້ນຫາ" aria-label="ຄົ້ນຫາ">
                        <i class="fas fa-search"></i>
                    </button>
                    <?php if ($return_search !== ''): ?>
                        <a href="?admin=requests&amp;tab=returns" class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-gray-200 bg-white text-gray-500 shadow-sm transition hover:border-rose-200 hover:bg-rose-50 hover:text-rose-600" title="ລ້າງຄົ້ນຫາ" aria-label="ລ້າງຄົ້ນຫາ">
                            <i class="fas fa-times"></i>
                        </a>
                    <?php endif; ?>
                    </form>
                </div>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[1050px] border-collapse text-left">
                <thead>
                    <tr class="border-b border-gray-200 bg-gray-50 text-xs font-semibold uppercase tracking-wide text-gray-500">
                        <th class="whitespace-nowrap px-4 py-3.5">ວັນທີ / ຜູ້ສົ່ງຄືນ</th>
                        <th class="whitespace-nowrap px-4 py-3.5">ພະແນກ</th>
                        <th class="px-4 py-3.5">ອຸປະກອນ</th>
                        <th class="whitespace-nowrap px-4 py-3.5">Serial Number</th>
                        <th class="whitespace-nowrap px-4 py-3.5 text-center">ຈຳນວນ</th>
                        <th class="whitespace-nowrap px-4 py-3.5 text-center">ສະພາບ</th>
                        <th class="whitespace-nowrap px-4 py-3.5 text-center">ສະຖານະ</th>
                        <th class="whitespace-nowrap px-4 py-3.5 text-center">ຈັດການ</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 text-sm">
                    <?php if (!empty($return_requests)): ?>
                        <?php foreach ($return_requests as $ret): ?>
                            <tr class="transition-colors hover:bg-amber-50/40">
                                <td class="whitespace-nowrap px-4 py-4">
                                    <span class="block font-semibold text-gray-800"><?php echo htmlspecialchars($ret['user_name'] ?? 'ຜູ້ໃຊ້'); ?></span>
                                    <span class="mt-1 block text-xs text-gray-400"><i class="far fa-calendar-alt mr-1"></i><?php echo date('d/m/Y H:i', strtotime($ret['created_at'])); ?></span>
                                </td>
                                <td class="px-4 py-4">
                                    <span class="inline-flex items-center gap-1.5 rounded-lg border border-indigo-100 bg-indigo-50 px-2.5 py-1.5 text-xs font-semibold text-indigo-700">
                                        <i class="fas fa-building text-indigo-500 mr-1"></i><?php echo htmlspecialchars($ret['department']); ?>
                                    </span>
                                </td>
                                <td class="max-w-xs px-4 py-4">
                                    <div class="font-semibold text-gray-800"><?php echo htmlspecialchars($ret['item_name']); ?></div>
                                    <div class="mt-1 inline-flex rounded bg-gray-100 px-1.5 py-0.5 font-mono text-xs text-gray-500"><?php echo htmlspecialchars($ret['item_code']); ?></div>
                                    <?php if (!empty($ret['fixed_asset_id'])): ?>
                                        <div class="mt-1.5 text-xs text-gray-500">
                                            <?php echo htmlspecialchars(trim(($ret['fixed_asset_brand'] ?? '') . ' ' . ($ret['fixed_asset_model'] ?? ''))); ?>
                                            <?php if (!empty($ret['asset_category'])): ?> · <?php echo htmlspecialchars($ret['asset_category']); ?><?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                    <?php if (!empty($ret['reason'])): ?>
                                        <p class="mt-1.5 max-w-xs truncate text-xs italic text-gray-500" title="<?php echo htmlspecialchars($ret['reason'], ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($ret['reason']); ?></p>
                                    <?php endif; ?>
                                    <?php foreach ($return_request_attachments[(int)$ret['id']] ?? [] as $attachmentId): ?>
                                        <a href="<?php echo htmlspecialchars(APP_BASE_URL . '/api/get_return_attachment.php?id=' . $attachmentId, ENT_QUOTES, 'UTF-8'); ?>"
                                           target="_blank" rel="noopener noreferrer"
                                           class="mt-2 mr-1 inline-flex items-center gap-1 rounded-md border border-sky-100 bg-sky-50 px-2 py-1 text-xs font-medium text-sky-700 transition hover:bg-sky-100">
                                            <i class="fas fa-paperclip"></i> ເບິ່ງໄຟລ໌ແນບ
                                        </a>
                                    <?php endforeach; ?>
                                </td>
                                <td class="whitespace-nowrap px-4 py-4 font-mono text-xs text-gray-700">
                                    <?php if (!empty($ret['serial_number'])): ?>
                                        <span class="inline-flex rounded-md border border-gray-200 bg-gray-50 px-2 py-1 font-semibold text-gray-700">
                                            SN: <?php echo htmlspecialchars($ret['serial_number']); ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-gray-300">—</span>
                                    <?php endif; ?>
                                </td>
                                <td class="whitespace-nowrap px-4 py-4 text-center">
                                    <span class="inline-flex min-w-14 items-center justify-center rounded-lg bg-gray-100 px-2.5 py-1.5 font-bold text-gray-700">
                                        <?php echo number_format($ret['quantity']); ?> <span class="ml-1 text-xs font-medium text-gray-500"><?php echo htmlspecialchars($ret['unit']); ?></span>
                                    </span>
                                </td>
                                <td class="whitespace-nowrap px-4 py-4 text-center">
                                    <?php 
                                    $cond_badges = [
                                        'good' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                        'fair' => 'bg-amber-50 text-amber-700 border-amber-200',
                                        'damaged' => 'bg-orange-50 text-orange-700 border-orange-200',
                                        'broken' => 'bg-rose-50 text-rose-700 border-rose-200'
                                    ];
                                    $cond_labels = [
                                        'good' => 'ດີ',
                                        'fair' => 'ປານກາງ',
                                        'damaged' => 'ເປ່ເພ',
                                        'broken' => 'ເພ/ຊຳລຸດໜັກ'
                                    ];
                                    $ckey = $ret['item_condition'] ?? 'good';
                                    ?>
                                    <span class="inline-flex items-center px-2.5 py-1 text-xs font-semibold border rounded-full <?php echo $cond_badges[$ckey] ?? $cond_badges['good']; ?>">
                                        <?php echo $cond_labels[$ckey] ?? 'ດີ'; ?>
                                    </span>
                                </td>
                                <td class="whitespace-nowrap px-4 py-4 text-center">
                                    <span class="inline-flex items-center gap-1.5 rounded-full border border-amber-200 bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-700">
                                        <span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span>ລໍຖ້າ
                                    </span>
                                </td>
                                <td class="whitespace-nowrap px-4 py-4 text-center">
                                    <div class="flex items-center justify-center gap-2">
                                        <button onclick="openApproveReturnModal(<?php echo (int)$ret['id']; ?>, <?php echo htmlspecialchars(json_encode($ret['item_name'] ?? '', JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP), ENT_QUOTES, 'UTF-8'); ?>, <?php echo (int)$ret['quantity']; ?>, false, <?php echo !empty($ret['fixed_asset_id']) ? 'true' : 'false'; ?>)" class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-600 px-3 py-2 text-xs font-semibold text-white shadow-sm transition hover:bg-emerald-700 focus:outline-none focus:ring-4 focus:ring-emerald-100">
                                            <i class="fas fa-check-circle"></i> ອະນຸມັດ
                                        </button>
                                        <button type="button" onclick="openRejectReturnModal(<?php echo (int)$ret['id']; ?>)" class="inline-flex items-center gap-1.5 rounded-lg border border-rose-200 bg-white px-3 py-2 text-xs font-semibold text-rose-700 transition hover:bg-rose-50 focus:outline-none focus:ring-4 focus:ring-rose-100">
                                            <i class="fas fa-times-circle"></i> ປະຕິເສດ
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="8" class="px-6 py-16 text-center">
                                <div class="mx-auto flex max-w-sm flex-col items-center">
                                    <span class="mb-4 flex h-14 w-14 items-center justify-center rounded-2xl bg-gray-100 text-gray-400">
                                        <i class="fas fa-inbox text-2xl"></i>
                                    </span>
                                    <span class="font-semibold text-gray-700"><?php echo $return_search !== '' ? 'ບໍ່ພົບລາຍການທີ່ຄົ້ນຫາ' : 'ບໍ່ມີຄຳຂໍສົ່ງຄືນ'; ?></span>
                                    <span class="mt-1 text-sm text-gray-400"><?php echo $return_search !== '' ? 'ລອງປ່ຽນຄຳຄົ້ນຫາ ຫຼືລ້າງການຄົ້ນຫາ' : 'ລາຍການທີ່ລໍຖ້າອະນຸມັດຈະສະແດງຢູ່ບ່ອນນີ້'; ?></span>
                                    <?php if ($return_search !== ''): ?>
                                        <a href="?admin=requests&amp;tab=returns" class="mt-4 inline-flex items-center gap-2 rounded-lg border border-gray-200 bg-white px-3 py-2 text-sm font-medium text-gray-600 shadow-sm transition hover:bg-gray-50">
                                            <i class="fas fa-times"></i> ລ້າງການຄົ້ນຫາ
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php if ($return_total > 0): ?>
            <div class="flex flex-col items-center justify-between gap-3 border-t border-gray-100 bg-gray-50/70 p-4 text-sm text-gray-500 sm:flex-row">
                <span>ສະແດງ <?php echo $return_offset + 1; ?>-<?php echo min($return_offset + $return_page_size, $return_total); ?> ຈາກ <?php echo $return_total; ?> ລາຍການ (10 ລາຍການ/ໜ້າ)</span>
                <div class="flex items-center gap-2">
                    <?php if ($return_page > 1): ?>
                        <a href="?admin=requests&amp;tab=returns&amp;return_page=<?php echo $return_page - 1; ?>&amp;return_search=<?php echo rawurlencode($return_search); ?>" class="rounded-lg border border-gray-200 bg-white px-3 py-2 font-medium text-gray-600 shadow-sm transition hover:border-amber-300 hover:text-amber-700">ກ່ອນໜ້າ</a>
                    <?php else: ?>
                        <span class="rounded-lg border border-gray-200 bg-gray-100 px-3 py-2 text-gray-300">ກ່ອນໜ້າ</span>
                    <?php endif; ?>
                    <span class="px-1 font-medium text-gray-600"><?php echo $return_page; ?> / <?php echo $return_page_count; ?></span>
                    <?php if ($return_page < $return_page_count): ?>
                        <a href="?admin=requests&amp;tab=returns&amp;return_page=<?php echo $return_page + 1; ?>&amp;return_search=<?php echo rawurlencode($return_search); ?>" class="rounded-lg border border-gray-200 bg-white px-3 py-2 font-medium text-gray-600 shadow-sm transition hover:border-amber-300 hover:text-amber-700">ຖັດໄປ</a>
                    <?php else: ?>
                        <span class="rounded-lg border border-gray-200 bg-gray-100 px-3 py-2 text-gray-300">ຖັດໄປ</span>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </section>
</div>

<!-- 3. ອະນຸມັດເບີກແລ້ວ -->
<div id="tab-approved" class="<?php echo $tab != 'approved' ? 'hidden' : ''; ?>">
    <?php if ($approved_total > 0): ?>
        <div class="card bg-white rounded-xl shadow-sm border overflow-hidden">
            <div class="p-4 border-b flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <span class="text-sm font-semibold text-gray-700"><?php echo $approved_total; ?> ລາຍການທີ່ອະນຸມັດ</span>
                <form method="GET" class="flex items-center gap-2">
                    <input type="hidden" name="admin" value="requests">
                    <input type="hidden" name="tab" value="approved">
                    <input type="hidden" name="approved_page" value="1">
                    <input type="search" name="approved_search" value="<?php echo htmlspecialchars($approved_search, ENT_QUOTES, 'UTF-8'); ?>" placeholder="ຄົ້ນຫາ ID, ຜູ້ຂໍ, ຈຸດປະສົງ..." class="w-full sm:w-72 px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-200">
                    <button type="submit" class="px-3 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg text-sm" title="ຄົ້ນຫາ"><i class="fas fa-search"></i></button>
                    <?php if ($approved_search !== ''): ?>
                        <a href="?admin=requests&amp;tab=approved" class="px-3 py-2 border rounded-lg text-gray-600 hover:bg-gray-50" title="ລ້າງຄົ້ນຫາ"><i class="fas fa-times"></i></a>
                    <?php endif; ?>
                </form>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead>
                        <tr class="border-b">
                            <th class="text-left py-2 px-3 text-sm font-medium text-gray-500">ID</th>
                            <th class="text-left py-2 px-3 text-sm font-medium text-gray-500">ຜູ້ຂໍ</th>
                            <th class="text-left py-2 px-3 text-sm font-medium text-gray-500">ພະແນກ</th>
                            <th class="text-left py-2 px-3 text-sm font-medium text-gray-500">ຈຸດປະສົງ</th>
                            <th class="text-left py-2 px-3 text-sm font-medium text-gray-500">ວັນທີ</th>
                            <th class="text-center py-2 px-3 text-sm font-medium text-gray-500">ຈັດການ</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($approved as $request): 
                            $display_date = function_exists('formatDate') ? formatDate($request['request_date']) : $request['request_date'];
                        ?>
                            <tr class="border-b hover:bg-gray-50">
                                <td class="py-2 px-3 text-sm">#<?php echo $request['id']; ?></td>
                                <td class="py-2 px-3 text-sm font-medium"><?php echo htmlspecialchars($request['fullname']); ?></td>
                                <td class="py-2 px-3 text-sm text-indigo-700"><?php echo htmlspecialchars($request['department'] ?? 'ບໍ່ລະບຸ'); ?></td>
                                <td class="py-2 px-3 text-sm text-gray-600"><?php echo htmlspecialchars($request['purpose']); ?></td>
                                <td class="py-2 px-3 text-sm text-gray-500"><?php echo htmlspecialchars($display_date); ?></td>
                                <td class="py-2 px-3 text-sm text-center">
                                    <div class="flex items-center justify-center gap-2 flex-wrap">
                                        <button onclick="showRequestDetail(<?php echo $request['id']; ?>)" class="text-blue-600 hover:text-blue-800 font-medium">
                                            <i class="fas fa-eye"></i> ເບິ່ງລາຍລະອຽດ
                                        </button>
                                        <button type="button" onclick="printRequestDraft(<?php echo $request['id']; ?>)" class="text-slate-600 hover:text-slate-800 font-medium">
                                            <i class="fas fa-print"></i> ພິມ
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="p-4 border-t border-gray-100 flex flex-col sm:flex-row items-center justify-between gap-3 text-sm text-gray-600">
                <span>ສະແດງ <?php echo $approved_offset + 1; ?>-<?php echo min($approved_offset + $approved_page_size, $approved_total); ?> ຈາກ <?php echo $approved_total; ?> ລາຍການ (10 ລາຍການ/ໜ້າ)</span>
                <div class="flex items-center gap-2">
                    <?php if ($approved_page > 1): ?>
                        <a href="?admin=requests&amp;tab=approved&amp;approved_page=<?php echo $approved_page - 1; ?>&amp;approved_search=<?php echo rawurlencode($approved_search); ?>" class="px-3 py-1.5 border rounded-lg hover:bg-gray-50">ກ່ອນໜ້າ</a>
                    <?php else: ?>
                        <span class="px-3 py-1.5 border rounded-lg text-gray-300">ກ່ອນໜ້າ</span>
                    <?php endif; ?>
                    <span class="px-2">ໜ້າ <?php echo $approved_page; ?> / <?php echo $approved_page_count; ?></span>
                    <?php if ($approved_page < $approved_page_count): ?>
                        <a href="?admin=requests&amp;tab=approved&amp;approved_page=<?php echo $approved_page + 1; ?>&amp;approved_search=<?php echo rawurlencode($approved_search); ?>" class="px-3 py-1.5 border rounded-lg hover:bg-gray-50">ຖັດໄປ</a>
                    <?php else: ?>
                        <span class="px-3 py-1.5 border rounded-lg text-gray-300">ຖັດໄປ</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php else: ?>
        <div class="text-center py-12 text-gray-500">
            <i class="fas fa-inbox text-4xl mb-3 block"></i>
            <p><?php echo $approved_search !== '' ? 'ບໍ່ມີຂໍ້ມູນ' : 'ບໍ່ມີຄຳຂໍເບີກທີ່ອະນຸມັດ'; ?></p>
            <?php if ($approved_search !== ''): ?>
                <a href="?admin=requests&amp;tab=approved" class="inline-flex items-center gap-2 mt-3 px-3 py-2 border border-gray-300 rounded-lg text-gray-600 hover:bg-gray-50">
                    <i class="fas fa-arrow-left"></i> ກັບຄືນ
                </a>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<!-- 4. ປະຕິເສດເບີກ -->
<div id="tab-rejected" class="<?php echo $tab != 'rejected' ? 'hidden' : ''; ?>">
    <?php if (count($rejected) > 0): ?>
        <div class="card bg-white p-4 rounded-xl shadow-sm border">
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead>
                        <tr class="border-b">
                            <th class="text-left py-2 px-3 text-sm font-medium text-gray-500">ID</th>
                            <th class="text-left py-2 px-3 text-sm font-medium text-gray-500">ຜູ້ຂໍ</th>
                            <th class="text-left py-2 px-3 text-sm font-medium text-gray-500">ພະແນກ</th>
                            <th class="text-left py-2 px-3 text-sm font-medium text-gray-500">ຈຸດປະສົງ</th>
                            <th class="text-left py-2 px-3 text-sm font-medium text-gray-500">ໝາຍເຫດ</th>
                            <th class="text-center py-2 px-3 text-sm font-medium text-gray-500">ຈັດການ</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rejected as $request): ?>
                            <tr class="border-b hover:bg-gray-50">
                                <td class="py-2 px-3 text-sm">#<?php echo $request['id']; ?></td>
                                <td class="py-2 px-3 text-sm font-medium"><?php echo htmlspecialchars($request['fullname']); ?></td>
                                <td class="py-2 px-3 text-sm text-indigo-700"><?php echo htmlspecialchars($request['department'] ?? 'ບໍ່ລະບຸ'); ?></td>
                                <td class="py-2 px-3 text-sm text-gray-600"><?php echo htmlspecialchars($request['purpose']); ?></td>
                                <td class="py-2 px-3 text-sm text-gray-500"><?php echo !empty($request['admin_note']) ? htmlspecialchars($request['admin_note']) : '-'; ?></td>
                                <td class="py-2 px-3 text-sm text-center">
                                    <div class="flex items-center justify-center gap-2 flex-wrap">
                                        <button onclick="showRequestDetail(<?php echo $request['id']; ?>)" class="text-blue-600 hover:text-blue-800 font-medium">
                                            <i class="fas fa-eye"></i> ເບິ່ງລາຍລະອຽດ
                                        </button>
                                        <button type="button" onclick="printRequestDraft(<?php echo $request['id']; ?>)" class="text-slate-600 hover:text-slate-800 font-medium">
                                            <i class="fas fa-print"></i> ພິມ
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php else: ?>
        <div class="text-center py-12 text-gray-500">
            <i class="fas fa-inbox text-4xl mb-3 block"></i>
            <p>ບໍ່ມີຄຳຂໍເບີກທີ່ປະຕິເສດ</p>
        </div>
    <?php endif; ?>
</div>

<!-- Modal ສະແດງລາຍລະອຽດຄຳຂໍເບີກ -->
<div id="detailModal" class="fixed inset-0 bg-black/50 flex items-center justify-center hidden z-50 p-4">
    <div class="bg-white rounded-2xl max-w-lg w-full overflow-hidden shadow-xl">
        <div class="p-6">
            <div class="flex justify-between items-center mb-4 pb-2 border-b">
                <h3 class="text-xl font-bold text-gray-800">ລາຍລະອຽດຄຳຂໍເບີກ</h3>
                <button onclick="closeDetailModal()" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times text-xl"></i>
                </button>
            </div>
            
            <div id="detailModalContent" class="py-2"></div>
            
            <div class="flex justify-end mt-6 pt-3 border-t gap-2">
                <button type="button" id="detailPrintButton" class="px-4 py-2 bg-slate-100 text-slate-700 border border-slate-200 rounded-lg hover:bg-slate-200 text-sm font-medium">
                    <i class="fas fa-print mr-1"></i>ພິມໃບເບີກ
                </button>
                <button type="button" onclick="closeDetailModal()" class="px-4 py-2 bg-gray-100 text-gray-700 rounded-lg hover:bg-gray-200 text-sm font-medium">
                    ປິດ
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal ອັບເດດສະຖານະຄຳຂໍເບີກ -->
<div id="statusModal" class="fixed inset-0 bg-black/50 flex items-center justify-center hidden z-50 p-4">
    <div class="bg-white rounded-2xl max-w-md w-full">
        <div class="p-6">
            <div class="flex justify-between items-center mb-4">
                <h3 class="text-xl font-bold">ອັບເດດສະຖານະ</h3>
                <button onclick="closeStatusModal()" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times text-xl"></i>
                </button>
            </div>
            
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo function_exists('generateCSRFToken') ? generateCSRFToken() : ''; ?>">
                <input type="hidden" name="request_id" id="status_request_id">
                <input type="hidden" name="status" id="status_value">
                
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-1">ໝາຍເຫດ</label>
                    <textarea name="admin_note" id="status_note" rows="3" class="w-full p-2 border rounded-lg focus:ring-2 focus:ring-blue-500" placeholder="ລະບຸເຫດຜົນ..."></textarea>
                </div>
                
                <div class="flex justify-end gap-3">
                    <button type="button" onclick="closeStatusModal()" class="px-4 py-2 text-gray-600 border rounded-lg hover:bg-gray-50">
                        ຍົກເລີກ
                    </button>
                    <button type="submit" name="update_status" class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                        <i class="fas fa-save mr-2"></i>ບັນທຶກ
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal ອະນຸມັດຮັບຄືນອຸປະກອນ -->
<div id="modalApproveReturn" class="fixed inset-0 z-50 hidden flex items-center justify-center bg-gray-950/50 p-4 backdrop-blur-sm">
    <div class="w-full max-w-md space-y-5 rounded-2xl border border-gray-100 bg-white p-6 shadow-2xl">
        <div class="flex items-start gap-3">
            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600">
                <i class="fas fa-box-open text-lg"></i>
            </span>
            <div>
                <h3 class="text-lg font-bold text-gray-900">ຢືນຢັນການອະນຸມັດຮັບຄືນ</h3>
                <p class="mt-1 text-sm text-gray-500">ກວດສອບຂໍ້ມູນກ່ອນຢືນຢັນລາຍການ</p>
            </div>
        </div>
        <form method="POST" class="space-y-3">
            <input type="hidden" name="csrf_token" value="<?php echo function_exists('generateCSRFToken') ? generateCSRFToken() : ''; ?>">
            <input type="hidden" name="action_approve_return" value="1">
            <input type="hidden" name="return_id" id="approve_return_id">
            <input type="hidden" name="return_page" value="<?php echo $return_page; ?>">
            <input type="hidden" name="return_search" value="<?php echo htmlspecialchars($return_search, ENT_QUOTES, 'UTF-8'); ?>">

            <div class="space-y-3 rounded-xl border border-gray-100 bg-gray-50 p-4">
                <div>
                    <p class="text-xs font-medium text-gray-500">ອຸປະກອນ</p>
                    <p id="approve_item_name" class="mt-0.5 font-semibold text-gray-900"></p>
                </div>
                <div class="flex items-center justify-between border-t border-gray-200 pt-3">
                    <p class="text-sm text-gray-600">ຈຳນວນທີ່ຈະອະນຸມັດ</p>
                    <p id="approve_item_qty" class="font-bold text-emerald-700"></p>
                </div>
                <div class="border-t border-gray-200 pt-3">
                    <p class="text-xs font-medium text-gray-500">ການຈັດການ</p>
                    <p id="approve_item_target" class="mt-0.5 text-sm font-semibold text-indigo-700"></p>
                </div>
            </div>

            <div id="approveAssetDestinationWrap" class="hidden">
                <label for="approveAssetDestination" class="block text-xs font-semibold text-gray-600 mb-1">ພະແນກ/ສາງຮັບຄືນ *</label>
                <div id="approveAssetDestinationControl" class="relative">
                    <input type="text" id="approveAssetDestination" name="return_destination" maxlength="200" disabled
                           autocomplete="off" role="combobox" aria-autocomplete="list" aria-haspopup="listbox"
                           aria-controls="returnDepartmentOptions" aria-expanded="false"
                           placeholder="ເລືອກພະແນກ ຫຼືພິມຊື່ສາງ..."
                           class="w-full rounded-xl border border-gray-200 bg-white p-2.5 pr-10 text-sm shadow-sm transition focus:border-emerald-400 focus:outline-none focus:ring-4 focus:ring-emerald-100">
                    <i class="fas fa-chevron-down pointer-events-none absolute right-4 top-1/2 -translate-y-1/2 text-xs text-gray-400"></i>
                    <div id="returnDepartmentOptions" role="listbox" aria-label="ລາຍຊື່ພະແນກ"
                         class="absolute z-30 mt-2 hidden max-h-56 w-full overflow-y-auto rounded-xl border border-gray-200 bg-white p-1.5 shadow-xl">
                        <?php foreach ($return_departments as $returnDepartment): ?>
                            <button type="button" role="option"
                                    data-department="<?php echo htmlspecialchars($returnDepartment, ENT_QUOTES, 'UTF-8'); ?>"
                                    class="flex w-full items-center gap-2 rounded-lg px-3 py-2.5 text-left text-sm text-gray-700 transition hover:bg-emerald-50 hover:text-emerald-800 focus:bg-emerald-50 focus:outline-none">
                                <i class="fas fa-building w-4 text-center text-gray-400"></i>
                                <span><?php echo htmlspecialchars($returnDepartment, ENT_QUOTES, 'UTF-8'); ?></span>
                            </button>
                        <?php endforeach; ?>
                        <p id="returnDepartmentEmpty" class="hidden px-3 py-3 text-center text-sm text-gray-400">ບໍ່ພົບພະແນກ — ສາມາດພິມຊື່ສາງເອງໄດ້</p>
                    </div>
                </div>
                <p class="mt-1.5 text-xs text-gray-400">ເລືອກພະແນກຈາກລາຍການ ຫຼືພິມຊື່ສາງຮັບຄືນເອງ</p>
            </div>

            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1">ໝາຍເຫດ Admin (ຖ້າມີ)</label>
                <textarea name="admin_note" rows="2" class="w-full rounded-xl border border-gray-200 p-2.5 text-sm focus:border-emerald-400 focus:outline-none focus:ring-4 focus:ring-emerald-100" placeholder="ກວດເຊັກສະພາບຮຽບຮ້ອຍແລ້ວ..."></textarea>
            </div>

            <div class="flex justify-end gap-2 border-t border-gray-100 pt-4">
                <button type="button" onclick="document.getElementById('modalApproveReturn').classList.add('hidden')" class="rounded-xl border border-gray-200 bg-white px-4 py-2.5 text-sm font-medium text-gray-600 transition hover:bg-gray-50">ຍົກເລີກ</button>
                <button type="submit" class="rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-emerald-700 focus:outline-none focus:ring-4 focus:ring-emerald-100">
                    <i class="fas fa-check"></i> ຢືນຢັນອະນຸມັດ
                </button>
            </div>
        </form>
    </div>
</div>

<div id="modalRejectReturn" class="fixed inset-0 z-50 hidden flex items-center justify-center bg-gray-950/50 p-4 backdrop-blur-sm">
    <div class="w-full max-w-md space-y-5 rounded-2xl border border-gray-100 bg-white p-6 shadow-2xl">
        <div class="flex items-start gap-3">
            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-rose-50 text-rose-600">
                <i class="fas fa-circle-xmark text-lg"></i>
            </span>
            <div>
                <h3 class="text-lg font-bold text-gray-900">ຢືນຢັນການປະຕິເສດຄຳຂໍສົ່ງຄືນ</h3>
                <p class="mt-1 text-sm text-gray-500">ລະບຸເຫດຜົນເພື່ອແຈ້ງໃຫ້ຜູ້ຂໍຮັບຮູ້</p>
            </div>
        </div>
        <form method="POST" class="space-y-3">
            <input type="hidden" name="csrf_token" value="<?php echo function_exists('generateCSRFToken') ? generateCSRFToken() : ''; ?>">
            <input type="hidden" name="action_reject_return" value="1">
            <input type="hidden" name="return_id" id="reject_return_id">
            <input type="hidden" name="return_page" value="<?php echo $return_page; ?>">
            <input type="hidden" name="return_search" value="<?php echo htmlspecialchars($return_search, ENT_QUOTES, 'UTF-8'); ?>">
            <div>
                <label for="reject_return_note" class="block text-xs font-semibold text-gray-600 mb-1">ເຫດຜົນການປະຕິເສດ (ຖ້າມີ)</label>
                <textarea id="reject_return_note" name="admin_note" rows="3" class="w-full rounded-xl border border-gray-200 p-2.5 text-sm focus:border-rose-400 focus:outline-none focus:ring-4 focus:ring-rose-100" placeholder="ລະບຸເຫດຜົນ..."></textarea>
            </div>
            <div class="flex justify-end gap-2 border-t border-gray-100 pt-4">
                <button type="button" onclick="document.getElementById('modalRejectReturn').classList.add('hidden')" class="rounded-xl border border-gray-200 bg-white px-4 py-2.5 text-sm font-medium text-gray-600 transition hover:bg-gray-50">ຍົກເລີກ</button>
                <button type="submit" class="rounded-xl bg-rose-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-rose-700 focus:outline-none focus:ring-4 focus:ring-rose-100">
                    <i class="fas fa-times-circle"></i> ຢືນຢັນປະຕິເສດ
                </button>
            </div>
        </form>
    </div>
</div>

<script>
const requestsData = <?php echo json_encode($all_requests_detail, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;

function switchTab(tab) {
    window.location.href = '?admin=requests&tab=' + tab;
}

function updateStatus(id, status) {
    document.getElementById('status_request_id').value = id;
    document.getElementById('status_value').value = status;
    document.getElementById('statusModal').classList.remove('hidden');
}

function closeStatusModal() {
    document.getElementById('statusModal').classList.add('hidden');
}

function openApproveReturnModal(id, itemName, qty, condition, isFixedAsset) {
    document.getElementById('approve_return_id').value = id;
    document.getElementById('approve_item_name').textContent = itemName;
    document.getElementById('approve_item_qty').textContent = qty;
    const destinationWrap = document.getElementById('approveAssetDestinationWrap');
    const destinationInput = document.getElementById('approveAssetDestination');
    destinationWrap.classList.toggle('hidden', !isFixedAsset);
    destinationInput.disabled = !isFixedAsset;
    destinationInput.required = isFixedAsset;
    destinationInput.value = '';
    closeReturnDepartmentOptions();
    document.getElementById('approve_item_target').textContent = isFixedAsset
        ? 'ຍ້າຍ fixed asset ໄປປາຍທາງທີ່ລະບຸ'
        : 'ສະຕັອກເກົ່າ (quantity)';
    document.getElementById('modalApproveReturn').classList.remove('hidden');
}

function showReturnDepartmentOptions() {
    const input = document.getElementById('approveAssetDestination');
    const options = document.getElementById('returnDepartmentOptions');
    const emptyState = document.getElementById('returnDepartmentEmpty');
    const filter = input.value.trim().toLocaleLowerCase();
    let visibleCount = 0;

    options.querySelectorAll('[data-department]').forEach(function (option) {
        const matches = option.dataset.department.toLocaleLowerCase().includes(filter);
        option.hidden = !matches;
        if (matches) visibleCount++;
    });

    emptyState.classList.toggle('hidden', visibleCount > 0);
    options.classList.remove('hidden');
    input.setAttribute('aria-expanded', 'true');
}

function closeReturnDepartmentOptions() {
    const options = document.getElementById('returnDepartmentOptions');
    const input = document.getElementById('approveAssetDestination');
    options.classList.add('hidden');
    input.setAttribute('aria-expanded', 'false');
}

document.getElementById('approveAssetDestination').addEventListener('focus', showReturnDepartmentOptions);
document.getElementById('approveAssetDestination').addEventListener('input', showReturnDepartmentOptions);
document.getElementById('approveAssetDestination').addEventListener('keydown', function (event) {
    if (event.key === 'Escape') {
        closeReturnDepartmentOptions();
    } else if (event.key === 'ArrowDown') {
        const firstOption = document.querySelector('#returnDepartmentOptions [data-department]:not([hidden])');
        if (firstOption) {
            event.preventDefault();
            firstOption.focus();
        }
    }
});
document.getElementById('returnDepartmentOptions').addEventListener('click', function (event) {
    const option = event.target.closest('[data-department]');
    if (!option) return;

    const input = document.getElementById('approveAssetDestination');
    input.value = option.dataset.department;
    input.focus();
    closeReturnDepartmentOptions();
});
document.addEventListener('click', function (event) {
    const control = document.getElementById('approveAssetDestinationControl');
    if (control && !control.contains(event.target)) closeReturnDepartmentOptions();
});

function openRejectReturnModal(id) {
    document.getElementById('reject_return_id').value = id;
    document.getElementById('reject_return_note').value = '';
    document.getElementById('modalRejectReturn').classList.remove('hidden');
}

function printRequestDraft(reqId) {
    fetchAndPrintReport(`api/get_request_print.php?id=${encodeURIComponent(reqId)}`, {
        features: 'height=900,width=1000',
        closeAfterPrint: true
    }).catch(() => {
        alert('ບໍ່ສາມາດພິມໃບເບີກໄດ້ຕາມເງື່ອນໄຂຂອງລະບົບ');
    });
}

function showRequestDetail(id) {
    const data = requestsData[id];
    if (!data) return;

    document.getElementById('detailPrintButton').onclick = function() {
        printRequestDraft(id);
    };

    let statusBadge = '';
    if (data.status === 'pending') {
        statusBadge = '<span class="text-xs px-2 py-1 bg-yellow-100 text-yellow-800 rounded-full">ລໍຖ້າອະນຸມັດ</span>';
    } else if (data.status === 'approved') {
        statusBadge = '<span class="text-xs px-2 py-1 bg-green-100 text-green-800 rounded-full">ອະນຸມັດແລ້ວ</span>';
    } else {
        statusBadge = '<span class="text-xs px-2 py-1 bg-red-100 text-red-800 rounded-full">ປະຕິເສດ</span>';
    }

    let itemsHtml = '';
    if (data.items && data.items.length > 0) {
        data.items.forEach((item, index) => {
            const snText = item.serial_number ? ` <span class="text-xs text-gray-500 font-mono">(SN: ${escapeHtml(item.serial_number)})</span>` : '';
            itemsHtml += `
                <tr>
                    <td class="py-2 px-3 text-gray-400 border-b">${index + 1}</td>
                    <td class="py-2 px-3 font-medium border-b">${escapeHtml(item.name)}${snText}</td>
                    <td class="py-2 px-3 text-right border-b">${item.quantity} ${escapeHtml(item.unit)}</td>
                </tr>
            `;
        });
    } else {
        itemsHtml = '<tr><td colspan="3" class="text-center py-2 text-gray-400">ບໍ່ມີລາຍການອຸປະກອນ</td></tr>';
    }

    let adminNoteHtml = '';
    if (data.admin_note) {
        adminNoteHtml = `
            <div>
                <p class="text-xs font-semibold text-gray-500 uppercase">ໝາຍເຫດຈາກແອັດມິນ:</p>
                <p class="text-sm text-gray-800 bg-amber-50 p-2.5 rounded-lg border border-amber-200 mt-1">${escapeHtml(data.admin_note)}</p>
            </div>
        `;
    }

    let attachmentsHtml = '';
    if (data.attachments && data.attachments.length > 0) {
        const attachmentLinks = data.attachments.map(attachment => `
            <li class="flex items-center justify-between gap-3 py-2 border-b last:border-b-0">
                <span class="text-sm text-gray-700 truncate">${escapeHtml(attachment.original_filename)}</span>
                <a href="view_document.php?attachment_id=${encodeURIComponent(attachment.id)}" target="_blank" rel="noopener" class="text-sm font-medium text-blue-600 hover:text-blue-800 whitespace-nowrap">
                    <i class="fas fa-eye mr-1"></i>ເບິ່ງ
                </a>
            </li>
        `).join('');
        attachmentsHtml = `
            <div>
                <p class="text-xs font-semibold text-gray-500 uppercase mb-1">ເອກະສານແນບ:</p>
                <ul class="bg-gray-50 px-3 rounded-lg border">${attachmentLinks}</ul>
            </div>
        `;
    }

    const html = `
        <div class="space-y-4 text-left">
            <div class="flex justify-between items-start border-b pb-3">
                <div>
                    <div class="flex items-center gap-2 mb-1">
                        <span class="text-sm font-semibold text-gray-500">#${data.id}</span>
                        ${statusBadge}
                    </div>
                    <h4 class="text-lg font-bold text-gray-800">${escapeHtml(data.fullname)}</h4>
                    <p class="text-sm text-indigo-700 mt-1"><i class="fas fa-building mr-1"></i>ພະແນກ: ${escapeHtml(data.department || 'ບໍ່ລະບຸ')}</p>
                </div>
                <p class="text-xs text-gray-400">ວັນທີ: ${escapeHtml(data.request_date)}</p>
            </div>

            <div>
                <p class="text-xs font-semibold text-gray-500 uppercase">ຈຸດປະສົງ:</p>
                <p class="text-sm text-gray-800 bg-gray-50 p-2.5 rounded-lg border mt-1">${escapeHtml(data.purpose)}</p>
            </div>

            ${adminNoteHtml}

            ${attachmentsHtml}

            <div>
                <p class="text-xs font-semibold text-gray-500 uppercase mb-2">ລາຍການອຸປະກອນທີ່ຂໍເບີກ:</p>
                <div class="border rounded-lg overflow-hidden">
                    <table class="w-full text-sm text-left">
                        <thead class="bg-gray-100 text-gray-600 border-b">
                            <tr>
                                <th class="py-2 px-3">#</th>
                                <th class="py-2 px-3">ລາຍການ</th>
                                <th class="py-2 px-3 text-right">ຈຳນວນ</th>
                            </tr>
                        </thead>
                        <tbody>
                            ${itemsHtml}
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    `;

    document.getElementById('detailModalContent').innerHTML = html;
    document.getElementById('detailModal').classList.remove('hidden');
}

function escapeHtml(str) {
    if (!str) return '';
    return String(str)
        .replace(/&/g, "&amp;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;")
        .replace(/"/g, "&quot;")
        .replace(/'/g, "&#039;");
}

function closeDetailModal() {
    document.getElementById('detailModal').classList.add('hidden');
}
</script>
