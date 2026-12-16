/* Shared quick editing shell. No secondary document, storage or export path. */
(() => {
'use strict';
const q=(root,sel)=>root.querySelector(sel);
const button=(label,fn,cls='')=>{const b=document.createElement('button');b.type='button';b.textContent=label;b.className=cls;b.addEventListener('click',fn);return b;};
const symbols=['♥','★','✓','✦','☀','☕','♫','⚡','☺','☁','→','✿','🔥','😂','😍','🎉','💡','👏','❤️','✅','✨','🎵','📍','🌍','🚀'];
function emojiGrid(onPick){const box=document.createElement('div');box.className='qe-extra';const title=document.createElement('h3');title.textContent='Emojis y símbolos';box.append(title);const grid=document.createElement('div');grid.className='qe-emoji-grid';for(const emoji of symbols){const b=button(emoji,()=>onPick(emoji));b.setAttribute('aria-label','Insertar '+emoji);grid.append(b);}box.append(grid);const hint=document.createElement('p');hint.className='qe-note';hint.textContent='Los emojis se incorporan al contenido. Revisa su aspecto en la exportación; el color depende de la tipografía y del renderizador.';box.append(hint);return box;}
function audioPreview(select){if(!select)return;const audio=document.createElement('audio');audio.className='qe-audio-preview qe-extra';audio.controls=true;audio.preload='none';audio.hidden=true;const listen=button('Escuchar selección',()=>{audio.pause();if(!/^\d+$/.test(select.value)){audio.hidden=true;return;}audio.hidden=false;audio.src='resources.php?file='+encodeURIComponent(select.value);audio.play().catch(()=>{});},'qe-extra');select.addEventListener('change',()=>{audio.pause();audio.hidden=true;audio.removeAttribute('src');});select.closest('label')?.after(listen,audio);return audio;}
function mount(cfg){
 const root=cfg.root,header=cfg.header,stage=cfg.stage,host=cfg.host;
 if(!root||!header||!stage||!host||!cfg.editable)return null;
 const toolbar=document.createElement('nav');toolbar.className='qe-toolbar';toolbar.setAttribute('aria-label','Herramientas rápidas');
 const footer=document.createElement('div');footer.className='qe-footer';
 let mode=false,active='',openedBy=null;
 const toggle=button('Modo rápido',()=>setMode(!mode),'qe-toggle');toggle.setAttribute('aria-pressed','false');header.append(toggle);
 function close(restore=true){const had=active;active='';delete root.dataset.qePanel;for(const b of toolbar.children)b.setAttribute('aria-expanded','false');cfg.onClose?.();root.querySelectorAll('.qe-audio-preview').forEach(a=>a.pause());if(had&&restore)openedBy?.focus({preventScroll:true});openedBy=null;}
 function panel(name,trigger){active=name;root.dataset.qePanel=name;openedBy=trigger||openedBy;for(const b of toolbar.children)b.setAttribute('aria-expanded',String(b===openedBy));}
 function setMode(next){close(false);mode=next;root.classList.toggle('qe-mode',mode);toggle.textContent=mode?'Modo avanzado':'Modo rápido';toggle.setAttribute('aria-pressed',String(mode));cfg.onMode?.(mode);const u=new URL(location.href);if(mode)u.searchParams.delete('mode');else u.searchParams.set('mode','advanced');try{history.replaceState(null,'',u);}catch{}updateHeight();}
 function updateHeight(){root.style.setProperty('--qe-header',Math.ceil(header.getBoundingClientRect().height)+'px');cfg.onResize?.();}
 for(const item of cfg.tools){const b=button('',()=>{if(mode)item.action({open:n=>panel(n,b),close,button:b});});b.title=item.label;b.setAttribute('aria-label',item.label);b.setAttribute('aria-expanded','false');const ico=document.createElement('strong');ico.textContent=item.icon;const text=document.createElement('span');text.textContent=item.short||item.label; b.append(ico,text);toolbar.append(b);}
 for(const [label,action,primary] of cfg.actions)footer.append(button(label,action,primary?'qe-primary':''));
 for(const p of cfg.panels||[]){const b=button('Cerrar herramientas ×',()=>close(),'qe-close');const ensure=()=>{if(!p.contains(b))p.prepend(b);};ensure();new MutationObserver(ensure).observe(p,{childList:true});}
 host.append(toolbar);stage.append(footer);
 document.addEventListener('keydown',e=>{if(mode&&active&&e.key==='Escape'&&!document.querySelector('.ssp-dialog[open]')){e.preventDefault();close();}});
 new ResizeObserver(updateHeight).observe(header);
 setMode(new URL(location.href).searchParams.get('mode')!=='advanced');
 return {isQuick:()=>mode,open:panel,close,setMode};
}
window.StudioQuickEditor={mount,emojiGrid,audioPreview};
})();
