'use strict';
(() => {
  const prompt = document.getElementById('creative-prompt');
  if (!prompt) return;
  document.querySelectorAll('.creative-starters [data-prompt]').forEach(button => {
    button.addEventListener('click', () => {
      const current = prompt.value.trim();
      // Never discard an existing brief: append the chosen starting point.
      const next = current ? current + '\n\n' + button.dataset.prompt : button.dataset.prompt;
      if (next.length > prompt.maxLength) return;
      prompt.value = next;
      prompt.focus();
      prompt.setSelectionRange(prompt.value.length, prompt.value.length);
    });
  });
})();

document.querySelectorAll('.reference-drop').forEach(zone => {
  const input = zone.querySelector('[data-reference-file]');
  const name = zone.querySelector('[data-reference-name]');
  const select = zone.closest('.production-reference').querySelector('select');
  const update = () => {
    const file = input.files[0];
    name.textContent = file ? file.name : 'Hasta 50 MB, sujeto al límite del servidor';
    if (file) select.value = '0';
  };
  input.addEventListener('change', update);
  select.addEventListener('change', () => { if (select.value !== '0') { input.value = ''; update(); } });
  zone.addEventListener('dragover', e => { e.preventDefault(); zone.classList.add('is-dragging'); });
  zone.addEventListener('dragleave', () => zone.classList.remove('is-dragging'));
  zone.addEventListener('drop', e => {
    e.preventDefault(); zone.classList.remove('is-dragging');
    const files = e.dataTransfer.files;
    if (files.length !== 1) { name.textContent = 'Selecciona una sola imagen por pieza.'; return; }
    try { input.files = files; update(); } catch { name.textContent = 'Usa el selector de archivos de tu navegador.'; }
  });
});
