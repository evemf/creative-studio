/* Continuous private voice capture. Silence boundaries are suggestions, never speech alignment. */
(function(root){
'use strict';
const maxSeconds=300,rate=24000;
function paragraphs(text){return text.trim().split(/\n\s*\n/).map(x=>x.replace(/\s+/g,' ').trim()).filter(Boolean);}
function validText(parts){return parts.length>=2&&parts.length<=30&&parts.every(x=>x.length>=3&&x.length<=400);}
function pauses(data,sr){
 const hop=Math.max(1,Math.floor(sr*.02)),levels=[];
 for(let p=0;p+hop<=data.length;p+=hop){let e=0;for(let i=p;i<p+hop;i++)e+=data[i]*data[i];levels.push(Math.sqrt(e/hop));}
 const sorted=[...levels].sort((a,b)=>a-b),speech=sorted[Math.floor(sorted.length*.9)]||0;
 const threshold=Math.max(.0005,speech*.06),out=[];let start=-1;
 for(let i=0;i<=levels.length;i++){if(i<levels.length&&levels[i]<threshold){if(start<0)start=i;}else if(start>=0){if(i-start>=22&&start>0&&i<levels.length)out.push((i+start)*hop/(2*sr));start=-1;}}
 return out;
}
function suggest(parts,duration,silences,marks=[]){
 if(!validText(parts)||!Number.isFinite(duration)||duration<parts.length*1.5||duration>maxSeconds+.1)throw Error('La durada no encaixa amb el text.');
 const weights=parts.map(p=>p.split(/\s+/).length),total=weights.reduce((a,b)=>a+b,0);let prefix=0,previous=0;const cuts=[0],uncertain=[];
 for(let i=0;i<parts.length-1;i++){prefix+=weights[i];const target=duration*prefix/total;
  const min=previous+1.5,max=duration-(parts.length-i-1)*1.5;
  const manual=marks.length===parts.length-1?marks[i]:null;
  const choices=silences.filter(t=>t>=min&&t<=max&&Math.abs(t-target)<=8).sort((a,b)=>Math.abs(a-target)-Math.abs(b-target));
  const usable=Number.isFinite(manual)&&manual>=min&&manual<=max;
  let next=usable?manual:choices[0];
  if(next===undefined){next=Math.max(min,Math.min(max,target));uncertain.push(i);}
  cuts.push(next);previous=next;
 }
 cuts.push(duration);return {cuts,uncertain};
}
function validRange(a,b,duration){return Number.isFinite(a)&&Number.isFinite(b)&&a>=0&&b<=duration+.001&&b-a>=1.5&&b-a<=30.001;}
const api={paragraphs,validText,pauses,suggest,validRange};
if(typeof module==='object'&&module.exports){module.exports=api;return;}
const $=id=>document.getElementById(id),panel=$('ca-continuous');if(!panel)return;
let recorder,stream,chunks=[],started=0,timer,marks=[],pcm=null,duration=0,rows=[],busy=false,clipUrl=null,originalUrl=null,context=null;
const status=t=>$('ca-long-status').textContent=t;
const controls=['ca-long-start','ca-long-file','ca-long-text','ca-long-register'];
function token(){return Array.from(crypto.getRandomValues(new Uint8Array(16)),x=>x.toString(16).padStart(2,'0')).join('');}
function update(){const pending=rows.some(r=>r.include.checked&&!r.saved);$('ca-long-save').disabled=busy||!pending||!$('ca-long-consent').checked;}
function resetReview(){rows=[];pcm=null;$('ca-long-review').hidden=true;$('ca-long-segments').replaceChildren();$('ca-long-consent').checked=false;update();}
function canReplace(){return !busy&&(!rows.some(r=>!r.saved)||confirm('Es perdran els fragments no desats. Vols continuar?'));}
function wav(a,b){const start=Math.round(a*rate),end=Math.min(pcm.length,Math.round(b*rate)),n=end-start;const buf=new ArrayBuffer(44+n*2),v=new DataView(buf);const str=(i,s)=>{for(let k=0;k<s.length;k++)v.setUint8(i+k,s.charCodeAt(k));};str(0,'RIFF');v.setUint32(4,36+n*2,true);str(8,'WAVE');str(12,'fmt ');v.setUint32(16,16,true);v.setUint16(20,1,true);v.setUint16(22,1,true);v.setUint32(24,rate,true);v.setUint32(28,rate*2,true);v.setUint16(32,2,true);v.setUint16(34,16,true);str(36,'data');v.setUint32(40,n*2,true);for(let i=0;i<n;i++){const x=Math.max(-1,Math.min(1,pcm[start+i]));v.setInt16(44+i*2,x<0?x*32768:x*32767,true);}return new Blob([buf],{type:'audio/wav'});}
function el(tag,props={}){return Object.assign(document.createElement(tag),props);}
function label(text,input){const l=el('label',{textContent:text});l.append(input);return l;}
function rowFor(text,a,b,i,uncertain){
 const wrap=el('article',{className:'ca-long-segment'}),include=el('input',{type:'checkbox',checked:false}),ta=el('textarea',{value:text,maxLength:400,rows:2}),start=el('input',{type:'number',step:'.01',min:'0',max:String(duration),value:a.toFixed(2)}),end=el('input',{type:'number',step:'.01',min:'0',max:String(duration),value:b.toFixed(2)}),play=el('button',{type:'button',textContent:'Escolta fragment'}),note=el('small',{textContent:uncertain?'Tall estimat sense pausa clara: revisa’l.':'Tall suggerit: revisa’l.'}),times=el('div',{className:'ca-long-times'});
 const r={include,ta,start,end,note,play,saved:false,token:token(),uncertainUpload:false};
 function changed(){if(r.saved||r.uncertainUpload)return;include.checked=false;note.textContent='Canvis pendents de revisar.';$('ca-long-consent').checked=false;update();}
 for(const x of [ta,start,end])x.addEventListener('input',changed);
 include.onchange=()=>{$('ca-long-consent').checked=false;update();};
 play.onclick=()=>{const a=Number(start.value),b=Number(end.value);if(!validRange(a,b,duration)){note.textContent='Tria entre 1,5 i 30 segons dins de la gravació.';return;}if(clipUrl)URL.revokeObjectURL(clipUrl);clipUrl=URL.createObjectURL(wav(a,b));$('ca-long-audio').src=clipUrl;$('ca-long-audio').play().catch(()=>{});};
 times.append(label('Inici (s)',start),label('Final (s)',end),play);wrap.append(label('Fragment '+(i+1)+' revisat i correcte ',include),ta,times,note);$('ca-long-segments').append(wrap);return r;
}
async function load(blob,manual=[]){
 busy=true;update();for(const id of controls)$(id).disabled=true;
 try{const parts=paragraphs($('ca-long-text').value);if(!validText(parts))throw Error('Escriu de 2 a 30 paràgrafs, de 3 a 400 caràcters cadascun.');
  if(blob.size>30*1024*1024)throw Error('Fitxer massa gran (30 MB).');
  context??=new AudioContext();const source=await context.decodeAudioData(await blob.arrayBuffer());if(source.duration>maxSeconds+.1)throw Error('Màxim 5 minuts per sessió.');
  const offline=new OfflineAudioContext(1,Math.ceil(source.duration*rate),rate),node=offline.createBufferSource();node.buffer=source;node.connect(offline.destination);node.start();const rendered=await offline.startRendering();pcm=rendered.getChannelData(0);duration=pcm.length/rate;
  const result=suggest(parts,duration,pauses(pcm,rate),manual);
  if(originalUrl)URL.revokeObjectURL(originalUrl);originalUrl=URL.createObjectURL(blob);$('ca-long-audio').src=originalUrl;
  $('ca-long-segments').replaceChildren();rows=parts.map((p,i)=>rowFor(p,result.cuts[i],result.cuts[i+1],i,result.uncertain.includes(i)||result.cuts[i+1]-result.cuts[i]>30));
  $('ca-long-review').hidden=false;status('Gravació preparada · '+Math.round(duration)+' s · '+rows.length+' fragments per revisar.');
 }catch(e){resetReview();status(e.message||'No s’ha pogut llegir la gravació.');}
 finally{busy=false;for(const id of controls)$(id).disabled=false;update();}
}
function stop(){if(recorder?.state==='recording')recorder.stop();}
function cleanup(){clearInterval(timer);stream?.getTracks().forEach(t=>t.stop());$('ca-long-stop').disabled=true;$('ca-long-mark').disabled=true;}
$('ca-long-start').onclick=async()=>{if(!canReplace())return;const parts=paragraphs($('ca-long-text').value);if(!validText(parts)){status('Escriu de 2 a 30 paràgrafs, de 3 a 400 caràcters cadascun.');return;}
 try{if(!navigator.mediaDevices||!window.MediaRecorder)throw Error('Cal HTTPS i un navegador compatible.');busy=true;for(const id of controls)$(id).disabled=true;update();
  stream=await navigator.mediaDevices.getUserMedia({audio:{echoCancellation:false,noiseSuppression:false,autoGainControl:false}});recorder=new MediaRecorder(stream);resetReview();chunks=[];marks=[];
  recorder.ondataavailable=e=>{if(e.data.size)chunks.push(e.data);};recorder.onstop=()=>{cleanup();load(new Blob(chunks,{type:recorder.mimeType}),marks);};recorder.onerror=()=>{cleanup();busy=false;for(const id of controls)$(id).disabled=false;status('Error d’enregistrament.');update();};recorder.start(1000);started=performance.now();$('ca-long-stop').disabled=false;$('ca-long-mark').disabled=false;status('Llegeix amb naturalitat. Deixa una pausa d’un segon entre paràgrafs.');
  timer=setInterval(()=>{const s=Math.floor((performance.now()-started)/1000);$('ca-long-clock').textContent=Math.floor(s/60)+':'+String(s%60).padStart(2,'0');if(s>=maxSeconds)stop();},200);
 }catch(e){cleanup();busy=false;for(const id of controls)$(id).disabled=false;status(e.message);update();}};
$('ca-long-stop').onclick=stop;$('ca-long-mark').onclick=()=>{const t=(performance.now()-started)/1000;if(t>1.5&&t-(marks.at(-1)||0)>1.5){marks.push(t);status('Final del paràgraf '+marks.length+' marcat.');}};
$('ca-long-file').onchange=e=>{const file=e.target.files[0];if(file&&canReplace()){resetReview();load(file);}e.target.value='';};
$('ca-long-consent').onchange=update;
$('ca-long-save').onclick=async()=>{if(busy||!$('ca-long-consent').checked)return;const chosen=rows.filter(r=>r.include.checked&&!r.saved);
 for(const r of chosen){if(!validRange(Number(r.start.value),Number(r.end.value),duration)||r.ta.value.trim().length<3||r.ta.value.length>400){r.note.textContent='Revisa durada i transcripció abans de desar.';return;}}
 busy=true;for(const id of controls)$(id).disabled=true;for(const r of rows)for(const e of [r.include,r.ta,r.start,r.end])e.disabled=true;update();let saved=0;
 for(const r of chosen){r.note.textContent='Validant al servidor…';try{const form=new FormData();for(const [k,v] of Object.entries({action:'continuous_save',brand:panel.dataset.brand,csrf:panel.dataset.csrf,consent:'1',token:r.token,register:$('ca-long-register').value,transcript:r.ta.value}))form.set(k,v);
  form.set('sample',wav(Number(r.start.value),Number(r.end.value)),'fragment.wav');
  const response=await fetch('catalan-voice.php',{method:'POST',body:form});const j=await response.json();if(!response.ok){r.uncertainUpload=response.status>=500;throw Error(j.error||'No s’ha pogut desar.');}
  r.saved=true;r.uncertainUpload=false;r.note.textContent='Desat · presa #'+j.id+' · '+j.duration+' s'+(j.warnings?.length?' · '+j.warnings.join('; '):'');saved++;
 }catch(e){if(e instanceof TypeError)r.uncertainUpload=true;r.note.textContent=e.message+(r.uncertainUpload?' Reintenta el mateix fragment sense canviar-lo.':'');}}
 busy=false;for(const id of controls)$(id).disabled=false;for(const r of rows){r.include.disabled=r.saved;for(const e of [r.ta,r.start,r.end])e.disabled=r.saved||r.uncertainUpload;}$('ca-long-consent').checked=false;status(saved+' fragments desats en aquest lot. Els altres es poden revisar i reintentar sense tornar a gravar.');update();};
window.addEventListener('beforeunload',e=>{if(busy||rows.some(r=>!r.saved)){e.preventDefault();e.returnValue='';}});
window.addEventListener('pagehide',()=>{stop();cleanup();if(clipUrl)URL.revokeObjectURL(clipUrl);if(originalUrl)URL.revokeObjectURL(originalUrl);context?.close();});
})(typeof window==='undefined'?globalThis:window);
