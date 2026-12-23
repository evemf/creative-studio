/*!
 * Hormigas de fondo · Eveliax Creative Studio
 * Animación original del logotipo, sin dependencias, adaptada al login.
 */
(() => {
  'use strict';
  const ESCALA = 1, RADIO = 150, CANTIDAD = 0;
  const TAU = Math.PI * 2, azar = (a, b) => a + Math.random() * (b - a);
  const limita = (x, a, b) => Math.min(b, Math.max(a, x));
  const giro = a => Math.atan2(Math.sin(a), Math.cos(a));

  /* Anatomía, medida sobre la hormiga del logotipo. x = hacia delante */
  const PATAS = [
    { c: [50, 48], p: [270, 215], d: -1, g: 0, f: 135, t: 200 },
    { c: [-5, 58], p: [-15, 325], d: -1, g: 1, f: 130, t: 182 },
    { c: [-92, 40], p: [-350, 245], d: 1, g: 0, f: 135, t: 225 }
  ].flatMap(q => [1, -1].map(l => ({ cx: q.c[0], cy: q.c[1] * l, px: q.p[0], py: q.p[1] * l, d: q.d * l, f: q.f, t: q.t, g: l > 0 ? q.g : 1 - q.g })));
  const CICLO = 270, APOYO = 0.56;
  const NEGRO = '#17171a', ORO = '#e2a51c';

  let lienzo, cx, ancho = 0, alto = 0, dpr = 1, hormigas = [], cuerpos = [], obstaculos = [];
  let marcha = false, previo = 0, raf = 0, oculto = false, boton = null, quiere = true;
  const dedo = { activo: false, x: 0, y: 0, ax: 0, ay: 0, t: 0, hasta: Infinity, tactil: false, vx: 0, vy: 0, v: 0 };

  /* Cuerpo: se pinta una vez por tamaño y luego solo se copia */
  function pintaCuerpo(k) {
    const e = k * dpr, W = Math.ceil(1000 * e), H = Math.ceil(300 * e);
    const capa = fn => {
      const c = document.createElement('canvas'); c.width = W; c.height = H;
      const g = c.getContext('2d'); g.scale(e, e); g.translate(560, 150); fn(g); return c;
    };
    const bola = (g, x, y, rx, ry) => {
      const q = g.createRadialGradient(x + rx * .22, y - ry * .3, 2, x, y, Math.max(rx, ry) * 1.05);
      q.addColorStop(0, '#5d5d64'); q.addColorStop(.38, '#2b2b30'); q.addColorStop(1, '#0b0b0d');
      g.fillStyle = q; g.beginPath(); g.ellipse(x, y, rx, ry, 0, 0, TAU); g.fill();
    };
    const oro = (g, x0, y0, x1, y1) => {
      const q = g.createLinearGradient(x0, y0, x1, y1);
      q.addColorStop(0, '#b87708'); q.addColorStop(.45, '#ffe07a'); q.addColorStop(1, '#d08d0d'); return q;
    };
    const delante = capa(g => {
      bola(g, -107, 0, 46, 44); bola(g, 0, 0, 72, 68); bola(g, 140, 0, 72, 82);
      for (const l of [1, -1]) {
        g.save(); g.translate(158, 45 * l); g.rotate(-.5 * l);
        g.fillStyle = oro(g, -26, 0, 26, 0); g.beginPath(); g.ellipse(0, 0, 27, 14, 0, 0, TAU); g.fill(); g.restore();
      }
    });
    const detras = capa(g => {
      g.lineCap = 'round'; g.strokeStyle = NEGRO; g.lineWidth = 24;
      g.beginPath(); g.moveTo(-395, 0); g.lineTo(-450, 0); g.stroke();
      g.strokeStyle = ORO; g.lineWidth = 15; g.beginPath(); g.moveTo(-455, 0); g.lineTo(-510, 0); g.stroke();
      bola(g, -275, 0, 138, 100);
      g.fillStyle = oro(g, -380, 0, -165, 0); g.beginPath();
      g.moveTo(-160, -36); g.quadraticCurveTo(-275, -108, -388, -30); g.quadraticCurveTo(-275, -66, -160, -36); g.fill();
    });
    const sombra = capa(g => {
      g.filter = 'blur(' + 9 * e + 'px)'; g.fillStyle = 'rgba(60,42,12,.38)'; g.beginPath();
      for (const [x, rx, ry] of [[-275, 140, 100], [0, 80, 72], [140, 72, 80]]) { g.moveTo(x + rx, 0); g.ellipse(x, 0, rx, ry, 0, 0, TAU); }
      g.fill();
    });
    return { k, delante, detras, sombra };
  }

  function apoyo(h, q, avance) {
    const c = Math.cos(h.a), s = Math.sin(h.a), x = (q.px + avance) * h.k, y = q.py * h.k;
    return [h.x + c * x - s * y, h.y + s * x + c * y];
  }
  function nueva(x, y, i) {
    const b = cuerpos[i % cuerpos.length];
    const h = {
      b, k: b.k, x, y, a: azar(0, TAU), rumbo: 0, cola: 0, v: 0, paso: azar(24, 40) * (b.k / .056), fase: Math.random(),
      miedo: 0, huida: 0, susto: 0, reaccion: azar(0, .05), casa: null, vuelta: 0, brio: azar(.8, 1.2), pausa: 0, prox: azar(2, 12), s: azar(0, 99), pies: []
    };
    h.rumbo = h.cola = h.a;
    for (const q of PATAS) {
      const p = (h.fase + q.g * .5) % 1, f = apoyo(h, q, (p < APOYO ? .5 - p / APOYO : 0) * CICLO * APOYO);
      h.pies.push({ x: f[0], y: f[1], ox: f[0], oy: f[1], aire: false });
    }
    return h;
  }
  function puebla() {
    const n = CANTIDAD || Math.round(limita(ancho * alto / 11000, 28, 130));
    const col = Math.max(1, Math.round(Math.sqrt(n * ancho / alto))), fil = Math.ceil(n / col);
    const pisa = (x, y) => obstaculos.some(o => x > o.l - 34 && x < o.r + 34 && y > o.t - 34 && y < o.b + 34);
    hormigas = Array.from({ length: n }, (_, i) => {
      let x = (i % col + azar(.1, .9)) * ancho / col, y = (Math.floor(i / col) + azar(.1, .9)) * alto / fil;
      for (let j = 0; j < 12 && pisa(x, y); j++) { x = azar(0, ancho); y = azar(0, alto); }
      return nueva(x, y, i);
    });
  }

  function mueve(h, dt, t) {
    /* Miedo: distancia al tramo que ha recorrido el puntero */
    if (dedo.activo) {
      const dx = dedo.x - dedo.ax, dy = dedo.y - dedo.ay, l = dx * dx + dy * dy;
      const u = l ? limita(((h.x - dedo.ax) * dx + (h.y - dedo.ay) * dy) / l, 0, 1) : 1;
      const ex = h.x - dedo.ax - dx * u, ey = h.y - dedo.ay - dy * u, d = Math.hypot(ex, ey);
      const quieto = limita((t - dedo.t - .8) / 2, 0, 1);
      const impetu = Math.min(1, dedo.v / 1400);
      const r = RADIO * (dedo.tactil ? 1.15 : 1) * (1 + .7 * impetu) * (1 - .5 * quieto) * h.brio;
      if (d < r) {
        h.susto += dt;
        if (h.susto > h.reaccion) {
          const f = 1 - .4 * d / r;
          if (!h.casa) h.casa = [h.x, h.y];
          if (f > h.miedo - .15) {
            const m = d || 1, w = .6 * impetu, g = Math.sin(h.s * 7) * .25;
            h.huida = Math.atan2(ey / m + dedo.vy * w, ex / m + dedo.vx * w) + g;
          }
          h.vuelta = azar(4, 6); h.miedo = Math.max(h.miedo, f); h.pausa = 0;
        }
      } else h.susto = 0;
    }
    h.miedo = h.miedo > .02 ? h.miedo * Math.exp(-dt / .5) : 0;

    /* Paseo y retorno después del susto */
    h.prox -= dt;
    if (h.prox < 0 && !h.miedo) { h.pausa = azar(.4, 1.5); h.prox = azar(5, 16); }
    h.pausa = Math.max(0, h.pausa - dt);
    let meta = h.rumbo + .55 * Math.sin(t * .5 + h.s) + .3 * Math.sin(t * 1.3 + h.s * 2.1);
    h.rumbo += .12 * Math.sin(t * .17 + h.s * 3) * dt;
    let prisa = 1;
    if (h.casa && h.miedo < .15) {
      const dx = h.casa[0] - h.x, dy = h.casa[1] - h.y;
      h.vuelta -= dt;
      if (h.vuelta < 0 || Math.hypot(dx, dy) < 25) { h.casa = null; h.rumbo = h.a; }
      else { meta = Math.atan2(dy, dx) + .35 * Math.sin(t * 2 + h.s); prisa = 4; h.pausa = 0; }
    }

    /* Se esquivan entre ellas y rodean la tarjeta del login */
    let ax = 0, ay = 0;
    const hueco = 900 * h.k;
    for (const o of hormigas) {
      const dx = h.x - o.x, dy = h.y - o.y, d2 = dx * dx + dy * dy;
      if (o !== h && d2 < hueco * hueco && d2 > .01) {
        const d = Math.sqrt(d2), f = 1 - d / hueco; ax += dx / d * f; ay += dy / d * f;
        if (o.miedo > .6 && h.miedo < .3) { h.miedo = .42; h.huida = o.huida; h.pausa = 0; if (!h.casa) { h.casa = [h.x, h.y]; h.vuelta = azar(3, 5); } }
      }
    }
    for (const o of obstaculos) {
      const px = limita(h.x, o.l, o.r), py = limita(h.y, o.t, o.b), dx = h.x - px, dy = h.y - py, d = Math.hypot(dx, dy), m = 34;
      if (d < m) {
        if (d > .1) { ax += dx / d * 2.4 * (1 - d / m); ay += dy / d * 2.4 * (1 - d / m); }
        else { ay += h.y < (o.t + o.b) / 2 ? -2.4 : 2.4; }
      }
    }
    const e = Math.hypot(ax, ay);
    if (e > .02) {
      const w = Math.min(1, e * 1.3);
      meta = Math.atan2(Math.sin(meta) * (1 - w) + ay / e * w, Math.cos(meta) * (1 - w) + ax / e * w);
      if (e > .5) h.rumbo += giro(meta - h.rumbo) * Math.min(1, dt * 1.5);
    }
    if (h.miedo) { meta = meta + giro(h.huida - meta) * Math.min(1, h.miedo * 2.2); h.rumbo = h.a; }

    const dif = giro(meta - h.a), vira = 2.4 * prisa + 17 * h.miedo;
    if (!h.pausa) h.a += limita(dif * (4 + 10 * h.miedo), -vira, vira) * dt;
    const freno = h.miedo ? Math.max(.25, Math.cos(dif / 2)) : 1;
    const vm = (h.pausa ? 0 : h.paso * (prisa + 12 * h.miedo) * freno);
    h.v += (vm - h.v) * Math.min(1, dt * (h.miedo ? 11 : 5));
    if (h.miedo > .5) {
      const q = 300 * (h.miedo - .5) * dt; h.x += Math.cos(h.huida) * q; h.y += Math.sin(h.huida) * q;
    }
    h.x += Math.cos(h.a) * h.v * dt; h.y += Math.sin(h.a) * h.v * dt;
    h.cola += giro(h.a - h.cola) * Math.min(1, dt * 7);

    /* Al salir por un lado, entra otra por el opuesto */
    const m = 620 * h.k;
    let sx = 0, sy = 0;
    if (h.x < -m) sx = ancho + 2 * m; else if (h.x > ancho + m) sx = -ancho - 2 * m;
    if (h.y < -m) sy = alto + 2 * m; else if (h.y > alto + m) sy = -alto - 2 * m;
    if (sx || sy) { h.x += sx; h.y += sy; h.casa = null; for (const p of h.pies) { p.x += sx; p.ox += sx; p.y += sy; p.oy += sy; } }

    /* Marcha en trípode */
    const ciclo = CICLO * h.k * (1 + .45 * Math.min(1, h.v / 260));
    h.fase = (h.fase + h.v * dt / ciclo) % 1;
    PATAS.forEach((q, i) => {
      const p = h.pies[i], f = (h.fase + q.g * .5) % 1;
      if (f >= APOYO) {
        if (!p.aire) { p.aire = true; p.ox = p.x; p.oy = p.y; }
        const u = (f - APOYO) / (1 - APOYO), w = u * u * (3 - 2 * u), d = apoyo(h, q, ciclo / h.k * APOYO * .5);
        p.x = p.ox + (d[0] - p.ox) * w; p.y = p.oy + (d[1] - p.oy) * w;
      } else {
        p.aire = false;
        const d = apoyo(h, q, 0), ex = p.x - d[0], ey = p.y - d[1], l = Math.hypot(ex, ey), mx = 130 * h.k;
        if (l > mx) { p.x = d[0] + ex / l * mx; p.y = d[1] + ey / l * mx; }
      }
    });
  }

  function dibuja(h, t) {
    const k = h.k, c = Math.cos(h.a), s = Math.sin(h.a), W = 1000 * k, H = 300 * k, ox = -560 * k, oy = -150 * k;
    const capa = (img, a, dx, dy) => {
      const ca = Math.cos(a), sa = Math.sin(a);
      cx.setTransform(ca * dpr, sa * dpr, -sa * dpr, ca * dpr, (h.x + dx) * dpr, (h.y + dy) * dpr); cx.drawImage(img, ox, oy, W, H);
    };
    capa(h.b.sombra, h.a, 1.6, 2.6);
    cx.setTransform(c * k * dpr, s * k * dpr, -s * k * dpr, c * k * dpr, h.x * dpr, h.y * dpr);
    cx.lineCap = 'round'; cx.lineJoin = 'round';

    const negro = new Path2D(), oro = new Path2D(), bolas = new Path2D();
    PATAS.forEach((q, i) => {
      const p = h.pies[i], wx = (p.x - h.x) / k, wy = (p.y - h.y) / k;
      const fx = c * wx + s * wy, fy = -s * wx + c * wy;
      const dx = fx - q.cx, dy = fy - q.cy, d = limita(Math.hypot(dx, dy), 95, q.f + q.t - 4), a = Math.atan2(dy, dx);
      const b = Math.acos(limita((q.f * q.f + d * d - q.t * q.t) / (2 * q.f * d), -1, 1));
      const an = a - q.d * b, rx = q.cx + Math.cos(an) * q.f, ry = q.cy + Math.sin(an) * q.f;
      const tx = rx + (fx - rx) * .7, ty = ry + (fy - ry) * .7;
      negro.moveTo(q.cx, q.cy); negro.lineTo(rx, ry); negro.lineTo(tx, ty);
      oro.moveTo(tx, ty); oro.lineTo(fx, fy);
      bolas.moveTo(rx + 23, ry); bolas.arc(rx, ry, 23, 0, TAU);
    });
    /* Antenas */
    for (const l of [1, -1]) {
      const v = Math.sin(t * (h.pausa ? 9 : 5) + h.s + l) * 20 + Math.sin(t * 3.1 + h.s * l) * 14, m = h.miedo * 45;
      const ex = 268, ey = l * (62 + v * .4), px = 385 - m, py = l * (92 + m) + v;
      negro.moveTo(200, l * 30); negro.quadraticCurveTo(235, l * 60, ex, ey); negro.lineTo(ex + (px - ex) * .45, ey + (py - ey) * .45);
      oro.moveTo(ex + (px - ex) * .45, ey + (py - ey) * .45); oro.lineTo(px, py);
    }
    cx.strokeStyle = NEGRO; cx.lineWidth = 23; cx.stroke(negro);
    cx.strokeStyle = ORO; cx.lineWidth = 19; cx.stroke(oro);
    cx.fillStyle = ORO; cx.fill(bolas);

    const g = limita(giro(h.cola - h.a), -.5, .5), jx = -107 * k;
    const a2 = h.a + g, dx = c * jx - Math.cos(a2) * jx, dy = s * jx - Math.sin(a2) * jx;
    capa(h.b.detras, a2, dx, dy); capa(h.b.delante, h.a, 0, 0);
  }

  function pinta(t) {
    cx.setTransform(1, 0, 0, 1, 0, 0); cx.clearRect(0, 0, lienzo.width, lienzo.height);
    for (const h of hormigas) dibuja(h, t);
  }
  function avanza(dt) {
    reloj += dt;
    if (reloj > dedo.hasta) dedo.activo = false;
    const dx = dedo.x - dedo.ax, dy = dedo.y - dedo.ay, l = Math.hypot(dx, dy);
    dedo.v += ((dedo.activo ? l / dt : 0) - dedo.v) * Math.min(1, dt * 14);
    if (l > .5) { dedo.vx = dx / l; dedo.vy = dy / l; }
    for (const h of hormigas) mueve(h, dt, reloj);
    dedo.ax = dedo.x; dedo.ay = dedo.y;
    pinta(reloj);
  }
  let reloj = 0;
  function bucle(ms) {
    raf = requestAnimationFrame(bucle);
    const dt = Math.min(.05, (ms - previo) / 1000); previo = ms;
    if (dt > 0) avanza(dt);
  }
  function estado() {
    const debe = quiere && !document.hidden && !oculto;
    if (debe && !marcha) { marcha = true; previo = performance.now(); raf = requestAnimationFrame(bucle); }
    if (!debe && marcha) { marcha = false; cancelAnimationFrame(raf); dedo.activo = false; dedo.v = 0; }
    if (boton) {
      boton.textContent = quiere ? textos[0] : textos[1];
      boton.setAttribute('aria-pressed', String(!quiere));
    }
  }

  function mide() {
    const w = lienzo.clientWidth, a = lienzo.clientHeight, r = Math.min(2, window.devicePixelRatio || 1);
    if (!w || !a) return;
    const nuevo = r !== dpr || !cuerpos.length, cambia = Math.abs(w - ancho) > 80 || Math.abs(a - alto) > 160;
    if (!nuevo && w === ancho && a === alto) { mideObstaculos(); return; }
    ancho = w; alto = a; dpr = r; lienzo.width = Math.round(w * r); lienzo.height = Math.round(a * r);
    if (nuevo) {
      cuerpos = [.049, .056, .063].map(k => pintaCuerpo(k * ESCALA));
      hormigas.forEach((h, i) => { h.b = cuerpos[i % 3]; });
    }
    mideObstaculos();
    if (!hormigas.length || cambia) puebla();
    pinta(reloj);
  }
  function mideObstaculos() {
    obstaculos = [...document.querySelectorAll('[data-hormigas-evitar]'), ...(boton ? [boton] : [])].map(n => {
      const r = n.getBoundingClientRect(); return { l: r.left, r: r.right, t: r.top, b: r.bottom };
    });
  }
  const lengua = (document.documentElement.lang || 'es').slice(0, 2);
  const textos = { ca: ['Atura les formigues', 'Mou les formigues'], en: ['Pause the ants', 'Move the ants'] }[lengua] || ['Pausar hormigas', 'Mover hormigas'];

  function inicia() {
    // Solo el login contiene estos elementos. Estilos externos: CSP intacta.
    lienzo = document.querySelector('.auth-ants-canvas');
    boton = document.querySelector('.auth-ants-toggle');
    if (!lienzo || !boton || typeof Path2D === 'undefined') return;
    cx = lienzo.getContext('2d');
    if (!cx) return;
    const reduce = matchMedia('(prefers-reduced-motion: reduce)');
    let guardado = null; try { guardado = localStorage.getItem('eveliax-hormigas'); } catch (_) { /* sin almacenamiento */ }
    quiere = guardado ? guardado === 'si' : !reduce.matches;
    const cambio = e => { quiere = !e.matches; estado(); };
    if (reduce.addEventListener) reduce.addEventListener('change', cambio);
    else if (reduce.addListener) reduce.addListener(cambio);
    boton.hidden = false;
    boton.addEventListener('click', () => {
      quiere = !quiere; estado();
      try { localStorage.setItem('eveliax-hormigas', quiere ? 'si' : 'no'); } catch (_) { /* sin almacenamiento */ }
    });

    const pasa = (x, y, tactil) => {
      if (!marcha) return;
      if (!dedo.activo) { dedo.ax = x; dedo.ay = y; dedo.v = 0; }
      dedo.x = x; dedo.y = y; dedo.t = reloj; dedo.tactil = tactil; dedo.activo = true; dedo.hasta = Infinity;
    };
    const fuera = () => { dedo.activo = false; }, o = { passive: true };
    addEventListener('pointermove', e => { if (e.pointerType !== 'touch') pasa(e.clientX, e.clientY, false); }, o);
    document.documentElement.addEventListener('pointerleave', e => { if (e.pointerType !== 'touch') fuera(); }, o);
    // Eventos pasivos: no bloquean el scroll, los inputs ni los gestos del navegador.
    const toca = e => { const p = e.touches[0]; if (p) pasa(p.clientX, p.clientY, true); };
    addEventListener('touchstart', e => { dedo.activo = false; toca(e); }, o);
    addEventListener('touchmove', toca, o);
    const suelta = () => { dedo.hasta = reloj + .35; };
    addEventListener('touchend', suelta, o); addEventListener('touchcancel', suelta, o);

    document.addEventListener('visibilitychange', estado);
    if ('IntersectionObserver' in window) new IntersectionObserver(v => { oculto = !v[v.length - 1].isIntersecting; estado(); }).observe(lienzo);
    if ('ResizeObserver' in window) {
      const observer = new ResizeObserver(mide);
      observer.observe(lienzo);
      document.querySelectorAll('[data-hormigas-evitar]').forEach(n => observer.observe(n));
    }
    addEventListener('resize', mide, o); addEventListener('scroll', mideObstaculos, o);
    mide(); estado();
    window.EveliaxHormigas = {
      pausar() { quiere = false; estado(); }, reanudar() { quiere = true; estado(); },
      avanzar: avanza, get lista() { return hormigas; }
    };
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', inicia, { once: true }); else inicia();
})();
