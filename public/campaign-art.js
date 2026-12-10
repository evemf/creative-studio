'use strict';
(() => {
 const form=document.querySelector('[data-status-url]');
 const state=form?.querySelector('[data-image-state]');
 if(!state||state.dataset.pending!=='1')return;
 const image=form.querySelector('[data-result-image]');
 const empty=form.querySelector('[data-image-empty]');
 const generate=form.querySelector('[data-generate]');
 let stopped=false;
 async function poll(){
  if(stopped)return;
  try{
   if(document.visibilityState==='visible'){
    const response=await fetch(form.dataset.statusUrl,{cache:'no-store',credentials:'same-origin'});
    if(response.status===403||response.status===404){stopped=true;return;}
    if(response.ok){
     const result=await response.json();
     state.textContent=result.label;
     if(Number.isSafeInteger(result.resource)&&result.resource>0){image.src='resources.php?file='+result.resource;image.hidden=false;empty.hidden=true;}
     if(generate)generate.disabled=Boolean(result.blocked);
     if(!result.pending){stopped=true;return;}
    }
   }
  }catch{}
  if(!stopped)setTimeout(poll,5000);
 }
 setTimeout(poll,5000);
})();
