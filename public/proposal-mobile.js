// Proposals are numbered 1, 2, 3… in feed order; numbers follow cards appended by infinite scroll or new batches.
(()=>{
 const renumber=grid=>{const start=Number(grid.dataset.numberStart)||1;grid.querySelectorAll(':scope>[data-proposal-card]').forEach((card,i)=>{const n=card.querySelector('[data-proposal-number]');if(n){n.textContent=String(start+i);n.setAttribute('aria-label','Propuesta '+(start+i));}});};
 const watch=grid=>{if(grid.dataset.numbering)return;grid.dataset.numbering='1';renumber(grid);new MutationObserver(()=>renumber(grid)).observe(grid,{childList:true});};
 const scan=()=>document.querySelectorAll('[data-proposal-grid]').forEach(watch);
 scan();new MutationObserver(scan).observe(document.body,{childList:true,subtree:true});
})();
(()=>{
 const dlg=document.getElementById('proposal-mobile-dialog');if(!dlg)return;
 const phone=dlg.querySelector('.pm-phone'),tabs=dlg.querySelector('.pm-network-tabs'),note=dlg.querySelector('.pm-note');let info=null,network='',page=0,trigger=null,activeCard=null;
 const names={instagram:'Instagram',facebook:'Facebook',tiktok:'TikTok',linkedin:'LinkedIn'};
 const gallery=dlg.closest('main')?.querySelector('[data-gallery-connections]')||document.querySelector('[data-gallery-connections]');
 let connections=null,brands={},socialAccounts={};try{connections=JSON.parse(gallery?.dataset.galleryConnections||'null');brands=JSON.parse(gallery?.dataset.galleryBrands||'{}');socialAccounts=JSON.parse(gallery?.dataset.gallerySocialAccounts||'{}');}catch{}
 let favorites={};try{favorites=JSON.parse(gallery?.dataset.favorites||'{}');}catch{}
 const destinations=card=>[...card.querySelectorAll('[data-proposal-network]:checked')];
 const selected=card=>destinations(card).find(n=>n.value===card.dataset.previewNetwork)||destinations(card)[0];
 const key=card=>card.dataset.source+':'+card.dataset.sourceId;
 const feedback=message=>{const el=gallery?.querySelector('[data-gallery-feedback]');if(el){el.hidden=false;el.textContent=message;}};
 function cardFeedback(card,message){const el=card.querySelector('[data-card-feedback]')||document.createElement('p');el.dataset.cardFeedback='';el.className='landing-pending';el.setAttribute('role','status');el.textContent=message;if(!el.isConnected)card.querySelector('.landing-body').append(el);}
 function syncHeart(card){const heart=card.querySelector('[data-favorite]');if(!heart)return;const liked=!!favorites[brandId(card)]?.[key(card)];heart.setAttribute('aria-pressed',String(liked));heart.title=liked?'Quitar de Mis contenidos':'Añadir a Mis contenidos';heart.setAttribute('aria-label',heart.title);}
 const brandDialog=document.getElementById('proposal-brand-dialog');let choosingBrand=false;
 function chooseBrand(){return new Promise(resolve=>{if(choosingBrand||!brandDialog?.showModal){resolve('');return;}const sel=brandDialog.querySelector('select');sel.value='';brandDialog.returnValue='';choosingBrand=true;brandDialog.addEventListener('close',()=>{choosingBrand=false;resolve(brandDialog.returnValue==='confirm'?sel.value:'');},{once:true});brandDialog.showModal();});}
 if(brandDialog)brandDialog.querySelector('[data-brand-cancel]').onclick=()=>brandDialog.close('cancel');
 async function request(url,data){const res=await fetch(url,{method:'POST',body:new URLSearchParams(data)});const out=await res.json().catch(()=>({}));if(!res.ok)throw Error(out.error||'No se pudo completar. Recarga e inténtalo de nuevo.');return out;}
 function applyBrand(card,bid){if(card.dataset.originBrand&&card.dataset.originBrand!=='0')bid=card.dataset.originBrand;if(!brands[bid])return;const control=card.querySelector('.landing-card-form [name=brand]');if(control)control.value=bid;card.dataset.brand=bid;updateCard(card);}
 document.addEventListener('click',async e=>{const heart=e.target.closest('[data-favorite]');if(!heart||heart.disabled)return;const card=heart.closest('[data-proposal-card]');if(!card)return;
  heart.disabled=true;try{let bid=brandId(card);if(!bid||bid==='0'){bid=await chooseBrand();if(!bid)return;applyBrand(card,bid);}
   const save=!favorites[bid]?.[key(card)];if(!save&&!confirm('¿Quitar de Mis contenidos? Se eliminará esta copia guardada, pero no los borradores ni las publicaciones.'))return;
   const out=await request('proposal-favorite.php',{csrf:gallery.dataset.favoriteCsrf,brand:bid,source:card.dataset.source,id:card.dataset.sourceId,network:selected(card).value,save:save?'1':'0'});
   favorites[bid]??={};if(out.saved)favorites[bid][key(card)]=out.id;else delete favorites[bid][key(card)];
   syncHeart(card);if(out.saved){heart.classList.remove('heart-pop');void heart.offsetWidth;heart.classList.add('heart-pop');}feedback(out.saved?(out.files?'Añadido a Mis contenidos de '+(brands[bid]||'tu marca')+' · '+out.files+' archivo(s).':'Idea añadida a Mis contenidos; aún no tiene archivo final.'):'Quitado de Mis contenidos. Tus borradores y publicaciones se conservan.');
  }catch(err){feedback(err.message);const local=card.querySelector('[data-card-feedback]')||document.createElement('p');local.dataset.cardFeedback='';local.setAttribute('role','alert');local.className='landing-pending';local.textContent=err.message;card.querySelector('.landing-body').append(local);}finally{heart.disabled=false;}
 });
 let loading=false;
 // Progressive enhancement: the same accessible next-page link also preloads on scroll.
 // Observe only the full proposals page, never the compact assistant gallery.
 const feedFooter=gallery?.querySelector('.proposal-feed-footer');
 const inCollection=c=>{const origin=gallery?.dataset.galleryOrigin;if(!feedFooter||origin==='all')return true;if(origin==='shared')return c.dataset.origin==='shared'&&c.dataset.originBrand==='0';if(origin==='mine')return c.dataset.origin==='mine'&&(!gallery.dataset.autoBrand||gallery.dataset.autoBrand==='0'||c.dataset.originBrand===gallery.dataset.autoBrand);return false;};
 const feedObserver=feedFooter&&'IntersectionObserver' in window?new IntersectionObserver(entries=>{
  for(const entry of entries){if(entry.isIntersecting&&!document.hidden&&!loading&&entry.target.isConnected){feedObserver.unobserve(entry.target);entry.target.click();}}
 },{rootMargin:'0px 0px 900px 0px'}):null;
 function observeNextPage(){const link=feedFooter?.querySelector('[data-load-more]');if(link&&feedObserver){feedObserver.unobserve(link);feedObserver.observe(link);}}
 observeNextPage();
 document.addEventListener('click',async e=>{const more=e.target.closest('[data-load-more]');if(!more)return;e.preventDefault();if(loading)return;loading=true;feedObserver?.unobserve(more);let progressed=false;more.setAttribute('aria-busy','true');const label=more.textContent;more.textContent='Cargando…';try{
  const loaded=gallery.querySelector('[data-proposal-grid]');const u=new URL(more.href,location.href);u.searchParams.set('page','1');u.searchParams.set('exclude',Array.from(loaded?.querySelectorAll('[data-proposal-card]')||[],key).join(','));const res=await fetch(u,{headers:{'Accept':'text/html'},cache:'no-store'});if(!res.ok)throw Error('No se pudieron cargar más propuestas.');const doc=new DOMParser().parseFromString(await res.text(),'text/html');const grid=gallery.querySelector('[data-proposal-grid]'),next=doc.querySelector('[data-proposal-grid]');if(!grid||!next)throw Error('La colección ha cambiado. Recarga para actualizarla.');
  const seen=new Set(Array.from(grid.querySelectorAll('[data-proposal-card]'),key));for(const c of next.querySelectorAll('[data-proposal-card]')){if(!inCollection(c)||seen.has(key(c)))continue;seen.add(key(c));const node=document.importNode(c,true);grid.append(node);updateCard(node);progressed=true;}
  const nextLink=doc.querySelector('[data-load-more]'),nextUrl=nextLink?new URL(nextLink.getAttribute('href'),location.href).href:'';if(nextUrl){more.href=nextUrl;more.textContent=label;}else more.remove();
  const total=Number(doc.querySelector('[data-gallery-total]')?.dataset.galleryTotal)||grid.children.length;gallery.dataset.galleryTotal=String(total);const note=gallery.querySelector('[data-feed-note]');if(note)note.textContent=nextLink?'Hay más propuestas disponibles.':'Has visto todas las propuestas de estos filtros.';
  gallery.querySelector('[data-feed-count]').textContent=grid.children.length+' de '+total+' propuestas';feedback('Colección actualizada.');
 }catch(err){more.textContent=label;feedback(err.message);}finally{loading=false;more.removeAttribute('aria-busy');if(progressed&&more.isConnected)observeNextPage();if(!more.isConnected)maybeDemand();if(!progressed&&more.isConnected){const note=gallery.querySelector('[data-feed-note]');if(note)note.textContent='Puedes continuar con Cargar más propuestas.';}}});
 document.addEventListener('click',async e=>{const b=e.target.closest('[data-generate-more]');if(!b||b.disabled)return;const controls=Array.from(gallery.querySelectorAll('[data-generate-more]'));controls.forEach(x=>x.disabled=true);try{let bid=b.dataset.batchBrand||gallery.querySelector('.catalogue-filters [name=brand]')?.value;if(!bid||bid==='0'){bid=Object.keys(brands).length===1?Object.keys(brands)[0]:await chooseBrand();}if(!bid)return;
  const network=gallery.querySelector('.catalogue-filters [name=platform]')?.value||'all';const result=await request('proposal-more.php',{csrf:gallery.dataset.favoriteCsrf,brand:bid,network,batch:b.dataset.batch||'0',batches:b.dataset.batches||'',collection:'1',language:requestedContentLanguage(),mode:gallery.querySelector('[name=templates]')?.value==='1'?'ideas':'auto',kind:gallery.querySelector('[name=format]')?.value||'all'});for(const x of controls){clearTimeout(x._proposalTimer);x.dataset.batch=result.batch||'';x.dataset.batches=Array.isArray(result.batches)?result.batches.join(','):'';x.dataset.batchBrand=result.batch?bid:'';}if(result.batch){clearTimeout(b._proposalTimer);b._proposalTimer=setTimeout(()=>{if(!document.hidden&&b.isConnected&&!b.disabled&&b.dataset.batch)b.click();},15000);}const n=gallery.querySelector('[data-feed-note]');if(n)n.textContent=result.message;feedback(result.message);for(const x of controls)x.textContent=result.batch?'Comprobar nuevas propuestas':(gallery.querySelector('[name=templates]')?.value==='1'?'Generar nuevas ideas':'Generar más para mi marca');if(!result.batch&&result.refresh){const u=new URL(location.href);u.searchParams.delete('page');u.searchParams.set('templates',result.ideas?'1':'0');u.searchParams.set('brand',bid);u.searchParams.set('origin','mine');u.searchParams.delete('exclude');
   // Same collection: merge the new cards in place so earlier proposals and the scroll position stay. Another collection needs its own page.
   const sameView=(gallery.querySelector('[name=templates]')?.value==='1')===Boolean(result.ideas)&&String(gallery.dataset.autoBrand||bid)===String(bid)&&new URL(location.href).searchParams.get('origin')!=='shared';
   if(sameView){history.replaceState(history.state,'',u.href);const y=scrollY;const added=await mergeNewProposals(true,true);scrollTo({top:y});feedback(added?added+(added===1?' propuesta nueva añadida al final.':' propuestas nuevas añadidas al final.'):result.message||'Sin propuestas nuevas por ahora.');}
   else location.assign(u.href);}
 }catch(err){feedback(err.message);const n=gallery.querySelector('[data-feed-note]');if(n)n.textContent=err.message;}finally{controls.forEach(x=>x.disabled=false);}});

 // Proactive refill: preserve filters, existing cards and user edits.
 function requestedContentLanguage(){const v=gallery?.querySelector('[name=language]')?.value;return ['es','ca','en','fr'].includes(v)?v:'';}
 let autoRunning=false,autoBatch=0,autoIndex=0,autoTimer=null,autoBrand='';
 const autoBrands=gallery?.dataset.autoBrand&&gallery.dataset.autoBrand!=='0'?[gallery.dataset.autoBrand]:Object.keys(brands);
 async function mergeNewProposals(unseenOnly=false,unbounded=false){
  const u=new URL(location.href);if(unseenOnly){u.searchParams.set('page','1');u.searchParams.set('exclude',Array.from(gallery.querySelectorAll('[data-proposal-card]'),key).join(','));}
  const res=await fetch(u,{headers:{'Accept':'text/html'},cache:'no-store'});if(!res.ok)throw Error('No se pudieron cargar las nuevas propuestas.');
  const doc=new DOMParser().parseFromString(await res.text(),'text/html');const next=doc.querySelector('[data-proposal-grid]');if(!next)return 0;
  let grid=gallery.querySelector('[data-proposal-grid]');if(!grid){const empty=gallery.querySelector('.landing-empty');if(!empty)return 0;grid=document.createElement('div');grid.className='landing-grid';grid.dataset.proposalGrid='';empty.replaceWith(grid);}
  const before=grid.children.length;const seen=new Set(Array.from(grid.querySelectorAll('[data-proposal-card]'),key));const added=[];for(const c of next.querySelectorAll('[data-proposal-card]')){if(inCollection(c)&&!seen.has(key(c))){seen.add(key(c));added.push(document.importNode(c,true));}}
  for(const node of added){if(!unbounded&&!feedFooter&&grid.children.length>=16)break;grid.append(node);updateCard(node);}
  const total=Number(doc.querySelector('[data-gallery-total]')?.dataset.galleryTotal)||grid.children.length;gallery.dataset.galleryTotal=String(total);const count=gallery.querySelector('[data-feed-count]');if(count)count.textContent=grid.children.length+' de '+total+' propuestas';
  // The worker can add results after the previous last page was reached.
  if(feedFooter&&added.length&&grid.children.length<total&&!feedFooter.querySelector('[data-load-more]')){const link=doc.querySelector('[data-load-more]');if(link){feedFooter.insertBefore(document.importNode(link,true),feedFooter.querySelector('[data-feed-note]'));observeNextPage();}}
  return grid.children.length-before;
 }
 async function proactive(){
  if(autoRunning||document.hidden||gallery?.dataset.autoProposals!=='1'||!autoBrands.length)return;autoRunning=true;
  if(gallery.querySelector('[data-generate-more]')?.dataset.batch){autoRunning=false;autoTimer=setTimeout(proactive,15000);return;}
  const mode=gallery.querySelector('[name=templates]')?.value==='1'?'ideas':'auto';
  if(!autoBatch)autoBrand=autoBrands[autoIndex++%autoBrands.length];
  try{const r=await request('proposal-more.php',{csrf:gallery.dataset.favoriteCsrf,automatic:'1',language:requestedContentLanguage(),brand:autoBrand,batch:String(autoBatch),network:gallery.querySelector('.catalogue-filters [name=platform]')?.value||'all',kind:gallery.querySelector('[name=format]')?.value||'all',mode});autoBatch=Number(r.batch)||0;
   if(r.message)feedback(r.message);if((r.refresh&&Boolean(r.ideas)===(mode==='ideas'))||(!autoBatch&&mode==='auto'))await mergeNewProposals();
  }catch(err){feedback(err.message);autoBatch=0;}
  finally{autoRunning=false;clearTimeout(autoTimer);autoTimer=setTimeout(proactive,autoBatch?15000:60000);}
 }
 if(gallery?.dataset.autoProposals==='1'){autoTimer=setTimeout(proactive,0);document.addEventListener('visibilitychange',()=>{if(!document.hidden){clearTimeout(autoTimer);proactive();}});}
 // Demand refill uses the same server-side quotas, role checks and worker as manual requests.
 // A failed/empty batch never creates a tight retry loop. Leave the end of the feed after
 // fresh cards arrive to arm another request; existing load-more remains the fallback.
 // Shared automatic refill is explicitly free/library-based and runs once per entry.
 if(gallery?.dataset.globalRefill==='1')setTimeout(async()=>{if(document.hidden)return;const cards=[...gallery.querySelectorAll('[data-proposal-card][data-origin=shared]')];const counts={post:0,story:0,reel:0,carousel:0};for(const card of cards)if(Object.hasOwn(counts,card.dataset.format))counts[card.dataset.format]++;const filter=gallery.querySelector('[name=format]')?.value||'all';const kind=filter==='all'?Object.keys(counts).sort((a,b)=>counts[a]-counts[b])[0]:filter;if(!Object.hasOwn(counts,kind)||counts[kind]>=4)return;try{const r=await request('proposal-more.php',{csrf:gallery.dataset.favoriteCsrf,scope:'shared',automatic:'1',kind,language:requestedContentLanguage()});if(r.batch){let attempts=0;const poll=async()=>{if(document.hidden)return;try{if(await mergeNewProposals(true))return;if(++attempts<12)setTimeout(poll,15000);}catch{}};setTimeout(poll,15000);}}catch(err){feedback(err.message);}},1000);
 const demandScope=gallery?.dataset.feedDemand||'';
 let demandRunning=false,demandRequested=false,demandCanRearm=false;
 function nearFeedEnd(){if(!feedFooter)return false;const r=feedFooter.getBoundingClientRect();return r.top<=window.innerHeight+240&&r.bottom>=0;}
 function demandStatus(message){const n=feedFooter?.querySelector('[data-feed-note]');if(n)n.textContent=message;}
 async function maybeDemand(){
  if(!demandScope||demandRunning||demandRequested||loading||document.hidden||!nearFeedEnd()||feedFooter.querySelector('[data-load-more]'))return;
  demandRequested=true;demandRunning=true;
  const initialCount=gallery.querySelectorAll('[data-proposal-card]').length;
  const format=gallery.querySelector('[name=format]')?.value||'all';
  const language=requestedContentLanguage();
  try{
   let result;
   if(demandScope==='shared'){
    // Prefer whichever supported format is least represented in the current mixed feed.
    const counts={post:0,story:0,reel:0};for(const card of gallery.querySelectorAll('[data-proposal-card]'))if(Object.hasOwn(counts,card.dataset.format))counts[card.dataset.format]++;
    const kind=format==='all'?Object.keys(counts).sort((a,b)=>counts[a]-counts[b])[0]:format;
    result=await request('proposal-more.php',{csrf:gallery.dataset.favoriteCsrf,scope:'shared',automatic:'1',kind,language});
   }else{
    const brand=autoBrands[0];if(!brand)throw Error('Selecciona una marca para generar más propuestas.');
    result=await request('proposal-more.php',{csrf:gallery.dataset.favoriteCsrf,brand,network:gallery.querySelector('.catalogue-filters [name=platform]')?.value||'all',kind:format,mode:gallery.querySelector('[name=templates]')?.value==='1'?'ideas':'auto',language});
   }
   if(!result.batch)throw Error(result.message||'No hay nuevas propuestas disponibles.');
   demandStatus('Preparando nuevas propuestas. Las piezas revisadas aparecerán aquí.');
   let attempts=0;
   const poll=async()=>{
    if(document.hidden){setTimeout(poll,15000);return;}
    try{
     attempts++;const added=await mergeNewProposals(true);
     if(added>0||gallery.querySelectorAll('[data-proposal-card]').length>initialCount){demandRunning=false;demandCanRearm=true;if(!nearFeedEnd()){demandRequested=false;demandCanRearm=false;}demandStatus('Nuevas propuestas disponibles.');return;}
     if(attempts<12){setTimeout(poll,15000);return;}
     demandStatus('Las propuestas siguen en preparación. Puedes volver a consultar el catálogo o solicitar más desde las opciones de generación.');
    }catch(err){demandStatus(err.message);}
    demandRunning=false;
   };
   setTimeout(poll,15000);
  }catch(err){demandRunning=false;demandStatus(err.message);}
 }
 if(demandScope&&feedFooter&&'IntersectionObserver' in window){
  const demandObserver=new IntersectionObserver(entries=>{
   for(const entry of entries){
    if(entry.isIntersecting)maybeDemand();
    else if(demandCanRearm&&!demandRunning){demandRequested=false;demandCanRearm=false;}
   }
  },{rootMargin:'0px 0px 240px 0px'});
  demandObserver.observe(feedFooter);
  document.addEventListener('visibilitychange',()=>{if(!document.hidden){observeNextPage();maybeDemand();}});
 }
 const brandId=card=>{const origin=String(card.dataset.originBrand||'');if(origin&&origin!=='0')return origin;const value=String(card.querySelector('.landing-card-form [name=brand]')?.value||card.dataset.brand||'');if(value&&value!=='0'&&brands[value])return value;const active=String(gallery?.dataset.targetBrand||'');return brands[active]?active:'';};
 function cardPages(card){try{const data=JSON.parse(card.querySelector('[data-preview-info]')?.dataset.previewInfo||'{}');const pages=data.networkPages?.[selected(card)?.value]||data.pages;return Array.isArray(pages)?pages:[];}catch{return [];}}
 function targetPreviewUrl(raw,aspect){
  const u=new URL(raw,location.href);
  if(u.origin!==location.origin||!['http:','https:'].includes(u.protocol))throw Error('Invalid preview URL');
  if(/\/(graphic-preview|editorial-preview)\.php$/.test(u.pathname)&&['9:16','4:5','1:1'].includes(aspect))u.searchParams.set('aspect',aspect);
  return u;
 }
 // Each card has independent navigation. Only commit the visible index after the
 // requested image has loaded; failed target recomposition falls back to its saved page.
 const slideRequests=new WeakMap(),requestedSlides=new WeakMap();
 function currentRequest(card){return requestedSlides.get(card)??(Number(card.dataset.loadedSlide)||0);}
 function renderCardPageState(card,index,count){
  const nav=card.querySelector('[data-card-slides]');
  if(nav){nav.hidden=count<2;nav.querySelector('[data-card-step="-1"]').disabled=index<=0;nav.querySelector('[data-card-step="1"]').disabled=index>=count-1;nav.querySelector('[data-card-position]').textContent=(index+1)+' / '+count;}
  for(const thumb of card.querySelectorAll('[data-card-page]'))thumb.setAttribute('aria-pressed',String(Number(thumb.dataset.cardPage)===index));
 }
 function showCardPage(card,index){
  const pages=cardPages(card),img=card.querySelector('.landing-preview>img');if(!img||!pages.length)return;
  const next=Math.max(0,Math.min(pages.length-1,index)),old=Number(card.dataset.loadedSlide)||0,request=(slideRequests.get(card)||0)+1;slideRequests.set(card,request);
  requestedSlides.set(card,next);
  const restore=()=>{if(slideRequests.get(card)!==request)return;requestedSlides.delete(card);renderCardPageState(card,old,pages.length);card.removeAttribute('aria-busy');cardFeedback(card,'No se pudo cargar esta página. El original se conserva.');if(!img.naturalWidth)img.dispatchEvent(new Event('error'));};
  let url;try{url=targetPreviewUrl(pages[next],selected(card)?.dataset.aspect);}catch{restore();return;}
  const finish=(src)=>{
   if(slideRequests.get(card)!==request)return;
   img.removeAttribute('srcset');img.removeAttribute('sizes');img.src=src;img.hidden=false;
   card.querySelector('.preview-unavailable')?.remove();card.dataset.slide=card.dataset.loadedSlide=String(next);requestedSlides.delete(card);
   img.alt='Página '+(next+1)+' de '+pages.length;renderCardPageState(card,next,pages.length);card.removeAttribute('aria-busy');
   const feedback=card.querySelector('[data-card-feedback]');if(feedback?.textContent.startsWith('No se pudo cargar esta página')||feedback?.textContent.startsWith('No se ha podido cargar la vista previa'))feedback.remove();
   if(src!==url.href)cardFeedback(card,'Se muestra la página original; no se ha podido adaptar la vista previa al formato seleccionado.');
  };
  const load=(src,fallback)=>{const probe=new Image();probe.onload=()=>finish(src);probe.onerror=()=>{if(slideRequests.get(card)!==request)return;if(fallback&&fallback!==src)load(fallback,null);else restore();};probe.src=src;};
  let fallback=null;try{const data=JSON.parse(card.querySelector('[data-preview-info]').dataset.previewInfo);fallback=targetPreviewUrl(data.pages[next],null).href;}catch{}
  if(img.src===url.href&&img.complete&&img.naturalWidth){finish(url.href);return;}
  // Keep the indicator, thumbnail and preview modal on the page actually loaded.
  // Fast clicks can still advance relative to the most recent request.
  card.setAttribute('aria-busy','true');load(url.href,fallback);
 }
 document.addEventListener('click',e=>{const b=e.target.closest('[data-card-page],[data-card-step]');if(!b)return;const card=b.closest('[data-proposal-card]');if(!card)return;e.preventDefault();e.stopPropagation();if(b.hasAttribute('data-card-page'))showCardPage(card,Number(b.dataset.cardPage));else showCardPage(card,currentRequest(card)+Number(b.dataset.cardStep));},true);
 document.addEventListener('keydown',e=>{if(!e.target.closest('[data-card-slides],[data-card-page]')||!['ArrowLeft','ArrowRight'].includes(e.key))return;const card=e.target.closest('[data-proposal-card]');if(card){e.preventDefault();showCardPage(card,currentRequest(card)+(e.key==='ArrowLeft'?-1:1));}});
 document.addEventListener('click',e=>{const b=e.target.closest('[data-card-play]');if(!b)return;const card=b.closest('[data-proposal-card]');if(!card)return;const stopped=()=>{clearInterval(card._sceneTimer);card._sceneTimer=null;b.textContent='▶';b.setAttribute('aria-pressed','false');b.setAttribute('aria-label','Reproducir guion animado');};if(card._sceneTimer){stopped();return;}const pages=cardPages(card);if(pages.length<2)return;let seconds=5;try{seconds=Math.max(2,Math.min(15,Number(JSON.parse(card.querySelector('[data-preview-info]').dataset.previewInfo).sceneSeconds)||5));}catch{}let i=0;showCardPage(card,i);b.textContent='Ⅱ';b.setAttribute('aria-pressed','true');b.setAttribute('aria-label','Pausar guion animado');card._sceneTimer=setInterval(()=>{if(!card.isConnected||++i>=pages.length){stopped();return;}showCardPage(card,i);},seconds*1000);});
 document.addEventListener('play',e=>{if(!e.target.matches?.('.landing-preview video'))return;for(const v of document.querySelectorAll('.landing-preview video'))if(v!==e.target)v.pause();},true);
 const deferredPreviews=new WeakMap();
 const previewObserver='IntersectionObserver' in window?new IntersectionObserver(entries=>{for(const entry of entries){if(!entry.isIntersecting)continue;previewObserver.unobserve(entry.target);const run=deferredPreviews.get(entry.target);deferredPreviews.delete(entry.target);if(entry.target.isConnected&&run)run();}},{rootMargin:'320px 0px'}):null;
 function deferCardPreview(card){const run=()=>showCardPage(card,Number(card.dataset.slide)||0);if(!previewObserver){const r=card.getBoundingClientRect();if(r.bottom>=0&&r.top<=innerHeight+320)run();return;}deferredPreviews.set(card,run);previewObserver.observe(card);}
 function updateCaptionPreview(card,caption){for(const node of card.querySelectorAll('[data-caption-summary],[data-caption-full]'))node.textContent=caption;}
 document.addEventListener('input',e=>{if(e.target.matches('[data-caption-edit]')){const card=e.target.closest('[data-proposal-card]');if(card)updateCaptionPreview(card,e.target.value);}});
 function updateCard(card){
  syncHeart(card);const bid=brandId(card);let n=selected(card);if(!n)return;const name=names[n.value];if(!name)return;
  card.dataset.previewNetwork=n.value;const field=card.querySelector('.landing-card-form [name=network]');if(field)field.value=n.value;const picks=destinations(card);card.querySelector('[data-destination-name]').textContent=picks.length>1?picks.map(x=>names[x.value]).join(' · '):name;
  card.querySelector('[data-destination-route]').textContent=n.dataset.route||'';const adaptation=card.querySelector('[data-adaptation-status]');if(adaptation)adaptation.textContent='Vista previa · '+n.dataset.formatLabel;
  if(picks.length>1){card.querySelector('[data-destination-route]').textContent='Vista previa: '+name+' · '+(n.dataset.formatLabel||'')+' · cada destino se prepara por separado';if(adaptation)adaptation.textContent=picks.length+' destinos seleccionados';}
  const format=card.querySelector('[data-target-format]');if(format)format.textContent=(card.dataset.format==='reel'?(card.querySelector('.landing-preview video')?(card.dataset.collection==='concept'?'Ejemplo · ':''):'Guion · '):'')+(n.dataset.formatLabel||'');
  const editor=card.querySelector('[data-caption-edit]');if(editor&&editor.dataset.network!==n.value){editor._variants??={};if(editor.dataset.network)editor._variants[editor.dataset.network]=editor.value;editor.value=editor._variants[n.value]??n.dataset.captionSuggestion??editor.value;editor.dataset.network=n.value;editor.maxLength=n.value==='linkedin'?3000:2200;}
  updateCaptionPreview(card,editor?.value??n.dataset.captionSuggestion??'');
  card.dataset.targetAspect=n.dataset.aspect||'original';card.dataset.targetSurface=n.dataset.surface||'feed';
  deferCardPreview(card);
  const state=card.querySelector('[data-connection-state]');
  state.textContent=!bid||bid==='0'?'Elige una marca':connections===null?'Conexión sin verificar':connections[bid]?.[n.value]?'Autorización guardada':'Sin autorización guardada';
  state.title='Estado orientativo: no verifica permisos ni caducidad. Puedes editar y preparar sin conectar.';
  for(const link of card.querySelectorAll('[data-adapt-network]')){const u=new URL(link.href,location.href);if(u.origin!==location.origin)continue;u.searchParams.set('network',n.value);if(bid&&bid!=='0')u.searchParams.set('brand',bid);else u.searchParams.delete('brand');link.href=u.href;}
  for(const radio of card.querySelectorAll('[data-proposal-network]')){const label=radio.closest('label');if(label)label.title=names[radio.value]+' · '+radio.dataset.formatLabel+' · '+radio.dataset.aspect+' · '+radio.dataset.route+(bid&&bid!=='0'&&connections!==null?(connections[bid]?.[radio.value]?' · Autorización guardada':' · Sin autorización guardada'):'');}
 }
 document.querySelectorAll('[data-proposal-card]').forEach(updateCard);
 document.addEventListener('error',e=>{const media=e.target;if(!media.matches?.('.landing-preview img,.landing-preview video,.proposal-page-thumb img'))return;const card=media.closest('[data-proposal-card]');if(!card)return;if(media.closest('.proposal-page-thumb')){media.hidden=true;return;}if(media.tagName==='IMG')media.hidden=true;const wrap=media.closest('.landing-preview');if(wrap&&!wrap.querySelector('.preview-unavailable')){const note=document.createElement('div');note.className='preview-unavailable';note.setAttribute('role','status');note.textContent='Vista previa no disponible';const retry=document.createElement('button');retry.type='button';retry.textContent='Reintentar';retry.addEventListener('click',()=>{note.remove();if(media.tagName==='VIDEO'){media.load();return;}media.hidden=false;showCardPage(card,Number(card.dataset.slide)||0);});note.append(retry);wrap.append(note);}cardFeedback(card,'No se ha podido cargar la vista previa. El contenido original no se modifica.');},true);
 document.addEventListener('change',e=>{if(!e.target.matches('[data-proposal-network],.landing-card-form [name=brand]'))return;const card=e.target.closest('[data-proposal-card]');if(card){if(e.target.matches('[data-proposal-network]')){if(!destinations(card).length)e.target.checked=true;if(e.target.checked)card.dataset.previewNetwork=e.target.value;}updateCard(card);}});
 function selectInCard(n){if(!activeCard)return;const radio=Array.from(activeCard.querySelectorAll('[data-proposal-network]')).find(r=>r.value===n);if(radio){radio.checked=true;activeCard.dataset.previewNetwork=n;updateCard(activeCard);}}

 const make=(tag,cls,txt)=>{const n=document.createElement(tag);if(cls)n.className=cls;if(txt!==undefined)n.textContent=txt;return n;};
 function button(label,fn,cls=''){const b=make('button',cls,label);b.type='button';b.onclick=fn;return b;}
 function account(){const row=make('div','pm-account'),initial=make('span','pm-initial',String(info.brand||'M').slice(0,1).toUpperCase()),profile=make('div','pm-profile');profile.append(make('strong','',info.brand||'Marca de ejemplo'));if(info.kind!=='story')profile.append(make('small','',network==='linkedin'?'Perfil · vista previa':'Vista previa'));row.append(initial,profile);return row;}
 const glyphs={heart:'M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1.1-1.1a5.5 5.5 0 0 0-7.8 7.8L12 21l8.8-8.6a5.5 5.5 0 0 0 0-7.8Z',comment:'M21 11.5a9 9 0 0 1-9 9 10 10 0 0 1-4-.8L3 21l1.3-5A9 9 0 1 1 21 11.5Z',send:'M22 2 9 15M22 2 15 22 9 15 2 9Z',bookmark:'M6 3h12v18l-6-4-6 4Z',close:'M6 6l12 12M18 6 6 18',more:'M4 12h1m6 0h1m6 0h1',music:'M9 18V5l12-2v13M9 18a3 3 0 1 1-3-3h3m12 1a3 3 0 1 1-3-3h3',like:'M7 10v11H3V10Zm0 10h12l3-10h-8l1-5-2-2-6 7'};
 function glyph(name){const ns='http://www.w3.org/2000/svg',svg=document.createElementNS(ns,'svg'),p=document.createElementNS(ns,'path');svg.setAttribute('viewBox','0 0 24 24');svg.setAttribute('aria-hidden','true');svg.setAttribute('class','pm-glyph');p.setAttribute('d',glyphs[name]);p.setAttribute('fill','none');p.setAttribute('stroke','currentColor');p.setAttribute('stroke-width','1.7');p.setAttribute('stroke-linecap','round');p.setAttribute('stroke-linejoin','round');svg.append(p);return svg;}
 function render(focusNetwork=false){
  if(!info)return;
  const target=info.presentations?.[network];if(!target)return;
  const story=target.surface==='story',vertical=target.vertical,photo=target.surface==='photo_feed';
  phone.dataset.network=network;phone.dataset.vertical=String(vertical);phone.dataset.format=target.surface;phone.dataset.aspect=target.aspect;phone.replaceChildren();tabs.replaceChildren();
  for(const n of info.networks){const b=button(names[n],()=>{network=n;page=0;selectInCard(n);render(true);});b.setAttribute('aria-pressed',String(n===network));tabs.append(b);if(focusNetwork&&n===network)b.focus();}
  const caption=make('div','pm-caption',info.caption||'');
  const media=make('div','pm-media');
  try{const url=targetPreviewUrl((info.networkPages?.[network]||info.pages)[page],target.aspect);
   const n=make(info.mime==='video/mp4'?'video':'img');n.src=url.href;
   if(n.tagName==='VIDEO'){n.controls=true;n.playsInline=true;n.preload='metadata';}else n.alt=info.title+' · pieza '+(page+1);
   n.addEventListener('error',()=>{n.replaceWith(make('p','pm-media-error','No se puede cargar este archivo. Comprueba el recurso original.'));},{once:true});media.append(n);
  }catch{media.append(make('p','pm-media-error','Archivo no disponible.'));}
  if(vertical){
   const top=make('div','pm-vertical-top');
   if(story){const progress=make('div','pm-story-progress');for(let i=0;i<info.pages.length;i++){const segment=make('span',i<=page?'active':'');progress.append(segment);}progress.setAttribute('aria-hidden','true');top.append(progress);const header=make('div','pm-story-header');header.append(account(),glyph('more'),glyph('close'));top.append(header);}
   else{top.append(make('strong','',network==='tiktok'?'Siguiendo   |   Para ti':'Reels'),glyph('more'));}
   media.append(top);
   const context=make('div','pm-context');
   if(story){context.classList.add('pm-story-reply');context.append(make('span','pm-reply-field',network==='facebook'?'Responder…':'Enviar mensaje…'),glyph('heart'),glyph('send'));}
   else{context.append(account(),caption);if(network==='tiktok')context.append(make('small','pm-sound',photo?'♪ Música opcional':'♪ Audio del vídeo'));}
   media.append(context);
   if(!story){const overlay=make('div','pm-overlay');overlay.append(glyph('heart'),glyph('comment'),glyph('bookmark'),glyph('send'));if(network==='tiktok')overlay.append(glyph('music'));overlay.setAttribute('aria-hidden','true');media.append(overlay);}
   phone.append(media);
  }else{
   const top=make('div','pm-top');top.append(make('strong','',names[network]),glyph('more'));phone.append(top);
   const profile=account();profile.append(glyph('more'));phone.append(profile);
   if(network!=='instagram')phone.append(caption);
   phone.append(media);
   const actions=make('div','pm-actions');actions.setAttribute('aria-hidden','true');
   if(network==='instagram'){actions.append(glyph('heart'),glyph('comment'),glyph('send'),glyph('bookmark'));const copy=make('div','pm-feed-copy');copy.append(make('strong','',info.brand||'Marca'),caption);phone.append(actions,copy);}
   else{for(const [g,label] of [['like',network==='linkedin'?'Recomendar':'Me gusta'],['comment','Comentar'],['send',network==='linkedin'?'Enviar':'Compartir']]){const a=make('span');a.append(glyph(g),make('span','',label));actions.append(a);}phone.append(actions);}
  }
  if(info.pages.length>1){const nav=make('div','pm-pages');nav.append(button('‹',()=>changePage(-1)),make('span','',String(page+1)+' / '+info.pages.length),button('›',()=>changePage(1)));nav.firstChild.disabled=page===0;nav.lastChild.disabled=page===info.pages.length-1;nav.firstChild.setAttribute('aria-label','Página anterior');nav.lastChild.setAttribute('aria-label','Página siguiente');(photo?media:phone).append(nav);}
  note.textContent=target.label+' · '+(target.aspect==='original'?'proporción del archivo':target.aspect)+' · '+target.route+'. '+(info.concept?'Plantilla editable sin render final. ':'')+(info.total>info.pages.length?'Solo se muestran las páginas disponibles. ':'')+'Vista previa del formato seleccionado. Los recursos sin capas editables conservan su proporción hasta que se adapten en el editor. No se ha publicado nada.';
 }
 function changePage(delta){const next=Math.max(0,Math.min(info.pages.length-1,page+delta));if(next!==page){page=next;render();const buttons=phone.querySelectorAll('.pm-pages button');const target=buttons[delta<0?0:1];if(target&&!target.disabled)target.focus();else phone.querySelector('.pm-pages button:not(:disabled)')?.focus();}}
 document.addEventListener('click',e=>{const b=e.target.closest('[data-preview-open]');if(!b)return;activeCard=b.closest('[data-proposal-card]');const raw=activeCard?.querySelector('[data-preview-info]')?.dataset.previewInfo;if(!raw||!dlg.showModal)return;
  try{info=JSON.parse(raw);info.networks=info.networks.filter(n=>Object.hasOwn(names,n));if(!info.pages?.length||!info.networks.length)return;const editedCaption=activeCard.querySelector('[data-caption-edit]');if(editedCaption)info.caption=editedCaption.value;else if(selected(activeCard)?.dataset.captionSuggestion)info.caption=selected(activeCard).dataset.captionSuggestion;const chosen=selected(activeCard)?.value;network=info.networks.includes(chosen)?chosen:info.default;if(!info.presentations?.[network])return;const bid=brandId(activeCard);if(brands[bid])info.brand=brands[bid];if(window.StudioSocialPreview){const data=info;const edited=activeCard.querySelector('[data-caption-edit]');if(edited)data.caption=edited.value;const profiles={[data.kind]:Object.fromEntries(data.networks.map(n=>[n,{...data.presentations[n],network:n,name:names[n],captionLimit:n==='linkedin'?3000:2200}]))};const previewCard=activeCard;window.StudioSocialPreview.open({profiles,kind:data.kind,platform:network,onPlatform:n=>{activeCard=previewCard;selectInCard(n);},account:data.brand,accounts:socialAccounts[bid]||{},caption:data.caption,count:data.pages.length,index:Number(activeCard.dataset.slide)||0,concept:data.concept,total:data.total,personalize:{brands,accountsByBrand:socialAccounts,brand:brandId(activeCard),fixedBrand:activeCard.dataset.originBrand!=='0'?activeCard.dataset.originBrand:'',actions:[...activeCard.querySelectorAll('.landing-card-form button[name=op]')].map(b=>b.value),submit:(op,n,bid,caption)=>{const card=activeCard;const radio=[...card.querySelectorAll('[data-proposal-network]')].find(x=>x.value===n);if(radio){radio.checked=true;card.dataset.previewNetwork=n;}if(bid)applyBrand(card,bid);else updateCard(card);const field=card.querySelector('[data-caption-edit]');if(field)field.value=caption;const form=card.querySelector('.landing-card-form');const button=form?.querySelector('button[name=op][value="'+op+'"]');if(button)form.requestSubmit(button);}},renderMedia:(i,host,target)=>{const u=targetPreviewUrl((data.networkPages?.[target?.network]||data.pages)[i],target?.aspect);if(u.origin!==location.origin||!/^https?:$/.test(u.protocol)){host.textContent='Archivo no disponible';return;}const media=document.createElement(data.mime==='video/mp4'?'video':'img');media.src=u.href;if(media.tagName==='VIDEO'){media.controls=true;media.playsInline=true;media.preload='metadata';}else media.alt=data.title+' · pieza '+(i+1);media.addEventListener('error',()=>{media.replaceWith(make('p','pm-media-error','No se pudo renderizar el formato seleccionado.'));},{once:true});host.append(media);}});return;}page=0;trigger=b;render();if(!dlg.open)dlg.showModal();}catch{note.textContent='No se ha podido abrir la vista previa.';if(!dlg.open)dlg.showModal();}
 });
 dlg.addEventListener('keydown',e=>{if(!info||info.pages.length<2||e.target.closest('video,input,textarea,select'))return;if(e.key==='ArrowLeft'||e.key==='ArrowRight'){e.preventDefault();changePage(e.key==='ArrowLeft'?-1:1);}});
 dlg.querySelector('[data-pm-close]').onclick=()=>dlg.close();dlg.addEventListener('close',()=>{phone.replaceChildren();info=null;activeCard=null;trigger?.focus();trigger=null;});
 document.addEventListener('invalid',e=>{const field=e.target;if(field.name!=='brand'||!field.closest('.landing-card-form'))return;const card=field.closest('[data-proposal-card]');if(card)cardFeedback(card,'Selecciona la marca a la que quieres añadir esta propuesta.');},true);
 document.addEventListener('submit',e=>{const form=e.target;if(!form.matches('.landing-card-form'))return;const card=form.closest('[data-proposal-card]'),brand=form.querySelector('[name=brand]');if(brand&&!brand.value){e.preventDefault();brand.reportValidity();return;}if(form.dataset.submitting==='1'){e.preventDefault();return;}const picks=destinations(card);if(picks.length>1&&e.submitter?.value!=='edit'){form.action='proposal-multirede.php';}else if(picks.length>1&&e.submitter?.value==='edit'){cardFeedback(card,'Se abre el editor de '+names[selected(card).value]+'. Los demás destinos siguen seleccionados.');}form.dataset.submitting='1';form.setAttribute('aria-busy','true');if(card)cardFeedback(card,e.submitter?.value==='edit'?'Abriendo el editor…':(picks.length>1?'Preparando '+picks.length+' borradores adaptados… No se ha publicado nada.':'Preparando el borrador… No se ha publicado nada.'));});
 window.addEventListener('pageshow',()=>{for(const form of document.querySelectorAll('.landing-card-form')){delete form.dataset.submitting;form.removeAttribute('aria-busy');if(form.getAttribute('action')==='proposal-multirede.php')form.action=form.querySelector('[name=action]')?'assistant.php':'catalogue-prepare.php';const msg=form.closest('[data-proposal-card]')?.querySelector('[data-card-feedback]');if(msg&&/^(Abriendo el editor|Preparando el borrador)/.test(msg.textContent))msg.remove();}});
 const variantDialog=document.getElementById('proposal-variant-dialog');
 if(variantDialog){
  const form=variantDialog.querySelector('[data-variant-form]');let variantTrigger=null;
  document.addEventListener('click',e=>{
   const b=e.target.closest('[data-variant-open]');if(!b)return;
   const card=b.closest('[data-proposal-card]');if(!card||!variantDialog.showModal)return;
   let info;try{info=JSON.parse(card.querySelector('[data-preview-info]')?.dataset.previewInfo||'{}');}catch{return;}
   if(!info.title)return;
   form.elements.namedItem('start').value=card.dataset.format||'post';
   form.elements.namedItem('variant').value=String(info.title).slice(0,160);
   form.elements.namedItem('network').value=selected(card)?.value||info.default||'';
   const bid=brandId(card);form.elements.namedItem('brand').value=brands[bid]?bid:(Object.keys(brands).length===1?Object.keys(brands)[0]:'');
   variantDialog.querySelector('[data-variant-subject]').textContent=info.title;
   variantTrigger=b;variantDialog.showModal();
  });
  variantDialog.querySelector('[data-variant-close]').addEventListener('click',()=>variantDialog.close());
  variantDialog.addEventListener('close',()=>{variantTrigger?.focus({preventScroll:true});variantTrigger=null;});
  form.addEventListener('submit',()=>{setTimeout(()=>variantDialog.close(),0);});
 }
 const auto=document.querySelector('a[href="#auto-proposal-create"]'),details=document.getElementById('auto-proposal-create');if(auto&&details)auto.addEventListener('click',()=>{details.open=true;});
})();
// Accessible playback recovery for both the admin catalogue and the proposal gallery.
document.addEventListener('error',function(e){const video=e.target;if(!(video instanceof HTMLVideoElement)||!video.hasAttribute('data-catalogue-video'))return;if(video.nextElementSibling?.classList.contains('pm-media-error'))return;const note=document.createElement('p');note.className='pm-media-error';note.setAttribute('role','status');note.textContent='No se ha podido reproducir el vídeo. ';const retry=document.createElement('button');retry.type='button';retry.textContent='Reintentar';retry.addEventListener('click',()=>{note.remove();video.load();video.play().catch(()=>{});});note.append(retry);const link=document.createElement('a');link.href=video.currentSrc||video.src;link.textContent='Abrir vídeo';link.target='_blank';link.rel='noopener';note.append(' ',link);video.after(note);},true);

// Preserve the poster and controls until the user starts playback; only one card plays at once.
document.addEventListener('play',e=>{if(!(e.target instanceof HTMLVideoElement)||!e.target.hasAttribute('data-catalogue-video'))return;for(const v of document.querySelectorAll('video[data-catalogue-video]'))if(v!==e.target&&!v.paused)v.pause();},true);
document.addEventListener('playing',e=>{if(e.target instanceof HTMLVideoElement&&e.target.hasAttribute('data-catalogue-video')){const note=e.target.nextElementSibling;if(note?.classList.contains('pm-media-error'))note.remove();const feedback=e.target.closest('[data-proposal-card]')?.querySelector('[data-card-feedback]');if(feedback?.textContent.startsWith('No se ha podido cargar la vista previa'))feedback.remove();}},true);

// Keep preparation choices aligned with the server's native format matrix.
(function () {
  function sync(form) {
    const network = form.querySelector('select[name="platform"]');
    const format = form.querySelector('select[data-native-format]');
    if (!network || !format) return;
    for (const option of format.options) {
      const labels = JSON.parse(option.dataset.nativeLabels || '{}');
      option.dataset.genericLabel ||= option.textContent;
      const allowed = network.value === 'all' || Object.hasOwn(labels, network.value);
      option.disabled = !allowed;
      option.hidden = !allowed;
      option.textContent = labels[network.value] || option.dataset.genericLabel;
    }
    if (format.selectedOptions[0]?.disabled) {
      const first = Array.from(format.options).find(option => !option.disabled);
      if (first) format.value = first.value;
    }
  }
  function init() {
    document.querySelectorAll('form.proposal-topic-form').forEach(form => {
      sync(form);
      form.addEventListener('change', event => { if (event.target.name === 'platform') sync(form); });
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
