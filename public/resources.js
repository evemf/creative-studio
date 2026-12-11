(()=>{const grid=document.querySelector('.resource-grid');if(!grid)return;const search=document.querySelector('#resource-search'),type=document.querySelector('#resource-type'),view=document.querySelector('#resource-view'),empty=document.querySelector('#resource-empty');let origin='all';const filter=()=>{let n=0;for(const item of grid.children){item.hidden=!(item.dataset.name.toLocaleLowerCase().includes(search.value.trim().toLocaleLowerCase())&&(!type.value||item.dataset.type===type.value)&&(origin==='all'||item.dataset.origin===origin));if(!item.hidden)n++}empty.hidden=n!==0};document.querySelectorAll('[data-origin-filter]').forEach(b=>b.addEventListener('click',()=>{origin=b.dataset.originFilter;document.querySelectorAll('[data-origin-filter]').forEach(x=>x.setAttribute('aria-pressed',String(x===b)));filter();}));search.addEventListener('input',filter);type.addEventListener('change',filter);view.addEventListener('click',()=>{const list=grid.classList.toggle('list');view.setAttribute('aria-pressed',String(list));view.textContent=list?'Vista cuadrícula':'Vista lista'});filter()})();

(() => {
  const upload=document.querySelector('.library-upload');
  if(!upload)return;
  const input=upload.querySelector('input[type=file]');
  const zone=upload.querySelector('.library-drop');
  const message=upload.querySelector('[data-upload-count]');
  if(!input||!zone||!message)return;
  const update=()=>{const n=input.files.length;message.textContent=n?n+' archivo(s) seleccionado(s)':'Arrastra archivos aquí o utiliza el selector.';};
  input.addEventListener('change',update);
  zone.addEventListener('dragover',e=>{e.preventDefault();zone.classList.add('is-dragging');});
  zone.addEventListener('dragleave',()=>zone.classList.remove('is-dragging'));
  zone.addEventListener('drop',e=>{e.preventDefault();zone.classList.remove('is-dragging');const files=e.dataTransfer.files;if(!files.length)return;if(files.length>20){message.textContent='Máximo 20 archivos por subida.';return;}try{input.files=files;update();}catch{message.textContent='Usa el selector de archivos de tu navegador.';}});
})();
