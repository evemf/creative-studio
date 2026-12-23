// Exercise the real authenticated page, real pinned model files and WebGL.
// No webcam, paid API, or publishing is invoked.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const path=require('node:path');
(async()=>{
 const browser=await chromium.launch({executablePath:process.env.CHROME_BIN||undefined,args:['--enable-unsafe-swiftshader','--use-angle=swiftshader']});
 try{
  const page=await browser.newPage({viewport:{width:1440,height:1000}});
  const errors=[];page.on('pageerror',e=>errors.push(e.message));
  const base=process.env.STUDIO_URL;
  await page.goto(base+'/index.php');
  await page.fill('input[name=email]',process.env.STUDIO_EMAIL);
  await page.fill('input[name=password]',process.env.STUDIO_PASS);
  await Promise.all([page.waitForURL(u=>!u.pathname.endsWith('/index.php')),page.press('input[name=password]','Enter')]);
  await page.goto(base+'/avatar-live.php');
  const status=page.locator('#live-status'),canvas=page.locator('#live-canvas'),manual=page.locator('#live-jaw-test');
  await page.locator('#live-diagnostics').evaluate(e=>e.open=true);
  for(const name of ['female','male']){
   await page.locator('#live-character').evaluate(e=>e.closest('details').open=true);
   await page.locator('#live-character').selectOption(name);
   await page.locator('#live-canvas[data-presenter="'+name+'"]').waitFor({state:'visible',timeout:60000});
   await page.locator('#live-jaw-test:enabled').waitFor({state:'visible',timeout:10000});
   assert.match(await status.innerText(),/GLB importado/);
   assert.match(await page.locator('#live-rig-status').textContent(),/GLB facial/);
   assert.match(await page.locator('#live-capabilities').textContent(),/Manos: 15 \+ 15 articulaciones/);
   await page.locator('[data-live-shot="gesture"]').click();assert.equal(await page.locator('[data-live-shot="gesture"]').getAttribute('aria-pressed'),'true');
   const gesture=page.locator('#live-gesture-test');await gesture.selectOption('open');const handOpen=await canvas.screenshot({path:path.join(process.env.STUDIO_SHOTS,'presenter-'+name+'-hands-open.png')});await gesture.selectOption('fist');const handFist=await canvas.screenshot({path:path.join(process.env.STUDIO_SHOTS,'presenter-'+name+'-hands-fist.png')});assert.notDeepEqual(handOpen,handFist,'finger poses change rendered frame');await gesture.selectOption('rest');
   await page.locator('[data-live-shot="portrait"]').click();assert.equal(await page.locator('[data-live-shot="portrait"]').getAttribute('aria-pressed'),'true');
   async function jaw(value){await manual.focus();await manual.press(value?'End':'Home');await page.waitForTimeout(300);}
   await jaw(0);const closed=await canvas.screenshot({path:path.join(process.env.STUDIO_SHOTS,'presenter-'+name+'-closed.png')});
   await jaw(1);assert.ok(Number(await page.locator('#live-jaw-meter').getAttribute('value'))>=25,'jaw input drives substantial but bounded opening');
   const open=await canvas.screenshot({path:path.join(process.env.STUDIO_SHOTS,'presenter-'+name+'-open.png')});
   const comparison=await page.evaluate(async images=>{
    async function read(s){const im=new Image();im.src='data:image/png;base64,'+s;await im.decode();const c=document.createElement('canvas');c.width=im.width;c.height=im.height;const g=c.getContext('2d');g.drawImage(im,0,0);return {w:c.width,h:c.height,data:g.getImageData(0,0,c.width,c.height).data};}
    const a=await read(images[0]),b=await read(images[1]);let diff=0,center=0,foreground=0;
    for(let y=0;y<a.h;y++)for(let x=0;x<a.w;x++){const i=(y*a.w+x)*4;
     if(Math.abs(a.data[i]-a.data[0])+Math.abs(a.data[i+1]-a.data[1])+Math.abs(a.data[i+2]-a.data[2])>45)foreground++;
     if(Math.abs(a.data[i]-b.data[i])+Math.abs(a.data[i+1]-b.data[i+1])+Math.abs(a.data[i+2]-b.data[i+2])>35){diff++;if(x>a.w*.15&&x<a.w*.85&&y>a.h*.10&&y<a.h*.8)center++;}
    }return {diff,center,foreground,total:a.w*a.h};
   },[closed.toString('base64'),open.toString('base64')]);
   assert.ok(comparison.foreground/comparison.total>.15,name+' presenter is visibly rendered: '+JSON.stringify(comparison));
   assert.ok(comparison.center>40,name+' facial render changes between closed/open mouth: '+JSON.stringify(comparison));
   await jaw(0);
   const expression=page.locator('#live-face-test');await expression.selectOption('round');const rounded=await canvas.screenshot({path:path.join(process.env.STUDIO_SHOTS,'presenter-'+name+'-rounded.png')});assert.notDeepEqual(rounded,closed,'rounded lips visibly change the render');await expression.selectOption('surprise');const surprise=await canvas.screenshot({path:path.join(process.env.STUDIO_SHOTS,'presenter-'+name+'-surprise.png')});assert.notDeepEqual(surprise,rounded,'surprise differs from rounded lips');await expression.selectOption('neutral');
   await page.locator('#live-delivery').evaluate(e=>e.closest('details').open=true);
   await page.locator('#live-delivery').selectOption('warm');
   const warm=await canvas.screenshot({path:path.join(process.env.STUDIO_SHOTS,'presenter-'+name+'-warm.png')});
   assert.notDeepEqual(warm,closed,'voluntary warm expression changes actual rendered frame');
   assert.match(await page.locator('#live-capabilities').textContent(),/Mirada: compatible/);
   await page.locator('#live-delivery').selectOption('natural');
   const reset=await canvas.screenshot({path:path.join(process.env.STUDIO_SHOTS,'presenter-'+name+'-neutral-reset.png')});
   assert.notDeepEqual(reset,warm,'neutral profile clears the staged smile');
   console.log(name+' real presenter articulation render OK',comparison);
  }
  await page.locator('#live-character').evaluate(e=>e.closest('details').open=true);
  await page.locator('#live-character').selectOption('cartoon');
  await page.locator('#live-canvas[data-presenter="cartoon"]').waitFor({state:'visible'});
  await page.locator('[data-live-shot="full"]').click();
  assert.equal(await canvas.getAttribute('data-framing'),'full');
  const whole=await canvas.screenshot({path:path.join(process.env.STUDIO_SHOTS,'cartoon-full.png')});
  await page.locator('[data-live-shot="gesture"]').click();
  const g=page.locator('#live-gesture-test');
  await g.selectOption('open');const handsOpen=await canvas.screenshot({path:path.join(process.env.STUDIO_SHOTS,'cartoon-hands-open.png')});
  await g.selectOption('fist');const handsFist=await canvas.screenshot({path:path.join(process.env.STUDIO_SHOTS,'cartoon-hands-fist.png')});
  assert.notDeepEqual(handsOpen,handsFist,'cartoon fingers visibly articulate');
  await g.selectOption('rest');
  await page.locator('[data-live-shot="close"]').click();
  const expression=page.locator('#live-face-test');await expression.selectOption('neutral');
  const cartoonNeutral=await canvas.screenshot({path:path.join(process.env.STUDIO_SHOTS,'cartoon-neutral.png')});
  await expression.selectOption('tongue');
  const cartoonTongue=await canvas.screenshot({path:path.join(process.env.STUDIO_SHOTS,'cartoon-tongue.png')});
  assert.notDeepEqual(cartoonNeutral,cartoonTongue,'cartoon tongue changes oral rendering');
  assert.notDeepEqual(whole,cartoonTongue,'full and close framing differ');
  await page.locator('#live-angle').selectOption('profile-right');
  assert.equal(await canvas.getAttribute('data-angle'),'profile-right');
  const profile=await canvas.screenshot({path:path.join(process.env.STUDIO_SHOTS,'cartoon-profile.png')});
  assert.notDeepEqual(profile,cartoonTongue,'profile camera changes rendered view');
  await page.locator('#live-camera-reset').click();
  assert.equal(await canvas.getAttribute('data-framing'),'gesture');
  assert.equal(await canvas.getAttribute('data-angle'),'front');
  const styled={};
  for(const name of ['studio-woman','studio-man']){
   await page.locator('#live-character').evaluate(e=>e.closest('details').open=true);
   await page.locator('#live-character').selectOption(name);
   await page.locator('#live-canvas[data-presenter="'+name+'"]').waitFor({state:'visible'});
   await page.locator('#live-diagnostics').evaluate(e=>e.open=true);
   const expression=page.locator('#live-face-test');await expression.selectOption('neutral');
   const frames=[];
   for(const shot of ['full','gesture','close']){
    await page.locator('[data-live-shot="'+shot+'"]').click();
    assert.equal(await canvas.getAttribute('data-framing'),shot);
    frames.push(await canvas.screenshot({path:path.join(process.env.STUDIO_SHOTS,name+'-'+shot+'.png')}));
   }
   assert.notDeepEqual(frames[0],frames[1]);assert.notDeepEqual(frames[1],frames[2]);styled[name]=frames[2];
   await expression.selectOption('sneer');assert.notDeepEqual(await canvas.screenshot(),frames[2],'nose and mouth movement changes original avatar');
   await expression.selectOption('neutral');
  }
  assert.notDeepEqual(styled['studio-woman'],styled['studio-man'],'two visually distinct characters');
  await page.setViewportSize({width:390,height:844});
  assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+2),'mobile fits viewport');
  await page.screenshot({path:path.join(process.env.STUDIO_SHOTS,'avatar-presenter-mobile.png'),fullPage:true});
  assert.deepEqual(errors,[]);
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
