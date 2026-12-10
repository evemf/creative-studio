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
