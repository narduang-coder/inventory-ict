<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <style>
        body{font-family:"Phetsarath OT","Noto Sans Lao",Arial,sans-serif;color:#111}
        .letterhead{text-align:center;font-weight:bold;line-height:1.7}
        .logo{text-align:center;margin:8px 0}
        .org{text-align:center;font-weight:bold;margin:6px 0}
        .title{text-align:center;font-size:18px;line-height:1.7;margin:14px 0}
        .meta{text-align:right;margin:8px 0;font-size:12px}
        .section-title{font-weight:bold;margin:18px 0 6px}
        .report-table{border-collapse:collapse;width:100%;margin-bottom:14px;font-size:11px}
        .report-table th,.report-table td{border:1px solid #111;padding:6px;vertical-align:top}
        .report-table th{text-align:center;background:#e8eef5}
        .report-table .empty{text-align:center;color:#555}
        .report-table.summary td:nth-child(odd){font-weight:bold;background:#f6f7f9}
        .print-actions{text-align:right;margin-bottom:12px}
        @page{size:A4 portrait;margin:12mm}
        @media print{.print-actions{display:none}thead{display:table-header-group}tr{break-inside:avoid}}
    </style>
</head>
<body<?php echo $_GET['export'] === 'pdf' ? ' data-print-on-load="true"' : ''; ?>>
    <?php if ($_GET['export'] === 'pdf'): ?>
        <div class="print-actions"><button onclick="window.printCurrentWindow()">ພິມ / ບັນທຶກເປັນ PDF</button></div>
    <?php endif; ?>
    <div class="letterhead">ສາທາລະນະລັດ ປະຊາທິປະໄຕ ປະຊາຊົນລາວ<br>ສັນຕິພາບ ເອກະລາດ ປະຊາທິປະໄຕ ເອກະພາບ ວັດທະນາຖາວອນ</div>
    <?php if ($_GET['export'] === 'pdf' && $logoHtml !== ''): ?>
        <div class="logo"><?php echo $logoHtml; ?></div>
    <?php endif; ?>
    <div class="org"><?php echo $escapeExport($schoolName); ?></div>
    <h1 class="title">ບົດສະຫຼຸບພາບລວມລະບົບ<br><small>Inventory Dashboard Summary</small></h1>
    <div class="meta">ວັນທີລາຍງານ: <?php echo date('d/m/Y'); ?></div>
    <div class="section-title">ສະຫຼຸບຕົວເລກ</div>
    <?php echo $buildTable(['ລາຍການ', 'ຈຳນວນ', 'ລາຍການ', 'ຈຳນວນ'], $summaryRows); ?>
    <div class="section-title">ອຸປະກອນໃກ້ໝົດ</div>
    <?php echo $buildTable(['ຊື່ອຸປະກອນ', 'ລະຫັດ', 'ຄົງເຫຼືອ', 'ລະດັບຕ່ຳສຸດ'], $lowStockReportRows); ?>
    <div class="section-title">ຄຳຂໍລ່າສຸດ</div>
    <?php echo $buildTable(['ຜູ້ຂໍ', 'ຈຸດປະສົງ', 'ສະຖານະ', 'ວັນທີ'], $recentReportRows); ?>
    <div class="section-title">ສະຖິຕິການເບີກລາຍເດືອນ</div>
    <?php echo $buildTable(['ເດືອນ', 'ອະນຸມັດ', 'ລໍຖ້າ', 'ປະຕິເສດ'], $monthlyReportRows); ?>
    <div class="section-title">ອຸປະກອນຍອດນິຍົມ</div>
    <?php echo $buildTable(['ອຸປະກອນ', 'ລະຫັດ', 'ຈຳນວນທີ່ເບີກ', 'ຈຳນວນຄຳຂໍ'], $popularReportRows); ?>
    <div class="section-title">ຜູ້ໃຊ້ທີ່ເບີກຫຼາຍ</div>
    <?php echo $buildTable(['ຊື່ຜູ້ໃຊ້', 'Username', 'ຈຳນວນຄຳຂໍ', 'ຈຳນວນອຸປະກອນ'], $topUserReportRows); ?>
    <div style="display:grid;grid-template-columns:repeat(2,1fr);gap:20px;margin-top:32px;text-align:center;font-size:12px;page-break-inside:avoid;break-inside:avoid">
        <div><strong>ຫົວໜ້າພະແນກບໍລິຫານ-ສັງລວມ</strong><div style="height:36px;width:75%;border-bottom:1px dashed #64748b;margin:0 auto 6px"></div></div>
        <div><strong>ຜູ້ຂໍເບີກ</strong><div style="height:36px;width:75%;border-bottom:1px dashed #64748b;margin:0 auto 6px"></div></div>
    </div>
    <?php if ($_GET['export'] === 'pdf'): ?>
        <script src="<?php echo $printScriptUrl; ?>"></script>
    <?php endif; ?>
</body>
</html>
