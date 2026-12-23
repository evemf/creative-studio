import {FORMATS,clamp,keyName,scores,facePose,deltaPose,smooth,validateGlb,recorderType} from './avatar-live-core.mjs';
const $=id=>document.getElementById('live-'+id);
const form=$('form'),status=$('status'),canvas=$('canvas'),video=$('camera'),platform=$('platform'),aspect=$('aspect');
let THREE,GLTFLoader,landmarker,renderer,scene,camera,rig,original,imported=null,stream=null,recorder=null,recordStream=null,blob=null,url=null,chunks=[],timer=0,recordBytes=0,recordError='',neutral=null,lastPose=null,lastFrame=-1,lastDetect=0,tracked=false,raf=0,starting=false,loadingModel=false;
const say=s=>status.textContent=s;
const state={yaw:0,pitch:0,roll:0,values:Object.create(null)};
function buttons(){
 const active=!!stream,recording=!!recorder&&recorder.state==='recording';
 $('start').disabled=active||starting||!renderer;$('calibrate').disabled=!active||!tracked||recording;
 $('record').disabled=!active||!tracked||recording||!!recorder||loadingModel||!canvas.captureStream||!window.MediaRecorder;
 $('stop').disabled=!recording;$('off').disabled=!active;
 $('model').disabled=!!recorder||loadingModel;$('default').disabled=!!recorder||loadingModel;
 platform.disabled=!!recorder||!!blob;aspect.disabled=!!recorder||!!blob;
}
function aspectOptions(){
 const permitted=platform.value==='tiktok'?['9:16']:Object.keys(FORMATS);
 for(const o of aspect.options)o.disabled=!permitted.includes(o.value);
 if(!permitted.includes(aspect.value))aspect.value='9:16';
 resize();
}
function frameCamera(){
 if(!rig||!camera)return;
 const box=new THREE.Box3().setFromObject(rig.group),size=box.getSize(new THREE.Vector3()),center=box.getCenter(new THREE.Vector3()),tan=Math.tan(camera.fov*Math.PI/360);
 const z=Math.max(2.5,size.y*.57/tan,size.x*.57/(tan*camera.aspect))+Math.max(0,size.z*.5);
 camera.position.set(center.x,center.y,z+center.z);camera.lookAt(center);camera.updateProjectionMatrix();
}
function resize(){if(!renderer||recorder)return;const [w,h]=FORMATS[aspect.value]??FORMATS['9:16'];renderer.setSize(w,h,false);camera.aspect=w/h;frameCamera();render();}
function render(){if(!renderer)return;camera.zoom=Number($('zoom').value);camera.updateProjectionMatrix();scene.background.set($('color').value);renderer.render(scene,camera);}
function material(color,roughness=.65){return new THREE.MeshStandardMaterial({color,roughness});}
function ellipsoid(parent,geo,mat,xyz,scale){const m=new THREE.Mesh(geo,mat);m.position.set(...xyz);m.scale.set(...scale);parent.add(m);return m;}
function buildCharacter(){
 const group=new THREE.Group(),head=new THREE.Group();group.add(head);head.position.y=.12;
 const sphere=new THREE.SphereGeometry(1,48,32),skin=material(0x75a08a,.82),dark=material(0x243b36),jacket=material(0x253144,.65),shirt=material(0xd9c8a9),white=material(0xfff5e1,.35),iris=material(0xa67b35,.33),pupil=material(0x151719,.32),mouthMat=material(0x431d25,.9);
 ellipsoid(group,sphere,jacket,[0,-.83,0],[.85,.78,.42]);ellipsoid(group,sphere,shirt,[0,-.58,.29],[.3,.51,.15]);ellipsoid(group,sphere,skin,[0,-.43,0],[.32,.42,.29]);
 ellipsoid(head,sphere,skin,[0,.36,0],[.61,.71,.52]);ellipsoid(head,sphere,skin,[0,.04,.16],[.53,.39,.39]);
 for(const side of [-1,1]){const e=ellipsoid(head,sphere,skin,[side*.67,.38,0],[.3,.13,.17]);e.rotation.z=side*.28;ellipsoid(head,sphere,dark,[side*.77,.4,.06],[.12,.06,.12]);}
 const eyes=[],brows=[],irises=[];
 for(const side of [-1,1]){
  const eye=new THREE.Group();eye.position.set(side*.235,.48,.425);head.add(eye);
  ellipsoid(eye,sphere,white,[0,0,0],[.165,.124,.105]);const gaze=new THREE.Group();eye.add(gaze);ellipsoid(gaze,sphere,iris,[0,0,.088],[.077,.077,.034]);ellipsoid(gaze,sphere,pupil,[0,0,.114],[.036,.043,.018]);ellipsoid(gaze,sphere,white,[-.021,.027,.129],[.015,.015,.008]);eyes.push(eye);irises.push(gaze);
  const brow=ellipsoid(head,sphere,dark,[side*.24,.67,.40],[.18,.042,.055]);brow.rotation.z=side*-.12;brows.push(brow);
 }
 ellipsoid(head,sphere,skin,[0,.27,.54],[.17,.145,.16]);
 const mouth=new THREE.Group();mouth.position.set(0,.035,.475);head.add(mouth);
 const hole=ellipsoid(mouth,sphere,mouthMat,[0,0,0],[.235,.055,.064]);
 const teeth=ellipsoid(mouth,sphere,white,[0,.032,.038],[.178,.026,.03]);
 const lip=ellipsoid(mouth,sphere,skin,[0,-.06,.012],[.22,.037,.075]);
 const apply=(v,p)=>{
  const get=k=>v[keyName(k)]??0,j=get('jawOpen'),sm=(get('mouthSmileLeft')+get('mouthSmileRight'))/2,pu=get('mouthPucker');
  head.rotation.set(p.pitch,-p.yaw,-p.roll);hole.scale.set(.235*(1+sm*.28-pu*.35),.043+j*.20,.064);teeth.visible=j>.12;teeth.position.y=.03+j*.11;lip.position.y=-.052-j*.17;
  eyes[0].scale.y=Math.max(.07,1-get('eyeBlinkRight')*.96);eyes[1].scale.y=Math.max(.07,1-get('eyeBlinkLeft')*.96);
  for(let i=0;i<2;i++){const side=i===0?'Right':'Left';brows[i].position.y=.67+get('browInnerUp')*.11+get('browOuterUp'+side)*.09-get('browDown'+side)*.08;irises[i].position.x=(get('eyeLookOut'+side)-get('eyeLookIn'+side))*.035*(i===0?-1:1);irises[i].position.y=(get('eyeLookUp'+side)-get('eyeLookDown'+side))*.045;}
 };
 return {group,apply};
}
function dispose(root){const geo=new Set(),mats=new Set(),textures=new Set();root.traverse(o=>{if(o.geometry)geo.add(o.geometry);for(const m of Array.isArray(o.material)?o.material:o.material?[o.material]:[]){mats.add(m);for(const v of Object.values(m))if(v?.isTexture)textures.add(v);}});for(const t of textures)t.dispose();for(const m of mats)m.dispose();for(const g of geo)g.dispose();}
function useOriginal(){if(imported){scene.remove(imported.group);dispose(imported.group);imported=null;}rig=original;scene.add(original.group);frameCamera();render();}
async function loadModel(file){
 if(!file||!renderer||recorder)return;loadingModel=true;buttons();say('Preparando modelo 3D local…');let loaded=null;
 try{
  if(file.size>25*1024*1024)throw Error('GLB superior a 25 MB.');
  const bytes=await file.arrayBuffer();validateGlb(bytes);
  const manager=new THREE.LoadingManager();manager.setURLModifier(u=>{if(!u.startsWith('blob:')&&!u.startsWith('data:'))throw Error('Recurso externo no permitido.');return u;});
  loaded=(await new GLTFLoader(manager).parseAsync(bytes,'')).scene;
  const morphs=[],keys=new Set();let head=null;loaded.traverse(o=>{if(!head&&/^(head|mixamorighead|bip_head)$/i.test(o.name))head=o;if(o.morphTargetDictionary&&o.morphTargetInfluences){for(const [n,i] of Object.entries(o.morphTargetDictionary)){const k=keyName(n);keys.add(k);morphs.push([o,i,k]);}}});
  if(!keys.has('jawopen')||!keys.has('eyeblinkleft')||!keys.has('eyeblinkright')||keys.size<4)throw Error('Este GLB no contiene morph targets faciales mínimos jawOpen y eyeBlinkLeft/Right.');
  const box=new THREE.Box3().setFromObject(loaded),size=box.getSize(new THREE.Vector3()),center=box.getCenter(new THREE.Vector3());
  if(!Number.isFinite(size.y)||size.y<.001||!Number.isFinite(center.x))throw Error('Geometría no válida.');
  const group=new THREE.Group(),scale=1.95/size.y;
  loaded.scale.multiplyScalar(scale);loaded.position.sub(center.multiplyScalar(scale));group.add(loaded);const bone=head??loaded,rest=bone.quaternion.clone();
  const next={group,apply(v,p){for(const [o,i,k] of morphs)o.morphTargetInfluences[i]=clamp(v[k]??0);bone.quaternion.copy(rest).multiply(new THREE.Quaternion().setFromEuler(new THREE.Euler(p.pitch,-p.yaw,-p.roll)));}};
  scene.remove(rig.group);if(imported)dispose(imported.group);imported=next;rig=next;scene.add(group);loaded=null;say('Personaje importado · '+keys.size+' controles faciales. Calibra antes de grabar.');frameCamera();render();
 }catch(e){if(loaded)dispose(loaded);say(e.message||'No se pudo cargar el personaje.');}finally{loadingModel=false;buttons();}
}
function animate(now){
 raf=requestAnimationFrame(animate);
 if(stream&&video.readyState>=2&&landmarker&&now-lastDetect>=50&&video.currentTime!==lastFrame){
  lastDetect=now;lastFrame=video.currentTime;
  try{
   const r=landmarker.detectForVideo(video,now),pose=facePose(r.faceLandmarks?.[0]);
   tracked=!!pose;
   if(pose){lastPose=pose;neutral??=pose;const p=deltaPose(pose,neutral);for(const k of ['yaw','pitch','roll'])state[k]=smooth(state[k],p[k]);const values=scores(r),strength=Number($('strength').value);
    for(const k of new Set([...Object.keys(state.values),...Object.keys(values)]))state.values[k]=smooth(state.values[k]??0,clamp((values[k]??0)*strength),.4);
   }else{lastPose=null;for(const k of ['yaw','pitch','roll'])state[k]=smooth(state[k],0);for(const k of Object.keys(state.values))state.values[k]=smooth(state.values[k],0);}
   $('indicator').textContent=tracked?'Rostro detectado · procesamiento local':'No se detecta el rostro';buttons();
  }catch(e){say('Error de seguimiento. Apaga la cámara y vuelve a activarla.');stopCamera();}
 }
 if(stream||recorder){rig?.apply(state.values,state);render();}
}
async function startCamera(){
 if(starting||stream)return;starting=true;buttons();say('Cargando seguimiento facial local…');let localStream=null;
 try{
  if(!navigator.mediaDevices?.getUserMedia)throw Error('Usa un navegador compatible y HTTPS.');
  if(!landmarker){const vision=await import('./vendor/avatar-live/vision/vision_bundle.mjs');const files=await vision.FilesetResolver.forVisionTasks('./vendor/avatar-live/vision/wasm');landmarker=await vision.FaceLandmarker.createFromOptions(files,{baseOptions:{modelAssetPath:'./vendor/avatar-live/vision/face_landmarker.task',delegate:'CPU'},runningMode:'VIDEO',numFaces:1,outputFaceBlendshapes:true});}
  localStream=await navigator.mediaDevices.getUserMedia({video:{width:{ideal:640},height:{ideal:480},facingMode:'user'},audio:{echoCancellation:true,noiseSuppression:true}});
  video.srcObject=localStream;await video.play();stream=localStream;localStream=null;neutral=null;lastFrame=-1;lastDetect=0;
  for(const t of stream.getTracks())t.addEventListener('ended',()=>{say('La cámara o el micrófono se desconectaron.');stopCamera();},{once:true});
  say('Mira de frente con expresión neutra y calibra. La vista solo muestra el personaje.');
 }catch(e){localStream?.getTracks().forEach(t=>t.stop());video.srcObject=null;say(e.message||'No se pudo iniciar la cámara.');}finally{starting=false;buttons();}
}
function stopRecording(){if(recorder?.state==='recording')recorder.stop();}
function stopCamera(){stopRecording();stream?.getTracks().forEach(t=>t.stop());stream=null;video.srcObject=null;tracked=false;lastPose=null;neutral=null;$('indicator').textContent='Cámara apagada';buttons();}
function discard(){if(url)URL.revokeObjectURL(url);url=null;blob=null;$('preview').removeAttribute('src');$('preview').load();$('download').removeAttribute('href');$('playback').hidden=true;buttons();}
function record(){
 if(!stream||!tracked||recorder)return;
 if(!form.elements.consent.checked){say('Confirma los derechos antes de grabar.');return;}
 discard();recordBytes=0;recordError='';chunks=[];
 try{
  const audio=stream.getAudioTracks()[0];if(!audio||audio.readyState!=='live')throw Error('Necesitas un micrófono activo.');const c=canvas.captureStream(25);
  recordStream=new MediaStream([...c.getVideoTracks(),audio.clone()]);
  const type=recorderType(MediaRecorder);recorder=new MediaRecorder(recordStream,{...(type?{mimeType:type}:{}),videoBitsPerSecond:3000000,audioBitsPerSecond:96000});
  recorder.ondataavailable=e=>{if(e.data.size){recordBytes+=e.data.size;if(recordBytes>45*1024*1024){recordError='La toma supera el límite de tamaño.';stopRecording();}else chunks.push(e.data);}};
  recorder.onerror=()=>{recordError='La grabación falló.';stopRecording();};
  recorder.onstop=()=>{clearTimeout(timer);recordStream?.getTracks().forEach(t=>t.stop());recordStream=null;const mime=recorder.mimeType||type||'video/webm';recorder=null;
   if(!recordError&&chunks.length){blob=new Blob(chunks,{type:mime.split(';')[0]});url=URL.createObjectURL(blob);$('preview').src=url;$('download').href=url;$('download').download='personaje.'+(mime.includes('mp4')?'mp4':'webm');$('playback').hidden=false;say('Toma lista. Revisa, guarda una copia o abre el editor.');}else say(recordError||'No se generó una toma.');chunks=[];buttons();};
  recorder.start(500);timer=setTimeout(stopRecording,85000);say('Grabando únicamente el personaje y el micrófono · máximo 85 s.');buttons();
 }catch(e){recordStream?.getTracks().forEach(t=>t.stop());recordStream=null;recorder=null;say(e.message||'Este navegador no permite grabar el lienzo.');buttons();}
}
form.addEventListener('submit',e=>{if(recorder){e.preventDefault();say('Detén la grabación primero.');return;}if(!blob&&!$('file').files.length){e.preventDefault();say('Graba o selecciona una toma.');return;}stopCamera();platform.disabled=false;aspect.disabled=false;});
form.addEventListener('formdata',e=>{if(blob&&!$('file').files.length)e.formData.set('video',blob,'personaje.'+(blob.type.includes('mp4')?'mp4':'webm'));});
$('file').addEventListener('change',()=>{if($('file').files.length)discard();});
$('color').addEventListener('input',render);$('zoom').addEventListener('input',render);
form.elements.brand.addEventListener('change',()=>{const color=form.elements.brand.selectedOptions[0]?.dataset.color;if(/^#[0-9a-f]{6}$/i.test(color||'')){$('color').value=color;render();}});
platform.addEventListener('change',aspectOptions);aspect.addEventListener('change',resize);$('model').addEventListener('change',()=>loadModel($('model').files[0]));$('default').addEventListener('click',useOriginal);
$('start').addEventListener('click',startCamera);$('calibrate').addEventListener('click',()=>{if(lastPose){neutral={...lastPose};say('Posición neutra calibrada.');}});$('record').addEventListener('click',record);$('stop').addEventListener('click',stopRecording);$('off').addEventListener('click',stopCamera);$('discard').addEventListener('click',discard);$('full').addEventListener('click',()=>{if($('stage').requestFullscreen)$('stage').requestFullscreen().catch(()=>say('Pantalla completa no disponible.'));});window.addEventListener('pagehide',()=>{stopCamera();cancelAnimationFrame(raf);landmarker?.close();});
async function init(){
 if(form.dataset.ready!=='1'){say('Recursos de captura todavía no instalados. Puedes subir una toma existente.');return;}
 try{THREE=await import('three');({GLTFLoader}=await import('three/addons/loaders/GLTFLoader.js'));renderer=new THREE.WebGLRenderer({canvas,antialias:true,alpha:false,preserveDrawingBuffer:false});renderer.setPixelRatio(1);renderer.outputColorSpace=THREE.SRGBColorSpace;renderer.toneMapping=THREE.ACESFilmicToneMapping;renderer.toneMappingExposure=1.1;
 scene=new THREE.Scene();scene.background=new THREE.Color($('color').value);camera=new THREE.PerspectiveCamera(33,720/1280,.01,100);camera.position.set(0,.08,4.7);camera.lookAt(0,.03,0);
 scene.add(new THREE.HemisphereLight(0xfff4e3,0x596680,2.3));for(const [color,power,pos] of [[0xffdfc1,3.8,[3,4,5]],[0xb5dcff,2.2,[-4,1,1]],[0xfff0cc,3,[0,3,-4]]]){const l=new THREE.DirectionalLight(color,power);l.position.set(...pos);scene.add(l);}
 original=buildCharacter();rig=original;scene.add(rig.group);aspectOptions();$('full').disabled=!$('stage').requestFullscreen;buttons();raf=requestAnimationFrame(animate);say('Personaje de prueba listo. Activa la cámara para interpretar.');
 }catch(e){say('No se pudo iniciar el render 3D. '+(e.message??''));renderer=null;buttons();}
}
init();
