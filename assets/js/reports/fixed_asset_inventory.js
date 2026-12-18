function getVisibleFixedAssetRows() {
    filterAssets();
    return Array.from(document.querySelectorAll('#assetTableBody tr.asset-row'))
        .filter(row => !row.hidden);
}

function getFixedAssetCellText(row, index) {
    return (row.cells[index]?.innerText || '').replace(/\s+/g, ' ').trim();
}

function getFixedAssetCellLines(row, index) {
    const cell = row.cells[index];
    if (!cell) return [];
    return Array.from(cell.children)
        .map(element => (element.innerText || '').replace(/\s+/g, ' ').trim())
        .filter(Boolean);
}

function getFixedAssetReportRows(rows) {
    return rows.map((row, index) => [
        index + 1,
        getFixedAssetCellText(row, 0),
        getFixedAssetCellLines(row, 1)[0] || getFixedAssetCellText(row, 1),
        getFixedAssetCellText(row, 2),
        getFixedAssetCellText(row, 3),
        getFixedAssetCellLines(row, 4).join(' '),
        getFixedAssetCellText(row, 5),
        getFixedAssetCellText(row, 6),
        getFixedAssetCellText(row, 7),
        getFixedAssetCellText(row, 8),
        getFixedAssetCellText(row, 9),
        getFixedAssetCellText(row, 10),
        getFixedAssetCellText(row, 11),
        getFixedAssetCellText(row, 13)
    ]);
}

function escapeFixedAssetCsvCell(value) {
    let text = String(value == null ? '' : value);
    if (/^[\s]*[=+@-]/u.test(text)) text = "'" + text;
    return '"' + text.replace(/"/g, '""') + '"';
}

window.exportFixedAssetInventoryCSV = function () {
    const assetRows = getVisibleFixedAssetRows();
    if (assetRows.length === 0) {
        alert('ບໍ່ມີຂໍ້ມູນຕາມເງື່ອນໄຂຄົ້ນຫາສຳລັບສົ່ງອອກ');
        return;
    }

    const headers = [
        'ລຳດັບ', 'ລະຫັດ ຊຄທ', 'ຊື່ອຸປະກອນ', 'Serial Number', 'ປະເພດ',
        'Brand / Model', 'ຈຳນວນ', 'ລາຄາ', 'ວັນທີ', 'ພະແນກ', 'ສະຖານທີ່',
        'ຜູ້ນຳໃຊ້', 'ຫົວໜ່ວຍ', 'ສະພາບ'
    ];
    const csvRows = [headers, ...getFixedAssetReportRows(assetRows)];
    const csv = '\uFEFF' + csvRows
        .map(row => row.map(escapeFixedAssetCsvCell).join(','))
        .join('\r\n');
    const blobUrl = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8' }));
    const link = document.createElement('a');
    link.href = blobUrl;
    link.download = 'fixed_assets_' + new Date().toISOString().slice(0, 10) + '.csv';
    document.body.appendChild(link);
    link.click();
    link.remove();
    setTimeout(() => URL.revokeObjectURL(blobUrl), 1000);
};

window.exportFixedAssetInventoryPDF = async function (reportHeaderUrl) {
    const assetRows = getVisibleFixedAssetRows();
    if (assetRows.length === 0) {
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
        if (!response.ok) throw new Error('Unable to load fixed asset report settings');
        reportHeader = await response.json();
    } catch (error) {
        if (!printWindow.closed) printWindow.close();
        console.error('Unable to load fixed asset report settings:', error);
        alert('ບໍ່ສາມາດໂຫຼດຂໍ້ມູນຫົວລາຍງານໄດ້');
        return;
    }

    const headers = [
        'ລຳດັບ', 'ລະຫັດ ຊຄທ', 'ຊື່ອຸປະກອນ', 'Serial Number', 'ປະເພດ',
        'Brand / Model', 'ຈຳນວນ', 'ລາຄາ', 'ວັນທີ', 'ພະແນກ', 'ສະຖານທີ່',
        'ຜູ້ນຳໃຊ້', 'ຫົວໜ່ວຍ', 'ສະພາບ'
    ];
    const reportRows = getFixedAssetReportRows(assetRows);
    const headerHtml = headers.map(header => `<th>${escapePrintHtml(header)}</th>`).join('');
    const rowsHtml = reportRows.map(row =>
        `<tr>${row.map(value => `<td>${escapePrintHtml(value)}</td>`).join('')}</tr>`
    ).join('');
    const logoHtml = reportHeader.logoData
        ? `<div class="logo"><img src="${escapePrintHtml(reportHeader.logoData)}" alt="Logo"></div>`
        : '';
    const schoolName = escapePrintHtml(reportHeader.schoolName || 'ຝ່າຍ ICT');
    const reportTitle = 'ລາຍງານຊັບສິນຖາວອນ';
    const reportHtml = `<!DOCTYPE html><html lang="lo"><head><meta charset="UTF-8"><title>${reportTitle}</title><style>
        @page{size:A4 landscape;margin:10mm}body{font-family:'Noto Sans Lao','Phetsarath OT',Arial,sans-serif;color:#1e293b;padding:16px}.nation,.school,.title{text-align:center;font-weight:700;line-height:1.7}.logo{text-align:center;margin:8px 0;box-shadow:none}.logo img{width:64px;height:64px;object-fit:contain;background:transparent;border:0;border-radius:0;padding:0;box-shadow:none;filter:none}.title{font-size:18px;margin:14px 0}.meta{display:flex;justify-content:space-between;font-size:12px;margin:10px 0}table{width:100%;border-collapse:collapse;font-size:9px}th,td{border:1px solid #cbd5e1;padding:4px;text-align:left;vertical-align:top}th{background:#f1f5f9;text-align:center}tr{break-inside:avoid}.no-print{text-align:right;margin-bottom:12px}@media print{.no-print{display:none}}
        </style></head><body><div class="no-print"><button onclick="window.print()">ພິມ / ບັນທຶກເປັນ PDF</button></div>
        <div class="nation">ສາທາລະນະລັດ ປະຊາທິປະໄຕ ປະຊາຊົນລາວ<br>ສັນຕິພາບ ເອກະລາດ ປະຊາທິປະໄຕ ເອກະພາບ ວັດທະນາຖາວອນ</div>
        ${logoHtml}<div class="school">${schoolName}</div>
        <h1 class="title">${reportTitle}<br><small>Fixed Assets Report</small></h1>
        <div class="meta"><span>ວັນທີພິມ: ${new Date().toLocaleDateString('lo-LA')}</span><span>ຈຳນວນຊັບສິນ: ${reportRows.length}</span></div>
        <table><thead><tr>${headerHtml}</tr></thead><tbody>${rowsHtml}</tbody></table>
        <div style="display:grid;grid-template-columns:repeat(2,1fr);gap:20px;margin-top:28px;text-align:center;font-size:12px;break-inside:avoid;page-break-inside:avoid">
            <div><strong>ຫົວໜ້າພະແນກບໍລິຫານ-ສັງລວມ</strong><div style="height:36px;width:75%;border-bottom:1px dashed #64748b;margin:0 auto 6px"></div></div>
            <div><strong>ຜູ້ສັງລວມ</strong><div style="height:36px;width:75%;border-bottom:1px dashed #64748b;margin:0 auto 6px"></div></div>
        </div></body></html>`;

    writePrintWindow(printWindow, reportHtml);
};
