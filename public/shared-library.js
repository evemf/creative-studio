// Shared library: multi-select toolbar and confirmations. Works without JavaScript for single actions.
(() => {
  const bulk = document.getElementById('lib-bulk');
  if (!bulk) return;
  const boxes = () => [...document.querySelectorAll('input[form="lib-bulk"][name="assets[]"]')];
  const count = bulk.querySelector('[data-lib-count]');
  const sync = () => {
    const n = boxes().filter(b => b.checked).length;
    bulk.hidden = n === 0;
    count.textContent = n === 1 ? '1 seleccionado' : n + ' seleccionados';
    boxes().forEach(b => b.closest('.lib-card')?.classList.toggle('is-selected', b.checked));
  };
  document.addEventListener('change', e => { if (e.target.matches('input[form="lib-bulk"]')) sync(); });
  bulk.querySelector('[data-lib-clear]')?.addEventListener('click', () => { boxes().forEach(b => { b.checked = false; }); sync(); });
  bulk.addEventListener('submit', e => {
    const msg = e.submitter?.dataset.confirm;
    if (msg && !window.confirm(msg)) e.preventDefault();
  });
  sync();
})();
