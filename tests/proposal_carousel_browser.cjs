// Real Chromium, deterministic local media, no accounts or external services.
const assert=require('node:assert/strict');
const fs=require('node:fs'),path=require('node:path'),http=require('node:http');
const {chromium}=require('playwright-core');
const root=path.resolve(__dirname,'..');
let failPage=false,delay=0;
const server=http.createServer((req,res)=>{
 const pathname=new URL(req.url,'http://127.0.0.1').pathname;
 if(pathname==='/'){
  res.setHeader('Content-Type','text/html');
  res.end(`<!doctype html><meta charset="utf-8"><main><section data-gallery-connections="null"><article class="landing-card" data-proposal-card data-source="starter" data-source-id="one" data-brand="0"><div class="landing-preview"><img src="/slide/0" alt="Cover" width="200" height="250"><div data-card-slides hidden><button data-card-step="-1">Previous</button><span data-card-position></span><button data-card-step="1">Next</button><button data-card-play>Play</button></div></div><div class="landing-body"><input type="radio" value="instagram" data-proposal-network data-aspect="4:5" checked><span data-destination-name></span><span data-destination-route></span><span data-connection-state></span><button data-card-page="0">1</button><button data-card-page="1">2</button><button data-card-page="2">3</button><div data-preview-info></div></div></article></section><dialog id="proposal-mobile-dialog"><div class="pm-phone"></div><div class="pm-network-tabs"></div><p class="pm-note"></p><button data-pm-close>×</button></dialog></main><script>document.querySelector('[data-preview-info]').dataset.previewInfo=JSON.stringify({pages:['/slide/0','/slide/1','/slide/2'],kind:'carousel',sceneSeconds:2});</script><script src="/proposal-mobile.js"></script>`);
 }else if(pathname==='/proposal-mobile.js'){
  res.setHeader('Content-Type','text/javascript');res.end(fs.readFileSync(path.join(root,'public/proposal-mobile.js')));
 }else if(/^\/slide\/[0-2]$/.test(pathname)){
  const i=Number(pathname.split('/').pop());
  setTimeout(()=>{if(i===2&&failPage){res.statusCode=404;res.end();return;}res.setHeader('Cache-Control','no-store');res.setHeader('Content-Type','image/svg+xml');res.end(`<svg xmlns="http://www.w3.org/2000/svg" width="200" height="250"><rect width="200" height="250" fill="${['#163b38','#a45030','#443a77'][i]}"/></svg>`);},i>0?delay:0);
 }else{res.statusCode=404;res.end();}
});
(async()=>{
 await new Promise(resolve=>server.listen(0,'127.0.0.1',resolve));
 const browser=await chromium.launch({executablePath:process.env.CHROME_BIN||'/usr/bin/google-chrome',headless:true,args:['--no-sandbox']});
 try{
  for(const viewport of [{width:1280,height:800},{width:390,height:844}]){
   failPage=false;delay=0;
   const page=await browser.newPage({viewport});
   const errors=[];page.on('pageerror',e=>errors.push(e.message));
   await page.goto('http://127.0.0.1:'+server.address().port+'/');
   const card=page.locator('[data-proposal-card]'),position=card.locator('[data-card-position]');
   await page.waitForFunction(()=>document.querySelector('[data-proposal-card]').dataset.loadedSlide==='0');
   assert.equal(await position.textContent(),'1 / 3');
   // The image must remain on page one until the delayed next page actually loads.
   delay=450;await card.locator('[data-card-step="1"]').click();
   assert.equal(await card.getAttribute('aria-busy'),'true');
   assert.equal(await position.textContent(),'1 / 3');
   assert.equal(await card.locator('[data-card-page="0"]').getAttribute('aria-pressed'),'true');
   await page.waitForFunction(()=>document.querySelector('[data-proposal-card]').dataset.loadedSlide==='1');
   assert.equal(await position.textContent(),'2 / 3');
   // A failed new page preserves page two and allows the user to retry.
   failPage=true;await card.locator('[data-card-step="1"]').click();
   await page.waitForFunction(()=>!document.querySelector('[data-proposal-card]').hasAttribute('aria-busy'));
   assert.equal(await position.textContent(),'2 / 3');
   assert.match(await card.locator('[data-card-feedback]').textContent(),/original se conserva/);
   assert.equal(await card.locator('[data-card-step="1"]').isDisabled(),false);
   failPage=false;await card.locator('[data-card-step="1"]').click();
   await page.waitForFunction(()=>document.querySelector('[data-proposal-card]').dataset.loadedSlide==='2');
   assert.equal(await position.textContent(),'3 / 3');
   assert.equal(await card.locator('[data-card-feedback]').count(),0);
   await card.locator('[data-card-play]').click();assert.equal(await card.locator('[data-card-play]').getAttribute('aria-pressed'),'true');
   await card.locator('[data-card-play]').click();assert.equal(await card.locator('[data-card-play]').getAttribute('aria-pressed'),'false');
   assert.deepEqual(errors,[]);await page.close();
  }
  console.log('Carousel preview indicator, delayed load, failure recovery and accessible playback controls passed (desktop/mobile)');
 }finally{await browser.close();server.close();}
})().catch(err=>{console.error(err);server.close();process.exitCode=1;});
