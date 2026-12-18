<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Issuance Export</title>
    <style>
        body{font-family:Arial,sans-serif;margin:24px;color:#111}
        table{border-collapse:collapse;width:100%;font-size:12px}
        th,td{border:1px solid #d1d5db;padding:8px;text-align:left;vertical-align:top}
        th{background:#f3f4f6}
        h2{margin-bottom:16px}
        .print-actions{display:none}
        @media print{body{margin:0}.print-actions{display:none}}
    </style>
</head>
<body data-print-on-load="true">
    <h2>Issuance Report</h2>
    <table>
        <thead>
            <tr><th>Issue Code</th><th>Asset Code</th><th>Item Name</th><th>Category</th><th>Issued To</th><th>Department</th><th>Issue Date</th><th>Status</th><th>Qty</th></tr>
        </thead>
        <tbody>
            <?php foreach ($rows as $row): ?>
                <tr>
                    <td><?php echo htmlspecialchars($row['issue_code'] ?? '', ENT_QUOTES, 'UTF-8'); ?></td>
                    <td><?php echo htmlspecialchars($row['display_asset_code'] ?? $row['asset_code'] ?? '', ENT_QUOTES, 'UTF-8'); ?></td>
                    <td><?php echo htmlspecialchars($row['item_name'] ?? '', ENT_QUOTES, 'UTF-8'); ?></td>
                    <td><?php echo htmlspecialchars($row['category_name'] ?? '', ENT_QUOTES, 'UTF-8'); ?></td>
                    <td><?php echo htmlspecialchars($row['issued_to'] ?? '', ENT_QUOTES, 'UTF-8'); ?></td>
                    <td><?php echo htmlspecialchars($row['department'] ?? '', ENT_QUOTES, 'UTF-8'); ?></td>
                    <td><?php echo htmlspecialchars($row['issue_date'] ?? '', ENT_QUOTES, 'UTF-8'); ?></td>
                    <td><?php echo htmlspecialchars($row['status'] ?? '', ENT_QUOTES, 'UTF-8'); ?></td>
                    <td><?php echo htmlspecialchars((string)($row['quantity'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:20px;margin-top:28px;text-align:center;font-size:12px;break-inside:avoid;page-break-inside:avoid">
        <div><strong>ຫົວໜ້າພະແນກບໍລິຫານ-ສັງລວມ</strong><div style="height:36px;width:75%;border-bottom:1px dashed #64748b;margin:0 auto 6px"></div></div>
        <div><strong>ຜູ້ອະນຸມັດ</strong><div style="height:36px;width:75%;border-bottom:1px dashed #64748b;margin:0 auto 6px"></div></div>
        <div><strong>ຜູ້ຂໍເບີກ</strong><div style="height:36px;width:75%;border-bottom:1px dashed #64748b;margin:0 auto 6px"></div></div>
    </div>
    <script src="<?php echo $printScriptUrl; ?>"></script>
</body>
</html>
