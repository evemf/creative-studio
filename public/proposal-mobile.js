(()=>{
 const dlg=document.getElementById('proposal-mobile-dialog');if(!dlg||!dlg.showModal)return;
 const phone=dlg.querySelector('.pm-phone'),tabs=dlg.querySelector('.pm-network-tabs'),note=dlg.querySelector('.pm-note');let info=null,network='',page=0;
 const names={instagram:'Instagram',facebook:'Facebook',tiktok:'TikTok',linkedin:'LinkedIn'};
 const make=(tag,cls,txt)=>{const n=document.createElement(tag);if(cls)n.className=cls;if(txt!==undefined)n.textContent=txt;return n;};
 function button(label,fn,cls=''){const b=make('button',cls,label);b.type='button';b.onclick=fn;return b;}
 function render(){if(!info)return;const vertical=network==='tiktok'||(network==='instagram'&&['story','reel'].includes(info.kind))||(network==='facebook'&&info.kind==='story');phone.dataset.network=network;phone.dataset.vertical=String(vertical);phone.replaceChildren();tabs.replaceChildren();
 for(const n of info.networks){const b=button(names[n]||n,()=>{network=n;page=0;render();});b.setAttribute('aria-pressed',String(n===network));tabs.append(b);}
 const top=make('div','pm-top');top.append(make('strong','',names[network]),make('span','','•••'));phone.append(top);
 const account=make('div','pm-account'),initial=make('span','pm-initial',String(info.brand||'M').slice(0,1).toUpperCase()),profile=make('div','pm-profile');profile.append(make('strong','',info.brand),make('small','',network==='linkedin'?'Página de empresa · Ahora':network==='tiktok'?'Contenido de ejemplo':'Ahora · Publicación'));account.append(initial,profile);phone.append(account);
 const caption=make('div','pm-caption',info.caption||info.title||'Texto pendiente');if(network==='linkedin'||network==='facebook')phone.append(caption);
 const media=make('div','pm-media'),url=new URL(info.pages[page],location.href);
 if(url.origin===location.origin){const n=make(info.mime==='video/mp4'?'video':'img');n.src=url.href;if(n.tagName==='VIDEO'){n.controls=true;n.playsInline=true;n.preload='metadata';}else n.alt=info.title+' · pieza '+(page+1);media.append(n);}
 if(vertical){const overlay=make('div','pm-overlay');overlay.append(make('span','','♡'),make('span','','▢'),make('span','','↗'));overlay.setAttribute('aria-hidden','true');media.append(overlay);}
 phone.append(media);
 if(info.pages.length>1){const nav=make('div','pm-pages');nav.append(button('‹',()=>{page=Math.max(0,page-1);render();}),make('span','',String(page+1)+' / '+info.pages.length),button('›',()=>{page=Math.min(info.pages.length-1,page+1);render();}));nav.firstChild.disabled=page===0;nav.lastChild.disabled=page===info.pages.length-1;nav.firstChild.setAttribute('aria-label','Página anterior');nav.lastChild.setAttribute('aria-label','Página siguiente');phone.append(nav);}
 if(!vertical){const actions=make('div','pm-actions',network==='linkedin'?'Recomendar · Comentar · Compartir':network==='facebook'?'Me gusta · Comentar · Compartir':'♡     ◯     ↗');actions.setAttribute('aria-hidden','true');phone.append(actions);}
 if(network!=='linkedin'&&network!=='facebook')phone.append(caption);if(vertical&&network==='facebook')phone.append(caption);
 note.textContent=(info.concept?'Plantilla editable sin render final. ':'')+(info.total>info.pages.length?'Solo se muestra la vista disponible de esta secuencia. ':'')+'Vista aproximada del material actual. El encuadre y el texto definitivos se adaptan y revisan antes de publicar.';
 }
 document.addEventListener('click',e=>{const b=e.target.closest('[data-preview-network]');if(!b)return;const raw=b.closest('.landing-card')?.querySelector('[data-preview-info]')?.dataset.previewInfo;if(!raw)return;try{info=JSON.parse(raw);if(!info.pages?.length||!info.networks?.length)return;network=info.networks.includes(b.dataset.previewNetwork)?b.dataset.previewNetwork:info.networks[0];page=0;render();dlg.showModal();}catch{}});
 dlg.querySelector('[data-pm-close]').onclick=()=>dlg.close();dlg.addEventListener('close',()=>phone.replaceChildren());
})();