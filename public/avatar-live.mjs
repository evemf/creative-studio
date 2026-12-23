import {FORMATS,clamp,keyName,faceValues,morphBindings,naturalFace,vrmFace,facePose,deltaPose,smooth,validateGlb,modelBudget,MAX_MODEL_BYTES,recorderType,poseDirection,POSE_SEGMENTS,restArmDirection,presenterFrame,directPerformance,smoothPerformance,temporalAlpha,neutralMedian,visemeBindings,vowelWeights,gazeVector,expressionPreview,torsoPose,torsoDelta,FACE_CHECKS} from './avatar-live-core.mjs?v=15';
import {FINGERS,handDirection,palmBasis,handAssignments,shoulderLift,shoulderDelta,fingerCandidates,sampleUpperBody} from './avatar-live-hands.mjs?v=14';
const $=id=>document.getElementById('live-'+id);
const form=$('form'),status=$('status'),canvas=$('canvas'),video=$('camera'),platform=$('platform'),aspect=$('aspect');
let THREE,GLTFLoader,landmarker,renderer,scene,camera,rig,original,imported=null,stream=null,recorder=null,recordStream=null,blob=null,url=null,chunks=[],timer=0,recordBytes=0,recordError='',neutral=null,lastPose=null,lastFrame=-1,lastDetect=0,tracked=false,raf=0,starting=false,loadingModel=false,demoUntil=0,poseLandmarker=null,bodyPoints=null,lastBody=0,lastBodyFrame=-1,bodyEnabled=false,neutralValues={},lastValues={},audioCtx=null,audioSource=null,audioGain=null,audioAnalyser=null,audioDestination=null,audioBuffer=null,lastMeter=0,fetchingPreset=false,calibrationSamples=[],lastTrackedAt=0,lastRenderAt=0,bodyNeutral=null,bodyCurrent=null,recordedKey=false,handLandmarker=null,handsEnabled=false,handPoints={},poseImage=null,lastHands=0,lastHandFrame=-1,shoulderNeutral=null,shoulderCurrent=null;
const setText=(el,s)=>{if(el.textContent!==s)el.textContent=s;};const say=s=>setText(status,s);
const state={yaw:0,pitch:0,roll:0,values:Object.create(null),body:null,torso:{yaw:0,roll:0},shoulders:{left:0,right:0},hands:{}};
function buttons(){
 const active=!!stream,recording=!!recorder&&recorder.state==='recording';
 $('start').disabled=active||starting||!renderer||loadingModel||fetchingPreset;$('calibrate').disabled=!active||!tracked||recording;
 $('record').disabled=!active||!tracked||recording||!!recorder||loadingModel||fetchingPreset||!canvas.captureStream||!window.MediaRecorder;
 $('stop').disabled=!recording;$('off').disabled=!active;
 $('model').disabled=active||starting||!!recorder||loadingModel||fetchingPreset;$('default').disabled=active||starting||!!recorder||loadingModel||fetchingPreset;$('character').disabled=active||starting||!!recorder||loadingModel||fetchingPreset;$('quality').disabled=!!recorder||!!blob;$('noise').disabled=active||starting;$('echo').disabled=active||starting;$('demo').disabled=!rig||!!recorder||loadingModel||fetchingPreset||!!stream;$('jaw-test').disabled=!rig||!!recorder||loadingModel||fetchingPreset||!!stream;$('body').disabled=!rig?.bodyRig||active||starting||!!recorder||$('capture-mode').value==='face';$('hands').disabled=!rig?.handRig||active||starting||!!recorder||$('capture-mode').value!=='full';$('gesture-test').disabled=!rig?.handRig||active||starting||!!recorder||loadingModel||fetchingPreset;$('face-test').disabled=!rig||active||starting||!!recorder||loadingModel||fetchingPreset;$('camera-toggle').disabled=!active;$('capture-mode').disabled=active||starting||!!recorder;
 $('key-mode').disabled=!!recorder||!!blob;$('color').disabled=$('key-mode').checked||!!recorder;$('framing').disabled=!!recorder;platform.disabled=!!recorder||!!blob;aspect.disabled=!!recorder||!!blob;
}
function aspectOptions(){
 const permitted=platform.value==='tiktok'?['9:16']:Object.keys(FORMATS);
 for(const o of aspect.options)o.disabled=!permitted.includes(o.value);
 if(!permitted.includes(aspect.value))aspect.value='9:16';
 resize();
}
function frameCamera(){
 if(!rig||!camera)return;
 rig.group.updateMatrixWorld(true);
 const box=new THREE.Box3().setFromObject(rig.group),size=box.getSize(new THREE.Vector3()),center=box.getCenter(new THREE.Vector3()),tan=Math.tan(camera.fov*Math.PI/360);
 const mode=$('framing').value;
 if(rig.faceCenter&&mode!=='full'){
  center.copy(rig.faceCenter);
  const height=rig.height||size.y,frame=presenterFrame(height,camera.aspect,mode);
  const distance=frame.height/(2*tan)+height*.018;
  camera.position.set(center.x,center.y+height*.015,center.z+distance);
  camera.lookAt(center.x,center.y-frame.offset,center.z);
 }else{
  const z=Math.max(.6,size.y*.55/tan,size.x*.55/(tan*camera.aspect))+Math.max(0,size.z*.5);
  camera.position.set(center.x,center.y,z+center.z);camera.lookAt(center);
 }
 camera.updateProjectionMatrix();
}
function resize(){if(!renderer||recorder)return;const [w,h]=FORMATS[aspect.value]??FORMATS['9:16'];renderer.setSize(w,h,false);camera.aspect=w/h;frameCamera();render();}
function render(){if(!renderer)return;camera.zoom=Number($('zoom').value);camera.updateProjectionMatrix();scene.background.set($('key-mode').checked?'#00ff00':$('color').value);renderer.toneMappingExposure=Number($('exposure').value);renderer.render(scene,camera);}
function material(color,roughness=.65){return new THREE.MeshStandardMaterial({color,roughness});}
function ellipsoid(parent,geo,mat,xyz,scale){const m=new THREE.Mesh(geo,mat);m.position.set(...xyz);m.scale.set(...scale);parent.add(m);return m;}
function buildCharacter(){
 const group=new THREE.Group(),upper=new THREE.Group(),head=new THREE.Group();group.add(upper);upper.add(head);head.position.y=.12;
 const sphere=new THREE.SphereGeometry(1,48,32),skin=material(0xe4ae83,.82),dark=material(0x243b36),jacket=material(0x253144,.65),shirt=material(0xd9c8a9),white=material(0xfff5e1,.35),iris=material(0xa67b35,.33),pupil=material(0x151719,.32),mouthMat=material(0x431d25,.9);
 ellipsoid(upper,sphere,jacket,[0,-.83,0],[.85,.78,.42]);ellipsoid(upper,sphere,shirt,[0,-.58,.29],[.3,.51,.15]);ellipsoid(upper,sphere,skin,[0,-.43,0],[.32,.42,.29]);
 ellipsoid(head,sphere,skin,[0,.36,0],[.61,.71,.52]);const jaw=ellipsoid(head,sphere,skin,[0,.04,.16],[.53,.39,.39]);
 for(const side of [-1,1]){const e=ellipsoid(head,sphere,skin,[side*.67,.38,0],[.3,.13,.17]);e.rotation.z=side*.28;ellipsoid(head,sphere,dark,[side*.77,.4,.06],[.12,.06,.12]);}
 const eyes=[],brows=[],irises=[];
 for(const side of [-1,1]){
  const eye=new THREE.Group();eye.position.set(side*.235,.48,.425);head.add(eye);
  ellipsoid(eye,sphere,white,[0,0,0],[.165,.124,.105]);const gaze=new THREE.Group();eye.add(gaze);ellipsoid(gaze,sphere,iris,[0,0,.088],[.077,.077,.034]);ellipsoid(gaze,sphere,pupil,[0,0,.114],[.036,.043,.018]);ellipsoid(gaze,sphere,white,[-.021,.027,.129],[.015,.015,.008]);eyes.push(eye);irises.push(gaze);
  const brow=ellipsoid(head,sphere,dark,[side*.24,.67,.40],[.18,.042,.055]);brow.rotation.z=side*-.12;brows.push(brow);
 }
 ellipsoid(head,sphere,skin,[0,.27,.54],[.17,.145,.16]);
 const mouth=new THREE.Group();mouth.position.set(0,.035,.615);head.add(mouth);
 const hole=ellipsoid(mouth,sphere,mouthMat,[0,0,0],[.235,.055,.075]);
 const teeth=ellipsoid(mouth,sphere,white,[0,.032,.038],[.178,.026,.03]);
 const lip=ellipsoid(mouth,sphere,skin,[0,-.06,.012],[.22,.037,.075]);
 const apply=(v,p)=>{
  const get=k=>v[keyName(k)]??0,j=get('jawOpen'),sm=(get('mouthSmileLeft')+get('mouthSmileRight'))/2,pu=Math.max(get('mouthPucker'),get('mouthFunnel'));
  upper.rotation.set(0,p.torso?.yaw??0,p.torso?.roll??0);head.rotation.set(p.pitch,-p.yaw,-p.roll);jaw.position.y=.04-j*.12;hole.position.y=-j*.07;hole.scale.set(Math.max(.055,.235*(1+sm*.28-pu*.7)),.028+j*.21+pu*.04,.075+pu*.025);teeth.visible=j>.12;teeth.position.y=.025;lip.position.y=-.052-j*.26;
  eyes[0].scale.y=Math.max(.07,1-get('eyeBlinkRight')*.96);eyes[1].scale.y=Math.max(.07,1-get('eyeBlinkLeft')*.96);
  for(let i=0;i<2;i++){const side=i===0?'Right':'Left';brows[i].position.y=.67+get('browInnerUp')*.11+get('browOuterUp'+side)*.09-get('browDown'+side)*.08;irises[i].position.x=(get('eyeLookOut'+side)-get('eyeLookIn'+side))*.035*(i===0?-1:1);irises[i].position.y=(get('eyeLookUp'+side)-get('eyeLookDown'+side))*.045;}
 };
 return {group,apply,hasMouth:true,bodyRig:true,height:2.1,faceCenter:new THREE.Vector3(0,.52,.45)};
}
function dispose(root){const geo=new Set(),mats=new Set(),textures=new Set();root.traverse(o=>{if(o.geometry)geo.add(o.geometry);for(const m of Array.isArray(o.material)?o.material:o.material?[o.material]:[]){mats.add(m);for(const v of Object.values(m))if(v?.isTexture)textures.add(v);}});for(const t of textures)t.dispose();for(const m of mats)m.dispose();for(const g of geo)g.dispose();}
async function useOriginal(){
 if(stream||starting||loadingModel||recorder||fetchingPreset)return;
 const preset=$('character').value;if(preset==='cartoon'){if(imported){scene.remove(imported.group);dispose(imported.group);imported=null;}rig=original;scene.add(original.group);canvas.dataset.presenter='cartoon';$('rig-status').textContent='Cartoon de referencia · animación procedural';$('capabilities').textContent='Mirada, parpadeo, boca, cejas y tronco. Sin brazos articulados.';bodyNeutral=null;bodyCurrent=null;frameCamera();render();buttons();say('Cartoon de referencia listo.');return;}
 fetchingPreset=true;buttons();say('Cargando personaje humano '+preset+'…');
 try{
  const r=await fetch('./vendor/avatar-live/characters/human-'+preset+'.glb',{cache:'force-cache'});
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
  loaded.traverse(o=>{if(!head&&o.isBone&&/(?:^|[:_.-])(?:head|cabeza)$/i.test(o.name))head=o;if(!jawBone&&o.isBone&&/(?:^|[:_.-])jaw(?:bone)?$/i.test(o.name))jawBone=o;
   if(o.morphTargetDictionary&&o.morphTargetInfluences){const vb=visemeBindings(o.morphTargetDictionary);for(const {index,key} of vb)vowels.push([o,index,key]);const used=new Set(vb.map(x=>x.index));for(const {key:k,index:i} of morphBindings(o.morphTargetDictionary)){keys.add(k);if(!used.has(i))morphs.push([o,i,k]);}}});
  const em=vrm?.expressionManager,hasJawExpression=!!em?.getExpression('jawOpen'),hasPreset=!!em?.getExpression('aa')||hasJawExpression;
  if(!hasPreset&&!keys.has('jawopen')&&!jawBone)throw Error('Modelo sin apertura de boca reconocida. Usa un VRM con expresión aa o un GLB con jawOpen, mouthOpen, viseme_aa o hueso Jaw.');
  const textures=new Set();let pixels=0;loaded.traverse(o=>{for(const m of Array.isArray(o.material)?o.material:o.material?[o.material]:[]){for(const t of Object.values(m)){if(!t?.isTexture||textures.has(t))continue;textures.add(t);const im=t.image;if(im?.width&&im?.height){pixels+=im.width*im.height;if(im.width>8192||im.height>8192)throw Error('Textura superior a 8192 píxeles por lado. Reduce esa textura.');}}}});if(pixels>96*1024*1024)throw Error('Texturas demasiado grandes en conjunto (más de 96 megapíxeles). Reduce las texturas.');
  const group=new THREE.Group(),box=new THREE.Box3().setFromObject(loaded),size=box.getSize(new THREE.Vector3()),center=box.getCenter(new THREE.Vector3());
  if(!Number.isFinite(size.y)||size.y<.001||!Number.isFinite(center.x))throw Error('Geometría no válida.');
  const scale=1.95/size.y;loaded.scale.multiplyScalar(scale);loaded.position.sub(center.multiplyScalar(scale));group.add(loaded);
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
  const limbRests=new Map(),bones=new Map();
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
  function animateTorso(p){const a=p.torso??{yaw:0,roll:0};const r=new THREE.Quaternion().setFromEuler(new THREE.Euler(0,a.yaw,a.roll));if(torsoBone){if(torsoBone.parent){const pq=torsoBone.parent.getWorldQuaternion(new THREE.Quaternion());r.premultiply(pq.clone().invert()).multiply(pq);}torsoBone.quaternion.copy(torsoRest).premultiply(r);}else{group.quaternion.copy(groupRest).premultiply(r);}group.updateMatrixWorld(true);}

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
     const angle=h.rest.angleTo(goal);if(angle>1.65)goal=h.rest.clone().slerp(goal,1.65/angle);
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
  const capabilities={gaze:vrmGaze||eyeControls.length>0||keys.has('eyelookinleft')&&keys.has('eyelookinright'),emotion:!!em?.getExpression('happy')||keys.has('mouthsmileleft')||keys.has('browinnerup'),blink:!!em?.getExpression('blink')||keys.has('eyeblinkleft')||keys.has('eyeblinkright'),vowels:vowels.length>0||!!em?.getExpression('aa')};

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
  const next={group,hasMouth:true,bodyRig:!!torsoBone||limbRests.size>0||!!rawHead,handRig:Object.keys(handRigs).length>0,capabilities,faceCenter,height,apply(v,p,dt=0){
   if(em){const values=vrmFace(v);if(vrmGaze){const g=gazeVector(v);Object.assign(values,{lookLeft:Math.max(0,g.x),lookRight:Math.max(0,-g.x),lookUp:Math.max(0,g.y),lookDown:Math.max(0,-g.y)});}if(em.getExpression('mouthSmileLeft')||em.getExpression('mouthSmileRight'))values.happy=0;if(em.getExpression('browInnerUp'))values.surprised=0;if(hasJawExpression){for(const k of ['aa','ih','ou','ee','oh'])values[k]=0;}if(em.getExpression('blinkLeft')&&em.getExpression('blinkRight'))delete values.blink;else{delete values.blinkLeft;delete values.blinkRight;}
    for(const [k,value] of Object.entries(values))if(em.getExpression(k))em.setValue(k,clamp(value));
    // Custom ARKit expressions, when explicitly supplied by the VRM.
    for(const name of ['jawOpen','mouthSmileLeft','mouthSmileRight','eyeBlinkLeft','eyeBlinkRight','browInnerUp'])if(em.getExpression(name))em.setValue(name,clamp(v[keyName(name)]??0));
   }if(!em){for(const [o,i,k] of morphs){o.morphTargetInfluences[i]=clamp(v[k]??0);}const weights=vowelWeights(v);for(const [o,i,k] of vowels)o.morphTargetInfluences[i]=clamp(weights[k]??0);}
   if(jawBone&&!hasPreset&&!keys.has('jawopen'))jawBone.quaternion.copy(jawRest).multiply(new THREE.Quaternion().setFromEuler(new THREE.Euler(clamp(v.jawopen??0)*.35,0,0)));
   animateTorso(p);animateShoulders(p,dt);
   // Head rotation in camera/world axes, converted into parent-local space.
   const rotation=new THREE.Quaternion().setFromEuler(new THREE.Euler(p.pitch,-p.yaw,-p.roll));
   if(bone.parent){bone.parent.getWorldQuaternion(parentQ);rotation.premultiply(parentQ.clone().invert()).multiply(parentQ);}
   bone.quaternion.copy(rest).premultiply(rotation);if(limbRests.size)animateLimbs(p,dt);animateHands(p,dt);vrm?.update(dt);group.updateMatrixWorld(true);aimEyes(v);
  }};
  scene.remove(rig.group);if(imported)dispose(imported.group);imported=next;rig=next;scene.add(group);loaded=null;canvas.dataset.presenter=typeof bundled==='string'?bundled:'custom';$('jaw-test').value='0';neutralValues={};lastValues={};state.values=Object.create(null);calibrationSamples=[];lastTrackedAt=0;for(let i=0;i<30;i++)rig.apply({}, {yaw:0,pitch:0,roll:0,body:null},0);$('rig-status').textContent=(torsoBone?'Rostro + tronco articulado':limbRests.size?'Rostro + articulaciones parciales':'Rostro animable · inclinación general')+' · '+keys.size+' controles reconocidos · '+(em?'VRM':keys.has('jawopen')?'GLB facial':'Mandíbula');$('capabilities').textContent=['Mirada: '+(capabilities.gaze?'compatible':'sin controles reconocidos'),'Parpadeo: '+(capabilities.blink?'compatible':'limitado'),'Expresión: '+(capabilities.emotion?'compatible':'limitada'),'Boca: '+(capabilities.vowels?'formas vocálicas':'mandíbula / controles faciales'),'Manos: '+(Object.keys(handRigs).length?Object.values(handRigs).map(h=>h.fingers.length).join(' + ')+' articulaciones de dedos':'sin rig compatible'),'Hombros: '+clavicles.length+' clavículas'].join(' · ');say((bundled?'Personaje incluido · ': 'Personaje ')+(isVrm?'VRM':'GLB')+' importado · '+budget.meshes+' mallas · '+budget.geometryMiB+' MiB de geometría estimada. '+(budget.heavy?'Modelo avanzado: el rendimiento depende de tu GPU. ':'')+'Prueba las expresiones antes de grabar.');frameCamera();render();
 }catch(e){if(loaded)dispose(loaded);say(e.message||'No se pudo cargar el personaje.');}finally{loadingModel=false;buttons();}
}
function animate(now){
 raf=requestAnimationFrame(animate);
 const dt=lastRenderAt?Math.min(.1,(now-lastRenderAt)/1000):1/60;lastRenderAt=now;
 if(stream&&video.readyState>=2&&landmarker&&now-lastDetect>=50&&video.currentTime!==lastFrame){
  lastDetect=now;lastFrame=video.currentTime;
  try{
   const r=landmarker.detectForVideo(video,now),pose=facePose(r.faceLandmarks?.[0]);
   tracked=!!pose;
   if(pose){
    const sampleDt=lastTrackedAt?Math.min(.15,(now-lastTrackedAt)/1000):.05;lastTrackedAt=now;
    lastPose=pose;neutral??=pose;const p=deltaPose(pose,neutral);
    for(const k of ['yaw','pitch','roll'])state[k]=smooth(state[k],p[k],temporalAlpha(sampleDt,.13));
    lastValues=faceValues(r,video.videoWidth/Math.max(1,video.videoHeight));
    calibrationSamples.push({...lastValues});if(calibrationSamples.length>12)calibrationSamples.shift();
    const values=naturalFace(lastValues,neutralValues,Number($('strength').value),Number($('jaw-limit').value));
    state.values=smoothPerformance(state.values,values,sampleDt,Number($('smoothing').value));
   }else{lastPose=null;calibrationSamples=[];for(const k of ['yaw','pitch','roll'])state[k]=smooth(state[k],0,.22);state.values=smoothPerformance(state.values,{},.05);}
   $('jaw-meter').value=tracked?Math.round((state.values.jawopen??0)*100):0;$('jaw-value').textContent=$('jaw-meter').value+' %';setText($('indicator'),tracked?'Rostro detectado · procesamiento local':'No se detecta el rostro');buttons();
  }catch(e){say('Error de seguimiento. Apaga la cámara y vuelve a activarla.');stopCamera();}
 }
 const bodyDue=stream&&bodyEnabled&&poseLandmarker&&rig?.bodyRig&&video.readyState>=2&&now-lastBody>=85&&video.currentTime!==lastBodyFrame;
 const handDue=stream&&handsEnabled&&handLandmarker&&rig?.handRig&&video.readyState>=2&&now-lastHands>=100&&video.currentTime!==lastHandFrame;
 // Schedule at most one auxiliary detector per frame, fairly. Never starve
 // hand tracking because a CPU facial inference took longer than expected.
 const runBody=bodyDue&&(!handDue||now-lastBody>=now-lastHands);
 if(runBody){lastBody=now;lastBodyFrame=video.currentTime;try{const result=poseLandmarker.detectForVideo(video,now);bodyPoints=result.worldLandmarks?.[0]??null;poseImage=result.landmarks?.[0]??null;bodyCurrent=torsoPose(bodyPoints);shoulderCurrent=shoulderLift(bodyPoints);if(shoulderCurrent)shoulderNeutral??=shoulderCurrent;if(bodyCurrent)bodyNeutral??=bodyCurrent;}catch{bodyPoints=null;bodyEnabled=false;say('Seguimiento corporal detenido; el rostro sigue disponible.');}}state.body=now-lastBody<600?bodyPoints:null;const shoulderTarget=shoulderDelta(state.body?shoulderCurrent:null,shoulderNeutral);for(const k of ['left','right'])state.shoulders[k]=smooth(state.shoulders[k],shoulderTarget[k],temporalAlpha(dt,.11));const bodyTarget=torsoDelta(state.body?bodyCurrent:null,bodyNeutral);for(const k of ['yaw','roll'])state.torso[k]=smooth(state.torso[k],bodyTarget[k],temporalAlpha(dt,.14));$('body-status').textContent=!stream?'Cuerpo: cámara apagada':!bodyEnabled?'Cuerpo: desactivado o no compatible':bodyCurrent&&state.body?'Cuerpo: hombros detectados':'Cuerpo: muestra ambos hombros';
 if(handDue&&!runBody){
  lastHands=now;lastHandFrame=video.currentTime;
  try{handPoints=handAssignments(handLandmarker.detectForVideo(video,now),now-lastBody<450?poseImage:null);}
  catch{handPoints={};handsEnabled=false;say('Seguimiento de manos interrumpido. Rostro y cuerpo siguen disponibles.');}
 }
 state.hands=now-lastHands<450?handPoints:{};
 setText($('hands-status'),!stream?'Manos: cámara apagada':!handsEnabled?'Manos: desactivadas o no compatibles':Object.keys(state.hands).length?'Manos: '+Object.keys(state.hands).length+' detectadas':'Manos: muéstralas dentro del encuadre');
 if(stream||recorder){if(now-lastTrackedAt>350){if(tracked){tracked=false;lastPose=null;calibrationSamples=[];$('indicator').textContent='Seguimiento interrumpido · rostro en reposo';buttons();}state.values=smoothPerformance(state.values,{},dt);for(const k of ['yaw','pitch','roll'])state[k]=smooth(state[k],0,temporalAlpha(dt,.2));}const f=directPerformance(state.values,state,{delivery:tracked?$('delivery').value:'natural',contact:tracked?Number($('contact').value):0});rig?.apply(f.values,f.pose,dt);render();if(audioAnalyser&&now-lastMeter>100){lastMeter=now;audioAnalyser.getFloatTimeDomainData(audioBuffer);let peak=0;for(const sample of audioBuffer)peak=Math.max(peak,Math.abs(sample));$('audio-meter').value=Math.round(peak*100);$('audio-value').textContent=peak>.95?'Saturación · baja la ganancia':peak>.025?'Señal de voz':'Señal baja / silencio';}}else if(demoUntil){
  const remaining=demoUntil-now,preview=expressionPreview((6000-Math.max(0,remaining))/1000);
  const values=remaining>0?naturalFace(preview.values,{},Number($('strength').value),Number($('jaw-limit').value)):{jawopen:0};
  const f=directPerformance(values,remaining>0?preview.pose:{yaw:0,pitch:0,roll:0,body:null},{delivery:remaining>0?$('delivery').value:'natural',contact:Number($('contact').value)});
  rig?.apply(f.values,f.pose,dt);$('jaw-meter').value=Math.round((values.jawopen??0)*100);$('jaw-value').textContent=$('jaw-meter').value+' %';render();
  if(remaining<=0){demoUntil=0;say('Demostración silenciosa terminada. Activa la cámara para interpretar con tu voz real.');}
 }
}
async function startCamera(){
 if(starting||stream)return;starting=true;buttons();say('Cargando seguimiento facial local…');let localStream=null;
 try{
  if(!navigator.mediaDevices?.getUserMedia)throw Error('Usa un navegador compatible y HTTPS.');
  if(!landmarker){const vision=await import('./vendor/avatar-live/vision/vision_bundle.mjs');const files=await vision.FilesetResolver.forVisionTasks('./vendor/avatar-live/vision/wasm');landmarker=await vision.FaceLandmarker.createFromOptions(files,{baseOptions:{modelAssetPath:'./vendor/avatar-live/vision/face_landmarker.task',delegate:'CPU'},runningMode:'VIDEO',numFaces:1,outputFaceBlendshapes:true});}
  bodyEnabled=$('body').checked&&!!rig?.bodyRig;bodyPoints=null;bodyNeutral=null;bodyCurrent=null;shoulderNeutral=null;shoulderCurrent=null;poseImage=null;lastBody=0;lastBodyFrame=-1;handsEnabled=$('hands').checked&&!!rig?.handRig&&$('capture-mode').value==='full';handPoints={};lastHands=0;lastHandFrame=-1;if($('capture-mode').value==='face')bodyEnabled=false;
  if(bodyEnabled&&!poseLandmarker){try{const vision=await import('./vendor/avatar-live/vision/vision_bundle.mjs');const files=await vision.FilesetResolver.forVisionTasks('./vendor/avatar-live/vision/wasm');poseLandmarker=await vision.PoseLandmarker.createFromOptions(files,{baseOptions:{modelAssetPath:'./vendor/avatar-live/vision/pose_landmarker.task',delegate:'CPU'},runningMode:'VIDEO',numPoses:1});}catch{bodyEnabled=false;$('body').checked=false;say('No se pudo cargar el seguimiento corporal. Se mantiene la captura facial.');}}
  if(handsEnabled&&!handLandmarker){try{say('Preparando seguimiento local de manos…');const vision=await import('./vendor/avatar-live/vision/vision_bundle.mjs');const files=await vision.FilesetResolver.forVisionTasks('./vendor/avatar-live/vision/wasm');handLandmarker=await vision.HandLandmarker.createFromOptions(files,{baseOptions:{modelAssetPath:'./vendor/avatar-live/vision/hand_landmarker.task',delegate:'CPU'},runningMode:'VIDEO',numHands:2,minHandDetectionConfidence:.55,minHandPresenceConfidence:.55,minTrackingConfidence:.55});}catch{handsEnabled=false;$('hands').checked=false;say('Modelo de manos no disponible; seguimos con rostro y cuerpo.');}}
  localStream=await navigator.mediaDevices.getUserMedia({video:{width:{ideal:960},height:{ideal:540},facingMode:'user'},audio:{echoCancellation:$('echo').checked,noiseSuppression:$('noise').checked,autoGainControl:false}});
  video.srcObject=localStream;await video.play();stream=localStream;localStream=null;neutral=null;neutralValues={};lastValues={};calibrationSamples=[];lastTrackedAt=0;state.values=Object.create(null);
  try{const Audio=window.AudioContext||window.webkitAudioContext;if(Audio){audioCtx=new Audio();await audioCtx.resume();audioSource=audioCtx.createMediaStreamSource(stream);audioGain=audioCtx.createGain();audioGain.gain.value=Number($('gain').value);audioAnalyser=audioCtx.createAnalyser();audioAnalyser.fftSize=1024;audioBuffer=new Float32Array(audioAnalyser.fftSize);audioDestination=audioCtx.createMediaStreamDestination();audioSource.connect(audioGain);audioGain.connect(audioAnalyser);audioGain.connect(audioDestination);}}catch{closeAudio();say('Micrófono directo: procesamiento de audio no disponible.');}lastFrame=-1;lastDetect=0;
  for(const t of stream.getTracks())t.addEventListener('ended',()=>{say('La cámara o el micrófono se desconectaron.');stopCamera();},{once:true});
  say('Mira de frente, relaja los hombros y calibra. Si vas a gesticular, aléjate hasta que se vean tus manos.');
 }catch(e){localStream?.getTracks().forEach(t=>t.stop());video.srcObject=null;say(e.message||'No se pudo iniciar la cámara.');}finally{starting=false;buttons();}
}
function stopRecording(){if(recorder?.state==='recording')recorder.stop();}
function closeAudio(){audioSource?.disconnect();audioGain?.disconnect();audioAnalyser?.disconnect();audioDestination?.stream.getTracks().forEach(t=>t.stop());audioCtx?.close().catch(()=>{});audioCtx=audioSource=audioGain=audioAnalyser=audioDestination=null;$('audio-meter').value=0;$('audio-value').textContent='Micrófono apagado';}
function stopCamera(){stopRecording();closeAudio();stream?.getTracks().forEach(t=>t.stop());stream=null;video.srcObject=null;tracked=false;lastPose=null;neutral=null;bodyPoints=null;state.body=null;state.torso={yaw:0,roll:0};bodyCurrent=null;bodyNeutral=null;bodyEnabled=false;handsEnabled=false;handPoints={};state.hands={};state.shoulders={left:0,right:0};shoulderNeutral=null;shoulderCurrent=null;poseImage=null;video.hidden=true;$('camera-toggle').checked=false;$('indicator').textContent='Cámara apagada';$('jaw-meter').value=0;$('jaw-value').textContent='0 %';if(rig){rig.apply({jawopen:0},{yaw:0,pitch:0,roll:0});render();}buttons();}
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
form.addEventListener('submit',e=>{if(recorder){e.preventDefault();say('Detén la grabación primero.');return;}if(!blob&&!$('file').files.length){e.preventDefault();say('Graba o selecciona una toma.');return;}stopCamera();platform.disabled=false;aspect.disabled=false;});
form.addEventListener('formdata',e=>{if(blob&&!$('file').files.length){e.formData.set('video',blob,'personaje.'+(blob.type.includes('mp4')?'mp4':'webm'));e.formData.set('avatar_key',recordedKey?'green':'original');}else{e.formData.set('avatar_key',$('upload-key').checked?'green':'original');}});
$('file').addEventListener('change',()=>{if($('file').files.length)discard();});
$('framing').addEventListener('change',()=>{if(!recorder){frameCamera();render();}});$('color').addEventListener('input',render);$('key-mode').addEventListener('change',()=>{buttons();render();});$('zoom').addEventListener('input',render);
form.elements.brand.addEventListener('change',()=>{const color=form.elements.brand.selectedOptions[0]?.dataset.color;if(/^#[0-9a-f]{6}$/i.test(color||'')){$('color').value=color;render();}});
platform.addEventListener('change',aspectOptions);aspect.addEventListener('change',resize);$('model').addEventListener('change',()=>loadModel($('model').files[0]));$('default').addEventListener('click',useOriginal);$('character').addEventListener('change',useOriginal);$('exposure').addEventListener('input',render);$('gain').addEventListener('input',()=>{if(audioGain)audioGain.gain.value=Number($('gain').value);});
for(const control of ['delivery','contact'])$(control).addEventListener('change',()=>{if(!rig||stream||recorder||loadingModel)return;demoUntil=0;const f=directPerformance({jawopen:0},{yaw:0,pitch:0,roll:0,body:null},{delivery:$('delivery').value,contact:Number($('contact').value)});rig.apply(f.values,f.pose,0);render();});
$('camera-toggle').addEventListener('change',()=>{video.hidden=!(stream&&$('camera-toggle').checked);});
$('capture-mode').addEventListener('change',()=>{const mode=$('capture-mode').value;$('body').checked=mode!=='face';$('hands').checked=mode==='full';if(mode==='full'){$('framing').value='gesture';frameCamera();render();}buttons();});
$('face-test').addEventListener('change',()=>{if(!rig||stream||recorder)return;demoUntil=0;const key=$('face-test').value;const v=naturalFace(FACE_CHECKS[key]??{},{},Number($('strength').value),Number($('jaw-limit').value));rig.apply(v,{yaw:0,pitch:0,roll:0,body:null,hands:{}},0);canvas.dataset.expression=key;$('jaw-meter').value=Math.round((v.jawopen??0)*100);$('jaw-value').textContent=$('jaw-meter').value+' %';render();say('Prueba facial manual: '+$('face-test').selectedOptions[0].textContent+'.');});
$('gesture-test').addEventListener('change',()=>{if(!rig?.handRig||stream||recorder)return;demoUntil=0;const g=$('gesture-test').value;const pose=g==='rest'?{yaw:0,pitch:0,roll:0,body:null,hands:{}}:{yaw:0,pitch:0,roll:0,...sampleUpperBody(g)};rig.apply({jawopen:0},pose,0);canvas.dataset.gesture=g;render();say(g==='rest'?'Postura neutra.':'Prueba de gestos del modelo (sin cámara).');});
$('jaw-test').addEventListener('input',()=>{if(!rig||stream||recorder||loadingModel)return;demoUntil=0;$('face-test').value='neutral';const v=naturalFace({jawopen:Number($('jaw-test').value)},{},Number($('strength').value),Number($('jaw-limit').value));rig.apply(v,{yaw:0,pitch:0,roll:0,body:null},0);$('jaw-meter').value=Math.round(v.jawopen*100);$('jaw-value').textContent=$('jaw-meter').value+' %';render();});
$('demo').addEventListener('click',()=>{if(!rig||stream||recorder)return;demoUntil=performance.now()+6000;say('Demostración silenciosa de mirada, gestos y formas de boca. No es sincronización de voz.');});$('start').addEventListener('click',()=>{demoUntil=0;startCamera();});$('calibrate').addEventListener('click',()=>{if(lastPose){neutral={...lastPose};neutralValues=neutralMedian(calibrationSamples.length?calibrationSamples:[lastValues]);if(bodyCurrent)bodyNeutral={...bodyCurrent};if(shoulderCurrent)shoulderNeutral={...shoulderCurrent};state.values=Object.create(null);say('Rostro neutro calibrado. Abre y cierra la boca con naturalidad.');}});$('record').addEventListener('click',record);$('stop').addEventListener('click',stopRecording);$('off').addEventListener('click',stopCamera);$('discard').addEventListener('click',discard);$('full').addEventListener('click',()=>{if($('stage').requestFullscreen)$('stage').requestFullscreen().catch(()=>say('Pantalla completa no disponible.'));});window.addEventListener('pagehide',()=>{stopCamera();cancelAnimationFrame(raf);landmarker?.close();poseLandmarker?.close();handLandmarker?.close();});
async function init(){
 if(form.dataset.ready!=='1'){say('Recursos de captura todavía no instalados. Puedes subir una toma existente.');return;}
 try{THREE=await import('three');({GLTFLoader}=await import('three/addons/loaders/GLTFLoader.js'));renderer=new THREE.WebGLRenderer({canvas,antialias:true,alpha:false,preserveDrawingBuffer:false});renderer.setPixelRatio(1);renderer.outputColorSpace=THREE.SRGBColorSpace;renderer.toneMapping=THREE.ACESFilmicToneMapping;renderer.toneMappingExposure=1.1;
 scene=new THREE.Scene();scene.background=new THREE.Color($('color').value);camera=new THREE.PerspectiveCamera(33,720/1280,.01,100);camera.position.set(0,.08,4.7);camera.lookAt(0,.03,0);
 scene.add(new THREE.HemisphereLight(0xffffff,0x687785,1.6));for(const [color,power,pos] of [[0xfff4e5,2.1,[2,3,5]],[0xe0edff,1.0,[-3,1,4]],[0xffffff,1.2,[0,3,-3]]]){const l=new THREE.DirectionalLight(color,power);l.position.set(...pos);scene.add(l);}
 original=buildCharacter();rig=original;scene.add(rig.group);aspectOptions();$('full').disabled=!$('stage').requestFullscreen;buttons();raf=requestAnimationFrame(animate);say('Cargando el presentador humano incluido…');await useOriginal();
 }catch(e){say('No se pudo iniciar el render 3D. '+(e.message??''));renderer=null;buttons();}
}
init();
