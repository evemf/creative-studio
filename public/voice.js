(()=>{
const root=document.querySelector('.voice-studio');if(!root)return;
const legacy={ '#guided':'guided','#jobs':'jobs' };if(legacy[location.hash]&&root.dataset.section!==legacy[location.hash]){const u=new URL(location.href);u.searchParams.set('section',legacy[location.hash]);u.hash='';location.replace(u.href);return;}
const local=document.getElementById('voice-local');if(local){const engine=local.elements.local_engine,text=local.elements.text,lang=local.elements.language;const sync=()=>{const piper=engine.value==='piper',personal=engine.value==='personal';text.maxLength=personal?2000:piper?5000:600;for(const opt of lang.options){opt.disabled=personal&&opt.value!=='ca';opt.textContent=personal?(opt.value==='ca'?'Català · veu personal':opt.textContent):piper?opt.dataset.piper:{ca:'Català · básica',es:'Castellano · básica',en:'English · básica'}[opt.value];}if(personal)lang.value='ca';local.querySelector('[data-local-count]').textContent=text.value.length+' / '+text.maxLength;document.getElementById('voice-local-hint').textContent=personal?'Veu personal autoritzada, sense substitució automàtica.':piper?'Voz predefinida neuronal, no clonada.':'Voz sintética básica, no clonada.';};engine.addEventListener('change',sync);text.addEventListener('input',sync);sync();}
document.querySelectorAll('select[data-autosubmit]').forEach(s=>s.addEventListener('change',()=>s.form.submit()));
const form=document.querySelector('#voice-generate');
if(form){
 const text=form.querySelector('textarea'),count=form.querySelector('[data-count]'),engine=form.elements.engine,lang=form.elements.language,voice=form.elements.voice;
 const upd=()=>{count.textContent=`${text.value.length} / ${text.maxLength}`};text.addEventListener('input',upd);upd();
 const generate=form.querySelector('[data-generate]'),blocked=generate.disabled;
 const sync=()=>{form.querySelectorAll('[data-engine]').forEach(el=>el.hidden=el.dataset.engine!==engine.value);
  let first=null;[...voice.options].forEach(o=>{const ok=o.dataset.lang===lang.value;o.hidden=!ok;o.disabled=!ok;if(ok&&!first)first=o});
  if(engine.value==='kokoro'){if(form.elements.expression)form.elements.expression.value='natural';if(voice.selectedOptions[0]?.disabled||!voice.value)voice.value=first?first.value:'';} const ok=engine.value==='kokoro'?!!first:!!form.elements.profile.value; generate.disabled=blocked||!ok; document.getElementById('voice-availability').textContent=ok?'': 'No hay voces disponibles para esta combinación. Cambia el motor o crea un perfil autorizado.';
 };engine.addEventListener('change',sync);lang.addEventListener('change',sync);form.elements.profile.addEventListener('change',sync);sync();
}
const pending=()=>[...document.querySelectorAll('.voice-job')].some(j=>['queued','running'].includes(j.dataset.status));
if(!pending())return;
const brand=root.dataset.brand;let tries=0;
const tick=async()=>{if(document.hidden){setTimeout(tick,8000);return}
 try{const r=await fetch(`voice.php?jobs=1&brand=${encodeURIComponent(brand)}`,{cache:'no-store'});if(r.ok){const {jobs}=await r.json();
  const changed=jobs.some(j=>{const el=document.querySelector(`.voice-job[data-job="${j.id}"]`);return el&&el.dataset.status!==j.status});
  if(changed){location.reload();return}}}catch{}
 if(++tries<180)setTimeout(tick,Math.min(15000,4000+tries*500));};
setTimeout(tick,3000);
})();
// One recording at a time; each take owns its stream, timer and preview.
(() => {
 const list=document.querySelector('.guided-list'); if(!list)return;
 const brand=document.querySelector('.voice-studio').dataset.brand,csrf=document.getElementById('guided-csrf').value;
 const status=document.getElementById('guided-status'); let active=null;
 const say=t=>status.textContent=t;
 const release=t=>{clearTimeout(t.timer);t.stream?.getTracks().forEach(x=>x.stop());};
 const unlock=t=>{release(t);if(active===t)active=null;list.querySelectorAll('[data-guided]').forEach(b=>b.disabled=false);t.button.classList.remove('recording');t.button.textContent=t.button.closest('li').classList.contains('done')?'↻ Repetir':'● Grabar';};
 list.addEventListener('click',async e=>{
 const button=e.target.closest('[data-guided]');if(!button)return;
 if(active){if(active.button===button&&active.rec?.state==='recording')active.rec.stop();return;}
 if(!document.getElementById('guided-consent').checked){say('Confirma primero la autorización.');return;}
 if(!navigator.mediaDevices?.getUserMedia||!window.MediaRecorder){say('Micrófono no disponible. Usa HTTPS o localhost.');return;}
 const t={button,chunks:[]};active=t;list.querySelectorAll('[data-guided]').forEach(b=>b.disabled=true);say('Solicitando acceso al micrófono…');
 try{
 t.stream=await navigator.mediaDevices.getUserMedia({audio:true});if(active!==t){release(t);return;}
 t.rec=new MediaRecorder(t.stream);t.rec.ondataavailable=e=>{if(e.data.size)t.chunks.push(e.data)};
 t.rec.onerror=()=>{say('Error de grabación. Inténtalo de nuevo.');unlock(t);};
 t.rec.onstop=()=>{release(t);if(active!==t)return;button.disabled=true;button.classList.remove('recording');const blob=new Blob(t.chunks,{type:t.rec.mimeType});if(!blob.size){say('Grabación vacía.');unlock(t);return;}
 const preview=document.createElement('div'),audio=document.createElement('audio'),save=document.createElement('button'),discard=document.createElement('button');const url=URL.createObjectURL(blob);audio.controls=true;audio.src=url;save.type=discard.type='button';save.textContent='Guardar toma';discard.textContent='Descartar';preview.className='guided-preview';preview.append(audio,save,discard);button.closest('li').append(preview);say('Escucha la toma antes de guardarla.');
 const finish=()=>{URL.revokeObjectURL(url);preview.remove();unlock(t);};discard.onclick=()=>{finish();say('Toma descartada.');};save.onclick=async()=>{if(!document.getElementById('guided-consent').checked){say('Confirma la autorización.');return;}save.disabled=discard.disabled=true;const f=new FormData();for(const [k,v] of Object.entries({csrf,brand,action:'guided',consent:'1',prompt:button.dataset.guided}))f.set(k,v);f.set('sample',blob,'frase.'+(blob.type.includes('mp4')?'m4a':blob.type.includes('ogg')?'ogg':'webm'));try{const r=await fetch('voice.php',{method:'POST',body:f});const j=await r.json();if(!r.ok||!j.ok)throw Error(j.error||'No se pudo guardar');button.closest('li').classList.add('done');document.getElementById('guided-progress').textContent=`${j.done.length} / ${list.children.length}`;finish();say('Toma guardada.');}catch(e){say(e.message);save.disabled=discard.disabled=false;}};
 };t.rec.start();button.disabled=false;button.textContent='■ Detener';button.classList.add('recording');say('Grabando…');t.timer=setTimeout(()=>{if(t.rec.state==='recording')t.rec.stop()},20000);
 }catch(e){unlock(t);say('No se pudo iniciar el micrófono: '+e.message);}
 });window.addEventListener('pagehide',()=>{if(active){const t=active;active=null;release(t);}});
})();
