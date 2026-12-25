/* Creative Studio · Design Studio
 * Canvas editor for posts, carousels, stories and covers. The same renderer
 * draws the editor, thumbnails, template previews and exports.
 */
(() => {
'use strict';
const D = JSON.parse(document.getElementById('design-data').textContent);
const $ = id => document.getElementById(id);
const FONTS = D.fonts, KIT = D.kit, DIMS = D.formats;
const EL=D.editorLabels||{};let collageMode=false;const collageSelection=new Map();
const FX = window.DesignEffects;
const canvas = $('art'), ctx = canvas.getContext('2d');
const imgs = new Map();
let doc = D.document || { format: 'story', pages: [blankPage()] };
let rev = D.revision, page = 0, sel = -1, undo = [], redo = [], drag = null, guides = [], dirty = false, saving = false;
let preview = false, phone = true, safe = true, quick = null;
// Self-hosted typefaces (public/fonts/fonts.css): canvas only uses a face once it is loaded.
const fontsReady = document.fonts ? Promise.all(Object.keys(FONTS).flatMap(k => [400, 600, 800].map(w => document.fonts.load(`${w} 40px "S-${k}"`).catch(() => null)))) : Promise.resolve();

// ---------- model
function blankPage() { return { background: KIT.colors[2] || '#f4efe5', background2: '', layers: [] }; }
const P = () => doc.pages[page];
const L = () => P().layers[sel];
const dims = () => DIMS[doc.format];
const clone = o => JSON.parse(JSON.stringify(o));
const status = t => { $('status').textContent = t; };
function make(type, extra = {}) {
  const [W] = dims();
  return { type, x: Math.round(W * 0.1), y: 120, w: Math.round(W * 0.8), h: 220, rotation: 0, opacity: 1, color: KIT.colors[0] || '#233c35', size: 72,
    text: '', font: KIT.body_font || 'modern', align: 'left', weight: 600, italic: false, uppercase: false, lineHeight: 1.2, letterSpacing: 0,
    bg: '', stroke: '', strokeWidth: 0, shadow: false, radius: 0, asset: 0, resource: 0, fit: 'cover', focusX: 0.5, focusY: 0.5, flipX: false, flipY: false,
    brightness: 1, contrast: 1, saturate: 1, grayscale: 0, blur: 0, sticker: 'link', locked: false, hidden: false, name: '',
    fade: '', mask: '', texture: '', blend: '', duoDark: '', duoLight: '', depth: 0, highlight: '', highlightColor: '', highlightStyle: '', ...extra };
}
function normalize(d) { d.pages.forEach(p => { p.background2 ??= ''; p.layers = p.layers.map(l => make(l.type, l)); }); return d; }
doc = normalize(doc);
function remember() { undo.push(JSON.stringify(doc)); if (undo.length > 80) undo.shift(); redo = []; markDirty(); }
function markDirty() { dirty = true; status('Cambios sin guardar'); scheduleSave(); }

// ---------- images
function srcFor(l) { return l.resource ? 'resources.php?file=' + l.resource : 'assets.php?id=' + l.asset; }
function image(l) {
  const key = srcFor(l);
  if (!imgs.has(key)) { const i = new Image(); i.onload = () => { draw(); renderThumbs(); }; i.onerror = () => status('No se pudo cargar una imagen'); i.src = key; imgs.set(key, i); }
  return imgs.get(key);
}
const loaded = i => i.complete && i.naturalWidth > 0;

// ---------- rendering
function rr(c, x, y, w, h, r) { r = Math.max(0, Math.min(r, w / 2, h / 2)); c.beginPath(); c.moveTo(x + r, y); c.arcTo(x + w, y, x + w, y + h, r); c.arcTo(x + w, y + h, x, y + h, r); c.arcTo(x, y + h, x, y, r); c.arcTo(x, y, x + w, y, r); c.closePath(); }
function fontOf(l, size = l.size) { return `${l.italic ? 'italic ' : ''}${l.weight} ${size}px ${(FONTS[l.font] || FONTS.modern).stack}`; }
function wrapLines(c, text, max) {
  const out = [];
  for (const para of text.split('\n')) {
    let line = '';
    for (const word of para.split(' ')) { const test = line ? line + ' ' + word : word; if (line && c.measureText(test).width > max) { out.push(line); line = word; } else line = test; }
    out.push(line);
  }
  return out;
}
function drawText(c, l, x, y) {
  const text = l.uppercase ? l.text.toUpperCase() : l.text;
  c.font = fontOf(l); c.textBaseline = 'top'; c.textAlign = l.align;
  if ('letterSpacing' in c) c.letterSpacing = l.letterSpacing + 'px';
  const lines = wrapLines(c, text, l.w), lh = l.size * l.lineHeight;
  const tx = l.align === 'center' ? x + l.w / 2 : l.align === 'right' ? x + l.w : x;
  if (l.bg) {
    const pad = l.size * 0.35, widths = lines.map(s => c.measureText(s).width), wmax = Math.min(l.w, Math.max(...widths, 1));
    const bx = l.align === 'center' ? x + (l.w - wmax) / 2 : l.align === 'right' ? x + l.w - wmax : x;
    c.save(); c.fillStyle = l.bg; rr(c, bx - pad, y - pad * 0.6, wmax + pad * 2, lines.length * lh + pad * 1.2, l.radius || pad * 0.8); c.fill(); c.restore();
  }
  if (l.shadow) { c.shadowColor = 'rgba(0,0,0,.45)'; c.shadowBlur = l.size * 0.25; c.shadowOffsetY = l.size * 0.06; }
  const parts = l.highlight ? FX.highlightSegments(lines, l.uppercase ? l.highlight.toUpperCase() : l.highlight) : null;
  lines.forEach((s, i) => {
    const yy = y + i * lh;
    if (l.stroke && l.strokeWidth) { c.save(); c.shadowColor = 'transparent'; c.lineJoin = 'round'; c.strokeStyle = l.stroke; c.lineWidth = l.strokeWidth; c.strokeText(s, tx, yy); c.restore(); }
    const width = parts ? c.measureText(s).width : 0, left = l.align === 'center' ? tx - width / 2 : l.align === 'right' ? tx - width : tx;
    if (!parts || !FX.paintHighlight(c, l, s, parts[i], left, yy)) c.fillText(s, tx, yy);
  });
  if ('letterSpacing' in c) c.letterSpacing = '0px';
  return lines.length * lh;
}
const STICKER = { link: ['🔗', 'Enlace'], question: ['❓', 'Hazme una pregunta'], poll: ['📊', '¿Qué prefieres?'], countdown: ['⏳', 'Cuenta atrás'], mention: ['@', 'tumarca'], hashtag: ['#', 'hashtag'], location: ['📍', 'Barcelona'] };
function drawSticker(c, l, x, y) {
  const [icon, def] = STICKER[l.sticker] || STICKER.link, text = l.text || def, s = Math.min(l.h, l.w) ;
  c.save(); c.shadowColor = 'rgba(0,0,0,.18)'; c.shadowBlur = 24; c.fillStyle = '#ffffff'; rr(c, x, y, l.w, l.h, 28); c.fill(); c.restore();
  c.fillStyle = l.color; c.textBaseline = 'middle';
  if (l.sticker === 'question' || l.sticker === 'poll' || l.sticker === 'countdown') {
    const head = l.h * (l.sticker === 'poll' ? 0.38 : 0.45);
    c.save(); rr(c, x, y, l.w, head, 28); c.clip(); c.fillRect(x, y, l.w, head); c.restore();
    c.fillStyle = '#ffffff'; c.font = `700 ${head * 0.36}px ${FONTS.modern.stack}`; c.textAlign = 'center'; c.fillText(text, x + l.w / 2, y + head / 2, l.w - 40);
    c.fillStyle = '#8a8a8a'; c.font = `500 ${head * 0.3}px ${FONTS.modern.stack}`;
    if (l.sticker === 'question') c.fillText('Escribe algo…', x + l.w / 2, y + head + (l.h - head) / 2);
    if (l.sticker === 'countdown') { c.fillStyle = '#222'; c.font = `800 ${(l.h - head) * 0.42}px ${FONTS.modern.stack}`; c.fillText('00 : 00 : 00', x + l.w / 2, y + head + (l.h - head) / 2); }
    if (l.sticker === 'poll') { const bh = (l.h - head) * 0.32; ['SÍ', 'NO'].forEach((o, i) => { const by = y + head + (l.h - head) * (0.12 + i * 0.46); c.fillStyle = '#f0f0f0'; rr(c, x + 24, by, l.w - 48, bh, bh / 2); c.fill(); c.fillStyle = l.color; c.font = `800 ${bh * 0.5}px ${FONTS.modern.stack}`; c.fillText(o, x + l.w / 2, by + bh / 2); }); }
  } else {
    c.font = `800 ${s * 0.42}px ${FONTS.modern.stack}`; c.textAlign = 'center';
    c.fillText(`${icon} ${l.sticker === 'mention' ? '@' : l.sticker === 'hashtag' ? '#' : ''}${text.replace(/^[@#]/, '').toUpperCase()}`, x + l.w / 2, y + l.h / 2, l.w - 32);
  }
}
function drawLayer(c, l, editing) {
  if (l.hidden && !editing) return;
  c.save();
  c.translate(l.x + l.w / 2, l.y + l.h / 2); c.rotate(l.rotation * Math.PI / 180);
  c.globalAlpha = l.opacity * (l.hidden ? 0.25 : 1);
  const x = -l.w / 2, y = -l.h / 2;
  if (l.blend) c.globalCompositeOperation = l.blend;
  if (l.depth > 0 && ['image', 'rect', 'circle'].includes(l.type)) FX.paintDepth(c, l);
  if (l.type === 'rect' || l.type === 'line') {
    if (l.texture) FX.paintTexture(c, l, x, y);
    else if (l.fade) FX.paintFade(c, l, x, y);
    else { if (l.mask) FX.tracePath(c, l.mask, x, y, l.w, l.h); else rr(c, x, y, l.w, l.h, l.radius); c.fillStyle = l.color; c.fill(); if (!l.mask && l.stroke && l.strokeWidth) { c.strokeStyle = l.stroke; c.lineWidth = l.strokeWidth; c.stroke(); } }
  }
  if (l.type === 'circle') { c.beginPath(); c.ellipse(0, 0, l.w / 2, l.h / 2, 0, 0, Math.PI * 2); c.fillStyle = l.color; c.fill(); if (l.stroke && l.strokeWidth) { c.strokeStyle = l.stroke; c.lineWidth = l.strokeWidth; c.stroke(); } }
  if (l.type === 'image') {
    const im = image(l);
    c.save(); if (l.mask) FX.tracePath(c, l.mask, x, y, l.w, l.h); else rr(c, x, y, l.w, l.h, l.radius); c.clip();
    if (loaded(im)) {
      const iw = im.naturalWidth, ih = im.naturalHeight, sc = l.fit === 'contain' ? Math.min(l.w / iw, l.h / ih) : Math.max(l.w / iw, l.h / ih), dw = iw * sc, dh = ih * sc;
      c.filter = l.duoDark ? `blur(${l.blur}px)` : `brightness(${l.brightness}) contrast(${l.contrast}) saturate(${l.saturate}) grayscale(${l.grayscale}) blur(${l.blur}px)`;
      if (l.flipX || l.flipY) c.scale(l.flipX ? -1 : 1, l.flipY ? -1 : 1);
      c.drawImage(l.duoDark ? FX.duotone(im, l) : im, x + (l.w - dw) * l.focusX, y + (l.h - dh) * l.focusY, dw, dh);
      c.filter = 'none';
    } else { c.fillStyle = '#ddd'; c.fillRect(x, y, l.w, l.h); }
    c.restore();
    if (l.stroke && l.strokeWidth) { if (l.mask) FX.tracePath(c, l.mask, x, y, l.w, l.h); else rr(c, x, y, l.w, l.h, l.radius); c.strokeStyle = l.stroke; c.lineWidth = l.strokeWidth; c.stroke(); }
  }
  if (l.type === 'text') {
    c.fillStyle = l.color;
    const needed = drawText(c, l, x, y);
    // Text boxes grow to fit their content while editing, so text never spills over other elements unnoticed.
    if (editing && needed > l.h + 1 && needed < 4000) { const grow = Math.ceil(needed - l.h); l.h += grow; l.y -= 0; }
  }
  if (l.type === 'sticker') drawSticker(c, l, x, y);
  c.restore();
}
function paintBackground(c, pg, W, H) {
  if (pg.background2) { const g = c.createLinearGradient(0, 0, 0, H); g.addColorStop(0, pg.background); g.addColorStop(1, pg.background2); c.fillStyle = g; } else c.fillStyle = pg.background;
  c.fillRect(0, 0, W, H);
}
function render(out, pg, editing, size = dims()) {
  const [W, H] = size, c = out.getContext('2d');
  if (out.width !== W || out.height !== H) { out.width = W; out.height = H; }
  paintBackground(c, pg, W, H);
  pg.layers.forEach(l => drawLayer(c, l, editing));
}
function draw() {
  render(canvas, P(), !preview);
  if (preview) return;
  const l = L();
  if (l) {
    ctx.save(); ctx.translate(l.x + l.w / 2, l.y + l.h / 2); ctx.rotate(l.rotation * Math.PI / 180);
    ctx.strokeStyle = l.locked ? '#999' : '#e99a32'; ctx.lineWidth = 4; ctx.setLineDash(l.locked ? [12, 10] : []); ctx.strokeRect(-l.w / 2, -l.h / 2, l.w, l.h); ctx.setLineDash([]);
    if (!l.locked) for (const [hx, hy] of corners(l, true)) { ctx.fillStyle = '#fff'; ctx.fillRect(hx - 12, hy - 12, 24, 24); ctx.strokeRect(hx - 12, hy - 12, 24, 24); }
    ctx.restore();
  }
  ctx.save(); ctx.strokeStyle = '#ff2fa3'; ctx.lineWidth = 3; ctx.setLineDash([14, 10]);
  for (const g of guides) { ctx.beginPath(); if (g.x !== undefined) { ctx.moveTo(g.x, 0); ctx.lineTo(g.x, dims()[1]); } else { ctx.moveTo(0, g.y); ctx.lineTo(dims()[0], g.y); } ctx.stroke(); }
  ctx.restore();
}
function corners(l, local) { const hw = l.w / 2, hh = l.h / 2; const pts = [[-hw, -hh], [hw, -hh], [hw, hh], [-hw, hh]]; return local ? pts : pts.map(([px, py]) => toWorld(l, px, py)); }
function toWorld(l, px, py) { const a = l.rotation * Math.PI / 180; return [l.x + l.w / 2 + px * Math.cos(a) - py * Math.sin(a), l.y + l.h / 2 + px * Math.sin(a) + py * Math.cos(a)]; }
function toLocal(l, wx, wy) { const a = -l.rotation * Math.PI / 180, dx = wx - l.x - l.w / 2, dy = wy - l.y - l.h / 2; return [dx * Math.cos(a) - dy * Math.sin(a), dx * Math.sin(a) + dy * Math.cos(a)]; }

// ---------- UI refresh
function refresh() { fitPhone(); draw(); renderInspector(); renderQuickEdit(); renderThumbs(); $('page').textContent = `${page + 1} / ${doc.pages.length}`; $('format').value = doc.format; $('background').value = P().background; $('background2').value = P().background2 || P().background; $('gradient').checked = !!P().background2; }
function renderThumbs() {
  const box = $('page-thumbs'); box.replaceChildren();
  doc.pages.forEach((pg, i) => {
    const full = document.createElement('canvas'); render(full, pg, false);
    const mini = document.createElement('canvas'); mini.width = 52; mini.height = Math.round(52 * full.height / full.width); mini.getContext('2d').drawImage(full, 0, 0, mini.width, mini.height);
    const b = document.createElement('button'); b.className = i === page ? 'active' : ''; b.append(mini); b.setAttribute('aria-label', 'Página ' + (i + 1));
    b.onclick = () => { page = i; sel = -1; refresh(); }; box.append(b);
  });
}

// ---------- inspector
function h(tag, props = {}, ...kids) { const e = Object.assign(document.createElement(tag), props); kids.forEach(k => k != null && e.append(k)); return e; }
function labeled(text, input, wide) { return h('label', { className: wide ? 'wide' : '' }, text, input); }
function numberInput(key, min, max, step = 1) {
  const i = h('input', { type: 'number', min, max, step, value: Math.round(L()[key] * 100) / 100 });
  i.onchange = () => { const v = Number(i.value); if (!Number.isFinite(v)) return; remember(); L()[key] = Math.max(min, Math.min(max, v)); refresh(); };
  return i;
}
function range(key, min, max, step) {
  const i = h('input', { type: 'range', min, max, step, value: L()[key] }); let before = null;
  i.onpointerdown = i.onfocus = () => { before ??= JSON.stringify(doc); };
  i.oninput = () => { L()[key] = Number(i.value); draw(); };
  i.onchange = () => { if (before) { undo.push(before); redo = []; before = null; markDirty(); } renderThumbs(); };
  return i;
}
function choice(key, options) { const s = h('select'); for (const [v, t] of options) s.append(h('option', { value: v, textContent: t })); s.value = String(L()[key]); s.onchange = () => { remember(); const n = Number(s.value); L()[key] = Number.isNaN(n) || typeof L()[key] === 'string' ? s.value : n; refresh(); }; return s; }
function toggle(key, label) { const b = h('button', { type: 'button', textContent: label, className: 'toggle' + (L()[key] ? ' on' : '') }); b.setAttribute('aria-pressed', String(!!L()[key])); b.onclick = () => { remember(); L()[key] = !L()[key]; refresh(); }; return b; }
function colorRow(key, allowNone) {
  const wrap = h('div', { className: 'swatches' });
  if (allowNone) { const n = h('button', { type: 'button', className: 'swatch none' + (!L()[key] ? ' on' : ''), title: 'Sin color' }); n.onclick = () => { remember(); L()[key] = ''; refresh(); }; wrap.append(n); }
  for (const c of [...new Set([...KIT.colors, '#ffffff', '#000000', '#f8f6e8', '#f4d45a', '#f3a5ab', '#99d8ef', '#a8e0b5', '#123d30'])]) { const b = h('button', { type: 'button', className: 'swatch' + (L()[key] === c ? ' on' : ''), title: c }); b.style.background = c; b.onclick = () => { remember(); L()[key] = c; refresh(); }; wrap.append(b); }
  const custom = h('input', { type: 'color', value: L()[key] || '#ffffff', title: 'Otro color' }); custom.onchange = () => { remember(); L()[key] = custom.value; refresh(); }; wrap.append(custom);
  return wrap;
}
function openPanel(id){const b=document.querySelector('[data-panel="'+id+'"]');b?.click();}
function replaceSelectedImage(source){const l=L();if(!D.editable||!l||l.type!=='image'||l.locked)return false;remember();l.asset=source.asset||0;l.resource=source.resource||0;refresh();return true;}
function renderQuickEdit(){
 const root=$('quick-texts'),bg=$('quick-background');if(!root||!bg)return;root.replaceChildren();bg.replaceChildren();
 const texts=P().layers.map((l,i)=>[l,i]).filter(([l])=>l.type==='text'&&!l.hidden);
 for(const [l,i] of texts){const label=h('label',{className:'direct-text'}),name=h('span',{textContent:l.name||'Texto '+(i+1)}),input=h('textarea',{rows:Math.min(4,Math.max(1,Math.ceil(l.text.length/38))),value:l.text,disabled:!D.editable||l.locked,maxLength:4000});let before=null;
 input.onfocus=()=>{before=JSON.stringify(doc);sel=i;draw();renderInspector();};input.oninput=()=>{if(before!==null){undo.push(before);if(undo.length>80)undo.shift();redo=[];before=null;}l.text=input.value;draw();markDirty();const inspectorText=$('text');if(inspectorText)inspectorText.value=l.text;};input.onchange=()=>{renderThumbs();renderLayers();};label.append(name,input);root.append(label);}
 if(!texts.length)root.append(h('p',{className:'hint',textContent:'No hay texto editable en esta página. Añade uno nuevo si lo necesitas.'}));
 const color=h('input',{type:'color',value:P().background,disabled:!D.editable});color.onchange=()=>{remember();P().background=color.value;refresh();};bg.append(color,h('span',{textContent:'Color de fondo'}));
}
// Shape, light and print effects shared with the server renderer: what is set here is what gets exported.
function effectControls(l, box) {
  if (!['image', 'rect', 'circle', 'text'].includes(l.type)) return;
  const grid = h('div', { className: 'props' });
  if (l.type === 'text') {
    const phrase = h('input', { value: l.highlight, maxLength: 80, placeholder: 'Palabras exactas del texto' });
    phrase.onchange = () => { remember(); l.highlight = phrase.value.trim(); if (l.highlight) { l.highlightStyle = l.highlightStyle || 'color'; l.highlightColor = l.highlightColor || KIT.colors[1] || '#f4d45a'; } refresh(); if (l.highlight && !l.text.toLowerCase().includes(l.highlight.toLowerCase())) status('Esas palabras no están en el texto: no se destacará nada.'); };
    grid.append(labeled('Destacar palabras', phrase, true));
    if (l.highlight) grid.append(labeled('Estilo', choice('highlightStyle', [['color', 'Color'], ['marker', 'Marcador'], ['underline', 'Subrayado']])), labeled('Color destacado', colorRow('highlightColor'), true));
  } else {
    if (l.type !== 'circle') grid.append(labeled('Forma del recorte', choice('mask', [['', 'Rectángulo'], ...Object.entries(D.masks)]), true));
    if (l.type === 'rect') grid.append(labeled('Trama', choice('texture', [['', 'Ninguna'], ['grain', 'Grano'], ['dots', 'Puntos'], ['lines', 'Líneas'], ['grid', 'Cuadrícula']])), labeled('Degradado', choice('fade', [['', 'Ninguno'], ['down', 'Hacia abajo'], ['up', 'Hacia arriba'], ['left', 'Izquierda'], ['right', 'Derecha'], ['radial', 'Radial']])));
    if (l.type === 'image') {
      const on = !!l.duoDark, duo = h('button', { type: 'button', textContent: 'Duotono de marca', className: 'toggle' + (on ? ' on' : '') }); duo.setAttribute('aria-pressed', String(on));
      duo.onclick = () => { remember(); const lum = c => [1, 3, 5].reduce((t, i, k) => t + parseInt(c.slice(i, i + 2), 16) * [.21, .72, .07][k], 0), by = [...(KIT.colors.length > 1 ? KIT.colors : ['#132a26', '#f4d45a'])].sort((a, b) => lum(a) - lum(b)); l.duoDark = on ? '' : by[0]; l.duoLight = on ? '' : by[by.length - 1]; refresh(); };
      grid.append(h('div', { className: 'wide row' }, duo));
      if (on) grid.append(labeled('Sombras', colorRow('duoDark'), true), labeled('Luces', colorRow('duoLight'), true));
    }
    grid.append(labeled('Fusión', choice('blend', [['', 'Normal'], ['multiply', 'Multiplicar'], ['overlay', 'Superponer']])), labeled('Profundidad', range('depth', 0, 1, 0.05)));
  }
  box.append(h('details', { className: 'effects', open: effectsOpen, ontoggle: e => { effectsOpen = e.target.open; } }, h('summary', { textContent: 'Efectos' }), grid));
}
let effectsOpen = true;
function renderInspector() {
  const box = $('inspector'); box.replaceChildren();
  const l = L();
  if (!l) {
    box.append(h('small', { textContent: 'PÁGINA' }), h('h2', { textContent: 'Página ' + (page + 1) }),
      h('p', { className: 'hint', textContent: 'Selecciona un elemento del lienzo para editarlo, o añade textos, imágenes y stickers desde la izquierda.' }));
  } else {
    const label = { text: 'Texto', rect: 'Forma', circle: 'Círculo', line: 'Línea', image: 'Imagen', sticker: 'Sticker' }[l.type];
    box.append(h('small', { textContent: 'PROPIEDADES' }), h('h2', { textContent: label }));
    const grid = h('div', { className: 'props' }); box.append(grid);
    if (l.type === 'text') {
      const ta = h('textarea', { rows: 3, value: l.text, id: 'text' }); let before = null;
      ta.onfocus = () => { before = JSON.stringify(doc); }; ta.oninput = () => { if(before!==null){undo.push(before);if(undo.length>80)undo.shift();redo=[];before=null;} l.text = ta.value; draw(); markDirty(); }; ta.onchange = () => { renderThumbs(); renderLayers(); renderQuickEdit(); };
      grid.append(labeled('Texto', ta, true),
        labeled('Tipografía', choice('font', Object.entries(FONTS).map(([k, f]) => [k, f.label])), true),
        labeled('Tamaño', numberInput('size', 8, 400)), labeled('Peso', choice('weight', [[400, 'Normal'], [600, 'Semi'], [800, 'Negrita']])),
        h('div', { className: 'wide row' }, toggle('italic', 'Cursiva'), toggle('uppercase', 'MAYÚS'), toggle('shadow', 'Sombra')),
        labeled('Alineación', choice('align', [['left', 'Izquierda'], ['center', 'Centro'], ['right', 'Derecha']])),
        labeled('Interlineado', numberInput('lineHeight', 0.7, 3, 0.05)), labeled('Espaciado', numberInput('letterSpacing', -20, 80)),
        labeled('Color', colorRow('color'), true), labeled('Fondo del texto', colorRow('bg', true), true),
        labeled('Contorno', colorRow('stroke', true), true), labeled('Grosor contorno', numberInput('strokeWidth', 0, 60)), labeled('Radio fondo', numberInput('radius', 0, 200)));
    }
    if (['rect', 'circle', 'line'].includes(l.type)) grid.append(labeled('Color', colorRow('color'), true), l.type !== 'circle' ? labeled('Esquinas', numberInput('radius', 0, 2000)) : null, labeled('Borde', colorRow('stroke', true), true), labeled('Grosor borde', numberInput('strokeWidth', 0, 60)));
    if (l.type === 'image') {
      const replacement=h('select',{disabled:!D.editable||l.locked});replacement.append(h('option',{value:'',textContent:'Elegir otra imagen…'}));
      for(const a of D.assets)replacement.append(h('option',{value:'asset:'+a.id,textContent:'Imagen del borrador '+a.position}));
      for(const r of D.resources)replacement.append(h('option',{value:'resource:'+r.id,textContent:r.original_name}));
      replacement.onchange=()=>{const [key,id]=replacement.value.split(':');if(id)replaceSelectedImage({[key]:Number(id)});};
      const uploadReplacement=h('button',{type:'button',textContent:'Subir y sustituir',disabled:!D.editable||l.locked});uploadReplacement.onclick=()=>{const picker=h('input',{type:'file',accept:'image/jpeg,image/png'});picker.onchange=()=>{if(picker.files.length)upload(picker.files,l);};picker.click();};
      grid.append(labeled('Sustituir imagen',replacement,true),h('div',{className:'wide'},uploadReplacement));
      const reset = h('button', { type: 'button', textContent: 'Quitar filtros' }); reset.onclick = () => { remember(); Object.assign(l, { brightness: 1, contrast: 1, saturate: 1, grayscale: 0, blur: 0 }); refresh(); };
      const presets = h('div', { className: 'wide row' });
      for (const [name, f] of [['Original', [1, 1, 1, 0]], ['Vívido', [1.05, 1.15, 1.4, 0]], ['Suave', [1.08, 0.9, 0.85, 0]], ['B/N', [1, 1.1, 1, 1]], ['Cálido', [1.05, 1, 1.25, 0]]]) {
        const b = h('button', { type: 'button', textContent: name }); b.onclick = () => { remember(); [l.brightness, l.contrast, l.saturate, l.grayscale] = f; refresh(); }; presets.append(b);
      }
      grid.append(labeled('Encaje', choice('fit', [['cover', 'Rellenar'], ['contain', 'Completa']])), labeled('Esquinas', numberInput('radius', 0, 2000)),
        labeled('Encuadre horizontal', range('focusX', 0, 1, 0.01)), labeled('Encuadre vertical', range('focusY', 0, 1, 0.01)),
        h('div', { className: 'wide row' }, toggle('flipX', 'Horizontal'), toggle('flipY', 'Vertical')), presets,
        labeled('Brillo', range('brightness', 0, 2, 0.05)), labeled('Contraste', range('contrast', 0, 2, 0.05)), labeled('Saturación', range('saturate', 0, 3, 0.05)),
        labeled('Blanco y negro', range('grayscale', 0, 1, 0.05)), labeled('Desenfoque', range('blur', 0, 30, 1)), h('div', { className: 'wide' }, reset),
        labeled('Borde', colorRow('stroke', true), true), labeled('Grosor borde', numberInput('strokeWidth', 0, 60)));
    }
    if (l.type === 'sticker') {
      const ta = h('input', { value: l.text, maxLength: 80, placeholder: (STICKER[l.sticker] || [])[1] }); ta.onchange = () => { remember(); l.text = ta.value; refresh(); };
      grid.append(labeled('Tipo', choice('sticker', Object.entries(STICKER).map(([k, [ic, t]]) => [k, `${ic} ${t}`])), true), labeled('Texto', ta, true), labeled('Color', colorRow('color'), true));
    }
    effectControls(l, box);
    const geo = h('div', { className: 'props geometry' });
    geo.append(labeled('X', numberInput('x', -5000, 5000)), labeled('Y', numberInput('y', -5000, 5000)), labeled('Ancho', numberInput('w', 1, 4000)), labeled('Alto', numberInput('h', 1, 4000)),
      labeled('Rotación', numberInput('rotation', -360, 360)), labeled('Opacidad', range('opacity', 0, 1, 0.05)));
    const alignRow = h('div', { className: 'row' });
    const [W, H] = dims();
    for (const [t, fn] of [['⇤', () => l.x = 0], ['↔', () => l.x = Math.round((W - l.w) / 2)], ['⇥', () => l.x = W - l.w], ['⤒', () => l.y = 0], ['↕', () => l.y = Math.round((H - l.h) / 2)], ['⤓', () => l.y = H - l.h]]) {
      const b = h('button', { type: 'button', textContent: t, title: 'Alinear en la página' }); b.onclick = () => { remember(); fn(); refresh(); }; alignRow.append(b);
    }
    const order = h('div', { className: 'row' });
    for (const [t, fn] of [['Al frente', () => move(P().layers.length - 1)], ['Subir', () => move(sel + 1)], ['Bajar', () => move(sel - 1)], ['Al fondo', () => move(0)]]) { const b = h('button', { type: 'button', textContent: t }); b.onclick = fn; order.append(b); }
    box.append(h('h3', { textContent: 'Posición' }), alignRow, geo, h('h3', { textContent: 'Orden' }), order, h('div', { className: 'row' }, toggle('locked', 'Bloquear'), toggle('hidden', 'Ocultar')));
  }
  const layerGroup=h('section',{className:'inspector-layers'});layerGroup.append(h('h3',{textContent:'Capas'}));const list=h('div',{className:'layer-list',id:'layers'});layerGroup.append(list);box.append(layerGroup);renderLayers();
  if (!D.editable) box.querySelectorAll('input,select,textarea,button').forEach(x => { if (!x.closest('.layer-list')) x.disabled = true; });
}
function renderLayers() {
  const list = $('layers'); if (!list) return; list.replaceChildren();
  P().layers.map((l, i) => [l, i]).reverse().forEach(([l, i]) => {
    const name = l.name || (l.type === 'text' ? (l.text.slice(0, 26) || 'Texto') : l.type === 'image' ? 'Imagen' : l.type === 'sticker' ? 'Sticker ' + (STICKER[l.sticker] || [''])[0] : 'Forma');
    const row = h('button', { type: 'button', className: 'layer' + (i === sel ? ' on' : ''), textContent: `${l.hidden ? '◌' : '●'} ${l.locked ? '🔒 ' : ''}${name}` });
    row.onclick = () => { sel = i; refresh(); }; list.append(row);
  });
}
function move(to) { if (!L() || to < 0 || to >= P().layers.length || to === sel) return; remember(); const [l] = P().layers.splice(sel, 1); P().layers.splice(to, 0, l); sel = to; refresh(); }

// ---------- adding things
function add(l, select = true) { if(!D.editable)return; if (P().layers.length >= 60) return status('Máximo 60 elementos por página'); remember(); P().layers.push(l); if (select) sel = P().layers.length - 1; refresh(); }
function textPreset(kind) {
  const [W] = dims();
  const presets = {
    headline: { size: Math.round(W * 0.09), weight: 800, font: KIT.heading_font, text: 'Tu titular aquí', h: Math.round(W * 0.25) },
    subtitle: { size: Math.round(W * 0.05), weight: 600, text: 'Un subtítulo que explica más', h: Math.round(W * 0.14) },
    body: { size: Math.round(W * 0.034), weight: 400, text: 'Escribe aquí el texto. Frases cortas se leen mejor en el móvil.', h: Math.round(W * 0.2), lineHeight: 1.35 },
    label: { size: Math.round(W * 0.03), weight: 800, uppercase: true, letterSpacing: 6, text: 'Novedad', bg: KIT.colors[1] || '#c69b61', color: '#ffffff', w: Math.round(W * 0.4), h: Math.round(W * 0.06), align: 'center' },
    list: { size: Math.round(W * 0.04), weight: 600, text: '✓ Primer punto\n✓ Segundo punto\n✓ Tercer punto', h: Math.round(W * 0.3), lineHeight: 1.5 },
  };
  return make('text', presets[kind]);
}
const imgLayer = (src, extra = {}) => { const [W, H] = dims(); const s = Math.round(Math.min(W, H) * 0.7); return make('image', { ...src, w: s, h: s, x: Math.round((W - s) / 2), y: Math.round((H - s) / 2), ...extra }); };
function sticker(kind) { const [W, H] = dims(); const tall = ['question', 'poll', 'countdown'].includes(kind); const w = Math.round(W * (tall ? 0.7 : 0.55)), hh = Math.round(W * (tall ? 0.36 : 0.11)); return make('sticker', { sticker: kind, w, h: hh, x: Math.round((W - w) / 2), y: Math.round(H * 0.62), color: KIT.colors[0] || '#e1306c', text: '' }); }

// ---------- templates (relative to the format; use the brand kit)
const C = i => KIT.colors[i % KIT.colors.length] || ['#233c35', '#c69b61', '#f4efe5', '#111111'][i % 4];
const TEMPLATES = {
  airport_board: ['Terminal · Pizarra verde', (W,H) => {
    const bg='#123d30', ink='#f8f6e8', accent='#f4d45a', safe=H/W>1.5 ? 0.14:.08, bottom=H/W>1.5 ? 0.80:.90, span=bottom-safe;
    const rect=(name,x,y,w,hh,color,extra={})=>make('rect',{name,x:W*x,y:H*y,w:W*w,h:H*hh,color,...extra});
    const t=(name,text,x,y,w,hh,size,extra={})=>make('text',{name,text,x:W*x,y:H*y,w:W*w,h:H*hh,size:W*size,color:ink,font:'modern',weight:700,...extra});
    const layers=[rect('Marco metálico',.018,.012,.964,.976,'#a8b3b0',{radius:12}),rect('Superficie verde',.033,.025,.934,.95,bg),rect('Bandeja',.06,.96,.88,.009,'#b8c2bd'),rect('Borrador',.10,.939,.15,.022,'#343c39'),rect('Tiza',.76,.947,.11,.009,ink),
      t('Antetítulo','TU MARCA · GUÍA',.08,safe,.84,.05,.031,{color:accent}),rect('Separador',.08,safe+.052,.84,.003,accent),
      t('Titular','Escribe tu mensaje',.08,safe+.078,.84,span*.24,.075,{font:'condensed',weight:800})];
    for(let i=0;i<3;i++){const y=safe+span*.43+i*span*.13;layers.push(rect('Fila '+(i+1),.08,y,.84,span*.115,'#205443',{radius:6}),t('Índice',String(i+1),.10,y+.012,.075,.05,.03,{color:accent}),t('Contenido','Añade una idea',.20,y+.012,.69,.07,.037));}
    layers.push(t('Botón CTA','Tu llamada a la acción',.08,bottom-.063,.84,.055,.032,{bg:accent,color:bg,align:'center',radius:8}));
    return {background:bg,layers};
  }],
  blank_chalkboard: ['Pizarra verde vacía', (W,H) => ({background:'#123d30',layers:[make('rect',{name:'Marco metálico',x:18,y:18,w:W-36,h:H-36,color:'#a8b3b0',radius:14}),make('rect',{name:'Superficie verde',x:36,y:36,w:W-72,h:H-72,color:'#123d30',radius:6}),make('rect',{name:'Bandeja',x:56,y:H-56,w:W-112,h:17,color:'#b8c2bd'}),make('rect',{name:'Borrador',x:100,y:H-91,w:148,h:34,color:'#343c39',radius:4}),make('rect',{name:'Tiza',x:W-230,y:H-76,w:105,h:19,color:'#f8f6e8',radius:5})]})],
  impacto: ['Impacto', (W, H) => ({ background: C(1), layers: [make('text', { x: W * .08, y: H * .3, w: W * .84, h: H * .3, size: W * .13, weight: 800, font: 'impact', uppercase: true, text: 'Hazlo hoy', color: C(3) }), make('text', { x: W * .08, y: H * .62, w: W * .84, h: H * .08, size: W * .04, text: 'Tu marca · descubre más', color: C(3) })] })],
  editorial: ['Editorial', (W, H) => ({ background: C(2), layers: [make('rect', { x: W * .08, y: H * .09, w: W * .2, h: 10, color: C(1) }), make('text', { x: W * .08, y: H * .16, w: W * .84, h: H * .36, size: W * .09, font: 'editorial', weight: 600, text: 'Una historia que merece contarse', color: C(0) }), make('text', { x: W * .08, y: H * .78, w: W * .84, h: H * .1, size: W * .032, uppercase: true, letterSpacing: 5, weight: 800, text: 'Editorial · 1', color: C(0) })] })],
  oferta: ['Promoción', (W, H) => ({ background: C(0), layers: [make('text', { x: W * .1, y: H * .14, w: W * .8, h: H * .06, size: W * .035, uppercase: true, letterSpacing: 8, weight: 800, align: 'center', text: 'Solo esta semana', color: '#ffffff' }), make('circle', { x: W * .25, y: H * .27, w: W * .5, h: W * .5, color: C(1) }), make('text', { x: W * .25, y: H * .27 + W * .17, w: W * .5, h: W * .2, size: W * .12, weight: 800, align: 'center', text: '-20%', color: C(0) }), make('text', { x: W * .1, y: H * .78, w: W * .8, h: H * .1, size: W * .045, align: 'center', text: 'En toda la colección', color: '#ffffff' })] })],
  consejos: ['Consejos', (W, H) => ({ background: C(2), layers: [make('text', { x: W * .08, y: H * .1, w: W * .84, h: H * .16, size: W * .075, weight: 800, font: KIT.heading_font, text: '3 consejos para empezar', color: C(0) }), make('text', { x: W * .08, y: H * .34, w: W * .84, h: H * .4, size: W * .045, lineHeight: 1.7, text: '1. Primer consejo breve\n2. Segundo consejo breve\n3. Tercer consejo breve', color: C(3) }), make('text', { x: W * .08, y: H * .85, w: W * .84, h: H * .06, size: W * .03, weight: 800, text: 'Guárdalo para luego ↗', color: C(1) })] })],
  cita: ['Cita', (W, H) => ({ background: C(0), layers: [make('text', { x: W * .1, y: H * .12, w: W * .3, h: W * .25, size: W * .3, font: 'editorial', text: '“', color: C(1) }), make('text', { x: W * .1, y: H * .32, w: W * .8, h: H * .35, size: W * .062, font: 'editorial', italic: true, weight: 400, text: 'Las ideas que inspiran merecen un buen diseño.', color: '#ffffff' }), make('text', { x: W * .1, y: H * .76, w: W * .8, h: H * .06, size: W * .032, uppercase: true, letterSpacing: 4, weight: 800, text: '— Nombre y apellido', color: C(1) })] })],
  evento: ['Evento', (W, H) => ({ background: C(0), background2: C(3), layers: [make('text', { x: W * .1, y: H * .12, w: W * .8, h: H * .05, size: W * .032, uppercase: true, letterSpacing: 8, weight: 800, text: 'Guarda la fecha', color: C(1) }), make('text', { x: W * .1, y: H * .22, w: W * .8, h: H * .3, size: W * .1, weight: 800, font: KIT.heading_font, text: 'Nombre del evento', color: '#ffffff' }), make('rect', { x: W * .1, y: H * .62, w: W * .8, h: H * .16, radius: 30, color: '#ffffff', opacity: .12 }), make('text', { x: W * .14, y: H * .65, w: W * .72, h: H * .1, size: W * .04, lineHeight: 1.4, text: '12 de marzo · 19:00\nLugar del evento', color: '#ffffff' })] })],
  foto: ['Foto + titular', (W, H) => ({ background: C(3), layers: [make('rect', { x: 0, y: 0, w: W, h: H * .62, color: C(1), name: 'Sustituye por tu foto' }), make('text', { x: W * .2, y: H * .27, w: W * .6, h: H * .06, size: W * .03, align: 'center', text: 'Añade una imagen desde «Imágenes»', color: '#ffffff' }), make('text', { x: W * .08, y: H * .68, w: W * .84, h: H * .2, size: W * .07, weight: 800, font: KIT.heading_font, text: 'Titular sobre la foto', color: '#ffffff' })] })],
  novedad: ['Novedad', (W, H) => ({ background: C(2), layers: [make('text', { x: W * .3, y: H * .14, w: W * .4, h: W * .06, size: W * .03, weight: 800, uppercase: true, letterSpacing: 6, align: 'center', bg: C(0), color: '#ffffff', text: 'Nuevo' }), make('text', { x: W * .08, y: H * .3, w: W * .84, h: H * .3, size: W * .1, weight: 800, align: 'center', font: KIT.heading_font, text: 'Presentamos algo especial', color: C(0) }), make('text', { x: W * .1, y: H * .72, w: W * .8, h: H * .1, size: W * .04, align: 'center', text: 'Disponible desde hoy', color: C(3) })] })],
  pregunta: ['Story pregunta', (W, H) => ({ background: C(1), background2: C(0), layers: [make('text', { x: W * .08, y: H * .22, w: W * .84, h: H * .2, size: W * .09, weight: 800, align: 'center', font: KIT.heading_font, text: 'Cuéntanos', color: '#ffffff' }), { ...sticker('question'), y: H * .48 }] })],
  enlace: ['Story enlace', (W, H) => ({ background: C(0), layers: [make('text', { x: W * .08, y: H * .25, w: W * .84, h: H * .25, size: W * .09, weight: 800, align: 'center', font: KIT.heading_font, text: 'Ya disponible', color: '#ffffff' }), make('text', { x: W * .1, y: H * .5, w: W * .8, h: H * .08, size: W * .04, align: 'center', text: 'Toca el enlace para saber más', color: '#ffffff' }), { ...sticker('link'), y: H * .64 }] })],
  portada: ['Portada reel', (W, H) => ({ background: C(3), layers: [make('rect', { x: 0, y: H * .55, w: W, h: H * .45, color: C(0), opacity: .9 }), make('text', { x: W * .08, y: H * .6, w: W * .84, h: H * .25, size: W * .1, weight: 800, uppercase: true, font: 'impact', text: 'Título del reel', color: '#ffffff' })] })],
  antesdespues: ['Antes / después', (W, H) => ({ background: C(2), layers: [make('rect', { x: 0, y: 0, w: W / 2 - 4, h: H, color: '#bbbbbb', name: 'Foto antes' }), make('rect', { x: W / 2 + 4, y: 0, w: W / 2 - 4, h: H, color: '#888888', name: 'Foto después' }), make('text', { x: W * .05, y: H * .05, w: W * .4, h: W * .07, size: W * .04, weight: 800, uppercase: true, align: 'center', bg: '#000000', color: '#ffffff', text: 'Antes' }), make('text', { x: W * .55, y: H * .05, w: W * .4, h: W * .07, size: W * .04, weight: 800, uppercase: true, align: 'center', bg: C(1), color: '#ffffff', text: 'Después' })] })],
};
// Collages use actual brand images, not remote placeholders.
for (const [key,label,cols,rows] of [['collage2','Collage dúo',2,1],['collage4','Collage cuadrícula',2,2],['collage3','Collage vertical',1,3]]) {
  TEMPLATES[key]=[label,(W,H)=>{const gap=W*.025, layers=[]; const sources=[...D.resources.map(r=>({resource:+r.id})),...D.assets.map(a=>({asset:+a.id}))];
    for(let i=0;i<cols*rows;i++){const x=gap+(i%cols)*(W-gap)/cols,y=gap+Math.floor(i/cols)*(H-gap)/rows,w=(W-gap)/cols-gap,h=(H-gap)/rows-gap;
      layers.push(make(sources[i]?'image':'rect',{...(sources[i]||{}),x,y,w,h,fit:'cover',color:C(1),name:'Foto '+(i+1)}));}
    return {background:C(2),layers};}];
}
// Original, editable editorial layouts; no external stock assets or API calls.
const GROUPS = {airport_board:'editorial',blank_chalkboard:'editorial',impacto:'commercial',editorial:'editorial',oferta:'commercial',consejos:'editorial',cita:'editorial',evento:'commercial',foto:'photo',novedad:'commercial',pregunta:'social',enlace:'social',portada:'social',antesdespues:'photo',collage2:'photo',collage3:'photo',collage4:'photo'};
const extraLayouts = [
 ['checklist','Lista práctica','editorial','GUÍA PRÁCTICA','Tu lista de hoy','1 / Define el objetivo\n2 / Prepara los recursos\n3 / Revisa el resultado','Guarda esta guía',0],
 ['faq','Preguntas frecuentes','editorial','PREGUNTAS FRECUENTES','¿Por dónde empezar?','Una respuesta clara y útil para tu comunidad.','Más información',1],
 ['tip','Consejo rápido','editorial','EN UN MINUTO','Una pequeña idea','Explica un consejo que se pueda aplicar hoy.','Ponlo en práctica',2],
 ['launch','Lanzamiento','commercial','ESTRENO','Algo nuevo llega','Presenta el producto y su principal beneficio.','Descúbrelo',1],
 ['service','Servicios','commercial','QUÉ HACEMOS','Soluciones a tu medida','Describe el servicio con palabras sencillas.','Hablemos',0],
 ['agenda','Agenda semanal','social','ESTA SEMANA','No te lo pierdas','Lunes / Novedades\nMiércoles / Ideas\nViernes / Comunidad','Apunta las fechas',2],
 ['community','Comunidad','social','TU OPINIÓN IMPORTA','Queremos escucharte','Comparte una pregunta con tu comunidad.','Cuéntanos',1],
 ['manifesto','Manifiesto','editorial','NUESTRA VISIÓN','Lo que nos mueve','Cuenta qué hace diferente a tu marca.','Nuestra historia',2],
 ['contact','Contacto','commercial','CONTACTO','Estamos aquí','Añade tus datos de contacto y horarios.','Escríbenos',0],
 ['recap','Resumen','social','EN RESUMEN','Lo mejor del mes','Recoge los momentos que quieras recordar.','Hasta pronto',2],
 ['myth','Mito y realidad','editorial','MITO / REALIDAD','¿Es realmente así?','Explica la diferencia con información comprobada.','Comparte si te ayuda',1],
 ['behind','Entre bastidores','social','DETRÁS DE ESCENA','Así lo hacemos','Muestra el proceso y las personas detrás de la marca.','Conócenos',0]
];
function editorialPage(W,H,kicker,title,body,cta,style=0) {
 const bg=style===1?C(0):C(2), ink=style===1?'#ffffff':C(0), accent=C(1);
 const t=(text,x,y,w,hh,size,extra={})=>make('text',{text,x:W*x,y:H*y,w:W*w,h:H*hh,size:Math.min(400,Math.max(8,Math.round(Math.min(W,H)*size))),color:ink,...extra});
 const layers=[make('rect',{x:W*.07,y:H*.07,w:W*.12,h:H*.012,color:accent}),t(kicker,.07,.11,.86,.07,.025,{weight:800,letterSpacing:2}),t(title,.07,.23,.86,.26,.075,{font:KIT.heading_font,weight:800}),t(body,.07,.54,.86,.27,.036,{weight:400,lineHeight:1.35}),t(cta,.07,.88,.86,.07,.026,{weight:800})];
 if(style===2) layers.unshift(make('circle',{x:W*.74,y:H*.015,w:W*.19,h:Math.min(W,H)*.19,color:accent,opacity:.35}));
 return {background:bg,background2:'',layers};
}
for(const [key,label,group,kicker,title,body,cta,style] of extraLayouts){GROUPS[key]=group;TEMPLATES[key]=[label,(W,H)=>editorialPage(W,H,kicker,title,body,cta,style)];}
function autoDesign(multi){
 if(!D.editable)return;
 const raw=(D.caption||'').trim(); if(!raw)return status('Añade primero texto al borrador de publicación');
 const words=raw.split(/\s+/), chunks=[]; let part='';
 for(const word of words){if(part && (part+' '+word).length>145){chunks.push(part);part='';}part+=(part?' ':'')+word;}if(part)chunks.push(part);
 if(multi && chunks.length>19)return status('Texto demasiado largo: resume el borrador antes de crear el carrusel');
 if(!multi && raw.length>220)return status('Para textos largos utiliza la opción carrusel');
 if((multi?doc.pages.some(p=>p.layers.length):P().layers.length)&&!confirm('¿Sustituir el diseño? Puedes deshacerlo.'))return;
 const [W,H]=dims(); remember();
 if(multi){doc.pages=[editorialPage(W,H,'',''+words.slice(0,7).join(' '),'Desliza para leer','',0),...chunks.map((v,i)=>editorialPage(W,H,String(i+1),'',''+v,'',i%3))];page=0;}
 else doc.pages[page]=editorialPage(W,H,'',words.slice(0,7).join(' '),raw,'',0);
 sel=-1;refresh();status('Diseño creado desde el borrador. Revisa los textos antes de exportar.');
}
$('design-preflight').addEventListener('click',()=>{
 const issues=StudioDesignQuality.inspect(doc,dims(),l=>{ctx.save();ctx.font=fontOf(l);if('letterSpacing' in ctx)ctx.letterSpacing=l.letterSpacing+'px';const lines=wrapLines(ctx,l.uppercase?l.text.toUpperCase():l.text,l.w);const width=Math.max(0,...lines.map(t=>ctx.measureText(t).width));ctx.restore();return {width,height:lines.length*l.size*l.lineHeight};});
 const out=$('design-preflight-results');out.replaceChildren();const summary=document.createElement('p');summary.textContent=issues.length?`${issues.length} observaciones técnicas`:'Sin incidencias en las comprobaciones locales';out.append(summary);for(const issue of issues){const item=document.createElement('p');item.textContent=issue;out.append(item);}const note=document.createElement('small');note.textContent='Revisión geométrica y tipográfica local; no sustituye la revisión visual, artística o legal.';out.append(note);
});
// Local composition variants: use actual draft text and brand imagery, never invent claims.
function draftVariant(style){
 if(!D.editable)return;
 const raw=(D.caption||'').trim();if(!raw||raw.length>220)return status('Añade un texto de hasta 220 caracteres o utiliza el carrusel.');
 if(P().layers.length&&!confirm('¿Sustituir esta página? Puedes deshacerlo.'))return;
 const [W,H]=dims();const title=raw.split(/\s+/).slice(0,7).join(' ');const body=raw.slice(title.length).trim();
 const pg=editorialPage(W,H,'',title,body,'',style);
 const source=D.assets[0]?{asset:+D.assets[0].id}:D.resources[0]?{resource:+D.resources[0].id}:null;
 if(style===2&&source){pg.layers=[make('image',{...source,x:0,y:0,w:W,h:H*.48}),make('text',{x:W*.07,y:H*.53,w:W*.86,h:H*.18,size:W*.065,text:title,color:C(0),weight:800}),make('text',{x:W*.07,y:H*.74,w:W*.86,h:H*.21,size:W*.035,text:body,color:C(0),weight:400})];}
 remember();doc.pages[page]=pg;sel=-1;refresh();status('Variante local editable. Revisa antes de exportar.');
}
for(const [id,style] of [['variant-editorial',0],['variant-dark',1],['variant-photo',2]])$(id).addEventListener('click',()=>draftVariant(style));
function buildTemplate(key) { const [W, H] = dims(); const t = TEMPLATES[key][1](W, H); t.background2 ??= ''; t.layers = t.layers.map(l => { const o = make(l.type, l); for (const k of ['x', 'y', 'w', 'h', 'size']) o[k] = Math.round(o[k]); return o; }); return t; }
function renderTemplates() {
  const grid = $('template-grid'); grid.replaceChildren();
  const q=$('template-search').value.toLowerCase().trim(), group=$('template-category').value; let count=0;
  for (const [key, [label]] of Object.entries(TEMPLATES)) {
    if((group!=='all' && GROUPS[key]!==group)||!label.toLowerCase().includes(q))continue; count++;
    const [W,H]=dims(), mini=document.createElement('canvas'); mini.width=120; mini.height=Math.round(120*H/W); const mc=mini.getContext('2d'); mc.scale(mini.width/W,mini.height/H); const pg=buildTemplate(key); paintBackground(mc,pg,W,H); pg.layers.forEach(l=>drawLayer(mc,l,false));
    const b = h('button', { type: 'button', className: 'template' }, mini, h('span', { textContent: label }));
    b.dataset.template = key;
    b.disabled=!D.editable; b.onclick = () => { if (!D.editable)return; if (P().layers.length && !confirm('¿Sustituir el contenido de esta página? Puedes deshacerlo.')) return; remember(); doc.pages[page] = buildTemplate(key); sel = -1; refresh(); status('Plantilla aplicada: haz doble clic en los textos para cambiarlos'); };
    grid.append(b);
  }
  $('template-count').textContent=count+' plantillas';
}
function carouselKit() { if(!D.editable)return;
  if (doc.pages.some(p => p.layers.length) && !confirm('¿Sustituir todas las páginas por un carrusel de 5? Puedes deshacerlo.')) return;
  remember(); const [W, H] = dims();
  const cover = buildTemplate('impacto'); cover.layers.push(make('text', { x: W * .55, y: H * .9, w: W * .37, h: H * .05, size: W * .03, weight: 800, align: 'right', text: 'Desliza →', color: C(3) }));
  const inner = n => ({ background: C(2), background2: '', layers: [make('text', { x: W * .08, y: H * .08, w: W * .2, h: W * .14, size: W * .12, weight: 800, font: 'impact', text: String(n), color: C(1) }), make('text', { x: W * .08, y: H * .28, w: W * .84, h: H * .2, size: W * .065, weight: 800, font: KIT.heading_font, text: 'Idea número ' + n, color: C(0) }), make('text', { x: W * .08, y: H * .5, w: W * .84, h: H * .3, size: W * .04, lineHeight: 1.45, weight: 400, text: 'Explica la idea en dos o tres frases cortas.', color: C(3) })].map(l => (['x', 'y', 'w', 'h', 'size'].forEach(k => l[k] = Math.round(l[k])), l)) });
  const end = buildTemplate('novedad'); end.layers[1].text = '¿Te ha servido? Guárdalo y compártelo';
  doc.pages = [cover, inner(1), inner(2), inner(3), end]; page = 0; sel = -1; refresh(); status('Carrusel creado: 5 páginas listas para editar');
}

// ---------- pointer interaction (move, resize from any corner, snapping)
function point(e) { const r = canvas.getBoundingClientRect(); return [(e.clientX - r.left) * canvas.width / r.width, (e.clientY - r.top) * canvas.height / r.height]; }
function hit(x, y) { for (let i = P().layers.length - 1; i >= 0; i--) { const l = P().layers[i]; if (l.hidden) continue; const [lx, ly] = toLocal(l, x, y); if (Math.abs(lx) <= l.w / 2 && Math.abs(ly) <= l.h / 2) return i; } return -1; }
const touchPoints=new Map();let pinch=null,ignoreTouch=false,lastTap=null;
function touchGeometry(){const [a,b]=[...touchPoints.values()];return {x:(a[0]+b[0])/2,y:(a[1]+b[1])/2,d:Math.max(1,Math.hypot(b[0]-a[0],b[1]-a[1])),angle:Math.atan2(b[1]-a[1],b[0]-a[0])};}
canvas.addEventListener('pointerdown', e => {
  if (preview || !D.editable) return;
  if(e.pointerType==='touch'){
    touchPoints.set(e.pointerId,point(e));canvas.setPointerCapture(e.pointerId);
    if(touchPoints.size===2&&L()&&!L().locked&&!ignoreTouch){const l=L();pinch={base:clone(l),geo:touchGeometry(),before:drag?.before||JSON.stringify(doc),moved:!!drag?.moved};drag=null;guides=[];ignoreTouch=true;return;}
    if(touchPoints.size>1){ignoreTouch=true;return;}if(ignoreTouch)return;
  }
  canvas.focus();
  const [x, y] = point(e), l = L(), tol = 26 * canvas.width / canvas.getBoundingClientRect().width;
  if (l && !l.locked) {
    const [lx, ly] = toLocal(l, x, y);
    const ci = corners(l, true).findIndex(([cx, cy]) => Math.abs(lx - cx) < tol && Math.abs(ly - cy) < tol);
    if (ci >= 0) { drag = { mode: 'resize', corner: ci, start: clone(l), before: JSON.stringify(doc), ratio: l.w / l.h }; canvas.setPointerCapture(e.pointerId); return; }
  }
  sel = hit(x, y);
  if (L() && !L().locked) { drag = { mode: 'move', x, y, lx: L().x, ly: L().y, before: JSON.stringify(doc), moved: false }; canvas.setPointerCapture(e.pointerId); }
  refresh();
});
canvas.addEventListener('pointermove', e => {
  if(e.pointerType==='touch'&&touchPoints.has(e.pointerId)){
    touchPoints.set(e.pointerId,point(e));
    if(pinch&&touchPoints.size===2&&L()){
      const l=L(),b=pinch.base,g=touchGeometry(),o=pinch.geo;
      const scale=Math.max(.1,Math.min(10,g.d/o.d,4000/b.w,4000/b.h));
      l.w=Math.max(20,Math.round(b.w*scale));l.h=Math.max(20,Math.round(b.h*scale));
      l.x=Math.max(-5000,Math.min(5000,Math.round(b.x+b.w/2-l.w/2+g.x-o.x)));l.y=Math.max(-5000,Math.min(5000,Math.round(b.y+b.h/2-l.h/2+g.y-o.y)));
      l.rotation=Math.round(((b.rotation+(g.angle-o.angle)*180/Math.PI+540)%360)-180);
      if(l.type==='text')l.size=Math.max(8,Math.min(400,Math.round(b.size*scale)));
      pinch.moved=true;draw();return;
    }
    if(ignoreTouch)return;
  }
  if (!drag || !L()) return;
  const [x, y] = point(e), l = L(), [W, H] = dims();
  if (drag.mode === 'move') {
    l.x = Math.round(drag.lx + x - drag.x); l.y = Math.round(drag.ly + y - drag.y); drag.moved = true;
    guides = [];
    const tx = [0, W / 2, W], ty = [0, H / 2, H];
    P().layers.forEach((o, i) => { if (i !== sel && !o.hidden) { tx.push(o.x, o.x + o.w / 2, o.x + o.w); ty.push(o.y, o.y + o.h / 2, o.y + o.h); } });
    const snap = (pos, size, targets, axis) => { for (const t of targets) for (const off of [0, size / 2, size]) if (Math.abs(pos + off - t) < 12) { guides.push({ [axis]: t }); return t - off; } return pos; };
    if (!e.altKey) { l.x = Math.round(snap(l.x, l.w, tx, 'x')); l.y = Math.round(snap(l.y, l.h, ty, 'y')); }
  } else {
    const s = drag.start, [lx, ly] = toLocal(s, x, y), sx = drag.corner === 1 || drag.corner === 2 ? 1 : -1, sy = drag.corner >= 2 ? 1 : -1;
    let w = Math.max(20, s.w / 2 + sx * lx), hgt = Math.max(20, s.h / 2 + sy * ly);
    if (e.shiftKey || l.type === 'image' && !e.altKey && l.fit === 'contain') hgt = w / drag.ratio;
    // keep the opposite corner fixed
    const [ox, oy] = toWorld(s, -sx * s.w / 2, -sy * s.h / 2), [nx, ny] = [sx * w, sy * hgt];
    const a = s.rotation * Math.PI / 180, cx = ox + (nx * Math.cos(a) - ny * Math.sin(a)) / 2, cy = oy + (nx * Math.sin(a) + ny * Math.cos(a)) / 2;
    l.w = Math.round(Math.min(4000, w)); l.h = Math.round(Math.min(4000, hgt)); l.x = Math.round(cx - l.w / 2); l.y = Math.round(cy - l.h / 2);
    if (l.type === 'text' && s.h) l.size = Math.max(8, Math.min(400, Math.round(s.size * (e.shiftKey ? l.w / s.w : 1))));
  }
  draw();
});
function endDrag() { if (drag && (drag.mode === 'resize' || drag.moved)) { undo.push(drag.before); redo = []; markDirty(); } drag = null; guides = []; refresh(); }
function finishPointer(e){
 if(e.pointerType!=='touch'){endDrag();return;}
 touchPoints.delete(e.pointerId);
 if(pinch){if(pinch.moved){undo.push(pinch.before);if(undo.length>80)undo.shift();redo=[];markDirty();}pinch=null;drag=null;lastTap=null;refresh();}
 if(ignoreTouch){if(!touchPoints.size){ignoreTouch=false;if(drag)endDrag();}return;}
 const tap=e.type==='pointerup'&&drag&&!drag.moved&&drag.mode==='move';
 endDrag();
 if(tap&&quick?.isQuick()&&L()?.type==='text'&&!L().locked){
   const now=performance.now();
   if(lastTap&&lastTap.sel===sel&&now-lastTap.time<380){quick.open('inspector');$('text')?.focus();lastTap=null;}
   else lastTap={sel,time:now};
 }else lastTap=null;
}
canvas.addEventListener('pointerup',finishPointer);canvas.addEventListener('pointercancel',finishPointer);canvas.addEventListener('lostpointercapture',e=>{if(touchPoints.has(e.pointerId))finishPointer(e);});
canvas.addEventListener('dblclick', () => { if (L()?.type === 'text' && !preview && D.editable && !L().locked) { if(quick?.isQuick())quick.open('inspector');const t = $('text'); t?.focus(); t?.select(); } });
canvas.addEventListener('dragover', e => { if (!preview && D.editable) { e.preventDefault(); e.dataTransfer.dropEffect = 'copy'; } });
canvas.addEventListener('drop', e => {
  e.preventDefault(); if (preview || !D.editable) return;
  const data = e.dataTransfer.getData('application/x-studio'), [x, y] = point(e);
  if (e.dataTransfer.files.length) return upload(e.dataTransfer.files);
  let l = null;
  if (data.startsWith('asset:')) l = imgLayer({ asset: +data.slice(6) });
  else if (data.startsWith('resource:')) l = imgLayer({ resource: +data.slice(9) });
  else if (data.startsWith('text:')) l = textPreset(data.slice(5));
  else if (data.startsWith('sticker:')) l = sticker(data.slice(8));
  else if (/^element:\d+$/.test(data)) { const item = elements[Number(data.slice(8))]; if (item) l = make(item[1], {name:item[0], ...item[2]}); }
  if (l) { l.x = Math.round(x - l.w / 2); l.y = Math.round(y - l.h / 2); add(l); }
});

// ---------- library panels
function createSelectedCollage(){
 if(!D.editable||preview||collageSelection.size<2)return;
 const sources=[...collageSelection.values()],n=sources.length,[W,H]=dims();
 if(P().layers.length&&!confirm(EL.replace))return;
 const gap=Math.round(Math.min(W,H)*.022),cw=W-2*gap,ch=H-2*gap;
 const cells=[];
 if(n===3){
  if(H>W){const top=Math.round((ch-gap)*.58),rest=ch-gap-top,half=Math.round((cw-gap)/2);cells.push([0,0,cw,top],[0,top+gap,half,rest],[half+gap,top+gap,cw-gap-half,rest]);}
  else {const main=Math.round((cw-gap)*.58),rest=cw-gap-main,half=Math.round((ch-gap)/2);cells.push([0,0,main,ch],[main+gap,0,rest,half],[main+gap,half+gap,rest,ch-gap-half]);}
 }else{
  const cols=n===4?2:H>W?(n===2?1:2):(n===2?2:3),rows=Math.ceil(n/cols);
  for(let i=0;i<n;i++){const r=Math.floor(i/cols),c=i%cols,count=Math.min(cols,n-r*cols),x=Math.round(c*(cw+gap)/count),right=Math.round((c+1)*(cw+gap)/count)-gap,y=Math.round(r*(ch+gap)/rows),bottom=Math.round((r+1)*(ch+gap)/rows)-gap;cells.push([x,y,right-x,bottom-y]);}
 }
 remember();doc.pages[page]={background:KIT.colors[2]||'#f4efe5',background2:'',layers:sources.map((source,i)=>{const [x,y,w,h]=cells[i];return make('image',{...source,x:x+gap,y:y+gap,w,h,fit:'cover',focusX:.5,focusY:.5,name:'Photo '+(i+1)});})};
 sel=-1;collageMode=false;collageSelection.clear();refresh();renderMedia();status(EL.collageDone);
}
function renderMedia() {
  const ag = $('asset-grid'), rg = $('resource-grid'); ag.replaceChildren(); rg.replaceChildren();
  let toolbar=$('collage-selection-tools');if(!toolbar){toolbar=h('div',{id:'collage-selection-tools',className:'hint'});ag.before(toolbar);}toolbar.replaceChildren();
  if(D.editable){const toggle=h('button',{type:'button',textContent:collageMode?EL.cancel:EL.select});toggle.onclick=()=>{collageMode=!collageMode;collageSelection.clear();renderMedia();};toolbar.append(toggle);
  if(collageMode){const go=h('button',{type:'button',textContent:EL.collage+' ('+collageSelection.size+')',disabled:collageSelection.size<2});go.onclick=createSelectedCollage;toolbar.append(go,h('p',{textContent:EL.pick+' '+EL.safe}));}}
  function choose(key,source){if(!collageMode){add(imgLayer(source));return;}if(!D.editable)return;if(collageSelection.has(key))collageSelection.delete(key);else if(collageSelection.size<6)collageSelection.set(key,source);else return status(EL.pick);renderMedia();}
  function selectedTile(b,key){if(collageMode){const active=collageSelection.has(key);b.setAttribute('aria-pressed',String(active));b.style.outline=active?'2px solid currentColor':'';b.draggable=false;}}
  const tile = (src, data, alt) => { const b = h('button', { type: 'button', draggable: true, title: 'Añadir al diseño' }, h('img', { src, alt, loading: 'lazy' })); b.addEventListener('dragstart', e => e.dataTransfer.setData('application/x-studio', data)); return b; };
  for (const a of D.assets) { const b = tile('assets.php?id=' + a.id, 'asset:' + a.id, 'Imagen ' + a.position); b.onclick = () => choose('asset:'+a.id,{asset:+a.id}); selectedTile(b,'asset:'+a.id);ag.append(b); }
  for (const r of D.resources) { const b = tile('resources.php?file=' + r.id, 'resource:' + r.id, r.original_name); b.onclick = () => choose('resource:'+r.id,{resource:+r.id});selectedTile(b,'resource:'+r.id);rg.append(b); }
  if (!D.assets.length) ag.append(h('p', { className: 'hint', textContent: 'Sube imágenes con el botón de arriba o arrástralas al lienzo.' }));
  if (!D.resources.length) rg.append(h('p', { className: 'hint', textContent: 'La biblioteca de la marca está vacía.' }));
}
function renderBrand() {
  const box = $('brand-colors'); box.replaceChildren();
  for (const c of KIT.colors) { const b = h('button', { type: 'button', className: 'swatch big', title: c }); b.style.background = c; b.onclick = () => { remember(); if (L()) L().color = c; else P().background = c; refresh(); }; box.append(b); }
  const logo = $('brand-logo'); logo.replaceChildren();
  if (KIT.logo) { const b = h('button', { type: 'button', className: 'tile' }, h('img', { src: 'resources.php?file=' + KIT.logo, alt: 'Logo', style: 'max-height:48px' }), ' Añadir logo'); b.onclick = () => { const [W] = dims(); add(make('image', { resource: KIT.logo, fit: 'contain', w: Math.round(W * .22), h: Math.round(W * .22), x: Math.round(W * .72), y: Math.round(W * .05) })); }; logo.append(b); }
  else logo.append(h('p', { className: 'hint', textContent: 'Aún no hay logo en el kit de marca.' }));
}
async function upload(files, target=null) {
  if (!D.editable) return;
  const f = new FormData(); f.set('csrf', D.csrf); f.set('action', 'upload');
  for (const file of files) { if (!/^image\/(jpeg|png)$/.test(file.type)) return status('Solo imágenes JPG o PNG'); f.append('assets[]', file, file.name); }
  status('Subiendo…');
  try {
    const r = await fetch(location.pathname + '?id=' + D.id, { method: 'POST', body: f }); const j = await r.json();
    if (!r.ok) throw new Error(j.error || 'No se pudo subir');
    const known = new Set(D.assets.map(a => a.id)); D.assets = j.assets; renderMedia();
    const fresh = D.assets.filter(a => !known.has(a.id));
    if(fresh[0]&&target){if(P().layers.includes(target)&&!target.locked){sel=P().layers.indexOf(target);replaceSelectedImage({asset:fresh[0].id});}else status('Imagen subida; selección cambiada. Elige la imagen desde la biblioteca.');}else if (fresh[0]) add(imgLayer({ asset: fresh[0].id }));
    status(`${fresh.length} imagen(es) subida(s)`);
  } catch (e) { status(e.message.includes('Límite') ? 'Límite de 10 archivos por borrador o de almacenamiento alcanzado' : e.message); }
}

// ---------- save / export
let saveTimer = 0;
function scheduleSave() { if (!D.editable) return; clearTimeout(saveTimer); saveTimer = setTimeout(save, 3000); }
async function save() {
  if (!D.editable || saving) return false; clearTimeout(saveTimer); saving = true; $('save').disabled = true; status('Guardando…');
  try {
    const f = new FormData(); f.set('csrf', D.csrf); f.set('revision', rev); const snapshot=JSON.stringify(doc); f.set('document', snapshot);
    const r = await fetch(location.pathname + '?id=' + D.id, { method: 'POST', body: f }); const j = await r.json();
    if (!r.ok) throw new Error(j.error); rev = j.revision; dirty = snapshot!==JSON.stringify(doc); status(dirty?'Cambios sin guardar':'Guardado ✓');if(dirty)scheduleSave();return !dirty;
  } catch (e) { dirty=true;status(e.message || 'No se pudo guardar');return false; } finally { saving = false; $('save').disabled = false; }
}
async function whenImagesReady(pages) {
  await fontsReady;
  const ls = pages.flatMap(p => p.layers.filter(l => l.type === 'image' && !l.hidden));
  await Promise.all(ls.map(l => { const i = image(l); return loaded(i) ? null : i.decode(); }));
}
function blobOf(pg, type) { const out = document.createElement('canvas'); render(out, pg, false); return new Promise(ok => out.toBlob(ok, type, 0.93)); }
function download(blob, name) { const a = h('a', { href: URL.createObjectURL(blob), download: name }); document.body.append(a); a.click(); a.remove(); setTimeout(() => URL.revokeObjectURL(a.href), 5000); }
async function exportPages(all, png) {
  const pages = all ? doc.pages : [P()]; await whenImagesReady(pages);
  for (const [i, pg] of pages.entries()) { download(await blobOf(pg, png ? 'image/png' : 'image/jpeg'), `diseno-${D.id}-${all ? i + 1 : page + 1}.${png ? 'png' : 'jpg'}`); if (all) await new Promise(r => setTimeout(r, 350)); }
  status(all ? `${pages.length} páginas descargadas` : 'Página descargada');
}
async function attach() {
  if (!D.editable) return;
  if (doc.pages.length > 10) return status('La publicación admite hasta 10 imágenes: reduce el número de páginas.');
  await saveCaption();return prepareDesign();
}

// ---------- phone frame & view toggles
const frame = $('phone-frame'), board = frame.parentElement;
// The guide is the destination network's interface-free area (same numbers the composition engine uses).
{ const g = document.querySelector('.story-safe'), f = D.frame; if (g && f) { const pc = (v, t) => (v / t * 100).toFixed(2) + '%'; g.style.inset = `${pc(f.top, f.H)} ${pc(f.m, f.W)} ${pc(f.H - f.bottom, f.H)} ${pc(f.m, f.W)}`; if (f.rail) { const r = h('div', { className: 'rail-safe' }); r.style.cssText = `position:absolute;right:0;bottom:0;width:${(f.rail / (f.W - 2 * f.m) * 100).toFixed(2)}%;top:${((f.rail_from - f.top) / (f.bottom - f.top) * 100).toFixed(2)}%;border:1px dashed currentColor;border-right:0;border-bottom:0;background:#0003`; g.append(r); } } }
function fitPhone() {
  const [w, hh] = dims(), vertical = doc.format === 'story', z = +$('zoom').value / 100;
  frame.classList.toggle('phone', vertical && phone); frame.classList.toggle('guides', vertical && safe && !preview); frame.classList.toggle('social', vertical && phone); frame.classList.toggle('previewing', preview);
  const pad = vertical && phone ? 20 : 0, quickMode=document.body.classList.contains('qe-mode'), side=quickMode?68:48, vert=quickMode?16:48, scale = Math.max(.01, Math.min((board.clientWidth - side - pad) / w, (board.clientHeight - vert - pad) / hh)) * (quickMode?1:z);
  frame.style.width = Math.round(w * scale + pad) + 'px'; frame.style.height = Math.round(hh * scale + pad) + 'px';
}
new ResizeObserver(fitPhone).observe(board);

// ---------- wiring
const on = (id, fn) => $(id).addEventListener('click', fn);
// ---------- image engine and server review (department tools)
async function aiPost(fields) { const f = new FormData(); f.set('csrf', D.csrf); for (const [k, v] of Object.entries(fields)) f.set(k, v); const r = await fetch('image-job.php', { method: 'POST', body: f }); const j = await r.json(); if (!r.ok) throw new Error(j.error); return j.job; }
async function aiFollow(job, done) {
  const names = { queued: 'en cola', running: 'procesando', completed: 'lista', failed: 'error' };
  $('ai-status').textContent = `${job.label} · ${job.engine} · ${names[job.status] || job.status}${job.error ? ' — ' + job.error : ''}`;
  if (job.status === 'completed') { done(job.resource); return; }
  if (job.status === 'failed') return;
  setTimeout(async () => { try { const r = await fetch(`image-job.php?id=${job.id}&advance=1`); const j = await r.json(); aiFollow(j.job || job, done); } catch { aiFollow(job, done); } }, 2000);
}
document.querySelectorAll('[data-ai]').forEach(b => b.addEventListener('click', async () => {
  if (!D.editable) return;
  const op = b.dataset.ai, l = L(), prompt = $('ai-prompt').value.trim();
  const isSlot = l && l.type === 'rect' && (l.name || '').startsWith('slot:');
  if (op !== 'generate' && !(l && l.type === 'image' && l.resource)) { status('Selecciona una imagen de la biblioteca de la marca en el lienzo'); return; }
  if ((op === 'edit' || op === 'generate') && prompt.length < 3) { status('Escribe la instrucción o la descripción'); return; }
  const fields = { brand: D.brand, operation: op, prompt, format: doc.format, nonce: String(Date.now()) };
  if (op !== 'generate') fields.source = l.resource;
  try {
    const job = await aiPost(fields);
    const target = sel, pg = page;
    aiFollow(job, res => {
      D.resources.unshift({ id: res, original_name: job.label + ' #' + job.id }); renderMedia(); remember();
      const layer = doc.pages[pg].layers[target];
      if (op === 'generate' && !(isSlot && layer)) { doc.pages[pg].layers.unshift(make('image', { resource: res, x: 0, y: 0, w: DIMS[doc.format][0], h: DIMS[doc.format][1], fit: 'cover', name: 'image:generada' })); }
      else if (layer) { Object.assign(layer, { type: 'image', resource: res, asset: 0, name: (layer.name || '').replace(/^slot:/, 'image:') }); if (op === 'remove_bg' || op === 'outpaint') layer.fit = op === 'remove_bg' ? 'contain' : 'cover'; }
      refresh(); status('Imagen aplicada ✓');
    });
  } catch (e) { $('ai-status').textContent = e.message; }
}));
async function reviewCall(action) {
  const f = new FormData(); f.set('csrf', D.csrf); f.set('action', action); f.set('document', JSON.stringify(doc));
  const r = await fetch(location.pathname + '?id=' + D.id, { method: 'POST', body: f }); const j = await r.json(); if (!r.ok) throw new Error(j.error); return j;
}
function showQuality(q, extra = []) {
  const out = $('server-review-out'), p = document.createElement('p'); p.innerHTML = ''; p.textContent = `${q.score}/100 · ${q.summary}`;
  const ul = document.createElement('ul'); for (const t of extra) { const li = document.createElement('li'); li.textContent = '✓ ' + t; ul.append(li); }
  for (const i of q.issues) { if (i.level === 'info') continue; const li = document.createElement('li'); li.textContent = `Página ${i.page + 1}${i.layer ? ' · ' + i.layer : ''}: ${i.message}`; li.className = i.level; ul.append(li); }
  out.replaceChildren(p, ul);
}
$('server-review').onclick = async () => { try { showQuality((await reviewCall('review')).quality); } catch (e) { status(e.message); } };
$('server-autofix').onclick = async () => { if (!D.editable) return; try { const j = await reviewCall('autofix'); remember(); doc = normalize(j.document); page = Math.min(page, doc.pages.length - 1); sel = -1; refresh(); showQuality(j.quality, j.changes); } catch (e) { status(e.message); } };
let preparingDesign=false;
async function prepareDesign(){
  if(!D.editable||preparingDesign)return;
  preparingDesign=true;const b=$('attach'),other=$('server-export'),out=$('server-export-out');b.disabled=true;other.disabled=true;
  const say=message=>{status(message);out.textContent=message;};
  try{
    if(!await save())throw Error('No se pudo guardar la última versión. Revisa el aviso de guardado y vuelve a intentarlo.');
    say('Preparando las páginas…');
    const data=new FormData();data.set('csrf',D.csrf);data.set('action','server_export');data.set('revision',String(rev));data.set('document','{}');
    const send=async force=>{if(force)data.set('force','1');const r=await fetch(location.pathname+'?id='+D.id,{method:'POST',body:data});return [r,await r.json()];};
    let [r,result]=await send(false);
    if(r.status===409&&result.quality){showQuality(result.quality);if(!confirm('El diseño tiene avisos de calidad. ¿Preparar igualmente para revisar, sin publicar?')){say('Exportación cancelada. Corrige los avisos o prueba otra composición.');return;}[r,result]=await send(true);}
    if(!r.ok)throw Error(result.error||'No se pudo preparar el diseño.');
    if(dirty){say('Se preparó la versión guardada. Tienes cambios posteriores; guárdalos antes de continuar.');return;}
    location.assign('publish-review.php?id='+D.id);
  }catch(e){say(e.message||'No se pudo preparar el diseño.');}finally{preparingDesign=false;b.disabled=false;other.disabled=false;}
}
$('server-export').onclick=prepareDesign;
document.querySelectorAll('[data-panel]').forEach(b => b.onclick = () => { document.querySelectorAll('.library .panel').forEach(p => p.hidden = p.id !== b.dataset.panel); document.querySelectorAll('[data-panel]').forEach(x => x.classList.toggle('active', x === b)); });
for (const [id, kind] of [['add-text', 'headline'], ['add-subtitle', 'subtitle'], ['add-body', 'body'], ['add-label', 'label'], ['add-list', 'list']]) { on(id, () => add(textPreset(kind))); $(id).draggable = true; $(id).addEventListener('dragstart', e => e.dataTransfer.setData('application/x-studio', 'text:' + kind)); }
on('add-rect', () => add(make('rect', { h: 300, color: C(1) })));
on('add-round', () => add(make('rect', { h: 400, radius: 48, color: '#ffffff' })));
on('add-circle', () => add(make('circle', { w: 320, h: 320, color: C(1) })));
on('add-line', () => add(make('line', { h: 8, color: C(0) })));
on('add-badge', () => add(make('circle', { w: 260, h: 260, color: C(1) })) || add(make('text', { w: 260, h: 120, size: 48, weight: 800, align: 'center', text: '-30%', color: '#ffffff' })));
document.querySelectorAll('[data-sticker]').forEach(b => { b.onclick = () => add(sticker(b.dataset.sticker)); b.draggable = true; b.addEventListener('dragstart', e => e.dataTransfer.setData('application/x-studio', 'sticker:' + b.dataset.sticker)); });
on('carousel-kit', carouselKit);
on('auto-caption',()=>autoDesign(false));on('auto-carousel',()=>autoDesign(true));
$('template-search').addEventListener('input',renderTemplates);$('template-category').addEventListener('change',renderTemplates);
on('focus-mode',()=>{const active=document.body.classList.toggle('focus-canvas');$('focus-mode').setAttribute('aria-pressed',String(active));fitPhone();});
const elements=[['Botón CTA','text',{text:'Tu llamada a la acción',bg:C(0),color:'#ffffff',font:'modern',radius:14,w:700,h:112,size:48,align:'center',weight:700}],['Fila de panel','rect',{color:'#205443',w:820,h:100,radius:5}],['Etiqueta de estado','text',{text:'ESTADO',bg:'#f4d45a',color:'#123d30',w:260,h:70,size:30,align:'center',radius:8,weight:800}],['Separador tiza','line',{w:820,h:4,color:'#f8f6e8'}],['Avión','text',{text:'✈',font:'modern',size:100,w:160,h:130}],['Dirección','text',{text:'↗',size:100,w:150,h:130}],['Aviso','text',{text:'!',size:110,w:100,h:140,color:'#f4d45a',weight:800}],['Marco','rect',{color:C(2),stroke:C(0),strokeWidth:12,radius:20}],['Píldora','rect',{radius:150,h:140,color:C(1)}],['Punto','circle',{w:90,h:90,color:C(1)}],['Anillo','circle',{w:240,h:240,color:C(2),stroke:C(0),strokeWidth:16}],['Separador','line',{h:8,color:C(0)}],['Tarjeta','rect',{h:320,radius:30,color:'#ffffff'}],['Flecha','text',{text:'→',size:160,w:240,h:200}],['Estrella','text',{text:'✦',size:160,w:220,h:200}],['Comillas','text',{text:'“',font:'editorial',size:200,w:240,h:240}],['Check','text',{text:'✓',size:130,w:200,h:180}],['Número','text',{text:'1',size:140,w:260,h:200}],['Etiqueta','text',{text:'NUEVO',size:48,w:360,h:100,bg:C(1),align:'center'}]];
for(const [index,[label,type,props]] of elements.entries()){const b=h('button',{type:'button',disabled:!D.editable,draggable:D.editable},h('span',{textContent:props.text||({rect:'▰',circle:'●',line:'━'}[type])}),h('small',{textContent:label}));b.onclick=()=>add(make(type,{name:label,...props}));b.addEventListener('dragstart',e=>{if(D.editable)e.dataTransfer.setData('application/x-studio','element:'+index);});$('element-catalog').append(b);}

$('upload').onchange = e => { upload(e.target.files); e.target.value = ''; };
on('duplicate', () => { if (L()) add({ ...clone(L()), x: L().x + 30, y: L().y + 30, locked: false }); });
on('remove', () => { if (L() && !L().locked) { remember(); P().layers.splice(sel, 1); sel = -1; refresh(); } });
on('prev', () => { page = Math.max(0, page - 1); sel = -1; refresh(); });
on('next', () => { page = Math.min(doc.pages.length - 1, page + 1); sel = -1; refresh(); });
on('add-page', () => { if (doc.pages.length >= 20) return status('Máximo 20 páginas'); remember(); doc.pages.splice(page + 1, 0, { ...blankPage(), background: P().background, background2: P().background2 }); page++; sel = -1; refresh(); });
on('duplicate-page', () => { if (doc.pages.length >= 20) return status('Máximo 20 páginas'); remember(); doc.pages.splice(page + 1, 0, clone(P())); page++; sel = -1; refresh(); });
on('delete-page', () => { if (doc.pages.length > 1 && confirm('¿Eliminar esta página?')) { remember(); doc.pages.splice(page, 1); page = Math.min(page, doc.pages.length - 1); sel = -1; refresh(); } });
on('undo', () => { if (!undo.length) return; redo.push(JSON.stringify(doc)); doc = JSON.parse(undo.pop()); page = Math.min(page, doc.pages.length - 1); sel = -1; markDirty(); refresh(); });
on('redo', () => { if (!redo.length) return; undo.push(JSON.stringify(doc)); doc = JSON.parse(redo.pop()); page = Math.min(page, doc.pages.length - 1); sel = -1; markDirty(); refresh(); });
on('save', save); on('attach', attach);
on('export-menu', () => { const m = document.querySelector('.menu-list'); m.hidden = !m.hidden; });
document.addEventListener('click', e => { if (!e.target.closest('.menu')) document.querySelector('.menu-list').hidden = true; });
on('export', () => exportPages(false, false)); on('export-png', () => exportPages(false, true)); on('export-all', () => exportPages(true, false));
// Recompose a page for another frame: full-bleed layers fill it, everything else moves as one group at a single scale,
// so circles stay round, spacing survives and the text block does not drift apart.
function reflowPage(pg,old,next){
  const [W,H]=old,[NW,NH]=next,k=Math.min(NW/W,NH/H),offX=(NW-W*k)/2,offY=(NH-H*k)*.42;
  const axis=(at,size,full,nextFull,off)=>{const start=at<=2,end=at+size>=full-2,a=at*k+off,z=(at+size)*k+off;return start&&end?[Math.min(at*k,0),Math.max(nextFull,nextFull+(at+size-full)*k)]:start?[Math.min(at*k,0),z]:end?[a,nextFull+(at+size-full)*k]:[a,z];};
  for(const l of pg.layers){
    if(l.type==='text'){l.size=Math.max(8,Math.round(l.size*k));l.letterSpacing=l.letterSpacing*k;}
    const shaped=l.type==='circle'||(l.mask&&!/^slant/.test(l.mask))||l.type==='text'||l.type==='sticker'||l.rotation;
    let [x0,x1]=axis(l.x,l.w,W,NW,offX),[y0,y1]=axis(l.y,l.h,H,NH,offY);
    if(shaped){
      x0=l.x*k+offX;y0=l.y*k+offY;let w=l.w*k,hh=l.h*k;
      // A cropped shape that left the page keeps leaving it, growing in proportion.
      if(l.type!=='text'&&l.type!=='sticker'){const need=Math.max(1,l.y+l.h>=H-2?(NH-y0)/hh:1,l.x+l.w>=W-2&&offX>0?(NW-x0)/w:1);if(need>1){x0-=w*(need-1)/2;w*=need;hh*=need;}}
      x1=x0+w;y1=y0+hh;
    }
    l.x=Math.round(x0);l.y=Math.round(y0);l.w=Math.max(1,Math.round(x1-x0));l.h=Math.max(1,Math.round(y1-y0));
  }
  return pg;
}
$('format').onchange = () => {
  const format=$('format').value;if(!DIMS[format]||format===doc.format)return;
  remember();const old=dims(),next=DIMS[format];for(const pg of doc.pages)reflowPage(pg,old,next);
  doc.format=format;renderTemplates();refresh();
};
$('background').onchange = () => { remember(); P().background = $('background').value; refresh(); };
$('background2').onchange = () => { remember(); P().background2 = $('background2').value; $('gradient').checked = true; refresh(); };
$('gradient').onchange = () => { remember(); P().background2 = $('gradient').checked ? $('background2').value : ''; refresh(); };
$('zoom').oninput = () => { fitPhone(); $('zoom-value').textContent = $('zoom').value + '%'; };
for (const [id, fn, val] of [['phone-toggle', () => phone = !phone, () => phone], ['safe-toggle', () => safe = !safe, () => safe], ['preview-toggle', () => { preview = !preview; sel = preview ? -1 : sel; }, () => preview]]) on(id, () => { fn(); $(id).setAttribute('aria-pressed', String(val())); fitPhone(); draw(); });
document.addEventListener('keydown', e => {
  if (document.querySelector('.ssp-dialog[open]') || /INPUT|TEXTAREA|SELECT/.test(e.target.tagName)) return;
  const mod = e.ctrlKey || e.metaKey, key = e.key.toLowerCase();
  if (mod && key === 's') { e.preventDefault(); save(); return; }
  if (mod && key === 'z') { e.preventDefault(); $(e.shiftKey ? 'redo' : 'undo').click(); return; }
  if (mod && key === 'y') { e.preventDefault(); $('redo').click(); return; }
  if (mod && key === 'd') { e.preventDefault(); $('duplicate').click(); return; }
  if (e.key === 'Escape') { sel = -1; refresh(); return; }
  if ((e.key === 'Delete' || e.key === 'Backspace') && L()) { e.preventDefault(); $('remove').click(); return; }
  const step = e.shiftKey ? 10 : 1, mv = { ArrowLeft: [-step, 0], ArrowRight: [step, 0], ArrowUp: [0, -step], ArrowDown: [0, step] }[e.key];
  if (mv && L() && !L().locked) { e.preventDefault(); remember(); L().x += mv[0]; L().y += mv[1]; refresh(); }
});
window.addEventListener('beforeunload', e => { if (dirty && D.editable) { e.preventDefault(); e.returnValue = ''; } });
if (!D.editable) { ['save', 'attach', 'undo', 'redo', 'add-page', 'duplicate-page', 'delete-page', 'duplicate', 'remove'].forEach(id => $(id).disabled = true); status('Solo lectura'); }
$('center-layer').onclick=()=>{if(!D.editable||!L()||L().locked)return;remember();const [w,h]=dims();L().x=Math.round((w-L().w)/2);L().y=Math.round((h-L().h)/2);refresh();};
$('copy-page-style').onclick=()=>{if(!D.editable)return;remember();const {background,background2}=P();for(const p of doc.pages){p.background=background;p.background2=background2;}refresh();};
document.getElementById('refresh-external-images')?.addEventListener('click',async()=>{try{const r=await fetch(location.pathname+'?id='+D.id+'&library_refresh=1',{cache:'no-store'});if(!r.ok)throw Error();const j=await r.json();if(!Array.isArray(j.resources))throw Error();D.resources=j.resources;renderMedia();status('Biblioteca actualizada');}catch{status('No se pudo actualizar la biblioteca');}});
on('quick-add-text',()=>add(textPreset('body')));on('quick-add-image',()=>openPanel('resources'));on('quick-add-shape',()=>openPanel('elements'));
on('quick-add-cta',()=>{if(!D.editable||preview)return;const [W,H]=dims();const x=Math.round(W*.2),y=Math.round(H*.67),w=Math.round(W*.6),h=Math.round(W*.105);add(make('text',{name:'Botón editable',text:'Descubre más',x,y,w,h,size:Math.round(W*.04),align:'center',weight:700,color:'#ffffff',bg:'#171717',radius:Math.round(h*.23),lineHeight:1}));});
on('quick-add-emoji',()=>openPanel('stickers'));on('quick-add-avatar',()=>{openPanel('resources');status('Selecciona una imagen de avatar de esta marca y colócala en primer plano.');});
const socialPreview = window.StudioSocialPreview;
$('social-preview-open')?.addEventListener('click',()=>{
 if(!socialPreview)return;
 const kind=D.publicationFormat==='story'?'story':doc.pages.length>1?'carousel':'post';
 socialPreview.open({profiles:D.previewProfiles,platform:D.platform,kind,account:D.brandName||'Tu marca',accounts:D.socialAccounts,avatar:KIT.logo?'resources.php?file='+encodeURIComponent(KIT.logo):null,caption:D.caption||'',count:doc.pages.length,index:page,sourceAspect:({square:'1:1',portrait:'4:5',story:'9:16',wide:'16:9',landscape:'1.91:1'})[doc.format],renderMedia:(i,host,target)=>{const out=document.createElement('canvas');const format=({'1:1':'square','4:5':'portrait','9:16':'story','16:9':'wide','1.91:1':'landscape'})[target.aspect];const size=DIMS[format]||dims();render(out,reflowPage(clone(doc.pages[i]),dims(),size),false,size);host.append(out);}});
});
if(D.start)openPanel('templates');renderTemplates(); renderMedia(); renderBrand(); refresh();
if(window.StudioQuickEditor&&D.editable){
 const quickLibrary=(name,api)=>{openPanel(name);api.open('library');};
 const quickProperties=(api)=>{api.open('inspector');};
 let snapshotBusy=false;
 async function videoSnapshot(){if(snapshotBusy||!D.editable)return;if(!confirm('Crear una copia audiovisual de las páginas guardadas para añadir música, voz y efectos. El diseño original seguirá editable e intacto. ¿Continuar?'))return;
  snapshotBusy=true;try{if(!await save())throw Error('Guarda el diseño antes de continuar.');const data=new FormData();data.set('csrf',D.csrf);data.set('action','video_snapshot');data.set('revision',String(rev));status('Preparando copia audiovisual…');const r=await fetch(location.pathname+'?id='+D.id,{method:'POST',body:data});const j=await r.json();if(!r.ok||!j.job)throw Error(j.error||'No se pudo crear el vídeo.');if(dirty){status('Copia creada con la versión guardada. Tus cambios posteriores siguen en el diseño.');return;}location.assign('reel.php?id='+encodeURIComponent(j.job)+'&tool=music');}catch(e){status(e.message);}finally{snapshotBusy=false;}
 }
 const addQuickText=()=>{const [W,H]=dims();add(make('text',{text:'Escribe aquí',x:Math.round(W*.12),y:Math.round(H*.4),w:Math.round(W*.76),h:Math.round(W*.18),size:Math.round(W*.075),align:'center',color:'#ffffff',shadow:true,weight:800}));};
 const quickText=(api)=>{if(preview){$('preview-toggle').click();}openPanel('quick-edit');api.open('library');$('quick-texts')?.querySelector('textarea:not(:disabled)')?.focus();};
 const moreText=h('button',{type:'button',textContent:'Añadir otro texto',className:'qe-extra tile'});moreText.onclick=()=>{if(P().layers.length>=60)return status('Máximo 60 elementos por página');addQuickText();$('text')?.focus();$('text')?.select();};
 const ensureMore=()=>{if(!$('inspector').contains(moreText))$('inspector').append(moreText);};ensureMore();new MutationObserver(ensureMore).observe($('inspector'),{childList:true});
 let previousView=null;
 $('stickers').prepend(window.StudioQuickEditor.emojiGrid(emoji=>{if(!D.editable||preview)return;const [W,H]=dims();const size=Math.round(W*.13);add(make('text',{name:'Emoji '+emoji,text:emoji,x:Math.round(W*.4),y:Math.round(H*.42),w:Math.round(W*.2),h:Math.round(W*.2),size,align:'center',color:'#ffffff',shadow:false}));quick?.close();}));
 quick=window.StudioQuickEditor.mount({root:document.body,header:document.querySelector('.top'),stage:document.querySelector('.stage'),host:board,editable:D.editable,panels:[$('inspector'),document.querySelector('.library')],
  onMode:mode=>{if(mode){previousView={phone,safe};phone=false;safe=false;preview=false;document.body.classList.remove('focus-canvas');$('focus-mode').setAttribute('aria-pressed','false');}else if(previousView){({phone,safe}=previousView);previousView=null;}$('phone-toggle').setAttribute('aria-pressed',String(phone));$('safe-toggle').setAttribute('aria-pressed',String(safe));$('preview-toggle').setAttribute('aria-pressed',String(preview));fitPhone();draw();},
  onResize:fitPhone,
  tools:[
   {icon:'Aa',label:'Añadir o editar texto',short:'Texto',action:quickText},
   {icon:'♫',label:'Crear versión con música y efectos',short:'Música',action:videoSnapshot},
   {icon:'☺',label:'Emojis y stickers',short:'Stickers',action:a=>quickLibrary('stickers',a)},
   {icon:'▧',label:'Imágenes y recursos',short:'Imagen',action:a=>quickLibrary('resources',a)},
   {icon:'✦',label:'Filtros y propiedades',short:'Efectos',action:a=>{if(!L()){const i=P().layers.findIndex(l=>l.type==='image'&&!l.hidden&&!l.locked);if(i>=0){sel=i;refresh();}}quickProperties(a);}},
   {icon:'◐',label:'Fondo y formato',short:'Fondo',action:a=>quickLibrary('page-settings',a)},
   {icon:'◇',label:'Formas y elementos',short:'Formas',action:a=>quickLibrary('elements',a)},
   {icon:'✧',label:'Herramientas de IA',short:'IA',action:a=>quickLibrary('ai-image',a)},
   {icon:'▦',label:'Plantillas',short:'Plantilla',action:a=>quickLibrary('templates',a)},
   {icon:'⚙',label:'Propiedades y capas',short:'Capas',action:quickProperties},
   {icon:'◉',label:'Vista en redes',short:'Vista',action:()=> $('social-preview-open').click()}
  ],
  actions:[['Guardar',()=> $('save').click(),false],['Revisar y programar',()=> $('attach').click(),true]]
 });

}

const captionField=$('quick-caption');let captionTimer=null,captionPending=Promise.resolve();
 function saveCaption(){clearTimeout(captionTimer);if(!captionField||!D.editable)return Promise.resolve();const value=captionField.value;captionPending=captionPending.catch(()=>{}).then(async()=>{const f=new FormData();f.set('csrf',D.csrf);f.set('action','caption');f.set('caption',value);const r=await fetch(location.pathname+'?id='+D.id,{method:'POST',body:f});const data=await r.json();if(!r.ok)throw Error(data.error||'No se pudo guardar el texto');D.caption=value;$('quick-caption-status').textContent='Texto guardado';}).catch(e=>{$('quick-caption-status').textContent=e.message;});return captionPending;}
 if(captionField&&D.editable){captionField.addEventListener('input',()=>{clearTimeout(captionTimer);$('quick-caption-status').textContent='Cambios sin guardar';captionTimer=setTimeout(saveCaption,650);});captionField.addEventListener('change',saveCaption);}
 fontsReady.then(() => { draw(); renderThumbs(); });
if (D.start) status('Empieza eligiendo una plantilla o añade un texto');
})();
