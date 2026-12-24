document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('form[data-bulk-complete]').forEach(function (form) {
        const count = form.querySelector('[data-bulk-count]');
        const message = form.querySelector('[data-bulk-message]');
        const submitButtons = Array.from(form.querySelectorAll('button[type="submit"]'));
        const selectAll = form.querySelector('[data-bulk-select-all]');
        let isSubmitting = false;
        const choices = function () {
            return Array.from(document.querySelectorAll('[data-bulk-choice]'))
                .filter(function (choice) { return choice.form === form && !choice.disabled; });
        };
        const updateCount = function () {
            const availableChoices = choices();
            const selectedChoices = availableChoices.filter(function (choice) { return choice.checked; });
            const selectedCount = selectedChoices.length;

            count.textContent = selectedCount + (selectedCount === 1 ? ' order selected' : ' orders selected');
            submitButtons.forEach(function (button) {
                const action = button.dataset.bulkAction || 'complete';
                const canApply = action === 'claim'
                    ? selectedChoices.every(function (choice) { return choice.dataset.bulkCanClaim === 'true'; })
                    : action === 'start'
                    ? selectedChoices.every(function (choice) { return choice.dataset.bulkCanStart === 'true'; })
                    : selectedChoices.every(function (choice) { return choice.dataset.bulkCanComplete !== 'false'; });
                button.disabled = isSubmitting || selectedCount === 0 || !canApply;
            });

            if (selectAll) {
                selectAll.disabled = availableChoices.length === 0;
                selectAll.checked = availableChoices.length > 0 && selectedCount === availableChoices.length;
                selectAll.indeterminate = selectedCount > 0 && selectedCount < availableChoices.length;
            }
        };

        if (selectAll) {
            selectAll.addEventListener('change', function () {
                choices().forEach(function (choice) {
                    choice.checked = selectAll.checked;
                });
                message.textContent = '';
                updateCount();
            });
        }

        document.addEventListener('change', function (event) {
            if (event.target.matches('[data-bulk-choice]') && event.target.form === form) {
                updateCount();
                message.textContent = '';
            }
        });

        form.addEventListener('submit', async function (event) {
            event.preventDefault();
            const submitter = event.submitter;
            const action = submitter?.dataset.bulkAction || 'complete';
            const selected = choices().filter(function (choice) { return choice.checked; });
            if (selected.length === 0) {
                message.textContent = 'Select at least one order first.';
                return;
            }

            const references = selected.map(function (choice) { return choice.dataset.orderReference; }).join(', ');
            const work = form.dataset.bulkLabel || 'work';
            const isStarting = action === 'start';
            const actionWork = isStarting ? (form.dataset.bulkStartLabel || work) : work;
            const prompt = action === 'claim' ? 'Claim ' + selected.length + ' selected orders?' : isStarting
                ? 'Start ' + actionWork + ' for ' + selected.length + ' selected ' + (selected.length === 1 ? 'order' : 'orders') + '?'
                : 'Mark ' + work + ' as done for ' + selected.length + ' selected ' + (selected.length === 1 ? 'order' : 'orders') + '?';
            if (!window.confirm(prompt + '\n\n' + references)) {
                return;
            }

            isSubmitting = true;
            submitButtons.forEach(function (button) { button.disabled = true; });
            message.textContent = isStarting ? 'Starting selected work…' : 'Updating selected orders…';

            try {
                const actionUrl = submitter?.hasAttribute('formaction') ? submitter.formAction : form.action;
                const response = await fetch(actionUrl, {
                    method: 'POST',
                    body: new FormData(form),
                    credentials: 'same-origin',
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                const result = await response.json();
                if (!response.ok) {
                    throw new Error(result.message || Object.values(result.errors || {}).flat()[0] || 'The selected orders could not be updated.');
                }

                const refreshed = await fetch(window.location.href, {
                    credentials: 'same-origin',
                    headers: { 'Accept': 'text/html' },
                });
                if (!refreshed.ok) {
                    throw new Error('Orders were updated, but the list could not be refreshed. Please reload the page.');
                }

                const nextPage = new DOMParser().parseFromString(await refreshed.text(), 'text/html');
                form.dataset.bulkRefresh.split(',').forEach(function (id) {
                    const current = document.getElementById(id);
                    const replacement = nextPage.getElementById(id);
                    if (current && replacement) {
                        current.innerHTML = replacement.innerHTML;
                    }
                });
                message.textContent = result.message;
                updateCount();
            } catch (error) {
                message.textContent = error.message || 'Please try again.';
            } finally {
                isSubmitting = false;
                updateCount();
            }
        });

        const listId = form.dataset.bulkRefresh.split(',')[0];
        const orderList = document.getElementById(listId);
        if (orderList) {
            new MutationObserver(updateCount).observe(orderList, { childList: true, subtree: true });
        }

        updateCount();
    });
});
