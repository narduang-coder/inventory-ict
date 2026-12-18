window.exportItemInventoryPDF = async function (visibleRows, reportHeaderUrl) {
    if (visibleRows.length === 0) {
        alert('ບໍ່ມີຂໍ້ມູນຕາມເງື່ອນໄຂຄົ້ນຫາສຳລັບສົ່ງອອກ');
        return;
    }

    const printWindow = openPrintWindow('width=1200,height=800');
    if (!printWindow) {
        alert('ກະລຸນາອະນຸຍາດ popup ເພື່ອສົ່ງອອກ PDF');
        return;
    }

    let reportHeader;
    try {
        const response = await fetch(reportHeaderUrl, { credentials: 'same-origin' });
        if (!response.ok) throw new Error('Unable to load item report settings');
        reportHeader = await response.json();
    } catch (error) {
        if (!printWindow.closed) printWindow.close();
        console.error('Unable to load item report settings:', error);
        alert('ບໍ່ສາມາດໂຫຼດຂໍ້ມູນຫົວລາຍງານໄດ້');
        return;
    }

    const cleanReportText = value => value
        .replace(/[\p{Extended_Pictographic}\uFE0F\u200D]/gu, '')
        .replace(/\s+/g, ' ')
        .trim();
    const getCellText = (row, index) => cleanReportText(row.cells[index]?.innerText || '');
    const getCellLines = (row, index) => Array.from(row.cells[index]?.children || [])
        .map(element => cleanReportText(element.innerText || ''))
        .filter(Boolean);
    const headers = ['ລຳດັບ', 'ລະຫັດອຸປະກອນ', 'Serial Number', 'ຊື່ / Brand & Model', 'ປະເພດ', 'ປີຜະລິດ', 'Service Tax', 'ວັນທີນຳເຂົ້າ / ທີ່ມາ / ປະກັນ', 'ຈຳນວນຄົງເຫຼືອ', 'ໝາຍເຫດ'];
    const rows = visibleRows.map((row, index) => [
        index + 1,
        getCellText(row, 2),
        getCellText(row, 3),
        getCellText(row, 4),
        getCellText(row, 5),
        getCellText(row, 6),
        getCellText(row, 7),
        getCellLines(row, 8),
        getCellText(row, 9),
        getCellText(row, 10)
    ]);
    const headerHtml = headers.map(header => `<th>${escapePrintHtml(header)}</th>`).join('');
    const rowsHtml = rows.map(row => `<tr>${row.map(value => {
        const cellHtml = Array.isArray(value)
            ? value.map(line => escapePrintHtml(line)).join('<br>')
            : escapePrintHtml(String(value));
        return `<td>${cellHtml}</td>`;
    }).join('')}</tr>`).join('');
    const reportTitle = 'ລາຍງານລາຍການອຸປະກອນ';
    const logoHtml = reportHeader.logoData
        ? `<div class="logo"><img src="${escapePrintHtml(reportHeader.logoData)}" alt="Logo"></div>`
        : '';
    const schoolNameHtml = escapePrintHtml(reportHeader.schoolName || 'ຝ່າຍ ICT');
    const reportHtml = `<!DOCTYPE html><html lang="lo"><head><meta charset="UTF-8"><title>${reportTitle}</title><style>
        @page{size:A4 landscape;margin:10mm}body{font-family:'Noto Sans Lao','Phetsarath OT',Arial,sans-serif;color:#1e293b;padding:16px}.nation,.school,.title{text-align:center;font-weight:700;line-height:1.7}.logo{text-align:center;margin:8px 0;box-shadow:none}.logo img{width:64px;height:64px;object-fit:contain;background:transparent;border:0;border-radius:0;padding:0;box-shadow:none;filter:none}.title{font-size:18px;margin:14px 0}.meta{display:flex;justify-content:space-between;font-size:12px;margin:10px 0}table{width:100%;border-collapse:collapse;font-size:10px}th,td{border:1px solid #cbd5e1;padding:5px 6px;text-align:left;vertical-align:top}th{background:#f1f5f9;text-align:center}tr{break-inside:avoid}.no-print{text-align:right;margin-bottom:12px}@media print{.no-print{display:none}}
        </style></head><body><div class="no-print"><button onclick="window.print()">ພິມ / ບັນທຶກເປັນ PDF</button></div>
        <div class="nation">ສາທາລະນະລັດ ປະຊາທິປະໄຕ ປະຊາຊົນລາວ<br>ສັນຕິພາບ ເອກະລາດ ປະຊາທິປະໄຕ ເອກະພາບ ວັດທະນາຖາວອນ</div>
        ${logoHtml}<div class="school">${schoolNameHtml}</div>
        <h1 class="title">${reportTitle}<br><small>Inventory Items Report</small></h1>
        <div class="meta"><span>ວັນທີພິມ: ${new Date().toLocaleDateString('lo-LA')}</span><span>ຈຳນວນລາຍການ: ${rows.length}</span></div>
        <table><thead><tr>${headerHtml}</tr></thead><tbody>${rowsHtml}</tbody></table>
        <div style="display:grid;grid-template-columns:repeat(2,1fr);gap:20px;margin-top:28px;text-align:center;font-size:12px;break-inside:avoid;page-break-inside:avoid">
            <div><strong>ຫົວໜ້າພະແນກບໍລິຫານ-ສັງລວມ</strong><div style="height:36px;width:75%;border-bottom:1px dashed #64748b;margin:0 auto 6px"></div></div>
            <div><strong>ຜູ້ສັງລວມ</strong><div style="height:36px;width:75%;border-bottom:1px dashed #64748b;margin:0 auto 6px"></div></div>
        </div></body></html>`;

    writePrintWindow(printWindow, reportHtml);
};
