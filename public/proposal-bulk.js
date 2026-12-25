// Multi-selection on the proposals gallery. Server: proposal-bulk.php (same rules as the card actions).
(()=>{
 const bar=document.querySelector('[data-bulkbar]');if(!bar)return;
 const count=bar.querySelector('[data-bulk-count]');const out=bar.querySelector('[data-bulk-result]');
 const boxes=()=>[...document.querySelectorAll('[data-select]')];
 const selected=()=>boxes().filter(b=>b.checked);
 const refresh=()=>{const n=selected().length;bar.hidden=n===0;count.textContent=n===1?'1 seleccionada':n+' seleccionadas';
  boxes().forEach(b=>b.closest('[data-proposal-card]')?.classList.toggle('is-selected',b.checked));};
 document.addEventListener('change',e=>{if(e.target.matches('[data-select]'))refresh();});
 bar.querySelector('[data-bulk-clear]')?.addEventListener('click',()=>{boxes().forEach(b=>{b.checked=false;});out.hidden=true;refresh();});
 const show=(text,links=[])=>{out.replaceChildren(document.createTextNode(text));for(const [href,label] of links){const a=document.createElement('a');a.href=href;a.textContent=label;out.append(' ',a);}out.hidden=false;};
 bar.addEventListener('click',async e=>{
  const b=e.target.closest('[data-bulk]');if(!b)return;const action=b.dataset.bulk;const picked=selected();if(!picked.length)return;
  if(action==='discard'&&!confirm(`¿Descartar ${picked.length} propuesta(s)? Podrás restaurarlas desde el estado «Descartadas».`))return;
  const body=new URLSearchParams();body.set('csrf',bar.dataset.csrf);body.set('action',action);
  body.set('brand',bar.querySelector('[data-bulk-brand]')?.value||'0');
  const net=bar.querySelector('[data-bulk-network]')?.value||'';if(action==='draft'){if(!net){show('Selecciona la red de destino.');bar.querySelector('[data-bulk-network]')?.focus();return;}const target=bar.querySelector('[data-bulk-brand]');const brand=target?.selectedOptions?.[0]?.textContent||'marca de origen o marca seleccionada';if(!confirm(`¿Confirmar ${picked.length} propuesta(s) para ${brand}, en ${net}? Se crearán borradores privados, sin publicar ni programar.`))return;}if(net)body.set('network',net);
  picked.forEach(p=>body.append('items[]',p.value));
  bar.querySelectorAll('button').forEach(x=>{x.disabled=true;});
  try{
   const r=await fetch('proposal-bulk.php',{method:'POST',body,credentials:'same-origin',headers:{'Accept':'application/json'}});
   const j=await r.json().catch(()=>({error:'Respuesta no válida'}));if(!r.ok||j.error)throw new Error(j.error||('HTTP '+r.status));
   const ok=j.results.filter(x=>x.ok),bad=j.results.filter(x=>!x.ok);
   for(const res of ok){const box=picked.find(p=>p.value===res.key);const card=box?.closest('[data-proposal-card]');
    if(action==='discard'||action==='restore')card?.remove();
    if(action==='save')card?.querySelector('[data-favorite]')?.setAttribute('aria-pressed','true');
    if(box)box.checked=false;}
   const verb={save:'guardadas',discard:'descartadas',restore:'restauradas',draft:'borradores creados'}[action];
   const links=action==='draft'?ok.slice(0,6).map((x,i)=>['proposal-edit.php?id='+x.publication,'Editar borrador '+(i+1)]):[];
   if(action==='draft'&&ok.length)links.push(['drafts.php','Ver todos']);
   show(`${ok.length} ${verb}.`+(bad.length?` ${bad.length} sin completar: `+[...new Set(bad.map(x=>x.error))].join(' · '):''),links);
  }catch(err){show(err.message);}
  finally{bar.querySelectorAll('button').forEach(x=>{x.disabled=false;});refresh();if(!out.hidden)bar.hidden=false;}
 });
 refresh();
})();
