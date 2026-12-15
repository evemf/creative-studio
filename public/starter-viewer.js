document.querySelectorAll('[data-viewer]').forEach(viewer=>{const slides=[...viewer.querySelectorAll('[data-slide]')],thumbs=[...viewer.querySelectorAll('[data-page]')],prev=viewer.querySelector('[data-prev]'),next=viewer.querySelector('[data-next]'),position=viewer.querySelector('[data-position]');if(!prev||!next||!slides.length)return;let index=0;function show(n){index=Math.max(0,Math.min(slides.length-1,n));slides.forEach((s,i)=>s.hidden=i!==index);thumbs.forEach((t,i)=>t.setAttribute('aria-pressed',String(i===index)));prev.disabled=index===0;next.disabled=index===slides.length-1;position.textContent=(index+1)+' / '+slides.length;}prev.addEventListener('click',()=>show(index-1));next.addEventListener('click',()=>show(index+1));thumbs.forEach(t=>t.addEventListener('click',()=>show(Number(t.dataset.page))));viewer.addEventListener('keydown',e=>{if(e.key==='ArrowRight'||e.key==='ArrowLeft'){e.preventDefault();show(index+(e.key==='ArrowRight'?1:-1));}});show(0);});
;(() => {
 const form=document.querySelector('[data-starter-edit]'),media=document.querySelector('[data-starter-media]');
 if(!form||!media)return;
 const feedback=form.querySelector('[data-starter-feedback]'),button=form.querySelector('[data-starter-preview]');
 let timer=null,controller=null,revision=0;
 function status(message,error=false){feedback.hidden=!message;feedback.textContent=message;feedback.classList.toggle('starter-edit-error',error);}
 async function preview(){
  const current=++revision;controller?.abort();controller=null;
  if(!form.checkValidity()){status('Revisa los campos obligatorios y sus límites.',true);return;}
  controller=new AbortController();const data=new FormData(form);data.set('action','preview');
  button.setAttribute('aria-busy','true');status('Actualizando vista previa…');
  try{
   const response=await fetch(location.href,{method:'POST',body:data,signal:controller.signal,headers:{Accept:'application/json'},cache:'no-store'});
   const result=await response.json();
   if(current!==revision)return;
   if(!response.ok||!Array.isArray(result.images))throw Error(result.error||'No se pudo actualizar la vista previa.');
   const slides=Array.from(media.querySelectorAll('[data-slide]')),thumbs=Array.from(media.querySelectorAll('[data-page] img'));
   const images=slides.length?slides:[media.querySelector('img')];
   if(result.images.length!==images.length||result.images.some(s=>typeof s!=='string'||!s.startsWith('data:image/svg+xml;base64,')))throw Error('La vista previa no coincide con esta propuesta.');
   images.forEach((img,i)=>{if(img)img.src=result.images[i];});thumbs.forEach((img,i)=>{img.src=result.images[i];});
   status('Vista previa actualizada. Los cambios aún no se han guardado.');
  }catch(error){if(error.name!=='AbortError'&&current===revision)status(error.message||'No se pudo actualizar la vista previa.',true);}
  finally{if(current===revision)button.removeAttribute('aria-busy');}
 }
 function schedule(){clearTimeout(timer);revision++;controller?.abort();button.removeAttribute('aria-busy');timer=setTimeout(preview,500);}
 form.addEventListener('input',e=>{if(!e.target.matches('textarea,input:not([type=hidden])'))return; schedule();});
 form.addEventListener('focusin',e=>{const group=e.target.closest('[data-edit-page]');if(group)media.querySelector('[data-page="'+group.dataset.editPage+'"]')?.click();else if(e.target.name==='headline')media.querySelector('[data-page="0"]')?.click();});
 button.addEventListener('click',()=>{clearTimeout(timer);preview();});
 if(!form.querySelector('[type=submit]'))form.addEventListener('submit',e=>{e.preventDefault();clearTimeout(timer);preview();});
})();
