(()=>{const b=document.querySelector('#story-brand'),r=document.querySelector('#story-resource'),t=document.querySelector('#story-text'),img=document.querySelector('#story-photo'),count=document.querySelector('#story-count');if(!b||!r||!t)return;
function photo(){img.hidden=r.value==='0';if(img.hidden)img.removeAttribute('src');else img.src='resources.php?file='+encodeURIComponent(r.value);}
function filter(){for(const o of r.options){o.hidden=!!o.dataset.brand&&o.dataset.brand!==b.value;o.disabled=o.hidden;}if(r.selectedOptions[0]?.disabled)r.value='0';photo();}
b.addEventListener('change',filter);r.addEventListener('change',photo);t.addEventListener('input',()=>{count.textContent='Quedan '+(180-t.value.length)+' caracteres.';});filter();
for(const f of document.querySelectorAll('.story-page form'))f.addEventListener('submit',()=>{const button=f.querySelector('button');button.setAttribute('aria-busy','true');button.textContent=f.classList.contains('story-form')?'Componiendo…':'Abriendo editor…';setTimeout(()=>button.disabled=true);});
addEventListener('pageshow',e=>{if(e.persisted)location.reload();});})();
