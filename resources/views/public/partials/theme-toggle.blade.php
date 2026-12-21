<button class="customer-theme-toggle" type="button" aria-label="{{ ($themeToggleInMalay ?? false) ? 'Tukar kepada mod gelap' : 'Switch to dark mode' }}" aria-pressed="false" title="{{ ($themeToggleInMalay ?? false) ? 'Tukar tema' : 'Change theme' }}">
    <span class="customer-theme-toggle-sun" aria-hidden="true">☀</span>
    <span class="customer-theme-toggle-moon" aria-hidden="true">☾</span>
</button>
<script>
    (function () {
        const key = 'kkk-customer-theme';
        const root = document.documentElement;
        const button = document.querySelector('.customer-theme-toggle');
        const labelsInMalay = @json($themeToggleInMalay ?? false);
        const savedTheme = localStorage.getItem(key);

        function applyTheme(theme) {
            const isDark = theme === 'dark';
            root.dataset.customerTheme = theme;
            button.setAttribute('aria-pressed', String(isDark));
            button.setAttribute('aria-label', isDark
                ? (labelsInMalay ? 'Tukar kepada mod cerah' : 'Switch to light mode')
                : (labelsInMalay ? 'Tukar kepada mod gelap' : 'Switch to dark mode'));
            button.title = isDark
                ? (labelsInMalay ? 'Mod cerah' : 'Light mode')
                : (labelsInMalay ? 'Mod gelap' : 'Dark mode');
        }

        applyTheme(savedTheme === 'dark' ? 'dark' : 'light');

        button.addEventListener('click', function () {
            const theme = root.dataset.customerTheme === 'dark' ? 'light' : 'dark';
            localStorage.setItem(key, theme);
            applyTheme(theme);
        });
    }());
</script>
