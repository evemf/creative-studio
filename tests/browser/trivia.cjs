// Trivia page, desktop and mobile: cards readable without overflow, sources reachable, carousel design created.
const { chromium }=require('playwright');
const assert=require('node:assert/strict');
(async()=>{
 const browser=await chromium.launch({});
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
   const res=await page.goto(base+'/trivia.php?lang=ca');assert.equal(res.status(),200);
   const cards=page.locator('.trivia-card');assert.ok(await cards.count()>=1,'questions shown');
   assert.equal(await cards.first().locator('.trivia-options li').count(),3,'three options');
   const overflow=await page.evaluate(()=>document.documentElement.scrollWidth-document.documentElement.clientWidth);
   assert.ok(overflow<=1,`no horizontal overflow (${overflow}px)`);
   await cards.first().locator('summary').click();assert.ok(await cards.first().locator('details a[href^="https://"]').isVisible(),'source link visible');
   await page.screenshot({path:`${shots}/trivia-${tag}.png`,fullPage:true});
   if(tag==='desktop'){
    await Promise.all([page.waitForURL(/graphic-create\.php\?brief=\d+/),cards.first().locator('button',{hasText:'Diseñar carrusel'}).click()]);
    await page.screenshot({path:`${shots}/trivia-design-${tag}.png`,fullPage:false});
   }
   assert.deepEqual(errors,[],errors.join('\n'));
   await ctx.close();
  }
  console.log('Trivia page OK');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
