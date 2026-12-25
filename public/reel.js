/* Creative Studio · Video Studio
 * Timeline editor for reels / video stories / feed videos. One renderer is used
 * for the preview, the scrubber, the scene thumbnails and the export, so what
 * you see is exactly what gets exported.
 */
(() => {
'use strict';
const D = JSON.parse(document.getElementById('project-data').textContent);
const $ = s => document.querySelector(s);
const canvas = $('#reel'), ctx = canvas.getContext('2d');
let quick=null;
const FONTS = D.fonts, KIT = D.kit;
const ASPECT = { '9:16': [720, 1280], '4:5': [720, 900], '1:1': [720, 720], '16:9': [1280, 720] };
const TRANSITION = 0.5; // legacy default
const effectPlayers=new Map();
const waveCache=new Map();let waveChain=Promise.resolve(),audioRevision=0;
function waveform(url){
 if(!url)return Promise.resolve(null);
 if(waveCache.has(url))return waveCache.get(url);
 const task=waveChain.then(async()=>{
  try{
   const response=await fetch(url);if(!response.ok)throw Error('audio');
   if(Number(response.headers.get('Content-Length'))>20*1024*1024)throw Error('size');
   const reader=response.body?.getReader();let bytes=0,chunks=[];
   if(!reader)throw Error('stream');
   while(true){const {done,value}=await reader.read();if(done)break;bytes+=value.byteLength;if(bytes>20*1024*1024){await reader.cancel();throw Error('size');}chunks.push(value);}
   const data=await new Blob(chunks).arrayBuffer();chunks=[];
   const ac=new OfflineAudioContext(1,1,8000);const buffer=await ac.decodeAudioData(data);
   const count=512,peaks=new Float32Array(count);
   for(let channel=0;channel<buffer.numberOfChannels;channel++){const samples=buffer.getChannelData(channel);for(let i=0;i<samples.length;i++){const j=Math.min(count-1,Math.floor(i/samples.length*count));peaks[j]=Math.max(peaks[j],Math.abs(samples[i]));}}
   return {peaks,duration:buffer.duration};
  }catch{return null;}
 });waveChain=task.then(()=>{});waveCache.set(url,task);if(waveCache.size>32)waveCache.delete(waveCache.keys().next().value);return task;
}
function drawWave(bar,url,offset,length,loop=false){
 if(!url)return;
 const cv=document.createElement('canvas');cv.className='track-wave';cv.width=320;cv.height=24;cv.setAttribute('aria-hidden','true');bar.append(cv);
 waveform(url).then(result=>{
  if(!cv.isConnected)return;
  if(!result||!result.duration){cv.remove();bar.title+=' · Forma de onda no disponible';return;}
  const {peaks,duration}=result,c=cv.getContext('2d');c.fillStyle='rgba(255,255,255,.55)';
  const seconds=length||duration;
  for(let i=0;i<cv.width;i+=3){let start=offset+i/cv.width*seconds,end=offset+(i+3)/cv.width*seconds,peak=0;if(!loop&&start>=duration)break;
   const steps=Math.max(1,Math.min(512,Math.ceil((end-start)/duration*peaks.length)));
   for(let j=0;j<=steps;j++){let time=start+(end-start)*j/steps;if(loop)time%=duration;else if(time>=duration)break;peak=Math.max(peak,peaks[Math.min(peaks.length-1,Math.floor(time/duration*peaks.length))]);}
   const h=Math.max(1,peak*cv.height*.9);c.fillRect(i,(cv.height-h)/2,2,h);
  }
 });
}
let assetSearch='',assetType='all',assetOrigin='all';
const EL=D.editorLabels||{};let montageMode=false,montageBusy=false;const montageSelection=new Set();
let doc = D.document, rev = D.revision, sel = 0, undo = [], redo = [], dirty = false, saving = false;
let exportSnapshot=null, preparing=false;
const visualSnapshot=()=>JSON.stringify([{...doc,caption:undefined,platform:undefined},audioRevision]);
let playing = false, t = 0, playStart = 0, raf = 0, exporting = false, lastExport = null;
const media = new Map();
const audio = { narration: new Audio(), music: new Audio() };
audio.music.loop = true;
audio.narration.preload = audio.music.preload = 'auto';

// ---------- helpers
const el = (tag, props = {}, ...kids) => { const e = Object.assign(document.createElement(tag), props); kids.forEach(k => e.append(k)); return e; };
const status = m => { $('#status').textContent = m; const p=$('#publish-status');if(p)p.textContent=m; };
const total = () => doc.scenes.reduce((n, s) => n + s.duration, 0);
const fmt = s => `${Math.floor(s / 60)}:${String(Math.floor(s % 60)).padStart(2, '0')}`;
const fontStack = k => (FONTS[k] || FONTS.modern).stack;
const clone = o => JSON.parse(JSON.stringify(o));
function newScene(extra = {}) {
  return { duration: 4, speed: 1, sourceStart: 0, asset: 0, text: '', visual: '', color: KIT.colors[0] || '#18252b', textColor: '#ffffff', textBg: '#000000',
    textPos: 'bottom', textStyle: 'subtitle', textSize: 0, font: KIT.body_font || 'modern', motion: 'zoom-in', transition: 'fade', fit: 'cover', ...extra };
}
function commit(label, snapshot) {
  undo.push(snapshot || JSON.stringify(doc)); if (undo.length > 60) undo.shift(); redo = [];
  dirty = true; $('#save-state').textContent = 'Cambios sin guardar'; scheduleSave();
  if (label) status(label);
}
function sceneAt(time) {
  let acc = 0;
  for (let i = 0; i < doc.scenes.length; i++) { const d = doc.scenes[i].duration; if (time < acc + d || i === doc.scenes.length - 1) return [i, Math.min(d, time - acc), acc]; acc += d; }
  return [0, 0, 0];
}

// ---------- media
function mediaFor(id) {
  if (!id) return null;
  if (media.has(id)) return media.get(id);
  const a = D.assets.find(x => +x.id === +id) || (KIT.logo === +id ? { id, mime: 'image/png' } : null);
  if (!a) return null;
  let m;
  if (a.mime.startsWith('video/')) { m = el('video', { muted: true, playsInline: true, loop: true, preload: 'auto', crossOrigin: 'use-credentials' }); m.addEventListener('loadeddata', () => {if(!playing&&!exporting)syncVideos(t,false);draw();});m.addEventListener('seeked',()=>{if(!playing&&!exporting)draw();}); }
  else { m = new Image(); m.onload = () => { draw(); renderTimeline(); }; }
  m.onerror = () => status('No se pudo cargar un recurso de la marca');
  m.src = 'resources.php?file=' + encodeURIComponent(id);
  media.set(id, m);
  return m;
}
// Chroma key is an explicit green-screen option, not neural segmentation.
const keyCanvas=document.createElement('canvas'),keyContext=keyCanvas.getContext('2d',{willReadFrequently:true});
function layerSource(m,layer){
 if(layer.background!=='green'||m.tagName!=='VIDEO'||!keyContext)return m;
 const w=Math.min(480,m.videoWidth),h=Math.max(1,Math.round(w*m.videoHeight/m.videoWidth));
 if(keyCanvas.width!==w||keyCanvas.height!==h){keyCanvas.width=w;keyCanvas.height=h;}
 keyContext.clearRect(0,0,w,h);keyContext.drawImage(m,0,0,w,h);
 const pixels=keyContext.getImageData(0,0,w,h),a=pixels.data,threshold=layer.keyStrength??35;
 for(let i=0;i<a.length;i+=4){const excess=a[i+1]-Math.max(a[i],a[i+2]);if(excess>threshold){a[i+3]=Math.round(255*Math.max(0,1-(excess-threshold)/35));a[i+1]=Math.min(a[i+1],Math.max(a[i],a[i+2])+threshold);}}
 keyContext.putImageData(pixels,0,0);return keyCanvas;
}
const ready = m => m && (m.tagName === 'VIDEO' ? m.readyState >= 2 : m.complete && m.naturalWidth > 0);

// ---------- renderer
function drawScene(c, W, H, s, lt, alpha = 1, dx = 0, zoom = 1) {
  const k = W / 720, p = Math.min(1, lt / s.duration);
  c.save(); c.globalAlpha = alpha; c.translate(dx, 0);
  if (zoom !== 1) { c.translate(W / 2, H / 2); c.scale(zoom, zoom); c.translate(-W / 2, -H / 2); }
  c.fillStyle = s.color; c.fillRect(0, 0, W, H);
  const m = mediaFor(s.asset);
  if (ready(m)) {
    const mw = m.videoWidth || m.naturalWidth, mh = m.videoHeight || m.naturalHeight;
    let sc = s.fit === 'contain' ? Math.min(W / mw, H / mh) : Math.max(W / mw, H / mh), ox = 0;
    if (s.motion === 'zoom-in') sc *= 1 + 0.15 * p;
    if (s.motion === 'zoom-out') sc *= 1.15 - 0.15 * p;
    if (s.motion === 'pan-left' || s.motion === 'pan-right') { sc *= 1.15; ox = (s.motion === 'pan-left' ? 1 - 2 * p : 2 * p - 1) * W * 0.06; }
    c.filter = `brightness(${s.brightness??100}%) contrast(${s.contrast??100}%) saturate(${s.saturation??100}%)`;
    c.drawImage(m, (W - mw * sc) / 2 + ox, (H - mh * sc) / 2, mw * sc, mh * sc);
    c.filter = "none";
  }
  const lesson=['lesson_editorial','lesson_culture'].includes(s.boardStyle);
  if(s.boardStyle&&s.boardStyle!=='none'&&!s.asset&&!lesson)drawBoardDecor(c,W,H,s);
  for(const layer of s.overlays||[]){
    const image=mediaFor(layer.asset);if(!ready(image))continue;
    if(image.tagName==='VIDEO'&&(!Number.isFinite(image.duration)||(layer.sourceStart||0)+lt>=image.duration))continue;
    const currentPose=StudioReelEdit.poseAt(layer,p),value=key=>currentPose[key];
    const lw=W*value('scale')/100,lh=lw*(image.videoHeight||image.naturalHeight)/(image.videoWidth||image.naturalWidth);
    c.save();c.globalAlpha*=value('opacity');c.translate(W*value('x')/100,H*value('y')/100);c.rotate(value('rotation')*Math.PI/180);c.drawImage(layerSource(image,layer),-lw/2,-lh/2,lw,lh);c.restore();
  }
  if (doc.subtitles && s.textStyle !== 'none' && s.text.trim()) {
    const active=playing||exporting,mode=s.textAnimation||'fade';
    const reveal=active?Math.min(1,lt/Math.min(1.6,s.duration*.35)):1;
    const appear=active&&mode==='fade'?Math.min(1,lt/.3):1;
    c.save();
    if(mode==='pop'&&active){const scale=.94+.06*Math.min(1,lt/.35);c.translate(W/2,H/2);c.scale(scale,scale);c.translate(-W/2,-H/2);}
    if(lesson)drawLessonText(c,W,H,s,appear);else if(['kinetic','lower_third','editorial'].includes(s.textStyle))drawMotionTitle(c,W,H,s,active?lt:Math.min(.7,s.duration),appear,mode==='write'?reveal:1);else drawText(c,W,H,s,k,appear,mode==='write'?reveal:1);c.restore();
  }
  if (doc.logo && (s.logoResource||KIT.logo) && s.logoPlacement!=='hidden') { const lg = mediaFor(s.logoResource||KIT.logo); if (ready(lg)) {
    const custom=s.logoPlacement==='custom',ratio=lg.naturalHeight/lg.naturalWidth;
    const lw=Math.min(W*(custom?(s.logoWidth??20)/100:.14),H*.8/ratio),lh=lw*ratio;
    const x=custom?W*(s.logoX??50)/100:W-lw/2-28*k,y=custom?H*(s.logoY??50)/100:lh/2+28*k;
    c.save();c.translate(x,y);if(custom)c.rotate((s.logoAngle??0)*Math.PI/180);c.drawImage(lg,-lw/2,-lh/2,lw,lh);c.restore();
  } }
  c.restore();
}
function wrap(c, text, max) {
  const lines = [];
  for (const para of text.split('\n')) {
    let line = '';
    for (const word of para.split(/\s+/).filter(Boolean)) {
      const test = line ? line + ' ' + word : word;
      if (c.measureText(test).width > max && line) { lines.push(line); line = word; } else line = test;
    }
    lines.push(line);
  }
  return lines;
}
function drawBoardDecor(c,W,H,s){
 const accent=s.boardAccent||'#227b78';c.save();
 if(s.boardStyle==='airport_board'){
  c.strokeStyle='#a8b3b0';c.lineWidth=W*.018;roundRect(c,W*.025,H*.025,W*.95,H*.95,W*.014);c.stroke();
  c.fillStyle=accent;c.fillRect(W*.08,H*.27,W*.84,H*.003);c.fillRect(W*.08,H*.72,W*.84,H*.003);
  c.fillStyle='#b8c2bd';c.fillRect(W*.06,H*.95,W*.88,H*.009);
  c.fillStyle='#c69b61';roundRect(c,W*.10,H*.932,W*.15,H*.018,W*.004);c.fill();
  c.fillStyle='#343c39';roundRect(c,W*.11,H*.923,W*.13,H*.014,W*.004);c.fill();
  c.fillStyle='#f8f6e8';roundRect(c,W*.76,H*.937,W*.11,H*.009,W*.004);c.fill();
 }else if(s.boardStyle==='whiteboard'){
  c.strokeStyle='#d5dce0';c.lineWidth=W*.018;roundRect(c,W*.04,H*.04,W*.92,H*.92,W*.025);c.stroke();
  c.fillStyle=accent;roundRect(c,W*.10,H*.28,W*.30,H*.005,W*.002);c.fill();
  c.fillStyle='#b9c3c9';roundRect(c,W*.1,H*.91,W*.8,H*.006,W*.003);c.fill();
  c.fillStyle=accent;roundRect(c,W*.73,H*.899,W*.14,H*.008,W*.004);c.fill();
 }else{
  c.fillStyle=accent;c.fillRect(0,0,W,H*.018);c.fillRect(0,H*.36,W*.025,H*.32);
  c.fillRect(W*.1,H*.27,W*.8,H*.006);
  c.globalAlpha*=.16;c.beginPath();c.arc(W*.84,H*.84,W*.22,0,Math.PI*2);c.fill();
 }c.restore();
}
// Editorial lesson layout uses the same canvas for editing, preview and export.
// The bottom/right remains available to a real presenter; no placeholder actor is exported.
function drawLessonText(c,W,H,s,appear){
 const dark=s.boardStyle==='lesson_culture',wide=W>H*1.15,u=Math.min(W,H)/720,x=W*.08,area=wide?W*.53:W*.84;
 const accent=s.boardAccent||'#aa8b50',ink=s.textColor||'#252525',panel=s.textBg||'#ded8c9',bodyInk=dark?'#273a33':ink;
 c.save();c.globalAlpha*=appear;c.textAlign='left';c.textBaseline='top';
 function fitted(value,xx,yy,ww,hh,size,color,weight=700){
  if(!value)return 0;let lines,lh;const min=12*u;
  do{c.font=weight+' '+size+'px '+fontStack(s.font);lines=wrap(c,value,ww);lh=size*1.22;if(lines.length*lh<=hh&&lines.every(l=>c.measureText(l).width<=ww))break;size-=2*u;}while(size>min);
  c.save();c.beginPath();c.rect(xx,yy,ww,hh);c.clip();c.fillStyle=color;for(const [i,l] of lines.entries())c.fillText(l,xx,yy+i*lh);c.restore();return Math.min(hh,lines.length*lh);
 }
 fitted(s.lessonLabel,x,H*.075,area,H*.06,24*u,accent,800);
 const titleH=H*.21;fitted(s.lessonTitle,x,H*.14,area,titleH,64*u,ink,800);
 const py=s.textPos==='bottom'?H*.64:s.textPos==='middle'?H*.45:H*.38,ph=wide?H*.29:H*.23;
 c.fillStyle=panel;roundRect(c,x,py,area,ph,12*u);c.fill();
 let tx=x+24*u,tw=area-48*u;
 if(s.lessonNumber){const r=22*u,cy=py+ph/2;c.fillStyle=accent;c.beginPath();c.arc(tx+r,cy,r,0,Math.PI*2);c.fill();c.fillStyle=dark?'#273a33':'#fff';c.font='800 '+25*u+'px '+fontStack(s.font);c.textAlign='center';c.textBaseline='middle';c.fillText(s.lessonNumber,tx+r,cy);c.textAlign='left';c.textBaseline='top';tx+=2*r+16*u;tw-=2*r+16*u;}
 else if(dark&&tw>160*u){
  const r=Math.min(48*u,ph*.32),cx=tx+r,cy=py+ph/2;c.strokeStyle=accent;c.lineWidth=2*u;c.beginPath();c.arc(cx,cy,r,0,Math.PI*2);c.stroke();c.beginPath();c.ellipse(cx,cy,r*.42,r,0,0,Math.PI*2);c.stroke();for(const d of [-.42,0,.42]){const dy=d*r,dx=Math.sqrt(r*r-dy*dy);c.beginPath();c.moveTo(cx-dx,cy+dy);c.lineTo(cx+dx,cy+dy);c.stroke();}tx+=2*r+16*u;tw-=2*r+16*u;
 }
 fitted(s.text,tx,py+18*u,Math.max(20*u,tw),ph-36*u,(s.textSize||48)*u,bodyInk,700);
 if(s.lessonFooter){const fy=H*.865,fw=wide?area:W*.38;c.fillStyle=dark?'#354b40':'#fff';roundRect(c,x,fy,fw,H*.07,7*u);c.fill();fitted(s.lessonFooter,x+10*u,fy+8*u,fw-20*u,H*.07-16*u,22*u,ink,600);}
 c.restore();
}
// Motion typography: editable brand-aware typography, rendered by the same scene
// compositor in preview and export. Social overlays are not painted into the file.
function drawMotionTitle(c,W,H,s,lt,appear,reveal){
 const vertical=H>W*1.35,overlay=vertical&&['instagram','facebook','tiktok'].includes(doc.platform);
 const left=W*.075,right=W*(overlay ? .20 : .075),top=H*(overlay ? .13 : .07),bottom=H*(overlay ? .23 : .08),safeW=W-left-right,safeH=H-top-bottom;
 const unit=Math.min(W,H)/720,lower=s.textStyle==='lower_third',editorial=s.textStyle==='editorial';
 const pad=22*unit,limit=safeW-2*pad,cap=safeH*(lower ? .36 : .7);
 const font=s.font||KIT.heading_font||'modern',weight=lower?700:800;
 let size=(s.textSize||(lower?40:editorial?65:86))*unit,lines=[],lh;
 const setFont=()=>{c.font=weight+' '+size+'px '+fontStack(font);};
 const split=()=>wrap(c,s.text,limit).flatMap(line=>{
  if(c.measureText(line).width<=limit)return [line];
  const parts=[];let buf='';for(const ch of Array.from(line)){if(buf&&c.measureText(buf+ch).width>limit){parts.push(buf);buf='';}buf+=ch;}if(buf)parts.push(buf);return parts;
 });
 for(let i=0;i<48;i++){setFont();lines=split();lh=size*1.16;if(lines.length*lh<=cap||size<=10*unit)break;size*=.9;}
 const block=lines.length*lh;
 if(block>cap){size*=cap/block;setFont();lh=size*1.16;}
 const height=lines.length*lh+pad*2,x=left,y=s.textPos==='top'?top:s.textPos==='middle'?top+(safeH-height)/2:top+safeH-height;
 const entrance=Math.min(1,Math.max(0,lt/Math.min(.55,s.duration))),ease=1-Math.pow(1-entrance,3);
 const accent=s.boardAccent||KIT.colors?.[0]||'#227b78';
 c.save();c.globalAlpha*=appear;c.translate(0,(1-ease)*18*unit);c.textAlign='left';c.textBaseline='middle';
 if(lower||editorial){
  c.fillStyle=s.textBg+'e8';roundRect(c,x,y,safeW,height,lower?14*unit:4*unit);c.fill();
  c.fillStyle=accent;c.fillRect(x,y,Math.max(4,6*unit),height*ease);
  if(editorial){c.fillRect(x+pad,y+pad*.45,(safeW-pad*2)*ease,2*unit);}
 }else{
  const g=c.createLinearGradient(x,y,x+safeW,y+height);g.addColorStop(0,s.textBg+'ed');g.addColorStop(1,s.textBg+'45');c.fillStyle=g;roundRect(c,x,y,safeW,height,12*unit);c.fill();
  c.fillStyle=accent;c.fillRect(x+pad,y+height-pad*.35,(safeW-pad*2)*ease,5*unit);
 }
 setFont();c.fillStyle=s.textColor;let budget=Math.ceil(lines.reduce((n,l)=>n+Array.from(l).length,0)*reveal);
 lines.forEach((line,i)=>{const a=Array.from(line),visible=a.slice(0,Math.max(0,budget)).join('');budget-=a.length;c.fillText(visible,x+pad,y+pad+lh*(i+.5),limit);});
 c.restore();
}
function drawText(c, W, H, s, k, appear, reveal=1) {
  const base = { subtitle: 40, title: 76, caption: 30 }[s.textStyle] || 40;
  let size = (s.textSize || base) * k;const weight = s.textStyle === 'caption' ? 600 : 800;
  const font = s.textStyle === 'title' ? (s.font || KIT.heading_font) : s.font;
  c.font = `${weight} ${size}px ${fontStack(font)}`; c.textAlign = 'center'; c.textBaseline = 'middle';
  let lines=wrap(c,s.text,W*.84);if(s.boardStyle&&s.boardStyle!=='none'){while(size>24*k&&(lines.length*size*1.22>H*.36||lines.some(l=>c.measureText(l).width>W*.84))){size-=2*k;c.font=weight+' '+size+'px '+fontStack(font);lines=wrap(c,s.text,W*.84);}}const lh=size*1.22,block=lines.length*lh;
  const cy = s.textPos === 'top' ? H * 0.17 + block / 2 : s.textPos === 'middle' ? H / 2 : H * 0.8 - block / 2;
  c.globalAlpha *= appear;
  if (s.textStyle !== 'title') {
    const pad = 18 * k, wmax = Math.max(...lines.map(l => c.measureText(l).width));
    c.fillStyle = s.textBg + (s.textStyle === 'caption' ? 'ee' : 'b3');
    roundRect(c, W / 2 - wmax / 2 - pad, cy - block / 2 - pad * 0.7, wmax + pad * 2, block + pad * 1.4, 16 * k); c.fill();
  } else if(!s.boardStyle||s.boardStyle==='none'){ c.shadowColor = 'rgba(0,0,0,.45)'; c.shadowBlur = 18 * k; }
  c.fillStyle = s.textColor;
  let budget=Math.ceil(lines.reduce((n,l)=>n+Array.from(l).length,0)*reveal);lines.forEach((l,i)=>{const chars=Array.from(l);const shown=chars.slice(0,Math.max(0,budget)).join('');budget-=chars.length;c.textAlign='left';c.fillText(shown,W/2-c.measureText(l).width/2,cy-block/2+lh*(i+.5));});
  c.shadowBlur = 0;
}
function roundRect(c, x, y, w, h, r) { c.beginPath(); c.moveTo(x + r, y); c.arcTo(x + w, y, x + w, y + h, r); c.arcTo(x + w, y + h, x, y + h, r); c.arcTo(x, y + h, x, y, r); c.arcTo(x, y, x + w, y, r); c.closePath(); }
function renderAt(c, W, H, time) {
  const [i, lt] = sceneAt(time), s = doc.scenes[i];
  c.clearRect(0, 0, W, H);
  const transition=Math.min(s.duration,s.transitionDuration??TRANSITION);
  if (i > 0 && s.transition !== 'cut' && lt < transition) {
    const prev = doc.scenes[i - 1], q = lt / transition;
    if (s.transition === 'fade') { drawScene(c, W, H, prev, prev.duration); drawScene(c, W, H, s, lt, q); }
    else if (s.transition === 'slide') { drawScene(c, W, H, prev, prev.duration, 1, -W * q); drawScene(c, W, H, s, lt, 1, W * (1 - q)); }
    else { drawScene(c, W, H, prev, prev.duration, 1 - q, 0, 1 + 0.2 * q); drawScene(c, W, H, s, lt, q, 0, 0.85 + 0.15 * q); }
  } else drawScene(c, W, H, s, lt);
  return i;
}
function syncVideos(time, play) {
  const [i, lt] = sceneAt(time);
  const s=doc.scenes[i], active=mediaFor(s.asset);
  const overlays=(s.overlays||[]).map(l=>({l,m:mediaFor(l.asset)})).filter(({m})=>m?.tagName==='VIDEO'&&m!==active);
  const visible=new Set([active,...overlays.map(({m})=>m)]);
  for(const m of media.values()) if(m.tagName==='VIDEO' && !visible.has(m)) m.pause();
  for(const {l,m} of overlays){if(!Number.isFinite(m.duration)||m.duration<=0)continue;const at=(l.sourceStart||0)+lt,target=Math.min(Math.max(0,m.duration-.04),at);m.playbackRate=1;m.loop=false;m.volume=l.volume??0;m.muted=exporting||m.volume===0;if(Math.abs(m.currentTime-target)>.2||(!play&&Math.abs(m.currentTime-target)>.015))m.currentTime=target;if(play&&at<m.duration-.05)m.play().catch(()=>{});else m.pause();}
  if(active?.tagName==='VIDEO' && Number.isFinite(active.duration) && active.duration>0){
    const rate=s.speed||1, target=Math.min(Math.max(0,active.duration-.04),(s.sourceStart||0)+lt*rate);
    active.playbackRate=rate; active.preservesPitch=false; active.loop=false;active.volume=s.clipVolume??0;active.muted=exporting||active.volume===0;
    if(Math.abs(active.currentTime-target)>.2 || !play) active.currentTime=target;
    if(play && target<active.duration-.05) active.play().catch(()=>{}); else active.pause();
  }
}
function draw() {
  if (t > total()) t = total();
  const [W, H] = ASPECT[doc.aspect];
  if (canvas.width !== W || canvas.height !== H) { canvas.width = W; canvas.height = H; }
  const i = renderAt(ctx, W, H, t);
  $('#clock').textContent = `${fmt(t)} / ${fmt(total())}`; $('#clock').dataset.duration = total().toFixed(3);
  $('#scrub').value = total() ? Math.round(t / total() * 1000) : 0;
  const cursor=$('#timeline-cursor');if(cursor)cursor.style.left=(total()?t/total()*100:0)+'%';
  if (playing && i !== sel) { sel = i; renderTimeline(); renderScenePanel(); }
}

// ---------- playback
function effectUrl(id){return 'resources.php?file='+encodeURIComponent(id);}
function syncEffects(time,active){
 const effects=doc.effects||[];
 for(const [i,p] of effectPlayers)if(!effects[i]||p.id!==effects[i].id){p.audio.pause();p.audio.removeAttribute('src');effectPlayers.delete(i);}
 effects.forEach((effect,i)=>{
   let p=effectPlayers.get(i);
   if(!p){const a=new Audio(effectUrl(effect.id));a.preload='metadata';p={id:effect.id,audio:a};effectPlayers.set(i,p);}
   const a=p.audio,elapsed=time-effect.start,target=effect.offset+elapsed;
   a.volume=effect.volume;
   if(!active||elapsed<0||elapsed>=effect.duration||(Number.isFinite(a.duration)&&target>=a.duration)){a.pause();return;}
   if(a.readyState>=1&&Math.abs(a.currentTime-target)>.18)a.currentTime=Math.max(0,target);
   if(a.paused)a.play().catch(()=>{});
 });
}
function musicTime(a,time){return a.loop&&Number.isFinite(a.duration)&&a.duration>0?time%a.duration:Math.min(time,a.duration||time);}
function play() {
  if (playing) return pause();
  if (t >= total() - 0.05) t = 0;
  playing = true; $('#play').textContent = '❚❚'; playStart = performance.now() - t * 1000;
  for (const a of Object.values(audio)) if (a.src) { a.currentTime = musicTime(a,t); a.play().catch(() => {}); }
  audio.music.volume = doc.musicVolume; audio.narration.volume=doc.narrationVolume??1;
  const loop = () => {
    t = (performance.now() - playStart) / 1000;
    if (t >= total()) { t = total(); pause(); draw(); return; }
    syncVideos(t, true); syncEffects(t,true); draw(); raf = requestAnimationFrame(loop);
  };
  raf = requestAnimationFrame(loop);
}
function pause() { playing = false; cancelAnimationFrame(raf); $('#play').textContent = '▶'; Object.values(audio).forEach(a => a.pause()); syncEffects(t,false); syncVideos(t, false); }
function seek(time) { t = Math.max(0, Math.min(total(), time)); if (playing) { playStart = performance.now() - t * 1000; Object.values(audio).forEach(a => { if (a.src) a.currentTime = musicTime(a,t); }); } syncVideos(t, playing); syncEffects(t,playing); draw(); }

// ---------- timeline
function renderTimeline() {
  const tl = $('#timeline'); tl.replaceChildren();
  const tot = total();
  const width = Math.max(tl.parentElement.clientWidth - 16, tot * 32) * Number($('#timeline-zoom').value);
  tl.style.width = width + "px";
  const ruler = $('#timeline-ruler'); ruler.replaceChildren(); ruler.style.width = width + "px";
  const cursor=el('span',{id:'timeline-cursor'});cursor.setAttribute('aria-hidden','true');cursor.style.left=(t/tot*100)+'%';ruler.append(cursor);
  ruler.onclick=e=>{if(e.target!==ruler||exporting)return;pause();const r=ruler.getBoundingClientRect();seek((e.clientX-r.left)/r.width*tot);};
  const step = tot > 60 ? 10 : tot > 20 ? 5 : 2;
  for(let n=0;n<=tot;n+=step){const tick=el("button",{type:"button",textContent:fmt(n)});tick.style.left=(n/tot*100)+"%";tick.onclick=()=>{pause();seek(n);};ruler.append(tick);}
  const lanes=$('#audio-lanes'); lanes.replaceChildren(); lanes.style.width=width+"px";
  for(const kind of ["narration","music"]){const lane=el("div",{className:"audio-lane "+kind});const bar=el("button",{type:"button",textContent:(kind==="music"?"Música":"Voz")+(doc[kind]?" · "+Math.round((kind==="music"?doc.musicVolume:doc.narrationVolume??1)*100)+"%":" · Sin pista")});bar.style.width=(doc[kind]&&kind==="narration"&&Number.isFinite(audio[kind].duration)?Math.min(100,audio[kind].duration/tot*100):100)+"%";bar.classList.toggle("empty",!doc[kind]);if(doc[kind])drawWave(bar,audioUrl(kind),0,kind==='music'?tot:Math.min(tot,Number.isFinite(audio[kind].duration)?audio[kind].duration:tot),kind==='music');bar.onclick=()=>document.querySelector('[data-tab="audio"]').click();lane.append(bar);lanes.append(lane);}
  const fxLane=el('div',{className:'audio-lane effects'});fxLane.setAttribute('aria-label','Efectos de sonido');
  for(const [i,fx] of (doc.effects||[]).entries()){if(fx.start>=tot)continue;const name=(D.audioResources||[]).find(a=>+a.id===fx.id)?.original_name||'Efecto';const b=el('button',{type:'button',textContent:'♫ '+name,title:name+' · '+fx.start+' s'});b.style.left=(fx.start/tot*100)+'%';b.style.width=(Math.min(fx.duration,tot-fx.start)/tot*100)+'%';b.onclick=()=>{document.querySelector('[data-tab=audio]').click();$('#effect-'+i)?.focus();};drawWave(b,effectUrl(fx.id),fx.offset,Math.min(fx.duration,tot-fx.start));
    if(D.canEdit&&!exporting){b.draggable=true;b.addEventListener('dragstart',e=>{e.dataTransfer.setData('application/x-studio-sound-cue',String(i));e.dataTransfer.effectAllowed='move';});}
    fxLane.append(b);}
  if(!(doc.effects||[]).length)fxLane.append(el('span',{className:'hint',textContent:'Efectos · sin clips'}));lanes.append(fxLane);
  fxLane.addEventListener('dragover',e=>{if(D.canEdit&&!exporting&&e.dataTransfer.types.includes('application/x-studio-sound-cue')){e.preventDefault();e.dataTransfer.dropEffect='move';}});
  fxLane.addEventListener('drop',e=>{const raw=e.dataTransfer.getData('application/x-studio-sound-cue');if(raw===''||!D.canEdit||exporting)return;e.preventDefault();const cue=doc.effects?.[Number(raw)];if(!cue)return;const rect=fxLane.getBoundingClientRect();pause();commit();cue.start=Math.max(0,Math.min(tot-.1,Math.round((e.clientX-rect.left)/rect.width*tot*10)/10));renderEffects();renderTimeline();});
  doc.scenes.forEach((s, i) => {
    const thumb = el('canvas', { width: 72, height: Math.round(72 * ASPECT[doc.aspect][1] / ASPECT[doc.aspect][0]) });
    drawScene(thumb.getContext('2d'), thumb.width, thumb.height, s, Math.min(s.duration, 0.6));
    const card = el('button', { className: 'scene-card' + (i === sel ? ' active' : ''), type: 'button', title: s.text || s.visual || 'Escena ' + (i + 1) },
      thumb, el('span', { className: 'scene-meta', textContent: `${i + 1} · ${s.duration}s` }), el('span', { className: 'scene-text', textContent: s.text || s.visual || 'Sin texto' }));
    card.style.flex = `0 0 ${s.duration/tot*100}%`;
    card.setAttribute('aria-label', `Escena ${i + 1}, ${s.duration} segundos`);
    card.onclick = () => { if(exporting)return; sel = i; const start = doc.scenes.slice(0, i).reduce((n, x) => n + x.duration, 0); pause(); seek(start + Math.min(0.6, s.duration / 2)); renderTimeline(); renderScenePanel(); };
    card.draggable = D.canEdit && !exporting;
    card.addEventListener('dragstart', e => e.dataTransfer.setData('text/scene', String(i)));
    card.addEventListener('dragover', e => e.preventDefault());
    card.addEventListener('drop', e => { e.preventDefault(); if(acceptSceneAsset(e,i))return;const raw=e.dataTransfer.getData('text/scene'); const from=Number(raw); if (!exporting && D.canEdit && raw!=='' && Number.isInteger(from) && from>=0 && from<doc.scenes.length && from !== i) { commit(); const [m] = doc.scenes.splice(from, 1); doc.scenes.splice(i, 0, m); sel = i; refresh(); } });
    tl.append(card);
  });
  $('#scrub').title = `Duración total ${fmt(tot)} (máximo 3:00)`;
}

// ---------- scene properties panel
function field(label, input, cls = '') { const l = el('label', { className: cls }); l.append(label, input); return l; }
function select(options, value, onchange) {
  const s = el('select'); for (const [v, l] of options) s.append(el('option', { value: v, textContent: l })); s.value = value;
  s.onchange = () => onchange(s.value); return s;
}
function swatches(value, onpick) {
  const wrap = el('div', { className: 'swatches' });
  for (const c of [...new Set([...KIT.colors, '#ffffff', '#000000'])]) {
    const b = el('button', { type: 'button', className: 'swatch' + (c === value ? ' on' : ''), title: c }); b.style.background = c; b.onclick = () => onpick(c); wrap.append(b);
  }
  const custom = el('input', { type: 'color', value }); custom.onchange = () => onpick(custom.value); wrap.append(custom);
  return wrap;
}
function update(key, value, rerenderPanel = false) { const s = doc.scenes[sel]; if (s[key] === value) return; if(key==='asset'&&D.assets.some(a=>+a.id===+value&&a.mime==='video/mp4')&&(s.overlays||[]).some(l=>+l.asset===+value))return status('Este vídeo ya es una capa de la escena.'); commit(); s[key] = value; refresh(rerenderPanel); }
let layerSelection=0,editEnd=false,layerDrag=null;
function renderOverlays(pane,s){
 const layers=s.overlays||[],images=D.assets.filter(a=>['image/png','image/jpeg','video/mp4'].includes(a.mime));
 const add=select([['0','Añadir imagen o locutor en vídeo'],...images.map(a=>[String(a.id),(a.mime==='video/mp4'?'▶ ':'')+a.original_name])],'0',v=>{
   if(!D.canEdit||exporting||!+v||layers.length>=5)return;const video=images.some(a=>+a.id===+v&&a.mime==='video/mp4');if(video&&(+s.asset===+v||layers.some(l=>+l.asset===+v)))return status('Este vídeo ya está en la escena.');pause();commit();(s.overlays??=[]).push({asset:+v,x:video?75:50,y:video?70:50,scale:video?42:30,opacity:1,rotation:0,end:null,sourceStart:0,volume:video?1:0,background:'original',keyStrength:35});layerSelection=s.overlays.length-1;editEnd=false;refresh();
 });add.disabled=!D.canEdit||layers.length>=5;pane.append(field('Añadir capa (máximo 5)',add,'wide'));
 if(!layers.length)return;
 layerSelection=Math.min(layerSelection,layers.length-1);const layer=layers[layerSelection];
 pane.append(field('Capa activa',select(layers.map((l,i)=>[String(i),(i+1)+' · '+(images.find(a=>+a.id===l.asset)?.original_name||'Imagen')]),String(layerSelection),v=>{layerSelection=+v;editEnd=false;renderScenePanel();}),'wide'));
 const isVideo=images.some(a=>+a.id===+layer.asset&&a.mime==='video/mp4');
 if(isVideo){const set=(key,v)=>{if(!D.canEdit||exporting)return;pause();commit();layer[key]=v;syncVideos(t,false);refresh();};
 pane.append(field('Fondo del presentador',select([['original','Conservar fondo original'],['green','Quitar fondo verde (croma)']],layer.background||'original',v=>set('background',v)),'wide'));
 if(layer.background==='green'){const key=el('input',{type:'range',min:10,max:90,value:layer.keyStrength??35});key.onchange=()=>set('keyStrength',+key.value);pane.append(field('Sensibilidad del croma',key));}
 const start=el('input',{type:'number',min:0,max:3600,step:.1,value:layer.sourceStart||0});start.onchange=()=>set('sourceStart',Math.max(0,Math.min(3600,+start.value||0)));pane.append(field('Inicio del locutor (s)',start));
 const volume=el('input',{type:'range',min:0,max:1,step:.05,value:layer.volume??0});volume.onchange=()=>set('volume',+volume.value);pane.append(field('Voz del locutor',volume));
 for(const [label,x,y] of [['Abajo izquierda',24,72],['Abajo derecha',76,72],['Centro',50,50]]){const b=el('button',{type:'button',className:'secondary',textContent:label});b.onclick=()=>{if(!D.canEdit||exporting)return;pause();commit();layer.x=x;layer.y=y;refresh();};pane.append(b);}
 const apply=el('button',{type:'button',className:'secondary',textContent:'Continuar este locutor en las escenas siguientes'});apply.disabled=!D.canEdit||sel===doc.scenes.length-1;apply.onclick=()=>{if(!D.canEdit||exporting)return;const m=mediaFor(layer.asset);if(!Number.isFinite(m?.duration))return status('Espera a que se cargue el vídeo.');let offset=(layer.sourceStart||0)+s.duration,targets=[];for(const scene of doc.scenes.slice(sel+1)){if(offset>=m.duration)break;if(+scene.asset===+layer.asset||(scene.overlays||[]).some(l=>+l.asset===+layer.asset)||(scene.overlays||[]).length>=5)return status('Revisa las capas existentes antes de continuar el locutor.');targets.push([scene,offset]);offset+=scene.duration;}if(!targets.length)return status('No queda vídeo suficiente para otra escena.');pause();commit();for(const [scene,start] of targets){(scene.overlays??=[]).push({...clone(layer),sourceStart:start,end:null});scene.transition='cut';}refresh();status('Locutor continuado en '+targets.length+' escenas, sin repetir la locución.');};pane.append(apply);
 pane.append(el('small',{className:'hint wide',textContent:'El vídeo se reproduce una vez, sin repetir labios. Si no tiene audio, añade su locución sincronizada. El croma requiere un fondo verde real.'}));}
 const animate=el('button',{type:'button',className:'secondary',textContent:layer.end?'Quitar animación':'Añadir fotograma final'});
 animate.onclick=()=>{if(!D.canEdit||exporting)return;pause();commit();layer.end=layer.end?null:{x:layer.x,y:layer.y,scale:layer.scale,opacity:layer.opacity,rotation:layer.rotation};editEnd=!!layer.end;refresh();};pane.append(animate);
 if(layer.end){pane.append(field('Fotograma',select([['start','Inicio'],['end','Final']],editEnd?'end':'start',v=>{editEnd=v==='end';pause();const start=doc.scenes.slice(0,sel).reduce((a,b)=>a+b.duration,0);seek(start+(editEnd?Math.max(0,s.duration-.001):0));renderScenePanel();})));}else editEnd=false;
 const frameTools=el('details',{className:'wide'});frameTools.append(el('summary',{textContent:'Animación avanzada · puntos intermedios'}));
 const frames=layer.keyframes||[];
 const addFrame=el('button',{type:'button',className:'secondary',textContent:'Guardar posición en el cursor'});addFrame.disabled=!D.canEdit||frames.length>=12;
 addFrame.onclick=()=>{if(!D.canEdit||exporting)return;const [i,lt]=sceneAt(t);const at=Math.round(lt/s.duration*10000)/10000;if(i!==sel||at<=0||at>=1)return status('Coloca el cursor dentro de la escena.');if(frames.some(k=>Math.abs(k.at-at)<.0001))return status('Ya existe un punto en ese instante.');pause();commit();layer.keyframes=[...frames,{at,...StudioReelEdit.poseAt(layer,at)}].sort((a,b)=>a.at-b.at);refresh();};frameTools.append(addFrame);
 for(const [i,k] of frames.entries()){const row=el('fieldset');row.append(el('legend',{textContent:'Punto '+(i+1)+' · '+(k.at*s.duration).toFixed(2)+' s'}));
 for(const [key,label,min,max,step] of [['x','X (%)',0,100,1],['y','Y (%)',0,100,1],['scale','Anchura (%)',5,100,1],['opacity','Opacidad',0,1,.05],['rotation','Rotación (°)',-180,180,1]]){const input=el('input',{type:'number',min,max,step,value:k[key]});input.onchange=()=>{if(!D.canEdit||exporting)return;pause();commit();k[key]=Math.max(min,Math.min(max,Number(input.value)||0));draw();renderTimeline();};row.append(field(label,input));}
 const jump=el('button',{type:'button',textContent:'Ver este punto'});jump.onclick=()=>{pause();seek(doc.scenes.slice(0,sel).reduce((a,b)=>a+b.duration,0)+k.at*s.duration);};const remove=el('button',{type:'button',textContent:'Eliminar punto'});remove.onclick=()=>{if(!D.canEdit||exporting)return;pause();commit();layer.keyframes.splice(i,1);refresh();};row.append(jump,remove);frameTools.append(row);}
 pane.append(frameTools);
 const pose=editEnd&&layer.end?layer.end:layer;
 for(const [key,label,min,max,step] of [['x','X (%)',0,100,1],['y','Y (%)',0,100,1],['scale','Anchura (%)',5,100,1],['opacity','Opacidad',0,1,.05],['rotation','Rotación (°)',-180,180,1]]){
  const input=el('input',{type:'number',min,max,step,value:pose[key]});input.onchange=()=>{if(!D.canEdit||exporting)return;pause();commit();pose[key]=Math.max(min,Math.min(max,Number(input.value)||0));draw();renderTimeline();};pane.append(field(label,input));
 }
 const actions=el('div',{className:'overlay-actions'});
 for(const [label,delta] of [['Bajar capa',-1],['Subir capa',1]]){const b=el('button',{type:'button',className:'secondary',textContent:label,disabled:layerSelection+delta<0||layerSelection+delta>=layers.length});b.onclick=()=>{if(!D.canEdit||exporting)return;commit();const i=layerSelection,j=i+delta;[layers[i],layers[j]]=[layers[j],layers[i]];layerSelection=j;refresh();};actions.append(b);}
 const remove=el('button',{type:'button',className:'secondary',textContent:'Quitar capa'});remove.onclick=()=>{if(!D.canEdit||exporting)return;commit();layers.splice(layerSelection,1);layerSelection=Math.max(0,layerSelection-1);editEnd=false;refresh();};actions.append(remove);pane.append(actions);
 pane.append(el('p',{className:'hint wide',textContent:'Puedes arrastrar la capa activa sobre la vista previa. Los valores del inicio y final se interpolan durante la escena.'}));
}
canvas.addEventListener('pointerdown',e=>{if(!D.canEdit||exporting||playing||e.button!==0||document.querySelector('[data-pane=scene]').hidden&&!quick?.isQuick())return;const s=doc.scenes[sel],layer=s?.overlays?.[layerSelection];if(!layer)return;const [i]=sceneAt(t);if(i!==sel)return;const pose=editEnd&&layer.end?layer.end:layer;const rect=canvas.getBoundingClientRect();const x=(e.clientX-rect.left)/rect.width*100,y=(e.clientY-rect.top)/rect.height*100;const image=mediaFor(layer.asset);if(!ready(image))return;const hh=pose.scale*(image.videoHeight||image.naturalHeight)/(image.videoWidth||image.naturalWidth)*canvas.width/canvas.height;if(Math.abs(x-pose.x)>pose.scale/2||Math.abs(y-pose.y)>hh/2)return;e.preventDefault();layerDrag={pose,x,y,ox:pose.x,oy:pose.y,snapshot:JSON.stringify(doc),id:e.pointerId};canvas.setPointerCapture(e.pointerId);});
canvas.addEventListener('pointermove',e=>{if(!layerDrag||e.pointerId!==layerDrag.id)return;const r=canvas.getBoundingClientRect();layerDrag.pose.x=Math.max(0,Math.min(100,layerDrag.ox+(e.clientX-r.left)/r.width*100-layerDrag.x));layerDrag.pose.y=Math.max(0,Math.min(100,layerDrag.oy+(e.clientY-r.top)/r.height*100-layerDrag.y));draw();});
function endLayerDrag(e){if(!layerDrag||e.pointerId!==layerDrag.id)return;const old=layerDrag.snapshot;layerDrag=null;if(old!==JSON.stringify(doc))commit('',old);refresh();}
canvas.addEventListener('pointerup',endLayerDrag);canvas.addEventListener('pointercancel',endLayerDrag);
function montageClipDuration(id){
 return new Promise((resolve,reject)=>{
  const v=document.createElement('video');v.preload='metadata';let settled=false;
  const finish=(ok,value)=>{if(settled)return;settled=true;clearTimeout(timer);v.removeAttribute('src');v.load();ok?resolve(value):reject(new Error(EL.invalid));};
  const timer=setTimeout(()=>finish(false),8000);
  v.onloadedmetadata=()=>{const d=v.duration;finish(Number.isFinite(d)&&d>=.75,d);};v.onerror=()=>finish(false);
  v.src='resources.php?file='+encodeURIComponent(id);
 });
}
async function assembleSelected(){
 if(!D.canEdit||exporting||montageBusy||montageSelection.size<2)return;
 const ids=[...montageSelection],snapshot=JSON.stringify(doc),oldSel=sel;
 const assets=ids.map(id=>D.assets.find(a=>+a.id===id));if(assets.some(a=>!a))return status(EL.invalid);
 if((doc.narration||doc.music)&&!confirm(EL.audio))return;
 montageBusy=true;status(EL.metadata);
 try{
  const scenes=[];
  for(const a of assets){
   const video=a.mime.startsWith('video/');let duration=3,start=0;
   if(video){const length=await montageClipDuration(+a.id);duration=Math.min(4,Math.floor((length-.1)*2)/2);if(duration<.5)throw new Error(EL.invalid);start=Math.max(0,Math.floor((length-duration)*.35*10)/10);}
   scenes.push(newScene({asset:+a.id,duration,sourceStart:start,motion:video?'none':'zoom-in',transition:'cut',text:'',clipVolume:0}));
  }
  if(JSON.stringify(doc)!==snapshot||sel!==oldSel||exporting||!D.canEdit)return status(EL.changed);
  const old=doc.scenes[0];const blank=doc.scenes.length===1&&!old.asset&&!old.text&&!old.visual&&!(old.overlays||[]).length;
  if((blank?0:doc.scenes.length)+scenes.length>60||(blank?0:total())+scenes.reduce((n,s)=>n+s.duration,0)>180)return status(EL.limit);
  pause();commit();if(blank){doc.scenes=scenes;sel=0;}else{doc.scenes.splice(sel+1,0,...scenes);sel++;}
  montageSelection.clear();montageMode=false;seek(doc.scenes.slice(0,sel).reduce((n,s)=>n+s.duration,0));refresh();status(EL.done);
 }catch(e){status(e.message||EL.invalid);}finally{montageBusy=false;}
}
function renderScenePanel() {
  const pane = document.querySelector('[data-pane=scene]'); pane.replaceChildren();
  const s = doc.scenes[sel]; if (!s) return;
  updateSceneVideoSource();
  pane.append(el('h3', { textContent: `Escena ${sel + 1} de ${doc.scenes.length}` }));
  const text = el('textarea', { id:'qe-scene-text',rows: 4, maxLength: 2000, value: s.text, placeholder: 'Texto en pantalla o subtítulo' });
  let before = null;
  text.onfocus = () => { before = JSON.stringify(doc); };
  text.oninput = () => { s.text = text.value; draw(); };
  text.onchange = () => { commit('', before); before = JSON.stringify(doc); refresh(false); };
  pane.append(field('Texto en pantalla', text, 'wide'));
  if(window.StudioQuickEditor&&D.canEdit)pane.append(window.StudioQuickEditor.emojiGrid(emoji=>{if(exporting||!D.canEdit)return;pause();commit();s.text=(s.text+' '+emoji).trim().slice(0,2000);if(s.textStyle==='none')s.textStyle='title';doc.subtitles=true;syncProject();refresh();}));
  pane.append(field('Estilo', select([['subtitle', 'Subtítulo con fondo'], ['title', 'Titular grande'], ['caption', 'Etiqueta'], ['kinetic','Titular cinético'], ['lower_third','Rótulo de presentador'], ['editorial','Titular editorial'], ['none', 'Sin texto']], s.textStyle, v => {if(!D.canEdit||exporting)return;pause();commit();s.textStyle=v;if(['kinetic','lower_third','editorial'].includes(v)){s.boardAccent=KIT.colors?.[0]||s.boardAccent||'#227b78';s.textPos=v==='lower_third'?'bottom':'middle';s.font=KIT.heading_font||s.font;s.boardStyle='none';doc.subtitles=true;}refresh(true);})));
  pane.append(field('Animación del texto',select([['fade','Fundido'],['write','Escritura progresiva'],['pop','Impacto'],['none','Sin animación']],s.textAnimation||'fade',v=>update('textAnimation',v))));
  pane.append(field('Composición gráfica',select([['none','Sin decoración'],['whiteboard','Pizarra blanca'],['promo_series','Promocional bold'],['airport_board','Terminal · Pizarra verde'],['lesson_editorial','Microformación · editorial arena'],['lesson_culture','Curiosidades · estudio verde']],s.boardStyle||'none',v=>update('boardStyle',v,true))));
  if((s.boardStyle&&s.boardStyle!=='none')||['kinetic','lower_third','editorial'].includes(s.textStyle))pane.append(field('Color del rotulador / acento',swatches(s.boardAccent||'#227b78',v=>update('boardAccent',v,true)),'wide'));
  if(['lesson_editorial','lesson_culture'].includes(s.boardStyle)){
   for(const [key,label,max] of [['lessonLabel','Etiqueta superior',60],['lessonTitle','Titular',120],['lessonNumber','Número o símbolo',12],['lessonFooter','Firma inferior',100]]){
    const input=el('input',{type:'text',maxLength:max,value:s[key]||''});let before=null;input.onfocus=()=>{before=JSON.stringify(doc);};input.oninput=()=>{if(!D.canEdit||exporting)return;s[key]=input.value;draw();};input.onchange=()=>{if(before&&before!==JSON.stringify(doc))commit('',before);before=null;renderTimeline();};pane.append(field(label,input,'wide'));
   }
   const all=el('button',{type:'button',className:'secondary',textContent:'Aplicar diseño a todas las escenas'});all.onclick=()=>{if(!D.canEdit||exporting)return;pause();commit();for(const scene of doc.scenes)for(const key of ['boardStyle','boardAccent','color','textColor','textBg','font','textSize','textStyle','textPos','lessonLabel','lessonTitle','lessonFooter'])scene[key]=s[key];refresh();};pane.append(all);
  }
  pane.append(field('Posición', select([['top', 'Arriba'], ['middle', 'Centro'], ['bottom', 'Abajo']], s.textPos, v => update('textPos', v))));
  pane.append(field('Tipografía', select(Object.entries(FONTS).map(([k, f]) => [k, f.label]), s.font, v => update('font', v))));
  const size = el('input', { type: 'range', min: 0, max: 140, step: 2, value: s.textSize });
  let sizeBefore = null;
  size.onpointerdown = size.onfocus = () => { sizeBefore ??= JSON.stringify(doc); };
  size.oninput = () => { s.textSize = +size.value < 20 ? 0 : +size.value; draw(); };
  size.onchange = () => { commit('', sizeBefore); sizeBefore = null; refresh(false); };
  pane.append(field('Tamaño (0 = automático)', size));
  pane.append(field('Color del texto', swatches(s.textColor, c => update('textColor', c, true)), 'wide'));
  pane.append(field('Fondo del texto', swatches(s.textBg, c => update('textBg', c, true)), 'wide'));
  if(['kinetic','lower_third','editorial'].includes(s.textStyle))pane.append(el('p',{className:'hint',textContent:'Composición adaptada al encuadre y márgenes conservadores del canal. Revisa el resultado en la vista social; utiliza textos breves para mantener legibilidad.'}));
  pane.append(el('h3',{textContent:'Presentador y capas'}));
  renderOverlays(pane,s);
  const avatarLink=el('a',{href:'avatar.php?brand='+encodeURIComponent(D.brand),textContent:'Crear un avatar o clip con voz',target:'_blank',rel:'noopener'});const audioLink=el('button',{type:'button',className:'secondary',textContent:'Añadir voz en off o música'});audioLink.onclick=()=>document.querySelector('[data-tab=audio]').click();pane.append(avatarLink,audioLink);
  pane.append(el('h3', { textContent: 'Imagen o vídeo' }));
  if(D.canEdit){
   const links=el('div',{className:'reel-asset-filters'});
   links.append(el('a',{href:'stock.php?brand='+D.brand+'&kind=image',target:'_blank',rel:'noopener',textContent:'Buscar memes e imágenes ↗'}),el('a',{href:'stock.php?brand='+D.brand+'&kind=video&provider=commons',target:'_blank',rel:'noopener',textContent:'Buscar clips y escenas ↗'}));
   const reload=el('button',{type:'button',textContent:'Actualizar biblioteca'});reload.onclick=async()=>{try{const r=await fetch(location.pathname+'?id='+D.job+'&library_refresh=1',{cache:'no-store'});if(!r.ok)throw Error();const j=await r.json();if(!Array.isArray(j.assets))throw Error();D.assets=j.assets;renderScenePanel();}catch{status('No se pudo actualizar la biblioteca');}};links.append(reload);pane.append(links);
  }
  const grid = el('div', { className: 'asset-grid' });
  const tools=el('div',{className:'reel-asset-filters'});
  const search=el('input',{type:'search',placeholder:'Buscar recursos',value:assetSearch});search.setAttribute('aria-label','Buscar recursos de la marca');
  const types=select([['all','Todos los formatos'],['image','Imágenes'],['video','Vídeos']],assetType,v=>{assetType=v;filterAssets();});
  const origins=select([['all','Todas las procedencias'],['brand','Subidos por la marca'],['ai','IA'],['stock','Bancos de recursos'],['starter','Catálogo Studio'],['edited','Editados'],['unknown','Sin documentar']],assetOrigin,v=>{assetOrigin=v;filterAssets();});
  const found=el('small',{className:'hint'});
  function filterAssets(){let n=0;for(const b of grid.querySelectorAll('[data-asset-name]')){const name=b.dataset.assetName.normalize('NFD').replace(/\p{M}/gu,'').toLowerCase();const term=assetSearch.normalize('NFD').replace(/\p{M}/gu,'').toLowerCase();b.hidden=!(name.includes(term)&&(assetType==='all'||b.dataset.assetType===assetType)&&(assetOrigin==='all'||b.dataset.assetOrigin===assetOrigin));if(!b.hidden)n++;}found.textContent=n+' recursos';}
  search.oninput=()=>{assetSearch=search.value;filterAssets();};tools.append(search,types,origins,found);pane.append(tools);
  if(D.canEdit){
   const toggle=el('button',{type:'button',textContent:montageMode?EL.cancel:EL.select});toggle.onclick=()=>{if(montageBusy||exporting)return;montageMode=!montageMode;montageSelection.clear();renderScenePanel();};pane.append(toggle);
   if(montageMode){const go=el('button',{type:'button',textContent:EL.montage+' ('+montageSelection.size+')',disabled:montageSelection.size<2||montageBusy});go.onclick=assembleSelected;pane.append(go,el('small',{className:'hint',textContent:EL.pick+' '+EL.safe}));}
  }

  const none = el('button', { type: 'button', className: 'asset' + (!s.asset ? ' on' : ''), textContent: 'Color' }); none.style.background = s.color; none.onclick = () => {if(!montageMode)update('asset',0,true);};if(!montageMode)grid.append(none);
  for (const a of D.assets) {
    const b = el('button', { type: 'button', className: 'asset' + (+s.asset === +a.id ? ' on' : ''), title: a.original_name });
    b.dataset.assetName=a.original_name;b.dataset.assetType=a.mime.split('/')[0];b.dataset.assetOrigin=a.origin||'unknown';
    if (a.mime.startsWith('image/')) b.append(el('img', { src: 'resources.php?file=' + a.id, alt: a.original_name, loading: 'lazy' })); else b.append(el('span', { textContent: '▶ ' + a.original_name.slice(0, 14) }));
    if(montageMode){b.classList.toggle('on',montageSelection.has(+a.id));b.setAttribute('aria-pressed',String(montageSelection.has(+a.id)));b.onclick=()=>{if(montageBusy||exporting)return;if(montageSelection.has(+a.id))montageSelection.delete(+a.id);else if(montageSelection.size<6)montageSelection.add(+a.id);else return status(EL.pick);renderScenePanel();};}else b.onclick = () => update('asset', +a.id, true); b.draggable=!!D.canEdit&&!exporting&&!montageMode;b.addEventListener('dragstart',e=>{e.dataTransfer.setData('application/x-studio-reel-asset',String(a.id));e.dataTransfer.effectAllowed='copy';});grid.append(b);
  }
  pane.append(grid);filterAssets();
  if (!D.assets.length) pane.append(el('p', { className: 'hint', innerHTML: 'Sube fotos y vídeos de la marca en <a href="resources.php">Recursos</a>.' }));
  if(KIT.logo||(D.logoVariants||[]).length||s.logoResource){
    pane.append(el('h3',{textContent:'Logotipo en esta escena'}));
    const variants=[['0',KIT.logo?'Principal':'Sin logotipo principal'],...(D.logoVariants||[]).map(l=>[String(l.id),l.usage])];if(s.logoResource&&!variants.some(v=>+v[0]===+s.logoResource))variants.push([String(s.logoResource),'Variante guardada']);pane.append(field('Versión del logotipo',select(variants,String(s.logoResource||0),v=>{commit();s.logoResource=+v;if(+v)doc.logo=true;syncProject();refresh();})));
    pane.append(field('Colocación',select([['default','Esquina del proyecto'],['hidden','Ocultar en esta escena'],['custom','Posición manual']],s.logoPlacement||'default',v=>{commit();s.logoPlacement=v;if(v!=='hidden')doc.logo=true;syncProject();refresh();})));
    if(s.logoPlacement==='custom')for(const [key,label,min,max,def] of [['logoX','Horizontal (%)',0,100,50],['logoY','Vertical (%)',0,100,50],['logoWidth','Anchura (%)',5,80,20],['logoAngle','Giro (°)',-45,45,0]]){const slider=el('input',{type:'range',min,max,step:1,value:s[key]??def});slider.onchange=()=>update(key,+slider.value);pane.append(field(label,slider));}
    pane.append(el('p',{className:'hint',textContent:'Se usa el logotipo original, no uno inventado por IA. La posición es fija en el encuadre; no sigue objetos en movimiento.'}));
  }
  
  pane.append(field('Color de fondo', swatches(s.color, c => update('color', c, true)), 'wide'));
  pane.append(field('Encaje', select([['cover', 'Rellenar'], ['contain', 'Completo']], s.fit, v => update('fit', v))));
  const presetColors={Original:[100,100,100],Calido:[105,105,115],Cine:[95,125,80],Monocromo:[100,115,0],Suave:[110,85,80],Vibrante:[105,115,150]};const looks=select(Object.keys(presetColors).map(k=>[k,k]),'',v=>{const p=presetColors[v];if(!p)return;commit();[s.brightness,s.contrast,s.saturation]=p;refresh();});looks.dataset.qeLook='true';pane.append(field('Estilo de color',looks));
  for(const [key,label,min,max] of [['brightness','Luminosidad',50,150],['contrast','Contraste',50,150],['saturation','Saturación',0,200]]) { const slider=el('input',{type:'range',min,max,step:5,value:s[key]??100});slider.onchange=()=>update(key,+slider.value);pane.append(field(label,slider)); }
  pane.append(field('Movimiento', select([['none', 'Sin movimiento'], ['zoom-in', 'Acercar'], ['zoom-out', 'Alejar'], ['pan-left', 'Desplazar ←'], ['pan-right', 'Desplazar →']], s.motion, v => update('motion', v))));
  pane.append(field('Entrada', select([['cut', 'Corte'], ['fade', 'Fundido'], ['slide', 'Deslizar'], ['zoom', 'Zoom']], s.transition, v => update('transition', v,true))));
  if(s.transition!=='cut'){const transition=el('input',{type:'number',min:.1,max:Math.min(2,s.duration),step:.1,value:Math.min(s.duration,s.transitionDuration??.5)});transition.onchange=()=>update('transitionDuration',Math.max(.1,Math.min(2,s.duration,Number(transition.value)||.5)));pane.append(field('Duración de transición (s)',transition));}
  const dur = el('input', { type: 'number', min: 0.5, max: 30, step: 0.5, value: s.duration });
  dur.onchange = () => { const v = Math.round(Math.max(0.5, Math.min(30, +dur.value || 1)) * 2) / 2; if (total() - s.duration + v > 180) { status('El vídeo no puede superar 3 minutos'); dur.value = s.duration; return; } update('duration', v); };
  pane.append(field('Duración (segundos)', dur));
  if(D.assets.some(a=>+a.id===+s.asset&&a.mime.startsWith('video/'))){const vol=el('input',{type:'range',min:0,max:1,step:.05,value:s.clipVolume??0});vol.oninput=()=>{const m=mediaFor(s.asset);if(m?.tagName==='VIDEO'){m.volume=+vol.value;m.muted=exporting||+vol.value===0;}};vol.onchange=()=>update('clipVolume',+vol.value);pane.append(field('Audio original del clip (0 = silencio)',vol));}
  pane.append(field('Velocidad del vídeo', select([['0.25','0,25×'],['0.5','0,5×'],['1','Normal'],['1.5','1,5×'],['2','2×'],['4','4×']], String(s.speed||1), v=>{update('speed',+v);seek(t);} )));
  const start=el('input',{type:'number',min:0,max:3600,step:.5,value:s.sourceStart||0});
  start.onchange=()=>{update('sourceStart',Math.max(0,Math.min(3600,+start.value||0)));seek(t);};pane.append(field('Inicio del clip (segundos)',start));
  const split=el('button',{type:'button',textContent:'Dividir en el cursor'});split.onclick=()=>{if(!D.canEdit||exporting)return;const [i,lt]=sceneAt(t);const cut=Math.round(lt*2)/2;if(i!==sel||cut<.5||s.duration-cut<.5||doc.scenes.length>=60){status('Sitúa el cursor dentro de la escena seleccionada');return;}pause();const [head,tail]=StudioReelEdit.splitScene(s,cut);commit();doc.scenes.splice(sel,1,head,tail);sel++;layerSelection=0;editEnd=false;seek(doc.scenes.slice(0,sel).reduce((a,b)=>a+b.duration,0));refresh();status('Escena dividida conservando el recorte, las capas y su animación.');};pane.append(split);

  const notes = el('textarea', { rows: 2, maxLength: 2000, value: s.visual, placeholder: 'Qué debe verse (plano, acción…)' });
  notes.onchange = () => update('visual', notes.value);
  pane.append(field('Notas de rodaje', notes, 'wide'));
  if (!D.canEdit) pane.querySelectorAll('input,select,textarea,button').forEach(x => x.disabled = true);
}
function refresh(panel = true) { draw(); renderTimeline(); if (panel) renderScenePanel(); }

// ---------- scene actions & templates
const TEMPLATES = {
  hook: [['¿Sabías que…?', 'title', 'middle', 2.5], ['Consejo 1', 'subtitle', 'bottom', 4], ['Consejo 2', 'subtitle', 'bottom', 4], ['Consejo 3', 'subtitle', 'bottom', 4], ['Guárdalo para luego', 'title', 'middle', 2.5]],
  producto: [['Presentamos…', 'title', 'middle', 2.5], ['Así se usa', 'caption', 'top', 5], ['Lo que lo hace diferente', 'subtitle', 'bottom', 5], ['Disponible ya · enlace en el perfil', 'title', 'middle', 3]],
  historia: [['Todo empezó así', 'subtitle', 'bottom', 4], ['Hasta que…', 'subtitle', 'bottom', 5], ['Lo que cambió', 'subtitle', 'bottom', 6], ['Y ahora…', 'title', 'middle', 3]],
  antesdespues: [['ANTES', 'title', 'top', 3], ['DESPUÉS', 'title', 'top', 3], ['Cómo lo hicimos', 'subtitle', 'bottom', 5]],
  evento: [['Guarda la fecha', 'title', 'middle', 2.5], ['Qué · Dónde · Cuándo', 'subtitle', 'bottom', 5], ['Plazas limitadas · inscríbete', 'title', 'middle', 3]],
  testimonio: [['Lo que dicen de nosotros', 'title', 'middle', 2.5], ['[Pega aquí una opinión real, con permiso de quien la escribió]', 'subtitle', 'middle', 6], ['Gracias por confiar', 'title', 'middle', 2.5]],
};
function applyTemplate(key) {
  const tpl = TEMPLATES[key]; if (!tpl) return;
  if (doc.scenes.some(s => s.text || s.asset) && !confirm('¿Sustituir las escenas actuales por la plantilla? Puedes deshacerlo.')) return;
  commit();
  doc.scenes = tpl.map(([text, textStyle, textPos, duration], i) => newScene({ text, textStyle, textPos, duration, color: KIT.colors[i % KIT.colors.length] || '#18252b', font: textStyle === 'title' ? KIT.heading_font : KIT.body_font, transition: i ? 'fade' : 'cut' }));
  sel = 0; t = 0; refresh(); status('Plantilla aplicada: cambia los textos y elige imágenes.');
}

// ---------- audio (narration & music, persisted with the project)
function audioUrl(kind) {
  if (doc[kind]?.source === "resource") return `resources.php?file=${doc[kind].id}`;
  if (kind === 'narration' && doc.narration?.source === 'voice') return `reel.php?id=${D.job}&audio=narration&voice=${doc.narration.id}`;
  if (doc[kind]?.source === 'upload') return `reel.php?id=${D.job}&audio=${kind}&v=${audioRevision}`;
  return '';
}
function loadAudio() {
  for (const kind of ['narration', 'music']) {
    const url = audioUrl(kind);
    if (url) audio[kind].src = url; else audio[kind].removeAttribute('src');
    const box = $(`#${kind}-current`); box.replaceChildren();
    if (url) {
      const label = kind === 'narration' && doc.narration.source === 'voice' ? 'Narración de Voice Studio' : (kind === 'music' ? 'Música del proyecto' : 'Narración del proyecto');
      const rm = el('button', { type: 'button', className: 'secondary', textContent: 'Quitar' });
      rm.onclick = async () => { commit(); if (doc[kind]?.source === 'upload') await post({ action: 'audio_delete', kind }); doc[kind] = null; loadAudio(); };
      box.append(el('span', { textContent: '✓ ' + label + ' ' }), rm);
    } else box.textContent = kind === 'narration' ? 'Sin narración.' : 'Sin música.';
  }
  $('#voice-narration').value = doc.narration?.source === 'voice' ? String(doc.narration.id) : '';
  $('#music-volume').value = doc.musicVolume;
  $('#narration-volume').value=doc.narrationVolume??1;
  renderEffects();renderTimeline();
  for (const kind of ['narration','music']) $('#library-'+kind).value=doc[kind]?.source==='resource'?String(doc[kind].id):'';
}
function renderEffects(){
 const root=$('#effect-list');if(!root)return;root.replaceChildren();
 const picker=$('#effect-resource');const selected=picker.value;picker.replaceChildren(el('option',{value:'',textContent:'Selecciona audio de biblioteca'}));
 for(const a of D.audioResources||[])picker.append(el('option',{value:a.id,textContent:a.original_name}));picker.value=selected;
 (doc.effects||[]).forEach((fx,i)=>{
  const name=(D.audioResources||[]).find(a=>+a.id===fx.id)?.original_name||'Audio no disponible';
  const row=el('div',{className:'effect-row'});row.append(el('strong',{textContent:name}));
  const fields=el('div',{className:'effect-fields'});
  for(const [key,label,min,max,step] of [['start','Inicio (s)',0,180,.1],['duration','Duración (s)',.1,180,.1],['offset','Recorte inicial (s)',0,3600,.1],['volume','Volumen',0,1,.05]]){
   const input=el('input',{type:'number',min,max,step,value:fx[key],disabled:!D.canEdit});if(key==='start')input.id='effect-'+i;
   input.onchange=()=>{if(exporting||!D.canEdit)return;pause();commit();fx[key]=Math.max(min,Math.min(max,Number(input.value)||0));renderEffects();renderTimeline();};
   fields.append(field(label,input));
  }row.append(fields);
  if(fx.start>=total())row.append(el('small',{textContent:'Fuera de la duración actual del vídeo.'}));
  const remove=el('button',{type:'button',className:'secondary',textContent:'Quitar efecto',disabled:!D.canEdit});remove.onclick=()=>{if(exporting||!D.canEdit)return;pause();commit();doc.effects.splice(i,1);renderEffects();renderTimeline();};row.append(remove);root.append(row);
 });
 $('#effect-add').disabled=!D.canEdit||(doc.effects||[]).length>=12;
}
$('#effect-add').onclick=()=>{if(!D.canEdit||exporting)return;const id=Number($('#effect-resource').value);if(!id)return status('Selecciona un sonido de la biblioteca');if((doc.effects||[]).length>=12)return status('Máximo 12 efectos');pause();commit();(doc.effects??=[]).push({id,start:Math.min(Math.round(t*10)/10,Math.max(0,total()-.1)),duration:2,offset:0,volume:.7});renderEffects();renderTimeline();};
async function post(fields, file) {
  const f = new FormData(); f.set('csrf', D.csrf);
  for (const [k, v] of Object.entries(fields)) f.set(k, v);
  if (file) f.set('audio', file, file.name || 'audio.webm');
  const r = await fetch(location.pathname + '?id=' + D.job, { method: 'POST', body: f });
  const j = await r.json().catch(() => ({ error: 'Respuesta no válida del servidor' }));
  if (!r.ok) throw new Error(j.error || 'Error');
  return j;
}
async function uploadAudio(kind, file) {
  if (!file) return;
  status('Subiendo audio…');
  try { await post({ action: 'audio', kind }, file); audioRevision++; commit(); doc[kind] = { source: 'upload', id: 0 }; loadAudio(); await save(); status(kind === 'narration' ? 'Narración guardada en el proyecto' : 'Música guardada en el proyecto'); }
  catch (e) { status(e.message); }
}
async function fitToNarration() {
  if (!audio.narration.src) return status('Primero añade una narración');
  await new Promise(ok => { if (audio.narration.readyState >= 1) ok(); else audio.narration.addEventListener('loadedmetadata', ok, { once: true }); });
  const len = Math.min(180, audio.narration.duration);
  if (!isFinite(len) || len <= 0) return status('No se pudo leer la duración del audio');
  const weights = doc.scenes.map(s => Math.max(8, s.text.length)), sum = weights.reduce((a, b) => a + b, 0);
  commit();
  doc.scenes.forEach((s, i) => { s.duration = Math.max(0.5, Math.min(30, Math.round(len * weights[i] / sum * 2) / 2)); });
  refresh(); status(`Duraciones ajustadas a la narración (${fmt(len)})`);
}

// ---------- save
let saveTimer = 0;
function scheduleSave() { if (!D.canEdit) return; clearTimeout(saveTimer); saveTimer = setTimeout(save, 2500); }
async function save() {
  if (!D.canEdit || saving) return;
  clearTimeout(saveTimer); saving = true; $('#save-state').textContent = 'Guardando…';
  const snapshot=JSON.stringify(doc), title=$('#title').value;
  try {
    const j = await post({ action: 'save', revision: rev, document: snapshot, title });
    rev = j.revision; dirty = snapshot!==JSON.stringify(doc)||title!==$('#title').value; $('#save-state').textContent = dirty?'Cambios sin guardar':'Guardado ✓'; if(dirty)scheduleSave();
  } catch (e) { $('#save-state').textContent = 'No guardado'; status(e.message); }
  finally { saving = false; }
}

// ---------- export (real time, audio mixed with WebAudio)
let exportNoPicture=false;
/** Export once more, automatically, when the recorder returned a file without picture (busy machine). */
async function exportVideoReliable(download=true){exportNoPicture=false;let ok=await exportVideo(download);if(!ok&&exportNoPicture){exportNoPicture=false;status('Reintentando la exportación…');ok=await exportVideo(download);}return ok;}
async function exportVideo(download=true) {
  if (exporting) { exporting = false; return; }
  let mime = ['video/mp4;codecs=avc1.42001f,mp4a.40.2', 'video/mp4', 'video/webm;codecs=vp9,opus', 'video/webm;codecs=vp8,opus', 'video/webm'].find(m => window.MediaRecorder?.isTypeSupported(m));
  if (total() > 180) return status('El vídeo no puede superar 3 minutos');
  const [ew, eh] = ASPECT[doc.aspect], videoBitrate = Math.min(6_000_000,Math.floor(43*1024*1024*8/total())-192000);
  // Preferred path: frame-exact offline encoding (WebCodecs). MediaRecorder is the fallback and depends on real-time speed.
  const encoderConfig = window.ReelEncoder ? await window.ReelEncoder.config(ew * 1.5, eh * 1.5, videoBitrate).catch(() => null) : null;
  if (!encoderConfig && (!mime || !canvas.captureStream)) return status('Este navegador no permite exportar vídeo. Usa Chrome, Edge o Safari actualizados.');
  pause(); exporting = true; lastExport=null;exportSnapshot=null; const frozen=[...document.querySelectorAll('.video-app input,.video-app select,.video-app textarea,.video-app button:not(#render)')].filter(e=>!e.disabled);frozen.forEach(e=>e.disabled=true); $('#render').textContent = 'Cancelar exportación';
  const [w, h] = ASPECT[doc.aspect], W = w * 1.5, H = h * 1.5; // 1080 px wide
  const out = el('canvas', { width: W, height: H }), oc = out.getContext('2d');
  let ac, rec, stream;
  try {
    status('Cargando recursos…');
    const required=[...new Set(doc.scenes.flatMap(s=>[s.asset,...(s.overlays||[]).map(l=>l.asset),...(doc.logo&&s.logoPlacement!=='hidden'?[s.logoResource||KIT.logo]:[]) ]).filter(Boolean))];
    await Promise.all(required.map(id => new Promise(ok => { const m = mediaFor(id); if (!m || ready(m)) return ok(); m.addEventListener(m.tagName === 'VIDEO' ? 'loadeddata' : 'load', ok, { once: true }); m.addEventListener('error', ok, { once: true }); setTimeout(ok, 15000); })));
    if(required.some(id=>!ready(mediaFor(id))))throw new Error("Hay recursos que no se han podido cargar. Revisa las escenas.");
    if(!exporting)return status("Exportación cancelada");
    const tracks = [];
    for (const kind of ['narration', 'music']) {
      const url = audioUrl(kind); if (!url) continue;
      ac ??= new AudioContext(); await ac.resume();
      const buf = await ac.decodeAudioData(await (await fetch(url)).arrayBuffer());
      tracks.push({ kind, buf });
    }
    for(const effect of doc.effects||[]){if(effect.start>=total())continue;ac??=new AudioContext();await ac.resume();const response=await fetch(effectUrl(effect.id));if(!response.ok)throw new Error('No se pudo cargar un efecto sonoro');const buf=await ac.decodeAudioData(await response.arrayBuffer());if(effect.offset>=buf.duration)throw new Error('El recorte de un efecto excede su audio original');tracks.push({kind:'effect',buf,effect});}
    let clipStart=0;
    for(const scene of doc.scenes){
      const start=clipStart;clipStart+=scene.duration;
      const clips=[{asset:scene.asset,volume:scene.clipVolume??0,sourceStart:scene.sourceStart||0,rate:scene.speed||1},...(scene.overlays||[]).map(l=>({asset:l.asset,volume:l.volume??0,sourceStart:l.sourceStart||0,rate:1}))];
      for(const clip of clips){if(!(clip.volume>0)||!D.assets.some(a=>+a.id===+clip.asset&&a.mime.startsWith('video/')))continue;
      ac??=new AudioContext();await ac.resume();
      const query=new URLSearchParams({id:String(D.job),clip_audio:String(clip.asset),start:String(clip.sourceStart),duration:String(scene.duration*clip.rate)});
      const response=await fetch('reel.php?'+query);if(response.status===204)continue;
      if(!response.ok)throw new Error('No se pudo extraer el audio original del clip.');
      const buf=await ac.decodeAudioData(await response.arrayBuffer());
      tracks.push({kind:'clip',buf,effect:{start,offset:0,duration:scene.duration,volume:clip.volume,rate:clip.rate}});}
    }
    const seekClips=()=>Promise.all([...media.values()].filter(m=>m.tagName==='VIDEO'&&m.seeking).map(m=>new Promise((resolve,reject)=>{let timer;const done=()=>{clearTimeout(timer);resolve();};m.addEventListener('seeked',done,{once:true});timer=setTimeout(()=>{m.removeEventListener('seeked',done);reject(new Error('No se pudo situar un clip de vídeo en el fotograma exportado.'));},5000);})));
    const trackGain=(kind,effect)=>effect?effect.volume:kind === 'music' ? doc.musicVolume : (doc.narrationVolume??1);
    if (encoderConfig) {
      const len = total();
      const blob = await window.ReelEncoder.encode({ config: encoderConfig, width: W, height: H, duration: len, fps: 30, canvas: out, cancelled: () => !exporting,
        onProgress: r => { status(`Exportando… ${Math.round(r * 100)} %`); ctx.drawImage(out, 0, 0, canvas.width, canvas.height); },
        renderFrame: async time => { syncVideos(time, false); await seekClips(); renderAt(oc, W, H, time); },
        mixAudio: tracks.length ? async off => { for (const { kind, buf, effect } of tracks) { const src = off.createBufferSource(), g = off.createGain(); src.buffer = buf; src.playbackRate.value = effect?.rate || 1; src.loop = kind === 'music'; g.gain.value = trackGain(kind, effect); src.connect(g).connect(off.destination); if (effect) src.start(effect.start, effect.offset, Math.min(effect.duration * (effect.rate || 1), buf.duration - effect.offset, (len - effect.start) * (effect.rate || 1))); else src.start(0); } return true; } : null });
      syncVideos(t, false);
      if (!blob) return status('Exportación cancelada');
      mime = 'video/mp4'; exportSnapshot=visualSnapshot(); lastExport = blob;
    } else {
    stream = out.captureStream(30);
    let sources = [];
    if (tracks.length) {
      const dest = ac.createMediaStreamDestination();
      sources = tracks.map(({ kind, buf,effect }) => { const src = ac.createBufferSource(), g = ac.createGain(); src.buffer = buf; src.playbackRate.value=effect?.rate||1; src.loop = kind === 'music'; g.gain.value = trackGain(kind,effect); src.connect(g).connect(dest); return {src,effect,buf}; });
      dest.stream.getAudioTracks().forEach(tr => stream.addTrack(tr));
    }
    // Prime the capture with the first frame: the encoder drops the video track of short recordings that start on a blank canvas.
    renderAt(oc, W, H, 0); await new Promise(r => requestAnimationFrame(() => requestAnimationFrame(r)));
    rec = new MediaRecorder(stream, { mimeType: mime, videoBitsPerSecond: videoBitrate });
    const chunks = []; rec.ondataavailable = e => e.data.size && chunks.push(e.data);
    let recorderError=null;const done = new Promise(ok => {rec.onstop=ok;rec.onerror=e=>{recorderError=e.error||new Error('Error del grabador');exporting=false;ok();};});
    syncVideos(0,false);await seekClips();if(!exporting)throw new Error('Exportación cancelada');renderAt(oc, W, H, 0); rec.start(500);
    // 300 ms pre-roll on the first frame so the encoder is running before the timeline and audio begin (under load it starts late).
    { const preroll = performance.now() + 300; while (exporting && performance.now() < preroll) { renderAt(oc, W, H, 0); await new Promise(r => requestAnimationFrame(r)); } }
    const audioStart=ac?.currentTime||0;sources.forEach(({src,effect,buf})=>{if(effect)src.start(audioStart+effect.start,effect.offset,Math.min(effect.duration*(effect.rate||1),buf.duration-effect.offset,(total()-effect.start)*(effect.rate||1)));else src.start(audioStart);});
    const start = performance.now(), len = total();
    while (exporting) {
      const time = (performance.now() - start) / 1000;
      if (time >= len) break;
      syncVideos(time, true); renderAt(oc, W, H, time); ctx.drawImage(out, 0, 0, canvas.width, canvas.height);
      status(`Exportando… ${Math.round(time / len * 100)} %`);
      await new Promise(r => requestAnimationFrame(r));
    }
    const cancelled = !exporting;
    // Hold the last frame briefly so the encoder flushes it before the recorder stops (short reels otherwise lose the image track).
    if (!cancelled) { const holdUntil = performance.now() + 400; while (performance.now() < holdUntil) { renderAt(oc, W, H, Math.max(0, len - 0.001)); await new Promise(r => requestAnimationFrame(r)); } }
    sources.forEach(({src}) => { try { src.stop(); } catch {} });
    if(rec.state!=='inactive')rec.stop(); await done; stream.getTracks().forEach(tr => tr.stop());if(recorderError)throw recorderError;
    syncVideos(t, false);
    if (cancelled) return status('Exportación cancelada');
    exportSnapshot=visualSnapshot();
    lastExport = new Blob(chunks, { type: mime.split(';')[0] });
    }
    if(!lastExport.size||lastExport.size>50*1024*1024){lastExport=null;throw new Error('El vídeo está vacío o supera 50 MB. Reduce la duración.');}
    status('Verificando imagen del vídeo…');
    const validPicture=await window.ReelEncoder.hasDecodedPicture(lastExport);
    if(!exporting){lastExport=null;exportSnapshot=null;return status('Exportación cancelada');}
    if(!validPicture){lastExport=null;exportSnapshot=null;exportNoPicture=true;throw new Error('No se pudo verificar una imagen reproducible en el vídeo exportado. Vuelve a exportar; si se repite, usa Chrome o Edge actualizados.');}
    if(download){const a = el('a', { href: URL.createObjectURL(lastExport), download: `${($('#title').value || 'video').normalize('NFD').replace(/\p{M}/gu, '').replace(/[^A-Za-z0-9\- ]+/g, '').trim() || 'video'}.${mime.includes('mp4') ? 'mp4' : 'webm'}` });
    a.click(); setTimeout(() => URL.revokeObjectURL(a.href), 30000);}
    $('#draft-export').disabled = !D.canEdit;
    status(`Vídeo preparado (${(lastExport.size / 1048576).toFixed(1)} MB).`);return true;
  } catch (e) { lastExport=null;exportSnapshot=null;status('No se pudo exportar: ' + e.message); }
  finally { if(rec&&rec.state!=='inactive')rec.stop();stream?.getTracks().forEach(tr=>tr.stop()); frozen.forEach(e=>e.disabled=false); $('#draft-export').disabled=!D.canEdit||preparing;$('#go-publish').disabled=!D.canEdit||preparing; exporting = false; $('#render').textContent = 'Exportar vídeo'; if (ac) ac.close(); draw(); }
}
async function draftExport() {
  if (!lastExport) throw new Error('No hay vídeo renderizado.');
  if(exportSnapshot!==visualSnapshot())throw new Error('El proyecto ha cambiado. Vuelve a preparar la publicación.');
  const caption = $('#export-caption').value.trim();
  if(saving)throw new Error('El proyecto se está guardando. Vuelve a intentarlo.');
  if(dirty||rev===0)await save();
  if(dirty||rev===0)throw new Error('No se pudo guardar el proyecto antes de preparar el borrador.');
  if(exportSnapshot!==visualSnapshot())throw new Error('El vídeo ha cambiado. Vuelve a prepararlo.');
  if (!caption) throw new Error('Escribe el texto de la publicación');
  if (!D.conversion && !lastExport.type.includes('mp4')) throw new Error('Este navegador ha generado WebM. Activa allow_media_conversion y comprueba FFmpeg para convertirlo a MP4.');
  const b = $('#draft-export'); b.disabled = true; status('Preparando MP4 en el servidor…');
  try {
    const f = new FormData(); f.set('csrf', D.csrf); f.set('job', D.job); f.set('caption', caption); f.set('platform',doc.platform||'instagram'); f.set('revision',rev); f.set('video', lastExport, lastExport.type.includes('mp4') ? 'reel.mp4' : 'reel.webm');
    const r = await fetch('reel-export.php', { method: 'POST', body: f }); const j = await r.json().catch(()=>({error:r.status===413?'El servidor rechaza el tamaño del vídeo. Revisa post_max_size y upload_max_filesize.':'Respuesta no válida del servidor ('+r.status+').'}));
    if (!r.ok) throw new Error(j.error); status(`Vídeo guardado en la publicación #${j.publication}.`); $('#draft-link').href = `publish-review.php?id=${j.publication}`; $('#draft-link').hidden = false;return j.publication;
  } catch (e) { b.disabled = false; throw e; }
}

async function preparePublication(){
 if(!D.canEdit||preparing||exporting)return;
 document.querySelector('[data-tab=project]').click();
 const caption=$('#export-caption').value.trim(),platform=$('#export-platform').value;
 if(!caption){status('Escribe el texto de la publicación para continuar.');$('#export-caption').focus();return;}
 if([...caption].length>(platform==='linkedin'?3000:2200)){status('El texto supera el límite de esta red.');$('#export-caption').focus();return;}
 preparing=true;const controls=[$('#go-publish'),$('#draft-export')];controls.forEach(b=>b.disabled=true);
 try{
  if(doc.caption!==caption||doc.platform!==platform){commit();doc.caption=caption;doc.platform=platform;}
  // An autosave already in flight must settle before saving the selected destination.
  for(let i=0;saving&&i<200;i++)await new Promise(r=>setTimeout(r,50));
  if(saving)throw new Error('El guardado sigue ocupado. Vuelve a intentarlo.');
  if(dirty||rev===0)await save();
  if(dirty||rev===0)throw new Error('No se ha podido guardar el proyecto.');
  if(!lastExport||exportSnapshot!==visualSnapshot()){const ok=await exportVideoReliable(false);if(!ok)return;}
  // Freeze editing while uploading and validating the saved revision.
  const frozen=[...document.querySelectorAll('.video-app input,.video-app select,.video-app textarea,.video-app button')].filter(e=>!e.disabled);frozen.forEach(e=>e.disabled=true);
  try{const id=await draftExport();if(id)location.assign('publish-review.php?id='+encodeURIComponent(id));}finally{frozen.forEach(e=>e.disabled=false);}
 }catch(e){status(e.message||'No se pudo preparar la publicación.');}
 finally{preparing=false;controls.forEach(b=>b.disabled=!D.canEdit);}
}

// ---------- private Catalan narration
let personalLoading=false,personalPending=false,personalSubmitting=false;
async function refreshPersonalVoice(){
 if(personalLoading||document.hidden)return;personalLoading=true;
 const box=$('#personal-requests'),btn=$('#personal-generate');
 try{
  const res=await fetch(location.pathname+'?id='+D.job+'&personal_voice_jobs=1',{cache:'no-store'});
  if(!res.ok)throw new Error('No se pudo consultar la cola de voz.');
  const result=await res.json();box.replaceChildren();personalPending=false;
  for(const j of result.jobs){
   const item=el('div',{className:'personal-request'});
   const labels={queued:'En cua',running:'Generant',done:'Preparada',failed:'Incidència'};
   item.append(el('strong',{textContent:'#'+j.id+' · '+(labels[j.status]||j.status)}));
   if(['queued','running'].includes(j.status))personalPending=true;
   if(j.error)item.append(el('p',{className:'hint',textContent:j.error}));
   if(j.status==='done'&&j.original_name&&j.resource_id){
    const id=Number(j.resource_id);const url='resources.php?file='+id;
    const player=el('audio',{controls:true,preload:'none',src:url});item.append(player);
    if(D.canEdit){
     const attach=el('button',{type:'button',className:'secondary',textContent:'Utilitzar aquesta locució'});
     attach.onclick=()=>{if(exporting)return;pause();if(!(D.audioResources||[]).some(a=>+a.id===id)){D.audioResources.push({id,original_name:j.original_name});for(const kind of ['narration','music'])$('#library-'+kind).append(el('option',{value:id,textContent:j.original_name}));}
      commit();doc.narration={source:'resource',id};loadAudio();status('Locución añadida. Revisa las duraciones antes de exportar.');};
     item.append(attach);
    }
   }box.append(item);
  }
  if(!result.jobs.length)box.append(el('p',{className:'hint',textContent:'Encara no hi ha locucions per a aquest projecte.'}));
 }catch(e){box.textContent=e.message;}finally{personalLoading=false;if(btn)btn.disabled=personalPending||personalSubmitting||!D.canEdit;}
}
$('#personal-refresh').onclick=refreshPersonalVoice;
if($('#personal-generate')){
 $('#personal-from-scenes').onclick=()=>{const text=(doc.script||'').trim()||doc.scenes.map(s=>s.text.trim()).filter(Boolean).join('\n\n');if(text.length>500){status('El guion supera los 500 caracteres. Acórtalo antes de generar.');return;}$('#personal-script').value=text;};
 $('#personal-generate').onclick=async()=>{if(!D.canEdit||personalSubmitting||personalPending||exporting)return;const script=$('#personal-script').value.trim();if(script.length<3||script.length>500)return status('Escriu entre 3 i 500 caràcters.');personalSubmitting=true;$('#personal-generate').disabled=true;try{await post({action:'personal_voice',script,speed:$('#personal-speed').value});personalPending=true;status('Locución en cola. Puedes seguir editando o cerrar el proyecto.');await refreshPersonalVoice();}catch(e){status(e.message);}finally{personalSubmitting=false;$('#personal-generate').disabled=personalPending;}};
}
if($('#piper-generate')){
 let piperBusy=false;
 $('#piper-generate').onclick=async()=>{if(piperBusy||!D.canEdit||exporting)return;const text=$('#piper-script').value.trim();if(!text||text.length>500)return status('Escribe entre 1 y 500 caracteres.');piperBusy=true;$('#piper-generate').disabled=true;const box=$('#piper-result');box.textContent='Generando en el servicio privado…';try{const {resource:r}=await post({action:'piper_voice',script:text,voice:$('#piper-voice').value});const id=Number(r.id);if(!D.audioResources.some(a=>+a.id===id)){D.audioResources.push(r);for(const kind of ['narration','music'])$('#library-'+kind).append(el('option',{value:id,textContent:r.original_name}));}box.replaceChildren(el('audio',{controls:true,preload:'none',src:'resources.php?file='+id}));const b=el('button',{type:'button',className:'secondary',textContent:'Añadir esta locución'});b.onclick=()=>{if(exporting)return;if(doc.scenes.some(s=>s.clipVolume>0)&&!confirm('El vídeo tiene voz original. ¿Silenciar el audio de los clips y usar la voz sintética?'))return;pause();commit();doc.scenes.forEach(s=>s.clipVolume=0);doc.narration={source:'resource',id};loadAudio();refresh();status('Locución añadida; revisa tiempos y derechos.');};box.append(b);}catch(e){box.textContent=e.message;}finally{piperBusy=false;$('#piper-generate').disabled=false;}};
}
refreshPersonalVoice();setInterval(()=>{if(personalPending&&!exporting)refreshPersonalVoice();},10000);

// ---------- owned neural video generation
let videoSubmitting=false,videoLoading=false,videoPending=false;
function sceneImage(){const a=D.assets.find(a=>+a.id===+doc.scenes[sel]?.asset);return a&&['image/jpeg','image/png'].includes(a.mime)?a:null;}
function updateSceneVideoSource(){const a=sceneImage(),label=$('#scene-video-source');if(!label)return;label.textContent='Escena '+(sel+1)+' · '+(a?a.original_name:'Selecciona una imagen JPG o PNG en la escena.');$('#scene-video-generate').disabled=!D.canEdit||!a||videoSubmitting||exporting;}
async function refreshSceneVideo(){
 if(videoLoading||document.hidden)return;videoLoading=true;
 const box=$('#scene-video-jobs');
 try{const res=await fetch(location.pathname+'?id='+D.job+'&scene_video_jobs=1',{cache:'no-store'});if(!res.ok)throw new Error('No se pudo consultar la generación.');const result=await res.json();box.replaceChildren();videoPending=false;
 for(const j of result.jobs){
   const item=el('div',{className:'personal-request'});item.append(el('strong',{textContent:'Clip #'+j.id+' · '+({queued:'En cola',submitting:'Enviando',running:'Generando',completed:'Listo',failed:'Error',uncertain:'Revisar resultado'}[j.status]||j.status)}));
   if(['queued','submitting','running'].includes(j.status))videoPending=true;
   if(j.status==='completed'&&j.resource_id&&j.original_name){
     const id=Number(j.resource_id);item.append(el('video',{src:'resources.php?file='+id,controls:true,playsInline:true,preload:'none'}));
     if(D.canEdit){const b=el('button',{type:'button',className:'secondary',textContent:'Usar en la escena seleccionada'});b.onclick=()=>{if(exporting)return;pause();if(!D.assets.some(a=>+a.id===id))D.assets.push({id,mime:'video/mp4',original_name:j.original_name});commit();doc.scenes[sel].asset=id;doc.scenes[sel].motion='none';doc.scenes[sel].sourceStart=0;doc.scenes[sel].speed=1;refresh();status('Clip añadido. Revisa duración y encuadre.');};item.append(b);}
   }box.append(item);
 }if(!result.jobs.length)box.append(el('p',{className:'hint',textContent:'No hay clips neuronales de esta marca.'}));
 }catch(e){box.textContent=e.message;}finally{videoLoading=false;}
}
$('#scene-video-generate').onclick=async()=>{const a=sceneImage(),prompt=$('#scene-motion-prompt').value.trim();if(!D.canEdit||!a||videoSubmitting||exporting)return;if(!$('#scene-video-consent').checked||prompt.length<3)return status('Describe el movimiento y confirma los derechos de uso.');videoSubmitting=true;updateSceneVideoSource();try{const result=await post({action:'scene_video',reference:a.id,prompt,consent:'yes',camera:$('#scene-camera').value,framing:$('#scene-framing').value,quality:$('#scene-quality').value});videoPending=true;status('Clip en cola'+(result.route?' · '+result.route:'')+'. El original se conserva.');await refreshSceneVideo();}catch(e){status(e.message);}finally{videoSubmitting=false;updateSceneVideoSource();}};
$('#scene-video-refresh').onclick=refreshSceneVideo;
setInterval(()=>{if(videoPending&&!exporting)refreshSceneVideo();},15000);

// Drag library assets onto the preview or any scene; click selection remains available.
function acceptSceneAsset(e,index){const raw=e.dataTransfer.getData('application/x-studio-reel-asset');if(!raw)return false;if(!D.canEdit||exporting)return true;const id=Number(raw);if(!D.assets.some(a=>+a.id===id)||!doc.scenes[index])return true;pause();commit();sel=index;Object.assign(doc.scenes[index],{asset:id,sourceStart:0,speed:1});refresh();status('Recurso colocado en la escena.');return true;}
canvas.addEventListener('dragover',e=>{if(D.canEdit&&!exporting&&e.dataTransfer.types.includes('application/x-studio-reel-asset')){e.preventDefault();e.dataTransfer.dropEffect='copy';}});
canvas.addEventListener('drop',e=>{if(e.dataTransfer.types.includes('application/x-studio-reel-asset')){e.preventDefault();acceptSceneAsset(e,sel);}});
 // ---------- wiring
$('#reel-social-preview').onclick=()=>{
 if(exporting||!window.StudioSocialPreview)return;
 pause();
 let mirror=null,frame=0,closed=false;
 window.StudioSocialPreview.open({profiles:D.previewProfiles,kind:'reel',platform:doc.platform||'instagram',account:KIT.name||'Tu marca',accounts:D.socialAccounts,avatar:KIT.logo?'resources.php?file='+encodeURIComponent(KIT.logo):null,caption:$('#export-caption').value,sourceAspect:doc.aspect,count:1,
 renderMedia:(_i,host)=>{mirror=document.createElement('canvas');mirror.setAttribute('aria-label','Reproducción del montaje actual');host.append(mirror);},
 transport:{toggle:()=>play(),seek:f=>{pause();seek(total()*f);},state:()=>({playing,time:t,duration:total()})},
 onClose:()=>{closed=true;cancelAnimationFrame(frame);pause();}
 });
 function copyFrame(){if(closed)return;if(!mirror?.isConnected){frame=requestAnimationFrame(copyFrame);return;}if(mirror.width!==canvas.width||mirror.height!==canvas.height){mirror.width=canvas.width;mirror.height=canvas.height;}mirror.getContext('2d').drawImage(canvas,0,0);frame=requestAnimationFrame(copyFrame);}
 copyFrame();
};
$('#play').onclick = play;
$('#scrub').oninput = e => { pause(); seek(total() * e.target.value / 1000); };
$('#timeline-zoom').oninput = renderTimeline;
function moveScene(delta){if(!D.canEdit||exporting)return;const next=sel+delta;if(next<0||next>=doc.scenes.length)return;pause();commit();[doc.scenes[sel],doc.scenes[next]]=[doc.scenes[next],doc.scenes[sel]];sel=next;seek(doc.scenes.slice(0,sel).reduce((a,b)=>a+b.duration,0));refresh();}
$('#move-left').onclick=()=>moveScene(-1);$('#move-right').onclick=()=>moveScene(1);
$('#split-scene').onclick=()=>{if(!D.canEdit||exporting)return;pause();const [i,local]=sceneAt(t),s=doc.scenes[i],cut=Math.round(local*2)/2;if(doc.scenes.length>=60||cut<0.5||s.duration-cut<0.5)return status('Sitúa el cursor dentro de una escena, a 0,5 s de sus extremos.');commit();const right=clone(s);right.duration=s.duration-cut;right.sourceStart=(s.sourceStart||0)+cut*(s.speed||1);s.duration=cut;right.transition='cut';doc.scenes.splice(i+1,0,right);sel=i+1;refresh();};
$('#add-scene').onclick = () => { if (doc.scenes.length >= 60) return status('Máximo 60 escenas'); if (total() + 4 > 180) return status('El vídeo no puede superar 3 minutos'); commit(); doc.scenes.splice(sel + 1, 0, newScene()); sel++; refresh(); };
$('#dup-scene').onclick = () => { if (doc.scenes.length >= 60 || total() + doc.scenes[sel].duration > 180) return status('Límite de escenas o duración alcanzado'); commit(); doc.scenes.splice(sel + 1, 0, clone(doc.scenes[sel])); sel++; refresh(); };
$('#del-scene').onclick = () => { if (doc.scenes.length < 2) return status('El vídeo necesita al menos una escena'); commit(); doc.scenes.splice(sel, 1); sel = Math.min(sel, doc.scenes.length - 1); t = Math.min(t, total()); refresh(); };
$('#template').onchange = e => { applyTemplate(e.target.value); e.target.value = ''; };
$('#undo').onclick = () => { if (!undo.length) return; redo.push(JSON.stringify(doc)); doc = JSON.parse(undo.pop()); sel = Math.min(sel, doc.scenes.length - 1); dirty = true; scheduleSave(); loadAudio(); syncProject(); refresh(); };
$('#redo').onclick = () => { if (!redo.length) return; undo.push(JSON.stringify(doc)); doc = JSON.parse(redo.pop()); sel = Math.min(sel, doc.scenes.length - 1); dirty = true; scheduleSave(); loadAudio(); syncProject(); refresh(); };
$('#save').onclick = save;
$('#render').onclick = ()=>exporting?exportVideo(true):exportVideoReliable(true);
$('#go-publish').onclick=preparePublication;
$('#draft-export').onclick=preparePublication;
$('#title').onchange = () => { dirty = true; scheduleSave(); };
document.querySelectorAll('[data-tab]').forEach(b => b.onclick = () => {
  document.querySelectorAll('[data-tab]').forEach(x => x.classList.toggle('active', x === b));
  document.querySelectorAll('[data-pane]').forEach(p => p.hidden = p.dataset.pane !== b.dataset.tab);
  if(b.dataset.tab==='generation'){updateSceneVideoSource();refreshSceneVideo();}
});
$('#narration-file').onchange = e => uploadAudio('narration', e.target.files[0]);
$('#music-file').onchange = e => uploadAudio('music', e.target.files[0]);
for (const n of D.narrations) $('#voice-narration').append(el('option', { value: n.id, textContent: `#${n.id} · ${n.text.slice(0, 40)}` }));
$('#voice-narration').onchange = e => { commit(); doc.narration = e.target.value ? { source: 'voice', id: +e.target.value } : null; loadAudio(); };
for (const kind of ['narration','music']) { const select=$('#library-'+kind); for(const a of D.audioResources||[]) select.append(el('option',{value:a.id,textContent:a.original_name})); select.onchange=()=>{commit();doc[kind]=select.value?{source:'resource',id:+select.value}:null;loadAudio();}; }
$('#music-volume').onchange = e => { if(!D.canEdit)return; commit(); doc.musicVolume=+e.target.value; audio.music.volume=doc.musicVolume; renderTimeline(); };
$('#fit-narration').onclick = fitToNarration;
// Microphone: mic.js leaves the recording in window.studioNarration.
let lastRec = null;
setInterval(() => { if (window.studioNarration && window.studioNarration !== lastRec) { lastRec = window.studioNarration; $('#save-recording').hidden = false; } }, 500);
$('#save-recording').onclick = async () => { const blob = lastRec; if (!blob) return; await uploadAudio('narration', new File([blob], 'grabacion.' + (blob.type.includes('mp4') ? 'm4a' : 'webm'), { type: blob.type })); $('#save-recording').hidden = true; };
function syncProject() {
  $('#export-platform').value=doc.platform||'instagram';$('#export-caption').maxLength=doc.platform==='linkedin'?3000:2200;$('#export-caption').value=doc.caption??D.caption??'';$('#network-note').textContent=({instagram:'Reel: se recomienda 9:16.',facebook:'Reel: se recomienda 9:16.',tiktok:'Vídeo vertical; el envío requiere consentimiento en TikTok.',linkedin:'Vídeo: publicación asistida en Studio.'})[doc.platform||'instagram'];
  $('#aspect').value = doc.aspect; $('#subtitles').checked = doc.subtitles; $('#logo').checked = doc.logo; $('#logo').disabled = !KIT.logo || !D.canEdit;
}
$('#aspect').onchange = e => { commit(); doc.aspect = e.target.value; refresh(); };
$('#subtitles').onchange = e => { commit(); doc.subtitles = e.target.checked; refresh(); };
$('#logo').onchange = e => { commit(); doc.logo = e.target.checked; refresh(); };
$('#export-platform').onchange=e=>{if(!D.canEdit)return;commit();doc.platform=e.target.value;syncProject();};
$('#export-caption').onchange=e=>{if(!D.canEdit)return;commit();doc.caption=e.target.value;};
document.addEventListener('keydown', e => {
  if (exporting || document.querySelector('.ssp-dialog[open]') || /INPUT|TEXTAREA|SELECT/.test(e.target.tagName)) return;
  if (e.code === 'Space'&&!e.target.closest?.('button,a,[contenteditable=true]')) { e.preventDefault(); play(); }
  if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') { e.preventDefault(); save(); }
  if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'z') { e.preventDefault(); $(e.shiftKey ? '#redo' : '#undo').click(); }
  if(e.key.toLowerCase()==='s'&&!e.ctrlKey&&!e.metaKey&&D.canEdit) $('#split-scene').click();
  if (e.key === 'ArrowRight') seek(t + 1); if (e.key === 'ArrowLeft') seek(t - 1);
});
window.addEventListener('beforeunload', e => { if (dirty && D.canEdit) { e.preventDefault(); e.returnValue = ''; } });
if (!D.canEdit) { document.querySelectorAll('.video-panel input,.video-panel select,.video-panel textarea,.video-panel button:not([data-tab])').forEach(x=>x.disabled=true); ['#split-scene','#move-left','#move-right','#save', '#add-scene', '#dup-scene', '#del-scene', '#template', '#undo', '#redo', '#draft-export','#go-publish'].forEach(s => $(s).disabled = true); $('#save-state').textContent = 'Solo lectura'; }
$('#narration-volume').value=doc.narrationVolume??1; $('#narration-volume').disabled=!D.canEdit; $('#narration-volume').onchange=e=>{commit();doc.narrationVolume=+e.target.value;audio.narration.volume=doc.narrationVolume;};
for(const a of Object.values(audio))a.addEventListener('loadedmetadata',()=>{if(!exporting)renderTimeline();});
syncProject(); loadAudio(); refresh();
if(window.StudioQuickEditor&&D.canEdit){
 const pane=(tab,api,selector)=>{if(exporting)return;pause();document.querySelector('[data-tab='+tab+']')?.click();api.open('video');if(selector){const target=document.querySelector(selector);target?.scrollIntoView({block:'start'});if(target?.tagName==='TEXTAREA')target.focus();}};
 const textTool=api=>{if(exporting)return;pause();const s=doc.scenes[sel];if(s.textStyle==='none'||!doc.subtitles){commit();if(s.textStyle==='none')s.textStyle='title';doc.subtitles=true;syncProject();refresh();}pane('scene',api,'#qe-scene-text');};
 window.StudioQuickEditor.audioPreview($('#library-music'));window.StudioQuickEditor.audioPreview($('#effect-resource'));
 quick=window.StudioQuickEditor.mount({root:document.querySelector('.video-app'),header:document.querySelector('.video-top'),stage:document.querySelector('.video-stage'),host:canvas.parentElement,editable:D.canEdit,panels:[document.querySelector('.video-panel')],
 tools:[
  {icon:'Aa',label:'Texto y subtítulos',short:'Texto',action:textTool},
  {icon:'☺',label:'Emojis y capas visuales',short:'Stickers',action:a=>pane('scene',a,'.qe-emoji-grid')},
  {icon:'♫',label:'Música de biblioteca',short:'Música',action:a=>pane('audio',a,'#library-music')},
  {icon:'✦',label:'Efectos sonoros',short:'Sonidos',action:a=>pane('audio',a,'.reel-effects')},
  {icon:'▧',label:'Imágenes, vídeos y capas',short:'Medios',action:a=>pane('scene',a,'.reel-asset-filters')},
  {icon:'◐',label:'Filtros, movimiento y transiciones',short:'Efectos',action:a=>pane('scene',a,'[data-qe-look]')},
  {icon:'●',label:'Voz y narración',short:'Voz',action:a=>pane('audio',a,'#mic')},
  {icon:'✧',label:'Animar mediante IA',short:'IA',action:a=>pane('generation',a)},
  {icon:'＋',label:'Añadir escena',short:'Escena',action:()=>$('#add-scene').click()},
  {icon:'◉',label:'Vista en redes',short:'Vista',action:()=>$('#reel-social-preview').click()},
  {icon:'⚙',label:'Formato y descripción',short:'Formato',action:a=>pane('project',a)}
 ],
 actions:[['Guardar',()=>$('#save').click(),false],['Revisar y programar',()=>$('#go-publish').click(),true]]
 });
 if(quick?.isQuick()&&new URL(location.href).searchParams.get('tool')==='music'){const b=document.querySelector('.qe-toolbar button[aria-label="Música de biblioteca"]');b?.click();const u=new URL(location.href);u.searchParams.delete('tool');history.replaceState(null,'',u);}
}
})();
