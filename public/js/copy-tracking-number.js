(() => {
    const button = document.querySelector('[data-copy-tracking]');
    const trackingNumber = document.getElementById('shipment-tracking-number');
    const status = document.getElementById('tracking-copy-status');

    if (!button || !trackingNumber || !status) {
        return;
    }

    const copyWithSelection = (value) => {
        const field = document.createElement('textarea');
        field.value = value;
        field.readOnly = true;
        field.style.position = 'fixed';
        field.style.opacity = '0';
        document.body.append(field);

        try {
            field.select();
            field.setSelectionRange(0, value.length);
            return document.execCommand('copy');
        } finally {
            field.remove();
            button.focus({ preventScroll: true });
        }
    };

    button.addEventListener('click', async () => {
        const value = trackingNumber.textContent.trim();
        button.disabled = true;

        try {
            let copied = false;

            if (window.isSecureContext && navigator.clipboard?.writeText) {
                try {
                    await navigator.clipboard.writeText(value);
                    copied = true;
                } catch {
                    copied = copyWithSelection(value);
                }
            } else {
                copied = copyWithSelection(value);
            }

            if (!copied) {
                throw new Error('Copy unavailable');
            }

            status.textContent = 'Tracking number copied.';
        } catch {
            status.textContent = 'Unable to copy. Please select and copy the tracking number manually.';
        } finally {
            status.hidden = false;
            button.disabled = false;
        }
    });
})();
