(() => {
    const shell = document.querySelector('[data-admin-shell]');

    if (!shell) {
        return;
    }

    const sidebar = shell.querySelector('#admin-sidebar');
    const workspace = shell.querySelector('.admin-workspace');
    const menuToggle = shell.querySelector('[data-admin-nav-toggle]');
    const closeButton = shell.querySelector('[data-admin-nav-close]');
    const backdrop = shell.querySelector('[data-admin-nav-backdrop]');
    const mobileViewport = window.matchMedia('(max-width: 1023px)');

    if (!sidebar || !workspace || !menuToggle || !closeButton || !backdrop) {
        return;
    }

    const setNavigationOpen = (open, restoreMenuFocus = false) => {
        const isOpen = mobileViewport.matches && open;

        shell.classList.toggle('is-nav-open', isOpen);
        document.body.classList.toggle('admin-nav-open', isOpen);
        sidebar.inert = mobileViewport.matches && !isOpen;
        sidebar.setAttribute('aria-hidden', String(mobileViewport.matches && !isOpen));
        workspace.inert = isOpen;
        menuToggle.setAttribute('aria-expanded', String(isOpen));
        menuToggle.setAttribute('aria-label', isOpen ? 'Close navigation' : 'Open navigation');

        if (isOpen) {
            closeButton.focus();
        } else if (restoreMenuFocus && mobileViewport.matches) {
            menuToggle.focus();
        }
    };

    menuToggle.addEventListener('click', () => {
        setNavigationOpen(!shell.classList.contains('is-nav-open'));
    });
    closeButton.addEventListener('click', () => setNavigationOpen(false, true));
    backdrop.addEventListener('click', () => setNavigationOpen(false, true));

    sidebar.querySelectorAll('.admin-nav a').forEach((link) => {
        link.addEventListener('click', () => setNavigationOpen(false, true));
    });

    document.addEventListener('keydown', (event) => {
        if (!shell.classList.contains('is-nav-open')) {
            return;
        }

        if (event.key === 'Escape') {
            event.preventDefault();
            setNavigationOpen(false, true);
            return;
        }

        if (event.key !== 'Tab') {
            return;
        }

        const focusableElements = [...sidebar.querySelectorAll('a[href], button:not([disabled])')];
        const firstElement = focusableElements[0];
        const lastElement = focusableElements[focusableElements.length - 1];

        if (event.shiftKey && document.activeElement === firstElement) {
            event.preventDefault();
            lastElement.focus();
        } else if (!event.shiftKey && document.activeElement === lastElement) {
            event.preventDefault();
            firstElement.focus();
        }
    });

    mobileViewport.addEventListener('change', () => setNavigationOpen(false));
    setNavigationOpen(false);
})();
