'use strict';
document.addEventListener('DOMContentLoaded', () => {
    const nav = document.getElementById('workspace-nav');
    const toggle = document.querySelector('.nav-toggle');
    if (nav && toggle) {
        toggle.hidden = false;
        const setOpen = (open) => {
            nav.classList.toggle('open', open);
            toggle.setAttribute('aria-expanded', String(open));
        };
        toggle.addEventListener('click', () => setOpen(!nav.classList.contains('open')));
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && nav.classList.contains('open')) { setOpen(false); toggle.focus(); }
        });
    }
    const password = document.getElementById('password');
    const passwordToggle = document.querySelector('[data-password-toggle]');
    if (password && passwordToggle) {
        passwordToggle.addEventListener('click', () => {
            const show = password.type === 'password';
            password.type = show ? 'text' : 'password';
            passwordToggle.textContent = show ? 'Hide password' : 'Show password';
            passwordToggle.setAttribute('aria-pressed', String(show));
        });
    }
    document.querySelectorAll('[data-filter-panel]').forEach((panel) => {
        const input = panel.querySelector('[data-filter]');
        const rows = Array.from(panel.querySelectorAll('[data-filter-row]'));
        const empty = panel.querySelector('[data-filter-empty]');
        if (!input) return;
        const filter = () => {
            const search = input.value.trim().toLowerCase();
            let visible = 0;
            rows.forEach((row) => {
                const matches = row.textContent.toLowerCase().includes(search);
                row.hidden = !matches;
                if (matches) visible++;
            });
            if (empty) empty.hidden = visible > 0 || rows.length === 0;
        };
        input.addEventListener('input', filter);
        filter();
    });
    document.querySelectorAll('[data-editor]').forEach((editor) => {
        const inputs = Array.from(editor.querySelectorAll('[data-draft]'));
        const refresh = () => inputs.forEach((input) => {
            const target = editor.querySelector(`[data-preview="${input.dataset.draft}"]`);
            if (target) target.textContent = input.value;
        });
        inputs.forEach((input) => input.addEventListener('input', refresh));
        const reset = editor.querySelector('[data-reset-draft]');
        if (reset) reset.addEventListener('click', () => { inputs.forEach((input) => { input.value = input.defaultValue; }); refresh(); });
        refresh();
    });
    const dialog = document.getElementById('media-dialog');
    if (dialog) {
        const image = document.getElementById('media-image');
        const title = document.getElementById('media-title');
        document.querySelectorAll('[data-media-src]').forEach((button) => {
            button.addEventListener('click', () => {
                image.src = button.dataset.mediaSrc;
                image.alt = button.dataset.mediaTitle;
                title.textContent = button.dataset.mediaTitle;
                dialog.showModal();
            });
        });
        dialog.querySelector('[data-close-dialog]').addEventListener('click', () => dialog.close());
        dialog.addEventListener('click', (event) => { if (event.target === dialog) dialog.close(); });
    }
});
