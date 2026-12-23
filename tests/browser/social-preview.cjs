// A composed design looks the same in the editor, the export and the server; each network shows its own interface around it.
const { chromium } = require('playwright'); const fs = require('fs');
const B = process.env.STUDIO_URL, SHOTS = process.env.STUDIO_SHOTS, FX = process.env.STUDIO_FX;
const ok = (c, m) => { if (!c) { console.error('FAIL: ' + m); process.exitCode = 1; } else console.log('ok - ' + m); };
(async () => {
  const browser = await chromium.launch({}); const ctx = await browser.newContext({ viewport: { width: 1500, height: 950 }, acceptDownloads: true }); const page = await ctx.newPage();
  const errors = []; page.on('pageerror', e => errors.push(e.message)); page.on('dialog', d => d.accept());
  await page.goto(B + '/index.php'); await page.fill('input[name=email]', process.env.STUDIO_EMAIL); await page.fill('input[name=password]', process.env.STUDIO_PASS);
  await Promise.all([page.waitForURL(u => !u.pathname.endsWith('/index.php')), page.press('input[name=password]', 'Enter')]);
  await page.goto(B + '/design.php?id=3&mode=advanced'); await page.waitForLoadState('networkidle'); await page.evaluate(() => document.fonts.ready); await page.waitForTimeout(500);
  await page.screenshot({ path: SHOTS + '/composition-editor.png' });
  const [dl] = await Promise.all([page.waitForEvent('download'), (async () => { await page.click('#export-menu'); await page.click('#export-png'); })()]);
  const png = SHOTS + '/composition-export.png'; await dl.saveAs(png);
  const url = f => 'data:image/png;base64,' + fs.readFileSync(f).toString('base64');
  // Mean difference after a small blur (scale to 270 px): text antialiasing differs, composition must not.
  const diff = await page.evaluate(async ([a, b]) => { const load = s => new Promise((r, j) => { const i = new Image(); i.onload = () => r(i); i.onerror = j; i.src = s; }); const px = async s => { const i = await load(s), c = document.createElement('canvas'); c.width = 270; c.height = 338; const x = c.getContext('2d'); x.imageSmoothingQuality = 'high'; x.drawImage(i, 0, 0, 270, 338); return [x.getImageData(0, 0, 270, 338).data, i.width, i.height]; }; const [p, w, hh] = await px(a), [q, w2, h2] = await px(b); let t = 0, far = 0; for (let i = 0; i < p.length; i += 4) { const d = (Math.abs(p[i] - q[i]) + Math.abs(p[i + 1] - q[i + 1]) + Math.abs(p[i + 2] - q[i + 2])) / 3; t += d; if (d > 48) far++; } return { mean: t / (p.length / 4), far: far / (p.length / 4), same: w === w2 && hh === h2 }; }, [url(png), url(FX + '/composed.png')]);
  ok(diff.same && diff.mean < 6 && diff.far < 0.03, 'editor export matches the server render ' + JSON.stringify(diff));

  // Effects are editable
  await page.locator('#layers .layer', { hasText: 'image:original' }).click();
  await page.locator('.effects select').first().selectOption('arch');
  ok(await page.locator('.effects').isVisible(), 'effects panel for the photograph'); await page.click('#undo');

  await page.click('#social-preview-open'); const dlg = page.locator('dialog.ssp-dialog[open]');
  for (const n of ['instagram', 'facebook', 'linkedin', 'tiktok']) {
    await dlg.locator(`.ssp-networks button[data-network=${n}]`).click(); await dlg.locator(`.ssp-phone[data-network=${n}]`).waitFor(); await page.waitForTimeout(150);
    const text = await dlg.locator('.ssp-phone').innerText();
    ok(!/\d+\s*(me gusta|likes|comentarios|visualizaciones)/i.test(text), n + ': no invented metrics');
    await dlg.screenshot({ path: `${SHOTS}/preview-${n}.png` });
  }
  await dlg.locator('.ssp-networks button[data-network=instagram]').click();
  const before = (await dlg.locator('.ssp-copy').innerText()).length; await dlg.locator('.ssp-fold').click();
  ok((await dlg.locator('.ssp-copy').innerText()).length > before, 'caption folds and unfolds like the app');
  await dlg.locator('select[aria-label="Dispositivo"]').selectOption('grid'); ok(await dlg.locator('.ssp-cell-current canvas').count() === 1, 'piece shown in the profile grid'); await dlg.screenshot({ path: SHOTS + '/preview-grid.png' });
  await dlg.getByRole('button', { name: 'Modo oscuro' }).click(); await dlg.getByRole('button', { name: 'Cerrar' }).click();
  await page.setViewportSize({ width: 390, height: 844 }); await page.evaluate(() => document.querySelector('#social-preview-open').click());
  const over = await dlg.evaluate(d => d.scrollWidth - d.clientWidth); ok(over <= 1, 'preview fits a phone without horizontal scroll (' + over + ')'); await dlg.screenshot({ path: SHOTS + '/preview-mobile.png' }); await page.setViewportSize({ width: 1500, height: 950 }); await dlg.locator('.ssp-networks button[data-network=tiktok]').click(); await dlg.getByRole('button', { name: 'Zonas seguras' }).click(); await dlg.screenshot({ path: SHOTS + '/preview-safe.png' });
  await dlg.getByRole('button',{name:'Simular anuncio Meta'}).click();
  await dlg.locator('[aria-label="Ubicación publicitaria"]').selectOption('ig_stories');
  await dlg.getByLabel('Titular',{exact:true}).fill('Campaña de prueba');
  await dlg.getByLabel('Llamada a la acción').selectOption('shop_now');
  ok(await dlg.locator('.ssp-phone[data-ad=true][data-placement=ig_stories] .ssp-ad-story-cta').isVisible(),'Instagram Stories sponsored CTA is inside the vertical placement');
  ok((await dlg.locator('.ssp-phone').innerText()).includes('Publicidad'),'sponsored identity');
  await dlg.screenshot({path:SHOTS+'/preview-ad-ig-story.png'});
  await dlg.getByLabel('Ubicación publicitaria').selectOption('fb_feed');
  ok(await dlg.locator('.ssp-phone[data-placement=fb_feed] .ssp-ad-strip').isVisible(),'Facebook feed ad has separate CTA and headline');
  await dlg.screenshot({path:SHOTS+'/preview-ad-fb-feed.png'});
  const [briefDownload]=await Promise.all([page.waitForEvent('download'),dlg.getByRole('button',{name:'Descargar ficha del anuncio'}).click()]);
  const briefPath=SHOTS+'/meta-ad-brief.json';await briefDownload.saveAs(briefPath);const brief=JSON.parse(fs.readFileSync(briefPath,'utf8'));
  ok(brief.placement==='fb_feed'&&brief.headline==='Campaña de prueba'&&brief.call_to_action==='shop_now'&&brief.spend_authorized===false,'ad brief exported without spending authorization');
  await dlg.getByRole('button',{name:'Volver a publicación orgánica'}).click();
  ok(await dlg.locator('.ssp-phone[data-ad=false][data-network=tiktok]').count()===1,'original network restored, no organic mutation');
  await dlg.getByRole('button',{name:'Simular anuncio Meta'}).click();
  ok(await dlg.getByLabel('Ubicación publicitaria').inputValue()==='fb_feed'&&await dlg.getByLabel('Titular',{exact:true}).inputValue()==='Campaña de prueba','ad draft remains when switching preview modes');
  await dlg.getByRole('button',{name:'Volver a publicación orgánica'}).click();
  ok(errors.length === 0, 'no JS errors ' + errors.join(' | ')); await browser.close();
})();
