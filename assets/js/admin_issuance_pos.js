document.addEventListener('DOMContentLoaded', function () {
    const items = JSON.parse(document.getElementById('adminPosItems').textContent);
    const cart = new Map();
    const scanInput = document.getElementById('adminPosScan');
    const cartBody = document.getElementById('adminPosCart');
    const cartData = document.getElementById('adminPosCartData');
    const form = document.getElementById('adminPosForm');

    items.forEach(item => {
        const option = document.createElement('option');
        option.value = item.barcode || item.item_code || '';
        option.label = `${item.name} (${item.barcode || item.item_code || 'no code'})`;
        if (option.value) document.getElementById('adminPosSuggestions').appendChild(option);
    });

    function renderCart() {
        cartBody.replaceChildren();
        let totalQuantity = 0;

        if (cart.size === 0) {
            const row = cartBody.insertRow();
            const cell = row.insertCell();
            cell.colSpan = 5;
            cell.className = 'p-6 text-center text-gray-400';
            cell.textContent = 'ສະແກນ Barcode ເພື່ອເພີ່ມລາຍການ';
        } else {
            cart.forEach((entry, itemId) => {
                totalQuantity += entry.quantity;
                const row = cartBody.insertRow();
                const nameCell = row.insertCell();
                nameCell.className = 'p-3 font-medium text-gray-800';
                nameCell.textContent = `${entry.item.name} (${entry.item.item_code || '-'})`;

                const barcodeCell = row.insertCell();
                barcodeCell.className = 'p-3 font-mono text-xs text-gray-600';
                barcodeCell.textContent = entry.item.barcode || '-';

                const stockCell = row.insertCell();
                stockCell.className = 'p-3 text-right text-gray-600';
                stockCell.textContent = String(Number(entry.item.quantity) || 0);

                const quantityCell = row.insertCell();
                quantityCell.className = 'p-3 text-center';
                const quantityInput = document.createElement('input');
                quantityInput.type = 'number';
                quantityInput.min = '1';
                quantityInput.max = String(Number(entry.item.quantity) || 0);
                quantityInput.value = String(entry.quantity);
                quantityInput.className = 'w-20 border rounded px-2 py-1 text-center';
                quantityInput.addEventListener('change', function () {
                    const quantity = Number.parseInt(quantityInput.value, 10);
                    const stock = Number.parseInt(entry.item.quantity, 10) || 0;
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
                removeButton.className = 'text-red-600 hover:text-red-800';
                removeButton.title = 'ລຶບລາຍການ';
                removeButton.innerHTML = '<i class="fas fa-trash"></i>';
                removeButton.addEventListener('click', function () {
                    cart.delete(itemId);
                    renderCart();
                });
                actionCell.appendChild(removeButton);
            });
        }

        document.getElementById('adminPosCount').textContent = `${cart.size} ລາຍການ / ${totalQuantity} ຊິ້ນ`;
    }

    function addScannedItem() {
        const code = scanInput.value.trim().toLowerCase();
        if (!code) return;

        const item = items.find(candidate =>
            String(candidate.barcode || '').trim().toLowerCase() === code
            || String(candidate.item_code || '').trim().toLowerCase() === code
        );
        if (!item) {
            Swal.fire({ icon: 'warning', title: 'ບໍ່ພົບອຸປະກອນ', text: 'Barcode ຫຼືລະຫັດນີ້ບໍ່ມີໃນລະບົບ' });
            scanInput.select();
            return;
        }

        const itemId = String(item.id);
        const stock = Number.parseInt(item.quantity, 10) || 0;
        const entry = cart.get(itemId);
        if (stock <= 0 || (entry && entry.quantity >= stock)) {
            Swal.fire({ icon: 'warning', title: 'Stock ບໍ່ພໍ', text: 'ຈຳນວນອຸປະກອນຄົງເຫຼືອບໍ່ພໍ' });
            scanInput.select();
            return;
        }

        if (entry) {
            entry.quantity += 1;
        } else {
            cart.set(itemId, { item: item, quantity: 1 });
        }
        scanInput.value = '';
        scanInput.focus();
        renderCart();
    }

    document.getElementById('adminPosAdd').addEventListener('click', addScannedItem);
    scanInput.addEventListener('keydown', function (event) {
        if (event.key === 'Enter') {
            event.preventDefault();
            addScannedItem();
        }
    });

    form.addEventListener('submit', function (event) {
        event.preventDefault();
        if (cart.size === 0) {
            Swal.fire({ icon: 'warning', title: 'ກະຕ່າວ່າງ', text: 'ກະລຸນາສະແກນອຸປະກອນເພີ່ມໃສ່ກະຕ່າກ່ອນ' });
            return;
        }

        cartData.value = JSON.stringify(Array.from(cart, ([itemId, entry]) => ({
            item_id: Number(itemId),
            quantity: entry.quantity
        })));
        Swal.fire({
            icon: 'question',
            title: 'ຢືນຢັນການເບີກ',
            text: `ຢືນຢັນເບີກອຸປະກອນ ${cart.size} ລາຍການ ໃຫ້ ${form.elements.namedItem('pos_issued_to').value.trim()}?`,
            showCancelButton: true,
            confirmButtonText: 'ຢືນຢັນ',
            cancelButtonText: 'ກວດອີກຄັ້ງ'
        }).then(result => {
            if (result.isConfirmed) {
                document.getElementById('adminPosSubmit').disabled = true;
                form.submit();
            }
        });
    });

    renderCart();
});
