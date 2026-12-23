(function(global){'use strict';
/* How a piece looks inside each network. The interface is drawn here, over the artwork: it never touches the document
   or the exported file. No likes, views or comments are shown, because an unpublished piece has none. */
function compatible(profiles,kind){return Object.keys(profiles?.[kind]||{});}
function resolve(profiles,kind,platform){const choices=compatible(profiles,kind);return choices.includes(platform)?platform:choices[0]||null;}
const names={post:'Post',carousel:'Carrusel / multiimagen',story:'Story',reel:'Vídeo / reel'};
const IMMERSIVE=['story','short_video','reel','photo_feed'];
// Characters shown before the app folds the caption. Approximate: the apps fold by lines.
const FOLD={instagram:125,facebook:220,linkedin:210,tiktok:90};
const PATHS={
 heart:'M12 20.5S3.5 15.6 3.5 9.3A4.6 4.6 0 0 1 12 6.8a4.6 4.6 0 0 1 8.5 2.5c0 6.3-8.5 11.2-8.5 11.2Z',
 comment:'M20.5 12a8.5 8.5 0 1 0-3.6 6.9l3.4 1-1-3.3a8.4 8.4 0 0 0 1.2-4.6Z',
 bubble:'M4 5.5h16v11h-9l-4.5 3.5v-3.5H4Z',
 send:'M21 3.5 10.5 14M21 3.5l-6.6 17-3.9-6.5L4 10.1Z',
 share:'M13.5 5.5 21 12l-7.5 6.5v-4C8 14.5 5 16.5 3 19.5c.5-5.5 4-10 10.5-10.5Z',
 save:'M6 3.5h12v17l-6-4.8-6 4.8Z',
 repost:'M7 7.5h9.5a2 2 0 0 1 2 2v5M4.5 10 7 7.5 4.5 5M17 16.5H7.5a2 2 0 0 1-2-2v-5M19.5 14 17 16.5l2.5 2.5',
 like:'M7 10.5v9H3.5v-9ZM7 10.5l4-7c1.7 0 2.5 1.2 2.2 2.8l-.7 3.2h5.7a2 2 0 0 1 2 2.4l-1.3 6a2 2 0 0 1-2 1.6H7',
 more:'M5 12h.01M12 12h.01M19 12h.01',close:'M5 5l14 14M19 5 5 19',music:'M9 18V5l10-2v13M9 18a2.5 2.5 0 1 1-5 0 2.5 2.5 0 0 1 5 0ZM19 16a2.5 2.5 0 1 1-5 0 2.5 2.5 0 0 1 5 0Z',
 globe:'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18ZM3 12h18M12 3c3 2.5 3.8 5.5 3.8 9S15 18.5 12 21c-3-2.5-3.8-5.5-3.8-9S9 5.5 12 3Z',
 home:'M4 11 12 4l8 7v9h-5.5v-6h-5v6H4Z',search:'M10.5 4a6.5 6.5 0 1 0 0 13 6.5 6.5 0 0 0 0-13ZM15.5 15.5 21 21',plus:'M12 5v14M5 12h14',person:'M12 4a4 4 0 1 0 0 8 4 4 0 0 0 0-8ZM4 20.5c1-4 4-6 8-6s7 2 8 6',grid:'M4 4h16v16H4ZM9.3 4v16M14.7 4v16M4 9.3h16M4 14.7h16',film:'M4 4h16v16H4ZM4 9h16M9 4l2.5 5M14 4l2.5 5M10.5 12v5l4-2.5Z',play:'M7 4.5v15l12.5-7.5Z',stack:'M8 8h12v12H8ZM4 16V4h12',
};
const SVG='http://www.w3.org/2000/svg';
function icon(name,filled){const s=document.createElementNS(SVG,'svg'),p=document.createElementNS(SVG,'path');s.setAttribute('viewBox','0 0 24 24');s.setAttribute('aria-hidden','true');s.setAttribute('class','ssp-icon ssp-icon-'+name+(filled?' ssp-filled':''));p.setAttribute('d',PATHS[name]);s.append(p);return s;}
function handle(name){return (name||'tu marca').normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase().replace(/^@/,'').replace(/[^a-z0-9._]+/g,'').slice(0,30)||'tumarca';}

function open(opts){
 const {profiles,kind}=opts;const opener=document.activeElement;let platform=resolve(profiles,kind,opts.platform);if(!platform)return;
 for(const prior of document.querySelectorAll('.ssp-dialog')){if(prior.open)prior.close();prior.remove();}
 const node=(tag,cls,...kids)=>{const e=document.createElement(tag);if(cls)e.className=cls;for(const k of kids)if(k!==undefined&&k!==null)e.append(k);return e;};
 const button=(label,fn)=>{const b=node('button','ssp-button',label);b.type='button';b.addEventListener('click',fn);return b;};
 const dlg=node('dialog','ssp-dialog');dlg.setAttribute('aria-label','Vista previa en redes sociales');
 const toolbar=node('div','ssp-toolbar'),title=node('strong','','Vista en redes'),select=node('select');select.setAttribute('aria-label','Red social');select.hidden=true;
 const networks=node('div','ssp-networks');networks.setAttribute('role','group');networks.setAttribute('aria-label','Red social');
 for(const n of compatible(profiles,kind)){const o=node('option','',profiles[kind][n].name);o.value=n;select.append(o);const b=button(profiles[kind][n].name,()=>{select.value=n;select.dispatchEvent(new Event('change'));});b.dataset.network=n;networks.append(b);}
 select.value=platform;
 const device=node('select');device.setAttribute('aria-label','Dispositivo');for(const [v,l] of [['mobile','Móvil'],['desktop','Escritorio'],['grid','Perfil · cuadrícula']]){const o=node('option','',l);o.value=v;device.append(o);}
 const theme=button('Modo oscuro',()=>{const on=dlg.classList.toggle('ssp-dark');theme.textContent=on?'Modo claro':'Modo oscuro';});
 const safe=button('Zonas seguras',()=>{const on=dlg.classList.toggle('ssp-show-safe');safe.setAttribute('aria-pressed',String(on));});safe.setAttribute('aria-pressed','false');
 const close=button('Cerrar',()=>dlg.close());close.classList.add('ssp-close');
 toolbar.append(title,networks,select,device,theme,safe,close);

 const stage=node('div','ssp-stage'),phone=node('article','ssp-phone'),top=node('div','ssp-top'),account=node('div','ssp-account'),media=node('div','ssp-media'),content=node('div','ssp-content'),overlay=node('div','ssp-overlay'),guides=node('div','ssp-guides'),dots=node('div','ssp-dots'),actions=node('div','ssp-actions'),copy=node('div','ssp-copy'),nav=node('div','ssp-nav'),note=node('p','ssp-note'),paging=node('div','ssp-paging');
 for(const e of [top,overlay,dots,actions,nav])e.setAttribute('aria-hidden','true');
 const count=Math.max(0,Number(opts.count)||0);let index=Math.max(0,Math.min(count-1,Number(opts.index)||0)),expanded=false;
 const position=node('span');position.setAttribute('aria-live','polite');const prev=button('‹',()=>show(index-1)),next=button('›',()=>show(index+1));prev.setAttribute('aria-label','Pieza anterior');next.setAttribute('aria-label','Pieza siguiente');paging.append(prev,position,next);paging.hidden=count<2;
 let avatarUrl=null;if(opts.avatar){const u=new URL(opts.avatar,location.href);if(u.origin===location.origin&&/^https?:$/.test(u.protocol))avatarUrl=u.href;}
 function avatar(){const a=node('span','ssp-avatar',(opts.account||'M').replace(/^@/,'').slice(0,1).toUpperCase());if(avatarUrl){const img=node('img');img.src=avatarUrl;img.alt='';a.replaceChildren(img);}return a;}
 const progress=node('div','ssp-story-progress');progress.setAttribute('aria-hidden','true');
 media.append(content,overlay,guides,progress);phone.append(top,account,media,paging,dots,actions,copy,nav);
 const grid=node('div','ssp-grid');stage.append(phone,grid);const work=node('div','ssp-workspace');work.append(stage);

 if(opts.personalize){const panel=node('aside','ssp-personalize',node('strong','','Personalizar publicación'));
  const brand=node('select');brand.setAttribute('aria-label','Marca');for(const [id,name] of Object.entries(opts.personalize.brands||{})){const o=node('option','',name);o.value=id;brand.append(o);}if(!brand.options.length){const o=node('option','','Sin marca configurada');o.value='';brand.append(o);}brand.value=opts.personalize.brand||brand.options[0]?.value||'';
  panel.append(node('label','','Marca',brand));
  const caption=node('textarea');caption.rows=5;caption.value=opts.caption||'';caption.setAttribute('aria-label','Texto de publicación');panel.append(node('label','','Texto de publicación',caption));
  brand.addEventListener('change',()=>{opts.account=brand.selectedOptions[0]?.textContent||'Marca de ejemplo';avatarUrl=null;layout();});
  caption.addEventListener('input',()=>{opts.caption=caption.value;layout();});
  for(const [op,label] of [['edit','Personalizar diseño'],['publish','Crear borrador'],['schedule','Programar']]){if(!opts.personalize.actions.includes(op))continue;const b=button(label,()=>opts.personalize.submit(op,platform,brand.value,caption.value));b.classList.toggle('ssp-primary',op==='edit');panel.append(b);}
  work.append(panel);}
 dlg.append(toolbar,work,note);

 let transportFrame=0;
 if(opts.transport){const bar=node('div','ssp-transport'),toggle=button('Reproducir',()=>opts.transport.toggle()),seek=node('input'),clock=node('span');seek.type='range';seek.min='0';seek.max='1000';seek.value='0';seek.setAttribute('aria-label','Posición del vídeo');seek.addEventListener('input',()=>opts.transport.seek(Number(seek.value)/1000));bar.append(toggle,seek,clock);phone.insertBefore(bar,paging);
  const timeLabel=x=>Math.floor(x/60)+':'+String(Math.floor(x%60)).padStart(2,'0');
  const tick=()=>{if(!dlg.open)return;const st=opts.transport.state();toggle.textContent=st.playing?'Pausar':'Reproducir';seek.value=st.duration?Math.round(st.time/st.duration*1000):0;clock.textContent=timeLabel(st.time)+' / '+timeLabel(st.duration);transportFrame=requestAnimationFrame(tick);};requestAnimationFrame(tick);}

 function targetProfile(){const p=profiles[kind][platform];const original=opts.sourceAspect;const aspect=p.surface==='feed'&&['1:1','4:5'].includes(original)?original:p.surface==='feed_video'&&['1:1','4:5','9:16','16:9','1.91:1'].includes(original)?original:p.aspect;return {...p,aspect,network:platform};}
 const immersive=()=>IMMERSIVE.includes(targetProfile().surface);
 const collage=()=>targetProfile().surface==='multi_image'&&count>1;
 function place(i,host){try{opts.renderMedia(i,host,targetProfile());}catch{host.replaceChildren(node('p','ssp-media-error','No se pudo cargar el recurso.'));}}
 function video(vid){
  vid.playsInline=true;vid.controls=!immersive();vid.addEventListener('error',()=>content.replaceChildren(node('p','ssp-media-error','No se puede reproducir este vídeo.')),{once:true});
  if(!immersive())return;
  // Inside a full-screen app the player has no control bar: tap to play, thin progress line.
  const play=node('button','ssp-play',icon('play',true)),line=node('span','ssp-progress');play.type='button';play.setAttribute('aria-label','Reproducir vídeo');
  play.addEventListener('click',()=>vid.paused?vid.play().catch(()=>{}):vid.pause());
  const sync=()=>{play.classList.toggle('ssp-playing',!vid.paused);play.setAttribute('aria-label',vid.paused?'Reproducir vídeo':'Pausar vídeo');};vid.addEventListener('play',sync);vid.addEventListener('pause',sync);
  vid.addEventListener('timeupdate',()=>line.style.setProperty('--at',(vid.duration?vid.currentTime/vid.duration*100:0)+'%'));content.append(play,line);
 }
 function show(i){
  content.querySelectorAll('video').forEach(v=>v.pause());index=Math.max(0,Math.min(count-1,i));content.replaceChildren();content.classList.toggle('ssp-collage',collage());
  if(!count)content.append(node('p','ssp-media-error','Sin contenido multimedia'));
  else if(collage()){
   // Facebook and LinkedIn publish several images as one mosaic, not as a swipeable carousel.
   const shown=Math.min(count,platform==='linkedin'?4:5);content.dataset.tiles=String(shown);
   for(let k=0;k<shown;k++){const tile=node('div','ssp-tile');place(k,tile);if(k===shown-1&&count>shown)tile.append(node('span','ssp-more-tiles','+'+(count-shown+1)));content.append(tile);}
  }else{place(index,content);const vid=content.querySelector('video');if(vid)video(vid);}
  position.textContent=count?(index+1)+' / '+count:'';prev.disabled=index===0;next.disabled=index>=count-1;paging.hidden=count<2||collage();
  progress.replaceChildren();if(kind==='story')for(let k=0;k<Math.min(count,20);k++){const s=node('span');s.dataset.seen=String(k<=index);progress.append(s);}
  dots.replaceChildren();dots.hidden=count<2||collage()||kind==='story';for(let k=0;k<Math.min(count,20);k++){const s=node('i');s.dataset.on=String(k===index);dots.append(s);}
  const badge=overlay.querySelector('.ssp-counter');if(badge)badge.textContent=(index+1)+'/'+count;
 }
 function caption(){
  const text=opts.caption||'',chars=Array.from(text),limit=FOLD[platform]||125,lines=text.split('\n');
  // The fold also happens on the third line break, whatever the length.
  let cut=Math.min(limit,lines.length>3?Array.from(lines.slice(0,3).join('\n')).length:Infinity);const folded=!expanded&&chars.length>cut;
  const p=node('p','');const body=folded?chars.slice(0,cut).join('').replace(/\s+\S*$/,''):text;
  if(platform==='instagram'||immersive())p.append(node('strong','',immersive()?'':handle(opts.account)+' '));
  for(const part of body.split(/([#@][\p{L}\p{N}_.]+)/u))p.append(/^[#@]/.test(part)?node('span','ssp-tag',part):part);
  if(folded||expanded){const more=node('button','ssp-fold',expanded?' menos':platform==='facebook'?'… Ver más':'… más');more.type='button';more.addEventListener('click',()=>{expanded=!expanded;layout();});p.append(more);}
  return p;
 }
 function layout(){
  const p=targetProfile(),full=immersive(),h=handle(opts.account),shown=opts.account||'Tu marca';
  for(const b of networks.children)b.setAttribute('aria-pressed',String(b.dataset.network===platform));
  Object.assign(phone.dataset,{network:platform,surface:p.surface,vertical:String(p.vertical),aspect:p.aspect,immersive:String(full)});
  overlay.replaceChildren();actions.replaceChildren();copy.replaceChildren();nav.replaceChildren();top.replaceChildren();guides.replaceChildren();
  const who=node('div','ssp-who',node('strong','',platform==='instagram'||platform==='tiktok'?h:shown));
  if(!full&&platform!=='instagram')who.append(node('small','','Ahora · ',icon('globe')));
  if(p.surface==='story')who.append(node('small','','ahora'));
  account.replaceChildren(avatar(),who,node('span','ssp-more',icon('more')));if(p.surface==='story')account.append(node('span','ssp-x',icon('close')));
  const item=(name,label)=>node('span','ssp-act',icon(name),label);
  if(p.surface==='story')overlay.append(node('div','ssp-reply',node('span','ssp-pill','Enviar mensaje'),icon('heart'),icon('send')));
  else if(full){
   const tt=platform==='tiktok';if(tt)top.append(node('span','','Siguiendo'),node('b','','Para ti'));else top.append(node('b','',platform==='facebook'?'Reels':'Reels'));
   const rail=node('div','ssp-rail');if(tt)rail.append(avatar());rail.append(...(tt?['heart','bubble','save','share']:platform==='facebook'?['like','bubble','share']:['heart','comment','repost','send','more']).map(n=>icon(n,tt)));if(tt)rail.append(node('span','ssp-disc',icon('music')));
   const meta=node('div','ssp-meta');if(!tt)meta.append(node('div','ssp-by',avatar(),node('strong','',h)));else meta.append(node('strong','','@'+h));
   const text=caption();meta.append(text);if(kind==='reel')meta.append(node('span','ssp-sound',icon('music'),'Sonido original · '+h));
   overlay.append(rail,meta);
  }else if(platform==='instagram'){
   if(count>1)overlay.append(node('span','ssp-counter',(index+1)+'/'+count));
   actions.append(icon('heart'),icon('comment'),icon('repost'),icon('send'),icon('save'));copy.append(caption());
   nav.append(icon('home',true),icon('search'),icon('plus'),icon('film'),icon('person'));
  }else{
   copy.append(caption());actions.append(...(platform==='linkedin'?[item('like','Recomendar'),item('bubble','Comentar'),item('repost','Compartir'),item('send','Enviar')]:[item('like','Me gusta'),item('bubble','Comentar'),item('share','Compartir')]));
  }
  if(!full&&platform!=='instagram')phone.insertBefore(copy,media);else phone.insertBefore(copy,nav);
  account.hidden=full&&p.surface!=='story';copy.hidden=full||!opts.caption;
  // Interface-free area of this network (percentages of a 1080×1920 screen).
  if(p.safe){const s=p.safe,box=node('div','ssp-safe-box');box.style.inset=`${s.top/19.2}% ${s.m/10.8}% ${(1920-s.bottom)/19.2}% ${s.m/10.8}%`;guides.append(box);if(s.rail){const r=node('div','ssp-safe-rail');r.style.cssText=`right:0;width:${(s.rail+s.m)/10.8}%;top:${s.rail_from/19.2}%;bottom:${(1920-s.bottom)/19.2}%`;guides.append(r);}}
  else if(platform==='instagram'){const w={'1:1':.75,'4:5':.9375}[p.aspect];if(w){const box=node('div','ssp-safe-box');box.style.inset=`0 ${(1-w)*50}%`;guides.append(box);}}
  const length=Array.from(opts.caption||'').length;
  note.textContent=names[kind]+' · '+p.aspect+' · '+p.route+(opts.concept?' · Plantilla sin render final':'')+(opts.total>count?' · Solo piezas disponibles':'')+' · Vista orientativa: la interfaz de la red no se exporta y puede variar según la versión de la app.'+(p.captionLimit?` · Texto ${length}/${p.captionLimit}`:'')+(p.captionLimit&&length>p.captionLimit?' · Supera el límite de esta red':'');
 }
 // Profile: Instagram and TikTok crop feed pieces to 3:4. Empty cells stand for earlier posts; nothing is invented.
 function renderGrid(){
  grid.replaceChildren();
  if(!['instagram','tiktok'].includes(platform)){grid.append(node('p','ssp-grid-note',profiles[kind][platform].name+' no muestra las publicaciones en cuadrícula de perfil.'));return;}
  if(kind==='story'){grid.append(node('p','ssp-grid-note','Las stories no aparecen en la cuadrícula del perfil.'));return;}
  const list=node('div','ssp-cells');list.setAttribute('role','list');list.setAttribute('aria-label','Cuadrícula del perfil');
  for(let i=0;i<9;i++){const cell=node('div','ssp-cell');cell.setAttribute('role','listitem');
   if(i===0){cell.classList.add('ssp-cell-current');if(count)place(0,cell);cell.querySelectorAll('video').forEach(v=>{v.controls=false;});cell.append(node('span','ssp-cell-label','Esta pieza'));cell.setAttribute('aria-label','Esta pieza, recortada a 3:4 en la cuadrícula');if(kind==='reel'||count>1)cell.append(node('span','ssp-cell-multi',icon(count>1?'stack':'play',count<2)));}
   else cell.setAttribute('aria-label','Publicación anterior');list.append(cell);}
  grid.append(node('header','ssp-profile',avatar(),node('div','',node('strong','',opts.account||'Tu marca'),node('small','','@'+handle(opts.account)))),node('div','ssp-tabs',icon('grid'),icon('film'),icon('person')),list,node('p','ssp-grid-note','La cuadrícula recorta a 3:4 desde el centro: comprueba que el titular y el sujeto queden dentro.'));
 }
 function setDevice(){stage.classList.toggle('ssp-desktop',device.value==='desktop');stage.classList.toggle('ssp-grid-mode',device.value==='grid');if(device.value==='grid'){content.querySelectorAll('video').forEach(v=>v.pause());renderGrid();}else grid.replaceChildren();}

 // Swipe on touch, tap the sides of a story, arrow keys: the gestures of the real apps.
 let startX=null;media.addEventListener('pointerdown',e=>{startX=e.target.closest('button,video')?null:e.clientX;});
 media.addEventListener('pointerup',e=>{if(startX===null||count<2||collage())return;const dx=e.clientX-startX;startX=null;if(Math.abs(dx)>40)return show(index+(dx<0?1:-1));if(kind==='story'){const r=media.getBoundingClientRect();show(index+(e.clientX-r.left<r.width*.33?-1:1));}});
 dlg.addEventListener('keydown',e=>{if(count<2||collage()||e.target.closest('input,select,textarea,video'))return;if(e.key==='ArrowLeft'||e.key==='ArrowRight'){e.preventDefault();show(index+(e.key==='ArrowLeft'?-1:1));}});
 select.addEventListener('change',()=>{platform=select.value;expanded=false;layout();if(!opts.transport)show(index);if(device.value==='grid')renderGrid();opts.onPlatform?.(platform);});
 device.addEventListener('change',setDevice);
 dlg.addEventListener('close',()=>{content.querySelectorAll('video').forEach(v=>v.pause());cancelAnimationFrame(transportFrame);opts.onClose?.();dlg.remove();opener?.focus();});
 document.body.append(dlg);layout();show(index);dlg.showModal();return dlg;
}
global.StudioSocialPreview={open,compatible,resolve,handle};
})(typeof window==='undefined'?globalThis:window);
