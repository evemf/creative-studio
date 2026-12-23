(()=>{const f=document.querySelector('[data-director-brand]');if(!f)return;f.querySelector('button').hidden=true;f.querySelector('select').addEventListener('change',()=>f.submit());})();
