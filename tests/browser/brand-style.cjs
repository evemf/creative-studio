// The brand page explains how the brand composes, with samples drawn by the engine and only facts from its profile.
const { chromium } = require('playwright'); const assert = require('assert');
const B = process.env.STUDIO_URL, SHOTS = process.env.STUDIO_SHOTS || '/tmp';
(async () => {
  const browser = await chromium.launch({});
  try {
    for (const viewport of [{ width: 1440, height: 1000 }, { width: 390, height: 844 }]) {
      const ctx = await browser.newContext({ viewport }); const page = await ctx.newPage(); const errors = []; page.on('pageerror', e => errors.push(e.message)); page.on('console', m => { if (m.type() === 'error') errors.push(m.text()); });
      await page.goto(B + '/index.php'); await page.fill('input[name=email]', process.env.STUDIO_EMAIL); await page.fill('input[name=password]', process.env.STUDIO_PASS);
      await Promise.all([page.waitForURL(u => !u.pathname.endsWith('/index.php')), page.press('input[name=password]', 'Enter')]);
      await page.goto(B + '/brand.php?section=visual'); const box = page.locator('.brand-visual-system'); await box.scrollIntoViewIfNeeded();
      const shapes = []; for (const [i, ratio] of [[0, 4 / 5], [1, 1], [2, 9 / 16]]) {
        const img = box.locator('img').nth(i); await img.scrollIntoViewIfNeeded(); await page.waitForFunction(e => e.complete && e.naturalWidth > 0, await img.elementHandle(), { timeout: 20000 });
        const r = await img.evaluate(e => [e.naturalWidth / e.naturalHeight, e.clientWidth / e.clientHeight]); assert.ok(Math.abs(r[0] - ratio) < .02 && Math.abs(r[1] - ratio) < .02, 'sample ' + i + ' keeps the network proportions: ' + r); shapes.push(await img.getAttribute('src'));
      }
      assert.equal(new Set(shapes).size, 3); assert.ok(await box.locator('dd').count() >= 3, 'character, structures and learning shown');
      if (await box.locator('details').count()) { await box.locator('summary').click(); assert.ok(await box.locator('li').first().isVisible()); }
      assert.ok(await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth) <= 1, 'no horizontal overflow');
      await box.screenshot({ path: `${SHOTS}/brand-style-${viewport.width}.png` });
      const foreign = await page.goto(B + '/brand-style-preview.php?brand=999999&n=0'); assert.equal(foreign.status(), 404, 'other brands are not served');
      assert.deepEqual(errors.filter(e => !/404/.test(e)), []); await ctx.close();
    }
    console.log('Brand style OK');
  } finally { await browser.close(); }
})().catch(e => { console.error(e); process.exitCode = 1; });
