'use strict';
// Progressive enhancement: navigation works without JavaScript; gallery uses native dialog.
(() => {
    const toggle = document.querySelector('.nav-toggle');
    const nav = document.getElementById('primary-nav');
    if (toggle && nav) {
        document.documentElement.classList.add('js-nav');
        toggle.hidden = false;
        const setOpen = (open) => {
            nav.classList.toggle('is-open', open);
            toggle.setAttribute('aria-expanded', String(open));
        };
        toggle.addEventListener('click', () => setOpen(toggle.getAttribute('aria-expanded') !== 'true'));
        nav.addEventListener('click', (event) => { if (event.target.closest('a')) setOpen(false); });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && toggle.getAttribute('aria-expanded') === 'true') {
                setOpen(false); toggle.focus();
            }
        });
    }
    const dialog = document.getElementById('gallery-dialog');
    const image = document.getElementById('gallery-image');
    const caption = document.getElementById('gallery-caption');
    if (dialog && image && caption && typeof dialog.showModal === 'function') {
        let opener = null;
        document.querySelectorAll('[data-gallery-image]').forEach((button) => {
            button.addEventListener('click', () => {
                opener = button;
                image.src = button.dataset.galleryImage;
                image.alt = `Conceptual landscape illustration for ${button.dataset.galleryTitle}`;
                caption.textContent = button.dataset.galleryTitle;
                dialog.showModal();
            });
        });
        dialog.querySelector('[data-gallery-close]').addEventListener('click', () => dialog.close());
        dialog.addEventListener('close', () => { if (opener) opener.focus(); });
    }
})();
