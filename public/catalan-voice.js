(()=>{'use strict';
const $=id=>document.getElementById(id);
// Deletion and other destructive forms ask first, showing what depends on the take.
document.querySelectorAll('form[data-confirm]').forEach(f=>f.addEventListener('submit',e=>{if(!confirm(f.dataset.confirm+'\n\nVols continuar?'))e.preventDefault();}));
if(!$('ca-record'))return;
let ctx,stream,rec,parts=[],original,edited,url,timer,frame,start,analyser,source;
const canvas=$('ca-wave'),g=canvas.getContext('2d');
const info=s=>$('ca-info').textContent=s;
const fmt=v=>Number.isFinite(v)?v.toFixed(1).replace('.',','):'—';

// Text: guided prompt (prefills an editable transcript) or own text.
function mode(){return document.querySelector('input[name=mode]:checked').value}
function syncPrompt(){const guided=mode()==='guided';$('ca-prompt-label').hidden=!guided;$('ca-prompt').disabled=!guided;if(guided)$('ca-transcript').value=$('ca-prompt').selectedOptions[0].textContent.replace(/^✓ /,'').trim();else if(!$('ca-replace').value)$('ca-transcript').value='';}
document.querySelectorAll('input[name=mode]').forEach(r=>r.addEventListener('change',syncPrompt));
$('ca-prompt').addEventListener('change',syncPrompt);syncPrompt();

// Repeat: load the old take's text and register; the server replaces it only if the new take passes.
document.querySelectorAll('[data-repeat]').forEach(b=>b.addEventListener('click',()=>{
  $('ca-replace').value=b.dataset.repeat;$('ca-replacing-id').textContent='#'+b.dataset.repeat;$('ca-replacing').hidden=false;
  const guided=b.dataset.prompt!=='';document.querySelector(`input[name=mode][value=${guided?'guided':'custom'}]`).checked=true;
  if(guided)$('ca-prompt').value=b.dataset.prompt;syncPrompt();$('ca-transcript').value=b.dataset.transcript;$('ca-register').value=b.dataset.register;
  discard();$('estudi').scrollIntoView({behavior:'smooth'});info('Enregistra de nou la presa #'+b.dataset.repeat+'.');}));
$('ca-cancel-replace').onclick=()=>{$('ca-replace').value='';$('ca-replacing').hidden=true;syncPrompt();};

function waveform(data){g.fillStyle='#18232c';g.fillRect(0,0,canvas.width,canvas.height);g.strokeStyle='#5de1b6';g.beginPath();for(let x=0;x<canvas.width;x++){let i=Math.floor(x*data.length/canvas.width),v=data[i]||0,y=(1-v)*canvas.height/2;x?g.lineTo(x,y):g.moveTo(x,y);}g.stroke();}
function overview(data){g.fillStyle='#18232c';g.fillRect(0,0,canvas.width,canvas.height);g.strokeStyle='#5de1b6';g.beginPath();for(let x=0;x<canvas.width;x++){let a=Math.floor(x*data.length/canvas.width),b=Math.max(a+1,Math.floor((x+1)*data.length/canvas.width)),peak=0;for(let i=a;i<b;i++)peak=Math.max(peak,Math.abs(data[i]||0));g.moveTo(x,(1-peak)*canvas.height/2);g.lineTo(x,(1+peak)*canvas.height/2);}g.stroke();}
function live(){if(!analyser)return;const d=new Float32Array(analyser.fftSize);analyser.getFloatTimeDomainData(d);waveform(d);let peak=0;for(const x of d)peak=Math.max(peak,Math.abs(x));$('ca-level').value=peak;frame=requestAnimationFrame(live);}
function wav(data,rate){const b=new ArrayBuffer(44+data.length*2),v=new DataView(b);const s=(i,t)=>{for(let k=0;k<t.length;k++)v.setUint8(i+k,t.charCodeAt(k));};s(0,'RIFF');v.setUint32(4,b.byteLength-8,true);s(8,'WAVE');s(12,'fmt ');v.setUint32(16,16,true);v.setUint16(20,1,true);v.setUint16(22,1,true);v.setUint32(24,rate,true);v.setUint32(28,rate*2,true);v.setUint16(32,2,true);v.setUint16(34,16,true);s(36,'data');v.setUint32(40,data.length*2,true);for(let i=0;i<data.length;i++){let x=Math.max(-1,Math.min(1,data[i]));v.setInt16(44+2*i,x<0?x*32768:x*32767,true);}return new File([b],'presa.wav',{type:'audio/wav'});}

// Same measures and thresholds as the server (CatalanVoiceStudio.php), so the preview predicts the verdict.
function metrics(data,rate){const frame=Math.floor(rate/50),rms=[];let peak=0,clip=0,sum=0;for(const x of data){const a=Math.abs(x);if(a>peak)peak=a;if(a>=.998)clip++;sum+=x*x;}
  for(let o=0;o+frame<=data.length;o+=frame){let s=0;for(let i=o;i<o+frame;i++)s+=data[i]*data[i];rms.push(Math.sqrt(s/frame));}
  const db=v=>20*Math.log10(Math.max(v,3e-8)),sorted=[...rms].sort((a,b)=>a-b),pct=p=>sorted[Math.min(sorted.length-1,Math.floor(p*sorted.length))]||0;
  const k=Math.max(1,Math.min(12,Math.floor(sorted.length/10)));let q=0;for(let i=0;i<k;i++)q+=sorted[i]**2;const noise=db(Math.sqrt(q/k)),speech=db(pct(.95)),thr=speech-30;let voiced=0,lead=0,trail=0,longest=0,run=0,seen=false;
  for(const v of rms){const silent=db(v)<thr;if(!silent){voiced++;seen=true;run=0}else{run++;if(!seen)lead++;else if(run>longest)longest=run}}
  for(let k=rms.length-1;k>=0&&db(rms[k])<thr;k--)trail++;if(longest===trail)longest=0;
  const m={duration:data.length/rate,peak:db(peak),clipped:clip/Math.max(1,data.length),noise,speech,snr:speech-noise,lead:lead*.02,trail:trail*.02,pause:longest*.02,ratio:voiced/Math.max(1,rms.length)};
  const block=[],warn=[];if(m.duration<1.5)block.push('massa curta');if(m.duration>30)block.push('massa llarga');if(m.clipped>.0005)block.push('saturació');if(m.speech<-45)block.push('nivell massa baix');
  if(m.snr<20)block.push('massa soroll o cap pausa (deixa mig segon de silenci abans de parlar)');else if(m.snr<30)warn.push('soroll perceptible');if(m.ratio<.35)block.push('massa silenci');if(m.pause>2)warn.push('pausa llarga');if(m.lead>1.5||m.trail>1.5)warn.push('silencis als extrems (es retallaran)');
  return {m,block,warn};}
function show({m,block,warn}){const dl=$('ca-metrics');dl.replaceChildren();dl.hidden=false;
  for(const [k,v,bad] of [['Durada',fmt(m.duration)+' s',m.duration<1.5||m.duration>30],['Nivell de veu',fmt(m.speech)+' dBFS',m.speech<-45],['Pic',fmt(m.peak)+' dBFS',m.clipped>.0005],['Soroll de fons',fmt(m.noise)+' dBFS',m.snr<20],['Senyal/soroll',fmt(m.snr)+' dB',m.snr<20],['Saturació',(m.clipped*100).toFixed(3).replace('.',',')+' %',m.clipped>.0005],['Silenci inicial/final',fmt(m.lead)+' / '+fmt(m.trail)+' s',false],['Veu sobre durada',Math.round(m.ratio*100)+' %',m.ratio<.35]]){const dt=document.createElement('dt'),dd=document.createElement('dd');dt.textContent=k;dd.textContent=v;if(bad)dd.className='bad';dl.append(dt,dd);}
  info(block.length?'Qualitat insuficient: '+block.join(', ')+'. Descarta-la i torna-ho a provar.':'Presa vàlida'+(warn.length?' · '+warn.join(', '):'')+'. Escolta-la i, si t’agrada, aprova-la.');
  $('ca-save').disabled=block.length>0;}

async function apply(reset=false){if(!original)return;let a=reset?0:Number($('ca-in').value),b=reset?original.duration:Number($('ca-out').value),gain=reset?1:10**(Number($('ca-gain').value)/20);
  if(!Number.isFinite(a)||!Number.isFinite(b)||!Number.isFinite(gain)||a<0||b>original.duration+.02||b-a<1||b-a>30||gain<.25||gain>4){info('Selecciona entre 1 i 30 segons i un guany vàlid.');return;}
  const rate=24000,n=Math.round((b-a)*rate),offline=new OfflineAudioContext(1,n,rate),src=offline.createBufferSource(),amp=offline.createGain();src.buffer=original;amp.gain.value=gain;src.connect(amp);amp.connect(offline.destination);src.start(0,a,b-a);
  edited=await offline.startRendering();const data=edited.getChannelData(0),file=wav(data,rate),dt=new DataTransfer();dt.items.add(file);$('ca-upload').files=dt.files;
  if(url)URL.revokeObjectURL(url);url=URL.createObjectURL(file);$('ca-preview').src=url;overview(data);show(metrics(data,rate));$('ca-discard').disabled=false;}
async function load(blob){try{$('ca-save').disabled=true;if(blob.size>20*1024*1024)throw Error('Fitxer massa gran');ctx??=new AudioContext();original=await ctx.decodeAudioData(await blob.arrayBuffer());$('ca-in').value=0;$('ca-out').value=Math.min(30,original.duration).toFixed(2);$('ca-gain').value=0;$('ca-edit').disabled=false;$('ca-reset').disabled=false;await apply();}catch(e){info('No es pot llegir l’àudio: '+e.message);}}
function discard(){original=edited=null;$('ca-upload').value='';if(url)URL.revokeObjectURL(url);url=null;$('ca-preview').removeAttribute('src');$('ca-preview').load();$('ca-metrics').hidden=true;$('ca-save').disabled=true;$('ca-discard').disabled=true;$('ca-edit').disabled=true;$('ca-reset').disabled=true;g.fillStyle='#18232c';g.fillRect(0,0,canvas.width,canvas.height);info('Presa descartada: no s’ha desat res.');}
$('ca-discard').onclick=discard;
$('ca-file').onchange=e=>{if(e.target.files[0])load(e.target.files[0]);};$('ca-edit').onclick=()=>apply();$('ca-reset').onclick=()=>{if(original){$('ca-in').value=0;$('ca-out').value=Math.min(30,original.duration).toFixed(2);$('ca-gain').value=0;apply();}};
function stop(){if(rec&&rec.state==='recording')rec.stop();}
function cleanup(){clearInterval(timer);cancelAnimationFrame(frame);stream?.getTracks().forEach(t=>t.stop());source?.disconnect();analyser=null;$('ca-level').value=0;$('ca-start').disabled=false;$('ca-stop').disabled=true;}
$('ca-start').onclick=async()=>{try{if(!navigator.mediaDevices||!window.MediaRecorder)throw Error('Cal HTTPS i un navegador compatible');$('ca-start').disabled=true;$('ca-save').disabled=true;const deviceId=$('ca-mic').value;
  stream=await navigator.mediaDevices.getUserMedia({audio:{...(deviceId?{deviceId:{exact:deviceId}}:{}),echoCancellation:false,noiseSuppression:false,autoGainControl:false}});ctx??=new AudioContext();await ctx.resume();
  const devices=await navigator.mediaDevices.enumerateDevices();const sel=$('ca-mic');sel.replaceChildren(new Option('Predeterminat',''));for(const d of devices.filter(d=>d.kind==='audioinput'))sel.add(new Option(d.label||'Micròfon',d.deviceId));sel.value=deviceId;
  source=ctx.createMediaStreamSource(stream);analyser=ctx.createAnalyser();source.connect(analyser);parts=[];rec=new MediaRecorder(stream);rec.ondataavailable=e=>{if(e.data.size)parts.push(e.data);};
  rec.onstop=()=>{const blob=new Blob(parts,{type:rec.mimeType});cleanup();load(blob);};rec.onerror=()=>{cleanup();info('Error d’enregistrament.');};rec.start();start=Date.now();$('ca-stop').disabled=false;
  timer=setInterval(()=>{let s=Math.floor((Date.now()-start)/1000);$('ca-clock').textContent='0:'+String(s).padStart(2,'0');if(s>=30)stop();},200);live();}catch(e){cleanup();info(e.message);}};
$('ca-stop').onclick=stop;
const transcribe=$('ca-transcribe');
if(transcribe)transcribe.addEventListener('click',async()=>{
 const form=$('ca-record'),file=$('ca-upload').files[0],status=$('ca-transcribe-status'),before=$('ca-transcript').value;
 if(!file){status.textContent='Enregistra o importa una presa primer.';return;}
 if(!form.elements.consent.checked){status.textContent='Confirma que és la teva veu.';return;}
 const body=new FormData();for(const key of ['brand','csrf'])body.set(key,form.elements[key].value);
 body.set('consent','1');body.set('action','transcribe_take');body.set('sample',file);
 transcribe.disabled=true;status.textContent='Transcrivint al servei privat…';
 try{
  const response=await fetch('catalan-voice.php',{method:'POST',body,credentials:'same-origin'}),data=await response.json();
  if(!response.ok||typeof data.text!=='string')throw Error(data.error||'No s’ha pogut transcriure.');
  if($('ca-upload').files[0]!==file||$('ca-transcript').value!==before){status.textContent='La presa o el text han canviat. Torna a transcriure.';return;}
  $('ca-transcript').value=data.text;status.textContent='Esborrany a punt. Escolta la presa i corregeix el text si cal.';
 }catch(e){status.textContent=e.message||'No s’ha pogut transcriure.';}finally{transcribe.disabled=false;}
});
$('ca-record').addEventListener('submit',e=>{if(!$('ca-upload').files.length){e.preventDefault();info('Primer enregistra o importa una presa.');}});
window.addEventListener('pagehide',()=>{stop();cleanup();if(url)URL.revokeObjectURL(url);ctx?.close();});
})();

(() => {
 const status=document.getElementById('ca-preview-status'),form=document.getElementById('ca-generate'),button=document.getElementById('ca-generate-button');
 if(!status||!form||!button)return;
 form.addEventListener('submit',()=>{button.disabled=true;status.textContent='Desant la sol·licitud de prova…';});
 const id=Number(status.dataset.pending);if(!id)return;
 let active=true;window.addEventListener('pagehide',()=>{active=false;});
 async function poll(){
  try{
   const r=await fetch('catalan-voice.php?brand='+encodeURIComponent(status.dataset.brand)+'&preview_status=1',{cache:'no-store'});
   if(!r.ok)throw Error();
   const j=await r.json();const req=j.requests.find(v=>Number(v.id)===id);
   if(req&&['done','failed'].includes(req.status)){
    // Never reload over a new take being recorded: give the user a link instead.
    status.replaceChildren(document.createTextNode(req.status==='done'?'Àudio generat i desat. ':'La prova ha fallat. '));
    if(req.status==='done'&&req.original_name){const a=document.createElement('audio');a.controls=true;a.src='resources.php?file='+Number(req.resource_id);status.append(a);}
    if(req.status==='failed')status.append(document.createTextNode(req.error||'Error de síntesi.'));
    const a=document.createElement('a');a.href='catalan-voice.php?brand='+encodeURIComponent(status.dataset.brand)+'#prova';a.textContent=' Mostra el resultat i torna a provar';status.append(a);return;
   }
   status.textContent=req?.status==='running'?'Generant la locució… Pots continuar gravant.':'Prova en cua. El motor la recollirà en el següent cicle.';
  }catch{status.textContent='No es pot consultar l’estat ara mateix. La petició queda desada.';}
  if(active)setTimeout(poll,4000);
 }
 poll();
})();
