(function () {
    function copyTextFallback(text) {
        var field = document.createElement('textarea');
        field.value = text;
        field.setAttribute('readonly', '');
        field.style.position = 'fixed';
        field.style.opacity = '0';
        document.body.appendChild(field);
        field.select();
        var copied = document.execCommand('copy');
        field.remove();
        return copied;
    }

    function announceCopy(button, message) {
        var feedback = button.closest('[data-copy-scope]')?.querySelector('[data-copy-feedback]');
        if (feedback) {
            feedback.textContent = message;
        }

        var originalText = button.dataset.originalLabel || button.textContent;
        button.dataset.originalLabel = originalText;
        button.textContent = message === 'Copied.' ? 'Copied' : originalText;
        window.setTimeout(function () {
            button.textContent = originalText;
        }, 1800);
    }

    document.addEventListener('DOMContentLoaded', function () {
        var isMobile = window.matchMedia('(max-width: 767px)').matches;

        if (isMobile) {
            document.querySelectorAll('[data-mobile-collapse]').forEach(function (accordion) {
                accordion.open = false;
            });

            var switcher = document.querySelector('[data-customer-mobile-default="preview"]');
            var previewButton = switcher?.querySelector('[data-customer-view-button="preview"]');
            if (previewButton) {
                previewButton.click();
            }
        }

        document.querySelectorAll('[data-copy-order-id]').forEach(function (button) {
            button.addEventListener('click', async function () {
                var value = button.dataset.copyOrderId || '';
                if (!value) {
                    return;
                }

                try {
                    var copied = false;
                    if (navigator.clipboard && window.isSecureContext) {
                        try {
                            await navigator.clipboard.writeText(value);
                            copied = true;
                        } catch (clipboardError) {
                            copied = false;
                        }
                    }

                    if (!copied) {
                        copied = copyTextFallback(value);
                    }

                    if (!copied) {
                        throw new Error('Copy command unavailable');
                    }

                    announceCopy(button, 'Copied.');
                } catch (error) {
                    announceCopy(button, 'Copy failed.');
                }
            });
        });

        document.querySelectorAll('[data-open-customer-preview]').forEach(function (button) {
            button.addEventListener('click', function () {
                var previewButton = document.querySelector('[data-customer-view-button="preview"]');
                if (previewButton) {
                    previewButton.click();
                }

                document.getElementById('customer-design-proofs')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
            });
        });
    });
}());