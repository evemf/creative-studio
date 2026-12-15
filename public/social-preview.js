(function(global){'use strict';
function compatible(profiles,kind){return Object.keys(profiles?.[kind]||{});}
function resolve(profiles,kind,platform){const choices=compatible(profiles,kind);return choices.includes(platform)?platform:choices[0]||null;}
const names={post:'Post',carousel:'Carrusel / multiimagen',story:'Story',reel:'Vídeo / reel'};
function open(opts){
 const {profiles,kind}=opts;const opener=document.activeElement;let platform=resolve(profiles,kind,opts.platform);if(!platform)return;
 document.querySelector('.ssp-dialog[open]')?.close();
 const node=(tag,cls,text)=>{const e=document.createElement(tag);if(cls)e.className=cls;if(text!==undefined)e.textContent=text;return e;};
 const button=(label,fn)=>{const b=node('button','ssp-button',label);b.type='button';b.addEventListener('click',fn);return b;};
 const dlg=node('dialog','ssp-dialog');dlg.setAttribute('aria-label','Vista previa en redes sociales');
 const toolbar=node('div','ssp-toolbar'), title=node('strong','','Vista en redes'), select=node('select');select.setAttribute('aria-label','Red social');
 for(const k of compatible(profiles,kind)){const o=node('option','',profiles[kind][k].name);o.value=k;select.append(o);}select.value=platform;
 const device=node('select');device.setAttribute('aria-label','Dispositivo');for(const [v,l] of [['mobile','Móvil'],['desktop','Escritorio']]){const o=node('option','',l);o.value=v;device.append(o);}
 const theme=button('Modo oscuro',()=>{const on=dlg.classList.toggle('ssp-dark');theme.textContent=on?'Modo claro':'Modo oscuro';});
 const safe=button('Zonas seguras',()=>{const on=dlg.classList.toggle('ssp-show-safe');safe.setAttribute('aria-pressed',String(on));});safe.setAttribute('aria-pressed','false');
 toolbar.append(title,select,device,theme,safe,button('Cerrar',()=>dlg.close()));
 const stage=node('div','ssp-stage'), phone=node('article','ssp-phone'), top=node('div','ssp-top'), account=node('div','ssp-account'), media=node('div','ssp-media'), content=node('div','ssp-content'), overlay=node('div','ssp-overlay'), guides=node('div','ssp-guides'), actions=node('div','ssp-actions'), copy=node('div','ssp-copy'), nav=node('div','ssp-nav'), note=node('p','ssp-note'), paging=node('div','ssp-paging');
 const count=Math.max(0,Number(opts.count)||0);let index=Math.max(0,Math.min(count-1,Number(opts.index)||0));
 const position=node('span');position.setAttribute('aria-live','polite');const prev=button('‹',()=>show(index-1)),next=button('›',()=>show(index+1));prev.setAttribute('aria-label','Pieza anterior');next.setAttribute('aria-label','Pieza siguiente');paging.append(prev,position,next);paging.hidden=count<2;
 const avatar=node('span','ssp-avatar',(opts.account||'M').slice(0,1).toUpperCase());if(opts.avatar){const u=new URL(opts.avatar,location.href);if(u.origin===location.origin&&u.protocol.match(/^https?:$/)){const img=node('img');img.src=u.href;img.alt='';avatar.replaceChildren(img);}}
 account.append(avatar,node('strong','',opts.account||'Tu marca'),node('span','ssp-more','···'));
 media.append(content,overlay,guides);phone.append(top,account,media,paging,actions,copy,nav);stage.append(phone);dlg.append(toolbar,stage,note);
 let transportFrame=0;
 if(opts.transport){const bar=node('div','ssp-transport'),toggle=button('Reproducir',()=>opts.transport.toggle()),seek=node('input'),clock=node('span');seek.type='range';seek.min='0';seek.max='1000';seek.value='0';seek.setAttribute('aria-label','Posición del vídeo');seek.addEventListener('input',()=>opts.transport.seek(Number(seek.value)/1000));bar.append(toggle,seek,clock);phone.insertBefore(bar,paging);
 const timeLabel=x=>Math.floor(x/60)+':'+String(Math.floor(x%60)).padStart(2,'0');
 const tick=()=>{if(!dlg.open)return;const st=opts.transport.state();toggle.textContent=st.playing?'Pausar':'Reproducir';seek.value=st.duration?Math.round(st.time/st.duration*1000):0;clock.textContent=timeLabel(st.time)+' / '+timeLabel(st.duration);transportFrame=requestAnimationFrame(tick);};requestAnimationFrame(tick);}

 function show(i){content.querySelectorAll('video').forEach(v=>v.pause());index=Math.max(0,Math.min(count-1,i));content.replaceChildren();if(count){try{opts.renderMedia(index,content,profiles[kind][platform]);}catch{content.append(node('p','','No se pudo cargar el recurso.'));}}else content.append(node('p','','Sin contenido multimedia'));position.textContent=count?(index+1)+' / '+count:'';prev.disabled=index===0;next.disabled=index>=count-1;}
 function layout(){const p=profiles[kind][platform];phone.dataset.network=platform;phone.dataset.surface=p.surface;phone.dataset.vertical=String(p.vertical);phone.dataset.aspect=p.aspect;top.textContent=p.name+' · '+p.label;const immersive=['story','short_video','reel','photo_feed'].includes(p.surface);overlay.textContent=p.surface==='story'?'Responder     ♡':immersive?'♡   ◇   ↗':'';actions.textContent=platform==='linkedin'?'Recomendar     Comentar     Compartir':platform==='facebook'?'Me gusta     Comentar     Compartir':'♡     ◇     ↗     ▱';copy.replaceChildren(node('strong','',opts.account||'Tu marca'),node('p','',opts.caption||''));nav.textContent=platform==='tiktok'?'Inicio     Amigos     +     Perfil':platform==='linkedin'?'Inicio     Mi red     Publicar     Empleo':'Inicio     Buscar     +     Perfil';note.textContent=names[kind]+' · '+p.route+(opts.concept?' · Plantilla sin render final':'')+(opts.total>count?' · Solo piezas disponibles':'')+' · Vista orientativa del destino seleccionado; los archivos sin capas editables pueden necesitar adaptación.'+(Array.from(opts.caption||'').length>p.captionLimit?' El texto supera el límite configurado para esta red.':'');}
 select.addEventListener('change',()=>{platform=select.value;layout();if(!opts.transport)show(index);});device.addEventListener('change',()=>{stage.classList.toggle('ssp-desktop',device.value==='desktop');});dlg.addEventListener('close',()=>{content.querySelectorAll('video').forEach(v=>v.pause());cancelAnimationFrame(transportFrame);opts.onClose?.();dlg.remove();opener?.focus();});document.body.append(dlg);layout();show(index);dlg.showModal();return dlg;
}
global.StudioSocialPreview={open,compatible,resolve};
})(typeof window==='undefined'?globalThis:window);
