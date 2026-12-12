(()=>{
 const dlg=document.getElementById('proposal-mobile-dialog');if(!dlg)return;
 const phone=dlg.querySelector('.pm-phone'),tabs=dlg.querySelector('.pm-network-tabs'),note=dlg.querySelector('.pm-note');let info=null,network='',page=0,trigger=null,activeCard=null;
 const names={instagram:'Instagram',facebook:'Facebook',tiktok:'TikTok',linkedin:'LinkedIn'};
 const gallery=dlg.closest('main')?.querySelector('[data-gallery-connections]')||document.querySelector('[data-gallery-connections]');
 let connections=null,brands={};try{connections=JSON.parse(gallery?.dataset.galleryConnections||'null');brands=JSON.parse(gallery?.dataset.galleryBrands||'{}');}catch{}
 const selected=card=>card.querySelector('[data-proposal-network]:checked');
 const brandId=card=>String(card.querySelector('.landing-card-form [name=brand]')?.value??card.dataset.brand??'');
 function updateCard(card){
  const n=selected(card);if(!n)return;const bid=brandId(card),name=names[n.value];if(!name)return;
  card.querySelector('[data-destination-name]').textContent=name;
  card.querySelector('[data-destination-route]').textContent=n.dataset.route||'';
  const state=card.querySelector('[data-connection-state]');
  state.textContent=!bid||bid==='0'?'Elige una marca':connections===null?'Conexión sin verificar':connections[bid]?.[n.value]?'Autorización guardada':'Sin autorización guardada';
  state.title='Estado orientativo: no verifica permisos ni caducidad. Puedes editar y preparar sin conectar.';
  for(const link of card.querySelectorAll('[data-adapt-network]')){const u=new URL(link.href,location.href);if(u.origin!==location.origin)continue;u.searchParams.set('network',n.value);if(bid&&bid!=='0')u.searchParams.set('brand',bid);else u.searchParams.delete('brand');link.href=u.href;}
  for(const radio of card.querySelectorAll('[data-proposal-network]')){const label=radio.closest('label');if(label)label.title=names[radio.value]+' · '+radio.dataset.route+(bid&&bid!=='0'&&connections!==null?(connections[bid]?.[radio.value]?' · Autorización guardada':' · Sin autorización guardada'):'');}
 }
 document.querySelectorAll('[data-proposal-card]').forEach(updateCard);
 document.addEventListener('change',e=>{if(!e.target.matches('[data-proposal-network],.landing-card-form [name=brand]'))return;const card=e.target.closest('[data-proposal-card]');if(card)updateCard(card);});
 function selectInCard(n){if(!activeCard)return;const radio=Array.from(activeCard.querySelectorAll('[data-proposal-network]')).find(r=>r.value===n);if(radio){radio.checked=true;updateCard(activeCard);}}

 const make=(tag,cls,txt)=>{const n=document.createElement(tag);if(cls)n.className=cls;if(txt!==undefined)n.textContent=txt;return n;};
 function button(label,fn,cls=''){const b=make('button',cls,label);b.type='button';b.onclick=fn;return b;}
 function account(){const row=make('div','pm-account'),initial=make('span','pm-initial',String(info.brand||'M').slice(0,1).toUpperCase()),profile=make('div','pm-profile');profile.append(make('strong','',info.brand||'Marca de ejemplo'),make('small','',network==='linkedin'?'Página de empresa · Vista previa':network==='tiktok'?'Publicación de ejemplo':'Vista previa'));row.append(initial,profile);return row;}
 function render(focusNetwork=false){
  if(!info)return;
  const story=info.kind==='story',vertical=network==='tiktok'||(network==='instagram'&&['story','reel'].includes(info.kind))||(network==='facebook'&&story);
  phone.dataset.network=network;phone.dataset.vertical=String(vertical);phone.dataset.format=info.kind;phone.replaceChildren();tabs.replaceChildren();
  for(const n of info.networks){const b=button(names[n],()=>{network=n;page=0;selectInCard(n);render(true);});b.setAttribute('aria-pressed',String(n===network));tabs.append(b);if(focusNetwork&&n===network)b.focus();}
  const top=make('div','pm-top');top.append(make('strong','',vertical?(story?'Historia':network==='tiktok'?'Para ti':'Reels'):names[network]),make('span','','•••'));top.lastChild.setAttribute('aria-hidden','true');phone.append(top);
  const caption=make('div','pm-caption',info.caption||info.title||'Texto pendiente');
  if(!vertical){phone.append(account());if(network==='linkedin'||network==='facebook')phone.append(caption);}
  const media=make('div','pm-media');
  try{const url=new URL(info.pages[page],location.href);if(url.origin!==location.origin||!['http:','https:'].includes(url.protocol))throw Error();
   const n=make(info.mime==='video/mp4'?'video':'img');n.src=url.href;
   if(n.tagName==='VIDEO'){n.controls=true;n.playsInline=true;n.preload='metadata';}else n.alt=info.title+' · pieza '+(page+1);
   n.addEventListener('error',()=>{n.replaceWith(make('p','pm-media-error','No se puede cargar este archivo. Comprueba el recurso original.'));},{once:true});media.append(n);
  }catch{media.append(make('p','pm-media-error','Archivo no disponible.'));}
  if(vertical){
   const context=make('div','pm-context');context.append(account());
   if(!story)context.append(caption);
   media.append(context);
   if(!story){const overlay=make('div','pm-overlay');overlay.append(make('span','','♡'),make('span','','◯'),make('span','','↗'));overlay.setAttribute('aria-hidden','true');media.append(overlay);}
   else{const progress=make('div','pm-story-progress');progress.setAttribute('aria-hidden','true');media.append(progress);}
  }
  phone.append(media);
  if(info.pages.length>1){const nav=make('div','pm-pages');nav.append(button('‹',()=>changePage(-1)),make('span','',String(page+1)+' / '+info.pages.length),button('›',()=>changePage(1)));nav.firstChild.disabled=page===0;nav.lastChild.disabled=page===info.pages.length-1;nav.firstChild.setAttribute('aria-label','Página anterior');nav.lastChild.setAttribute('aria-label','Página siguiente');phone.append(nav);}
  if(!vertical){const actions=make('div','pm-actions',network==='linkedin'?'Recomendar · Comentar · Compartir':network==='facebook'?'Me gusta · Comentar · Compartir':'♡     ◯     ↗');actions.setAttribute('aria-hidden','true');phone.append(actions);if(network==='instagram')phone.append(caption);}
  if(vertical&&story)phone.append(caption);
  note.textContent=(info.concept?'Plantilla editable sin render final. ':'')+(info.total>info.pages.length?'Solo se muestran las páginas disponibles. ':'')+'Simulación aproximada: muestra el archivo y texto actuales, sin publicar ni inventar interacciones. Revisa la versión adaptada antes de publicar.';
 }
 function changePage(delta){const next=Math.max(0,Math.min(info.pages.length-1,page+delta));if(next!==page){page=next;render();const buttons=phone.querySelectorAll('.pm-pages button');const target=buttons[delta<0?0:1];if(target&&!target.disabled)target.focus();else phone.querySelector('.pm-pages button:not(:disabled)')?.focus();}}
 document.addEventListener('click',e=>{const b=e.target.closest('[data-preview-open]');if(!b)return;activeCard=b.closest('[data-proposal-card]');const raw=activeCard?.querySelector('[data-preview-info]')?.dataset.previewInfo;if(!raw||!dlg.showModal)return;
  try{info=JSON.parse(raw);info.networks=info.networks.filter(n=>Object.hasOwn(names,n));if(!info.pages?.length||!info.networks.length)return;const chosen=selected(activeCard)?.value;network=info.networks.includes(chosen)?chosen:info.default;const bid=brandId(activeCard);if(brands[bid])info.brand=brands[bid];page=0;trigger=b;render();if(!dlg.open)dlg.showModal();}catch{note.textContent='No se ha podido abrir la vista previa.';if(!dlg.open)dlg.showModal();}
 });
 dlg.addEventListener('keydown',e=>{if(!info||info.pages.length<2||e.target.closest('video,input,textarea,select'))return;if(e.key==='ArrowLeft'||e.key==='ArrowRight'){e.preventDefault();changePage(e.key==='ArrowLeft'?-1:1);}});
 dlg.querySelector('[data-pm-close]').onclick=()=>dlg.close();dlg.addEventListener('close',()=>{phone.replaceChildren();info=null;activeCard=null;trigger?.focus();trigger=null;});
 const auto=document.querySelector('a[href="#auto-proposal-create"]'),details=document.getElementById('auto-proposal-create');if(auto&&details)auto.addEventListener('click',()=>{details.open=true;});
})();