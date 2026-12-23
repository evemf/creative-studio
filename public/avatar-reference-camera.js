(()=>{'use strict';
const box=document.querySelector('[data-reference-camera]');if(!box)return;
const form=box.closest('form'),file=form.elements.photo,pose=form.elements.pose,video=box.querySelector('video'),img=box.querySelector('img'),status=box.querySelector('[role=status]'),start=box.querySelector('[data-camera-start]'),take=box.querySelector('[data-camera-take]'),stop=box.querySelector('[data-camera-stop]');
if(!navigator.mediaDevices?.getUserMedia||!window.DataTransfer)return;
box.hidden=false;let stream=null,url=null,generation=0;
const guides={front:'Mira al objetivo, expresión neutra y rostro completamente visible.',left:'Gira la cabeza hacia tu izquierda, sin tapar la cara.',right:'Gira la cabeza hacia tu derecha, sin tapar la cara.',three_quarter:'Gira ligeramente la cabeza, mostrando ambos ojos.',smile:'Mira al objetivo y sonríe de forma natural.',mouth_open:'Mira al objetivo y abre ligeramente la boca.',half_body:'Encuadra cabeza, hombros y torso.',full_body:'Aléjate hasta que se vea el cuerpo entero.'};
const clear=()=>{if(url)URL.revokeObjectURL(url);url=null;img.hidden=true;img.removeAttribute('src');};
const release=()=>{generation++;stream?.getTracks().forEach(t=>t.stop());stream=null;video.srcObject=null;video.hidden=true;start.disabled=false;take.disabled=true;stop.disabled=true;};
function guide(){box.querySelector('[data-pose-guide]').textContent=guides[pose.value]||guides.front;}
guide();pose.addEventListener('change',()=>{guide();if(url){clear();file.value='';status.textContent='Has cambiado la pose. Toma una nueva fotografía.';}});
file.addEventListener('change',clear);
start.addEventListener('click',async()=>{if(stream)return;start.disabled=true;stop.disabled=false;const request=++generation;try{
 const s=await navigator.mediaDevices.getUserMedia({video:{facingMode:'user',width:{ideal:1280},height:{ideal:960}},audio:false});
 if(request!==generation){s.getTracks().forEach(t=>t.stop());return;}
 stream=s;video.srcObject=s;video.hidden=false;await video.play();if(request!==generation)return;take.disabled=false;stop.disabled=false;status.textContent='Cámara activa. La imagen no se envía hasta guardar la captura.';
 }catch{if(request===generation){release();status.textContent='No se pudo activar la cámara. Puedes subir una fotografía.';}}});
stop.addEventListener('click',()=>{release();status.textContent='Cámara apagada.';});
take.addEventListener('click',()=>{if(!stream||video.readyState<2||Math.min(video.videoWidth,video.videoHeight)<256){status.textContent='La cámara aún no está lista o tiene poca resolución.';return;}const selected=pose.value,request=generation,c=document.createElement('canvas'),scale=Math.min(1,1600/Math.max(video.videoWidth,video.videoHeight));c.width=Math.round(video.videoWidth*scale);c.height=Math.round(video.videoHeight*scale);c.getContext('2d').drawImage(video,0,0,c.width,c.height);c.toBlob(blob=>{if(!blob||request!==generation||selected!==pose.value)return;try{const dt=new DataTransfer();dt.items.add(new File([blob],selected+'.jpg',{type:'image/jpeg'}));file.files=dt.files;clear();url=URL.createObjectURL(blob);img.src=url;img.hidden=false;release();status.textContent='Foto preparada. Revisa la imagen y pulsa Guardar captura.';}catch{status.textContent='No se pudo preparar la foto. Usa la subida de archivos.';}},'image/jpeg',.92);});
window.addEventListener('pagehide',()=>{release();clear();});
})();