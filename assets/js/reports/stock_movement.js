window.printFilteredHistory = function () {
    if (currentDisplayedData.length === 0) {
        Swal.fire({
            icon: 'info',
            title: 'ບໍ່ມີຂໍ້ມູນ',
            text: 'ບໍ່ມີຂໍ້ມູນປະຫວັດສຳລັບການພິມ',
            confirmColor: '#3b82f6'
        });
        return;
    }

    window.printStockMovementReport(
        currentDisplayedData,
        'ລາຍງານປະຫວັດການເຄື່ອນໄຫວອຸປະກອນ',
        movementReportHeader
    );
};

window.printSelectedHistory = function () {
    if (selectedHistoryIds.size === 0) {
        Swal.fire({
            icon: 'warning',
            title: 'ກະລຸນາເລືອກລາຍການ',
            text: 'ທ່ານຕ້ອງເລືອກຢ່າງໜ້ອຍ 1 ລາຍການກ່ອນພິມ',
            confirmColor: '#3b82f6'
        });
        return;
    }

    const selectedData = currentDisplayedData.filter(item => selectedHistoryIds.has(String(item.id)));
    window.printStockMovementReport(
        selectedData,
        'ປະຫວັດການເຄື່ອນໄຫວອຸປະກອນ (ຕາມທີ່ເລືອກ)',
        movementReportHeader
    );
};

window.exportHistoryExcel = function () {
    if (currentDisplayedData.length === 0) {
        Swal.fire({
            icon: 'info',
            title: 'ບໍ່ມີຂໍ້ມູນ',
            text: 'ບໍ່ມີຂໍ້ມູນຕາມເງື່ອນໄຂຄົ້ນຫາສຳລັບສົ່ງອອກ',
            confirmColor: '#3b82f6'
        });
        return;
    }

    const safeCell = value => {
        let text = String(value ?? '');
        if (/^\s*[=+@-]/.test(text)) text = "'" + text;
        return escapeHtml(text);
    };
    const typeDisplayNames = {
        receive: 'ຮັບເຂົ້າ / ເພີ່ມໃໝ່', issue: 'ເບີກຈ່າຍ', transfer: 'ຍົກຍ້າຍອຸປະກອນ',
        return: 'ຮັບຄືນ', count: 'ນັບອຸປະກອນ / ແກ້ໄຂ', dispose: 'ຊຳລະ / ສະສາງ'
    };
    const detailRows = currentDisplayedData.map((item, index) => {
        const type = resolveMovementType(item);
        const addition = type === 'receive' || type === 'return';
        const deduction = type === 'issue' || type === 'dispose';
        const quantity = (addition ? '+' : deduction ? '-' : '') + (Number(item.quantity) || 0);
        const locations = [item.from_location_name || item.from_department, item.to_location_name || item.to_department].filter(Boolean).join(' -> ');
        return `<tr>
            <td>${index + 1}</td><td>${safeCell(formatDate(item.created_at))}</td><td>${safeCell(typeDisplayNames[type] || type)}</td>
            <td>${safeCell(item.item_name || '')}${item.item_code ? '<br>ລະຫັດ: ' + safeCell(item.item_code) : ''}</td>
            <td>${safeCell(item.display_serial_number || '')}</td><td>${Number(item.old_quantity) || 0}</td><td>${quantity}</td><td>${Number(item.new_quantity) || 0}</td>
            <td>${safeCell(getReturnCondition(item))}</td><td>${safeCell(getIssueDepartment(item))}</td><td>${safeCell(locations)}</td><td>${safeCell(item.created_by_name || 'Admin')}</td><td>${safeCell(getMovementNote(item))}</td>
        </tr>`;
    }).join('');
    const workbookHtml = `<!DOCTYPE html><html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel"><head><meta charset="UTF-8"><style>
        body{font-family:'Phetsarath OT','Noto Sans Lao',Arial,sans-serif;color:#111}.report{border-collapse:collapse;width:100%;margin-bottom:18px}.report th,.report td{border:1px solid #111;padding:6px;vertical-align:top}.report th{text-align:center;background:#e8eef5}.letterhead{text-align:center;font-weight:bold;line-height:1.7}.school{text-align:center;font-weight:bold;padding:6px}.title{text-align:center;font-size:18px;font-weight:bold;padding:12px}.meta{border:0!important;font-size:12px;padding:8px}.section{font-weight:bold;padding:10px 0 4px}.text-cell{mso-number-format:'\\@';}
        </style></head><body>
        <table class="report"><tr><td colspan="13" class="letterhead" style="border:0">ສາທາລະນະລັດ ປະຊາທິປະໄຕ ປະຊາຊົນລາວ<br>ສັນຕິພາບ ເອກະລາດ ປະຊາທິປະໄຕ ເອກະພາບ ວັດທະນາຖາວອນ</td></tr>
        <tr><td colspan="13" class="school" style="border:0">${safeCell(movementReportHeader.schoolName)}</td></tr>
        <tr><td colspan="13" class="title" style="border:0">ລາຍງານປະຫວັດການເຄື່ອນໄຫວອຸປະກອນ<br><span style="font-size:13px">Stock Movement Report</span></td></tr>
        <tr><td colspan="6" class="meta">ວັນທີພິມ: ${new Date().toLocaleDateString('lo-LA')}</td><td colspan="7" class="meta" style="text-align:right">ລວມ ${currentDisplayedData.length} ລາຍການ</td></tr></table>
        <div class="section">ລາຍລະອຽດປະຫວັດ</div><table class="report"><thead><tr><th>ລ/ດ</th><th>ວັນທີ-ເວລາ</th><th>ປະເພດ</th><th>ສະພາບຮັບຄືນ</th><th>ອຸປະກອນ</th><th>Serial Number</th><th>ກ່ອນໜ້າ</th><th>ຈຳນວນ</th><th>ຍອດໃໝ່</th><th>ພະແນກເບີກຈ່າຍ</th><th>ສະຖານທີ່</th><th>ຜູ້ດຳເນີນ</th><th>ໝາຍເຫດ</th></tr></thead><tbody>${detailRows}</tbody></table>
        <table class="report" style="margin-top:28px;page-break-inside:avoid"><tr><td colspan="6" style="border:0;text-align:center">ຫົວໜ້າພະແນກບໍລິຫານ-ສັງລວມ<br><br>........................................</td><td colspan="7" style="border:0;text-align:center">ຜູ້ອະນຸມັດ<br><br>........................................</td></tr></table>
        </body></html>`;

    const blob = new Blob(['\uFEFF', workbookHtml], { type: 'application/vnd.ms-excel;charset=utf-8' });
    const downloadUrl = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = downloadUrl;
    link.download = 'stock_movement_' + new Date().toISOString().slice(0, 10) + '.xls';
    document.body.appendChild(link);
    link.click();
    link.remove();
    URL.revokeObjectURL(downloadUrl);
};

window.printStockMovementReport = function (data, title, reportHeader) {
    const printWindow = openPrintWindow('width=1200,height=800');
    if (!printWindow) {
        Swal.fire({
            icon: 'error',
            title: 'ເກີດຂໍ້ຜິດພາດ',
            text: 'ກະລຸນາອະນຸຍາດ popup ເພື່ອພິມລາຍງານ',
            confirmColor: '#3b82f6'
        });
        return;
    }

    const typeLabels = {
        receive: { label: 'ຮັບເຂົ້າ', class: 'badge-green' },
        issue: { label: 'ເບີກຈ່າຍ', class: 'badge-orange' },
        transfer: { label: 'ຍ້າຍ', class: 'badge-purple' },
        return: { label: 'ຮັບຄືນ', class: 'badge-blue' },
        count: { label: 'ນັບສິນຄ້າ', class: 'badge-teal' },
        dispose: { label: 'ຊຳລະ/ສະສາງ', class: 'badge-red' }
    };
    const tableRows = data.map((item, index) => {
        const movementType = resolveMovementType(item);
        const type = typeLabels[movementType] || { label: movementType || 'ທົ່ວໄປ', class: 'badge-gray' };
        const fromLocation = item.from_location_name || item.from_department;
        const toLocation = item.to_location_name || item.to_department;
        const locationInfo = fromLocation && toLocation
            ? `${fromLocation} → ${toLocation}`
            : toLocation || fromLocation || '';
        const isAddition = movementType === 'receive' || movementType === 'return';
        const isDeduction = movementType === 'issue' || movementType === 'dispose';
        const quantityPrefix = isAddition ? '+' : isDeduction ? '-' : '';

        return `
            <tr>
                <td style="text-align:center;">${index + 1}</td>
                <td>${formatDate(item.created_at)}</td>
                <td><span class="badge ${type.class}">${type.label}</span></td>
                <td>${escapeHtml(getReturnCondition(item))}</td>
                <td>${escapeHtml(item.item_name || '-')}</td>
                <td style="font-family:monospace;color:#2563eb;">${escapeHtml(item.display_serial_number || '-')}</td>
                <td style="text-align:right;color:#64748b;">${formatNumber(item.old_quantity ?? 0)}</td>
                <td style="text-align:right;font-weight:bold;">${quantityPrefix}${formatNumber(item.quantity)}</td>
                <td style="text-align:right;font-weight:bold;color:#2563eb;">${formatNumber(item.new_quantity ?? 0)}</td>
                <td>${escapeHtml(getIssueDepartment(item))}</td>
                <td>${escapeHtml(locationInfo || '-')}</td>
                <td>${escapeHtml(item.created_by_name || 'Admin')}</td>
                <td>${escapeHtml(getMovementNote(item) || '-')}</td>
            </tr>`;
    }).join('');

    const reportHtml = `
        <!DOCTYPE html>
        <html>
        <head>
            <title>${escapeHtml(title)}</title>
            <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Lao:wght@400;700&display=swap" rel="stylesheet">
            <style>
                @page { size: A4 landscape; margin: 10mm; }
                body { font-family: 'Noto Sans Lao', sans-serif; padding: 20px; color: #1e293b; }
                .nation, .school { text-align: center; font-weight: 700; line-height: 1.7; }
                .logo { text-align: center; margin: 8px 0; }
                .logo img { height: 58px; max-width: 90px; object-fit: contain; }
                .header { text-align: center; margin-bottom: 14px; border-bottom: 1px solid #111; padding-bottom: 10px; }
                .header h2 { margin: 8px 0; font-size: 18px; color: #0f172a; }
                .header p { margin: 4px 0 0; font-size: 12px; color: #64748b; }
                table { width: 100%; border-collapse: collapse; font-size: 11px; margin-bottom: 16px; }
                th, td { border: 1px solid #cbd5e1; padding: 6px 8px; text-align: left; }
                th { background: #f8fafc; font-weight: 700; color: #334155; }
                .badge { padding: 2px 6px; border-radius: 9999px; font-size: 10px; font-weight: 600; display: inline-block; }
                .badge-green { background: #dcfce7; color: #15803d; }
                .badge-orange { background: #ffedd5; color: #c2410c; }
                .badge-purple { background: #f3e8ff; color: #6b21a8; }
                .badge-blue { background: #dbeafe; color: #1e40af; }
                .badge-teal { background: #ccfbf1; color: #0f766e; }
                .badge-gray { background: #f1f5f9; color: #475569; }
                .badge-red { background: #fee2e2; color: #b91c1c; }
            </style>
        </head>
        <body>
            <div class="nation">ສາທາລະນະລັດ ປະຊາທິປະໄຕ ປະຊາຊົນລາວ<br>ສັນຕິພາບ ເອກະລາດ ປະຊາທິປະໄຕ ເອກະພາບ ວັດທະນາຖາວອນ</div>
            ${reportHeader.logoData ? `<div class="logo"><img src="${reportHeader.logoData}" alt="Logo"></div>` : ''}
            <div class="school">${escapeHtml(reportHeader.schoolName)}</div>
            <div class="header">
                <h2>${escapeHtml(title)}</h2>
                <p>ວັນທີພິມ: ${new Date().toLocaleDateString('lo-LA')} ${new Date().toLocaleTimeString('lo-LA')}</p>
                <p>ຈຳນວນລາຍການ: ${data.length}</p>
            </div>
            <h3>ລາຍລະອຽດການເຄື່ອນໄຫວ</h3>
            <table>
                <thead>
                    <tr>
                        <th style="text-align:center;width:35px;">ລຳດັບ</th>
                        <th>ວັນທີ</th>
                        <th>ປະເພດ</th>
                        <th>ສະພາບຮັບຄືນ</th>
                        <th>ອຸປະກອນ</th>
                        <th>Serial Number</th>
                        <th style="text-align:right;">ກ່ອນໜ້າ</th>
                        <th style="text-align:right;">ຈຳນວນ</th>
                        <th style="text-align:right;">ຍອດໃໝ່</th>
                        <th>ພະແນກເບີກຈ່າຍ</th>
                        <th>ສະຖານທີ່</th>
                        <th>ຜູ້ດຳເນີນ</th>
                        <th>ໝາຍເຫດ</th>
                    </tr>
                </thead>
                <tbody>${tableRows}</tbody>
            </table>
            <div style="display:grid;grid-template-columns:repeat(2,1fr);gap:20px;margin-top:28px;text-align:center;font-size:12px;break-inside:avoid;page-break-inside:avoid">
                <div><strong>ຫົວໜ້າພະແນກບໍລິຫານ-ສັງລວມ</strong><div style="height:36px;width:75%;border-bottom:1px dashed #64748b;margin:0 auto 6px"></div></div>
                <div><strong>ຜູ້ສັງລວມ</strong><div style="height:36px;width:75%;border-bottom:1px dashed #64748b;margin:0 auto 6px"></div></div>
            </div>
        </body>
        </html>`;

    writePrintWindow(printWindow, reportHtml, { closeAfterPrint: true });
};
