'use strict';
// Presentation-only: mobile navigation, no API calls and no data mutations.
document.addEventListener('DOMContentLoaded', function () {
    const button = document.getElementById('platform-menu-toggle');
    const sidebar = document.getElementById('platform-sidebar');
    const overlay = document.getElementById('platform-overlay');
    if (!button || !sidebar || !overlay) return;

    function setOpen(open) {
        sidebar.classList.toggle('is-open', open);
        button.setAttribute('aria-expanded', String(open));
        overlay.hidden = !open;
    }
    button.addEventListener('click', function () {
        setOpen(!sidebar.classList.contains('is-open'));
    });
    overlay.addEventListener('click', function () { setOpen(false); });
    sidebar.addEventListener('click', function (event) {
        if (event.target.closest('a')) setOpen(false);
    });
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && sidebar.classList.contains('is-open')) {
            setOpen(false);
            button.focus();
        }
    });
});
