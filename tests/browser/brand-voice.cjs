// Brand kit + guided Catalan recording in headless Chrome (fake microphone).
const { chromium } = require('playwright');
const B = process.env.STUDIO_URL || 'http://127.0.0.1:8099';
const ok = (c, m) => { if (!c) { console.error('FAIL: ' + m); process.exitCode = 1; } else console.log('ok - ' + m); };
(async () => {
  const browser = await chromium.launch({ args: ['--use-fake-device-for-media-stream', '--use-fake-ui-for-media-stream'] });
  const ctx = await browser.newContext({ viewport: { width: 1300, height: 900 }, permissions: ['microphone'] });
  const page = await ctx.newPage(); const errors = [];
  page.on('pageerror', e => errors.push(e.message)); page.on('response', r => { if (r.status() >= 400) errors.push(r.status() + ' ' + r.url()); });
  page.on('dialog', d => { errors.push('dialog: ' + d.message()); d.accept(); });
  await page.goto(B + '/index.php');
  await page.fill('input[name=email]', process.env.STUDIO_EMAIL); await page.fill('input[name=password]', process.env.STUDIO_PASS);
  await Promise.all([page.waitForURL(u => !u.pathname.endsWith('/index.php')), page.press('input[name=password]', 'Enter')]);
  // Brand kit
  // The brand center opens on the business section; colours, fonts and logo live in the visual section.
  await page.goto(B + '/brand.php?section=visual');
  const form = page.locator('article form').last();
  await form.locator('input[type=color]').nth(0).fill('#7a1f3d');
  await form.locator('input[type=color]').nth(1).fill('#f2b134');
  await form.locator('select[name=heading_font]').selectOption('classic');
  await form.locator('select[name=logo]').selectOption({ index: 1 });
  const signature = form.locator('details.brand-signature-help'); if (await signature.count() && !(await signature.evaluate(d => d.open))) await signature.locator('summary').click();
  await form.locator('input[name=handle]').fill('eveliax');
  await Promise.all([page.waitForNavigation(), form.getByRole('button', { name: 'Guardar identidad', exact: true }).click()]);
  { const notice = await page.textContent('.notice'); ok(/guardad[ao]/.test(notice), 'brand kit saved: ' + notice); }
  await page.goto(B + '/design.php?id=2&mode=advanced');
  await page.click('[data-panel=brand]');
  ok(await page.locator('#brand-colors .swatch[title="#7a1f3d"]').count() === 1, 'brand colour available in Design Studio');
  ok(await page.locator('#brand-logo img').count() === 1, 'brand logo available in Design Studio');
  // Guided Catalan recording lives in the private studio "La meva veu en català" (catalan-voice.php), reserved to the
  // voice owner (here: the only platform admin) and covered end to end by tests/http/catalan_voice_studio.php.
  await page.goto(B + '/voice.php?section=guided');
  const studioLink = page.locator('#guided a[href*="catalan-voice.php"]');
  ok(await studioLink.count() === 1, 'guided section leads the voice owner to the Catalan voice studio');
  await Promise.all([page.waitForURL(/catalan-voice\.php/, { waitUntil: 'domcontentloaded' }), studioLink.click()]);
  ok(await page.locator('#ca-mic').count() === 1, 'Catalan voice studio renders its recorder for the owner');
  ok(errors.length === 0, 'no errors' + (errors.length ? ': ' + errors.join(' | ') : ''));
  await browser.close();
})();
