/* Image lab: choose operation, pick images, paint a mask, run and follow the job. */
(() => {
  'use strict';
  const D = JSON.parse(document.getElementById('lab-data').textContent);
  const form = document.getElementById('lab-form'), brand = document.getElementById('lab-brand'), grid = document.getElementById('lab-images');
  const out = document.getElementById('lab-out'), route = document.getElementById('lab-route');
  const canvas = document.getElementById('lab-canvas'), ctx = canvas.getContext('2d');
  let photo = null, painting = false, painted = false;
  const op = () => form.querySelector('[name=operation]:checked').value;
  const picked = () => [...grid.querySelectorAll('input:checked')].map(i => +i.value);
  function sync() {
    const o = op();
    for (const el of form.querySelectorAll('[data-ops]')) el.hidden = !el.dataset.ops.split(' ').includes(o);
    const r = D.routes[o];
    route.textContent = r.ok ? `Motor elegido: ${r.engine} · ${r.model} · ${r.license}` : r.why;
    route.className = 'gx-job ' + (r.ok ? 'completed' : 'failed');
    document.getElementById('lab-run').disabled = !r.ok;
    document.getElementById('lab-pick-legend').textContent = o === 'reference' ? 'Fotos de referencia (hasta 4)' : 'Imagen de la biblioteca';
    if (o !== 'reference') { const p = picked(); if (p.length > 1) for (const i of grid.querySelectorAll('input:checked')) if (+i.value !== p[0]) i.checked = false; }
    loadMask();
  }
  function filter() { for (const l of grid.querySelectorAll('label')) { l.hidden = l.dataset.brand !== brand.value; if (l.hidden) l.querySelector('input').checked = false; } }
  grid.addEventListener('change', e => { if (op() !== 'reference' && e.target.checked) for (const i of grid.querySelectorAll('input:checked')) if (i !== e.target) i.checked = false; if (op() === 'reference' && picked().length > 4) e.target.checked = false; loadMask(); });
  function loadMask() {
    if (op() !== 'inpaint') return;
    const id = picked()[0]; if (!id) return;
    photo = new Image(); photo.onload = () => { canvas.width = photo.naturalWidth; canvas.height = photo.naturalHeight; ctx.drawImage(photo, 0, 0); painted = false; }; photo.src = 'resources.php?file=' + id;
  }
  const pos = e => { const r = canvas.getBoundingClientRect(); return [(e.clientX - r.left) * canvas.width / r.width, (e.clientY - r.top) * canvas.height / r.height]; };
  const mask = document.createElement('canvas'), mctx = mask.getContext('2d');
  function dab(e) { const [x, y] = pos(e), r = +document.getElementById('lab-brush').value * canvas.width / 1000; if (mask.width !== canvas.width) { mask.width = canvas.width; mask.height = canvas.height; mctx.fillStyle = '#000'; mctx.fillRect(0, 0, mask.width, mask.height); }
    mctx.fillStyle = '#fff'; mctx.beginPath(); mctx.arc(x, y, r, 0, 7); mctx.fill(); ctx.fillStyle = 'rgba(255,60,90,.45)'; ctx.beginPath(); ctx.arc(x, y, r, 0, 7); ctx.fill(); painted = true; }
  canvas.addEventListener('pointerdown', e => { painting = true; canvas.setPointerCapture(e.pointerId); dab(e); });
  canvas.addEventListener('pointermove', e => { if (painting) dab(e); });
  canvas.addEventListener('pointerup', () => { painting = false; });
  document.getElementById('lab-clear').onclick = () => { mask.width = 0; loadMask(); };
  form.addEventListener('change', e => { if (e.target.name === 'operation') sync(); if (e.target === brand) filter(); });
  form.addEventListener('submit', async e => {
    e.preventDefault();
    const o = op(), fd = new FormData(), selectedBrand=brand.value;
    fd.append('csrf', D.csrf); fd.append('brand', brand.value); fd.append('operation', o);
    fd.append('prompt', form.prompt.value); if(o==='generate')fd.append('brand_scene',form.brand_scene.value); fd.append('format', form.format.value); fd.append('scale', form.scale.value); fd.append('nonce', String(Date.now()));
    const ids = picked();
    if (o === 'reference') ids.forEach(i => fd.append('references[]', i)); else if (ids[0]) fd.append('source', ids[0]);
    if (o === 'inpaint') { if (!painted) { out.textContent = 'Pinta primero la zona que quieres cambiar.'; return; } fd.append('mask', mask.toDataURL('image/png')); }
    const btn = document.getElementById('lab-run'); btn.disabled = true; out.textContent = 'Enviando…';
    try {
      const r = await fetch('image-job.php', { method: 'POST', body: fd, credentials: 'same-origin' }); const d = await r.json();
      if (!r.ok) throw new Error(d.error);
      follow(d.job, ids[0],selectedBrand);
    } catch (err) { out.textContent = err.message; btn.disabled = false; }
  });
  async function follow(job, source,selectedBrand) {
    const btn = document.getElementById('lab-run');
    out.textContent = `${job.label} · ${job.engine} · ${{ queued: 'en cola', running: 'procesando', completed: 'lista', failed: 'error' }[job.status] || job.status}${job.error ? ' — ' + job.error : ''}`;
    if (job.status === 'completed') {
      const pair = document.createElement('div'); pair.className = 'lab-pair';
      const fig = (src, cap) => { const f = document.createElement('figure'), i = document.createElement('img'), c = document.createElement('figcaption'); i.src = src; i.alt = cap; c.textContent = cap; f.append(i, c); return f; };
      if (source) pair.append(fig('resources.php?file=' + source, 'Original'));
      pair.append(fig('resources.php?file=' + job.resource, `Resultado · ${job.model} (guardado en la biblioteca)`));
      const dl = document.createElement('a'); dl.href = 'resources.php?download=1&file=' + job.resource; dl.className = 'gx-btn ghost'; dl.textContent = 'Descargar';
      const reelForm=document.createElement('form');reelForm.method='post';reelForm.action='reel.php';for(const [name,value] of Object.entries({csrf:D.csrf,brand:selectedBrand,resource:job.resource,title:'Escena IA #'+job.id,aspect:'9:16'})){const input=document.createElement('input');input.type='hidden';input.name=name;input.value=value;reelForm.append(input);}const edit=document.createElement('button');edit.textContent='Abrir en vídeo y animar';reelForm.append(edit);const design=document.createElement('a');design.className='gx-btn ghost';design.href='graphic-create.php?'+new URLSearchParams({brand:selectedBrand,photo:String(job.resource)});design.textContent='Usar imagen en un diseño';out.replaceChildren(pair, dl,design,reelForm); btn.disabled = false; return;
    }
    if (job.status === 'failed') { btn.disabled = false; return; }
    setTimeout(async () => { try { const r = await fetch(`image-job.php?id=${job.id}&advance=1`, { credentials: 'same-origin' }); const d = await r.json(); follow(d.job || job, source,selectedBrand); } catch { follow(job, source,selectedBrand); } }, 2000);
  }
  filter(); sync();
})();
