'use strict';
(()=>{const url=new URL(location.href);if(!url.searchParams.has('tab')){const old={'service_key':'services','gpu_save':'gpu','global_budget':'budget','decide':'budget','tenant_create':'clients','tenant_state':'clients','tenant_limits':'clients','user_update':'users','model_save':'models','model_access':'models','notes_read':'activity'};const tab=old[url.hash.slice(1)];if(tab){url.searchParams.set('tab',tab);location.replace(url);return;}}
const target=document.getElementById('gpu-result')||(/^#gpu-\d+$/.test(location.hash)?document.getElementById(location.hash.slice(1)):null);if(target){if(target.tagName==='DETAILS')target.open=true;target.scrollIntoView({block:'nearest'});}
})();
