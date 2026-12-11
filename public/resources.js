(()=>{
 const grid=document.getElementById('brand-resource-grid');if(!grid)return;
 const search=document.getElementById('resource-search'),type=document.getElementById('resource-type'),origin=document.getElementById('resource-origin'),view=document.getElementById('resource-view'),empty=document.getElementById('resource-empty'),results=document.getElementById('resource-results');
 const normalize=s=>s.normalize('NFD').replace(/\p{M}/gu,'').toLocaleLowerCase();
 const buttons=[...document.querySelectorAll('[data-origin-filter]')];
 function filter(){let n=0;for(const item of grid.children){item.hidden=!(normalize(item.dataset.name).includes(normalize(search.value.trim()))&&(!type.value||item.dataset.type===type.value)&&(origin.value==='all'||item.dataset.origin===origin.value));if(!item.hidden)n++}empty.hidden=n!==0;results.textContent=n+' de '+grid.children.length+' recursos';buttons.forEach(b=>b.setAttribute('aria-pressed',String(b.dataset.originFilter===origin.value)));}
 buttons.forEach(b=>b.addEventListener('click',()=>{origin.value=b.dataset.originFilter;filter();}));search.addEventListener('input',filter);type.addEventListener('change',filter);origin.addEventListener('change',filter);
 view.addEventListener('click',()=>{const list=grid.classList.toggle('list');view.setAttribute('aria-pressed',String(list));view.textContent=list?'Vista cuadrícula':'Vista lista';});filter();
})();
(()=>{
 const form=document.querySelector('.library-upload');if(!form||!window.FormData||!window.XMLHttpRequest)return;
 const input=form.querySelector('input[type=file]'),zone=form.querySelector('.library-drop'),message=form.querySelector('[data-upload-count]'),queue=document.getElementById('upload-queue'),status=document.getElementById('upload-status'),submit=document.getElementById('upload-submit'),clear=document.getElementById('upload-clear'),reload=document.getElementById('upload-reload');
 let files=[],busy=false,saved=0;
 const key=f=>[f.name,f.size,f.lastModified].join('|');
 function render(){queue.replaceChildren();queue.hidden=!files.length;clear.hidden=!files.length;clear.disabled=busy;submit.disabled=busy||!files.some(x=>x.state==='pending')||!Number(form.elements.brand.value);input.disabled=busy;
  for(const item of files){const row=document.createElement('div');row.className='upload-row';const title=document.createElement('span');title.textContent=item.file.name+' · '+(item.file.size/1048576).toFixed(2)+' MB';const state=document.createElement('span');state.textContent=item.label;state.className='upload-state';row.append(title,state);
   if(item.state==='uploading'){const p=document.createElement('progress');p.max=100;p.value=item.progress||0;p.setAttribute('aria-label','Progreso de '+item.file.name);row.append(p);}
   if(!busy&&item.state!=='done'){const b=document.createElement('button');b.type='button';b.className='secondary';b.textContent='Quitar';b.onclick=()=>{files=files.filter(x=>x!==item);render();};row.append(b);}queue.append(row);
  }
  message.textContent=files.length?files.length+' archivos en el lote · puedes añadir más hasta 20':'Arrastra archivos aquí o pulsa para seleccionar varios.';
 }
 function add(list){if(busy)return;let skipped=0;for(const f of list){if(files.length>=20){skipped++;continue;}if(files.some(x=>key(x.file)===key(f)))continue;const invalid=!f.size||f.size>50*1024*1024;files.push({file:f,state:invalid?'failed':'pending',label:invalid?'Tamaño no admitido':'Pendiente'});}input.value='';status.hidden=!skipped;status.textContent=skipped?'Se alcanzó el límite de 20 archivos por lote.':'';render();}
 input.required=false;input.addEventListener('change',()=>add([...input.files]));zone.addEventListener('dragover',e=>{e.preventDefault();if(!busy)zone.classList.add('is-dragging');});zone.addEventListener('dragleave',()=>zone.classList.remove('is-dragging'));zone.addEventListener('drop',e=>{e.preventDefault();zone.classList.remove('is-dragging');add([...e.dataTransfer.files]);});
 clear.onclick=()=>{if(!busy){files=[];render();}};
 function send(item){return new Promise(resolve=>{const xhr=new XMLHttpRequest(),fd=new FormData();fd.append('csrf',form.elements.csrf.value);fd.append('brand',form.elements.brand.value);fd.append('files[]',item.file,item.file.name);xhr.open('POST','resources.php?upload_batch=1');xhr.timeout=180000;xhr.upload.onprogress=e=>{if(e.lengthComputable){item.progress=Math.round(e.loaded/e.total*100);item.label='Subiendo '+item.progress+'%';render();}};
 const uncertain=()=>{item.state='uncertain';item.label='Resultado sin confirmar: actualiza antes de repetir';resolve();};xhr.onerror=uncertain;xhr.ontimeout=uncertain;xhr.onabort=uncertain;
 xhr.onload=()=>{let data;try{data=JSON.parse(xhr.responseText);}catch{}if(xhr.status===200&&data?.ok===true){item.state='done';item.label='Guardado';saved++;}else if(data?.ok===false||xhr.status===413||xhr.status===403){item.state='failed';item.label=data?.error||(xhr.status===413?'Excede el límite del servidor':'Acceso denegado');}else{uncertain();return;}resolve();};xhr.send(fd);});}
 form.addEventListener('submit',async e=>{e.preventDefault();if(busy)return;busy=true;render();for(const item of files.filter(x=>x.state==='pending')){item.state='uploading';item.label='Subiendo';render();await send(item);render();if(item.state==='uncertain')break;}busy=false;render();status.hidden=false;status.textContent=saved+' archivos guardados en esta sesión. Revisa los resultados antes de repetir una subida.';reload.hidden=saved===0&&!files.some(x=>x.state==='uncertain');});render();
})();