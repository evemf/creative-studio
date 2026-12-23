// Proposals page layout and the separated global catalogue page, desktop and mobile. No submission.
const { chromium }=require('playwright');
const assert=require('node:assert/strict');
(async()=>{
 const browser=await chromium.launch(process.env.CHROME_BIN?{executablePath:process.env.CHROME_BIN}:{} );
 const base=process.env.STUDIO_URL||'http://127.0.0.1:8099';const shots=process.env.STUDIO_SHOTS||'/tmp';
 try{
  for(const viewport of [{width:1440,height:900},{width:390,height:844}]){
   const tag=viewport.width<500?'mobile':'desktop';
   const ctx=await browser.newContext({viewport,hasTouch:viewport.width<500});
   const page=await ctx.newPage();const errors=[];page.on('pageerror',e=>errors.push(e.message));
   page.on('console',m=>{if(m.type()==='error')errors.push(m.text());});
   await page.goto(base+'/index.php');
   await page.fill('input[name=email]',process.env.STUDIO_EMAIL);
   await page.fill('input[name=password]',process.env.STUDIO_PASS);
   await Promise.all([page.waitForURL(u=>!u.pathname.endsWith('/index.php')),page.press('input[name=password]','Enter')]);
   const res=await page.goto(base+'/proposals.php');assert.equal(res.status(),200);
   const head=page.locator('header.proposals-head');await head.waitFor();
   await page.waitForFunction(()=>getComputedStyle(document.documentElement).getPropertyValue('--studio-accent').trim()==='#dd9c0e');
   const hb=await head.boundingBox();
   assert.ok(hb.height<=(tag==='mobile'?108:100),`compact header (${hb.height}px)`);
   assert.equal(await page.locator('#catalogue-production').count(),0,'no catalogue administration');
   assert.equal(await page.getByText('Guía de configuración').count(),0);
   // The catalogue switch is the single navigation for the current collection; the header views only link elsewhere (no duplicates).
   assert.equal(await page.locator('.catalogue-collection-switch a').count(),4,'separate global publications, brand publications, brand ideas and global templates');
   const views=page.locator('.proposals-views a');assert.equal(await page.locator('.catalogue-collection-switch a[aria-current=page]').count(),1,'current collection marked once in the catalogue switch');
   assert.equal(await page.locator('.proposals-views a[href^="proposals.php"], .proposals-views a[href^="resources.php"]').count(),0,'no navigation duplicated in the header');
   assert.ok(await views.count()>=2);const vb=await page.locator('.proposals-views').boundingBox();assert.ok(vb.height<40,`views on one line (${vb.height}px)`);
   const primary=page.locator('header.proposals-head .cw-primary');assert.equal(await primary.isVisible(),tag==='desktop','header create action only on desktop; mobile uses the app bar');
   if(await primary.isVisible()){const color=await primary.evaluate(e=>getComputedStyle(e).backgroundColor);assert.equal(color,'rgb(221, 156, 14)','primary action uses the global gold');}
   assert.equal(await page.locator('.catalogue-toolbar .catalogue-collection-switch').count(),1);
   const more=page.locator('.catalogue-filters .filter-more');await more.waitFor();
   assert.equal(await more.evaluate(e=>e.open),false,'default advanced filters collapsed');
   await more.locator('summary').click();assert.equal(await more.evaluate(e=>e.open),true);
   assert.ok(await more.locator('select[name=style]').isVisible());
   await more.locator('summary').click();
   const generation=page.locator('.proposal-generate-panel');if(await generation.count()){assert.equal(await generation.evaluate(e=>e.open),false);await generation.locator(':scope > summary').click();assert.equal(await generation.evaluate(e=>e.open),true);await generation.locator(':scope > summary').click();}
   const overflow=await page.evaluate(()=>document.documentElement.scrollWidth-document.documentElement.clientWidth);
   assert.ok(overflow<=1,`no horizontal overflow (${overflow}px)`);
   await page.screenshot({path:`${shots}/proposals-${tag}.png`,fullPage:false});
   // One search box scoped to the current collection; generation is separate.
   const search=page.getByRole('searchbox',{name:'Buscar',exact:true});
   await search.fill('zzz-sin-resultados');
   await Promise.all([page.waitForURL(/q=zzz/),search.press('Enter')]);
   assert.ok(page.url().includes('q=zzz-sin-resultados'));
   assert.equal(await page.getByRole('searchbox',{name:'Buscar',exact:true}).inputValue(),'zzz-sin-resultados');
   assert.equal(await page.locator('input[type=search][name=q]').count(),1,'one collection search box');
   assert.equal(await page.locator('.landing-empty').count(),1,'empty search state');
   const cat=await page.goto(base+'/catalogue-admin.php');assert.equal(cat.status(),200);
   await page.locator('header.catalogue-admin-head h1').waitFor();assert.match(await page.title(),/Catálogo global/);
   assert.ok(await page.locator('.platform-nav a[href="catalogue-admin.php"][aria-current=page]').count()===1);
   const o2=await page.evaluate(()=>document.documentElement.scrollWidth-document.documentElement.clientWidth);assert.ok(o2<=1,`catalogue page overflow ${o2}`);
   await page.screenshot({path:`${shots}/catalogue-admin-${tag}.png`,fullPage:false});
   assert.deepEqual(errors,[],errors.join('\n'));
   await ctx.close();
  }
  console.log('Proposals layout and catalogue administration OK');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
