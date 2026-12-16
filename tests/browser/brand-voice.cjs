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
  await page.goto(B + '/brand.php');
  const form = page.locator('article form').last();
  await form.locator('input[type=color]').nth(0).fill('#7a1f3d');
  await form.locator('input[type=color]').nth(1).fill('#f2b134');
  await form.locator('select[name=heading_font]').selectOption('classic');
  await form.locator('select[name=logo]').selectOption({ index: 1 });
  await form.locator('input[name=handle]').fill('eveliax');
  await Promise.all([page.waitForNavigation(), form.locator('button').click()]);
  ok((await page.textContent('.notice')).includes('guardado'), 'brand kit saved');
  await page.goto(B + '/design.php?id=2');
  await page.click('[data-panel=brand]');
  ok(await page.locator('#brand-colors .swatch[title="#7a1f3d"]').count() === 1, 'brand colour available in Design Studio');
  ok(await page.locator('#brand-logo img').count() === 1, 'brand logo available in Design Studio');
  // Guided Catalan recording
  await page.goto(B + '/voice.php?section=guided');
  await page.check('#guided-consent');
  for (const i of [0, 1]) {
    await page.click(`[data-guided="${i}"]`); await page.waitForTimeout(1200); await page.click(`[data-guided="${i}"]`);
    // The take must be listened to and saved explicitly (Voice Studio requirement): nothing persists before that.
    const li = page.locator(`li[data-prompt="${i}"]`);
    await li.locator('.guided-preview audio').waitFor({ timeout: 8000 });
    ok(!(await li.getAttribute('class') || '').includes('done'), `take ${i} not stored before "Guardar toma"`);
    await li.locator('button', { hasText: 'Guardar toma' }).click();
    await page.waitForFunction(n => document.querySelector(`li[data-prompt="${n}"]`).classList.contains('done'), i, { timeout: 8000 });
  }
  ok((await page.textContent('#guided-progress')).startsWith('2 /'), 'two Catalan sentences recorded with transcript');
  await page.click('[data-guided="0"]'); await page.waitForTimeout(800); await page.click('[data-guided="0"]');
  await page.locator('li[data-prompt="0"] button', { hasText: 'Guardar toma' }).click();
  await page.waitForTimeout(1500);
  ok((await page.textContent('#guided-progress')).startsWith('2 /'), 're-recording replaces the take (still 2)');
  await page.reload();
  ok(await page.locator('.guided-list li.done').count() === 2, 'progress persisted');
  ok(errors.length === 0, 'no errors' + (errors.length ? ': ' + errors.join(' | ') : ''));
  await browser.close();
})();
