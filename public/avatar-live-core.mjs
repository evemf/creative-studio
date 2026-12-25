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
export function lipGeometry(points,aspect=1){
 const p=[61,291,13,14,33,263].map(i=>points?.[i]);
 if(p.some(v=>!v||!Number.isFinite(v.x)||!Number.isFinite(v.y)))return null;
 const dist=(a,b)=>Math.hypot((a.x-b.x)*aspect,a.y-b.y),eyes=dist(p[4],p[5]),width=dist(p[0],p[1]);
 return eyes>.03&&width>.012?{lipwidthratio:clamp(width/eyes,0,1.3),lipopenratio:clamp(dist(p[2],p[3])/width,0,1)}:null;
}
/** Independent iris position in the local eye plane, normalized by eye width.
 * Fallback only when the detector does not supply the corresponding blendshapes. */
export function irisGaze(points,side,aspect=1){
 const ids=side==='left'?[362,263,386,374,473]:[33,133,159,145,468];
 const a=ids.map(i=>points?.[i]);
 if(a.some(p=>!p||!Number.isFinite(p.x)||!Number.isFinite(p.y)))return null;
 const [l,r,top,bottom,iris]=a.map(p=>({x:p.x*aspect,y:p.y}));
 const dx=r.x-l.x,dy=r.y-l.y,w=Math.hypot(dx,dy);
 if(w<.012)return null;
 const ux=dx/w,uy=dy/w,cx=(l.x+r.x)/2,cy=(l.y+r.y)/2;
 const h=Math.abs(-(bottom.x-top.x)*uy+(bottom.y-top.y)*ux);
 if(h/w<.12)return null; // closed or almost closed eyelid
 const x=clamp(((iris.x-cx)*ux+(iris.y-cy)*uy)/w*3,-1,1);
 const y=clamp(-((iris.x-(top.x+bottom.x)/2)*-uy+(iris.y-(top.y+bottom.y)/2)*ux)/h*1.7,-1,1);
 return {x,y};
}
export function faceValues(result,aspect=1){
 const out=scores(result);out.jawopen=Object.hasOwn(out,'jawopen')?out.jawopen:mouthOpening(result?.faceLandmarks?.[0],aspect);
 for(const side of ['left','right']){const k='eyeblink'+side,g=landmarkBlink(result?.faceLandmarks?.[0],side,aspect);if(!Object.hasOwn(out,k))out[k]=g;else if(g>.85)out[k]=Math.max(out[k],g*.92);}
 const geometry=lipGeometry(result?.faceLandmarks?.[0],aspect);
 if(geometry){
  Object.assign(out,geometry);
  // Complete geometric evidence can rescue a weak classifier, without
  // mistaking incomplete landmarks for an open mouth.
  const measured=mouthOpening(result.faceLandmarks[0],aspect);
  if(geometry.lipopenratio>.065)out.jawopen=Math.max(out.jawopen,measured*.88);
  else if(geometry.lipopenratio<.022)out.jawopen=Math.min(out.jawopen,.075); // visible closure beats a stale jaw score
 }
 for(const side of ['left','right']){
  const g=irisGaze(result?.faceLandmarks?.[0],side,aspect);if(!g)continue;
  const x=side==='left'?g.x:-g.x;
  for(const [key,val] of [['eyelookout',Math.max(0,x)],['eyelookin',Math.max(0,-x)],['eyelookup',Math.max(0,g.y)],['eyelookdown',Math.max(0,-g.y)]])if(!Object.hasOwn(out,key+side))out[key+side]=val;
 }
 return out;
}
const ALIASES={mouthopen:'jawopen',mouthopening:'jawopen',jawdrop:'jawopen',visemeaa:'jawopen',visemea:'jawopen',visemeah:'jawopen',moutha:'jawopen',blinkleft:'eyeblinkleft',blinkright:'eyeblinkright',blinkl:'eyeblinkleft',blinkr:'eyeblinkright',eyesclosedl:'eyeblinkleft',eyesclosedr:'eyeblinkright',tongue:'tongueout',tongueextend:'tongueout',tongueprotrusion:'tongueout',mouthsmilel:'mouthsmileleft',mouthsmiler:'mouthsmileright',smileleft:'mouthsmileleft',smileright:'mouthsmileright'};
export function morphKey(name){const k=keyName(name);return ALIASES[k]??k;}
// One physical control per mesh. Never add an ARKit jaw and a vowel viseme
// to the same face; both encode overlapping displacement.
export const FACIAL_KEYS=new Set(['browdownleft','browdownright','browinnerup','browouterupleft','browouterupright','cheekpuff','cheeksquintleft','cheeksquintright','eyeblinkleft','eyeblinkright','eyelookdownleft','eyelookdownright','eyelookinleft','eyelookinright','eyelookoutleft','eyelookoutright','eyelookupleft','eyelookupright','eyesquintleft','eyesquintright','eyewideleft','eyewideright','jawforward','jawleft','jawopen','jawright','mouthclose','mouthdimpleleft','mouthdimpleright','mouthfrownleft','mouthfrownright','mouthfunnel','mouthleft','mouthlowerdownleft','mouthlowerdownright','mouthpressleft','mouthpressright','mouthpucker','mouthright','mouthrolllower','mouthrollupper','mouthshruglower','mouthshrugupper','mouthsmileleft','mouthsmileright','mouthstretchleft','mouthstretchright','mouthupperupleft','mouthupperupright','nosesneerleft','nosesneerright','tongueout']);
export function morphBindings(dictionary){
 const entries=Object.entries(dictionary).map(([name,index])=>({name:keyName(name),key:morphKey(name),index}));
 const chosen=new Map();
 for(const e of entries){
  if(!FACIAL_KEYS.has(e.key)||(e.name.startsWith('viseme')&&e.key!=='jawopen'))continue;
  const rank=e.name===e.key?3:e.name.startsWith('viseme')?1:2;
  if(!chosen.has(e.key)||chosen.get(e.key).rank<rank)chosen.set(e.key,{...e,rank});
 }
 return uniqueMorphBindings([...chosen.values()].sort((a,b)=>b.rank-a.rank).map(({key,index})=>({key,index})));
}
export function naturalFace(values,baseline={},gain=1,jawLimit=.48,{faithful=false}={}){
 const v=Object.create(null);
 for(const [key,value] of Object.entries(values)){
  if(key==='lipwidthratio'||key==='lipopenratio')continue;
  const zero=key.startsWith('eyeblink')||key.startsWith('eyelook')?0:clamp(baseline[key]??0,0,.8);
  const x=clamp((value-zero-.015)/Math.max(.2,1-zero));
  v[key]=clamp(x*gain);
 }
 const neutralWidth=baseline.lipwidthratio,liveWidth=values.lipwidthratio;
 // A narrow rounded mouth can be missed by the blendshape classifier. Only
 // supplement when calibrated width and vertical opening both support it.
 if(Number.isFinite(neutralWidth)&&neutralWidth>.12&&Number.isFinite(liveWidth)&&values.lipopenratio>.055){
  const narrow=clamp((1-liveWidth/neutralWidth-.09)*3.1),rounded=narrow*clamp((values.lipopenratio-.055)*5);
  v.mouthpucker=Math.max(v.mouthpucker??0,rounded*.85);v.mouthfunnel=Math.max(v.mouthfunnel??0,rounded*.55);
 }
 const opening=clamp(v.jawopen??0)*clamp(jawLimit,.15,1);
 v.jawopen=opening;
 // Opening and closure oppose one another. Lower-lip/stretch morphs
 // overlap jaw displacement; keep a shared conservative deformation budget.
 // Preserve explicit lip seal independently of jaw articulation. Geometry
 // can suppress residual opening, but does not erase lip press or rounding.
 const seal=clamp(v.mouthclose??0);
 v.mouthclose=seal*(1-opening*.35);
 if(Number.isFinite(values.lipopenratio)&&values.lipopenratio<.022)v.jawopen=Math.min(opening,.035);
 for(const side of ['left','right']){
  const press=clamp(v['mouthpress'+side]??0);
  v['mouthpress'+side]=press*(1-v.jawopen*.35);
  const blink=clamp(v['eyeblink'+side]??0);
  v['eyewide'+side]=clamp(v['eyewide'+side]??0)*(1-blink);
 }
 for(const side of ['left','right']){
  v['mouthlowerdown'+side]=clamp(v['mouthlowerdown'+side]??0)*(faithful?.85*(1-.35*opening):.35*(1-opening));
  v['mouthstretch'+side]=clamp(v['mouthstretch'+side]??0)*(faithful?.95*(1-.25*opening):.65*(1-.6*opening));
  v['mouthsmile'+side]=clamp(v['mouthsmile'+side]??0)*(faithful?1-.12*opening:.95*(1-.35*opening));
 }
 const round=Math.max(v.mouthpucker??0,v.mouthfunnel??0);
 if(round>.01){const p=clamp(v.mouthpucker??0),f=clamp(v.mouthfunnel??0),total=Math.max(1,p+f);v.mouthpucker=p/total;v.mouthfunnel=f/total;for(const side of ['left','right'])v['mouthstretch'+side]*=1-.65*round;}
 return v;
}
export function vrmFace(v){
 const jaw=clamp(v.jawopen??0),round=clamp(Math.max(v.mouthpucker??0,v.mouthfunnel??0)),smile=clamp(((v.mouthsmileleft??0)+(v.mouthsmileright??0))/2);
 const vowel=vowelWeights(v);
 return {...vowel,
 blinkLeft:clamp(v.eyeblinkleft??0),blinkRight:clamp(v.eyeblinkright??0),blink:clamp(((v.eyeblinkleft??0)+(v.eyeblinkright??0))/2),happy:smile*.85*(1-jaw*.35),angry:clamp(((v.browdownleft??0)+(v.browdownright??0))*.18),sad:clamp(((v.mouthfrownleft??0)+(v.mouthfrownright??0))*.22),surprised:clamp((v.browinnerup??0)*.6*(1-jaw*.35))};
}
export function faceMatrixPose(matrix){
 const m=matrix?.data;
 if(matrix?.rows!==4||matrix?.columns!==4||!m||m.length!==16||!Array.from(m).every(Number.isFinite))return null;
 const n=Math.hypot(m[0],m[1],m[2]),v=Math.hypot(m[4],m[5],m[6]),z=Math.hypot(m[8],m[9],m[10]);
 if(Math.min(n,v,z)<1e-6)return null;
 const dot=(i,k,a,b)=>(m[i]*m[k]+m[i+1]*m[k+1]+m[i+2]*m[k+2])/(a*b);
 if(Math.max(Math.abs(dot(0,4,n,v)),Math.abs(dot(0,8,n,z)),Math.abs(dot(4,8,v,z)))>.12)return null;
 const det=(m[0]*(m[5]*m[10]-m[6]*m[9])-m[4]*(m[1]*m[10]-m[2]*m[9])+m[8]*(m[1]*m[6]-m[2]*m[5]))/(n*v*z);
 if(det<.85||det>1.15)return null;
 // MediaPipe facial transform uses camera-space Y up. Match the existing
 // landmark head convention (positive yaw toward image right, roll clockwise).
 const yaw=Math.atan2(m[8]/z,m[10]/z),pitch=Math.asin(clamp(-m[9]/z,-1,1)),roll=-Math.atan2(m[1]/n,m[5]/v);
 return {yaw,pitch,roll};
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
 const gesture=mode==='gesture';
 const h=height*(gesture ? .57 : close ? .25 : .33),w=height*(gesture ? .36 : close ? .16 : .19);
 return {height:Math.max(h,w/Math.max(.1,aspect)),offset:height*(gesture ? .18 : close ? .015 : .05)};
}

// Presenter retargeting is independent of the model. Never infer the speaker's
// emotion from biometric data: these are voluntary expression controls and
// optional artistic direction, not emotion recognition.
export const DELIVERY=Object.freeze({
 natural:{},warm:{mouthsmileleft:.16,mouthsmileright:.18,cheeksquintleft:.06,cheeksquintright:.06,browinnerup:.045},
 serious:{browdownleft:.09,browdownright:.09,mouthpressleft:.06,mouthpressright:.06},
 enthusiastic:{mouthsmileleft:.23,mouthsmileright:.23,browinnerup:.12,browouterupleft:.07,browouterupright:.07},
 empathetic:{browinnerup:.16,mouthsmileleft:.07,mouthsmileright:.07}
});
export function gazeVector(v){
 return {x:clamp(((v.eyelookoutleft??0)-(v.eyelookinleft??0)+(v.eyelookinright??0)-(v.eyelookoutright??0))*.5,-1,1),
 y:clamp(((v.eyelookupleft??0)+(v.eyelookupright??0)-(v.eyelookdownleft??0)-(v.eyelookdownright??0))*.5,-1,1)};
}
export function applyGaze(v,x,y){
 x=clamp(x,-1,1);y=clamp(y,-1,1);
 return {...v,eyelookoutleft:Math.max(0,x),eyelookinleft:Math.max(0,-x),eyelookinright:Math.max(0,x),eyelookoutright:Math.max(0,-x),
 eyelookupleft:Math.max(0,y),eyelookupright:Math.max(0,y),eyelookdownleft:Math.max(0,-y),eyelookdownright:Math.max(0,-y)};
}
export const SHOT_YAW=Object.freeze({front:0,left:-Math.PI/5,right:Math.PI/5,'profile-left':-Math.PI/2,'profile-right':Math.PI/2});
export const shotYaw=angle=>SHOT_YAW[angle]??0;
export const trackingFresh=(last,now,maxAge=250)=>Number.isFinite(last)&&last>0&&now>=last&&now-last<=maxAge;
/** Retain each observed joint/hand independently for a brief dropout. Never fabricate coordinates or reuse an expired sample. */
export function retainTracked(cache,observations,now,ttl=180,valid=x=>!!x){
 const result={};
 for(const [key,value] of Object.entries(observations??{}))if(valid(value))cache[key]={value,at:now};
 for(const [key,entry] of Object.entries(cache)){
  if(now>=entry.at&&now-entry.at<=ttl)result[key]=entry.value;
  else delete cache[key];
 }
 return result;
}
export function observedPosePoint(p){return !!p&&[p.x,p.y,p.z].every(Number.isFinite)&&(p.visibility??1)>=.6&&(p.presence??1)>=.6;}
/** Relative lateness keeps both auxiliary detectors scheduled, even at low frame rates. */
export function nextAuxiliary(now,bodyAt,handsAt,bodyDue,handDue,bodyInterval=65,handInterval=65){
 if(!bodyDue&&!handDue)return null;if(!bodyDue)return 'hands';if(!handDue)return 'body';
 return (now-bodyAt)/bodyInterval>=(now-handsAt)/handInterval?'body':'hands';
}
export function directPerformance(values,pose,{delivery='natural',contact=.65,style=1,cameraYaw=0}={}){
 let v={...values};const jaw=clamp(v.jawopen??0);
 for(const [k,amount] of Object.entries(DELIVERY[delivery]??{})){
  const oral=k.startsWith('mouth'),weight=clamp(style)*amount*(oral?1-jaw:1);
  v[k]=clamp((v[k]??0)+weight*(1-(v[k]??0)));
 }
 // Preserve a deliberate glance in faithful mode. Presenter mode partially
 // compensates head rotation, not by freezing the head or crossing the eyes.
 const k=clamp(contact),g=gazeVector(v),head={...pose,
 yaw:clamp(clamp(pose.yaw??0,-.7,.7)*(1-.3*k)-clamp(cameraYaw,-1.57,1.57)*.48*k,-.7,.7),pitch:clamp(pose.pitch??0,-.5,.5)*(1-.25*k),roll:clamp(pose.roll??0,-.6,.6)*(1-.25*k)};
 const x=clamp(g.x*(1-k)+(head.yaw+clamp(cameraYaw,-1.57,1.57))/.48*k,-.8,.8),y=clamp(g.y*(1-k)+head.pitch/.42*k,-.65,.65);
 if(k>0)v=applyGaze(v,x,y);
 return {values:v,pose:head};
}
export function temporalAlpha(dt,tau){return 1-Math.exp(-clamp(dt,0,.2)/Math.max(.008,tau));}
export function smoothPerformance(previous,target,dt,response=.35){
 const out=Object.create(null),scale=.35/clamp(response,.15,.65);
 for(const key of new Set([...Object.keys(previous),...Object.keys(target)])){
  const a=previous[key]??0,b=target[key]??0;
  // Blink closure and release must not be delayed by head smoothing.
  const tau=key.startsWith('eyeblink')?(b>a?.025:.045):key.startsWith('mouth')||key.startsWith('jaw')?(b>a?.045:.06):key.startsWith('eyelook')?.065:.105;
  out[key]=smooth(a,b,temporalAlpha(dt,tau*scale));
 }
 return out;
}
export function neutralMedian(samples){
 const out={};if(!samples.length)return out;
 for(const k of new Set(samples.flatMap(s=>Object.keys(s)))){
  // Do not calibrate away a blink or intentional gaze.
  if(k.startsWith('eyeblink')||k.startsWith('eyelook'))continue;
  const a=samples.map(s=>s[k]??0).sort((a,b)=>a-b);out[k]=a[Math.floor(a.length/2)];
 }
 return out;
}
export function landmarkBlink(points,side,aspect=1){
 const ids=side==='left'?[362,385,387,263,373,380]:[33,160,158,133,153,144];
 const p=ids.map(i=>points?.[i]);if(p.some(x=>!x||!Number.isFinite(x.x)||!Number.isFinite(x.y)))return 0;
 const dist=(a,b)=>Math.hypot((a.x-b.x)*aspect,a.y-b.y),w=dist(p[0],p[3]);
 if(w<.012)return 0;
 return clamp((.25-(dist(p[1],p[5])+dist(p[2],p[4]))/(2*w))/.18);
}
export function vowelWeights(v){
 const jaw=clamp(v.jawopen??0),round=clamp(Math.max(v.mouthpucker??0,v.mouthfunnel??0)),wide=clamp(((v.mouthstretchleft??0)+(v.mouthstretchright??0)+(v.mouthsmileleft??0)+(v.mouthsmileright??0))*.65);
 const spread=wide*(1-round),open=jaw*(1-round)*(1-spread),narrow=round*(1-jaw);
 return {aa:open,oh:jaw*round,ou:narrow*.28,ee:jaw*spread*.55,ih:jaw*spread*.45};
}
// Only use the vowel family on meshes without a native jaw morph.
// These weights are visual approximations from captured lip shape, not speech phonemes.
export function visemeBindings(dictionary){
 const entries=Object.entries(dictionary),native=entries.some(([n])=>morphKey(n)==='jawopen'&&!keyName(n).startsWith('viseme'));
 if(native)return [];
 const names={visemeaa:'aa',visemea:'aa',visemeah:'aa',visemee:'ee',visemei:'ih',visemeo:'oh',visemeu:'ou',visemepp:'closed',visemesil:'silence'};
 return entries.flatMap(([n,index])=>names[keyName(n)]?[{index,key:names[keyName(n)]}]:[]);
}
export function expressionPreview(time,delivery='warm'){
 // A silent staged demonstration, deliberately not labelled speech or lip sync.
 const t=Math.max(0,time),beat=Math.max(0,Math.sin(t*7.1))*.75;
 const blink=Math.max(0,1-Math.abs(t%3.8-2.1)/.115);
 const values={jawopen:beat,mouthpucker:Math.max(0,Math.sin(t*3.1))*.48,mouthstretchleft:Math.max(0,Math.cos(t*2.7))*.35,mouthstretchright:Math.max(0,Math.cos(t*2.7))*.35,eyeblinkleft:blink,eyeblinkright:blink,browinnerup:Math.max(0,Math.sin(t*1.7))*.18};
 return {values,pose:{yaw:.09*Math.sin(t*.95),pitch:.045*Math.sin(t*1.8),roll:.035*Math.sin(t*.7),body:null}};
}

export function torsoPose(points){const l=points?.[11],r=points?.[12];if(!l||!r||[l,r].some(p=>[p.x,p.y,p.z].some(v=>!Number.isFinite(v))||(p.visibility??1)<.6))return null;const span=Math.abs(l.x-r.x);if(span<.06)return null;const hips=[points?.[23],points?.[24]],valid=hips.every(observedPosePoint);
 const pitch=valid?Math.atan2((l.z+r.z-hips[0].z-hips[1].z)/2,(hips[0].y+hips[1].y-l.y-r.y)/2):null;
 return {yaw:clamp(Math.atan2(r.z-l.z,span),-.5,.5),roll:clamp(Math.atan2(r.y-l.y,span),-.4,.4),pitch:pitch===null?null:clamp(pitch,-.55,.55)};}
export function torsoDelta(p,n){return {yaw:p&&n?clamp(p.yaw-n.yaw,-.45,.45):0,roll:p&&n?clamp(p.roll-n.roll,-.35,.35):0,pitch:Number.isFinite(p?.pitch)&&Number.isFinite(n?.pitch)?clamp(p.pitch-n.pitch,-.45,.45):0};}

export const FACE_CHECKS=Object.freeze({neutral:{},surprise:{jawopen:.96,eyewideleft:.75,eyewideright:.75,browinnerup:.8,browouterupleft:.65,browouterupright:.65},round:{jawopen:.22,mouthpucker:.95,mouthfunnel:.5},smile:{mouthsmileleft:.85,mouthsmileright:.85,cheeksquintleft:.35,cheeksquintright:.35},laugh:{jawopen:.72,mouthsmileleft:.95,mouthsmileright:.95,cheeksquintleft:.65,cheeksquintright:.65,eyesquintleft:.25,eyesquintright:.25},tongue:{jawopen:.8,tongueout:1},tongueleft:{jawopen:.8,tongueout:1,tongueleft:1},tongueright:{jawopen:.8,tongueout:1,tongueright:1},tongueup:{jawopen:.8,tongueout:1,tongueup:1},tonguedown:{jawopen:.8,tongueout:1,tonguedown:1},frown:{browdownleft:.85,browdownright:.85,mouthfrownleft:.7,mouthfrownright:.7},look:{eyelookoutleft:.8,eyelookinright:.8},blink:{eyeblinkleft:1,eyeblinkright:1},seal:{mouthclose:1,mouthpressleft:.85,mouthpressright:.85},sneer:{nosesneerleft:.85,nosesneerright:.75,mouthupperupleft:.65,mouthupperupright:.65},puff:{cheekpuff:.9,mouthclose:.7},asymmetry:{mouthsmileleft:.8,mouthfrownright:.25,browouterupleft:.85},wink:{eyeblinkleft:1,browouterupright:.6},look_up:{eyelookupleft:.8,eyelookupright:.8},look_down:{eyelookdownleft:.8,eyelookdownright:.8}});


// Acoustic performance, not phoneme alignment or inferred emotion.
// Use attack/release envelopes, spectral balance and irregular blink timing.
export function scriptedPerformance(samples,bins,sampleRate,time,dt,previous={}){
 const t=Math.max(0,Number(time)||0),step=clamp(dt,0,.1);
 let sum=0;for(const x of samples)if(Number.isFinite(x))sum+=x*x;
 const rms=Math.sqrt(sum/Math.max(1,samples.length));
 const target=clamp((rms-.009)*8.5),level=smooth(previous.level??0,target,temporalAlpha(step,target>(previous.level??0)?.035:.11));
 const accent=smooth(previous.accent??0,clamp((target-(previous.level??0))*3),temporalAlpha(step,.12));
 let low=0,mid=0,high=0;
 const hz=sampleRate/(2*Math.max(1,bins.length));
 for(let i=1;i<bins.length;i++){
  const f=i*hz,v=Number.isFinite(bins[i])?Math.pow(10,clamp(bins[i],-100,0)/10):0;
  if(f>=180&&f<650)low+=v;else if(f>=650&&f<2300)mid+=v;else if(f>=2300&&f<5500)high+=v;
 }
 const total=low+mid+high+1e-8,round=clamp(low/total),wide=clamp(mid/total),hiss=clamp(high/total);
 // Irregular blinks are independent of speech; no identical periodic loop.
 let next=previous.nextBlink??2.1,blinkAt=previous.blinkAt??-10,index=previous.index??0;
 if(t>=next){blinkAt=t;index++;next=t+2.6+1.9*(.5+.5*Math.sin(index*12.9898));}
 const elapsed=t-blinkAt,blink=elapsed>=0&&elapsed<.18?Math.sin(Math.PI*elapsed/.18):0;
 const jaw=level*(.65+.24*wide-.18*hiss),side=Math.sin(t*.47+.6),breath=Math.sin(t*1.1)*.012;
 const values=applyGaze({jawopen:jaw,mouthclose:level*hiss*.24,mouthpucker:level*round*.66,mouthfunnel:level*round*.35,
 mouthstretchleft:level*wide*.32,mouthstretchright:level*wide*.29,mouthpressleft:level*hiss*.13,mouthpressright:level*hiss*.13,
 eyeblinkleft:blink,eyeblinkright:blink*.97,browinnerup:accent*.22,browouterupleft:accent*.15,browouterupright:accent*.10},side*.12,Math.sin(t*.39)*.07);
 const pose={yaw:side*(.045+level*.045),pitch:breath-accent*.08,roll:Math.sin(t*.31)*.03+accent*.015};
 return {level,accent,nextBlink:next,blinkAt,index,values,pose};
}

/** Resolve every canonical channel independently, preferring native expression names. */
export function expressionBindings(names){
 const chosen=new Map();
 for(const name of names){const normalized=keyName(name),key=morphKey(name);if(!FACIAL_KEYS.has(key)||normalized.startsWith('viseme'))continue;const rank=normalized===key?2:1;if(!chosen.has(key)||chosen.get(key).rank<rank)chosen.set(key,{name,key,rank});}
 return [...chosen.values()].map(({name,key})=>({name,key}));
}
export function facialCoverage(direct=[],approximate=[]){
 const native=new Set(direct),fallback=new Set(approximate);
 return [...FACIAL_KEYS].map(key=>({key,mode:native.has(key)?'direct':fallback.has(key)?'approximate':'missing'}));
}
/** Avoid writing the same physical morph index twice, even if a model aliases names. */
export function uniqueMorphBindings(bindings){
 const used=new Set();return bindings.filter(b=>{if(used.has(b.index))return false;used.add(b.index);return true;});
}
export function nativeFaceValues(values,baseline={},gain=1,jawLimit=1){
 const out=Object.create(null);
 for(const key of FACIAL_KEYS){const zero=key.startsWith('eyeblink')||key.startsWith('eyelook')?0:clamp(baseline[key]??0,0,.8);out[key]=clamp((clamp(values[key]??0)-zero-.005)/Math.max(.2,1-zero)*gain);}
 out.jawopen*=clamp(jawLimit,.15,1);
 // Opposed directions cannot both be fully active. Lip seal and jaw opening
 // ARE independent anatomical actions; do not erase one based on the other.
 for(const [a,b] of [['jawleft','jawright'],['mouthleft','mouthright'],...['left','right'].flatMap(side=>[['eyelookin'+side,'eyelookout'+side],['eyelookup'+side,'eyelookdown'+side]])]){
  const common=Math.min(out[a],out[b]);out[a]-=common;out[b]-=common;
 }
 for(const side of ['left','right'])out['eyewide'+side]*=1-out['eyeblink'+side];
 return out;
}

/** Pelvis and foot directions are observable with one camera only when their
 * landmarks are visible. No invented displacement or foot-ground contact. */
export function pelvisPose(points){
 const l=points?.[23],r=points?.[24];
 if(!observedPosePoint(l)||!observedPosePoint(r))return null;
 const x=l.x-r.x,y=l.y-r.y,z=l.z-r.z,span=Math.hypot(x,z);
 if(span<.06)return null;
 return {yaw:clamp(Math.atan2(r.z-l.z,Math.abs(x)),-.8,.8),roll:clamp(Math.atan2(r.y-l.y,span),-.45,.45)};
}
export function pelvisDelta(p,n){
 return {yaw:p&&n?clamp(p.yaw-n.yaw,-.65,.65):0,roll:p&&n?clamp(p.roll-n.roll,-.4,.4):0};
}
export function footPose(points,side){
 const [heel,toe]=side==='left'?[29,31]:[30,32];
 const d=poseDirection(points,heel,toe);
 if(!d)return null;
 const horizontal=Math.hypot(d[0],d[2]);
 if(horizontal<.10)return null;
 return {yaw:Math.atan2(d[0],d[2]),pitch:Math.atan2(-d[1],horizontal)};
}
export function footDelta(p,n){
 if(!p||!n)return {yaw:0,pitch:0};
 const difference=Math.atan2(Math.sin(p.yaw-n.yaw),Math.cos(p.yaw-n.yaw));
 return {yaw:clamp(difference,-.9,.9),pitch:clamp(p.pitch-n.pitch,-.85,.85)};
}
/** Confidence and recency are independent of whether the detector loop is alive. */
export function captureCoverage(points,hands,face){
 const count=(segments)=>segments.filter(([a,b])=>!!poseDirection(points,a,b)).length;
 return {face:!!face,arms:count([[11,13],[13,15],[12,14],[14,16]]),legs:count([[23,25],[25,27],[24,26],[26,28]]),
  feet:['left','right'].filter(s=>!!footPose(points,s)).length,hands:['left','right'].filter(s=>hands?.[s]?.length===21).length,pelvis:!!pelvisPose(points)};
}
/** Anatomical joint coverage, not a quality certificate. */
export function bodyRigCoverage(segments,footSides,hips,shoulders,hands){
 const names=new Set(segments),count=part=>[...names].filter(k=>k.endsWith(part)).length;
 return {arms:count('UpperArm')+count('LowerArm'),legs:count('UpperLeg')+count('LowerLeg'),feet:new Set(footSides).size,pelvis:!!hips,shoulders:new Set(shoulders).size,
 fingers:Object.fromEntries(['left','right'].map(s=>[s,Math.max(0,Math.min(15,Number(hands?.[s])||0))]))};
}
