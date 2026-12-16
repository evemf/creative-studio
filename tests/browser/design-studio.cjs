// End-to-end test of Design Studio in headless Chrome.
const { chromium } = require('playwright');
const B = process.env.STUDIO_URL || 'http://127.0.0.1:8099';
const ok = (c, m) => { if (!c) { console.error('FAIL: ' + m); process.exitCode = 1; } else console.log('ok - ' + m); };
(async () => {
  const browser = await chromium.launch({});
  const ctx = await browser.newContext({ viewport: { width: 1500, height: 950 }, acceptDownloads: true });
  const page = await ctx.newPage();
  const errors = [];
  page.on('pageerror', e => errors.push(e.message));
  // 409 from the editor's own export call is the quality gate (the page asks, then forces); every other 4xx/5xx is an error.
  page.on('response', r => { if (r.status() >= 400 && !(r.status() === 409 && r.request().method() === 'POST' && /\/design\.php\?id=\d+$/.test(r.url()))) errors.push(r.status() + ' ' + r.url()); });
  page.on('dialog', d => d.accept());
  await page.goto(B + '/index.php');
  await page.fill('input[name=email]', process.env.STUDIO_EMAIL); await page.fill('input[name=password]', process.env.STUDIO_PASS);
  await Promise.all([page.waitForURL(u => !u.pathname.endsWith('/index.php')), page.press('input[name=password]', 'Enter')]);

  // Legacy document still opens
  await page.goto(B + '/design.php?id=1');
  ok(await page.locator('#layers .layer').count() >= 1, 'legacy design opens with its layers');

  // New carousel without an existing draft
  await page.goto(B + '/design.php');
  await page.click('label.format-option:has-text("Carrusel")'); ok(await page.isChecked('input[value=carousel]'), 'format card selects carousel');
  await Promise.all([page.waitForNavigation(), page.click('form.design-new button')]);
  ok(/design\.php\?id=\d+/.test(page.url()), 'new design created directly');
  // The rest of this suite exercises the full editor (left rail panels): open it in advanced mode, as the 'Modo avanzado' button does.
  await page.goto(page.url() + '&mode=advanced');
  ok(await page.locator('#page-thumbs button').count() === 5, 'carousel starts with 5 pages');
  ok(await page.locator('#template-grid .template').count() >= 10, 'templates rendered with brand colours');

  // Carousel kit + edit headline text via double click
  // Simple mode (default): templates open from the right tool rail; advanced mode keeps the left rail.
  if (!(await page.locator('#carousel-kit').isVisible())) { const rail = page.locator('button[aria-label="Plantillas"]'); if (await rail.isVisible()) await rail.click(); else await page.click('[data-panel="templates"]'); }
  await page.click('#carousel-kit');
  ok((await page.textContent('#page')) === '1 / 5', 'carousel kit applied');
  const art = page.locator('#art'); const box = await art.boundingBox();
  await page.mouse.dblclick(box.x + box.width * 0.5, box.y + box.height * 0.42);
  await page.waitForSelector('#text');
  await page.fill('#text', 'Cinco ideas para tu marca'); await page.locator('#text').blur();
  ok((await page.textContent('#layers')).includes('Cinco ideas'), 'headline edited');
  // Text styling
  await page.click('.inspector button.toggle:has-text("Sombra")');
  await page.locator('.inspector .swatches').nth(1).locator('.swatch').nth(2).click();
  // Arrow nudge + undo/redo
  const xBefore = await page.inputValue('.geometry input >> nth=0');
  await art.focus(); await page.keyboard.press('Shift+ArrowRight');
  ok(+await page.inputValue('.geometry input >> nth=0') === +xBefore + 10, 'shift+arrow nudges 10 px');
  await page.click('#undo'); await page.click('#redo');

  // Go to page 2, add a story-style sticker and an uploaded image
  await page.click('#next');
  await page.click('[data-panel=stickers]'); await page.click('[data-sticker=poll]');
  ok((await page.textContent('#layers')).includes('Sticker'), 'sticker added');
  await page.click('[data-panel=resources]');
  await page.setInputFiles('#upload', (process.env.STUDIO_FX || '/tmp/fx') + '/foto.png');
  await page.waitForFunction(() => document.querySelectorAll('#asset-grid button').length > 0, null, { timeout: 8000 });
  ok((await page.textContent('#layers')).includes('Imagen'), 'uploaded image added to the page');
  await page.click('.inspector button:has-text("B/N")');
  // Resize by dragging the bottom-right corner handle
  const w0 = +await page.inputValue('.geometry input >> nth=2');
  const sel = await page.evaluate(() => { const g = document.querySelectorAll('.geometry input'); return [...g].slice(0, 4).map(i => +i.value); });
  const scale = box.width / 1080;
  const cx = box.x + (sel[0] + sel[2]) * scale, cy = box.y + (sel[1] + sel[3]) * scale;
  await page.mouse.move(cx - 2, cy - 2); await page.mouse.down(); await page.mouse.move(cx - 120, cy - 120, { steps: 6 }); await page.mouse.up();
  ok(+await page.inputValue('.geometry input >> nth=2') < w0, `corner resize shrinks image (${w0} → ${await page.inputValue('.geometry input >> nth=2')})`);
  // Brand library image
  await page.locator('#resource-grid button').first().click();
  // Autosave and reload
  await page.waitForFunction(() => document.querySelector('#status').textContent.includes('Guardado'), null, { timeout: 10000 });
  await page.reload();
  ok(await page.locator('#page-thumbs button').count() === 5, 'pages persisted');
  await page.locator('#page-thumbs button').nth(1).click();
  ok((await page.textContent('#layers')).includes('Sticker') && (await page.textContent('#layers')).match(/Imagen/g).length === 2, 'page 2 layers persisted (sticker + 2 images)');
  await page.screenshot({ path: '/tmp/design-v3.png' });
  // Export all pages
  const downloads = [];
  page.on('download', d => downloads.push(d.suggestedFilename()));
  await page.click('#export-menu'); await page.click('#export-all');
  await page.waitForFunction(() => document.querySelector('#status').textContent.includes('descargadas'), null, { timeout: 15000 });
  await page.waitForTimeout(800);
  ok(downloads.length === 5, 'exported 5 pages: ' + downloads.join(', '));
  // Send pages to the draft
  // Success attaches the JPEGs and continues to the publication journey (a failure stays on the editor with a message).
  // Pages are prepared server-side and the review step opens (publish-review.php replaced journey.php); nothing is published.
  await Promise.all([page.waitForURL(/(publish-review|journey)\.php\?id=\d+/, { timeout: 30000 }), page.click('#attach')]);
  ok(/publish-review\.php|journey\.php/.test(page.url()), 'pages prepared and review step opened');
  ok(errors.length === 0, 'no JS/HTTP errors' + (errors.length ? ': ' + errors.join(' | ') : ''));
  await browser.close();
})();
