/* Functional client-side filtering of clearly labelled demonstration tables.
   No HTTP requests, no writes, and no persistence. */
document.addEventListener('DOMContentLoaded', () => {
    for (const grid of document.querySelectorAll('[data-exp-grid]')) {
        const search = grid.querySelector('[data-exp-query]');
        const filter = grid.querySelector('[data-exp-filter]');
        const clear = grid.querySelector('[data-exp-clear]');
        const count = grid.querySelector('[data-exp-count]');
        const empty = grid.querySelector('[data-exp-empty]');
        const rows = Array.from(grid.querySelectorAll('tbody tr[data-exp-item]'));
        const refresh = () => {
            const q = (search?.value || '').trim().toLocaleLowerCase();
            const status = filter?.value || '';
            let visible = 0;
            for (const row of rows) {
                const matchesText = !q || (row.textContent || '').toLocaleLowerCase().includes(q);
                const matchesStatus = !status || row.dataset.expStatus === status;
                row.hidden = !(matchesText && matchesStatus);
                if (!row.hidden) visible++;
            }
            if (count) count.textContent = `${visible} of ${rows.length} demonstration records`;
            if (empty) empty.hidden = visible !== 0;
        };
        search?.addEventListener('input', refresh);
        filter?.addEventListener('change', refresh);
        clear?.addEventListener('click', () => {
            if (search) search.value = '';
            if (filter) filter.value = '';
            refresh();
            search?.focus();
        });
    }
});
