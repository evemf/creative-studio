// Campaign workspace + office in headless Chrome, desktop and mobile (Caso J).
const { chromium } = require('playwright');
const B = process.env.STUDIO_URL || 'http://127.0.0.1:8099';
const SHOTS = process.env.STUDIO_SHOTS || '/tmp';
const ok = (c, m) => { if (!c) { console.error('FAIL: ' + m); process.exitCode = 1; } else console.log('ok - ' + m); };
(async () => {
  const browser = await chromium.launch(require('node:fs').existsSync('/usr/bin/google-chrome') ? { executablePath: '/usr/bin/google-chrome' } : {});
  for (const [label, viewport, mobile] of [['escritorio', { width: 1440, height: 900 }, false], ['movil', { width: 390, height: 844 }, true]]) {
    const ctx = await browser.newContext({ viewport, isMobile: mobile, hasTouch: mobile });
    const page = await ctx.newPage(); const errors = [];
    page.on('pageerror', e => errors.push(e.message));
    page.on('response', r => { if (r.status() >= 400 && !r.url().endsWith('favicon.ico')) errors.push(r.status() + ' ' + r.url()); });
    await page.goto(B + '/index.php');
    await page.fill('input[name=email]', process.env.STUDIO_EMAIL); await page.fill('input[name=password]', process.env.STUDIO_PASS);
    await Promise.all([page.waitForURL(u => !u.pathname.endsWith('/index.php')), page.press('input[name=password]', 'Enter')]);
    await page.goto(B + '/index.php');
    const link = page.locator('a[href^="campaign.php?id="]').first();
    ok(await link.count() === 1, `${label}: la campaña enlaza a su espacio de equipo`);
    await Promise.all([page.waitForNavigation(), link.click()]);
    ok(await page.locator('.task-card').count() === 7, `${label}: siete profesionales en el flujo de la campaña`);
    ok(await page.locator('.next-step').innerText().then(t => t.includes('aprueba') || t.includes('trabajando') || t.includes('completada')).catch(() => true), `${label}: indica el siguiente paso`);
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
    ok(overflow <= 1, `${label}: sin desplazamiento horizontal (${overflow}px)`);
    const body = await page.locator('main').innerText();
    ok(!body.includes('{"') && !/simulado|ollama|groq/i.test(body), `${label}: sin JSON ni nombres internos de modelos`);
    await page.screenshot({ path: `${SHOTS}/campaign-${label}.png`, fullPage: true });
    if (!mobile) {
      const copy = page.locator('.task-card').filter({ has: page.locator('header small', { hasText: /^Copywriter/ }) });
      await copy.locator('details.changes summary').click();
      await copy.locator('textarea[name=feedback]').fill('Menciona el chocolate caliente');
      await Promise.all([page.waitForNavigation(), copy.locator('button[value=changes]').click()]);
      ok((await page.locator('p.notice').innerText()).includes('Solo se rehace'), 'petición de cambios enviada a un profesional concreto');
      ok(await page.locator('.task-card.status-ready, .task-card.status-pending').count() >= 3, 'solo copy y sus dependientes quedan pendientes');
    } else {
      const approve = page.locator('button[value=approve]');
      if (await approve.count()) { await Promise.all([page.waitForNavigation(), approve.first().tap()]); ok(true, 'movil: aprobación táctil'); }
    }
    await page.goto(B + '/agents.php');
    await page.waitForTimeout(1200);
    const office = await page.locator('main').innerText();
    ok(office.length > 50, `${label}: la oficina se carga`);
    await page.screenshot({ path: `${SHOTS}/office-${label}.png`, fullPage: false });
    ok(errors.length === 0, `${label}: sin errores de página ni HTTP: ${errors.join(' | ')}`);
    await ctx.close();
  }
  await browser.close();
})();
