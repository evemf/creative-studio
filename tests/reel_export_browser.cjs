// Exercise actual Chromium decoding of a generated short MP4, audio-only MP4,
// corrupt data and the timeout path. No application, accounts or providers.
const assert=require('node:assert/strict');
const fs=require('node:fs');
const {chromium}=require('playwright-core');
const path=require('node:path');
// Generated locally with FFmpeg (no external assets). Reproduce with:
// ffmpeg -f lavfi -i color=c=red:s=64x64:r=10:d=0.5 -c:v libx264 -pix_fmt yuv420p -movflags frag_keyframe+empty_moov -f mp4 pipe:1 | base64
// ffmpeg -f lavfi -i sine=frequency=440:duration=0.5 -c:a aac -movflags frag_keyframe+empty_moov -f mp4 pipe:1 | base64
const fixture=name=>Buffer.from(fs.readFileSync(path.join(__dirname,'fixtures/media',name),'utf8'),'base64');
const video=fixture('export-picture.mp4.b64'),audio=fixture('export-audio-only.mp4.b64');
(async()=>{
 const browser=await chromium.launch({executablePath:process.env.CHROME_BIN||'/usr/bin/google-chrome',headless:true,args:['--no-sandbox']});
 try{
  const page=await browser.newPage();await page.goto('about:blank');
  await page.addScriptTag({path:path.resolve(__dirname,'../public/reel-encoder.js')});
  const result=await page.evaluate(async({video,audio})=>{
   const blob=(data)=>new Blob([Uint8Array.from(atob(data),c=>c.charCodeAt(0))],{type:'video/mp4'});
   const check=window.ReelEncoder.hasDecodedPicture;
   const valid=await check(blob(video)),onlyAudio=await check(blob(audio)),invalid=await check(new Blob(['not a movie'],{type:'video/mp4'})),empty=await check(new Blob([]));
   // Pretend the browser never emits decode or error events (e.g. suspended decoder).
   // The actual timeout must reject, not mark the output playable.
   const original=document.createElement.bind(document);
   let released=false;const revoke=URL.revokeObjectURL.bind(URL);
   document.createElement=(tag,...args)=>tag==='video'?{removeAttribute(){},load(){}}:original(tag,...args);
   URL.revokeObjectURL=url=>{released=true;revoke(url);};
   try{return {valid,onlyAudio,invalid,empty,timeout:await check(blob(video),10),released};}
   finally{document.createElement=original;URL.revokeObjectURL=revoke;}
  },{video:video.toString('base64'),audio:audio.toString('base64')});
  assert.deepEqual(result,{valid:true,onlyAudio:false,invalid:false,empty:false,timeout:false,released:true});
  console.log('Reel export requires a decoded picture; audio-only, corrupt and timeout rejected');
 }finally{await browser.close();}
})().catch(err=>{console.error(err);process.exitCode=1;});
