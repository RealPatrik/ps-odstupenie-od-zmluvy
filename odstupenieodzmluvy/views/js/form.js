document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('odzw-form');
    if (!form) {
        return;
    }

    const items = document.getElementById('odzw-items');
    const status = document.getElementById('odzw-items-message');
    const confirmButton = form.querySelector('.odzw-confirm');
    const manualToggle = form.querySelector('input[name="manual_entry"]');
    const manualText = document.getElementById('odzw-manual-items');

    function updateQuantities() {
        const manual = manualToggle && manualToggle.checked;
        if (items) {
            items.querySelectorAll('.odzw-item').forEach(function (item) {
                const checkbox = item.querySelector('input[type="checkbox"]');
                const quantity = item.querySelector('input[type="number"]');
                checkbox.disabled = Boolean(manual);
                quantity.disabled = !checkbox.checked || Boolean(manual);
            });
        }
        if (manualText && manualToggle) {
            manualText.disabled = !manual;
        }
    }

    form.addEventListener('change', updateQuantities);
    updateQuantities();

    if (form.dataset.account !== '1' || !items || !window.fetch || !window.AbortController) {
        return;
    }

    let pending;
    form.addEventListener('change', async function (event) {
        if (event.target.name !== 'id_order') {
            return;
        }

        if (pending) {
            pending.abort();
        }
        const request = new AbortController();
        pending = request;
        items.textContent = '';
        status.textContent = 'Načítavam položky…';
        confirmButton.disabled = true;

        const body = new URLSearchParams({
            id_order: event.target.value,
            withdrawal_token: form.elements.withdrawal_token.value,
            withdrawal_action: 'load_order',
            withdrawal_fragment: '1'
        });

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                credentials: 'same-origin',
                body: body,
                signal: request.signal
            });
            if (!response.ok) {
                throw new Error('Order items unavailable');
            }

            const result = await response.json();
            if (request.signal.aborted) {
                return;
            }
            result.items.forEach(function (product) {
                items.appendChild(createItem(product));
            });
            status.textContent = 'Načítané položky: ' + result.items.length + '.';
        } catch (error) {
            if (!request.signal.aborted) {
                status.textContent = 'Položky sa nepodarilo načítať. Použite tlačidlo Načítať produkty.';
            }
        } finally {
            if (pending === request) {
                confirmButton.disabled = false;
                pending = null;
            }
        }
    });

    function createItem(product) {
        const row = document.createElement('div');
        row.className = 'odzw-item';

        const choice = document.createElement('label');
        const checkbox = document.createElement('input');
        checkbox.type = 'checkbox';
        checkbox.name = 'items[' + product.id + ']';
        checkbox.value = '1';
        const name = document.createElement('span');
        name.textContent = product.name;
        choice.append(checkbox, name);

        const quantityLabel = document.createElement('label');
        quantityLabel.className = 'odzw-quantity';
        quantityLabel.textContent = 'Množstvo';
        const quantity = document.createElement('input');
        quantity.className = 'form-control';
        quantity.type = 'number';
        quantity.name = 'quantities[' + product.id + ']';
        quantity.inputMode = 'numeric';
        quantity.min = '1';
        quantity.max = product.quantity;
        quantity.value = product.quantity;
        quantity.disabled = true;
        quantityLabel.appendChild(quantity);

        row.append(choice, quantityLabel);
        return row;
    }
});
