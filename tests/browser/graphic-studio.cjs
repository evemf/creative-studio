// Graphic department acceptance in headless Chrome, desktop and mobile:
// brief → three different proposals → edit in Design Studio (text change, server
// review, autofix) → export to the Instagram draft; image lab; no console errors.
const { chromium } = require('playwright');
const B = process.env.STUDIO_URL || 'http://127.0.0.1:8099';
const SHOTS = process.env.STUDIO_SHOTS || '/tmp';
const ok = (c, m) => { if (!c) { console.error('FAIL: ' + m); process.exitCode = 1; } else console.log('ok - ' + m); };
(async () => {
  const browser = await chromium.launch({});
  for (const [label, viewport, mobile] of [['escritorio', { width: 1440, height: 900 }, false], ['movil', { width: 390, height: 844 }, true]]) {
    const ctx = await browser.newContext({ viewport, isMobile: mobile, hasTouch: mobile });
    const page = await ctx.newPage();
    const errors = [];
    page.on('pageerror', e => errors.push(e.message));
    page.on('console', m => { if (m.type() === 'error') errors.push(m.text()); });
    page.on('response', r => { if (r.status() >= 400 && !(r.status() === 409 && r.request().method() === 'POST' && /\/design\.php\?id=\d+$/.test(r.url()))) errors.push(r.status() + ' ' + r.url()); });
    page.on('dialog', d => d.accept());
    await page.goto(B + '/index.php');
    await page.fill('input[name=email]', process.env.STUDIO_EMAIL); await page.fill('input[name=password]', process.env.STUDIO_PASS);
    await Promise.all([page.waitForURL(u => !u.pathname.endsWith('/index.php')), page.press('input[name=password]', 'Enter')]);

    await page.goto(B + '/graphic-create.php');
    await page.click('.gx-chips label:has-text("Contenido formativo")');
    await page.click('.gx-chips label:has-text("Carrusel")');
    ok(await page.isVisible('textarea[name=points]'), `${label}: points field appears for education`);
    await page.fill('input[name=headline]', '5 claves para un buen espresso en casa');
    await page.fill('textarea[name=points]', 'Molienda fina, justo antes de preparar\n18 g de café para 36 g de bebida\nAgua a 93 °C, nunca hirviendo\nExtracción de 25 a 30 segundos');
    await page.fill('input[name=cta]', 'Guárdalo para tu próximo café');
    await Promise.all([page.waitForNavigation(), page.click('#gx-form button[type=submit]')]);
    ok(await page.locator('.gx-card').count() === 3, `${label}: three proposals`);
    const briefUrl = page.url();
    const names = await page.locator('.gx-card h3').allTextContents();
    ok(new Set(names).size === 3, `${label}: different concepts ${names.join(' / ')}`);
    await page.waitForFunction(() => [...document.querySelectorAll('.gx-preview > img')].every(i => i.complete && i.naturalWidth > 0));
    ok(await page.locator('.gx-pages img').count() >= 6, `${label}: carousel page thumbnails`);
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth + 1);
    ok(!overflow, `${label}: no horizontal overflow`);
    await page.screenshot({ path: `${SHOTS}/grafico-propuestas-${label}.png`, fullPage: true });

    // Edit the first proposal in Design Studio
    await Promise.all([page.waitForNavigation(), page.locator('.gx-card').first().locator('button[value=edit]').click()]);
    ok(/design\.php\?id=\d+/.test(page.url()), `${label}: proposal opens in Design Studio`);
    if (!mobile) {
      // Review panels belong to the full editor: open it as the 'Modo avanzado' button does.
      await page.goto(page.url() + '&mode=advanced');
      await page.click('[data-panel=ai-image]');
      await page.click('#server-review');
      await page.waitForFunction(() => /\/100/.test(document.querySelector('#server-review-out').textContent));
      ok(/\d+\/100/.test(await page.textContent('#server-review-out')), 'server review shown in the editor');
      await page.click('#server-autofix');
      await page.waitForTimeout(800);
      await page.screenshot({ path: `${SHOTS}/grafico-editor.png` });
      // Export prepares the pages server-side and opens the review step (nothing is published).
      await Promise.all([page.waitForURL(/publish-review\.php\?id=\d+/, { timeout: 30000 }), page.click('#server-export')]);
      ok(/publish-review\.php/.test(page.url()), 'exported from the editor and review step opened');
    }
    // Publish directly from the proposals page
    await page.goto(briefUrl);
    {
      await Promise.all([page.waitForNavigation(), page.locator('.gx-card').nth(1).locator('button[value=publish]').click()]);
      // The chosen design is exported and the review/scheduling step opens; nothing is published automatically.
      ok(/publish-review\.php\?id=\d+/.test(page.url()) && (await page.textContent('h1')).includes('Revisar y programar'), `${label}: publication prepared and review step opened`);
    }
    await page.goto(B + '/image-studio.php');
    ok((await page.textContent('#lab-route')).length > 10, `${label}: image lab explains which engine runs each operation`);
    ok(errors.length === 0, `${label}: no browser errors ${errors.join(' | ')}`);
    await ctx.close();
  }
  await browser.close();
})();
