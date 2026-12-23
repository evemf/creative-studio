// Real browser regression for the actual login view under its restrictive CSP.
// NODE_PATH=... CHROME_BIN=... node tests/login_ants_browser.cjs
const assert = require('node:assert/strict');
const { chromium } = require('playwright-core');
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const http = require('node:http');
const path = require('node:path');
const root = path.resolve(__dirname, '..');
const html = execFileSync('php', ['-r', 'function token(){echo \'<input type="hidden" name="csrf" value="test">\';} function h($s){return htmlspecialchars($s,ENT_QUOTES);} $error=""; require "views/login.php";'], { cwd: root });
const csp = "default-src 'self'; style-src 'self'; img-src 'self'; form-action 'self'; base-uri 'self'; object-src 'none'; frame-ancestors 'none'";
const types = {'.css':'text/css','.js':'application/javascript','.webp':'image/webp','.woff2':'font/woff2','.woff':'font/woff'};
const server = http.createServer((req,res) => {
  const name = new URL(req.url,'http://localhost').pathname;
  res.setHeader('Content-Security-Policy',csp);
  if(name === '/') { res.setHeader('Content-Type','text/html'); return res.end(html); }
  const file = path.resolve(root,'public','.'+name);
  if (!file.startsWith(path.join(root,'public')+path.sep) || !fs.existsSync(file) || !fs.statSync(file).isFile()) {res.statusCode=404;return res.end();}
  res.setHeader('Content-Type',types[path.extname(file)]||'application/octet-stream');
  fs.createReadStream(file).pipe(res);
});
// Poll using DevTools function evaluation rather than waitForFunction's string evaluation.
async function until(page,predicate,timeout=10000) {
  const deadline=Date.now()+timeout;
  do { if(await page.evaluate(predicate))return; await new Promise(resolve=>setTimeout(resolve,25)); } while(Date.now()<deadline);
  throw new Error('Timed out waiting for login animation state');
}
async function ready(page,url) {
  const errors=[];
  page.on('pageerror', e=>errors.push(String(e)));
  await page.addInitScript(()=>{window.cspErrors=[];document.addEventListener('securitypolicyviolation',e=>window.cspErrors.push(e.violatedDirective));});
  await page.goto(url);
  await until(page,()=>window.EveliaxHormigas && window.EveliaxHormigas.lista.length>0);
  const state=await page.locator('.auth-ants-canvas').evaluate(c=>({
    width:c.width,height:c.height, cssWidth:c.clientWidth,cssHeight:c.clientHeight,
    pointer:getComputedStyle(c).pointerEvents,
    z:getComputedStyle(c).zIndex, painted:c.getContext('2d').getImageData(0,0,c.width,c.height).data.some((v,i)=>i%4===3&&v>0)
  }));
  assert(state.width>=state.cssWidth && state.height>=state.cssHeight && state.painted);
  assert.equal(state.pointer,'none'); assert.equal(state.z,'-1');
  return async()=>{assert.deepEqual(errors,[]);assert.deepEqual(await page.evaluate(()=>window.cspErrors),[]);};
}
async function target(page) {
  return page.evaluate(()=>{
    const r=document.querySelector('.auth-card').getBoundingClientRect();
    const visible=h=>h.x>8&&h.x<innerWidth-8&&h.y>8&&h.y<innerHeight-8;
    const a=window.EveliaxHormigas.lista.find(h=>visible(h)&&(h.x<r.left-3||h.x>r.right+3||h.y<r.top-3||h.y>r.bottom+3))
      ||window.EveliaxHormigas.lista.find(visible);
    return a&&{x:a.x,y:a.y};
  });
}
async function positions(page){return page.evaluate(()=>window.EveliaxHormigas.lista.map(h=>[h.x,h.y]));}
(async()=>{
  await new Promise(resolve=>server.listen(0,'127.0.0.1',resolve));
  let browser;
  try {
    browser=await chromium.launch({executablePath:process.env.CHROME_BIN||'/usr/bin/google-chrome',headless:true,args:['--no-sandbox']});
    const url='http://127.0.0.1:'+server.address().port;
    const desktop=await browser.newPage({viewport:{width:934,height:520}});
    const checkDesktop=await ready(desktop,url);
    const toggle=desktop.locator('.auth-ants-toggle');
    await toggle.waitFor({state:'visible'});
    const t=await target(desktop);assert(t);
    await desktop.mouse.move(t.x,t.y);
    await until(desktop,()=>window.EveliaxHormigas.lista.some(h=>h.miedo>.2));
    await desktop.locator('#login-email').fill('browser@example.test');
    await desktop.locator('#login-password').fill('example-password');
    assert.equal(await desktop.locator('#login-email').inputValue(),'browser@example.test');
    assert.equal(await desktop.locator('#login-password').inputValue(),'example-password');
    assert.equal(await desktop.locator('.auth-help a').getAttribute('href'),'recover.php');
    await toggle.click();
    assert.equal(await toggle.getAttribute('aria-pressed'),'true');
    const before=await positions(desktop);await desktop.waitForTimeout(180);assert.deepEqual(await positions(desktop),before);
    await desktop.reload();await until(desktop,()=>window.EveliaxHormigas);
    assert.equal(await toggle.getAttribute('aria-pressed'),'true');
    await toggle.click();assert.equal(await toggle.getAttribute('aria-pressed'),'false');
    await desktop.setViewportSize({width:1100,height:700});
    await until(desktop,()=>document.querySelector('.auth-ants-canvas').clientWidth===1100);
    await checkDesktop();await desktop.close();

    for(const viewport of [{width:390,height:844},{width:820,height:1180}]){
      const ctx=await browser.newContext({viewport,hasTouch:true,isMobile:true,deviceScaleFactor:2});
      const page=await ctx.newPage();const check=await ready(page,url);
      const touch=await target(page);assert(touch);
      const session=await ctx.newCDPSession(page);
      await session.send('Input.dispatchTouchEvent',{type:'touchStart',touchPoints:[{x:touch.x,y:touch.y}]});
      await session.send('Input.dispatchTouchEvent',{type:'touchMove',touchPoints:[{x:Math.min(viewport.width-2,touch.x+20),y:touch.y}]});
      await until(page,()=>window.EveliaxHormigas.lista.some(h=>h.miedo>.2));
      await session.send('Input.dispatchTouchEvent',{type:'touchEnd',touchPoints:[]});
      await page.locator('#login-email').tap();
      assert.equal(await page.locator('#login-email').evaluate(el=>el===document.activeElement),true);
      await check();await ctx.close();
    }
    const reduced=await browser.newPage({viewport:{width:800,height:700},reducedMotion:'reduce'});
    const checkReduced=await ready(reduced,url);
    assert.equal(await reduced.locator('.auth-ants-toggle').getAttribute('aria-pressed'),'true');
    const still=await positions(reduced);await reduced.waitForTimeout(180);assert.deepEqual(await positions(reduced),still);
    await checkReduced();await reduced.close();
    console.log('Login ants: desktop, touch phone/tablet, pause persistence, resize, reduced motion and CSP OK');
  } finally {if(browser)await browser.close();server.close();}
})().catch(err=>{console.error(err);process.exitCode=1;});
