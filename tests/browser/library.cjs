// Shared library, desktop and mobile: stats, multilingual search, chips, thumbnails, multi-select, readable cards, proposals from the library.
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
   const res=await page.goto(base+'/resources.php?view=shared');assert.equal(res.status(),200);
   const stats=await page.locator('.lib-stats dd').allInnerTexts();
   const total=Number(stats[0]);assert.equal(stats.length,4,'four counters');assert.equal(total,tag==='desktop'?5:6,'originals available (one more after the desktop import)');
   assert.equal(Number(stats[1])+Number(stats[2]),total,'classified + pending = total');
   assert.ok(Number(stats[3])>=1,'library already feeds proposals');
   assert.equal(await page.locator('.lib-card').count(),total,'every original shown');
   // Thumbnails load (not the original) and are lazy.
   const img=page.locator('.lib-card img').first();await img.scrollIntoViewIfNeeded();
   assert.match(await img.getAttribute('src'),/thumb=(320|480)\b/);assert.equal(await img.getAttribute('loading'),'lazy');
   await page.waitForFunction(i=>i.complete&&i.naturalWidth>0,await img.elementHandle(),{timeout:15000}).catch(()=>{});
   assert.ok(await img.evaluate(i=>i.complete&&i.naturalWidth>0&&i.naturalWidth<=480),'thumbnail decoded (compact render, never the original)');
   // Multilingual search: Catalan "platja", English "beach" and Spanish "playa" find the same resource.
   for(const q of ['platja','beach','playa']){
    await page.fill('.lib-search input[name=q]',q);await Promise.all([page.waitForURL(u=>new URL(u).searchParams.get('q')===q),page.locator('.lib-search button').click()]);
    const titles=await page.locator('.lib-card h3').allInnerTexts();
    assert.ok(titles.length>=1&&/platja/i.test(titles[0]),`"${q}" finds the beach first (${titles.join(', ')})`);
   }
   await page.locator('.lib-search a',{hasText:'Limpiar filtros'}).click();await page.waitForURL(u=>!u.search.includes('q='));
   // Type filter and concept chips.
   await page.selectOption('.lib-search select[name=type]','sequence');await Promise.all([page.waitForURL(/type=sequence/),page.locator('.lib-search button').click()]);
   assert.equal(await page.locator('.lib-card').count(),3,'three sequence phases');
   await page.goto(base+'/resources.php?view=shared');
   const chip=page.locator('.lib-chips a').first();
   if(await chip.count()){await Promise.all([page.waitForURL(/concept=/),chip.click()]);assert.equal(await page.locator('.lib-chips a[aria-current=true]').count(),1);await page.goto(base+'/resources.php?view=shared');}
   // Hover state is visible.
   if(tag==='desktop'){const card=page.locator('.lib-card').first();const before=await card.evaluate(e=>getComputedStyle(e).boxShadow);await card.hover();await page.waitForTimeout(250);assert.notEqual(await card.evaluate(e=>getComputedStyle(e).boxShadow),before,'card hover feedback');}
   // Multi-select: toolbar appears with count, clear hides it.
   assert.ok(await page.locator('#lib-bulk').isHidden());
   const boxes=page.locator('.lib-select input');await boxes.nth(0).check();await boxes.nth(1).check();
   assert.ok(await page.locator('#lib-bulk').isVisible());assert.equal(await page.locator('[data-lib-count]').innerText(),'2 seleccionados');
   await page.locator('[data-lib-clear]').click();assert.ok(await page.locator('#lib-bulk').isHidden());
   // Readability: description and title fit their cards, no horizontal overflow.
   const overflow=await page.evaluate(()=>document.documentElement.scrollWidth-document.documentElement.clientWidth);
   assert.ok(overflow<=1,`no horizontal overflow (${overflow}px)`);
   const clipped=await page.evaluate(()=>[...document.querySelectorAll('.lib-card h3,.lib-feed,.lib-state')].filter(e=>e.scrollWidth>e.clientWidth+1).length);
   assert.equal(clipped,0,'no clipped labels');
   const small=await page.evaluate(()=>[...document.querySelectorAll('.lib-card small,.lib-card .lib-desc,.lib-tags a')].filter(e=>parseFloat(getComputedStyle(e).fontSize)<11).length);
   assert.equal(small,0,'text at least 11px');
   await page.screenshot({path:`${shots}/library-${tag}.png`,fullPage:true});
   if(tag==='desktop'){
    // Bulk add to the private library keeps the originals and lands in "Mi biblioteca".
    const brandSel=page.locator('.shared-library-intro select[name=brand]');
    if(await brandSel.count()){await Promise.all([page.waitForURL(/brand=\d+/),page.locator('.shared-library-intro button').click()]);}
    const b2=page.locator('.lib-select input');await b2.nth(0).check();await b2.nth(1).check();
    await Promise.all([page.waitForURL(/resources\.php\?brand=\d+#resource-\d+/),page.locator('#lib-bulk button[value=import_reusable_bulk]').click()]);
    assert.ok(await page.locator('#brand-resource-grid article').count()>=2,'copies in the private library');
    await page.goto(base+'/resources.php?view=shared');assert.equal(await page.locator('.lib-card').count(),total,'originals intact');
    // Importer: files mode shows transfer and server phases, then updated counters (available + pending analysis).
    await page.goto(base+'/shared-library-upload.php');
    const before=Number(await page.locator('[data-total]').innerText());
    await page.locator('[data-mode=files]').click();
    await page.locator('input[name="images[]"]:not([webkitdirectory])').setInputFiles([process.env.STUDIO_FX+'/foto.png']);
    assert.match(await page.locator('[data-selection-summary]').innerText(),/1 archivo/);
    await page.locator('input[name=approve]').check();
    await page.locator('#shared-upload-form button[type=submit]').click();
    await page.locator('[data-result]').waitFor({state:'visible',timeout:60000});
    assert.ok(!(await page.locator('[data-result]').getAttribute('class')||'').includes('error'),await page.locator('[data-result]').innerText());
    assert.equal(await page.locator('.upload-phases li[data-state=done]').count(),5,'all five phases completed');
    assert.equal(Number(await page.locator('[data-total]').innerText()),before+1,'counter updated');
    assert.ok(Number(await page.locator('[data-pending]').innerText())>=1,'pending analysis shown');
    await page.screenshot({path:`${shots}/library-import-${tag}.png`,fullPage:true});
   }
   assert.deepEqual(errors,[],errors.join('\n'));
   await ctx.close();
  }
  console.log('Shared library OK');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
