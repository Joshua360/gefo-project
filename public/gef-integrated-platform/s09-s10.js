/* GEF S09-S10: client-side screen finder, inventory filtering, and ephemeral QA checklist.
   No network calls, mutations, local storage, or administrative actions. */
'use strict';
document.addEventListener('DOMContentLoaded', function () {
    const dialog = document.getElementById('s09-command-dialog');
    const trigger = document.querySelector('[data-s09-open]');
    const search = document.querySelector('[data-s09-search]');
    const items = dialog ? Array.from(dialog.querySelectorAll('[data-s09-item]')) : [];
    const resultLabel = document.querySelector('[data-s09-results]');
    const emptyLabel = document.querySelector('[data-s09-empty]');
    const filterCommands = () => {
        const query = (search?.value || '').trim().toLocaleLowerCase();
        let shown = 0;
        for (const link of items) {
            link.hidden = query !== '' && !link.textContent.toLocaleLowerCase().includes(query);
            if (!link.hidden) shown++;
        }
        if (resultLabel) resultLabel.textContent = `${shown} available destinations`;
        if (emptyLabel) emptyLabel.hidden = shown > 0;
    };
    function openFinder() {
        if (!dialog || typeof dialog.showModal !== 'function') return;
        if (!dialog.open) dialog.showModal();
        if (search) search.value = '';
        filterCommands();
        search?.focus();
    }
    trigger?.addEventListener('click', openFinder);
    document.addEventListener('keydown', (event) => {
        if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
            event.preventDefault();
            openFinder();
        }
    });
    search?.addEventListener('input', filterCommands);
    search?.addEventListener('keydown', event => {
        if (event.key === 'Enter') {
            const first = items.find(link => !link.hidden);
            if (first) {
                event.preventDefault();
                first.click();
            }
        }
    });
    dialog?.addEventListener('click', event => {
        if (event.target === dialog) dialog.close();
    });
    const inventorySearch = document.querySelector('[data-s09-inventory-search]');
    const inventoryModule = document.querySelector('[data-s09-inventory-module]');
    const inventoryRows = Array.from(document.querySelectorAll('[data-s09-inventory-item]'));
    const inventoryCount = document.querySelector('[data-s09-inventory-count]');
    const inventoryEmpty = document.querySelector('[data-s09-inventory-empty]');
    function filterInventory() {
        const query = (inventorySearch?.value || '').trim().toLocaleLowerCase();
        const code = inventoryModule?.value || 'all';
        let count = 0;
        for (const link of inventoryRows) {
            link.hidden = (code !== 'all' && link.dataset.module !== code) ||
                (query !== '' && !link.textContent.toLocaleLowerCase().includes(query));
            if (!link.hidden) count++;
        }
        if (inventoryCount) inventoryCount.textContent = `${count} of ${inventoryRows.length} screens`;
        if (inventoryEmpty) inventoryEmpty.hidden = count > 0;
    }
    inventorySearch?.addEventListener('input', filterInventory);
    inventoryModule?.addEventListener('change', filterInventory);
    document.querySelector('[data-s09-inventory-clear]')?.addEventListener('click', () => {
        if (inventorySearch) inventorySearch.value = '';
        if (inventoryModule) inventoryModule.value = 'all';
        filterInventory();
        inventorySearch?.focus();
    });
    const checks = Array.from(document.querySelectorAll('[data-s09-check]'));
    const progress = document.querySelector('[data-s09-check-progress]');
    function updateProgress() {
        if (progress) progress.textContent = `${checks.filter(item => item.checked).length} / ${checks.length} reviewed (not saved)`;
    }
    for (const checkbox of checks) checkbox.addEventListener('change', updateProgress);
    updateProgress();
});
