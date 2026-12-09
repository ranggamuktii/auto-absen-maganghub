(() => {
    const root = document.documentElement;
    const key = 'agenda.theme';
    try {
        if (localStorage.getItem(key) === 'night') root.dataset.theme = 'night';
    } catch { /* Storage can be unavailable in private browsing. */ }

    document.addEventListener('DOMContentLoaded', () => {
        const toggle = document.getElementById('theme-toggle');
        toggle.hidden = false;
        toggle.setAttribute('aria-pressed', String(root.dataset.theme === 'night'));
        toggle.addEventListener('click', () => {
            const night = root.dataset.theme !== 'night';
            root.dataset.theme = night ? 'night' : 'light';
            toggle.setAttribute('aria-pressed', String(night));
            try { localStorage.setItem(key, root.dataset.theme); } catch { /* Session-only choice. */ }
        });

        for (const form of document.querySelectorAll('form[data-loading]')) {
            const status = form.querySelector('.pending');
            form.addEventListener('submit', event => {
                if (form.dataset.pending) {
                    event.preventDefault();
                    return;
                }
                form.dataset.pending = 'true';
                status.textContent = form.dataset.loading;
                // Keep submit controls successful so PHP receives the chosen action.
                for (const button of form.querySelectorAll('button')) button.setAttribute('aria-disabled', 'true');
            });
            window.addEventListener('pageshow', () => {
                delete form.dataset.pending;
                status.textContent = '';
                for (const button of form.querySelectorAll('button')) button.removeAttribute('aria-disabled');
            });
        }
    });
})();
