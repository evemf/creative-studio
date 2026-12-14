'use strict';
(() => {
  const status = document.getElementById('runpod-live-status');
  if (!status) return;
  let busy = false;
  let last = '';
  async function refresh() {
    if (busy || document.hidden) return;
    busy = true;
    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), 35000);
    try {
      const response = await fetch('spend.php?live=runpod', { credentials: 'same-origin', cache: 'no-store', signal: controller.signal });
      if (!response.ok) throw new Error('HTTP ' + response.status);
      const data = await response.json();
      for (const el of document.querySelectorAll('[data-runpod-live]')) {
        const value = data[el.dataset.runpodLive];
        el.textContent = typeof value === 'string' ? value : '—';
      }
      last = data.at;
      status.textContent = (data.provider_available ? 'Datos del proveedor y del registro: ' : 'Proveedor no disponible; registro interno actualizado: ') + last + (data.stopped ? ' · Parada de emergencia activa' : '') + '. No es una factura definitiva.';
    } catch (e) {
      status.textContent = 'Actualización no disponible. Las cifras mostradas pueden estar desactualizadas.' + (last ? ' Última consulta: ' + last : '');
    } finally { clearTimeout(timeout); busy = false; }
  }
  document.getElementById("runpod-refresh")?.addEventListener("click", refresh);
  setInterval(refresh, 45000);
  document.addEventListener('visibilitychange', refresh);
})();
