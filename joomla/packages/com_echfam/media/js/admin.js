(() => {
  document.querySelectorAll('[data-echfam-confirm]').forEach((button) => {
    button.addEventListener('click', (event) => {
      const matching = document.getElementById('echfam-matching');
      const count = matching && matching.checked
        ? document.getElementById('echfam-list').dataset.total
        : document.querySelectorAll('input[name="ids[]"]:checked').length;
      if (!window.confirm(`${button.dataset.echfamConfirm} (${count})`)) event.preventDefault();
    });
  });
  const all = document.getElementById('echfam-all');
  if (all) all.addEventListener('change', () => document.querySelectorAll('input[name="ids[]"]').forEach((box) => { box.checked = all.checked; }));
  const start = document.getElementById('echfam-scan');
  if (!start) return;
  start.addEventListener('click', async () => {
    const options = Joomla.getOptions('com_echfam');
    const status = document.getElementById('echfam-status');
    start.disabled = true;
    let last = 0;
    let count = 0;
    try {
      for (;;) {
        const body = new URLSearchParams({ last, [Joomla.getOptions('csrf.token')]: 1 });
        const response = await fetch(options.url, { method: 'POST', body });
        const json = await response.json();
        if (!json.success) throw new Error(json.message);
        last = json.data.last;
        count += json.data.done;
        status.textContent = options.checked.replace('%d', count);
        if (json.data.finished) break;
      }
      window.location.reload();
    } catch (e) {
      status.textContent = `${options.error} ${e.message}`;
      start.disabled = false;
    }
  });
})();
