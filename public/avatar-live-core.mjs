export const FORMATS=Object.freeze({'9:16':[720,1280],'4:5':[864,1080],'1:1':[960,960],'16:9':[1280,720]});
export const clamp=(n,lo=0,hi=1)=>Number.isFinite(n)?Math.max(lo,Math.min(hi,n)):0;
export const keyName=s=>String(s).replace(/[^a-z0-9]/gi,'').toLowerCase();
export function scores(result){
 const out=Object.create(null);
 for(const v of result?.faceBlendshapes?.[0]?.categories??[]){const key=keyName(v.categoryName||v.displayName||'');if(key)out[key]=clamp(v.score);}
 return out;
}
// Geometric fallback when the classifier reports a weak or missing jaw signal.
export function mouthOpening(points,aspect=1){
 const ids=[13,14,61,291],p=ids.map(i=>points?.[i]);
 if(p.some(v=>!v||!Number.isFinite(v.x)||!Number.isFinite(v.y)))return 0;
 const dist=(a,b)=>Math.hypot((a.x-b.x)*aspect,a.y-b.y);
 const width=dist(p[2],p[3]);if(width<.015)return 0;
 return clamp((dist(p[0],p[1])/width-.018)*3.8);
}
export function faceValues(result,aspect=1){
 const out=scores(result);out.jawopen=Object.hasOwn(out,'jawopen')?out.jawopen:mouthOpening(result?.faceLandmarks?.[0],aspect);
 return out;
}
const ALIASES={mouthopen:'jawopen',mouthopening:'jawopen',jawdrop:'jawopen',visemeaa:'jawopen',visemea:'jawopen',visemeah:'jawopen',moutha:'jawopen',blinkleft:'eyeblinkleft',blinkright:'eyeblinkright',blinkl:'eyeblinkleft',blinkr:'eyeblinkright',eyesclosedl:'eyeblinkleft',eyesclosedr:'eyeblinkright',mouthsmilel:'mouthsmileleft',mouthsmiler:'mouthsmileright',smileleft:'mouthsmileleft',smileright:'mouthsmileright'};
export function morphKey(name){const k=keyName(name);return ALIASES[k]??k;}
// One physical control per mesh. Never add an ARKit jaw and a vowel viseme
// to the same face; both encode overlapping displacement.
export function morphBindings(dictionary){
 const entries=Object.entries(dictionary).map(([name,index])=>({name:keyName(name),key:morphKey(name),index}));
 const chosen=new Map();
 for(const e of entries){
  if(e.name.startsWith('viseme')&&e.key!=='jawopen')continue;
  const rank=e.name===e.key?3:e.name.startsWith('viseme')?1:2;
  if(!chosen.has(e.key)||chosen.get(e.key).rank<rank)chosen.set(e.key,{...e,rank});
 }
 return [...chosen.values()].map(({key,index})=>({key,index}));
}
export function naturalFace(values,baseline={},gain=1,jawLimit=.48){
 const v=Object.create(null);
 for(const [key,value] of Object.entries(values)){
  const zero=clamp(baseline[key]??0,0,.8);
  const x=clamp((value-zero-.015)/Math.max(.2,1-zero));
  v[key]=clamp(x*gain);
 }
 const opening=clamp(v.jawopen??0)*clamp(jawLimit,.15,.8);
 v.jawopen=opening;
 // Opening and closure oppose one another. Lower-lip/stretch morphs
 // overlap jaw displacement; keep a shared conservative deformation budget.
 v.mouthclose=clamp(v.mouthclose??0)*opening;
 for(const side of ['left','right']){
  v['mouthlowerdown'+side]=clamp(v['mouthlowerdown'+side]??0)*.35*(1-opening);
  v['mouthstretch'+side]=clamp(v['mouthstretch'+side]??0)*.35*(1-opening);
  v['mouthsmile'+side]=clamp(v['mouthsmile'+side]??0)*.65*(1-opening);
 }
 const round=Math.max(v.mouthpucker??0,v.mouthfunnel??0);
 if(round>.01){v.mouthpucker=(v.mouthpucker??0)*.65;v.mouthfunnel=(v.mouthfunnel??0)*.45;}
 return v;
}
export function vrmFace(v){
 const jaw=clamp(v.jawopen??0),round=clamp(Math.max(v.mouthpucker??0,v.mouthfunnel??0)),smile=clamp(((v.mouthsmileleft??0)+(v.mouthsmileright??0))/2);
 const vowel={aa:jaw*(1-round),oh:jaw*round,ou:round*(1-jaw)*.35,ih:0,ee:0};
 return {...vowel,
 blinkLeft:clamp(v.eyeblinkleft??0),blinkRight:clamp(v.eyeblinkright??0),blink:clamp(((v.eyeblinkleft??0)+(v.eyeblinkright??0))/2),happy:smile*.45*(1-jaw)};
}
export function facePose(points){
 if(!points||points.length<468)return null;
 const l=points[33],r=points[263],n=points[1],top=points[10],bottom=points[152];
 if([l,r,n,top,bottom].some(p=>!p||!Number.isFinite(p.x)||!Number.isFinite(p.y)))return null;
 const dx=r.x-l.x,dy=r.y-l.y,span=Math.hypot(dx,dy),height=Math.hypot(bottom.x-top.x,bottom.y-top.y);
 if(span<.015||height<.03)return null;
 return {yaw:clamp((n.x-(l.x+r.x)/2)/span*2,-.8,.8),pitch:clamp((n.y-(l.y+r.y)/2)/height*2,-.8,.8),roll:Math.atan2(dy,dx)};
}
export function deltaPose(p,neutral){return {yaw:clamp((p.yaw-neutral.yaw)*1.8,-.7,.7),pitch:clamp((p.pitch-neutral.pitch)*1.6,-.5,.5),roll:clamp(p.roll-neutral.roll,-.6,.6)};}
export function smooth(previous,next,amount=.28){return previous+(next-previous)*amount;}
export const MAX_MODEL_BYTES=150*1024*1024;
export function modelBudget(j){
 const nodes=(j.nodes??[]).length,meshes=(j.meshes??[]).length,accessors=j.accessors??[];
 if(nodes>5000||meshes>2000||accessors.length>20000)throw Error('Modelo fuera del límite: '+nodes+' nodos, '+meshes+' mallas, '+accessors.length+' atributos. Máximo 5000/2000/20000.');
 const sizes={5120:1,5121:1,5122:2,5123:2,5125:4,5126:4},lanes={SCALAR:1,VEC2:2,VEC3:3,VEC4:4,MAT2:4,MAT3:9,MAT4:16};
 let bytes=0;
 for(const a of accessors){
  if(!Number.isSafeInteger(a.count)||a.count<0||!sizes[a.componentType]||!lanes[a.type])throw Error('Atributo GLB inválido.');
  // Conservative estimate: allow aligned/expanded 32-bit attributes, even for compressed files.
  bytes+=a.count*lanes[a.type]*Math.max(4,sizes[a.componentType]);
  if(bytes>512*1024*1024)throw Error('Geometría expandida superior a 512 MiB. Reduce la resolución de mallas o morph targets, no solo el tamaño del archivo.');
 }
 return {nodes,meshes,geometryMiB:Math.ceil(bytes/1048576),heavy:bytes>96*1024*1024||meshes>200||nodes>600};
}
export function validateGlb(buffer){
 if(!(buffer instanceof ArrayBuffer)||buffer.byteLength<20||buffer.byteLength>MAX_MODEL_BYTES)throw Error('GLB vacío o superior a 150 MiB.');
 const d=new DataView(buffer);
 if(d.getUint32(0,true)!==0x46546c67||d.getUint32(4,true)!==2||d.getUint32(8,true)!==buffer.byteLength)throw Error('Usa un GLB 2.0 autocontenido.');
 const len=d.getUint32(12,true);
 if(d.getUint32(16,true)!==0x4e4f534a||len<2||len>12*1024*1024||20+len>buffer.byteLength)throw Error('Cabecera GLB no válida.');
 const j=JSON.parse(new TextDecoder().decode(new Uint8Array(buffer,20,len)));
 if(j.asset?.version!=='2.0')throw Error('Versión GLB no compatible.');
 // Only embedded bufferViews/BIN, not remote, relative, or data URLs. No compressed custom loaders.
 if([...(j.buffers??[]),...(j.images??[])].some(x=>x.uri!==undefined))throw Error('Exporta todos los recursos dentro del GLB; no se admiten URLs externas.');
 if((j.extensionsRequired??[]).some(e=>!['KHR_materials_unlit','KHR_texture_transform','KHR_materials_clearcoat','KHR_materials_specular','KHR_materials_ior','KHR_materials_emissive_strength','KHR_materials_transmission','KHR_materials_volume','KHR_mesh_quantization','EXT_texture_webp','KHR_draco_mesh_compression','EXT_meshopt_compression','VRM','VRMC_vrm','VRMC_materials_mtoon','VRMC_springBone','VRMC_node_constraint','VRMC_materials_hdr_emissiveMultiplier'].includes(e)))throw Error('El GLB exige una extensión no compatible. Exporta sin KTX2 u otras extensiones no admitidas.');
 modelBudget(j);
 return j;
}
export function recorderType(MR){return ['video/webm;codecs=vp8,opus','video/webm','video/mp4'].find(t=>MR.isTypeSupported(t))??'';}

/** Convert MediaPipe world-space segment into camera-facing 3D direction. */
export function poseDirection(points,a,b){
 const p=points?.[a],q=points?.[b];
 if(!p||!q||[p,q].some(v=>[v.x,v.y,v.z].some(n=>!Number.isFinite(n))||(v.visibility??1)<.6||(v.presence??1)<.6))return null;
 const x=q.x-p.x,y=p.y-q.y,z=p.z-q.z,length=Math.hypot(x,y,z);
 return length>.025?[x/length,y/length,z/length]:null;
}
export const POSE_SEGMENTS=Object.freeze([
 ['leftUpperArm','leftLowerArm',11,13],['leftLowerArm','leftHand',13,15],
 ['rightUpperArm','rightLowerArm',12,14],['rightLowerArm','rightHand',14,16],
 ['leftUpperLeg','leftLowerLeg',23,25],['leftLowerLeg','leftFoot',25,27],
 ['rightUpperLeg','rightLowerLeg',24,26],['rightLowerLeg','rightFoot',26,28]
]);

// Aim the arm down in scene coordinates, regardless of the authored local axes.
export function restArmDirection(name,side){
 if(!/(UpperArm|LowerArm)$/.test(name))return null;
 const sign=side<0?-1:1;
 return [sign*(name.endsWith('UpperArm')?.24:.12),-.97,name.endsWith('LowerArm')?.16:0];
}
export function presenterFrame(height,aspect,mode='portrait'){
 const close=mode==='close';
 const h=height*(close ? .25 : .33),w=height*(close ? .16 : .19);
 return {height:Math.max(h,w/Math.max(.1,aspect)),offset:height*(close ? .015 : .05)};
}
