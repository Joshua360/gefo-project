/* S08 synthetic user-register filtering only: no network or persistence. */
document.addEventListener('DOMContentLoaded', () => {
  const search = document.querySelector('[data-s78-user-search]');
  const status = document.querySelector('[data-s78-user-status]');
  const rows = Array.from(document.querySelectorAll('[data-s78-user-row]'));
  const count = document.querySelector('[data-s78-count]');
  if (!search || !status || !rows.length) return;
  const update = () => {
    const q = search.value.trim().toLocaleLowerCase();
    const state = status.value;
    let visible = 0;
    rows.forEach((row) => {
      const show = (!q || row.textContent.toLocaleLowerCase().includes(q)) &&
        (state === 'all' || row.dataset.s78Status === state);
      row.hidden = !show;
      if (show) visible += 1;
    });
    if (count) count.textContent = `Showing ${visible} of ${rows.length} synthetic user records`;
  };
  search.addEventListener('input', update);
  status.addEventListener('change', update);
});
