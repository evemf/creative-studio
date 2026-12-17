// Exercise the real preview and carousel scripts with local, deterministic media.
// No credentials, uploads, paid services or publishing.
const assert=require('node:assert/strict');
const fs=require('node:fs'),path=require('node:path'),http=require('node:http');
const {execFileSync}=require('node:child_process');
const {chromium}=require('playwright-core');
const root=path.resolve(__dirname,'..');
const profiles=JSON.parse(execFileSync('php',['-r',"require 'src/NetworkProfiles.php'; echo json_encode(studio_social_preview_profiles());"],{cwd:root,encoding:'utf8'}));
const out=process.env.STUDIO_VISUAL_OUTPUT||path.join(root,'test-results','social-visual');
fs.mkdirSync(out,{recursive:true});
const files=new Set(['social-preview.js','social-preview.css','proposal-mobile.js','proposal-mobile.css','assistant-landing.css','creative-workspace-v3.css','studio.css','style.css']);
const server=http.createServer((req,res)=>{
 const u=new URL(req.url,'http://127.0.0.1');
 if(u.pathname==='/fixture'){
  res.setHeader('Content-Type','text/html');
  res.end('<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'+[...files].filter(f=>f.endsWith('.css')).map(f=>'<link rel="stylesheet" href="/'+f+'">').join('')+'<body class="creative-workspace"><main><section data-gallery-connections="null"><article class="landing-card" data-proposal-card data-source="starter" data-source-id="test" data-brand="0"><div class="landing-preview"><img src="/slide/0" alt="Cover"><div data-card-slides class="card-slide-nav" hidden><button type="button" data-card-step="-1">‹</button><span data-card-position></span><button type="button" data-card-step="1">›</button></div></div><div class="landing-body"><input type="radio" value="instagram" data-proposal-network data-aspect="4:5" checked><span data-destination-name></span><span data-destination-route></span><span data-connection-state></span><button type="button" data-card-page="0">1</button><button type="button" data-card-page="1">2</button><div data-preview-info></div><button type="button" data-preview-open>Ver y personalizar</button></div></article></section><dialog id="proposal-mobile-dialog"><div class="pm-phone"></div><div class="pm-network-tabs"></div><p class="pm-note"></p><button data-pm-close>×</button></dialog></main><script src="/social-preview.js"></script><script>document.querySelector("[data-preview-info]").dataset.previewInfo=JSON.stringify({pages:["/slide/0","/slide/1","/slide/2"],kind:"carousel",mime:"image/svg+xml",title:"Cambio",caption:"Un paso cada día",brand:"Marca de ejemplo",networks:["instagram"],default:"instagram",presentations:{instagram:{name:"Instagram",surface:"carousel",aspect:"4:5",vertical:false,label:"Carrusel",route:"Borrador",captionLimit:2200}},total:3});</script><script src="/proposal-mobile.js"></script></body>');
 }else if(/^\/slide\/[0-2]$/.test(u.pathname)){
  const i=Number(u.pathname.split('/').pop());res.setHeader('Content-Type','image/svg+xml');res.end('<svg xmlns="http://www.w3.org/2000/svg" width="1080" height="1350"><rect width="100%" height="100%" fill="'+['#163b38','#a45030','#443a77'][i]+'"/><text x="540" y="650" font-size="90" fill="white" text-anchor="middle">Página '+(i+1)+'</text></svg>');
 }else if(files.has(u.pathname.slice(1))){const f=u.pathname.slice(1);res.setHeader('Content-Type',f.endsWith('.css')?'text/css':'text/javascript');res.end(fs.readFileSync(path.join(root,'public',f)));}
 else{res.statusCode=404;res.end();}
});
(async()=>{
 await new Promise(resolve=>server.listen(0,'127.0.0.1',resolve));
 const browser=await chromium.launch({executablePath:process.env.CHROME_BIN||'/usr/bin/google-chrome',headless:true,args:['--no-sandbox']});
 try{
  const page=await browser.newPage({viewport:{width:1440,height:960}});const errors=[];page.on('pageerror',e=>errors.push(e.message));
  await page.goto('http://127.0.0.1:'+server.address().port+'/fixture');
  const img=page.locator('.landing-preview>img');
  await page.waitForFunction(()=>document.querySelector('.landing-card').dataset.loadedSlide==='0');
  await page.locator('[data-card-step="1"]').click();
  await page.waitForFunction(()=>document.querySelector('.landing-card').dataset.loadedSlide==='1');
  assert.match(await img.getAttribute('src'),/slide\/1$/);
  await page.locator('[data-card-step="1"]').click();
  await page.waitForFunction(()=>document.querySelector('.landing-card').dataset.loadedSlide==='2');
  assert.match(await img.getAttribute('src'),/slide\/2$/);
  assert(await page.locator('[data-card-step="1"]').isDisabled());
  await page.locator('[data-card-page="0"]').click();
  await page.waitForFunction(()=>document.querySelector('.landing-card').dataset.loadedSlide==='0');
  await page.locator('[data-card-step="1"]').click();
  await page.waitForFunction(()=>document.querySelector('.landing-card').dataset.loadedSlide==='1');
  await page.locator('[data-preview-open]').click();
  await page.waitForSelector('.ssp-dialog[open] .ssp-content img');
  assert.match(await page.locator('.ssp-content img').getAttribute('src'),/slide\/1$/);
  await page.locator('.ssp-close').click();
  let cases=0;
  for(const [kind,networks] of Object.entries(profiles))for(const [network,profile] of Object.entries(networks)){
   for(const device of ['mobile','desktop']){
    await page.setViewportSize(device==='mobile'?{width:390,height:844}:{width:1440,height:960});
    await page.evaluate(({profiles,kind,network})=>{
     window.StudioSocialPreview.open({profiles,kind,platform:network,account:'Marca de prueba',caption:'Una idea útil para cambiar de perspectiva. #Aprendizaje',sourceAspect:kind==='reel'&&network==='linkedin'?'16:9':undefined,count:kind==='carousel'?3:1,renderMedia:(i,host,target)=>{const canvas=document.createElement('canvas');const sizes={'9:16':[1080,1920],'4:5':[1080,1350],'1:1':[1080,1080],'16:9':[1920,1080],'1.91:1':[1200,628]};[canvas.width,canvas.height]=sizes[target.aspect]||[1080,1350];const ctx=canvas.getContext('2d');ctx.fillStyle=['#163b38','#a45030','#443a77'][i];ctx.fillRect(0,0,canvas.width,canvas.height);ctx.fillStyle='white';ctx.font='64px sans-serif';ctx.fillText('Una idea útil',60,160);host.append(canvas);}});
    },{profiles,kind,network});
    if(device==='desktop')await page.locator('.ssp-toolbar select').last().selectOption('desktop');
    const media=page.locator('.ssp-media'),box=await media.boundingBox(),aspect=await page.locator('.ssp-phone').getAttribute('data-aspect');
    assert(box&&box.width>0&&box.height>0,kind+' '+network+' '+device+' empty');
    if(aspect!=='original'){const [w,h]=aspect.split(':').map(Number);assert(Math.abs(box.width/box.height-w/h)<.04,kind+' '+network+' '+device+' ratio '+aspect);}
    const dialog=await page.locator('.ssp-dialog').boundingBox();assert(dialog.width<=(device==='mobile'?390:1440)+1);
    await page.locator('.ssp-dialog').screenshot({path:path.join(out,kind+'-'+network+'-'+device+'.png')});
    await page.locator('.ssp-close').click();cases++;
   }
  }
  assert.equal(errors.length,0,errors.join('\n'));console.log('Social preview browser: '+cases+' combinations and carousel navigation verified');
 }finally{await browser.close();server.close();}
})().catch(err=>{console.error(err);server.close();process.exitCode=1;});
