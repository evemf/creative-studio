import {buildStylizedCharacter} from './avatar-live-cartoon.mjs?v=8';
import {FORMATS,clamp,keyName,faceValues,faceMatrixPose,morphBindings,naturalFace,vrmFace,facePose,deltaPose,smooth,validateGlb,modelBudget,MAX_MODEL_BYTES,recorderType,poseDirection,POSE_SEGMENTS,restArmDirection,presenterFrame,directPerformance,smoothPerformance,temporalAlpha,neutralMedian,visemeBindings,vowelWeights,gazeVector,expressionPreview,torsoPose,torsoDelta,FACE_CHECKS,scriptedPerformance,shotYaw,trackingFresh,retainTracked,observedPosePoint,nextAuxiliary,FACIAL_KEYS,expressionBindings,facialCoverage,nativeFaceValues,pelvisPose,pelvisDelta,footPose,footDelta,captureCoverage,bodyRigCoverage} from './avatar-live-core.mjs?v=24';
import {FINGERS,handDirection,palmBasis,handAssignments,shoulderLift,shoulderDelta,fingerCandidates,sampleUpperBody,spokenGesture} from './avatar-live-hands.mjs?v=18';
const $=id=>document.getElementById('live-'+id);
const form=$('form'),status=$('status'),canvas=$('canvas'),video=$('camera'),platform=$('platform'),aspect=$('aspect');
let THREE,GLTFLoader,landmarker,renderer,scene,camera,rig,original,imported=null,stream=null,recorder=null,recordStream=null,blob=null,url=null,chunks=[],timer=0,recordBytes=0,recordError='',neutral=null,lastPose=null,lastFrame=-1,lastDetect=0,tracked=false,raf=0,starting=false,loadingModel=false,demoUntil=0,poseLandmarker=null,bodyPoints=null,lastBody=0,lastBodyFrame=-1,bodyEnabled=false,neutralValues={},lastValues={},audioCtx=null,audioSource=null,audioGain=null,audioAnalyser=null,audioDestination=null,audioBuffer=null,lastMeter=0,fetchingPreset=false,calibrationSamples=[],lastTrackedAt=0,lastRenderAt=0,bodyNeutral=null,bodyCurrent=null,recordedKey=false,handLandmarker=null,handsEnabled=false,handPoints={},poseImage=null,lastHands=0,lastHandFrame=-1,shoulderNeutral=null,shoulderCurrent=null;
const setText=(el,s)=>{if(el.textContent!==s)el.textContent=s;};const say=s=>setText(status,s);
let speechResource=null,speechBusy=false,scripted=null,speechVoiceReady=!$('speech-generate').disabled;
let jointCache={},handCache={},wristHistory={},wristAt={},pelvisNeutral=null,feetNeutral={},faceFailures=0;
const state={yaw:0,pitch:0,roll:0,values:Object.create(null),body:null,torso:{yaw:0,roll:0},pelvis:{yaw:0,roll:0},feet:{left:{yaw:0,pitch:0},right:{yaw:0,pitch:0}},shoulders:{left:0,right:0},hands:{}};
let diagnosticRig=null,pendingCamera=null,cameraEpoch=0;
function buttons(){
 refreshFacialDiagnostics();
 const active=!!stream,recording=!!recorder&&recorder.state==='recording';
 $('speech-generate').disabled=!speechVoiceReady||speechBusy||!!recorder||active;
 $('speech-record').disabled=!speechResource||speechBusy||!!recorder||active||!rig||loadingModel||fetchingPreset||!canvas.captureStream||!window.MediaRecorder;
 form.elements.brand.disabled=speechBusy||!!recorder;$('speech-voice').disabled=speechBusy||!!recorder;$('speech-text').disabled=speechBusy||!!recorder;
 $('start').disabled=active||!!recorder||speechBusy||starting||!renderer||loadingModel||fetchingPreset;$('calibrate').disabled=!active||!tracked||!lastPose||!trackingFresh(lastTrackedAt,performance.now(),120)||recording;
 $('record').disabled=!active||!stream?.getAudioTracks().some(t=>t.readyState==='live')||!tracked||recording||!!recorder||loadingModel||fetchingPreset||!canvas.captureStream||!window.MediaRecorder;
 $('stop').disabled=!recording;$('off').disabled=!active&&!scripted&&!starting;
 $('start').hidden=active||!!scripted||recording;
 $('calibrate').hidden=!active||recording;
 $('record').hidden=!active||recording;
 $('stop').hidden=!recording;
 $('off').hidden=(!active&&!scripted&&!starting)||recording;
 $('camera-reference').hidden=!active&&!starting;
 $('body-status').hidden=!active;
 $('hands-status').hidden=!active;
 $('model').disabled=active||starting||!!recorder||loadingModel||fetchingPreset;$('default').disabled=active||starting||!!recorder||loadingModel||fetchingPreset;$('character').disabled=active||starting||!!recorder||loadingModel||fetchingPreset;$('quality').disabled=!!recorder||!!blob;$('noise').disabled=active||starting;$('echo').disabled=active||starting;$('demo').disabled=!rig||!!recorder||loadingModel||fetchingPreset||!!stream;$('jaw-test').disabled=!rig||!!recorder||loadingModel||fetchingPreset||!!stream;$('body').disabled=!rig?.bodyRig||active||starting||!!recorder||$('capture-mode').value==='face';$('hands').disabled=!rig?.handRig||active||starting||!!recorder||$('capture-mode').value!=='full';$('gesture-test').disabled=!rig?.handRig||active||starting||!!recorder||loadingModel||fetchingPreset;$('face-test').disabled=!rig||active||starting||!!recorder||loadingModel||fetchingPreset;$('camera-toggle').disabled=!active;$('capture-mode').disabled=active||starting||!!recorder;
 for(const b of document.querySelectorAll('[data-live-shot]'))b.disabled=!rig||!!recorder;
 $('angle').disabled=!rig||!!recorder;$('zoom').disabled=!rig||!!recorder;$('camera-reset').disabled=!rig||!!recorder;
 $('key-mode').disabled=!!recorder||!!blob;$('color').disabled=$('key-mode').checked||!!recorder;$('framing').disabled=!!recorder;platform.disabled=!!recorder||!!blob;aspect.disabled=!!recorder||!!blob;
}
function aspectOptions(){
 const permitted=platform.value==='tiktok'?['9:16']:Object.keys(FORMATS);
 for(const o of aspect.options)o.disabled=!permitted.includes(o.value);
 if(!permitted.includes(aspect.value))aspect.value='9:16';
 resize();
}
function syncShot(){
 const mode=$('framing').value;
 const labels={close:'Rostro',portrait:'Cabeza y hombros',gesture:'Torso y manos',full:'De pies a cabeza'};
 $('shot-description').textContent=labels[mode]??labels.gesture;
 for(const b of document.querySelectorAll('[data-live-shot]'))b.setAttribute('aria-pressed',String(b.dataset.liveShot===mode));
 canvas.dataset.framing=mode;canvas.dataset.angle=$('angle').value;
}
function frameCamera(){
 syncShot();if(!rig||!camera)return;
 rig.group.updateMatrixWorld(true);
 const box=new THREE.Box3().setFromObject(rig.group),size=box.getSize(new THREE.Vector3()),center=box.getCenter(new THREE.Vector3()),tan=Math.tan(camera.fov*Math.PI/360);
 const mode=$('framing').value,angle=shotYaw($('angle').value);
 let distance,targetY;
 if(rig.faceCenter&&mode!=='full'){
  center.copy(rig.faceCenter);
  const height=rig.height||size.y,frame=presenterFrame(height,camera.aspect,mode);
  // Orbit around the skull rather than the front surface, keeping profile shots centered.
  center.z-=height*.055;
  distance=frame.height/(2*tan)+height*.075;
  targetY=center.y-frame.offset;
 }else{
  distance=Math.max(.6,size.y*.58/tan,Math.max(size.x,size.z)*.58/(tan*camera.aspect))+Math.max(size.z,size.x)*.5;
  targetY=center.y;
 }
 camera.position.set(center.x+Math.sin(angle)*distance,targetY,center.z+Math.cos(angle)*distance);
 camera.lookAt(center.x,targetY,center.z);camera.updateProjectionMatrix();
}
function resize(){if(!renderer||recorder)return;const [w,h]=FORMATS[aspect.value]??FORMATS['9:16'];renderer.setSize(w,h,false);camera.aspect=w/h;frameCamera();render();}
function render(){if(!renderer)return;camera.zoom=Number($('zoom').value);camera.updateProjectionMatrix();scene.background.set($('key-mode').checked?'#00ff00':$('color').value);renderer.toneMappingExposure=Number($('exposure').value);renderer.render(scene,camera);}
function material(color,roughness=.65){return new THREE.MeshStandardMaterial({color,roughness});}
function ellipsoid(parent,geo,mat,xyz,scale){const m=new THREE.Mesh(geo,mat);m.position.set(...xyz);m.scale.set(...scale);parent.add(m);return m;}
function buildCharacter(){return buildStylizedCharacter(THREE,$('character').value);}
function dispose(root){const geo=new Set(),mats=new Set(),textures=new Set();root.traverse(o=>{if(o.geometry)geo.add(o.geometry);for(const m of Array.isArray(o.material)?o.material:o.material?[o.material]:[]){mats.add(m);for(const v of Object.values(m))if(v?.isTexture)textures.add(v);}});for(const t of textures)t.dispose();for(const m of mats)m.dispose();for(const g of geo)g.dispose();}
async function useOriginal(){
 if(stream||starting||loadingModel||recorder||fetchingPreset)return;
 const preset=$('character').value;if(['studio-woman','studio-man','cartoon','ogre','dog'].includes(preset)){scene.remove(rig.group);if(imported){dispose(imported.group);imported=null;}if(original){scene.remove(original.group);dispose(original.group);}original=buildCharacter();rig=original;scene.add(original.group);canvas.dataset.presenter=preset;$('rig-status').textContent='Personaje estilizado · articulación procedural';$('capabilities').textContent='Mirada, parpadeo, cejas, labios, dientes y lengua visibles · tronco, hombros, codos, muñecas y dedos articulados · piernas compatibles con captura de cuerpo entero.';bodyNeutral=null;bodyCurrent=null;frameCamera();render();buttons();say('Personaje estilizado listo. Prueba el plano medio y las expresiones.');return;}
 fetchingPreset=true;buttons();say('Cargando personaje humano '+preset+'…');
 try{
  const files={female:'human-female.glb',male:'human-male.glb','anime-female':'anime-female.vrm','anime-male':'anime-male.vrm'};
  if(!files[preset])throw Error('Personaje no reconocido.');
  const r=await fetch('./vendor/avatar-live/characters/'+files[preset],{cache:'force-cache'});
  if(!r.ok)throw Error('El personaje humano no está instalado. Revisa el despliegue.');
  const model=await r.blob();fetchingPreset=false;
  await loadModel(model,preset);
 }catch(e){say(e.message||'No se pudo cargar el personaje incluido.');}
 finally{fetchingPreset=false;buttons();}
}
async function loadModel(file,bundled=false){
 if(!file||!renderer||stream||starting||recorder||loadingModel)return;loadingModel=true;buttons();say('Preparando modelo 3D local…');let loaded=null;
 try{
  if(file.size>MAX_MODEL_BYTES)throw Error('Modelo superior a 150 MiB.');
  const bytes=await file.arrayBuffer(),spec=validateGlb(bytes),isVrm=!!(spec.extensions?.VRM||spec.extensions?.VRMC_vrm),budget=modelBudget(spec);
  say('Cargando '+budget.meshes+' mallas · geometría estimada '+budget.geometryMiB+' MiB…');
  const manager=new THREE.LoadingManager();manager.setURLModifier(u=>{if(!u.startsWith('blob:')&&!u.startsWith('data:'))throw Error('Recurso externo no permitido.');return u;});
  const loader=new GLTFLoader(manager);
  const used=spec.extensionsUsed??[];
  let draco=null;
  if(used.includes('KHR_draco_mesh_compression')||(spec.extensionsRequired??[]).includes('KHR_draco_mesh_compression')){
   const {DRACOLoader}=await import('three/addons/loaders/DRACOLoader.js');
   draco=new DRACOLoader();draco.setWorkerLimit(2);draco.setDecoderPath('./vendor/avatar-live/three/examples/jsm/libs/draco/gltf/');loader.setDRACOLoader(draco);
  }
  if(used.includes('EXT_meshopt_compression')||(spec.extensionsRequired??[]).includes('EXT_meshopt_compression')){
   const {MeshoptDecoder}=await import('three/addons/libs/meshopt_decoder.module.js');loader.setMeshoptDecoder(MeshoptDecoder);
  }
  let VRMUtils=null;
  if(isVrm){const lib=await import('@pixiv/three-vrm');VRMUtils=lib.VRMUtils;loader.register(parser=>new lib.VRMLoaderPlugin(parser));}
  let gltf;try{gltf=await loader.parseAsync(bytes,'');}finally{draco?.dispose();}
  loaded=gltf.scene;const vrm=gltf.userData.vrm;
  if(isVrm&&!vrm)throw Error('El archivo VRM no contiene una identidad humanoide compatible.');
  if(vrm){VRMUtils.rotateVRM0(vrm);vrm.update(0);loaded=vrm.scene;}
  const morphs=[],vowels=[],keys=new Set();let head=null,jawBone=null;
  loaded.traverse(o=>{if(!head&&o.isBone&&/(?:^|[\s:_.-])(?:head|cabeza)$/i.test(o.name))head=o;if(!jawBone&&o.isBone&&/(?:^|[\s:_.-])jaw(?:bone)?$/i.test(o.name))jawBone=o;
   if(o.morphTargetDictionary&&o.morphTargetInfluences){const vb=visemeBindings(o.morphTargetDictionary);for(const {index,key} of vb)vowels.push([o,index,key]);const used=new Set(vb.map(x=>x.index));for(const {key:k,index:i} of morphBindings(o.morphTargetDictionary)){keys.add(k);if(!used.has(i))morphs.push([o,i,k]);}}});
  const em=vrm?.expressionManager;const customExpressions=expressionBindings(Object.keys(em?.expressionMap??{}));const customKeys=new Set(customExpressions.map(x=>x.key));const hasJawExpression=customKeys.has('jawopen'),hasPreset=!!em?.getExpression('aa')||hasJawExpression;
  if(!hasPreset&&!keys.has('jawopen')&&!jawBone)throw Error('Modelo sin apertura de boca reconocida. Usa un VRM con expresión aa o un GLB con jawOpen, mouthOpen, viseme_aa o hueso Jaw.');
  const textures=new Set();let pixels=0;loaded.traverse(o=>{for(const m of Array.isArray(o.material)?o.material:o.material?[o.material]:[]){for(const t of Object.values(m)){if(!t?.isTexture||textures.has(t))continue;textures.add(t);const im=t.image;if(im?.width&&im?.height){pixels+=im.width*im.height;if(im.width>8192||im.height>8192)throw Error('Textura superior a 8192 píxeles por lado. Reduce esa textura.');}}}});if(pixels>96*1024*1024)throw Error('Texturas demasiado grandes en conjunto (más de 96 megapíxeles). Reduce las texturas.');
  const group=new THREE.Group(),box=new THREE.Box3().setFromObject(loaded),size=box.getSize(new THREE.Vector3()),center=box.getCenter(new THREE.Vector3());
  if(!Number.isFinite(size.y)||size.y<.001||!Number.isFinite(center.x))throw Error('Geometría no válida.');
  const scale=1.95/size.y;loaded.scale.multiplyScalar(scale);loaded.position.sub(center.multiplyScalar(scale));group.add(loaded);
  if(!head)loaded.traverse(o=>{if(!head&&o.isBone&&['bip01head','mixamorighead','head','cabeza'].includes(keyName(o.name)))head=o;});
  const rawHead=vrm?.humanoid?.getRawBoneNode('head')??head;
  const bone=vrm?.humanoid?.getNormalizedBoneNode('head')??head??loaded,rest=bone.quaternion.clone(),jawRest=jawBone?.quaternion.clone();
  // Resolve the actual face surface, not the normalized VRM control rig or whole-body bounds.
  group.updateMatrixWorld(true);
  const faceBox=new THREE.Box3(),vertex=new THREE.Vector3();
  if(rawHead||bundled)loaded.traverse(o=>{
   if(!o.isMesh||!o.getVertexPosition||!o.morphTargetDictionary)return;
   for(const name of ['jawOpen','eyeBlinkLeft','eyeBlinkRight']){
    const idx=Object.entries(o.morphTargetDictionary).find(([k])=>keyName(k)===keyName(name))?.[1];
    const attr=o.geometry.morphAttributes.position?.[idx];if(!attr)continue;
    const stride=Math.max(1,Math.floor(attr.count/180000));
    for(let i=0;i<attr.count;i+=stride){if(Math.abs(attr.getX(i))+Math.abs(attr.getY(i))+Math.abs(attr.getZ(i))<1e-4)continue;faceBox.expandByPoint(o.localToWorld(o.getVertexPosition(i,vertex)));}
   }
  });
  const whole=new THREE.Box3().setFromObject(group),height=whole.getSize(new THREE.Vector3()).y;
  let faceCenter=null;
  if(!faceBox.isEmpty()&&faceBox.getSize(new THREE.Vector3()).y<height*.35)faceCenter=faceBox.getCenter(new THREE.Vector3());
  else if(rawHead){faceCenter=rawHead.getWorldPosition(new THREE.Vector3());faceCenter.y=Math.max(faceCenter.y,whole.max.y-height*.13);}
  const limbRests=new Map(),bones=new Map(),headWorldRest=bone.getWorldQuaternion(new THREE.Quaternion());
  loaded.traverse(o=>{if(o.isBone)bones.set(keyName(o.name),o);});
  function resolveBone(name){
   if(vrm)return vrm.humanoid.getNormalizedBoneNode(name);
   const side=name.startsWith('left')?'l':'r',part=name.replace(/^(left|right)/,'');
   const suffix={UpperArm:'upperarm',LowerArm:'forearm',Hand:'hand',Shoulder:'clavicle',UpperLeg:'thigh',LowerLeg:'calf',Foot:'foot'}[part];
   const mix={UpperArm:'arm',LowerArm:'forearm',Hand:'hand',Shoulder:'shoulder',UpperLeg:'upleg',LowerLeg:'leg',Foot:'foot'}[part];
   return bones.get(keyName(name))??bones.get('bip01'+side+suffix)??bones.get('mixamorig'+(side==='l'?'left':'right')+mix)??null;
  }
  for(const [name,child] of POSE_SEGMENTS){const b=resolveBone(name),end=resolveBone(child);if(b&&end){const dir=end.getWorldPosition(new THREE.Vector3()).sub(b.getWorldPosition(new THREE.Vector3()));limbRests.set(name,{b,end,rest:b.quaternion.clone(),side:Math.sign(dir.x)||(name.startsWith('left')?1:-1)});}}
  const target=new THREE.Vector3(),from=new THREE.Vector3(),pos=new THREE.Vector3(),parentQ=new THREE.Quaternion(),q=new THREE.Quaternion();
  const torsoBone=vrm?.humanoid?.getNormalizedBoneNode('chest')??vrm?.humanoid?.getNormalizedBoneNode('spine')??['chest','upperchest','spine2','spine1','spine','bip01spine2','bip01spine1','bip01spine','mixamorigspine2'].map(k=>bones.get(k)).find(Boolean);const torsoRest=torsoBone?.quaternion.clone(),groupRest=group.quaternion.clone();
  const hips=vrm?.humanoid?.getNormalizedBoneNode('hips')??['hips','pelvis','hip','bip01pelvis','mixamorighips'].map(k=>bones.get(k)).find(Boolean);
  const hipsRest=hips?.quaternion.clone();const footControls=[];
  for(const side of ['left','right']){const foot=resolveBone(side+'Foot');if(foot)footControls.push({side,b:foot,rest:foot.quaternion.clone(),world:foot.getWorldQuaternion(new THREE.Quaternion())});}
  function animatePelvis(p,dt){if(!hips)return;const a=p.pelvis??{},rotation=new THREE.Quaternion().setFromEuler(new THREE.Euler(0,a.yaw??0,a.roll??0));if(hips.parent){const pq=hips.parent.getWorldQuaternion(new THREE.Quaternion());rotation.premultiply(pq.clone().invert()).multiply(pq);}hips.quaternion.slerp(hipsRest.clone().premultiply(rotation),dt?temporalAlpha(dt,.12):1);hips.updateWorldMatrix(true,true);}
  function animateFeet(p,dt){for(const f of footControls){const a=p.feet?.[f.side]??{},rotation=new THREE.Quaternion().setFromEuler(new THREE.Euler(a.pitch??0,a.yaw??0,0));const tracked=p.feet?.[f.side]?.observed;let goal=f.rest;if(tracked&&f.b.parent)goal=f.b.parent.getWorldQuaternion(new THREE.Quaternion()).invert().multiply(rotation.multiply(f.world.clone()));f.b.quaternion.slerp(goal,dt?temporalAlpha(dt,.10):1);f.b.updateWorldMatrix(true,true);}}
  function animateTorso(p){const a=p.torso??{yaw:0,roll:0},h=hips?(p.pelvis??{}):{};const r=new THREE.Quaternion().setFromEuler(new THREE.Euler(a.pitch??0,(a.yaw??0)-(h.yaw??0),(a.roll??0)-(h.roll??0)));if(torsoBone){if(torsoBone.parent){const pq=torsoBone.parent.getWorldQuaternion(new THREE.Quaternion());r.premultiply(pq.clone().invert()).multiply(pq);}torsoBone.quaternion.copy(torsoRest).premultiply(r);}else{group.quaternion.copy(groupRest).premultiply(r);}group.updateMatrixWorld(true);}

  // Independent partial hand rigs, including Rocketbox, VRM and Mixamo aliases.
  const handRigs={},clavicles=[];
  for(const side of ['left','right']){
   const wrist=resolveBone(side+'Hand'),clavicle=resolveBone(side+'Shoulder');
   if(clavicle)clavicles.push({side,b:clavicle,rest:clavicle.quaternion.clone()});
   if(!wrist)continue;
   const fingers=[];
   for(let f=0;f<FINGERS.length;f++){
    const name=FINGERS[f],chain=[];
    for(let k=0;k<3;k++){
     const vrmPart=name==='Thumb'?['Metacarpal','Proximal','Distal'][k]:['Proximal','Intermediate','Distal'][k];
     const b=vrm?.humanoid?.getNormalizedBoneNode(side+name+vrmPart)??fingerCandidates(side,name,k).map(x=>bones.get(x)).find(Boolean);
     if(b)chain[k]=b;
    }
    for(let k=0;k<3;k++){
     const b=chain[k];if(!b)continue;
     const child=chain[k+1],axis=new THREE.Vector3();
     b.updateWorldMatrix(true,true);
     if(child){b.worldToLocal(child.getWorldPosition(axis));}
     else if(chain[k-1]){b.worldToLocal(chain[k-1].getWorldPosition(axis));axis.negate();}
     else continue;
     if(axis.lengthSq()<1e-10)continue;
     fingers.push({b,rest:b.quaternion.clone(),axis:axis.normalize(),a:1+f*4+k,bIndex:2+f*4+k});
    }
   }
   const index=fingers.find(f=>f.a===5)?.b,middle=fingers.find(f=>f.a===9)?.b,little=fingers.find(f=>f.a===17)?.b;
   let localBasis=null;
   if(index&&middle&&little){
    wrist.updateWorldMatrix(true,true);
    const i=wrist.worldToLocal(index.getWorldPosition(new THREE.Vector3())),m=wrist.worldToLocal(middle.getWorldPosition(new THREE.Vector3())),l=wrist.worldToLocal(little.getWorldPosition(new THREE.Vector3()));
    const forward=m.normalize(),across=i.sub(l).normalize(),normal=new THREE.Vector3().crossVectors(across,forward).normalize(),right=new THREE.Vector3().crossVectors(forward,normal).normalize();
    if(normal.lengthSq()>.5)localBasis=new THREE.Quaternion().setFromRotationMatrix(new THREE.Matrix4().makeBasis(right,forward,normal));
   }
   if(fingers.length||localBasis)handRigs[side]={wrist,rest:wrist.quaternion.clone(),fingers,localBasis};
  }
  function animateShoulders(p,dt){
   for(const l of clavicles){
    const lift=p.shoulders?.[l.side]??0,sign=l.side==='left'?1:-1;
    const r=new THREE.Quaternion().setFromEuler(new THREE.Euler(0,0,sign*lift));
    if(l.b.parent){const pq=l.b.parent.getWorldQuaternion(new THREE.Quaternion());r.premultiply(pq.clone().invert()).multiply(pq);}
    l.b.quaternion.slerp(l.rest.clone().premultiply(r),dt?temporalAlpha(dt,.11):1);l.b.updateWorldMatrix(true,true);
   }
  }
  function animateHands(p,dt){
   const alpha=dt?temporalAlpha(dt,.075):1;
   for(const [side,h] of Object.entries(handRigs)){
    const points=p.hands?.[side],basis=palmBasis(points);
    let goal=h.rest.clone();
    if(basis&&h.localBasis&&h.wrist.parent){
     const vectors=basis.map(a=>new THREE.Vector3(...a));
     const world=new THREE.Quaternion().setFromRotationMatrix(new THREE.Matrix4().makeBasis(...vectors)).multiply(h.localBasis.clone().invert());
     goal=h.wrist.parent.getWorldQuaternion(new THREE.Quaternion()).invert().multiply(world);
     const angle=h.rest.angleTo(goal);if(angle>2.65)goal=h.rest.clone().slerp(goal,2.65/angle);
    }
    h.wrist.quaternion.slerp(goal,alpha);h.wrist.updateWorldMatrix(true,true);
    for(const f of h.fingers){
     const dir=handDirection(points,f.a,f.bIndex),previous=f.b.quaternion.clone();
     f.b.quaternion.copy(f.rest);f.b.updateWorldMatrix(true,true);
     if(dir&&f.b.parent){
      const pq=f.b.parent.getWorldQuaternion(new THREE.Quaternion()).invert();
      const from=f.axis.clone().applyQuaternion(f.rest).normalize(),to=new THREE.Vector3(...dir).applyQuaternion(pq).normalize();
      const rot=new THREE.Quaternion().setFromUnitVectors(from,to);
      const angle=rot.angleTo(new THREE.Quaternion());if(angle>1.45)rot.slerp(new THREE.Quaternion(),1-1.45/angle);
      f.b.quaternion.premultiply(rot);
     }
     const target=f.b.quaternion.clone();f.b.quaternion.copy(previous).slerp(target,alpha);f.b.updateWorldMatrix(true,true);
    }
   }
  }
  const eyeControls=[];
  for(const side of ['left','right']){
   const l=side==='left',eye=vrm?.humanoid?.getRawBoneNode(side+'Eye')??bones.get(l?'bip01leye':'bip01reye')??bones.get(side+'eye')??bones.get('eye'+(l?'l':'r'));
   const horizontal=keys.has('eyelookin'+side)&&keys.has('eyelookout'+side),vertical=keys.has('eyelookup'+side)&&keys.has('eyelookdown'+side);
   if(eye)eyeControls.push({eye,rest:eye.quaternion.clone(),horizontal:!em&&horizontal,vertical:!em&&vertical});
  }
  const vrmGaze=!!em&&['lookLeft','lookRight','lookUp','lookDown'].every(k=>em.getExpression(k));
  function aimEyes(v){
   if(vrmGaze)return;
   const g=gazeVector(v);
   for(const e of eyeControls){
    if(e.horizontal&&e.vertical)continue;
    const r=new THREE.Quaternion().setFromEuler(new THREE.Euler(e.vertical?0:-g.y*.38,e.horizontal?0:g.x*.42,0));
    if(e.eye.parent){e.eye.parent.getWorldQuaternion(parentQ);r.premultiply(parentQ.clone().invert()).multiply(parentQ);}
    e.eye.quaternion.copy(e.rest).premultiply(r);
   }
  }
  const capabilities={tongue:keys.has('tongueout')||!!em?.getExpression('tongueOut')||!!em?.getExpression('tongueout'),gaze:vrmGaze||eyeControls.length>0||keys.has('eyelookinleft')&&keys.has('eyelookinright'),emotion:!!em?.getExpression('happy')||keys.has('mouthsmileleft')||keys.has('browinnerup'),blink:!!em?.getExpression('blink')||keys.has('eyeblinkleft')||keys.has('eyeblinkright'),vowels:vowels.length>0||!!em?.getExpression('aa')};

  function animateLimbs(p,dt){
   for(const [name,,a,b] of POSE_SEGMENTS){
    const l=limbRests.get(name);if(!l)continue;
    const previous=l.b.quaternion.clone();
    const dir=(name.includes('Leg')&&$('framing').value!=='full'?null:poseDirection(p.body,a,b))??restArmDirection(name,l.side);
    l.b.quaternion.copy(l.rest);l.b.updateWorldMatrix(true,true);
    if(dir&&l.b.parent){
     l.b.parent.getWorldQuaternion(parentQ).invert();
     l.b.getWorldPosition(pos);l.end.getWorldPosition(from).sub(pos).applyQuaternion(parentQ).normalize();
     target.set(...dir).applyQuaternion(parentQ).normalize();
     if(from.lengthSq()>.5){q.setFromUnitVectors(from,target);l.b.quaternion.premultiply(q);}
    }
    const goal=l.b.quaternion.clone();l.b.quaternion.copy(previous).slerp(goal,dt?temporalAlpha(dt,.105):1);l.b.updateWorldMatrix(true,true);
   }
  }
  const directKeys=em?[...customKeys]:[...keys];const approximate=[];if(em?.getExpression('aa')||(!em&&vowels.length)||jawBone)approximate.push('jawopen','mouthpucker','mouthfunnel');if(em?.getExpression('blink'))approximate.push('eyeblinkleft','eyeblinkright');if(em?.getExpression('blinkLeft'))approximate.push('eyeblinkleft');if(em?.getExpression('blinkRight'))approximate.push('eyeblinkright');if(eyeControls.length||vrmGaze)for(const k of FACIAL_KEYS)if(k.startsWith('eyelook'))approximate.push(k);const coverage=facialCoverage(directKeys,approximate);const next={group,coverage,bodyCoverage:bodyRigCoverage([...limbRests.keys()],footControls.map(f=>f.side),hips,clavicles.map(c=>c.side),Object.fromEntries(Object.entries(handRigs).map(([s,h])=>[s,h.fingers.length]))),nativeFace:coverage.filter(x=>x.mode==='direct').length>=48,hasMouth:true,bodyRig:!!torsoBone||limbRests.size>0||!!rawHead,handRig:Object.keys(handRigs).length>0,capabilities,faceCenter,height,apply(v,p,dt=0){
   if(em){const values=vrmFace(v);if(vrmGaze){const g=gazeVector(v);Object.assign(values,{lookLeft:Math.max(0,g.x),lookRight:Math.max(0,-g.x),lookUp:Math.max(0,g.y),lookDown:Math.max(0,-g.y)});}
    if(customKeys.has('mouthsmileleft')||customKeys.has('mouthsmileright'))values.happy=0;
    if(customKeys.has('browinnerup'))values.surprised=0;
    if(customKeys.has('browdownleft')||customKeys.has('browdownright'))values.angry=0;
    if(customKeys.has('mouthfrownleft')||customKeys.has('mouthfrownright'))values.sad=0;
    if(hasJawExpression)for(const k of ['aa','ih','ou','ee','oh'])values[k]=0;
    const left=customKeys.has('eyeblinkleft'),right=customKeys.has('eyeblinkright');
    if(left||right||em.getExpression('blinkLeft')&&em.getExpression('blinkRight'))values.blink=0;
    else if(em.getExpression('blink')){values.blinkLeft=0;values.blinkRight=0;}
    if(left)values.blinkLeft=0;if(right)values.blinkRight=0;
    if([...customKeys].some(k=>k.startsWith('eyelook')))for(const k of ['lookLeft','lookRight','lookUp','lookDown'])values[k]=0;
    for(const [k,value] of Object.entries(values))if(em.getExpression(k))em.setValue(k,clamp(value));
    for(const {name,key} of customExpressions)em.setValue(name,clamp(v[key]??0));
   }else{for(const [o,i,k] of morphs)o.morphTargetInfluences[i]=clamp(v[k]??0);const weights=vowelWeights(v);for(const [o,i,k] of vowels)o.morphTargetInfluences[i]=clamp(weights[k]??0);}
   if(jawBone&&!hasPreset&&!keys.has('jawopen'))jawBone.quaternion.copy(jawRest).multiply(new THREE.Quaternion().setFromEuler(new THREE.Euler(clamp(v.jawopen??0)*.35,0,0)));
   animatePelvis(p,dt);animateTorso(p);animateShoulders(p,dt);
   // Head rotation in camera/world axes, converted into parent-local space.
   const rotation=new THREE.Quaternion().setFromEuler(new THREE.Euler(p.pitch,-p.yaw,-p.roll));
   if(bone.parent){bone.parent.getWorldQuaternion(parentQ);if(rawHead){bone.quaternion.copy(parentQ.clone().invert().multiply(rotation).multiply(headWorldRest));}else{rotation.premultiply(parentQ.clone().invert()).multiply(parentQ);bone.quaternion.copy(rest).premultiply(rotation);}}else bone.quaternion.copy(rest).premultiply(rotation);
   if(limbRests.size)animateLimbs(p,dt);animateFeet(p,dt);animateHands(p,dt);vrm?.update(dt);group.updateMatrixWorld(true);aimEyes(v);
  }};
  scene.remove(rig.group);if(imported)dispose(imported.group);imported=next;rig=next;scene.add(group);loaded=null;canvas.dataset.presenter=typeof bundled==='string'?bundled:'custom';$('jaw-test').value='0';neutralValues={};lastValues={};state.values=Object.create(null);calibrationSamples=[];lastTrackedAt=0;for(let i=0;i<30;i++)rig.apply({}, {yaw:0,pitch:0,roll:0,body:null},0);$('rig-status').textContent=(torsoBone?'Rostro + tronco articulado':limbRests.size?'Rostro + articulaciones parciales':'Rostro animable · inclinación general')+' · '+keys.size+' controles reconocidos · '+(em?'VRM':keys.has('jawopen')?'GLB facial':'Mandíbula');$('capabilities').textContent=['Mirada: '+(capabilities.gaze?'compatible':'sin controles reconocidos'),'Parpadeo: '+(capabilities.blink?'compatible':'limitado'),'Expresión: '+(capabilities.emotion?'compatible':'limitada'),'Boca: '+(capabilities.vowels?'formas vocálicas':'mandíbula / controles faciales'),'Lengua: '+(capabilities.tongue?'control reconocido':'sin control de lengua reconocido')+' (la geometría depende del modelo)','Manos: '+(Object.keys(handRigs).length?Object.values(handRigs).map(h=>h.fingers.length).join(' + ')+' articulaciones de dedos':'sin rig compatible'),'Hombros: '+clavicles.length+' clavículas'].join(' · ');say((bundled?'Personaje incluido · ': 'Personaje ')+(isVrm?'VRM':'GLB')+' importado · '+budget.meshes+' mallas · '+budget.geometryMiB+' MiB de geometría estimada. '+(budget.heavy?'Modelo avanzado: el rendimiento depende de tu GPU. ':'')+'Prueba las expresiones antes de grabar.');frameCamera();render();
 }catch(e){if(loaded)dispose(loaded);say(e.message||'No se pudo cargar el personaje.');}finally{loadingModel=false;buttons();}
}
function animate(now){
 raf=requestAnimationFrame(animate);
 const dt=lastRenderAt?Math.min(.1,(now-lastRenderAt)/1000):1/60;lastRenderAt=now;
 if(stream&&video.readyState>=2&&landmarker&&now-lastDetect>=32&&video.currentTime!==lastFrame){
  lastDetect=now;lastFrame=video.currentTime;
  try{
   const r=landmarker.detectForVideo(video,now);faceFailures=0;const pose=faceMatrixPose(r.facialTransformationMatrixes?.[0])??facePose(r.faceLandmarks?.[0]);
   tracked=!!pose||trackingFresh(lastTrackedAt,now,180);
   if(pose){
    const sampleDt=lastTrackedAt?Math.min(.15,(now-lastTrackedAt)/1000):.05;lastTrackedAt=now;
    lastPose=pose;neutral??=pose;const p=deltaPose(pose,neutral);
    for(const k of ['yaw','pitch','roll'])state[k]=smooth(state[k],p[k],temporalAlpha(sampleDt,.075));
    lastValues=faceValues(r,video.videoWidth/Math.max(1,video.videoHeight));
    calibrationSamples.push({...lastValues});if(calibrationSamples.length>12)calibrationSamples.shift();
    const values=rig?.nativeFace?nativeFaceValues(lastValues,neutralValues,Number($('strength').value),Number($('jaw-limit').value)):naturalFace(lastValues,neutralValues,Number($('strength').value),Number($('jaw-limit').value),{faithful:true});
    state.values=smoothPerformance(state.values,values,sampleDt,Number($('smoothing').value));
   }else if(!tracked){lastPose=null;calibrationSamples=[];} // tolerate short detector gaps; relax only after the grace period
   $('jaw-meter').value=tracked?Math.round((state.values.jawopen??0)*100):0;$('jaw-value').textContent=$('jaw-meter').value+' %';setText($('indicator'),tracked?'Rostro detectado · procesamiento local':'No se detecta el rostro');buttons();
  }catch(e){faceFailures++;if(faceFailures===3)say('Rostro temporalmente no disponible. El cuerpo, las manos y el audio continúan; se reintentará el seguimiento facial.');}
 }
 const bodyDue=stream&&bodyEnabled&&poseLandmarker&&rig?.bodyRig&&video.readyState>=2&&now-lastBody>=65&&video.currentTime!==lastBodyFrame;
 const handDue=stream&&handsEnabled&&handLandmarker&&rig?.handRig&&video.readyState>=2&&now-lastHands>=65&&video.currentTime!==lastHandFrame;
 // Schedule at most one auxiliary detector per frame, fairly. Never starve
 // hand tracking because a CPU facial inference took longer than expected.
 const runBody=nextAuxiliary(now,lastBody,lastHands,bodyDue,handDue)==='body';
 if(runBody){lastBody=now;lastBodyFrame=video.currentTime;try{const result=poseLandmarker.detectForVideo(video,now);const observed=result.worldLandmarks?.[0]??[];retainTracked(jointCache,observed,now,180,observedPosePoint);bodyPoints=observed;poseImage=result.landmarks?.[0]??null;bodyCurrent=torsoPose(bodyPoints);shoulderCurrent=shoulderLift(bodyPoints);if(shoulderCurrent)shoulderNeutral??=shoulderCurrent;if(bodyCurrent)bodyNeutral??=bodyCurrent;}catch{bodyPoints=null;bodyEnabled=false;say('Seguimiento corporal detenido; el rostro sigue disponible.');}}state.body=bodyEnabled?retainTracked(jointCache,{},now,180,observedPosePoint):null;const pelvis=pelvisPose(state.body);if(pelvis)pelvisNeutral??=pelvis;const pelvicTarget=pelvisDelta(pelvis,pelvisNeutral);for(const k of ['yaw','roll'])state.pelvis[k]=smooth(state.pelvis[k],pelvicTarget[k],temporalAlpha(dt,.12));
 for(const side of ['left','right']){const foot=footPose(state.body,side);if(foot)feetNeutral[side]??=foot;const goal=footDelta(foot,feetNeutral[side]);for(const k of ['yaw','pitch'])state.feet[side][k]=smooth(state.feet[side][k],goal[k],temporalAlpha(dt,.10));state.feet[side].observed=!!foot&&!!feetNeutral[side]&&$('framing').value==='full';}
 const shoulderTarget=shoulderDelta(trackingFresh(lastBody,now,180)?shoulderCurrent:null,shoulderNeutral);for(const k of ['left','right'])state.shoulders[k]=smooth(state.shoulders[k],shoulderTarget[k],temporalAlpha(dt,.11));const bodyTarget=torsoDelta(trackingFresh(lastBody,now,180)?bodyCurrent:null,bodyNeutral);for(const k of ['yaw','roll','pitch'])state.torso[k]=smooth(state.torso[k]??0,bodyTarget[k],temporalAlpha(dt,.14));setText($('body-status'),!stream?'Cuerpo: cámara apagada':!bodyEnabled?'Cuerpo: desactivado o no compatible':Object.keys(state.body??{}).length?(()=>{const c=captureCoverage(state.body,state.hands,tracked);return 'Brazos: '+c.arms+'/4 segmentos · piernas: '+c.legs+'/4 · pies: '+c.feet+'/2 · pelvis: '+(c.pelvis?'visible':'fuera de plano');})():'Cuerpo: muestra hombros y brazos');
 if(handDue&&!runBody){
  lastHands=now;lastHandFrame=video.currentTime;
  try{for(const side of Object.keys(wristHistory))if(!trackingFresh(wristAt[side],now,220))delete wristHistory[side];handPoints=handAssignments(handLandmarker.detectForVideo(video,now),now-lastBody<220?poseImage:null,wristHistory);for(const side of Object.keys(handPoints))wristAt[side]=now;retainTracked(handCache,handPoints,now,180,p=>p?.length===21&&!!palmBasis(p));}
  catch{handPoints={};handsEnabled=false;say('Seguimiento de manos interrumpido. Rostro y cuerpo siguen disponibles.');}
 }
 state.hands=handsEnabled?retainTracked(handCache,{},now,180,p=>p?.length===21):{};
 setText($('hands-status'),!stream?'Manos: cámara apagada':!handsEnabled?'Manos: desactivadas o no compatibles':Object.keys(state.hands).length?'Manos: '+['left','right'].filter(s=>state.hands[s]).map(s=>s==='left'?'izquierda':'derecha').join(' y '):'Manos: muéstralas dentro del encuadre');
 if(scripted){
  scripted.analyser.getFloatTimeDomainData(scripted.samples);
  scripted.analyser.getFloatFrequencyData(scripted.bins);
  const t=scripted.context.currentTime-scripted.start;
  const performance=scripted.performance=scriptedPerformance(scripted.samples,scripted.bins,scripted.context.sampleRate,t,dt,scripted.performance);
  state.values=smoothPerformance(state.values,performance.values,dt,.42);
  const pose={...performance.pose,...spokenGesture(t,performance.level,$('delivery').value,performance.accent)};
  const f=directPerformance(state.values,pose,{delivery:$('delivery').value,contact:Number($('contact').value),cameraYaw:shotYaw($('angle').value)});
  rig?.apply(f.values,f.pose,dt);$('jaw-meter').value=Math.round((state.values.jawopen??0)*100);$('jaw-value').textContent=$('jaw-meter').value+' %';render();
 }else if(stream||recorder){if(now-lastTrackedAt>350){if(tracked){tracked=false;lastPose=null;calibrationSamples=[];$('indicator').textContent='Seguimiento interrumpido · rostro en reposo';buttons();}state.values=smoothPerformance(state.values,{},dt);for(const k of ['yaw','pitch','roll'])state[k]=smooth(state[k],0,temporalAlpha(dt,.2));}const f=directPerformance(state.values,state,{delivery:tracked?$('delivery').value:'natural',contact:tracked?Number($('contact').value):0,cameraYaw:shotYaw($('angle').value)});rig?.apply(f.values,f.pose,dt);render();if(audioAnalyser&&now-lastMeter>100){lastMeter=now;audioAnalyser.getFloatTimeDomainData(audioBuffer);let peak=0;for(const sample of audioBuffer)peak=Math.max(peak,Math.abs(sample));$('audio-meter').value=Math.round(peak*100);$('audio-value').textContent=peak>.95?'Saturación · baja la ganancia':peak>.025?'Señal de voz':'Señal baja / silencio';}}else if(demoUntil){
  const remaining=demoUntil-now,preview=expressionPreview((6000-Math.max(0,remaining))/1000);
  const values=remaining>0?naturalFace(preview.values,{},Number($('strength').value),Number($('jaw-limit').value)):{jawopen:0};
  const f=directPerformance(values,remaining>0?preview.pose:{yaw:0,pitch:0,roll:0,body:null},{delivery:remaining>0?$('delivery').value:'natural',contact:Number($('contact').value),cameraYaw:shotYaw($('angle').value)});
  rig?.apply(f.values,f.pose,dt);$('jaw-meter').value=Math.round((values.jawopen??0)*100);$('jaw-value').textContent=$('jaw-meter').value+' %';render();
  if(remaining<=0){demoUntil=0;say('Demostración silenciosa terminada. Activa la cámara para interpretar con tu voz real.');}
 }
}
async function startCamera(){
 if(starting||stream)return;const epoch=++cameraEpoch;starting=true;buttons();say('Cargando seguimiento facial local…');let localStream=null;
 try{
  if(!navigator.mediaDevices?.getUserMedia)throw Error('Usa un navegador compatible y HTTPS.');
  const compact=matchMedia('(max-width: 850px), (pointer: coarse)').matches;
  const constraints={width:{ideal:compact?640:1280},height:{ideal:720},frameRate:{ideal:compact?24:30,max:30},facingMode:{ideal:'user'}};
  try{localStream=await navigator.mediaDevices.getUserMedia({video:constraints,audio:{echoCancellation:$('echo').checked,noiseSuppression:$('noise').checked,autoGainControl:false}});}catch(e){if(!['NotAllowedError','NotFoundError','NotReadableError','OverconstrainedError'].includes(e.name))throw e;localStream=await navigator.mediaDevices.getUserMedia({video:constraints,audio:false});}
  if(epoch!==cameraEpoch){localStream.getTracks().forEach(t=>t.stop());return;}pendingCamera=localStream;video.muted=true;video.playsInline=true;video.srcObject=localStream;video.hidden=false;$('camera-toggle').checked=true;await video.play();say('Cámara activa. Preparando seguimiento local…');
  if(!landmarker){const vision=await import('./vendor/avatar-live/vision/vision_bundle.mjs');const files=await vision.FilesetResolver.forVisionTasks('./vendor/avatar-live/vision/wasm');landmarker=await vision.FaceLandmarker.createFromOptions(files,{baseOptions:{modelAssetPath:'./vendor/avatar-live/vision/face_landmarker.task',delegate:'CPU'},runningMode:'VIDEO',numFaces:1,outputFaceBlendshapes:true,outputFacialTransformationMatrixes:true});}
  jointCache={};handCache={};wristHistory={};wristAt={};pelvisNeutral=null;feetNeutral={};faceFailures=0;bodyEnabled=$('body').checked&&!!rig?.bodyRig;bodyPoints=null;bodyNeutral=null;bodyCurrent=null;shoulderNeutral=null;shoulderCurrent=null;poseImage=null;lastBody=0;lastBodyFrame=-1;handsEnabled=$('hands').checked&&!!rig?.handRig&&$('capture-mode').value==='full';handPoints={};lastHands=0;lastHandFrame=-1;if($('capture-mode').value==='face')bodyEnabled=false;
  if(bodyEnabled&&!poseLandmarker){try{const vision=await import('./vendor/avatar-live/vision/vision_bundle.mjs');const files=await vision.FilesetResolver.forVisionTasks('./vendor/avatar-live/vision/wasm');poseLandmarker=await vision.PoseLandmarker.createFromOptions(files,{baseOptions:{modelAssetPath:'./vendor/avatar-live/vision/pose_landmarker.task',delegate:'CPU'},runningMode:'VIDEO',numPoses:1});}catch{bodyEnabled=false;$('body').checked=false;say('No se pudo cargar el seguimiento corporal. Se mantiene la captura facial.');}}
  if(handsEnabled&&!handLandmarker){try{say('Preparando seguimiento local de manos…');const vision=await import('./vendor/avatar-live/vision/vision_bundle.mjs');const files=await vision.FilesetResolver.forVisionTasks('./vendor/avatar-live/vision/wasm');handLandmarker=await vision.HandLandmarker.createFromOptions(files,{baseOptions:{modelAssetPath:'./vendor/avatar-live/vision/hand_landmarker.task',delegate:'CPU'},runningMode:'VIDEO',numHands:2,minHandDetectionConfidence:.55,minHandPresenceConfidence:.55,minTrackingConfidence:.5});}catch{handsEnabled=false;$('hands').checked=false;say('Modelo de manos no disponible; seguimos con rostro y cuerpo.');}}
  if(epoch!==cameraEpoch){localStream.getTracks().forEach(t=>t.stop());return;}stream=localStream;pendingCamera=null;localStream=null;neutral=null;neutralValues={};lastValues={};calibrationSamples=[];lastTrackedAt=0;state.values=Object.create(null);
  try{const Audio=window.AudioContext||window.webkitAudioContext;if(Audio&&stream.getAudioTracks().length){audioCtx=new Audio();await audioCtx.resume();audioSource=audioCtx.createMediaStreamSource(stream);audioGain=audioCtx.createGain();audioGain.gain.value=Number($('gain').value);audioAnalyser=audioCtx.createAnalyser();audioAnalyser.fftSize=1024;audioBuffer=new Float32Array(audioAnalyser.fftSize);audioDestination=audioCtx.createMediaStreamDestination();audioSource.connect(audioGain);audioGain.connect(audioAnalyser);audioGain.connect(audioDestination);}}catch{closeAudio();say('Micrófono directo: procesamiento de audio no disponible.');}lastFrame=-1;lastDetect=0;
  for(const t of stream.getTracks())t.addEventListener('ended',()=>{say('La cámara o el micrófono se desconectaron.');stopCamera();},{once:true});
  say('Mira de frente, relaja los hombros y calibra. Si vas a gesticular, aléjate hasta que se vean tus manos.'+(stream.getAudioTracks().length?'':' Micrófono no disponible: seguimiento visual activo; la grabación con voz requiere permiso.'));
 }catch(e){localStream?.getTracks().forEach(t=>t.stop());pendingCamera=null;video.srcObject=null;video.hidden=true;$('camera-toggle').checked=false;say(e.message||'No se pudo iniciar la cámara.');}finally{starting=false;buttons();}
}
function stopRecording(){if(recorder?.state==='recording')recorder.stop();}
function stopScripted(){if(!scripted)return;const s=scripted;scripted=null;try{s.source.stop();}catch{}s.destination.stream.getTracks().forEach(t=>t.stop());s.context.close().catch(()=>{});state.values={};if(rig){rig.apply({jawopen:0},{yaw:0,pitch:0,roll:0},0);render();}}
async function generateSpeech(){
 if(speechBusy||recorder||stream)return;
 if(!form.elements.consent.checked){$('speech-status').textContent='Confirma los derechos antes de generar la voz.';return;}
 const text=$('speech-text').value.trim(),voice=$('speech-voice').value;
 if(!text||!voice){$('speech-status').textContent='Selecciona una voz y escribe el guion.';return;}
 speechBusy=true;speechResource=null;buttons();$('speech-status').textContent='Generando con la voz seleccionada…';
 try{
  const body=new URLSearchParams({action:'voice',csrf:form.elements.csrf.value,brand:form.elements.brand.value,target_job:form.elements.target_job.value,consent:'yes',text,voice});
  const response=await fetch('avatar-live.php',{method:'POST',body,credentials:'same-origin'}),result=await response.json();
  if(!response.ok||!Number.isInteger(result.resource?.id)||!Number.isFinite(result.resource?.duration))throw Error(result.error||'Locución no disponible.');
  speechResource={...result.resource,voice,text,brand:form.elements.brand.value};
  const preview=$('speech-preview');preview.src='resources.php?file='+speechResource.id;preview.hidden=false;form.elements.script.value=text;
  $('speech-status').textContent=result.resource.original_name+' · '+result.resource.duration.toFixed(1)+' s. Escucha y graba el personaje.';
 }catch(e){$('speech-status').textContent=e.message;}finally{speechBusy=false;buttons();}
}
async function recordSpeech(){
 if(!speechResource||recorder||stream||speechBusy||!rig)return;
 if(!form.elements.consent.checked){$('speech-status').textContent='Confirma los derechos antes de grabar.';return;}
 if(speechResource.brand!==form.elements.brand.value||speechResource.voice!==$('speech-voice').value||speechResource.text!==$('speech-text').value.trim()){speechResource=null;buttons();$('speech-status').textContent='El guion, la voz o la marca han cambiado. Genera de nuevo.';return;}
 speechBusy=true;buttons();let context=null;
 try{
  const Audio=window.AudioContext||window.webkitAudioContext;if(!Audio)throw Error('Audio no compatible con este navegador.');
  $('speech-preview').pause();context=new Audio();await context.resume();
  const response=await fetch('resources.php?file='+speechResource.id,{credentials:'same-origin'});if(!response.ok)throw Error('Locución no disponible.');
  const buffer=await context.decodeAudioData(await response.arrayBuffer());if(buffer.duration>85||buffer.duration<.5)throw Error('La locución debe durar entre 0,5 y 85 s.');
  const source=context.createBufferSource(),analyser=context.createAnalyser(),destination=context.createMediaStreamDestination();analyser.fftSize=1024;source.buffer=buffer;source.connect(analyser);analyser.connect(destination);analyser.connect(context.destination);
  scripted={context,source,analyser,destination,samples:new Float32Array(analyser.fftSize),bins:new Float32Array(analyser.frequencyBinCount),performance:{},start:context.currentTime};
  discard();recordedKey=$('key-mode').checked;recordBytes=0;recordError='';chunks=[];state.values={};demoUntil=0;
  recordStream=new MediaStream([...canvas.captureStream(25).getVideoTracks(),destination.stream.getAudioTracks()[0].clone()]);
  const type=recorderType(MediaRecorder);recorder=new MediaRecorder(recordStream,{...(type?{mimeType:type}:{}),videoBitsPerSecond:Number($('quality').value),audioBitsPerSecond:96000});
  recorder.ondataavailable=e=>{if(e.data.size){recordBytes+=e.data.size;if(recordBytes>45*1024*1024){recordError='La toma supera el límite de tamaño.';stopRecording();}else chunks.push(e.data);}};
  recorder.onerror=()=>{recordError='La grabación falló.';stopRecording();};
  recorder.onstop=()=>{clearTimeout(timer);recordStream?.getTracks().forEach(t=>t.stop());recordStream=null;const mime=recorder.mimeType||type||'video/webm';recorder=null;stopScripted();
   if(!recordError&&chunks.length){blob=new Blob(chunks,{type:mime.split(';')[0]});url=URL.createObjectURL(blob);$('preview').src=url;$('download').href=url;$('download').download='personaje.'+(mime.includes('mp4')?'mp4':'webm');$('playback').hidden=false;say('Toma con locución lista. Revisa antes de guardar.');}else say(recordError||'No se generó una toma.');chunks=[];buttons();};
  recorder.start(500);scripted.start=context.currentTime+.12;source.start(scripted.start);source.onended=()=>{if(recorder?.state==='recording')setTimeout(stopRecording,180);};timer=setTimeout(stopRecording,85500);say('Grabando personaje con la locución catalana seleccionada.');
 }catch(e){recordStream?.getTracks().forEach(t=>t.stop());recordStream=null;recorder=null;stopScripted();if(context&&context.state!=='closed')context.close().catch(()=>{});say(e.message||'No se pudo grabar la locución.');}finally{speechBusy=false;buttons();}
}
$('speech-generate').addEventListener('click',generateSpeech);$('speech-record').addEventListener('click',recordSpeech);
for(const control of [$('speech-text'),$('speech-voice'),form.elements.brand])control.addEventListener('change',()=>{speechResource=null;$('speech-preview').pause();$('speech-preview').hidden=true;buttons();});
function closeAudio(){audioSource?.disconnect();audioGain?.disconnect();audioAnalyser?.disconnect();audioDestination?.stream.getTracks().forEach(t=>t.stop());audioCtx?.close().catch(()=>{});audioCtx=audioSource=audioGain=audioAnalyser=audioDestination=null;$('audio-meter').value=0;$('audio-value').textContent='Micrófono apagado';}
function stopCamera(){cameraEpoch++;pendingCamera?.getTracks().forEach(t=>t.stop());pendingCamera=null;stopRecording();if(!recorder)stopScripted();closeAudio();stream?.getTracks().forEach(t=>t.stop());stream=null;video.srcObject=null;jointCache={};handCache={};wristHistory={};wristAt={};tracked=false;lastPose=null;neutral=null;bodyPoints=null;state.body=null;state.torso={yaw:0,roll:0};state.pelvis={yaw:0,roll:0};state.feet={left:{yaw:0,pitch:0},right:{yaw:0,pitch:0}};pelvisNeutral=null;feetNeutral={};bodyCurrent=null;bodyNeutral=null;bodyEnabled=false;handsEnabled=false;handPoints={};state.hands={};state.shoulders={left:0,right:0};shoulderNeutral=null;shoulderCurrent=null;poseImage=null;video.hidden=true;$('camera-toggle').checked=false;$('indicator').textContent='Cámara apagada';$('jaw-meter').value=0;$('jaw-value').textContent='0 %';if(rig){rig.apply({jawopen:0},{yaw:0,pitch:0,roll:0});render();}buttons();}
function discard(){recordedKey=false;if(url)URL.revokeObjectURL(url);url=null;blob=null;$('preview').removeAttribute('src');$('preview').load();$('download').removeAttribute('href');$('playback').hidden=true;buttons();}
function record(){
 if(!stream||!tracked||recorder)return;
 if(!form.elements.consent.checked){say('Confirma los derechos antes de grabar.');return;}
 discard();recordedKey=$('key-mode').checked;recordBytes=0;recordError='';chunks=[];
 try{
  const audio=audioDestination?.stream.getAudioTracks()[0]??stream.getAudioTracks()[0];if(!audio||audio.readyState!=='live')throw Error('Necesitas un micrófono activo.');const c=canvas.captureStream(25);
  recordStream=new MediaStream([...c.getVideoTracks(),audio.clone()]);
  const type=recorderType(MediaRecorder);recorder=new MediaRecorder(recordStream,{...(type?{mimeType:type}:{}),videoBitsPerSecond:Number($('quality').value),audioBitsPerSecond:96000});
  recorder.ondataavailable=e=>{if(e.data.size){recordBytes+=e.data.size;if(recordBytes>45*1024*1024){recordError='La toma supera el límite de tamaño.';stopRecording();}else chunks.push(e.data);}};
  recorder.onerror=()=>{recordError='La grabación falló.';stopRecording();};
  recorder.onstop=()=>{clearTimeout(timer);recordStream?.getTracks().forEach(t=>t.stop());recordStream=null;const mime=recorder.mimeType||type||'video/webm';recorder=null;
   if(!recordError&&chunks.length){blob=new Blob(chunks,{type:mime.split(';')[0]});url=URL.createObjectURL(blob);$('preview').src=url;$('download').href=url;$('download').download='personaje.'+(mime.includes('mp4')?'mp4':'webm');$('playback').hidden=false;say('Toma lista. Revisa, guarda una copia o abre el editor.');}else say(recordError||'No se generó una toma.');chunks=[];buttons();};
  recorder.start(500);timer=setTimeout(stopRecording,85000);say('Grabando únicamente el personaje y el micrófono · máximo 85 s.');buttons();
 }catch(e){recordStream?.getTracks().forEach(t=>t.stop());recordStream=null;recorder=null;say(e.message||'Este navegador no permite grabar el lienzo.');buttons();}
}
for(const shortcut of form.querySelectorAll('[data-live-section]'))shortcut.addEventListener('click',()=>{const panel=document.getElementById(shortcut.dataset.liveSection);if(panel){panel.open=true;panel.querySelector('summary')?.focus();panel.scrollIntoView({block:'nearest',behavior:'smooth'});}});
form.addEventListener('invalid',e=>{const panel=e.target.closest('details');if(panel)panel.open=true;},true);
$('open-project').addEventListener('click',()=>{const panel=$('save').closest('details');if(panel)panel.open=true;form.elements.title.focus();});
for(const input of form.querySelectorAll('input[type=range]')){const output=document.createElement('output');output.className='live-range-value';output.htmlFor=input.id;const update=()=>{output.textContent=input.value;};input.insertAdjacentElement('afterend',output);input.addEventListener('input',update);update();}
form.addEventListener('submit',e=>{if(recorder){e.preventDefault();say('Detén la grabación primero.');return;}if(!blob&&!$('file').files.length){e.preventDefault();say('Graba o selecciona una toma.');return;}stopCamera();form.elements.brand.disabled=false;platform.disabled=false;aspect.disabled=false;});
form.addEventListener('formdata',e=>{if(blob&&!$('file').files.length){e.formData.set('video',blob,'personaje.'+(blob.type.includes('mp4')?'mp4':'webm'));e.formData.set('avatar_key',recordedKey?'green':'original');}else{e.formData.set('avatar_key',$('upload-key').checked?'green':'original');}});
$('file').addEventListener('change',()=>{if($('file').files.length)discard();});
$('framing').addEventListener('change',()=>{if(!recorder){$('zoom').value='1';frameCamera();render();}});
for(const b of document.querySelectorAll('[data-live-shot]'))b.addEventListener('click',()=>{if(!recorder){$('framing').value=b.dataset.liveShot;$('framing').dispatchEvent(new Event('change'));}});
$('angle').addEventListener('change',()=>{if(!recorder){frameCamera();if(rig&&!stream&&!scripted){const f=directPerformance({}, {yaw:0,pitch:0,roll:0,body:null},{delivery:$('delivery').value,contact:Number($('contact').value),cameraYaw:shotYaw($('angle').value)});rig.apply(f.values,f.pose,0);}render();}});
$('camera-reset').addEventListener('click',()=>{if(!recorder){$('framing').value='gesture';$('angle').value='front';$('zoom').value='1';frameCamera();render();}});$('color').addEventListener('input',render);$('key-mode').addEventListener('change',()=>{buttons();render();});$('zoom').addEventListener('input',render);
form.elements.brand.addEventListener('change',()=>{const color=form.elements.brand.selectedOptions[0]?.dataset.color;if(/^#[0-9a-f]{6}$/i.test(color||'')){$('color').value=color;render();}});
platform.addEventListener('change',aspectOptions);aspect.addEventListener('change',resize);$('model').addEventListener('change',()=>loadModel($('model').files[0]));$('default').addEventListener('click',useOriginal);$('character').addEventListener('change',useOriginal);$('exposure').addEventListener('input',render);$('gain').addEventListener('input',()=>{if(audioGain)audioGain.gain.value=Number($('gain').value);});
for(const control of ['delivery','contact'])$(control).addEventListener('change',()=>{if(!rig||stream||recorder||loadingModel)return;demoUntil=0;const f=directPerformance({jawopen:0},{yaw:0,pitch:0,roll:0,body:null},{delivery:$('delivery').value,contact:Number($('contact').value),cameraYaw:shotYaw($('angle').value)});rig.apply(f.values,f.pose,0);render();});
$('camera-toggle').addEventListener('change',()=>{video.hidden=!(stream&&$('camera-toggle').checked);});
$('capture-mode').addEventListener('change',()=>{const mode=$('capture-mode').value;$('body').checked=mode!=='face';$('hands').checked=mode==='full';if(mode==='full'&&$('framing').value==='close'){$('framing').value='gesture';frameCamera();render();}buttons();});
$('face-test').addEventListener('change',()=>{if(!rig||stream||recorder)return;demoUntil=0;const key=$('face-test').value;const v=naturalFace(FACE_CHECKS[key]??{},{},Number($('strength').value),Number($('jaw-limit').value));rig.apply(v,{yaw:0,pitch:0,roll:0,body:null,hands:{}},0);canvas.dataset.expression=key;$('jaw-meter').value=Math.round((v.jawopen??0)*100);$('jaw-value').textContent=$('jaw-meter').value+' %';render();say(key==='tongue'&&!rig.capabilities?.tongue?'Este modelo no tiene un control de lengua reconocido; no se puede inventar su geometría.':'Prueba facial manual: '+$('face-test').selectedOptions[0].textContent+'.');});
$('gesture-test').addEventListener('change',()=>{if(!rig?.handRig||stream||recorder)return;demoUntil=0;const g=$('gesture-test').value;const pose=g==='rest'?{yaw:0,pitch:0,roll:0,body:null,hands:{}}:{yaw:0,pitch:0,roll:0,...sampleUpperBody(g)};rig.apply({jawopen:0},pose,0);canvas.dataset.gesture=g;render();say(g==='rest'?'Postura neutra.':'Prueba de gestos del modelo (sin cámara).');});
$('jaw-test').addEventListener('input',()=>{if(!rig||stream||recorder||loadingModel)return;demoUntil=0;$('face-test').value='neutral';const v=naturalFace({jawopen:Number($('jaw-test').value)},{},Number($('strength').value),Number($('jaw-limit').value));rig.apply(v,{yaw:0,pitch:0,roll:0,body:null},0);$('jaw-meter').value=Math.round(v.jawopen*100);$('jaw-value').textContent=$('jaw-meter').value+' %';render();});
$('demo').addEventListener('click',()=>{if(!rig||stream||recorder)return;demoUntil=performance.now()+6000;say('Demostración silenciosa de mirada, gestos y formas de boca. No es sincronización de voz.');});$('start').addEventListener('click',()=>{demoUntil=0;startCamera();});$('calibrate').addEventListener('click',()=>{if(lastPose){neutral={...lastPose};neutralValues=neutralMedian(calibrationSamples.length?calibrationSamples:[lastValues]);if(bodyCurrent)bodyNeutral={...bodyCurrent};if(shoulderCurrent)shoulderNeutral={...shoulderCurrent};pelvisNeutral=pelvisPose(state.body);feetNeutral={};for(const side of ['left','right']){const foot=footPose(state.body,side);if(foot)feetNeutral[side]=foot;}state.values=Object.create(null);say('Rostro neutro calibrado. Abre y cierra la boca con naturalidad.');}});$('record').addEventListener('click',record);$('stop').addEventListener('click',stopRecording);$('off').addEventListener('click',stopCamera);$('discard').addEventListener('click',discard);$('full').addEventListener('click',()=>{if($('stage').requestFullscreen)$('stage').requestFullscreen().catch(()=>say('Pantalla completa no disponible.'));});window.addEventListener('pagehide',()=>{stopCamera();cancelAnimationFrame(raf);landmarker?.close();poseLandmarker?.close();handLandmarker?.close();});
async function init(){
 if(form.dataset.ready!=='1'){say('Recursos de captura todavía no instalados. Puedes subir una toma existente.');return;}
 try{THREE=await import('three');({GLTFLoader}=await import('three/addons/loaders/GLTFLoader.js'));renderer=new THREE.WebGLRenderer({canvas,antialias:true,alpha:false,preserveDrawingBuffer:false});renderer.setPixelRatio(1);renderer.outputColorSpace=THREE.SRGBColorSpace;renderer.toneMapping=THREE.ACESFilmicToneMapping;renderer.toneMappingExposure=1.1;
 scene=new THREE.Scene();scene.background=new THREE.Color($('color').value);camera=new THREE.PerspectiveCamera(33,720/1280,.01,100);camera.position.set(0,.08,4.7);camera.lookAt(0,.03,0);
 scene.add(new THREE.HemisphereLight(0xffffff,0x687785,1.6));for(const [color,power,pos] of [[0xfff4e5,2.1,[2,3,5]],[0xe0edff,1.0,[-3,1,4]],[0xffffff,1.2,[0,3,-3]]]){const l=new THREE.DirectionalLight(color,power);l.position.set(...pos);scene.add(l);}
 original=buildCharacter();rig=original;scene.add(rig.group);aspectOptions();$('full').disabled=!$('stage').requestFullscreen;buttons();raf=requestAnimationFrame(animate);say('Preparando el personaje seleccionado…');await useOriginal();
 }catch(e){say('No se pudo iniciar el render 3D. '+(e.message??''));renderer=null;buttons();}
}
init();

function refreshFacialDiagnostics(){
 const select=$('channel-test'),label=$('channel-report');if(!select||!label)return;
 select.disabled=!rig?.coverage||!!stream||!!recorder||loadingModel;
 if(diagnosticRig===rig)return;diagnosticRig=rig;
 select.replaceChildren(new Option('Selecciona un control',''));
 const coverage=rig?.coverage??[];
 for(const item of coverage){const option=new Option(item.key+' · '+({direct:'directo',approximate:'aproximado',missing:'ausente'}[item.mode]),item.key);option.disabled=item.mode==='missing';select.add(option);}
 const b=rig?.bodyCoverage;const body=b?' · Rig corporal: '+b.arms+'/4 brazos, '+b.legs+'/4 piernas, '+b.feet+'/2 pies, pelvis '+(b.pelvis?'sí':'no')+', '+b.fingers.left+'+ '+b.fingers.right+' dedos articulados (segmentos).':'';
 label.textContent=(coverage.length?coverage.filter(x=>x.mode==='direct').length+' / 52 controles directos · '+coverage.filter(x=>x.mode==='approximate').length+' aproximados · '+coverage.filter(x=>x.mode==='missing').length+' ausentes. La geometría debe comprobarse visualmente.':'Personaje procedural: controles específicos, no certificado ARKit.')+body;
}
$('channel-test').addEventListener('change',()=>{if(!rig?.coverage||stream||recorder)return;demoUntil=0;const key=$('channel-test').value;rig.apply(key?{[key]:Number($('channel-strength').value)}:{},{yaw:0,pitch:0,roll:0,body:null,hands:{}},0);render();});
$('channel-strength').addEventListener('input',()=>{if(!rig?.coverage||stream||recorder)return;const key=$('channel-test').value;if(key){rig.apply({[key]:Number($('channel-strength').value)},{yaw:0,pitch:0,roll:0,body:null,hands:{}},0);render();}});
