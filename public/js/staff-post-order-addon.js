(() => {
    const formatCents = (amountInCents) => {
        const wholeAmount = Math.floor(amountInCents / 100).toLocaleString('en-MY');
        const fractionalAmount = String(amountInCents % 100).padStart(2, '0');

        return `RM ${wholeAmount}.${fractionalAmount}`;
    };

    const catalogSelect = document.querySelector('[data-catalog-addon-select]');
    const catalogQuantity = document.querySelector('[data-catalog-addon-quantity]');
    const catalogUnitPrice = document.querySelector('[data-catalog-addon-unit-price]');
    const catalogSubtotal = document.querySelector('[data-catalog-addon-subtotal]');

    if (catalogSelect && catalogQuantity && catalogUnitPrice && catalogSubtotal) {
        const updateCatalogSubtotal = () => {
            const selectedOption = catalogSelect.selectedOptions[0];
            const unitPriceInCents = Number(selectedOption?.dataset.unitPriceCents);
            const minimumQuantity = Math.max(1, Number(selectedOption?.dataset.minimumQuantity || 1));
            const quantity = Number(catalogQuantity.value);

            catalogQuantity.min = String(minimumQuantity);

            if (!selectedOption?.value || !Number.isSafeInteger(unitPriceInCents)) {
                catalogUnitPrice.textContent = 'RM 0.00';
                catalogSubtotal.textContent = 'RM 0.00';

                return;
            }

            if (!Number.isInteger(quantity) || quantity < minimumQuantity) {
                catalogQuantity.value = String(minimumQuantity);
            }

            const subtotalInCents = unitPriceInCents * Number(catalogQuantity.value);
            catalogUnitPrice.textContent = formatCents(unitPriceInCents);
            catalogSubtotal.textContent = Number.isSafeInteger(subtotalInCents)
                ? formatCents(subtotalInCents)
                : 'RM 0.00';
        };

        catalogSelect.addEventListener('change', updateCatalogSubtotal);
        catalogQuantity.addEventListener('input', updateCatalogSubtotal);
        updateCatalogSubtotal();
    }

    const form = document.querySelector('[data-staff-post-order-addon-form]');

    if (!form) {
        return;
    }

    const quantityInput = form.querySelector('[data-manual-addon-quantity]');
    const unitPriceInput = form.querySelector('[data-manual-addon-unit-price]');
    const subtotalOutput = form.querySelector('[data-manual-addon-subtotal]');

    if (!quantityInput || !unitPriceInput || !subtotalOutput) {
        return;
    }

    const toCents = (value) => {
        const normalized = value.trim();

        if (!/^\d+(?:\.\d{0,2})?$/.test(normalized)) {
            return null;
        }

        const [whole, fraction = ''] = normalized.split('.');
        const wholeAmount = Number(whole);
        const fractionalAmount = Number(fraction.padEnd(2, '0'));
        const amountInCents = wholeAmount * 100 + fractionalAmount;

        return Number.isSafeInteger(amountInCents) ? amountInCents : null;
    };

    const updateSubtotal = () => {
        const quantity = Number(quantityInput.value);
        const unitPriceInCents = toCents(unitPriceInput.value);

        if (!Number.isInteger(quantity) || quantity < 1 || unitPriceInCents === null) {
            subtotalOutput.textContent = 'RM 0.00';

            return;
        }

        const subtotalInCents = unitPriceInCents * quantity;
        subtotalOutput.textContent = Number.isSafeInteger(subtotalInCents)
            ? formatCents(subtotalInCents)
            : 'RM 0.00';
    };

    quantityInput.addEventListener('input', updateSubtotal);
    unitPriceInput.addEventListener('input', updateSubtotal);
    updateSubtotal();
})();
