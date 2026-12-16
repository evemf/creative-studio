// End-to-end test of Video Studio in headless Chrome.
const { chromium } = require('playwright');
const B = process.env.STUDIO_URL || 'http://127.0.0.1:8099';
const ok = (c, m) => { if (!c) { console.error('FAIL: ' + m); process.exitCode = 1; } else console.log('ok - ' + m); };
(async () => {
  const browser = await chromium.launch({ args: ['--autoplay-policy=no-user-gesture-required', '--use-fake-device-for-media-stream', '--use-fake-ui-for-media-stream'] });
  const ctx = await browser.newContext({ viewport: { width: 1440, height: 950 }, acceptDownloads: true, permissions: ['microphone'] });
  const page = await ctx.newPage();
  const errors = [];
  page.on('pageerror', e => errors.push(e.message));
  page.on('console', m => { if (m.type() === 'error' && !m.text().includes('favicon')) errors.push(m.text()); });
  page.on('response', r => { if (r.status() >= 400) errors.push(r.status() + ' ' + r.url()); });
  page.on('dialog', d => d.accept());
  await page.goto(B + '/index.php');
  await page.fill('input[name=email]', process.env.STUDIO_EMAIL); await page.fill('input[name=password]', process.env.STUDIO_PASS);
  await Promise.all([page.waitForURL(u => !u.pathname.endsWith('/index.php')), page.press('input[name=password]', 'Enter')]);

  // Create a standalone reel (no campaign needed)
  await page.goto(B + '/reel.php');
  await page.fill('input[name=title]', 'Reel de prueba automática');
  await Promise.all([page.waitForNavigation(), page.click('form.reel-new button')]);
  ok(/reel\.php\?id=\d+/.test(page.url()), 'standalone reel created');
  // Scene templates and timeline controls belong to the full editor: open it as the 'Modo avanzado' button does.
  await page.goto(page.url() + '&mode=advanced');
  ok(await page.locator('.scene-card').count() === 3, 'starts with 3 scenes');

  // Template + edit text
  await page.selectOption('#template', 'hook');
  ok(await page.locator('.scene-card').count() === 5, 'template applied (5 scenes)');
  await page.locator('.scene-card').nth(1).click();
  const ta = page.locator('[data-pane=scene] textarea').first();
  await ta.fill('Consejo uno: graba con luz natural'); await ta.blur();
  ok((await page.locator('.scene-card').nth(1).textContent()).includes('luz natural'), 'scene text edited');
  // Use image and video from the brand
  await page.locator('.asset-grid .asset').nth(1).click();
  await page.locator('.scene-card').nth(2).click();
  await page.locator('.asset-grid .asset').nth(2).click();
  await page.selectOption('[data-pane=scene] select >> nth=0', 'title');
  // Undo/redo
  await page.click('#undo'); await page.click('#redo');
  // Play and scrub
  const before = await page.evaluate(() => document.querySelector('#scrub').value);
  await page.click('#play'); await page.waitForTimeout(1500); await page.click('#play');
  ok(+await page.evaluate(() => document.querySelector('#scrub').value) > +before, 'playback advances: ' + await page.textContent('#clock'));
  await page.locator('#scrub').fill('900');
  // Narration upload + fit durations
  await page.click('[data-tab=audio]');
  await page.setInputFiles('#narration-file', (process.env.STUDIO_FX || '/tmp/fx') + '/voz.wav');
  await page.waitForFunction(() => document.querySelector('#narration-current').textContent.includes('✓'), null, { timeout: 8000 });
  ok(true, 'narration uploaded and attached');
  await page.click('#fit-narration'); await page.waitForTimeout(800);
  const clock = await page.textContent('#clock');
  ok(clock.endsWith('0:06') && !clock.startsWith('0:1'), 'durations fitted to 6 s narration and playhead clamped: ' + clock);
  // Microphone recording (fake device) saved to project
  await page.click('[data-record]'); await page.waitForTimeout(1500); await page.click('[data-stop]');
  await page.waitForSelector('#save-recording:not([hidden])', { timeout: 5000 });
  await page.click('#save-recording');
  await page.waitForFunction(() => document.querySelector('#status').textContent.includes('Narración guardada'), null, { timeout: 8000 });
  ok(true, 'microphone recording saved to project');
  await page.click('#fit-narration'); await page.waitForTimeout(500);
  // Autosave + reload persistence
  await page.click('[data-tab=project]'); await page.selectOption('#aspect', '4:5');
  await page.waitForFunction(() => document.querySelector('#save-state').textContent.includes('Guardado'), null, { timeout: 8000 });
  await page.reload();
  ok(await page.locator('.scene-card').count() === 5, 'scenes persisted after reload');
  ok((await page.locator('.scene-card').nth(1).textContent()).includes('luz natural'), 'text persisted');
  ok(await page.$eval('#reel', c => c.width + 'x' + c.height) === '720x900', 'aspect 4:5 persisted');
  await page.click('[data-tab=audio]');
  ok((await page.textContent('#narration-current')).includes('✓'), 'narration persisted');
  await page.screenshot({ path: '/tmp/video-studio.png' });
  // Export with audio
  const totalText = (await page.textContent('#clock')).split('/').pop().trim();
  // Exact timeline length (the clock is rounded down to whole seconds) and the encoder the editor will use.
  const timeline = await page.evaluate(async () => ({ seconds: Number(document.querySelector('#clock').dataset.duration), exact: !!(window.ReelEncoder && await window.ReelEncoder.config(1080, 1350, 4e6)) }));
  const expected = timeline.seconds;
  const [dl] = await Promise.all([page.waitForEvent('download', { timeout: 60000 }), page.click('#render')]);
  const path = await dl.path(); const size = require('fs').statSync(path).size;
  // Verify the content itself when ffprobe exists: offline (WebCodecs) export must be frame-exact; the real-time fallback gets a tolerance.
  let probe = null;
  try { probe = JSON.parse(require('child_process').execFileSync('ffprobe', ['-v', 'error', '-show_streams', '-show_format', '-of', 'json', path], { encoding: 'utf8' })); } catch {}
  if (probe) {
    const kinds = probe.streams.map(x => x.codec_type), seconds = Number(probe.format.duration) || Number(probe.streams.find(x => x.codec_type === 'video')?.duration) || 0;
    const videoStream = probe.streams.find(st => st.codec_type === 'video'), frames = Number(videoStream?.nb_frames || 0), wantFrames = Math.ceil(expected * 30);
    ok(kinds.includes('video') && kinds.includes('audio') && size > 8000 && (timeline.exact ? Math.abs(seconds - expected) <= 0.1 && Math.abs(frames - wantFrames) <= 1 : Math.abs(seconds - expected) <= 1.5), `exported ${dl.suggestedFilename()} (${timeline.exact ? 'WebCodecs' : 'MediaRecorder'}): ${kinds.join('+')}, ${seconds.toFixed(2)} s / ${frames} frames for a ${expected.toFixed(2)} s timeline, ${size} bytes`);
  } else ok(size > 20000, `exported ${dl.suggestedFilename()} (${size} bytes)`);
  require('fs').copyFileSync(path, '/tmp/export-' + dl.suggestedFilename());
  ok(errors.length === 0, 'no JS errors' + (errors.length ? ': ' + errors.join(' | ') : ''));
  await browser.close();
})();
