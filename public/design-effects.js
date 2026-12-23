/* Layer effects for the design canvas. Mirrors src/DesignEffects.php: same outlines, same texture
 * arithmetic and same highlight rules, so editor, preview and server export show one composition. */
(global => {
'use strict';
const TAU = Math.PI * 2;
function maskPoints(mask, w, h) {
  let p = [];
  const polar = (r, n = 120) => {
    const raw = []; let x0 = Infinity, y0 = Infinity, x1 = -Infinity, y1 = -Infinity;
    for (let i = 0; i < n; i++) { const t = TAU * i / n, x = r(t) * Math.cos(t), y = r(t) * Math.sin(t); raw.push([x, y]); x0 = Math.min(x0, x); x1 = Math.max(x1, x); y0 = Math.min(y0, y); y1 = Math.max(y1, y); }
    p = raw.map(([x, y]) => [(x - x0) / (x1 - x0) * w, (y - y0) / (y1 - y0) * h]);
  };
  const hash = i => { const v = Math.sin(i * 12.9898) * 43758.5453; return v - Math.floor(v); };
  switch (mask) {
    case 'circle': polar(() => 1); break;
    case 'blob': polar(t => 1 + .11 * Math.sin(2 * t + .6) + .08 * Math.sin(3 * t + 2.1)); break;
    case 'pebble': polar(t => 1 / Math.pow(Math.pow(Math.abs(Math.cos(t)), 3.2) + Math.pow(Math.abs(Math.sin(t)), 3.2), 1 / 3.2) * (1 + .05 * Math.sin(t + .8))); break;
    case 'burst': polar(t => { const k = t * 9 / Math.PI; return 1 - .09 * (1 - Math.abs(2 * (k - Math.floor(k)) - 1)); }, 216); break;
    case 'arch': { const r = Math.min(w / 2, h); p = [[0, h]]; for (let i = 0; i <= 60; i++) { const t = Math.PI + Math.PI * i / 60; p.push([w / 2 + w / 2 * Math.cos(t), r + r * Math.sin(t)]); } p.push([w, h]); break; }
    case 'leaf': { const r = Math.min(w, h) * .5; p = [[0, 0], [w - r, 0]]; for (let i = 0; i <= 30; i++) { const t = -Math.PI / 2 + Math.PI / 2 * i / 30; p.push([w - r + r * Math.cos(t), r + r * Math.sin(t)]); } p.push([w, h], [r, h]); for (let i = 0; i <= 30; i++) { const t = Math.PI / 2 + Math.PI / 2 * i / 30; p.push([r + r * Math.cos(t), h - r + r * Math.sin(t)]); } break; }
    case 'quarter': p = [[0, h]]; for (let i = 0; i <= 60; i++) { const t = -Math.PI / 2 + Math.PI / 2 * i / 60; p.push([w * Math.cos(t), h + h * Math.sin(t)]); } break;
    case 'slantRight': p = [[0, 0], [w, 0], [w * .82, h], [0, h]]; break;
    case 'slantLeft': p = [[w * .18, 0], [w, 0], [w, h], [0, h]]; break;
    case 'slantBottom': p = [[0, 0], [w, 0], [w, h * .86], [0, h]]; break;
    case 'slantTop': p = [[0, h * .14], [w, 0], [w, h], [0, h]]; break;
    case 'wave': p = [[0, 0], [w, 0]]; for (let i = 60; i >= 0; i--) p.push([w * i / 60, h * (.95 + .05 * Math.sin(3 * Math.PI * i / 60 + .5))]); break;
    case 'torn': { p = [[0, 0], [w, 0]]; const d = Math.min(26 * w / 1080 + 6, h * .05); for (let i = 90; i >= 0; i--) p.push([w * i / 90, h - d * hash(i + 1)]); break; }
    default: p = [[0, 0], [w, 0], [w, h], [0, h]];
  }
  return p;
}
function tracePath(c, mask, x, y, w, h) { c.beginPath(); maskPoints(mask, w, h).forEach(([px, py], i) => i ? c.lineTo(x + px, y + py) : c.moveTo(x + px, y + py)); c.closePath(); }

const TILE = { grain: 160, dots: 22, lines: 26, grid: 90 };
function textureAlpha(texture, x, y) {
  if (texture === 'grain') {
    let n = (Math.imul(x, 374761393) + Math.imul(y, 668265263)) >>> 0;
    n = Math.imul((n ^ (n >>> 13)) >>> 0, 1274126177) >>> 0;
    return ((n ^ (n >>> 16)) & 255) / 255 * .55;
  }
  if (texture === 'dots') return Math.max(0, Math.min(1, 4.5 - Math.hypot(x - 10.5, y - 10.5)));
  if (texture === 'lines') return (x + y) % 26 < 3 ? 1 : 0;
  if (texture === 'grid') return x < 2 || y < 2 ? 1 : 0;
  return 0;
}
const rgb = hex => [1, 3, 5].map(i => parseInt(hex.slice(i, i + 2), 16));
const tiles = new Map();
function textureTile(texture, color) {
  const key = texture + color; if (tiles.has(key)) return tiles.get(key);
  const n = TILE[texture], t = document.createElement('canvas'); t.width = t.height = n;
  const c = t.getContext('2d'), d = c.createImageData(n, n), [r, g, b] = rgb(color);
  for (let y = 0; y < n; y++) for (let x = 0; x < n; x++) { const i = (y * n + x) * 4; d.data[i] = r; d.data[i + 1] = g; d.data[i + 2] = b; d.data[i + 3] = Math.round(255 * textureAlpha(texture, x, y)); }
  c.putImageData(d, 0, 0); tiles.set(key, t); return t;
}
function paintTexture(c, l, x, y) {
  c.save(); if (l.mask) { tracePath(c, l.mask, x, y, l.w, l.h); c.clip(); }
  c.translate(x, y); c.fillStyle = c.createPattern(textureTile(l.texture, l.color), 'repeat'); c.fillRect(0, 0, l.w, l.h); c.restore();
}
const smooth = v => v * v * (3 - 2 * v), hex2 = a => Math.round(a * 255).toString(16).padStart(2, '0');
function fadeFill(c, l, x, y) {
  const g = l.fade === 'left' || l.fade === 'right' ? c.createLinearGradient(x, 0, x + l.w, 0) : c.createLinearGradient(0, y, 0, y + l.h), flip = l.fade === 'up' || l.fade === 'left';
  for (let i = 0; i <= 8; i++) { const p = i / 8; g.addColorStop(flip ? 1 - p : p, l.color + hex2(smooth(p))); }
  c.fillStyle = g; c.fillRect(x, y, l.w, l.h);
}
function radialFill(c, l, x, y) {
  c.save(); c.beginPath(); c.rect(x, y, l.w, l.h); c.clip(); c.translate(x + l.w / 2, y + l.h / 2); c.scale(l.w / 2, l.h / 2);
  const g = c.createRadialGradient(0, 0, 0, 0, 0, 1.3); g.addColorStop(0, l.color + '00');
  for (let i = 0; i <= 8; i++) g.addColorStop((.35 + .95 * i / 8) / 1.3, l.color + hex2(smooth(i / 8)));
  c.fillStyle = g; c.fillRect(-1, -1, 2, 2); c.restore();
}
function paintFade(c, l, x, y) {
  c.save(); if (l.mask) { tracePath(c, l.mask, x, y, l.w, l.h); c.clip(); }
  if (l.fade === 'radial') radialFill(c, l, x, y); else fadeFill(c, l, x, y);
  c.restore();
}
/** Soft shadow of the outline. Drawn from far outside the canvas so only the shadow itself is painted. */
function paintDepth(c, l) {
  const blur = Math.min(90, 26 + .06 * Math.min(l.w, l.h)), far = 20000, m = c.getTransform();
  c.save(); c.shadowColor = `rgba(0,0,0,${.55 * l.depth})`; c.shadowBlur = blur * 1.6 * Math.hypot(m.a, m.b); c.shadowOffsetX = far; c.shadowOffsetY = blur * .45 * Math.hypot(m.a, m.b);
  // Shadow offsets ignore the transform, so the outline is moved in device space.
  c.setTransform(m.a, m.b, m.c, m.d, m.e - far, m.f);
  c.fillStyle = '#000'; const mask = l.type === 'circle' ? 'circle' : l.mask; tracePath(c, mask, -l.w / 2, -l.h / 2, l.w, l.h); c.fill(); c.restore();
}
/** Duotone copy of a picture at a bounded size: dark + (light - dark) × grey. */
const duo = new WeakMap();
function duotone(image, l) {
  const key = [l.duoDark, l.duoLight, l.brightness, l.contrast, l.saturate].join('|'), store = duo.get(image) || new Map(); duo.set(image, store);
  if (store.has(key)) return store.get(key);
  const k = Math.min(1, 1600 / Math.max(image.naturalWidth, image.naturalHeight)), t = document.createElement('canvas'); t.width = Math.round(image.naturalWidth * k); t.height = Math.round(image.naturalHeight * k);
  const c = t.getContext('2d'), a = rgb(l.duoDark), b = rgb(l.duoLight);
  c.filter = `brightness(${l.brightness}) contrast(${l.contrast}) saturate(${l.saturate}) grayscale(1)`; c.drawImage(image, 0, 0, t.width, t.height); c.filter = 'none';
  c.globalCompositeOperation = 'multiply'; c.fillStyle = `rgb(${b.map((v, i) => Math.max(0, v - a[i])).join()})`; c.fillRect(0, 0, t.width, t.height);
  c.globalCompositeOperation = 'lighter'; c.fillStyle = `rgb(${a.join()})`; c.fillRect(0, 0, t.width, t.height);
  if (store.size > 6) store.clear(); store.set(key, t); return t;
}
/** Per wrapped line: [text, highlighted] parts. A phrase no longer present highlights nothing. */
function highlightSegments(lines, phrase) {
  const out = lines.map(l => [[l, false]]); phrase = phrase.trim().replace(/\s+/g, ' '); if (!phrase) return out;
  const at = lines.join(' ').toLocaleLowerCase().indexOf(phrase.toLocaleLowerCase()); if (at < 0) return out;
  const end = at + phrase.length; let offset = 0;
  lines.forEach((line, i) => { const a = Math.max(0, Math.min(line.length, at - offset)), b = Math.max(0, Math.min(line.length, end - offset)); if (b > a) out[i] = [[line.slice(0, a), false], [line.slice(a, b), true], [line.slice(b), false]].filter(s => s[0]); offset += line.length + 1; });
  return out;
}
/** Marker and underline go below the glyphs and coloured words replace the plain line. Returns false when the line has no highlight. */
function paintHighlight(c, l, line, parts, left, top) {
  if (!parts.some(p => p[1])) return false;
  // With textBaseline 'top', the foot of an H is exactly the alphabetic baseline.
  const base = top + c.measureText('H').actualBoundingBoxDescent; let prefix = '';
  const align = c.textAlign; c.textAlign = 'left';
  const spots = parts.map(([text, on]) => { const at = left + (c.measureText(prefix + text).width - c.measureText(text).width); prefix += text; return [text, on, at]; });
  c.save(); c.shadowColor = 'transparent'; c.fillStyle = l.highlightColor;
  for (const [text, on, at] of spots) if (on) { const w = c.measureText(text.trimEnd()).width; if (l.highlightStyle === 'marker') c.fillRect(at - l.size * .1, base - l.size * .8, w + l.size * .2, l.size); if (l.highlightStyle === 'underline') c.fillRect(at, base + l.size * .1, w, l.size * .09); }
  c.restore();
  if (l.highlightStyle === 'color') for (const [text, on, at] of spots) { c.save(); c.fillStyle = on ? l.highlightColor : l.color; c.fillText(text, at, top); c.restore(); }
  else c.fillText(line, left, top);
  c.textAlign = align; return true;
}
global.DesignEffects = { maskPoints, tracePath, textureAlpha, paintTexture, paintFade, paintDepth, duotone, highlightSegments, paintHighlight };
})(typeof window === 'undefined' ? globalThis : window);
