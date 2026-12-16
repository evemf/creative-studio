// Live status of a direct-production order: polls while something is still being produced,
// reloads once a deliverable changes state so results, QA and actions appear.
(() => {
  const section = document.querySelector('[data-order]');
  if (!section) return;
  const open = new Set(['producing']);
  const busy = new Set(['pending', 'waiting']);
  const seen = new Map([...section.querySelectorAll('[data-item]')].map(el => [el.dataset.item, el.className]));
  let delay = 3000;
  const tick = async () => {
    try {
      const r = await fetch('production-status.php?order=' + encodeURIComponent(section.dataset.order), { method:'POST', body:new URLSearchParams({advance:'1',csrf:section.dataset.csrf||''}), credentials: 'same-origin', headers: { Accept: 'application/json' } });
      if (!r.ok) return;
      const data = await r.json();
      const changed = data.items.some(i => !(seen.get(String(i.id)) || '').includes('status-' + i.status));
      if (changed) { location.reload(); return; }
      if (!open.has(data.status) && !data.items.some(i => busy.has(i.status))) return;
      delay = Math.min(delay * 1.3, 15000);
      setTimeout(tick, delay);
    } catch { setTimeout(tick, 15000); }
  };
  if (open.has(section.dataset.status)) setTimeout(tick, 1500);
})();
