// Real browser checks against the isolated Studio test instance. No social submission.
const { chromium }=require('playwright');
const assert=require('node:assert/strict');
(async()=>{
 const browser=await chromium.launch(process.env.CHROME_BIN?{executablePath:process.env.CHROME_BIN}:{} );
 try{
  for(const viewport of [{width:1440,height:900},{width:390,height:844}]){
   const ctx=await browser.newContext({viewport,hasTouch:viewport.width<500});
   const page=await ctx.newPage();const errors=[];page.on('pageerror',e=>errors.push(e.message));
   const base=process.env.STUDIO_URL||'http://127.0.0.1:8099';
   await page.goto(base+'/index.php');
   await page.fill('input[name=email]',process.env.STUDIO_EMAIL);
   await page.fill('input[name=password]',process.env.STUDIO_PASS);
   await Promise.all([page.waitForURL(u => !u.pathname.endsWith('/index.php')), page.press('input[name=password]', 'Enter')]);
   await page.goto(base+'/proposals.php?templates=1&origin=shared');
   assert.equal(await page.locator('[data-proposal-card][data-origin-brand]:not([data-origin-brand="0"])').count(),0,'global templates never include private brand content');
   const card=page.locator('[data-proposal-card]').filter({has:page.locator('[data-proposal-network][value=facebook]')}).filter({has:page.locator('[data-proposal-network][value=instagram]')}).first();
   await card.waitFor();
   await card.locator('[data-proposal-network][value=facebook]').check();
   const copy=card.locator('[data-caption-summary]');
   if(await copy.count()){
    assert.ok(await copy.isVisible(),'publication copy visible by default');
    const expected=await card.locator('[data-proposal-network]:checked').getAttribute('data-caption-suggestion');
    assert.equal(await copy.textContent(),expected,'copy matches selected destination');
    await card.locator('.proposal-copy-preview summary').click();
    assert.ok(await card.locator('[data-caption-full]').isVisible(),'complete text accessible');
    assert.equal(await card.locator('[data-caption-full]').textContent(),expected);
    await card.locator('.proposal-copy-preview summary').click();
   }
   assert.ok(await page.locator('[data-caption-summary]').count()>0,'the template collection exposes example copy');
   assert.match(await card.locator('[data-destination-name]').textContent(),/Facebook/);
   assert.ok(await card.locator('[data-proposal-network]:checked').count()>=1);
   await card.locator('[data-preview-open]').click();
   // Shared social preview (mobile/desktop/grid, safe zones); the legacy mobile dialog remains as fallback.
   const ssp=page.locator('dialog.ssp-dialog[open]');
   await page.locator('dialog.ssp-dialog[open] .ssp-phone[data-network=facebook], #proposal-mobile-dialog[open] .pm-phone[data-network=facebook]').first().waitFor();
   if(await ssp.count()){
    // Networks are buttons (the select stays as hidden state); fall back to the select if visible.
    const netButton=ssp.locator('.ssp-networks button[data-network=instagram]');
    if(await netButton.count())await netButton.click();else await ssp.locator('select[aria-label="Red social"]').selectOption('instagram');
    assert.equal(await ssp.locator('.ssp-networks button[data-network=instagram]').getAttribute('aria-pressed'),'true','Instagram marked as the active network');
    await ssp.locator('.ssp-phone[data-network=instagram]').waitFor();
    await ssp.locator('select[aria-label="Dispositivo"]').selectOption('grid');
    if(JSON.parse(await card.locator('[data-preview-info]').getAttribute('data-preview-info')).kind==='story'){
     // Stories never reach the profile grid: the preview says so instead of drawing a false one.
     assert.equal(await ssp.locator('.ssp-grid .ssp-cell').count(),0,'a story is not drawn in the grid');
     assert.match(await ssp.locator('.ssp-grid-note').innerText(),/stories no aparecen/i);
    }else{
     assert.equal(await ssp.locator('.ssp-grid .ssp-cell').count(),9,'profile grid shows nine cells');
     assert.equal(await ssp.locator('.ssp-cell-current img, .ssp-cell-current video').count(),1,'the piece is in the first grid cell');
    }
    await page.screenshot({path:(process.env.STUDIO_SHOTS||'/tmp')+'/social-grid-'+(viewport.width<500?'mobile':'desktop')+'.png'});
    await ssp.getByRole('button',{name:'Cerrar'}).click();
   }else{
    await page.locator('.pm-network-tabs').getByRole('button',{name:'Instagram',exact:true}).click();
    await page.locator('.pm-phone[data-network=instagram]').waitFor();
    await page.locator('[data-pm-close]').click();
   }
   assert.ok(await card.locator('[data-proposal-network][value=instagram]').isChecked());
   assert.match(await card.locator('[data-destination-name]').textContent(),/Instagram/);
   assert.equal(await card.locator('select[name=network]').count(),0);
   // A feed piece does occupy the grid, whatever the first card was.
   const infos=await page.locator('[data-preview-info]').evaluateAll(a=>a.map(e=>JSON.parse(e.dataset.previewInfo)));
   const feed=infos.findIndex(x=>!['story','reel'].includes(x.kind)&&(x.networks||[]).includes('instagram'));
   assert.ok(feed>=0,'the collection offers a feed piece for Instagram: '+JSON.stringify(infos.map(x=>x.kind)));
   const feedCard=page.locator('[data-proposal-card]').filter({has:page.locator('[data-preview-info]')}).nth(feed);
   await feedCard.locator('[data-proposal-network][value=instagram]').check();await feedCard.locator('[data-preview-open]').click();await ssp.waitFor();
   await ssp.locator('select[aria-label="Dispositivo"]').selectOption('grid');
   assert.equal(await ssp.locator('.ssp-grid .ssp-cell').count(),9,'nine grid cells for a feed piece');
   assert.equal(await ssp.locator('.ssp-cell-current img, .ssp-cell-current video, .ssp-cell-current canvas').count(),1,'the feed piece is in the first cell');
   await ssp.getByRole('button',{name:'Cerrar'}).click();
   // Media cards, when present in the fixture, must submit the same radio selection.
   await page.goto(base+'/proposals.php');
   const cards=page.locator('[data-proposal-card]:has(.landing-card-form)');
   for(const c of await cards.all()){
    const n=c.locator('[data-proposal-network]').last();
    await n.check();
    const actual=await c.locator('.landing-card-form').evaluate(f=>new FormData(f).get('network'));
    assert.equal(actual,await n.inputValue());
    const first=c.locator('[data-proposal-network]').first();await first.check();if(await c.locator('[data-proposal-network]').count()>1){assert.equal(await c.locator('[data-proposal-network]:checked').count(),2);assert.equal((await c.locator('.landing-card-form').evaluate(f=>new FormData(f).getAll('targets[]'))).length,2);}
    assert.equal(await c.locator('select[name=network]').count(),0);
   }
   assert.deepEqual(errors,[]);
   console.log('Proposal selector and mobile preview OK: '+viewport.width+'px');
   await ctx.close();
  }
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
