// A non-technical client: compares stories, sees designs in the library, turns a document into content; no engine jargon.
const { chromium } = require('playwright'); const assert = require('assert');
const B = process.env.STUDIO_URL, SHOTS = process.env.STUDIO_SHOTS || '/tmp';
// Poll via Locator.evaluate in separate protocol calls, not waitForFunction's in-page eval.
// Keep production CSP active, including the prohibition on unsafe-eval.
async function waitImage(locator, width=null, timeout=20000) {
  const deadline=Date.now()+timeout;
  await locator.waitFor({state:'attached',timeout});
  while(Date.now()<deadline){
    if(await locator.evaluate((e,w)=>e.complete && (w===null?e.naturalWidth>0:e.naturalWidth===w),width))return;
    await new Promise(resolve=>setTimeout(resolve,150));
  }
  throw new Error('Image did not decode at expected width: '+String(width));
}
(async () => {
  const browser = await chromium.launch({executablePath:process.env.CHROME_BIN||undefined});
  try {
    for (const viewport of [{ width: 1440, height: 1000 }, { width: 390, height: 844 }]) {
      const ctx = await browser.newContext({ viewport }); const page = await ctx.newPage(); const errors = []; page.on('pageerror', e => errors.push(e.message)); page.on('console', m => { if (m.type() === 'error') errors.push(m.text()); });
      const w = viewport.width, tidy = async name => { assert.ok(await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth) <= 1, name + ': no horizontal overflow'); await page.screenshot({ path: `${SHOTS}/client-${name}-${w}.png`, fullPage: true }); };
      await page.goto(B + '/index.php'); await page.fill('input[name=email]', process.env.STUDIO_EMAIL); await page.fill('input[name=password]', process.env.STUDIO_PASS);
      await Promise.all([page.waitForURL(u => !u.pathname.endsWith('/index.php')), page.press('input[name=password]', 'Enter')]);

      await page.goto(B + '/home.php'); await page.locator('#studio-navigation .nav-create').waitFor();
      const colors=await page.locator('#studio-navigation .nav-create').evaluate(e=>{const s=getComputedStyle(e);const probe=document.createElement('span');probe.style.backgroundColor='var(--studio-accent)';probe.style.color='var(--studio-on-accent)';document.body.append(probe);const t=getComputedStyle(probe);const result={bg:s.backgroundColor,ink:s.color,expected:t.backgroundColor,expectedInk:t.color};probe.remove();return result;}); assert.equal(colors.bg,colors.expected,'Primary creation action uses shared gold');assert.equal(colors.ink,colors.expectedInk,'Primary creation action contrast');
      if(w<761){const toggle=page.locator('.workspace-toggle');await toggle.click();assert.equal(await toggle.getAttribute('aria-expanded'),'false');await toggle.click();assert.equal(await toggle.getAttribute('aria-expanded'),'true');}
      await page.goto(B + '/story-create.php'); await page.fill('#story-text', 'Abrimos los sábados. Ven a probar el café de temporada.');
      const photo = await page.locator('#story-resource option[data-brand]:not([disabled])').last().getAttribute('value'); await page.selectOption('#story-resource', photo); await page.locator('#story-photo').waitFor({ state: 'visible', timeout: 10000 });
      await page.click('.story-form button'); await page.locator('.story-grid, [role=alert]').first().waitFor({ timeout: 45000 }); assert.equal(await page.locator('[role=alert]').count(), 0, (await page.locator('[role=alert]').allInnerTexts()).join());
      const options = page.locator('.story-grid img'); assert.equal(await options.count(), 3);
      for (let i = 0; i < 3; i++) { await options.nth(i).scrollIntoViewIfNeeded(); await waitImage(options.nth(i),540); }
      await tidy('story');
      await page.getByRole('button', { name: 'Usar la propuesta 2' }).click(); await page.waitForURL(/design\.php\?id=/);

      await page.goto(B + '/contents.php'); const card = page.locator('.content-card').first(); const shot = card.locator('img').first();
      await waitImage(shot); assert.ok((await shot.getAttribute('src')).startsWith('design-preview.php'));
      assert.ok(!/ UTC/.test(await page.locator('.content-grid').innerText()), 'local dates'); await tidy('contents');

      await page.goto(B + '/knowledge.php'); await page.fill('input[name=title]', 'Guía de café ' + w); await page.fill('textarea[name=body]', 'La molienda para espresso debe ser fina. Conserva el café en grano en un bote opaco y cerrado. Tamaño ' + w + '.');
      await page.locator('#editor button', { hasText: 'Añadir' }).click(); const doc = page.locator('.kb-sources li').first(); await doc.waitFor(); await tidy('knowledge');
      const brand = doc.locator('select[name=brand]'); if (await brand.count()) await brand.selectOption({ index: 0 }); await doc.locator('select[name=as]').selectOption('quiz');
      await Promise.all([page.waitForURL(/assistant\.php/), doc.getByRole('button', { name: 'Crear' }).click()]); assert.ok((await page.inputValue('#creative-prompt')).includes('«Guía de café ' + w + '»'));

      await page.goto(B + '/video-director.php'); const text = await page.locator('main').innerText(); assert.ok(!/ComfyUI|Wan |motor neuronal/i.test(text), 'no engine jargon'); await tidy('director');
      assert.deepEqual(errors, []); await ctx.close();
    }
    console.log('Client screens OK');
  } finally { await browser.close(); }
})().catch(e => { console.error(e); process.exitCode = 1; });
