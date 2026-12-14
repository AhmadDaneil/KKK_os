(() => {
    const bindResponsiveNavigation = (configuration) => {
        document.querySelectorAll(configuration.shellSelector).forEach((shell) => {
            const sidebar = shell.querySelector(configuration.sidebarSelector);
            const workspace = shell.querySelector(configuration.workspaceSelector);
            const menuToggle = shell.querySelector(configuration.toggleSelector);
            const closeButton = shell.querySelector(configuration.closeSelector);
            const backdrop = shell.querySelector(configuration.backdropSelector);
            const mobileViewport = window.matchMedia('(max-width: 1023px)');

            if (!sidebar || !workspace || !menuToggle || !closeButton || !backdrop) {
                return;
            }

            const setNavigationOpen = (open, restoreMenuFocus = false) => {
                const isOpen = mobileViewport.matches && open;

                shell.classList.toggle('is-nav-open', isOpen);
                document.body.classList.toggle(configuration.bodyOpenClass, isOpen);
                sidebar.inert = mobileViewport.matches && !isOpen;
                sidebar.setAttribute('aria-hidden', String(mobileViewport.matches && !isOpen));
                workspace.inert = isOpen;
                menuToggle.setAttribute('aria-expanded', String(isOpen));
                menuToggle.setAttribute('aria-label', isOpen ? 'Close navigation' : 'Open navigation');
                backdrop.setAttribute('aria-hidden', String(!isOpen));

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

            sidebar.querySelectorAll(configuration.linkSelector).forEach((link) => {
                link.addEventListener('click', () => setNavigationOpen(false));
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
        });
    };

    bindResponsiveNavigation({
        shellSelector: '[data-admin-shell]',
        sidebarSelector: '#admin-sidebar',
        workspaceSelector: '.admin-workspace',
        toggleSelector: '[data-admin-nav-toggle]',
        closeSelector: '[data-admin-nav-close]',
        backdropSelector: '[data-admin-nav-backdrop]',
        linkSelector: '.admin-nav a',
        bodyOpenClass: 'admin-nav-open',
    });

    bindResponsiveNavigation({
        shellSelector: '[data-staff-shell]',
        sidebarSelector: '#staff-sidebar',
        workspaceSelector: '.staff-workspace',
        toggleSelector: '[data-staff-nav-toggle]',
        closeSelector: '[data-staff-nav-close]',
        backdropSelector: '[data-staff-nav-backdrop]',
        linkSelector: '.staff-nav a',
        bodyOpenClass: 'staff-nav-open',
    });
})();
