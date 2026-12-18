document.addEventListener('DOMContentLoaded', function () {
    const assets = JSON.parse(document.getElementById('userPosAssets').textContent)
        .filter(asset => Number.parseInt(asset.asset_current_qty, 10) > 0);
    const cart = new Map();
    const scanInput = document.getElementById('userPosScan');
    const cartBody = document.getElementById('userPosCart');
    const cartData = document.getElementById('userPosCartData');
    const form = document.getElementById('userPosForm');

    assets.forEach(asset => {
        const code = asset.barcode || asset.asset_code || asset.sys_item_code || '';
        if (!code) return;
        const option = document.createElement('option');
        option.value = code;
        option.label = `${asset.item_name} [${asset.asset_code}] - ຄົງເຫຼືອ ${asset.asset_current_qty}`;
        document.getElementById('userPosSuggestions').appendChild(option);
    });

    function renderCart() {
        cartBody.replaceChildren();
        let totalQuantity = 0;

        if (cart.size === 0) {
            const row = cartBody.insertRow();
            const cell = row.insertCell();
            cell.colSpan = 5;
            cell.className = 'p-6 text-center text-slate-400';
            cell.textContent = 'ສະແກນ Barcode ເພື່ອເພີ່ມລາຍການ';
        } else {
            cart.forEach((entry, assetId) => {
                totalQuantity += entry.quantity;
                const row = cartBody.insertRow();
                const nameCell = row.insertCell();
                nameCell.className = 'p-3 font-medium text-slate-800';
                nameCell.textContent = `${entry.asset.item_name} [${entry.asset.asset_code}]`;

                const barcodeCell = row.insertCell();
                barcodeCell.className = 'p-3 font-mono text-xs text-slate-600';
                barcodeCell.textContent = entry.asset.barcode || '-';

                const stockCell = row.insertCell();
                stockCell.className = 'p-3 text-right text-slate-600';
                stockCell.textContent = String(Number(entry.asset.asset_current_qty) || 0);

                const quantityCell = row.insertCell();
                quantityCell.className = 'p-3 text-center';
                const quantityInput = document.createElement('input');
                quantityInput.type = 'number';
                quantityInput.min = '1';
                quantityInput.max = String(Number(entry.asset.asset_current_qty) || 0);
                quantityInput.value = String(entry.quantity);
                quantityInput.className = 'w-20 border border-slate-200 rounded px-2 py-1 text-center';
                quantityInput.addEventListener('change', function () {
                    const quantity = Number.parseInt(quantityInput.value, 10);
                    const stock = Number.parseInt(entry.asset.asset_current_qty, 10) || 0;
                    if (!Number.isInteger(quantity) || quantity < 1 || quantity > stock) {
                        quantityInput.value = String(entry.quantity);
                        return;
                    }
                    entry.quantity = quantity;
                    renderCart();
                });
                quantityCell.appendChild(quantityInput);

                const actionCell = row.insertCell();
                actionCell.className = 'p-3 text-center';
                const removeButton = document.createElement('button');
                removeButton.type = 'button';
                removeButton.className = 'text-rose-600 hover:text-rose-800';
                removeButton.title = 'ລຶບລາຍການ';
                removeButton.innerHTML = '<i class="fas fa-trash"></i>';
                removeButton.addEventListener('click', function () {
                    cart.delete(assetId);
                    renderCart();
                });
                actionCell.appendChild(removeButton);
            });
        }

        document.getElementById('userPosCount').textContent = `${cart.size} ລາຍການ / ${totalQuantity} ຊິ້ນ`;
    }

    function addScannedAsset() {
        const code = scanInput.value.trim().toLowerCase();
        if (!code) return;

        const matches = assets.filter(asset =>
            [asset.barcode, asset.asset_code, asset.sys_item_code]
                .some(value => String(value || '').trim().toLowerCase() === code)
        );
        const asset = matches.find(candidate => {
            const entry = cart.get(String(candidate.asset_id));
            const quantityInCart = entry ? entry.quantity : 0;
            return quantityInCart < (Number.parseInt(candidate.asset_current_qty, 10) || 0);
        });

        if (!asset) {
            Swal.fire({
                icon: 'warning',
                title: matches.length ? 'Stock ບໍ່ພໍ' : 'ບໍ່ພົບອຸປະກອນ',
                text: matches.length
                    ? 'ອຸປະກອນລະຫັດນີ້ບໍ່ມີຈຳນວນຄົງເຫຼືອໃຫ້ເບີກ'
                    : 'Barcode ຫຼືລະຫັດນີ້ບໍ່ຢູ່ໃນ stock ພະແນກຂອງທ່ານ'
            });
            scanInput.select();
            return;
        }

        const assetId = String(asset.asset_id);
        const entry = cart.get(assetId);
        if (entry) {
            entry.quantity += 1;
        } else {
            cart.set(assetId, { asset: asset, quantity: 1 });
        }
        scanInput.value = '';
        scanInput.focus();
        renderCart();
    }

    document.getElementById('userPosAdd').addEventListener('click', addScannedAsset);
    scanInput.addEventListener('keydown', function (event) {
        if (event.key === 'Enter') {
            event.preventDefault();
            addScannedAsset();
        }
    });

    form.addEventListener('submit', function (event) {
        event.preventDefault();
        if (cart.size === 0) {
            Swal.fire({ icon: 'warning', title: 'ກະຕ່າວ່າງ', text: 'ກະລຸນາສະແກນອຸປະກອນເພີ່ມໃສ່ກະຕ່າກ່ອນ' });
            return;
        }

        cartData.value = JSON.stringify(Array.from(cart, ([assetId, entry]) => ({
            asset_id: Number(assetId),
            quantity: entry.quantity
        })));
        Swal.fire({
            icon: 'question',
            title: 'ຢືນຢັນການເບີກ',
            text: `ຢືນຢັນເບີກ ${cart.size} ລາຍການ ໃຫ້ ${form.elements.namedItem('pos_taken_by').value.trim()}?`,
            showCancelButton: true,
            confirmButtonText: 'ຢືນຢັນ',
            cancelButtonText: 'ກວດອີກຄັ້ງ'
        }).then(result => {
            if (result.isConfirmed) {
                document.getElementById('userPosSubmit').disabled = true;
                form.submit();
            }
        });
    });

    renderCart();
});
