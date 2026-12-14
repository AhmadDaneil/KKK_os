document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('form[data-bulk-complete]').forEach(function (form) {
        const count = form.querySelector('[data-bulk-count]');
        const message = form.querySelector('[data-bulk-message]');
        const submit = form.querySelector('button[type="submit"]');
        const selectAll = form.querySelector('[data-bulk-select-all]');
        const choices = function () {
            return Array.from(document.querySelectorAll('[data-bulk-choice]'))
                .filter(function (choice) { return choice.form === form && !choice.disabled; });
        };
        const updateCount = function () {
            const availableChoices = choices();
            const selectedChoices = availableChoices.filter(function (choice) { return choice.checked; });
            const selectedCount = selectedChoices.length;

            count.textContent = selectedCount + (selectedCount === 1 ? ' order selected' : ' orders selected');
            submit.disabled = selectedCount === 0;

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
            const selected = choices().filter(function (choice) { return choice.checked; });
            if (selected.length === 0) {
                message.textContent = 'Select at least one order first.';
                return;
            }

            const references = selected.map(function (choice) { return choice.dataset.orderReference; }).join(', ');
            const work = form.dataset.bulkLabel || 'work';
            if (!window.confirm('Mark ' + work + ' as done for ' + selected.length + ' selected ' + (selected.length === 1 ? 'order' : 'orders') + '?\n\n' + references)) {
                return;
            }

            submit.disabled = true;
            message.textContent = 'Updating selected orders…';

            try {
                const response = await fetch(form.action, {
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
                submit.disabled = choices().filter(function (choice) { return choice.checked; }).length === 0;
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
