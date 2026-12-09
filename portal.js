(() => {
    const root = document.documentElement;
    const key = 'agenda.theme';
    try {
        const saved = localStorage.getItem(key);
        if (saved !== 'light') root.dataset.theme = 'night';
    } catch { /* Storage can be unavailable in private browsing. */ }

    document.addEventListener('DOMContentLoaded', () => {
        const toggle = document.getElementById('theme-toggle');
        const paint = () => toggle.setAttribute('aria-checked', String(root.dataset.theme === 'night'));
        paint();
        toggle.addEventListener('click', () => {
            root.dataset.theme = root.dataset.theme === 'night' ? 'light' : 'night';
            paint();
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

        const reveal = document.getElementById('pw-toggle');
        if (reveal) reveal.addEventListener('click', () => {
            const input = document.getElementById('password');
            const show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            reveal.textContent = show ? 'Sembunyikan' : 'Tampilkan';
            reveal.setAttribute('aria-pressed', String(show));
        });

        // Notifikasi kanan atas: bisa ditutup, pesan sukses hilang sendiri.
        for (const note of document.querySelectorAll('.error, .notice')) {
            const close = document.createElement('button');
            close.type = 'button';
            close.className = 'x';
            close.setAttribute('aria-label', 'Tutup');
            close.textContent = '×';
            close.addEventListener('click', () => note.remove());
            note.append(close);
            if (note.classList.contains('notice')) setTimeout(() => note.remove(), 5000);
        }

        // Draf otomatis dan penghitung karakter pada formulir laporan.
        const report = document.getElementById('form-card');
        if (report) {
            const names = ['clock_time', 'location', 'latitude', 'longitude', 'activity_log', 'lesson_learned', 'obstacles'];
            const draftKey = 'agenda.portal.draft';
            const field = n => report.querySelector('[name="' + n + '"]');
            if (document.querySelector('.notice')) { try { localStorage.removeItem(draftKey); } catch { /* Ignore. */ } }
            const activity = field('activity_log');
            const bar = document.createElement('div');
            bar.className = 'pbar';
            bar.append(document.createElement('i'));
            activity.after(bar);
            const count = () => {
                const n = activity.value.trim().length;
                bar.firstChild.style.width = Math.min(100, n) + '%';
                bar.classList.toggle('ok', n >= 100);
            };
            try {
                const draft = JSON.parse(localStorage.getItem(draftKey) || 'null');
                const editing = report.querySelector('[name=editing]').value;
                if (draft && !editing && !activity.value.trim()) {
                    for (const n of names) if (draft[n] && field(n) && !field(n).value) field(n).value = draft[n];
                    report.querySelector('.hint').after(Object.assign(document.createElement('p'), { className: 'hint', textContent: 'Draf di perangkat ini dipulihkan.' }));
                }
            } catch { /* Ignore. */ }
            count();
            report.addEventListener('input', () => {
                count();
                try { localStorage.setItem(draftKey, JSON.stringify(Object.fromEntries(names.map(n => [n, field(n).value])))); } catch { /* Ignore. */ }
            });
        }

        // Tutorial langkah demi langkah: menyorot bagian halaman yang dibahas.
        const tour = document.getElementById('tour');
        if (!tour) return;
        const steps = [...tour.querySelectorAll('[data-step]')];
        const dots = [...tour.querySelectorAll('.dot')];
        const back = tour.querySelector('[data-back]');
        const next = tour.querySelector('[data-next]');
        const seen = 'agenda.tour';
        let index = 0;
        const clear = () => document.querySelectorAll('.spot').forEach(el => el.classList.remove('spot'));
        const show = () => {
            clear();
            steps.forEach((el, i) => { el.hidden = i !== index; });
            dots.forEach((el, i) => el.classList.toggle('on', i <= index));
            tour.querySelector('.count').textContent = `Langkah ${index + 1} dari ${steps.length}`;
            back.hidden = index === 0;
            next.textContent = index === steps.length - 1 ? 'Selesai' : 'Lanjut';
            const target = document.querySelector(steps[index].dataset.step);
            if (target) {
                target.classList.add('spot');
                target.scrollIntoView({ block: 'start', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
            }
        };
        const close = () => {
            clear();
            tour.hidden = true;
            try { localStorage.setItem(seen, '1'); } catch { /* Ignore. */ }
        };
        const open = () => { index = 0; tour.hidden = false; show(); };
        next.addEventListener('click', () => { if (index === steps.length - 1) close(); else { index++; show(); } });
        back.addEventListener('click', () => { index--; show(); });
        tour.querySelector('[data-skip]').addEventListener('click', close);
        document.getElementById('tour-open').addEventListener('click', open);
        document.addEventListener('keydown', e => { if (e.key === 'Escape' && !tour.hidden) close(); });
        let first = true;
        try { first = !localStorage.getItem(seen); } catch { /* Ignore. */ }
        if (first) setTimeout(open, 600);
    });
})();
