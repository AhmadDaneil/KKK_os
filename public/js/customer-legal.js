(() => {
    const page = document.querySelector('.customer-legal-page');

    if (!page) {
        return;
    }

    const documents = [...page.querySelectorAll('.customer-legal-document')];
    const links = [...page.querySelectorAll('.customer-legal-language-nav a')];
    const backToTop = document.querySelector('[data-legal-back-to-top]');
    const footer = document.querySelector('.site-footer');
    const mobile = window.matchMedia('(max-width: 767px)');
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    let scheduled = false;

    function updateReadingPosition() {
        const current = documents.reduce((active, documentSection) => {
            return documentSection.getBoundingClientRect().top <= 90 ? documentSection : active;
        }, documents[0]);

        links.forEach((link) => {
            if (link.hash === '#' + current.id) {
                link.setAttribute('aria-current', 'location');
            } else {
                link.removeAttribute('aria-current');
            }
        });

        const footerVisible = footer && footer.getBoundingClientRect().top < window.innerHeight;
        backToTop.hidden = !mobile.matches || window.scrollY < 500 || Boolean(footerVisible);
    }

    function scheduleUpdate() {
        if (scheduled) {
            return;
        }

        scheduled = true;
        window.requestAnimationFrame(() => {
            updateReadingPosition();
            scheduled = false;
        });
    }

    if ('IntersectionObserver' in window) {
        const observer = new IntersectionObserver(scheduleUpdate, {
            rootMargin: '-76px 0px -60% 0px',
        });

        documents.forEach((documentSection) => observer.observe(documentSection));
    }

    window.addEventListener('scroll', scheduleUpdate, { passive: true });
    window.addEventListener('resize', scheduleUpdate);
    window.addEventListener('hashchange', scheduleUpdate);
    window.addEventListener('pageshow', scheduleUpdate);

    backToTop.addEventListener('click', () => {
        window.scrollTo({ top: 0, behavior: reducedMotion.matches ? 'auto' : 'smooth' });
        document.querySelector('.site-header .brand')?.focus({ preventScroll: true });
    });

    updateReadingPosition();
})();
