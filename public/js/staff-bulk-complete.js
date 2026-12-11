document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('form[data-bulk-complete]').forEach(function (form) {
        const count = form.querySelector('[data-bulk-count]');
        const message = form.querySelector('[data-bulk-message]');
        const submit = form.querySelector('button[type="submit"]');
        const choices = function () {
            return Array.from(document.querySelectorAll('[data-bulk-choice]'))
                .filter(function (choice) { return choice.form === form; });
        };
        const updateCount = function () {
            const selectedCount = choices().filter(function (choice) { return choice.checked; }).length;
            count.textContent = selectedCount + (selectedCount === 1 ? ' order selected' : ' orders selected');
        };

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
                submit.disabled = false;
            }
        });

        updateCount();
    });
});
