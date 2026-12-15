(() => {
    const mobileViewport = window.matchMedia('(max-width: 767px)');
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    const searchPanel = document.querySelector('[data-progress-search]');
    const searchToggle = document.querySelector('[data-progress-search-toggle]');
    const searchContent = document.getElementById('progress-search-content');
    const orderIdInput = document.getElementById('order_id');
    const clearOrderIdButton = document.querySelector('[data-clear-order-id]');
    const mobilePaymentBar = document.querySelector('[data-mobile-payment-bar]');

    if (searchPanel && searchToggle && searchContent) {
        const hasLoadedOrder = searchPanel.dataset.hasOrder === 'true';
        let isSearchExpanded = !hasLoadedOrder;

        const syncSearchPanel = () => {
            const canCollapseSearch = hasLoadedOrder && mobileViewport.matches;
            searchToggle.hidden = !canCollapseSearch;
            searchContent.hidden = canCollapseSearch && !isSearchExpanded;
            searchToggle.setAttribute('aria-expanded', String(!searchContent.hidden));
        };

        searchToggle.addEventListener('click', () => {
            isSearchExpanded = !isSearchExpanded;
            syncSearchPanel();

            if (isSearchExpanded && orderIdInput) {
                orderIdInput.focus({ preventScroll: true });
            }
        });

        if (typeof mobileViewport.addEventListener === 'function') {
            mobileViewport.addEventListener('change', syncSearchPanel);
        } else {
            mobileViewport.addListener(syncSearchPanel);
        }

        syncSearchPanel();
    }

    if (orderIdInput && clearOrderIdButton) {
        const syncClearButton = () => {
            clearOrderIdButton.hidden = orderIdInput.value.length === 0;
        };

        orderIdInput.addEventListener('input', syncClearButton);
        clearOrderIdButton.addEventListener('click', () => {
            orderIdInput.value = '';
            syncClearButton();
            orderIdInput.focus({ preventScroll: true });
        });
        syncClearButton();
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
        }
    };

    document.querySelectorAll('[data-copy-order-reference]').forEach((button) => {
        button.addEventListener('click', async () => {
            const value = button.dataset.copyValue || '';
            const status = document.getElementById(button.getAttribute('aria-describedby'));

            if (!value || !status) {
                return;
            }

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

                status.textContent = button.dataset.copySuccess || 'Order ID copied.';
            } catch {
                status.textContent = 'Unable to copy. Please select and copy the reference manually.';
            } finally {
                status.hidden = false;
                button.disabled = false;
                button.focus({ preventScroll: true });
            }
        });
    });

    const scrollToPayment = (target) => {
        if (!target) {
            return;
        }

        target.scrollIntoView({
            behavior: reducedMotion.matches ? 'auto' : 'smooth',
            block: 'start',
        });
    };

    document.querySelectorAll('a[href="#balance-payment"], a[href="#balance-payment-actions"]').forEach((link) => {
        link.addEventListener('click', (event) => {
            event.preventDefault();
            const target = document.querySelector(link.getAttribute('href'));

            if (target) {
                history.replaceState(null, '', link.getAttribute('href'));
                scrollToPayment(target);
            }
        });
    });

    const scrollToBalanceAnchor = () => {
        if (window.location.hash !== '#balance-payment') {
            return;
        }

        window.requestAnimationFrame(() => {
            window.requestAnimationFrame(() => {
                scrollToPayment(document.getElementById('balance-payment'));
            });
        });
    };

    window.addEventListener('hashchange', scrollToBalanceAnchor);

    if (document.readyState === 'complete') {
        scrollToBalanceAnchor();
    } else {
        window.addEventListener('load', scrollToBalanceAnchor, { once: true });
    }

    if (!mobilePaymentBar) {
        return;
    }

    const paymentCard = document.getElementById('balance-payment');
    const paymentActions = document.querySelector('[data-balance-payment-actions]');
    const paymentTargets = [paymentCard, paymentActions].filter(Boolean);

    const syncPaymentBar = (shouldShow) => {
        const isVisible = mobileViewport.matches && shouldShow;
        mobilePaymentBar.hidden = !isVisible;
        document.body.classList.toggle('is-mobile-payment-bar-visible', isVisible);
    };

    if (paymentTargets.length === 0) {
        syncPaymentBar(false);

        return;
    }

    if (!('IntersectionObserver' in window)) {
        syncPaymentBar(true);
    } else {
        const visibleTargets = new Set();
        const observedTargets = new Set();
        const observer = new IntersectionObserver((entries) => {
            entries.forEach((entry) => {
                observedTargets.add(entry.target);

                if (entry.isIntersecting) {
                    visibleTargets.add(entry.target);
                } else {
                    visibleTargets.delete(entry.target);
                }
            });

            const hasInitialMeasurements = observedTargets.size === paymentTargets.length;
            syncPaymentBar(hasInitialMeasurements && visibleTargets.size === 0);
        }, {
            threshold: 0.01,
        });

        paymentTargets.forEach((target) => observer.observe(target));

        const syncForViewport = () => {
            if (!mobileViewport.matches) {
                syncPaymentBar(false);
            }
        };

        if (typeof mobileViewport.addEventListener === 'function') {
            mobileViewport.addEventListener('change', syncForViewport);
        } else {
            mobileViewport.addListener(syncForViewport);
        }
    }
})();
