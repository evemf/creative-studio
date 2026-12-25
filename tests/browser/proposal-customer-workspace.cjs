// Brand navigation on the real authenticated test instance; no generation or publication.
const { chromium }=require('playwright');
const assert=require('node:assert/strict');
const path=require('node:path');
(async()=>{
 const browser=await chromium.launch(process.env.CHROME_BIN?{executablePath:process.env.CHROME_BIN}:{});
 try {
  for(const viewport of [{width:1440,height:900},{width:390,height:844}]){
   const ctx=await browser.newContext({viewport,hasTouch:viewport.width<500});
   const page=await ctx.newPage();const errors=[];page.on('pageerror',e=>errors.push(e.message));
   const base=process.env.STUDIO_URL||'http://127.0.0.1:8099';
   await page.goto(base+'/index.php');
   await page.fill('input[name=email]',process.env.STUDIO_EMAIL);
   await page.fill('input[name=password]',process.env.STUDIO_PASS);
   await Promise.all([page.waitForURL(u=>!u.pathname.endsWith('/index.php')),page.press('input[name=password]','Enter')]);
   await page.goto(base+'/home.php');
   const brand=await page.locator('#home-brand option[value]:not([value=""])').first().getAttribute('value');
   assert.match(brand,/^[1-9][0-9]*$/);
   await page.goto(base+'/home.php?brand='+brand);
   assert.equal(await page.locator('main').getAttribute('data-workspace-brand'),brand);
   assert.equal(await page.locator('#home-brand').inputValue(),brand);
   await page.locator('.studio-sidebar a[href="contents.php?brand='+brand+'"]').waitFor({state:'attached'});
   const workflow=page.locator('.home-workflow');
   assert.equal(await workflow.locator('a').count(),4);
   // Change only the DOM context marker to exercise all CSS modes; auth and permissions are unchanged.
   const context=page.locator('.studio-workspace-context').first();
   await context.waitFor({state:'attached'});
   const originalMode=await context.getAttribute('data-workspace-mode');
   const expectedGold='rgb(221, 156, 14)', expectedInk='rgb(33, 27, 18)', expectedHover='rgb(197, 138, 9)';
   const create=page.locator('#home-brief .cw-primary');
   const explore=workflow.getByRole('link',{name:/Explorar propuestas/});
   const secondary=workflow.getByRole('link',{name:/Mis contenidos/});
   const color=(locator,property)=>locator.evaluate((node,p)=>getComputedStyle(node)[p],property);
   await page.waitForFunction(()=>[...document.styleSheets].some(s=>s.href&&s.href.includes('ui-contrast.css')));
   for(const mode of ['client','delegated','platform']){
    await context.evaluate((node,value)=>node.dataset.workspaceMode=value,mode);
    await page.mouse.move(0,0);
    for(const action of [create,explore]){
     assert.equal(await color(action,'backgroundColor'),expectedGold,mode+' primary background');
     assert.equal(await color(action,'color'),expectedInk,mode+' primary text');
    }
    assert.equal(await color(explore.locator('small'),'color'),expectedInk,mode+' proposal caption contrast');
    assert.notEqual(await color(secondary,'backgroundColor'),expectedGold,mode+' secondary is not a primary action');
    assert.equal(await page.evaluate(()=>getComputedStyle(document.body).getPropertyValue('--ui-primary').trim()),'#dd9c0e',mode+' shared primary token');
    if(mode==='platform')assert.equal(await color(context,'backgroundColor'),'rgb(36, 68, 92)','Admin identity stays in context bar');
    if(viewport.width>=500){
     await explore.hover();assert.equal(await color(explore,'backgroundColor'),expectedHover,mode+' primary hover');
    }
   }
   await context.evaluate((node,value)=>node.dataset.workspaceMode=value,originalMode);
   await page.mouse.move(0,0);
   assert.equal(await workflow.getByRole('link',{name:/Mis contenidos/}).getAttribute('href'),'contents.php?brand='+brand);
   assert.equal(await page.locator('.home-advanced').getAttribute('open'),null);
   await page.goto(base+'/contents.php?brand='+brand);
   assert.equal(await page.locator('main').getAttribute('data-workspace-brand'),brand);
   const saved=page.locator('.content-view-tabs').getByRole('link',{name:'Guardados',exact:true});
   await saved.waitFor({state:'visible'});
   assert.equal(new URL(await saved.getAttribute('href'),base).searchParams.get('brand'),brand);
   await saved.click();
   assert.equal(await page.locator('.content-view-tabs a[aria-current="page"]').innerText(),'Guardados');
   assert.equal(await page.locator('select[name=brand]').inputValue(),brand);
   await page.locator('.studio-sidebar a[aria-current="page"]').waitFor({state:'attached'});
   assert.equal(await page.locator('.studio-sidebar a[aria-current="page"]').getAttribute('href'),'contents.php?brand='+brand);
   await page.goto(base+'/contents.php?brand='+brand);
   const preparation=page.getByRole('link',{name:'En preparación',exact:true});
   await preparation.waitFor({state:'visible'});
   assert.equal(await page.locator('.content-links').isVisible(),true,'Publication actions must be visible');
   const destination=new URL(await preparation.getAttribute('href'),base);
   assert.equal(destination.searchParams.get('brand'),brand);
   await preparation.click();
   assert.equal(new URL(page.url()).searchParams.get('brand'),brand);
   assert.equal(await page.locator('select[name=brand]').inputValue(),brand);
   await page.goto(base+'/home.php?brand=0');
   assert.equal(await page.locator('main').getAttribute('data-workspace-brand'),'0');
   await page.locator('.studio-sidebar a[href="contents.php"]').waitFor({state:'attached'});
   // A card can preview every page without navigating or changing another card.
   const fixture=await ctx.newPage();
   const card='<div class="content-preview"><div class="content-media" data-content-carousel><div class="content-media-slides"><div class="content-media-slide" data-content-slide>Uno</div><div class="content-media-slide" data-content-slide>Dos</div><div class="content-media-slide" data-content-slide>Tres</div></div><div class="content-carousel-controls" data-carousel-controls hidden><button data-carousel-prev>‹</button><span data-carousel-count></span><button data-carousel-next>›</button></div></div></div>';
   await fixture.setContent('<section class="content-grid">'+card+card+'</section>');
   await fixture.addStyleTag({path:path.resolve(__dirname,'../../public/contents.css')});
   await fixture.addScriptTag({path:path.resolve(__dirname,'../../public/content-carousel.js')});
   const first=fixture.locator('[data-content-carousel]').first(),other=fixture.locator('[data-content-carousel]').last();
   assert.equal(await first.locator('[data-carousel-prev]').isDisabled(),true);
   assert.equal(await first.locator('[data-content-slide]:visible').count(),1);
   await first.locator('[data-carousel-next]').click();
   assert.equal(await first.locator('[data-content-slide]:visible').innerText(),'Dos');
   assert.equal(await other.locator('[data-carousel-count]').innerText(),'1 / 3');
   await first.locator('[data-carousel-next]').click();
   assert.equal(await first.locator('[data-carousel-next]').isDisabled(),true);
   await first.locator('[data-carousel-prev]').click();
   assert.equal(await first.locator('[data-carousel-count]').innerText(),'2 / 3');
   await fixture.close();
   assert.deepEqual(errors,[]);
   console.log('Customer brand workflow OK: '+viewport.width+'px');
   await ctx.close();
  }
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
