const {chromium}=require('playwright');
const assert=require('node:assert/strict');
(async()=>{const browser=await chromium.launch({executablePath:process.env.CHROME_BIN||undefined});try{
 const page=await browser.newPage({viewport:{width:1440,height:900}});const errors=[];page.on('pageerror',e=>errors.push(e.message));
 await page.goto(process.env.STUDIO_URL+'/index.php');await page.fill('input[name=email]',process.env.STUDIO_EMAIL);await page.fill('input[name=password]',process.env.STUDIO_PASS);await Promise.all([page.waitForURL(u=>!u.pathname.endsWith('/index.php')),page.press('input[name=password]','Enter')]);
 await page.goto(process.env.STUDIO_URL+'/agents.php');
 await page.waitForSelector('.scene-person,.team-desk.occupied');
 const scene=page.locator('#team-floor.scene-map');
 if(await scene.count()){
  const bounds=()=>page.evaluate(()=>{const v=document.querySelector('.office-viewport'),m=document.querySelector('#team-floor');return {vw:v.clientWidth,vh:v.clientHeight,w:m.offsetWidth,h:m.offsetHeight};});
  const covers=async()=>{const b=await bounds();assert(b.w>=b.vw-1&&b.h>=b.vh-1,JSON.stringify(b));};
  const contained=async()=>{const b=await bounds();assert(b.w<=b.vw+1&&b.h<=b.vh+1,JSON.stringify(b));};
  await contained();
  await page.click('#zoom-reset');await contained();assert(await page.locator('#zoom-out').isDisabled());assert.equal(await page.locator('.office-viewport').evaluate(e=>e.scrollTop),0,'Reset must show the top of the office');
  await page.click('#zoom-overview');await page.waitForFunction(()=>{const v=document.querySelector('.office-viewport'),m=document.querySelector('#team-floor');return Math.abs(m.offsetHeight-v.clientHeight)<=2&&Math.abs(m.offsetWidth-v.clientWidth)<=2;});await page.click('#zoom-fit');
  await page.click('#office-auto-idle');assert.equal(await page.locator('#office-auto-idle').getAttribute('aria-pressed'),'false');assert.equal(await page.locator('.scene-standing').count(),0,'Paused office should keep agents at desks');
  await page.click('#zoom-in');assert(!(await page.locator('#zoom-out').isDisabled()));
  const first=page.locator('.scene-person').first();const id=await first.getAttribute('data-worker');
  await page.selectOption('#scene-locate',id);await covers();assert(await first.evaluate(e=>document.activeElement===e));
  await first.click();await page.waitForSelector('#team-detail[open]');await page.click('#focus-worker');assert(!(await page.locator('#team-detail').evaluate(e=>e.open)));
  await page.click('#zoom-fit');await contained();assert(await page.locator('#zoom-out').isDisabled());
  await page.click('[data-feed=team]');assert(await page.locator('#office-scoreboard table').isVisible());await page.click('[data-feed=active]');assert(await page.locator('#office-activity').isVisible());assert(!(await page.locator('#office-scoreboard').isVisible()));
 }else{await page.locator('.team-desk.occupied').first().click();await page.waitForSelector('#team-detail[open]');await page.click('#close-team');}
 assert(await page.locator('#office-auto-idle').isVisible());await page.click('#show-avatar-gallery');await page.waitForSelector('#avatar-gallery[open]');assert.equal(await page.locator('#avatar-gallery-grid figure').count(),13);await page.waitForFunction(()=>[...document.querySelectorAll('#avatar-gallery-grid img')].every(i=>i.complete&&i.naturalWidth>0&&!i.hidden));await page.locator('#avatar-gallery-grid button').nth(11).click();assert(await page.locator('#avatar-inventory-detail').isVisible());assert(await page.locator('#avatar-inventory-grid').getByText('avatars/12/seat-1.webp',{exact:true}).isVisible());await page.click('#avatar-inventory-back');assert(await page.locator('#avatar-gallery-grid').isVisible());await page.click('#close-avatar-gallery');
 await page.click('#arrange');await page.waitForSelector('.room-arrange');await page.click('#arrange');await page.setViewportSize({width:390,height:844});if(await scene.count()){await page.click('#zoom-reset');await page.waitForFunction(()=>{const v=document.querySelector('.office-viewport'),m=document.querySelector('#team-floor');return m.offsetWidth<=v.clientWidth+1&&m.offsetHeight<=v.clientHeight+1;});}await page.reload();await page.waitForSelector('.scene-person,.team-desk.occupied');assert(await page.locator('.office-viewport').isVisible(),'Mobile reload opens map');await page.click('[data-office-view=directory]');assert(await page.locator('#office-directory').isVisible());assert(!(await page.locator('.office-viewport').isVisible()));await page.click('[data-office-view=map]');assert(await page.locator('.office-viewport').isVisible());assert(!(await page.locator('#office-directory').isVisible()));await page.screenshot({path:process.env.STUDIO_SCREENSHOT||'/tmp/studio-office-mobile.png'});assert.deepEqual(errors,[]);console.log('Office browser OK');
}finally{await browser.close()}})().catch(e=>{console.error(e);process.exitCode=1});
