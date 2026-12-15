// Client social connections page, desktop and mobile: four networks per brand, plain states, no overflow. No OAuth submission.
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
   const res=await page.goto(base+'/connections.php');assert.equal(res.status(),200);
   await page.locator('h1',{hasText:'Redes sociales'}).waitFor();
   const brands=page.locator('section.social-brand');assert.ok(await brands.count()>=1,'at least one brand');
   assert.equal(await brands.first().locator('li.social-channel').count(),4,'four networks');
   for(const s of await page.locator('.social-status').allInnerTexts())assert.ok(!/OAuth|token|config/i.test(s),`plain status: ${s}`);
   const overflow=await page.evaluate(()=>document.documentElement.scrollWidth-document.documentElement.clientWidth);
   assert.ok(overflow<=1,`no horizontal overflow (${overflow}px)`);
   // Every action is reachable: a button or a short explanation, never an empty card.
   for(const card of await brands.first().locator('li.social-channel').all())assert.ok(await card.locator('.social-actions button, .social-actions a, .social-note').count()>=1,'card has an action or explanation');
   await page.screenshot({path:`${shots}/connections-${tag}.png`,fullPage:true});
   // Proposals: selecting a card reveals the bulk bar (when the fixture has cards).
   await page.goto(base+'/proposals.php');
   const box=page.locator('[data-select]').first();
   if(await box.count()){await box.check();const bar=page.locator('[data-bulkbar]');await bar.waitFor({state:'visible'});
    assert.match(await bar.locator('[data-bulk-count]').innerText(),/1 seleccionada/);
    const bb=await bar.boundingBox();assert.ok(bb.width<=viewport.width,'bulk bar fits');
    await page.screenshot({path:`${shots}/proposals-selection-${tag}.png`,fullPage:false});
    await bar.locator('[data-bulk-clear]').click();await bar.waitFor({state:'hidden'});}
   // Superadmin credential diagnosis (no key in the fixture: no provider call).
   await page.goto(base+'/admin.php?tab=services');
   await Promise.all([page.waitForURL(/credential-diagnosis/),page.locator('#credential-diagnosis button',{hasText:'Diagnosticar RunPod'}).click()]);
   await page.locator('.cred-result').waitFor();
   assert.match(await page.locator('.cred-verdict').innerText(),/Sin clave/);
   const o3=await page.evaluate(()=>document.documentElement.scrollWidth-document.documentElement.clientWidth);assert.ok(o3<=1,`diagnosis overflow ${o3}`);
   await page.locator('#credential-diagnosis').screenshot({path:`${shots}/credential-diagnosis-${tag}.png`});
   assert.deepEqual(errors,[],errors.join('\n'));
   await ctx.close();
  }
  console.log('Social connections and proposal selection OK');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
