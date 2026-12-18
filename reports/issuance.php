<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Issuance Export</title>
    <style>
        @page{size:A4 portrait;margin:12mm}
        body{font-family:"Phetsarath OT","Noto Sans Lao",Arial,sans-serif;margin:0;color:#111}
        .letterhead{text-align:center;font-weight:bold;font-size:14px;line-height:1.7}
        .logo{text-align:center;margin:8px 0}
        .logo img{height:58px;max-width:90px;object-fit:contain}
        .org{text-align:center;font-weight:bold;margin:6px 0}
        .title{text-align:center;font-size:18px;font-weight:bold;line-height:1.7;margin:16px 0}
        .title small{font-size:13px}
        .meta{display:flex;justify-content:space-between;margin:12px 0;font-size:12px}
        table{border-collapse:collapse;width:100%;table-layout:fixed;font-size:10px;line-height:1.1}
        th,td{border:1px solid #111;padding:3px 4px;text-align:left;vertical-align:middle;overflow-wrap:anywhere}
        th{text-align:center;font-weight:bold;background:#f3f4f6}
        .center{text-align:center}
        .signature{height:42px}
        .signoff{display:flex;justify-content:space-around;margin-top:8px;text-align:center;font-size:12px;line-height:1.2;break-inside:avoid;page-break-inside:avoid}
        .print-actions{margin:0 0 14px;text-align:right}
        .print-actions button{padding:8px 14px}
        @media print{.print-actions{display:none}body{print-color-adjust:exact;-webkit-print-color-adjust:exact}thead{display:table-header-group}tr{break-inside:avoid}}
    </style>
</head>
<body data-print-on-load="true">
    <div class="print-actions"><button type="button" onclick="window.printCurrentWindow()">ພິມ / ບັນທຶກເປັນ PDF</button></div>
    <header class="letterhead">ສາທາລະນະລັດ ປະຊາທິປະໄຕ ປະຊາຊົນລາວ<br>ສັນຕິພາບ ເອກະລາດ ປະຊາທິປະໄຕ ເອກະພາບ ວັດທະນາຖາວອນ</header>
    <?php if ($logoHtml !== ''): ?>
        <div class="logo"><?php echo $logoHtml; ?></div>
    <?php endif; ?>
    <div class="org"><?php echo $escapeExport($schoolName); ?></div>
    <h1 class="title">ລາຍການເບີກຈ່າຍອຸປະກອນ<br><small>Equipment Issuance List</small></h1>
    <div class="meta"><span>ວັນທີພິມ: <?php echo date('d/m/Y'); ?></span><span>ລວມ <?php echo count($reportRows); ?> ລາຍການ</span></div>
    <table>
        <thead>
            <tr>
                <th style="width:6%">ລ/ດ</th>
                <th style="width:27%">ລາຍການອຸປະກອນ</th>
                <th style="width:17%">ຜູ້ຮັບ</th>
                <th style="width:17%">ພະແນກ</th>
                <th style="width:12%">ວັນທີ</th>
                <th style="width:9%">ຈຳນວນ</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($reportRows as $reportRow): ?>
                <tr>
                    <?php foreach ($reportRow as $cellIndex => $cell): ?>
                        <?php
                        $class = in_array($cellIndex, [0, 4, 5], true) ? ' class="center"' : '';
                        if ($cellIndex === 6) $class = ' class="signature"';
                        ?>
                        <td<?php echo $class; ?>><?php echo nl2br($escapeExport($cell)); ?></td>
                    <?php endforeach; ?>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <div class="signoff" style="display:grid;grid-template-columns:repeat(3,1fr);gap:20px;margin-top:24px;text-align:center;font-size:12px;break-inside:avoid;page-break-inside:avoid">
        <div><strong>ຫົວໜ້າພະແນກບໍລິຫານ-ສັງລວມ</strong><div style="height:36px;width:75%;border-bottom:1px dashed #64748b;margin:0 auto 6px"></div></div>
        <div><strong>ຜູ້ສັງລວມ</strong><div style="height:36px;width:75%;border-bottom:1px dashed #64748b;margin:0 auto 6px"></div></div>
    </div>
    <script src="<?php echo $printScriptUrl; ?>"></script>
</body>
</html>
