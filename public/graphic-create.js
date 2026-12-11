/* Estudio gráfico: brief form helpers and live status of image generation. */
(() => {
  'use strict';
  const brand = document.getElementById('gx-brand');
  const photos = document.getElementById('gx-photos');
  const form = document.getElementById('gx-form');
  if (brand && photos) {
    const filter = () => { for (const l of photos.querySelectorAll('label[data-brand]')) { const own = l.dataset.brand === brand.value; l.hidden = !own; if (!own) l.querySelector('input').checked = false; } };
    brand.addEventListener('change', filter); filter();
    photos.addEventListener('change', e => { const on = photos.querySelectorAll('input:checked'); if (on.length > 4) { e.target.checked = false; alert('Hasta 4 fotos de referencia'); } });
  }
  if (form) {
    const sync = () => {
      const network=form.querySelector('[name=platform]')?.value;
      const allowed=network==='tiktok'?['story','vertical_carousel']:network==='linkedin'?['portrait','square','carousel']:['portrait','square','carousel','story'];
      const options=[...form.querySelectorAll('[data-format-option]')];
      const current=form.querySelector('[name=format]:checked');
      for(const label of options){const input=label.querySelector('input');label.hidden=!allowed.includes(input.value);input.disabled=label.hidden;}
      if(current?.disabled){const equivalent=current.value.includes('carousel')?(network==='tiktok'?'vertical_carousel':'carousel'):(network==='tiktok'?'story':'portrait');const next=options.find(l=>l.dataset.formatOption===equivalent&&!l.hidden)||options.find(l=>!l.hidden);if(next)next.querySelector('input').checked=true;}
      const story=options.find(l=>l.dataset.formatOption==='story')?.querySelector('span');if(story)story.lastChild.textContent=network==='tiktok'?' Foto vertical 9:16':' Story 9:16';
      const piece = form.querySelector('[name=piece]:checked')?.value, fmt = form.querySelector('[name=format]:checked')?.value;
      for (const el of form.querySelectorAll('[data-piece]')) { const keys = el.dataset.piece.split(' '); el.hidden = !(keys.includes(piece) || keys.includes(fmt)); }
    };
    form.addEventListener('change', sync); sync();
    form.addEventListener('submit', () => { const b = form.querySelector('button[type=submit]'); b.disabled = true; b.textContent = 'Diseñando propuestas…'; });
  }
  for (const s of document.querySelectorAll('[data-c]')) s.style.background = s.dataset.c;
  for (const f of document.querySelectorAll('.gx-actions')) f.addEventListener('submit', e => { const b = e.submitter; if (b) { setTimeout(() => { b.disabled = true; }, 0); b.textContent = b.value === 'publish' ? 'Exportando…' : 'Abriendo…'; } });

  const gallery = document.querySelector('.gx-gallery');
  if (!gallery) return;
  const boxes = [...gallery.querySelectorAll('.gx-jobs')];
  const jobs = boxes.flatMap(b => JSON.parse(b.dataset.jobs || '[]'));
  if (!jobs.length) return;
  const labels = { queued: 'En cola', running: 'Generando', completed: 'Lista', failed: 'No se pudo generar' };
  let tries = 0;
  async function poll() {
    tries++;
    try {
      const r = await fetch(`graphic-status.php?brief=${gallery.dataset.brief}&jobs=${jobs.join(',')}&advance=1`, { credentials: 'same-origin' });
      const d = await r.json();
      for (const box of boxes) {
        const mine = JSON.parse(box.dataset.jobs || '[]');
        const items = d.jobs.filter(j => mine.includes(j.id));
        box.replaceChildren(...items.map(j => { const p = document.createElement('p'); p.className = 'gx-job ' + j.status; p.textContent = `Imagen · ${labels[j.status] || j.status} · ${j.engine}` + (j.error ? ` — ${j.error}` : ''); return p; }));
      }
      for (const card of gallery.querySelectorAll('.gx-card')) {
        const rev = d.revisions[card.dataset.proposal];
        if (rev && String(rev) !== card.dataset.revision) { card.dataset.revision = rev; for (const img of card.querySelectorAll('.gx-preview img')) img.src = img.src.replace(/r=\d+/, 'r=' + rev); }
      }
      if (d.jobs.some(j => j.status === 'queued' || j.status === 'running') && tries < 200) setTimeout(poll, 2500);
    } catch { if (tries < 200) setTimeout(poll, 5000); }
  }
  poll();
})();
