(()=>{
 const calendar=document.querySelector('.calendar.is-compact');
 if(calendar){
  const cells=[...calendar.querySelectorAll('.day')];
  let pending=false;
  function fit(){
   pending=false;
   const top=calendar.getBoundingClientRect().top+window.scrollY;
   const weeks=Number([...calendar.classList].find(c=>c.startsWith('weeks-'))?.slice(6))||5;
   const min=29+weeks*59;
   const available=window.innerHeight-top-12;
   calendar.style.setProperty('--cal-height',Math.max(min,available)+'px');
   cells.forEach(cell=>{
    const list=cell.querySelector('.cal-items'),more=cell.querySelector('.cal-more');
    const items=[...list.querySelectorAll('.cal-entry')];
    if(!items.length)return;
    const capacity=list.clientHeight+(more&&!more.hidden?more.offsetHeight:0);
    items.forEach(item=>item.hidden=false);
    const heights=items.map(item=>item.getBoundingClientRect().height||19);
    const total=heights.reduce((n,h)=>n+h,0)+(items.length-1)*2;
    let visible=items.length;
    if(total>capacity){let used=0;visible=0;for(const h of heights){if(used+h>capacity-16)break;used+=h+2;visible++;}}
    items.forEach((item,i)=>item.hidden=i>=visible);
    if(more){const remaining=items.length-visible;more.hidden=remaining===0;more.textContent='+'+remaining+' más';}
   });
  }
  const schedule=()=>{if(!pending){pending=true;requestAnimationFrame(fit);}};
  window.addEventListener('resize',schedule);window.addEventListener('load',schedule);
  document.querySelectorAll('.cal-tools details').forEach(d=>d.addEventListener('toggle',schedule));
  if(document.fonts)document.fonts.ready.then(schedule);
  if('ResizeObserver' in window){const obs=new ResizeObserver(schedule);obs.observe(calendar.parentElement);}
  schedule();
 }
 let dragged=null;
 document.querySelectorAll('.event[draggable=true]').forEach(e=>e.addEventListener('dragstart',ev=>{dragged=e;ev.dataTransfer.setData('text/plain',e.dataset.id);ev.dataTransfer.effectAllowed='move';}));
 const clear=()=>document.querySelectorAll('.is-drop-target').forEach(d=>d.classList.remove('is-drop-target'));
 document.querySelectorAll('.day').forEach(d=>{
  d.addEventListener('dragover',e=>{if(dragged){e.preventDefault();clear();d.classList.add('is-drop-target');}});
  d.addEventListener('dragleave',e=>{if(!d.contains(e.relatedTarget))d.classList.remove('is-drop-target');});
  d.addEventListener('drop',e=>{if(!dragged)return;e.preventDefault();clear();const f=document.querySelector('#move');f.elements.id.value=dragged.dataset.id;f.elements.when.value=d.dataset.day+'T'+dragged.dataset.time;dragged=null;f.requestSubmit();});
 });
 document.addEventListener('dragend',()=>{dragged=null;clear();});
})();
