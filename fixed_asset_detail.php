<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/config.php';

$assetId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$assetTag = trim((string)($_GET['tag'] ?? ''));
$custodians = [];

if (!$assetId && $assetTag === '') {
    http_response_code(400);
    $pageError = 'ລະຫັດ ຊຄທ ບໍ່ຖືກຕ້ອງ';
} else {
    if ($assetId) {
        $stmt = $pdo->prepare('SELECT * FROM fixed_assets WHERE id = ? AND is_active = 1');
        $stmt->execute([$assetId]);
    } else {
        $stmt = $pdo->prepare('SELECT * FROM fixed_assets WHERE asset_tag = ? AND is_active = 1');
        $stmt->execute([$assetTag]);
    }
    $asset = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$asset) {
        http_response_code(404);
        $pageError = 'ບໍ່ພົບຂໍ້ມູນ ຊຄທ';
    }
}

if (isset($asset) && is_array($asset)) {
    $custodianNames = [];
    $currentCustodian = trim((string)($asset['custodian'] ?? ''));
    if ($currentCustodian !== '') {
        $custodianNames[] = $currentCustodian;
        $custodians[] = [
            'name' => $currentCustodian,
            'department' => trim((string)($asset['department'] ?? '')),
            'location' => trim((string)($asset['location'] ?? '')),
            'date' => '',
            'current' => true,
        ];
    }

    try {
        $historyStmt = $pdo->prepare(
            'SELECT issued_to, department, location, created_at
             FROM fixed_asset_history
             WHERE fixed_asset_id = ? AND issued_to IS NOT NULL AND TRIM(issued_to) <> \'\'
             ORDER BY created_at DESC, id DESC'
        );
        $historyStmt->execute([(int)$asset['id']]);
        foreach ($historyStmt->fetchAll(PDO::FETCH_ASSOC) as $history) {
            $name = trim((string)($history['issued_to'] ?? ''));
            if ($name === '') continue;

            $existingIndex = array_search(mb_strtolower($name, 'UTF-8'), array_map(
                static fn(string $value): string => mb_strtolower($value, 'UTF-8'),
                $custodianNames
            ), true);

            if ($existingIndex !== false) {
                continue;
            }

            $custodianNames[] = $name;
            $custodians[] = [
                'name' => $name,
                'department' => trim((string)($history['department'] ?? '')),
                'location' => trim((string)($history['location'] ?? '')),
                'date' => trim((string)($history['created_at'] ?? '')),
                'current' => false,
            ];
        }
    } catch (Throwable $e) {
        error_log('Fixed asset custodian history lookup failed: ' . $e->getMessage());
    }
}

$school = $pdo->query('SELECT school_name, logo_path FROM settings LIMIT 1')->fetch(PDO::FETCH_ASSOC) ?: [];

function fixedAssetDetailValue(array $asset, string $key, string $fallback = '-'): string
{
    $value = trim((string)($asset[$key] ?? ''));
    return $value !== '' ? $value : $fallback;
}
?>
<!DOCTYPE html>
<html lang="lo">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo isset($asset) ? htmlspecialchars(fixedAssetDetailValue($asset, 'name')) : 'ລາຍລະອຽດ ຊຄທ'; ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Lao:wght@400;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Noto Sans Lao', sans-serif; background: #f3f8ff; }
    </style>
</head>
<body class="min-h-screen p-4 sm:p-8">
    <main class="mx-auto max-w-3xl">
        <header class="mb-6 flex items-center gap-3">
            <?php $logoAsset = resolveLogoAssetPath($school['logo_path'] ?? ''); ?>
            <?php if ($logoAsset !== ''): ?>
                <img src="<?php echo htmlspecialchars(assetUrl($logoAsset)); ?>" alt="Logo" class="h-12 w-12 rounded-xl bg-white p-1 object-contain shadow-sm">
            <?php endif; ?>
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-indigo-600">Fixed Asset QR Detail</p>
                <h1 class="text-xl font-bold text-slate-800"><?php echo htmlspecialchars($school['school_name'] ?? 'ລະບົບຄຸ້ມຄອງສາງ ICT'); ?></h1>
            </div>
        </header>

        <?php if (isset($pageError)): ?>
            <section class="rounded-2xl border border-rose-200 bg-white p-8 text-center shadow-sm">
                <i class="fas fa-circle-exclamation mb-3 text-4xl text-rose-500"></i>
                <h2 class="text-lg font-bold text-slate-800"><?php echo htmlspecialchars($pageError); ?></h2>
            </section>
        <?php else: ?>
            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="bg-indigo-600 px-6 py-5 text-white">
                    <p class="text-sm text-indigo-100">ລາຍລະອຽດ ຊຄທ</p>
                    <h2 class="mt-1 text-2xl font-bold"><?php echo htmlspecialchars(fixedAssetDetailValue($asset, 'name')); ?></h2>
                </div>

                <?php if (!empty($asset['image_data']) && !empty($asset['image_mime'])): ?>
                    <div class="flex justify-center border-b border-slate-100 bg-slate-50 p-5">
                        <img src="data:<?php echo htmlspecialchars((string)$asset['image_mime']); ?>;base64,<?php echo base64_encode(is_resource($asset['image_data']) ? stream_get_contents($asset['image_data']) : $asset['image_data']); ?>"
                             alt="<?php echo htmlspecialchars(fixedAssetDetailValue($asset, 'name')); ?>"
                             class="max-h-72 max-w-full rounded-xl object-contain shadow-sm">
                    </div>
                <?php endif; ?>

                <dl class="grid grid-cols-1 divide-y divide-slate-100 sm:grid-cols-2 sm:divide-x sm:divide-y-0 sm:flex-wrap">
                    <?php
                    $details = [
                        'asset_tag' => 'ລະຫັດ ຊຄທ',
                        'serial_number' => 'Serial Number',
                        'asset_category' => 'ປະເພດ',
                        'brand' => 'ຍີ່ຫໍ້',
                        'model' => 'ລຸ້ນ',
                        'quantity' => 'ຈຳນວນ',
                        'purchase_cost' => 'ລາຄາ',
                        'acquired_date' => 'ວັນທີເຂົ້າຄອງ',
                        'department' => 'ພະແນກ',
                        'location' => 'ສະຖານທີ່',
                        'custodian' => 'ຜູ້ນຳໃຊ້',
                        'head_unit' => 'ຫົວໜ່ວຍ',
                        'asset_condition' => 'ສະພາບ',
                        'remark' => 'ໝາຍເຫດ',
                    ];
                    foreach ($details as $key => $label):
                        $value = fixedAssetDetailValue($asset, $key);
                        if ($key === 'acquired_date' && $value !== '-') {
                            $value = date('d/m/Y', strtotime($value));
                        }
                        if ($key === 'purchase_cost' && $value !== '-') {
                            $value = number_format((float)$value, 2);
                        }
                        if ($key === 'asset_condition') {
                            $value = match ($value) {
                                'good' => 'ດີ',
                                'fair' => 'ພໍໃຊ້',
                                'repair' => 'ຕ້ອງສ້ອມແປງ',
                                'damaged' => 'ຊຳລຸດ',
                                default => $value,
                            };
                        }
                    ?>
                        <div class="p-4">
                            <dt class="text-xs font-semibold text-slate-400"><?php echo htmlspecialchars($label); ?></dt>
                            <dd class="mt-1 break-words font-semibold text-slate-700"><?php echo htmlspecialchars($value); ?></dd>
                        </div>
                    <?php endforeach; ?>
                </dl>

                <div class="border-t border-slate-100 p-5">
                    <h3 class="mb-3 flex items-center gap-2 font-bold text-slate-800">
                        <i class="fas fa-users text-indigo-500"></i>
                        ລາຍຊື່ຜູ້ນຳໃຊ້
                    </h3>
                    <?php if ($custodians): ?>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <?php foreach ($custodians as $custodian): ?>
                                <div class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                                    <div class="flex items-start justify-between gap-2">
                                        <p class="font-semibold text-slate-800"><?php echo htmlspecialchars($custodian['name'], ENT_QUOTES, 'UTF-8'); ?></p>
                                        <?php if ($custodian['current']): ?>
                                            <span class="shrink-0 rounded-full bg-emerald-100 px-2 py-1 text-xs font-semibold text-emerald-700">ປັດຈຸບັນ</span>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($custodian['department'] !== '' || $custodian['location'] !== ''): ?>
                                        <p class="mt-1 text-xs text-slate-500">
                                            <?php echo htmlspecialchars(trim(($custodian['department'] !== '' ? $custodian['department'] : '-') . ' / ' . ($custodian['location'] !== '' ? $custodian['location'] : '-')), ENT_QUOTES, 'UTF-8'); ?>
                                        </p>
                                    <?php endif; ?>
                                    <?php if (!$custodian['current'] && $custodian['date'] !== ''): ?>
                                        <p class="mt-1 text-xs text-slate-400">
                                            <?php echo htmlspecialchars(date('d/m/Y H:i', strtotime($custodian['date'])), ENT_QUOTES, 'UTF-8'); ?>
                                        </p>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <p class="rounded-xl border border-dashed border-slate-200 py-6 text-center text-sm text-slate-400">ຍັງບໍ່ມີລາຍຊື່ຜູ້ນຳໃຊ້</p>
                    <?php endif; ?>
                </div>
            </section>
            <p class="mt-4 text-center text-xs text-slate-400">ຂໍ້ມູນຈາກລະບົບຄຸ້ມຄອງສາງ ICT</p>
        <?php endif; ?>
    </main>
</body>
</html>
