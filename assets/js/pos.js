document.addEventListener('DOMContentLoaded', function () {
    const dataElement = document.getElementById('posItems');
    const form = document.getElementById('posForm');
    if (!dataElement || !form) return;

    const items = JSON.parse(dataElement.textContent);
    const cart = new Map();
    const scanInput = document.getElementById('posScan');
    const cartBody = document.getElementById('posCart');
    const cartData = document.getElementById('posCartData');
    const suggestions = document.getElementById('posSuggestions');

    items.forEach(item => {
        const code = item.barcode || item.code || item.item_code || '';
        if (!code) return;
        const option = document.createElement('option');
        option.value = code;
        option.label = `${item.name} (${code})`;
        suggestions.appendChild(option);
    });

    function renderCart() {
        cartBody.replaceChildren();
        let totalQuantity = 0;

        if (cart.size === 0) {
            const row = cartBody.insertRow();
            const cell = row.insertCell();
            cell.colSpan = 5;
            cell.className = 'p-7 text-center text-slate-400';
            cell.textContent = 'Scan an item to add it to the cart.';
        } else {
            cart.forEach((entry, itemId) => {
                totalQuantity += entry.quantity;
                const row = cartBody.insertRow();
                const nameCell = row.insertCell();
                nameCell.className = 'p-3 font-medium';
                nameCell.textContent = entry.item.name;

                const codeCell = row.insertCell();
                codeCell.className = 'p-3 font-mono text-xs';
                codeCell.textContent = entry.item.code || entry.item.item_code || '-';

                const stockCell = row.insertCell();
                stockCell.className = 'p-3 text-right';
                stockCell.textContent = `${entry.item.quantity} ${entry.item.unit || ''}`.trim();

                const quantityCell = row.insertCell();
                quantityCell.className = 'p-3 text-center';
                const quantityInput = document.createElement('input');
                quantityInput.type = 'number';
                quantityInput.min = '1';
                quantityInput.max = String(entry.item.quantity);
                quantityInput.value = String(entry.quantity);
                quantityInput.className = 'w-20 rounded border border-slate-300 px-2 py-1 text-center';
                quantityInput.addEventListener('change', function () {
                    const quantity = Number.parseInt(quantityInput.value, 10);
                    if (!Number.isInteger(quantity) || quantity < 1 || quantity > entry.item.quantity) {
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
                removeButton.setAttribute('aria-label', 'Remove item');
                removeButton.innerHTML = '<i class="fas fa-trash"></i>';
                removeButton.addEventListener('click', function () {
                    cart.delete(itemId);
                    renderCart();
                });
                actionCell.appendChild(removeButton);
            });
        }

        document.getElementById('posCount').textContent = `${cart.size} items / ${totalQuantity} units`;
    }

    function addScannedItem() {
        const code = scanInput.value.trim().toLowerCase();
        if (!code) return;

        const item = items.find(candidate =>
            [candidate.barcode, candidate.code, candidate.item_code]
                .some(value => String(value || '').trim().toLowerCase() === code)
        );
        if (!item) {
            Swal.fire({ icon: 'warning', title: 'Item not found', text: 'No item matches this barcode or code.' });
            scanInput.select();
            return;
        }

        const itemId = String(item.id);
        const stock = Number.parseInt(item.quantity, 10) || 0;
        const entry = cart.get(itemId);
        if (stock <= 0 || (entry && entry.quantity >= stock)) {
            Swal.fire({ icon: 'warning', title: 'Insufficient stock', text: 'The available quantity is not enough.' });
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

    document.getElementById('posAdd').addEventListener('click', addScannedItem);
    scanInput.addEventListener('keydown', function (event) {
        if (event.key === 'Enter') {
            event.preventDefault();
            addScannedItem();
        }
    });

    form.addEventListener('submit', function (event) {
        event.preventDefault();
        if (cart.size === 0) {
            Swal.fire({ icon: 'warning', title: 'Empty cart', text: 'Add at least one item before checkout.' });
            return;
        }

        cartData.value = JSON.stringify(Array.from(cart, ([id, entry]) => ({
            id: Number(id),
            quantity: entry.quantity
        })));
        Swal.fire({
            icon: 'question',
            title: 'Confirm issue?',
            text: `Issue ${cart.size} item(s) to ${form.elements.namedItem('pos_receiver').value.trim()}?`,
            showCancelButton: true,
            confirmButtonText: 'Confirm',
            cancelButtonText: 'Review cart'
        }).then(result => {
            if (result.isConfirmed) {
                document.getElementById('posSubmit').disabled = true;
                HTMLFormElement.prototype.submit.call(form);
            }
        });
    });

    renderCart();
});
