// Brand navigation on the real authenticated test instance; no generation or publication.
const { chromium }=require('playwright');
const assert=require('node:assert/strict');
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
   assert.equal(await workflow.getByRole('link',{name:/Mis contenidos/}).getAttribute('href'),'contents.php?brand='+brand);
   assert.equal(await page.locator('.home-advanced').getAttribute('open'),null);
   await page.goto(base+'/contents.php?brand='+brand);
   assert.equal(await page.locator('main').getAttribute('data-workspace-brand'),brand);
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
   assert.deepEqual(errors,[]);
   console.log('Customer brand workflow OK: '+viewport.width+'px');
   await ctx.close();
  }
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
