<?php
// stock_movement.php - ລະບົບຕິດຕາມປະຫວັດການເຄື່ອນໄຫວອຸປະກອນ
require_once __DIR__ . '/../includes/config.php';

// ກວດສອບ Session

// ກວດສອບສິດການເຂົ້າເຖິງ
if (function_exists('checkRole')) {
    checkRole(['admin']);
} else if (!isset($_SESSION['user_id'])) {
    header('Location: ../index.php');
    exit;
}

// ດຶງຂໍ້ມູນປະຫວັດທັງໝົດ (ໃຊ້ sm.serial_number ຈາກ Table stock_movements ເປັນຄ່າຫຼັກ)
$all_history_stmt = $pdo->prepare("
    SELECT sm.*, 
           COALESCE(sm.serial_number, i.serial_number) as display_serial_number,
           i.name as item_name, 
           i.item_code, 
           i.barcode,
           i.unit,
           u.fullname as created_by_name,
           l1.location_name as from_location_name,
           l2.location_name as to_location_name
    FROM stock_movements sm
    LEFT JOIN items i ON sm.item_id = i.id
    LEFT JOIN users u ON sm.created_by = u.id
    LEFT JOIN locations l1 ON sm.from_location_id = l1.id
    LEFT JOIN locations l2 ON sm.to_location_id = l2.id
    ORDER BY sm.created_at DESC, sm.id DESC
    LIMIT 1000
");
$all_history_stmt->execute();
$all_history = $all_history_stmt->fetchAll(PDO::FETCH_ASSOC);

// ແຍກຂໍ້ມູນປະຫວັດຕາມປະເພດ (ສຳລັບ Quick Stats Card)
$receive_history  = array_values(array_filter($all_history, fn($h) => $h['movement_type'] === 'receive'));
$issue_history    = array_values(array_filter($all_history, fn($h) => $h['movement_type'] === 'issue'));
$transfer_history = array_values(array_filter($all_history, fn($h) => $h['movement_type'] === 'transfer'));
$return_history   = array_values(array_filter($all_history, fn($h) => $h['movement_type'] === 'return'));
$count_history    = array_values(array_filter($all_history, fn($h) => $h['movement_type'] === 'count'));
$dispose_history  = array_values(array_filter($all_history, fn($h) => $h['movement_type'] === 'dispose'));
$departments = $pdo->query("SELECT dept_name FROM departments ORDER BY dept_name ASC")->fetchAll(PDO::FETCH_COLUMN);
$reportSettings = $pdo->query("SELECT school_name, logo_path FROM settings LIMIT 1")->fetch(PDO::FETCH_ASSOC) ?: [];
$reportLogoData = '';
$reportLogoPath = assetPath($reportSettings['logo_path'] ?? '');
if ($reportLogoPath !== '' && is_file($reportLogoPath)) {
    $reportLogoInfo = getimagesize($reportLogoPath);
    if ($reportLogoInfo && in_array($reportLogoInfo['mime'], ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true)) {
        $reportLogoData = 'data:' . $reportLogoInfo['mime'] . ';base64,' . base64_encode(file_get_contents($reportLogoPath));
    }
}
$movementReportHeader = [
    'schoolName' => $reportSettings['school_name'] ?? 'ຝ່າຍ ICT',
    'logoData' => $reportLogoData,
];
?>
<!DOCTYPE html>
<html lang="lo">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ປະຫວັດການເຄື່ອນໄຫວອຸປະກອນ - Stock Movement</title>
    <script src="<?php echo htmlspecialchars(rtrim(APP_BASE_URL, '/') . '/assets/js/print.js', ENT_QUOTES, 'UTF-8'); ?>"></script>
    <script src="<?php echo htmlspecialchars(rtrim(APP_BASE_URL, '/') . '/assets/js/reports/stock_movement.js', ENT_QUOTES, 'UTF-8'); ?>"></script>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Lao:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <style>
        body { font-family: 'Noto Sans Lao', sans-serif; background-color: #f8fafc; color: #334155; }
        .badge { padding: 4px 12px; border-radius: 9999px; font-size: 11px; font-weight: 600; display: inline-flex; align-items: center; gap: 4px; }
        .badge-green { background: #dcfce7; color: #15803d; }
        .badge-orange { background: #ffedd5; color: #c2410c; }
        .badge-purple { background: #f3e8ff; color: #6b21a8; }
        .badge-blue { background: #dbeafe; color: #1e40af; }
        .badge-teal { background: #ccfbf1; color: #0f766e; }
        .badge-red { background: #fee2e2; color: #b91c1c; }
        .badge-gray { background: #f1f5f9; color: #475569; }
        @media print { .no-print { display: none !important; } }
    </style>
</head>
<body class="min-h-screen py-5 px-3 sm:px-5 lg:px-8">

<div class="max-w-screen-2xl mx-auto space-y-5">
    
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 bg-white p-5 sm:p-6 rounded-2xl shadow-sm border border-slate-100">
        <div class="flex items-center gap-4">
            <div class="w-12 h-12 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center text-xl shadow-inner">
                <i class="fas fa-history"></i>
            </div>
            <div>
                <h1 class="text-2xl font-bold text-slate-800 tracking-tight">ປະຫວັດການເຄື່ອນໄຫວອຸປະກອນ</h1>
                <p class="text-xs sm:text-sm text-slate-500">ຕິດຕາມການ ຮັບເຂົ້າ, ເບີກຈ່າຍ, ຍ້າຍ, ຮັບຄືນ, ນັບ ແລະ ຊຳລະ/ສະສາງອຸປະກອນ</p>
            </div>
        </div>
    </div>

    <!-- Quick Stats Card -->
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3 no-print">
        <div class="bg-white p-4 rounded-xl border border-slate-100 shadow-sm flex items-center justify-between cursor-pointer hover:border-slate-300 transition" onclick="quickFilterType('all')">
            <div>
                <p class="text-xs font-medium text-slate-400">ທັງໝົດ</p>
                <p class="text-xl font-bold text-slate-700"><?php echo count($all_history); ?></p>
            </div>
            <div class="w-9 h-9 rounded-lg bg-slate-50 text-slate-500 flex items-center justify-center text-sm">
                <i class="fas fa-list"></i>
            </div>
        </div>
        <div class="bg-white p-4 rounded-xl border border-slate-100 shadow-sm flex items-center justify-between cursor-pointer hover:border-emerald-200 transition" onclick="quickFilterType('receive')">
            <div>
                <p class="text-xs font-medium text-slate-400">ຮັບເຂົ້າ/ເພີ່ມ</p>
                <p class="text-xl font-bold text-emerald-600"><?php echo count($receive_history); ?></p>
            </div>
            <div class="w-9 h-9 rounded-lg bg-emerald-50 text-emerald-500 flex items-center justify-center text-sm">
                <i class="fas fa-arrow-down"></i>
            </div>
        </div>
        <div class="bg-white p-4 rounded-xl border border-slate-100 shadow-sm flex items-center justify-between cursor-pointer hover:border-orange-200 transition" onclick="quickFilterType('issue')">
            <div>
                <p class="text-xs font-medium text-slate-400">ເບີກຈ່າຍ</p>
                <p class="text-xl font-bold text-orange-600"><?php echo count($issue_history); ?></p>
            </div>
            <div class="w-9 h-9 rounded-lg bg-orange-50 text-orange-500 flex items-center justify-center text-sm">
                <i class="fas fa-arrow-up"></i>
            </div>
        </div>
        <div class="bg-white p-4 rounded-xl border border-slate-100 shadow-sm flex items-center justify-between cursor-pointer hover:border-purple-200 transition" onclick="quickFilterType('transfer')">
            <div>
                <p class="text-xs font-medium text-slate-400">ຍົກຍ້າຍ</p>
                <p class="text-xl font-bold text-purple-600"><?php echo count($transfer_history); ?></p>
            </div>
            <div class="w-9 h-9 rounded-lg bg-purple-50 text-purple-500 flex items-center justify-center text-sm">
                <i class="fas fa-right-left"></i>
            </div>
        </div>
        <div class="bg-white p-4 rounded-xl border border-slate-100 shadow-sm flex items-center justify-between cursor-pointer hover:border-blue-200 transition" onclick="quickFilterType('return')">
            <div>
                <p class="text-xs font-medium text-slate-400">ຮັບຄືນ</p>
                <p class="text-xl font-bold text-blue-600"><?php echo count($return_history); ?></p>
            </div>
            <div class="w-9 h-9 rounded-lg bg-blue-50 text-blue-500 flex items-center justify-center text-sm">
                <i class="fas fa-rotate-left"></i>
            </div>
        </div>
        <div class="bg-white p-4 rounded-xl border border-slate-100 shadow-sm flex items-center justify-between cursor-pointer hover:border-rose-200 transition" onclick="quickFilterType('dispose')">
            <div>
                <p class="text-xs font-medium text-slate-400">ຊຳລະ/ສະສາງ</p>
                <p class="text-xl font-bold text-rose-600"><?php echo count($dispose_history); ?></p>
            </div>
            <div class="w-9 h-9 rounded-lg bg-rose-50 text-rose-500 flex items-center justify-center text-sm">
                <i class="fas fa-trash"></i>
            </div>
        </div>
    </div>

    <!-- Search Form -->
    <form id="searchForm" onsubmit="event.preventDefault(); applyFilter();" class="bg-white p-4 sm:p-5 rounded-2xl border border-slate-100 shadow-sm space-y-4 no-print">
        <div class="flex items-center gap-2 pb-3 border-b border-slate-100">
            <span class="w-8 h-8 rounded-lg bg-blue-50 text-blue-600 flex items-center justify-center">
                <i class="fas fa-filter text-sm"></i>
            </span>
            <div>
                <h2 class="text-sm font-bold text-slate-700">ຄົ້ນຫາ ແລະ ກອງປະຫວັດ</h2>
                <p class="text-xs text-slate-400">ເລືອກເງື່ອນໄຂເພື່ອຈັດລຽງລາຍການ</p>
            </div>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-5 gap-4">
            <div>
                <label class="block text-xs font-semibold text-slate-500 mb-1">ຄົ້ນຫາ</label>
                <input type="text" id="searchInput" oninput="applyFilter()" placeholder="ຊື່, ລະຫັດ, Barcode, Serial Number, ຜູ້ດຳເນີນ..." class="w-full bg-slate-50 border border-slate-200 text-slate-700 text-sm rounded-xl px-3.5 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 transition">
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-500 mb-1">ພະແນກ</label>
                <select id="departmentFilter" onchange="applyFilter()" class="w-full bg-slate-50 border border-slate-200 text-slate-700 text-sm rounded-xl px-3.5 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 transition cursor-pointer">
                    <option value="">ທຸກພະແນກ</option>
                    <?php foreach ($departments as $departmentName): ?>
                        <option value="<?php echo htmlspecialchars($departmentName, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($departmentName, ENT_QUOTES, 'UTF-8'); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-500 mb-1"><i class="fas fa-tags mr-1"></i> ປະເພດ</label>
                <div id="historyFilterDropdown" class="relative">
                    <input type="hidden" id="historyFilter" value="all">
                    <button type="button" id="historyFilterButton" onclick="toggleHistoryFilterMenu()" aria-haspopup="listbox" aria-expanded="false" class="w-full bg-slate-50 border border-slate-200 text-slate-700 text-sm rounded-xl px-3.5 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 transition cursor-pointer flex items-center gap-2 text-left">
                        <i id="historyFilterIcon" class="fas fa-list text-slate-500"></i>
                        <span id="historyFilterLabel">ທັງໝົດ</span>
                        <i class="fas fa-chevron-down ml-auto text-xs text-slate-400"></i>
                    </button>
                    <div id="historyFilterMenu" role="listbox" aria-label="ກອງຕາມປະເພດ" class="hidden absolute z-30 top-full left-0 right-0 mt-1 bg-white border border-slate-200 rounded-xl shadow-lg overflow-hidden">
                        <button type="button" role="option" aria-selected="true" data-value="all" data-label="ທັງໝົດ" data-icon="fa-list" data-icon-class="text-slate-500" onclick="selectHistoryFilter('all')" class="history-filter-option w-full px-3.5 py-2.5 text-sm text-slate-700 hover:bg-blue-50 flex items-center gap-2 text-left">
                            <i class="fas fa-list text-slate-500 w-4 text-center"></i> ທັງໝົດ
                        </button>
                        <button type="button" role="option" aria-selected="false" data-value="receive" data-label="ຮັບເຂົ້າ / ເພີ່ມໃໝ່" data-icon="fa-arrow-down" data-icon-class="text-emerald-600" onclick="selectHistoryFilter('receive')" class="history-filter-option w-full px-3.5 py-2.5 text-sm text-slate-700 hover:bg-blue-50 flex items-center gap-2 text-left">
                            <i class="fas fa-arrow-down text-emerald-600 w-4 text-center"></i> ຮັບເຂົ້າ / ເພີ່ມໃໝ່
                        </button>
                        <button type="button" role="option" aria-selected="false" data-value="issue" data-label="ເບີກຈ່າຍ" data-icon="fa-arrow-up" data-icon-class="text-orange-600" onclick="selectHistoryFilter('issue')" class="history-filter-option w-full px-3.5 py-2.5 text-sm text-slate-700 hover:bg-blue-50 flex items-center gap-2 text-left">
                            <i class="fas fa-arrow-up text-orange-600 w-4 text-center"></i> ເບີກຈ່າຍ
                        </button>
                        <button type="button" role="option" aria-selected="false" data-value="transfer" data-label="ຍົກຍ້າຍອຸປະກອນ" data-icon="fa-right-left" data-icon-class="text-purple-600" onclick="selectHistoryFilter('transfer')" class="history-filter-option w-full px-3.5 py-2.5 text-sm text-slate-700 hover:bg-blue-50 flex items-center gap-2 text-left">
                            <i class="fas fa-right-left text-purple-600 w-4 text-center"></i> ຍົກຍ້າຍອຸປະກອນ
                        </button>
                        <button type="button" role="option" aria-selected="false" data-value="return" data-label="ຮັບຄືນ" data-icon="fa-rotate-left" data-icon-class="text-blue-600" onclick="selectHistoryFilter('return')" class="history-filter-option w-full px-3.5 py-2.5 text-sm text-slate-700 hover:bg-blue-50 flex items-center gap-2 text-left">
                            <i class="fas fa-rotate-left text-blue-600 w-4 text-center"></i> ຮັບຄືນ
                        </button>
                        <button type="button" role="option" aria-selected="false" data-value="count" data-label="ນັບອຸປະກອນ / ແກ້ໄຂ" data-icon="fa-calculator" data-icon-class="text-teal-600" onclick="selectHistoryFilter('count')" class="history-filter-option w-full px-3.5 py-2.5 text-sm text-slate-700 hover:bg-blue-50 flex items-center gap-2 text-left">
                            <i class="fas fa-calculator text-teal-600 w-4 text-center"></i> ນັບອຸປະກອນ / ແກ້ໄຂ
                        </button>
                        <button type="button" role="option" aria-selected="false" data-value="dispose" data-label="ຊຳລະ / ສະສາງ" data-icon="fa-trash" data-icon-class="text-rose-600" onclick="selectHistoryFilter('dispose')" class="history-filter-option w-full px-3.5 py-2.5 text-sm text-slate-700 hover:bg-blue-50 flex items-center gap-2 text-left">
                            <i class="fas fa-trash text-rose-600 w-4 text-center"></i> ຊຳລະ / ສະສາງ
                        </button>
                    </div>
                </div>
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-500 mb-1">ແຕ່ວັນທີ</label>
                <input type="date" id="startDateInput" onchange="applyFilter()" class="w-full bg-slate-50 border border-slate-200 text-slate-700 text-sm rounded-xl px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 transition">
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-500 mb-1">ຮອດວັນທີ</label>
                <input type="date" id="endDateInput" onchange="applyFilter()" class="w-full bg-slate-50 border border-slate-200 text-slate-700 text-sm rounded-xl px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 transition">
            </div>
        </div>
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pt-3 border-t border-slate-100">
            <div class="flex items-center gap-2 w-full sm:w-auto">
                <button type="submit" class="flex-1 sm:flex-none justify-center bg-blue-600 hover:bg-blue-700 text-white px-5 py-2 rounded-xl text-xs font-semibold transition flex items-center gap-1.5 shadow-sm">
                    <i class="fas fa-search"></i> ຄົ້ນຫາ
                </button>
                <button type="button" onclick="resetFilters()" class="flex-1 sm:flex-none justify-center bg-slate-100 hover:bg-slate-200 text-slate-600 px-4 py-2 rounded-xl text-xs font-semibold transition flex items-center gap-1">
                    <i class="fas fa-rotate-right"></i> ລ້າງຄ່າ
                </button>
            </div>
            <div class="flex flex-wrap justify-start sm:justify-end gap-2 w-full sm:w-auto">
                <button type="button" onclick="exportHistoryExcel()" class="flex-1 sm:flex-none justify-center bg-emerald-600 hover:bg-emerald-700 text-white px-4 py-2 rounded-xl text-xs font-semibold transition flex items-center gap-1.5 shadow-sm">
                    <i class="fas fa-file-excel"></i> Excel
                </button>
                <button type="button" onclick="printFilteredHistory()" class="flex-1 sm:flex-none justify-center bg-rose-600 hover:bg-rose-700 text-white px-4 py-2 rounded-xl text-xs font-semibold transition flex items-center gap-1.5 shadow-sm">
                    <i class="fas fa-file-pdf"></i> PDF
                </button>
                <button type="button" onclick="printSelectedHistory()" class="flex-1 sm:flex-none justify-center bg-slate-700 hover:bg-slate-800 text-white px-4 py-2 rounded-xl text-xs font-semibold transition flex items-center gap-1.5 shadow-sm">
                    <i class="fas fa-print"></i> ພິມລາຍການທີ່ເລືອກ
                </button>
            </div>
        </div>
    </form>

    <div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-4 sm:p-6 space-y-4">
        
        <div class="flex items-center justify-between pb-3 border-b border-slate-100">
            <div class="flex items-center gap-2">
                <i class="fas fa-layer-group text-slate-400"></i>
                <h3 class="text-base font-bold text-slate-700">ຕາຕະລາງປະຫວັດ</h3>
            </div>
            <span class="text-xs font-semibold text-slate-500">
                ຈຳນວນ <strong id="totalFound" class="text-blue-600">0</strong> ລາຍການ
            </span>
        </div>

        <div id="historyContainer" class="space-y-4"></div>

    </div>
</div>

<script>
const rawHistoryData = <?php echo json_encode($all_history, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
const movementReportHeader = <?php echo json_encode($movementReportHeader, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
let currentDisplayedData = [];
let currentHistoryPage = 1;
const historyPageSize = 15;
const selectedHistoryIds = new Set();

function resolveMovementType(item) {
    return item.movement_type || 'receive';
}

function applyFilter() {
    const searchVal = document.getElementById('searchInput').value.trim().toLowerCase();
    const typeVal = document.getElementById('historyFilter').value;
    const departmentVal = document.getElementById('departmentFilter').value;
    const startDate = document.getElementById('startDateInput').value;
    const endDate = document.getElementById('endDateInput').value;

    selectedHistoryIds.clear();
    currentDisplayedData = rawHistoryData.filter(item => {
        const itemName = (item.item_name || '').toLowerCase();
        const itemCode = (item.item_code || '').toLowerCase();
        const barcode = (item.barcode || '').toLowerCase();
        const serialVal = (item.display_serial_number || '').toLowerCase();
        const createdBy = (item.created_by_name || '').toLowerCase();
        const fromDepartment = (item.from_department || '').toLowerCase();
        const toDepartment = (item.to_department || '').toLowerCase();
        const note = (item.note || '').toLowerCase();
        const refNo = (item.reference_no || '').toLowerCase();

        const matchesSearch = !searchVal || 
            itemName.includes(searchVal) || 
            itemCode.includes(searchVal) || 
            barcode.includes(searchVal) ||
            serialVal.includes(searchVal) || 
            createdBy.includes(searchVal) || 
            fromDepartment.includes(searchVal) ||
            toDepartment.includes(searchVal) ||
            note.includes(searchVal) ||
            refNo.includes(searchVal);

        const mType = resolveMovementType(item);
        const matchesType = (typeVal === 'all') || (mType === typeVal);
        const matchesDepartment = departmentVal === '' ||
            (fromDepartment === departmentVal.toLowerCase()) ||
            (toDepartment === departmentVal.toLowerCase());

        let matchesDate = true;
        if (item.created_at) {
            const itemDate = item.created_at.substring(0, 10);
            if (startDate && itemDate < startDate) matchesDate = false;
            if (endDate && itemDate > endDate) matchesDate = false;
        }

        return matchesSearch && matchesType && matchesDepartment && matchesDate;
    });

    currentHistoryPage = 1;
    renderHistoryTable(currentDisplayedData);
}

function getIssueDepartment(item) {
    if (resolveMovementType(item) !== 'issue') return '-';
    return item.to_department || item.to_location_name || 'ບໍ່ລະບຸພະແນກ';
}

function getReturnCondition(item) {
    if (resolveMovementType(item) !== 'return') return '-';
    if (item.item_condition === 'good') return 'ດີ';
    return item.item_condition ? 'ຊຳລຸດ' : 'ບໍ່ລະບຸ';
}

function getMovementNote(item) {
    const note = item.note || '';
    if (resolveMovementType(item) !== 'return') return note;
    return note.replace(/\s*\(ສະພາບ:\s*(?:good|fair|damaged|broken)\)/i, '').trim();
}

function quickFilterType(type) {
    setHistoryFilter(type);
    applyFilter();
}

function setHistoryFilter(type) {
    const option = Array.from(document.querySelectorAll('#historyFilterMenu [data-value]'))
        .find(button => button.dataset.value === type);
    if (!option) return;

    document.getElementById('historyFilter').value = type;
    document.getElementById('historyFilterLabel').textContent = option.dataset.label;
    document.getElementById('historyFilterIcon').className =
        `fas ${option.dataset.icon} ${option.dataset.iconClass}`;
    document.querySelectorAll('#historyFilterMenu [data-value]').forEach(button => {
        button.setAttribute('aria-selected', button === option ? 'true' : 'false');
    });
}

function toggleHistoryFilterMenu() {
    const menu = document.getElementById('historyFilterMenu');
    const button = document.getElementById('historyFilterButton');
    const isOpening = menu.classList.contains('hidden');
    menu.classList.toggle('hidden', !isOpening);
    button.setAttribute('aria-expanded', isOpening ? 'true' : 'false');
}

function closeHistoryFilterMenu() {
    document.getElementById('historyFilterMenu').classList.add('hidden');
    document.getElementById('historyFilterButton').setAttribute('aria-expanded', 'false');
}

function selectHistoryFilter(type) {
    setHistoryFilter(type);
    closeHistoryFilterMenu();
    applyFilter();
}

function resetFilters() {
    document.getElementById('searchInput').value = '';
    setHistoryFilter('all');
    document.getElementById('departmentFilter').value = '';
    document.getElementById('startDateInput').value = '';
    document.getElementById('endDateInput').value = '';
    applyFilter();
}

function renderHistoryTable(data) {
    const container = document.getElementById('historyContainer');
    document.getElementById('totalFound').textContent = data.length;
    const pageCount = Math.max(1, Math.ceil(data.length / historyPageSize));
    currentHistoryPage = Math.min(currentHistoryPage, pageCount);
    const pageStart = (currentHistoryPage - 1) * historyPageSize;
    const pageData = data.slice(pageStart, pageStart + historyPageSize);
    const pageAllSelected = pageData.length > 0 && pageData.every(item => selectedHistoryIds.has(String(item.id)));
    
    let html = `
        <div class="overflow-x-auto rounded-xl border border-slate-100">
        <table class="w-full min-w-[1200px] text-sm text-left border-collapse" id="historyTable">
            <thead>
                <tr class="bg-slate-50 border-y border-slate-100 text-slate-500 font-semibold text-xs uppercase tracking-wider">
                    <th class="py-3 px-3 w-10 text-center">
                        <input type="checkbox" id="selectAll" onchange="toggleAllHistory()" ${pageAllSelected ? 'checked' : ''} class="rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                    </th>
                    <th class="py-3 px-3 whitespace-nowrap">ວັນທີ-ເວລາ</th>
                    <th class="py-3 px-3 whitespace-nowrap">ປະເພດ</th>
                    <th class="py-3 px-3">ສະພາບຮັບຄືນ</th>
                    <th class="py-3 px-3">ອຸປະກອນ</th>
                    <th class="py-3 px-3 whitespace-nowrap">Serial Number (S/N)</th>
                    <th class="py-3 px-3 text-right whitespace-nowrap">ກ່ອນໜ້າ</th>
                    <th class="py-3 px-3 text-right whitespace-nowrap">ຈຳນວນ</th>
                    <th class="py-3 px-3 text-right whitespace-nowrap">ຍອດໃໝ່</th>
                    <th class="py-3 px-3">ພະແນກເບີກຈ່າຍ</th>
                    <th class="py-3 px-3">ສະຖານທີ່</th>
                    <th class="py-3 px-3">ຜູ້ດຳເນີນ</th>
                    <th class="py-3 px-3">ໝາຍເຫດ</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 text-slate-600">
    `;
    
    if (data.length === 0) {
        html += `
            <tr>
                <td colspan="13" class="text-center py-12 text-slate-400">
                    <i class="fas fa-folder-open text-4xl mb-3 block text-slate-300"></i>
                    ບໍ່ມີຂໍ້ມູນປະຫວັດການເຄື່ອນໄຫວຕາມເງື່ອນໄຂທີ່ຄົ້ນຫາ
                </td>
            </tr>
        `;
    } else {
        pageData.forEach((item) => {
            const mType = resolveMovementType(item);

            const typeLabels = {
                'receive': { label: 'ຮັບເຂົ້າ / ເພີ່ມໃໝ່', class: 'badge-green', icon: 'fa-arrow-down' },
                'issue': { label: 'ເບີກຈ່າຍ', class: 'badge-orange', icon: 'fa-arrow-up' },
                'transfer': { label: 'ຍົກຍ້າຍອຸປະກອນ', class: 'badge-purple', icon: 'fa-right-left' },
                'return': { label: 'ຮັບຄືນ', class: 'badge-blue', icon: 'fa-rotate-left' },
                'count': { label: 'ນັບອຸປະກອນ / ແກ້ໄຂ', class: 'badge-teal', icon: 'fa-calculator' },
                'dispose': { label: 'ຊຳລະ / ສະສາງ', class: 'badge-red', icon: 'fa-trash' }
            };
            
            const type = typeLabels[mType] || { label: mType || 'ບັນທຶກທົ່ວໄປ', class: 'badge-gray', icon: 'fa-circle' };
            
            let locationInfo = '';
            const fromLoc = item.from_location_name || item.from_department;
            const toLoc = item.to_location_name || item.to_department;

            if (fromLoc && toLoc) {
                locationInfo = `${escapeHtml(fromLoc)} <i class="fas fa-arrow-right text-[10px] text-slate-300 mx-1"></i> ${escapeHtml(toLoc)}`;
            } else if (toLoc) {
                locationInfo = escapeHtml(toLoc);
            } else if (fromLoc) {
                locationInfo = escapeHtml(fromLoc);
            }
            
            const isAddition = mType === 'receive' || mType === 'return';
            const isDeduction = mType === 'issue' || mType === 'dispose';
            
            const qtyClass = isAddition ? 'text-emerald-600 font-semibold' : 
                             isDeduction ? 'text-rose-600 font-semibold' : 'text-purple-600 font-semibold';
            const qtyPrefix = isAddition ? '+' : isDeduction ? '-' : '';

            const serialNo = item.display_serial_number || '-';
            
            html += `
                <tr class="hover:bg-slate-50/80 transition cursor-pointer group" onclick="toggleRow(this, event)">
                    <td class="py-3 px-3 text-center" onclick="event.stopPropagation()">
                        <input type="checkbox" class="history-checkbox rounded border-slate-300 text-blue-600 focus:ring-blue-500" data-id="${item.id}" ${selectedHistoryIds.has(String(item.id)) ? 'checked' : ''} onchange="updateSelectAll()">
                    </td>
                    <td class="py-3 px-3 text-xs whitespace-nowrap text-slate-500 font-medium">${formatDate(item.created_at)}</td>
                    <td class="py-3 px-3">
                        <span class="badge ${type.class}">
                            <i class="fas ${type.icon} text-[10px]"></i> ${type.label}
                        </span>
                    </td>
                    <td class="py-3 px-3 text-xs font-medium ${mType === 'return' ? 'text-slate-700' : 'text-slate-400'}">${escapeHtml(getReturnCondition(item))}</td>
                    <td class="py-3 px-3 font-medium text-slate-800">
                        ${escapeHtml(item.item_name || 'ບໍ່ລະບຸອຸປະກອນ')}
                        ${item.item_code ? `<span class="text-xs text-slate-400 block font-normal">#${escapeHtml(item.item_code)}</span>` : ''}
                    </td>
                    <td class="py-3 px-3 text-xs font-mono text-blue-600 font-medium">${escapeHtml(serialNo)}</td>
                    <td class="py-3 px-3 text-right text-xs text-slate-400 font-mono">${formatNumber(item.old_quantity ?? 0)}</td>
                    
                    <td class="py-3 px-3 text-right font-mono ${qtyClass}">${qtyPrefix}${formatNumber(item.quantity)}</td>
                    
                    <td class="py-3 px-3 text-right font-mono text-blue-600 font-semibold">${formatNumber(item.new_quantity ?? 0)}</td>
                    <td class="py-3 px-3 text-xs text-slate-700 font-medium">${escapeHtml(getIssueDepartment(item))}</td>
                    <td class="py-3 px-3 text-xs text-slate-500">${locationInfo || '-'}</td>
                    <td class="py-3 px-3 text-xs text-slate-500">${escapeHtml(item.created_by_name || 'Admin')}</td>
                    <td class="py-3 px-3 text-xs text-slate-400 max-w-[160px] truncate" title="${escapeHtml(getMovementNote(item))}">${escapeHtml(getMovementNote(item) || '-')}</td>
                </tr>
            `;
        });
    }
    
    html += `
            </tbody>
        </table>
        </div>
        <div class="pt-3 flex flex-wrap justify-between items-center gap-3 no-print border-t border-slate-100">
            <div class="flex flex-wrap items-center gap-2">
                <button onclick="printSelectedHistory()" class="bg-emerald-600 hover:bg-emerald-700 text-white px-4 py-2 rounded-xl text-xs font-semibold transition flex items-center gap-1.5 shadow-sm">
                    <i class="fas fa-print"></i> ພິມທີ່ເລືອກ
                </button>
                <button onclick="selectAllHistory()" class="bg-slate-100 hover:bg-slate-200 text-slate-700 px-3 py-2 rounded-xl text-xs font-semibold transition">
                    ເລືອກທັງໝົດ
                </button>
                <button onclick="deselectAllHistory()" class="bg-slate-100 hover:bg-slate-200 text-slate-700 px-3 py-2 rounded-xl text-xs font-semibold transition">
                    ຍົກເລີກ
                </button>
            </div>
            <span id="selectedCount" class="text-xs font-medium text-slate-400">ເລືອກ 0 ລາຍການ</span>
        </div>
        <div class="pt-3 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 no-print border-t border-slate-100 text-xs text-slate-500">
            <span>ສະແດງ ${data.length ? pageStart + 1 : 0}-${Math.min(pageStart + historyPageSize, data.length)} ຈາກ ${data.length} ລາຍການ (15 ລາຍການ/ໜ້າ)</span>
            <div class="flex items-center gap-2 self-end sm:self-auto">
                <button type="button" onclick="changeHistoryPage(currentHistoryPage - 1)" ${currentHistoryPage <= 1 ? 'disabled' : ''} class="px-3 py-1.5 border rounded-lg enabled:hover:bg-slate-50 disabled:opacity-40">ກ່ອນໜ້າ</button>
                <span>ໜ້າ ${currentHistoryPage} / ${pageCount}</span>
                <button type="button" onclick="changeHistoryPage(currentHistoryPage + 1)" ${currentHistoryPage >= pageCount ? 'disabled' : ''} class="px-3 py-1.5 border rounded-lg enabled:hover:bg-slate-50 disabled:opacity-40">ຖັດໄປ</button>
            </div>
        </div>
    `;
    
    container.innerHTML = html;
    updateSelectedCount();
}

function changeHistoryPage(page) {
    const pageCount = Math.max(1, Math.ceil(currentDisplayedData.length / historyPageSize));
    currentHistoryPage = Math.min(Math.max(1, page), pageCount);
    renderHistoryTable(currentDisplayedData);
}

function formatDate(datetime) {
    if (!datetime) return '-';
    const d = new Date(datetime);
    if (isNaN(d.getTime())) return '-';
    return d.toLocaleDateString('lo-LA') + ' ' + d.toLocaleTimeString('lo-LA', {hour: '2-digit', minute: '2-digit'});
}

function formatNumber(num) {
    const val = Number(num);
    return isNaN(val) ? '0' : new Intl.NumberFormat('lo-LA').format(val);
}

function escapeHtml(text) {
    if (!text) return '';
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

function toggleAllHistory() {
    const checked = document.getElementById('selectAll').checked;
    document.querySelectorAll('.history-checkbox').forEach(cb => {
        cb.checked = checked;
        if (checked) selectedHistoryIds.add(String(cb.dataset.id));
        else selectedHistoryIds.delete(String(cb.dataset.id));
    });
    updateSelectedCount();
}

function updateSelectAll() {
    const checkboxes = document.querySelectorAll('.history-checkbox');
    const checked = document.querySelectorAll('.history-checkbox:checked');
    const selectAll = document.getElementById('selectAll');
    checkboxes.forEach(cb => {
        if (cb.checked) selectedHistoryIds.add(String(cb.dataset.id));
        else selectedHistoryIds.delete(String(cb.dataset.id));
    });
    if (selectAll) {
        selectAll.checked = checkboxes.length === checked.length && checkboxes.length > 0;
    }
    updateSelectedCount();
}

function updateSelectedCount() {
    const el = document.getElementById('selectedCount');
    if (el) el.textContent = `ເລືອກ ${selectedHistoryIds.size} ລາຍການ`;
}

function selectAllHistory() {
    currentDisplayedData.forEach(item => selectedHistoryIds.add(String(item.id)));
    renderHistoryTable(currentDisplayedData);
}

function deselectAllHistory() {
    selectedHistoryIds.clear();
    renderHistoryTable(currentDisplayedData);
}

function toggleRow(row, event) {
    if (event.target.tagName !== 'INPUT') {
        const checkbox = row.querySelector('.history-checkbox');
        if (checkbox) {
            checkbox.checked = !checkbox.checked;
            updateSelectAll();
        }
    }
}

document.addEventListener('DOMContentLoaded', function() {
    const filterDropdown = document.getElementById('historyFilterDropdown');
    document.addEventListener('click', function(event) {
        if (!filterDropdown.contains(event.target)) closeHistoryFilterMenu();
    });
    document.addEventListener('keydown', function(event) {
        if (event.key === 'Escape') closeHistoryFilterMenu();
    });
    applyFilter();
});
</script>

</body>
</html>

