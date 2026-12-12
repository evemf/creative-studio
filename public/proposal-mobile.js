(()=>{
 const dlg=document.getElementById('proposal-mobile-dialog');if(!dlg||!dlg.showModal)return;
 const phone=dlg.querySelector('.pm-phone'),tabs=dlg.querySelector('.pm-network-tabs'),note=dlg.querySelector('.pm-note');let info=null,network='',page=0,trigger=null;
 const names={instagram:'Instagram',facebook:'Facebook',tiktok:'TikTok',linkedin:'LinkedIn'};
 const make=(tag,cls,txt)=>{const n=document.createElement(tag);if(cls)n.className=cls;if(txt!==undefined)n.textContent=txt;return n;};
 function button(label,fn,cls=''){const b=make('button',cls,label);b.type='button';b.onclick=fn;return b;}
 function account(){const row=make('div','pm-account'),initial=make('span','pm-initial',String(info.brand||'M').slice(0,1).toUpperCase()),profile=make('div','pm-profile');profile.append(make('strong','',info.brand||'Marca de ejemplo'),make('small','',network==='linkedin'?'Página de empresa · Vista previa':network==='tiktok'?'Publicación de ejemplo':'Vista previa'));row.append(initial,profile);return row;}
 function render(focusNetwork=false){
  if(!info)return;
  const story=info.kind==='story',vertical=network==='tiktok'||(network==='instagram'&&['story','reel'].includes(info.kind))||(network==='facebook'&&story);
  phone.dataset.network=network;phone.dataset.vertical=String(vertical);phone.dataset.format=info.kind;phone.replaceChildren();tabs.replaceChildren();
  for(const n of info.networks){const b=button(names[n],()=>{network=n;page=0;render(true);});b.setAttribute('aria-pressed',String(n===network));tabs.append(b);if(focusNetwork&&n===network)b.focus();}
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
 document.addEventListener('click',e=>{const b=e.target.closest('[data-preview-network]');if(!b)return;const raw=b.closest('.landing-card')?.querySelector('[data-preview-info]')?.dataset.previewInfo;if(!raw)return;
  try{info=JSON.parse(raw);info.networks=info.networks.filter(n=>Object.hasOwn(names,n));if(!info.pages?.length||!info.networks.length)return;network=info.networks.includes(b.dataset.previewNetwork)?b.dataset.previewNetwork:info.networks[0];page=0;trigger=b;render();if(!dlg.open)dlg.showModal();}catch{note.textContent='No se ha podido abrir la vista previa.';if(!dlg.open)dlg.showModal();}
 });
 dlg.addEventListener('keydown',e=>{if(!info||info.pages.length<2||e.target.closest('video,input,textarea,select'))return;if(e.key==='ArrowLeft'||e.key==='ArrowRight'){e.preventDefault();changePage(e.key==='ArrowLeft'?-1:1);}});
 dlg.querySelector('[data-pm-close]').onclick=()=>dlg.close();dlg.addEventListener('close',()=>{phone.replaceChildren();info=null;trigger?.focus();trigger=null;});
 const auto=document.querySelector('a[href="#auto-proposal-create"]'),details=document.getElementById('auto-proposal-create');if(auto&&details)auto.addEventListener('click',()=>{details.open=true;});
})();