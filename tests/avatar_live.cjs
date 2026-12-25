const test=require('node:test'),assert=require('node:assert/strict');
const load=()=>import('../public/avatar-live-core.mjs');
test('face coefficients bounded and local pose calibrated',async()=>{const {scores,facePose,deltaPose,FORMATS}=await load();assert.equal(scores({faceBlendshapes:[{categories:[{categoryName:'jawOpen',score:2}]}]}).jawopen,1);const p=Array.from({length:478},()=>({x:.5,y:.5}));p[33]={x:.3,y:.4};p[263]={x:.7,y:.4};p[10]={x:.5,y:.2};p[152]={x:.5,y:.8};p[1]={x:.5,y:.5};const pose=facePose(p);assert.ok(pose);assert.deepEqual(deltaPose(pose,pose),{yaw:0,pitch:0,roll:0});assert.equal(facePose([]),null);assert.deepEqual(FORMATS['4:5'],[864,1080]);});
function glb(j){let b=Buffer.from(JSON.stringify(j));const pad=(4-b.length%4)%4;b=Buffer.concat([b,Buffer.alloc(pad,32)]);const h=Buffer.alloc(20);h.writeUInt32LE(0x46546c67);h.writeUInt32LE(2,4);h.writeUInt32LE(20+b.length,8);h.writeUInt32LE(b.length,12);h.writeUInt32LE(0x4e4f534a,16);const a=Buffer.concat([h,b]);return a.buffer.slice(a.byteOffset,a.byteOffset+a.byteLength);}
test('GLB external and unsupported resources rejected',async()=>{const {validateGlb}=await load();assert.equal(validateGlb(glb({asset:{version:'2.0'}})).asset.version,'2.0');assert.throws(()=>validateGlb(glb({asset:{version:'2.0'},images:[{uri:'https://example.com/face.png'}]})),/URLs/);assert.throws(()=>validateGlb(glb({asset:{version:'2.0'},extensionsRequired:['KHR_texture_basisu']})),/extensión/);});

test('mouth landmark fallback opens even with missing or weak blendshapes',async()=>{const {faceValues,mouthOpening}=await load();const p=[];p[61]={x:.4,y:.5};p[291]={x:.6,y:.5};p[13]={x:.5,y:.48};p[14]={x:.5,y:.54};assert.ok(mouthOpening(p,4/3)>.5);assert.ok(faceValues({faceLandmarks:[p]} ,4/3).jawopen>.5);assert.equal(faceValues({faceLandmarks:[p],faceBlendshapes:[{categories:[{categoryName:'jawOpen',score:.1}]}]},4/3).jawopen,.1);p[14]=p[13];assert.equal(mouthOpening(p,4/3),0);assert.equal(faceValues({faceLandmarks:[p],faceBlendshapes:[{categories:[{categoryName:'jawOpen',score:.7}]}]}).jawopen,.7);assert.equal(mouthOpening([]),0);});
test('standard VRM visemes and alternate GLB morph names',async()=>{const {vrmFace,morphKey,validateGlb}=await load();assert.equal(morphKey('viseme_aa'),'jawopen');assert.equal(morphKey('mouthOpen'),'jawopen');assert.equal(morphKey('blink_L'),'eyeblinkleft');assert.equal(vrmFace({jawopen:1}).aa,1);assert.equal(vrmFace({jawopen:0}).aa,0);assert.ok(vrmFace({jawopen:.8,mouthpucker:1}).oh>.7);assert.equal(vrmFace({eyeblinkleft:1}).blinkLeft,1);assert.ok(validateGlb(glb({asset:{version:'2.0'},extensionsRequired:['VRMC_vrm','KHR_draco_mesh_compression']})));});

test('complex characters are admitted based on decoded geometry rather than old arbitrary counts',async()=>{const {validateGlb,modelBudget}=await load();const model={asset:{version:'2.0'},nodes:Array.from({length:900},()=>({})),meshes:Array.from({length:300},()=>({})),accessors:[{count:2100000,componentType:5126,type:'VEC3'}]};assert.equal(validateGlb(glb(model)).nodes.length,900);assert.equal(modelBudget(model).heavy,true);assert.throws(()=>modelBudget({accessors:[{count:50000000,componentType:5126,type:'VEC3'}]}),/512 MiB/);assert.throws(()=>modelBudget({accessors:[{count:-1,componentType:5126,type:'VEC3'}]}),/inválido/);});

test('pose segments follow visible limbs and ignore occluded joints',async()=>{const {poseDirection,POSE_SEGMENTS}=await load();assert.equal(POSE_SEGMENTS.length,8);const p=[];p[11]={x:0,y:0,z:0,visibility:1};p[13]={x:1,y:0,z:0,visibility:1};assert.deepEqual(poseDirection(p,11,13),[1,0,0]);p[13].visibility=.2;assert.equal(poseDirection(p,11,13),null);p[13]={x:0,y:1,z:0};assert.deepEqual(poseDirection(p,11,13),[0,-1,0]);});

test('ARKit and vowel targets never double drive the same mouth',async()=>{const {morphBindings,naturalFace,vrmFace}=await load();const b=morphBindings({jawOpen:24,viseme_aa:62,mouthOpen:70,mouthSmileLeft:43,viseme_E:63});assert.equal(b.filter(x=>x.key==='jawopen').length,1);assert.equal(b.find(x=>x.key==='jawopen').index,24);assert.equal(morphBindings({viseme_aa:62})[0].index,62);const v=naturalFace({jawopen:1,mouthLowerDownLeft:1,mouthlowerdownleft:1,mouthsmileleft:1},{},1,.45);assert.ok(v.jawopen<=.45);assert.ok(v.mouthlowerdownleft<.2);assert.equal(naturalFace({jawopen:.2},{jawopen:.2}).jawopen,0);const r=vrmFace({jawopen:.45,mouthpucker:.8});assert.ok(r.aa+r.oh+r.ou<=.8);});

test('presenter portrait framing and rest-arm direction are independent of bone axes',async()=>{const {presenterFrame,restArmDirection}=await load();assert.ok(presenterFrame(1.95,9/16,'close').height<presenterFrame(1.95,9/16,'portrait').height);assert.ok(presenterFrame(1.95,9/16).height<.75);for(const n of ['leftUpperArm','rightUpperArm','leftLowerArm','rightLowerArm'])for(const side of [-1,1]){const v=restArmDirection(n,side);assert.ok(v[1]<-.9);assert.equal(Math.sign(v[0]),side);}assert.equal(restArmDirection('leftUpperLeg',1),null);});

test('presenter gaze compensation is bilateral, bounded and optional',async()=>{const {directPerformance,gazeVector}=await load();const v={eyelookoutleft:.4,eyelookinright:.4,jawopen:.3};const pose={yaw:.25,pitch:0,roll:0};assert.deepEqual(directPerformance(v,pose,{contact:0}).values,v);const f=directPerformance({},pose,{contact:1});assert.ok(gazeVector(f.values).x>0);assert.equal(f.values.eyelookoutleft,f.values.eyelookinright);assert.equal(f.values.eyelookinleft,0);assert.ok(f.pose.yaw<pose.yaw);const a=directPerformance({jawopen:.4},pose,{delivery:'warm'});assert.ok(a.values.mouthsmileleft>0);assert.equal(a.values.jawopen,.4);});
test('neutral calibration preserves blink and gaze; temporal response is fast for eyelids',async()=>{const {neutralMedian,smoothPerformance}=await load();assert.deepEqual(neutralMedian([{jawopen:.1,eyeblinkleft:1},{jawopen:.12},{jawopen:.9}]),{jawopen:.12});const f=smoothPerformance({}, {eyeblinkleft:1,browinnerup:1,jawopen:.5},.05);assert.ok(f.eyeblinkleft>f.browinnerup);assert.ok(f.jawopen>0&&f.jawopen<.5);assert.ok(smoothPerformance(f,{},.1).jawopen<f.jawopen);});
test('viseme-only rig receives varied vowel shapes without stacking with native jaw',async()=>{const {visemeBindings,vowelWeights,vrmFace}=await load();assert.deepEqual(visemeBindings({jawOpen:1,viseme_aa:2}),[]);assert.equal(visemeBindings({viseme_aa:2,viseme_E:3,viseme_O:4}).length,3);const v=vowelWeights({jawopen:.5,mouthstretchleft:.8,mouthstretchright:.8});assert.ok(v.ee>0&&v.ih>0);assert.ok(Object.values(v).reduce((a,b)=>a+b,0)<=.5);assert.ok(vrmFace({jawopen:.5,mouthpucker:.8}).oh>0);});

test('only recognized face controls are bound and unrelated authored morphs are untouched',async()=>{const {morphBindings,naturalFace}=await load();assert.deepEqual(morphBindings({jawOpen:1,bodyShape:2,ClothingFit:3,eyeBlinkLeft:4}).map(x=>x.index),[1,4]);assert.ok(naturalFace({eyeblinkleft:.9},{eyeblinkleft:.9}).eyeblinkleft>.8);});

test('expanded jaw and upper torso without leg landmarks',async()=>{const {naturalFace,torsoPose,torsoDelta}=await load();assert.ok(naturalFace({jawopen:1},{},1,.85).jawopen>.8);const u=naturalFace({mouthpucker:.95,mouthfunnel:.65});assert.ok(u.mouthpucker>.5);const a=[];a[11]={x:.3,y:0,z:0};a[12]={x:-.3,y:0,z:0};const n=torsoPose(a);a[11]={x:.3,y:-.15,z:.1};const q=torsoDelta(torsoPose(a),n);assert.ok(Math.abs(q.roll)>.1&&Math.abs(q.yaw)>.1);});

test('hand mapping, small finger segments, shoulder calibration and missing hands',async()=>{const {handDirection,palmBasis,handAssignments,shoulderLift,shoulderDelta,fingerCandidates,sampleHand}=await import('../public/avatar-live-hands.mjs');const a=sampleHand('left','open'),f=sampleHand('left','fist');assert.equal(a.length,21);assert.ok(palmBasis(a));assert.notDeepEqual(handDirection(a,6,7),handDirection(f,6,7));assert.equal(handDirection(null,6,7),null);assert.ok(fingerCandidates('left','Index',2).includes('bip01lfinger12'));const pose=[];pose[15]={x:.7,y:.5};pose[16]={x:.2,y:.5};const img=[{x:.71,y:.5}];assert.deepEqual(Object.keys(handAssignments({landmarks:[img],worldLandmarks:[a],handedness:[[{categoryName:'Right',score:.99}]]},pose)),['left']);assert.deepEqual(handAssignments({},pose),{});pose[0]={x:0,y:-.3,z:0};pose[11]={x:.2,y:0,z:0};pose[12]={x:-.2,y:0,z:0};const n=shoulderLift(pose);pose[11].y=-.05;assert.ok(shoulderDelta(shoulderLift(pose),n).left>.1);});

test('calibrated lip geometry supplements rounded articulation without contaminating morph keys',async()=>{const {naturalFace,FACE_CHECKS,presenterFrame}=await load();const v=naturalFace({jawopen:.2,mouthpucker:.05,lipwidthratio:.25,lipopenratio:.25},{lipwidthratio:.5},1,.85);assert.ok(v.mouthpucker>.35);assert.ok(!('lipwidthratio' in v));assert.ok(naturalFace(FACE_CHECKS.surprise,{},1,.85).jawopen>.7);assert.ok(presenterFrame(1.95,9/16,'gesture').height>presenterFrame(1.95,9/16,'portrait').height);});

test('complete lip geometry rescues weak jaw classifier without suppressing open-mouth smiles',async()=>{
 const {faceValues,naturalFace,FACE_CHECKS,morphKey}=await load();
 const p=[];p[61]={x:.4,y:.5};p[291]={x:.6,y:.5};p[13]={x:.5,y:.46};p[14]={x:.5,y:.55};p[33]={x:.3,y:.4};p[263]={x:.7,y:.4};
 const v=faceValues({faceLandmarks:[p],faceBlendshapes:[{categories:[{categoryName:'jawOpen',score:.1}]}]},4/3);
 assert.ok(v.jawopen>.6);
 const laugh=naturalFace(FACE_CHECKS.laugh,{},1,1);assert.ok(laugh.jawopen>.65);assert.ok(laugh.mouthsmileleft>.6);
 assert.ok(naturalFace(FACE_CHECKS.tongue,{},1,1).tongueout>.9);assert.equal(morphKey('tongueExtend'),'tongueout');
});
test('stage camera controls, model capability and articulated cartoon contracts',()=>{
 const fs=require('node:fs'),path=require('node:path'),read=n=>fs.readFileSync(path.join(__dirname,'../public',n),'utf8');
 const php=read('avatar-live.php'),js=read('avatar-live.mjs'),cartoon=read('avatar-live-cartoon.mjs');
 for(const mode of ['close','portrait','gesture','full'])assert.ok(php.includes('data-live-shot="'+mode+'"'));
 assert.ok(php.indexOf('data-live-shot="full"')<php.indexOf('id="live-stage"'));
 assert.ok(php.includes('id="live-angle"'));assert.ok(js.includes('data-live-shot'));
 for(const id of ['studio-woman','studio-man']){assert.ok(php.includes('value="'+id+'"'));assert.ok(js.includes(id));assert.ok(cartoon.includes(id));}
 assert.ok(cartoon.includes('handRig:true'));assert.ok(cartoon.includes('tongue:true'));assert.ok(cartoon.includes('palmBasis(points)'));
 assert.ok(js.includes('sin control de lengua reconocido'));
});

test('Catalan speech uses server-selected voices and existing project handoff',()=>{const fs=require('node:fs');const path=require('node:path');const read=p=>fs.readFileSync(path.join(__dirname,'..',p),'utf8');const php=read('public/avatar-live.php'),js=read('public/avatar-live.mjs'),reel=read('public/reel.php');for(const voice of ['ca-ona','ca-pau'])assert.ok(php.includes('value="'+voice+'"'));assert.ok(php.includes('talking_reel_piper('));assert.ok(js.includes('decodeAudioData'));assert.ok(js.includes('destination.stream.getAudioTracks()'));assert.ok(reel.includes('avatar-live.php?project='));assert.ok(!js.includes('speechSynthesis'));});

test('Speech-driven gestures vary with time and are bounded',async()=>{const {spokenGesture}=await import('../public/avatar-live-hands.mjs');const a=spokenGesture(0,.1),b=spokenGesture(2.3,.8,'enthusiastic');assert.notDeepEqual(a.body,b.body);assert.ok(b.hands.left.length===21&&b.hands.right.length===21);assert.ok(Math.abs(b.torso.yaw)<=.06);});

test('scripted acoustic performance follows silence, speech and spectral balance',async()=>{
 const {scriptedPerformance}=await load(),samples=new Float32Array(1024).fill(.1),quiet=new Float32Array(1024),low=new Float32Array(512).fill(-100),high=new Float32Array(512).fill(-100);
 low[8]=-15;high[85]=-15;
 const a=scriptedPerformance(samples,low,48000,1,.1),b=scriptedPerformance(samples,high,48000,1,.1),s=scriptedPerformance(quiet,low,48000,1,.1);
 assert.ok(a.level>.5&&a.values.jawopen>0&&s.values.jawopen===0);
 assert.ok(a.values.mouthpucker>b.values.mouthpucker);
 assert.ok(b.values.mouthclose>a.values.mouthclose);
 const blink=scriptedPerformance(quiet,low,48000,2.1,.04),release=scriptedPerformance(quiet,low,48000,2.19,.04,blink);
 assert.ok(release.values.eyeblinkleft>.9&&release.nextBlink>4);
});

test('closed lips, iris gaze, asymmetric face and side camera',async()=>{
 const {faceValues,naturalFace,irisGaze,directPerformance,shotYaw,trackingFresh,FACE_CHECKS}=await load();
 const p=[];p[61]={x:.4,y:.5};p[291]={x:.6,y:.5};p[13]={x:.5,y:.5};p[14]={x:.5,y:.501};p[33]={x:.3,y:.4};p[263]={x:.7,y:.4};
 const v=faceValues({faceLandmarks:[p],faceBlendshapes:[{categories:[{categoryName:'jawOpen',score:.8}]}]});
 assert.ok(v.jawopen<.1);assert.ok(naturalFace({...v,mouthclose:.9},{},1,1).mouthclose>.75);
 p[133]={x:.4,y:.4};p[159]={x:.35,y:.38};p[145]={x:.35,y:.42};p[468]={x:.365,y:.397};
 assert.ok(irisGaze(p,'right').x>0);assert.ok(irisGaze(p,'right').y>0);assert.equal(irisGaze([],'right'),null);
 const pose={yaw:0,pitch:0,roll:0};
 assert.ok(directPerformance({},pose,{contact:1,cameraYaw:shotYaw('right')}).pose.yaw<0);
 assert.ok(directPerformance({},pose,{contact:1,cameraYaw:shotYaw('left')}).pose.yaw>0);
 assert.deepEqual(directPerformance({},pose,{contact:0,cameraYaw:shotYaw('right')}).pose,pose);
 assert.ok(trackingFresh(100,250,180));assert.ok(!trackingFresh(100,300,180));
 assert.ok(naturalFace(FACE_CHECKS.sneer).nosesneerleft>.7);assert.ok(naturalFace(FACE_CHECKS.puff).cheekpuff>.7);
});

test('faithful capture preserves oral expression, joint retention expires independently and auxiliary scheduling is fair',async()=>{
 const {naturalFace,retainTracked,observedPosePoint,nextAuxiliary,poseDirection}=await load();
 const raw={jawopen:.5,mouthlowerdownleft:.8,mouthstretchright:.8,mouthsmileleft:.8};
 const a=naturalFace(raw,{},1,1),b=naturalFace(raw,{},1,1,{faithful:true});
 assert.ok(b.mouthlowerdownleft>a.mouthlowerdownleft&&b.mouthstretchright>a.mouthstretchright&&b.mouthsmileleft>a.mouthsmileleft);
 assert.ok(naturalFace({jawopen:1,lipopenratio:.01},{},1,1,{faithful:true}).jawopen<=.035);
 const cache={},point={x:0,y:0,z:0,visibility:1},elbow={x:1,y:0,z:0,visibility:1};
 retainTracked(cache,{11:point,13:elbow},100,180,observedPosePoint);
 const partial=retainTracked(cache,{11:point,13:{...elbow,visibility:.1}},200,180,observedPosePoint);
 assert.deepEqual(poseDirection(partial,11,13),[1,0,0]);
 const later=retainTracked(cache,{11:point},290,180,observedPosePoint);assert.equal(poseDirection(later,11,13),null);
 assert.equal(nextAuxiliary(300,100,200,true,true),'body');
 assert.equal(nextAuxiliary(300,280,100,true,true),'hands');
 assert.equal(nextAuxiliary(300,0,0,false,false),null);
 const hands={};retainTracked(hands,{left:[1],right:[2]},100,180);
 assert.deepEqual(retainTracked(hands,{right:[3]},200,180),{left:[1],right:[3]});
 assert.deepEqual(retainTracked(hands,{},290,180),{right:[3]});
});
test('hand assignment uses recent observed wrist only when body wrist is absent',async()=>{
 const {handAssignments,sampleHand}=await import('../public/avatar-live-hands.mjs');
 const hand=sampleHand('left','open'),history={left:{x:.7,y:.5}};
 const r=handAssignments({landmarks:[[{x:.72,y:.5}]],worldLandmarks:[hand],handedness:[[{categoryName:'Right',score:.99}]]},null,history);
 assert.deepEqual(Object.keys(r),['left']);assert.deepEqual(history.left,{x:.72,y:.5});
});

 test('joint assignment preserves both hands when the nearest wrist is contested',async()=>{
 const {handAssignments,sampleHand}=await import('../public/avatar-live-hands.mjs');
 const a=sampleHand('left'),b=sampleHand('right');
 const pose=[];pose[15]={x:.40,y:.50};pose[16]={x:.58,y:.50};
 const result=handAssignments({landmarks:[[{x:.47,y:.50}],[{x:.29,y:.50}]],worldLandmarks:[a,b]},pose);
 assert.equal(result.left,b);assert.equal(result.right,a);
 const invalid=sampleHand('left');invalid[12].z=NaN;
 assert.deepEqual(handAssignments({landmarks:[[{x:.40,y:.50}]],worldLandmarks:[invalid]},pose),{});
 });

test('rigid head transform has a neutral identity and rejects malformed matrices',async()=>{const {faceMatrixPose}=await load();const m={rows:4,columns:4,data:[1,0,0,0,0,1,0,0,0,0,1,0,0,0,0,1]};const pose=faceMatrixPose(m);assert.ok(Object.values(pose).every(x=>Math.abs(x)<1e-8));assert.equal(faceMatrixPose({rows:4,columns:4,data:[1]}),null);});
test('torso forward lean requires visible hips and neutral calibration',async()=>{const {torsoPose,torsoDelta}=await load();const p=[];p[11]={x:.3,y:0,z:0};p[12]={x:-.3,y:0,z:0};assert.equal(torsoPose(p).pitch,null);p[23]={x:.2,y:.5,z:0};p[24]={x:-.2,y:.5,z:0};const n=torsoPose(p);p[11].z=p[12].z=.2;assert.ok(torsoDelta(torsoPose(p),n).pitch>.3);p[23].visibility=.1;assert.equal(torsoDelta(torsoPose(p),n).pitch,0);});

test('procedural avatar tongue direction controls are explicit manual poses',async()=>{const {FACE_CHECKS,naturalFace}=await load();for(const k of ['tongueleft','tongueright','tongueup','tonguedown']){const v=naturalFace(FACE_CHECKS[k],{},1,1);assert.ok(v[k]>.9&&v.tongueout>.9);}});

test('secondary motion is bounded, reacts to head motion and returns to rest',async()=>{const {secondaryMotion,springStep}=await import('../public/avatar-live-secondary.mjs');let s=secondaryMotion(null,{},0);s=secondaryMotion(s,{yaw:.5},1/60);assert.ok(Math.abs(s.hairZ.x)>0);for(let i=0;i<240;i++)s=secondaryMotion(s,{yaw:.5},1/60);assert.ok(Math.abs(s.hairZ.x)<.001);assert.ok(Math.abs(springStep({x:99,v:100},99,.1).x)<=.25);assert.equal(secondaryMotion(s,{},0).time,0);});

test('head transform rejects reflected and sheared matrices',async()=>{const {faceMatrixPose}=await load();for(const data of [[-1,0,0,0,0,1,0,0,0,0,1,0,0,0,0,1],[1,0,0,0,1,1,0,0,0,0,1,0,0,0,0,1]])assert.equal(faceMatrixPose({rows:4,columns:4,data}),null);});

test('canonical facial coverage and independent native transfer for all 52 controls',async()=>{const {FACIAL_KEYS,facialCoverage,nativeFaceValues,expressionBindings}=await load();assert.equal(FACIAL_KEYS.size,52);assert.equal(facialCoverage([...FACIAL_KEYS]).filter(x=>x.mode==='direct').length,52);for(const key of FACIAL_KEYS){const v=nativeFaceValues({[key]:1});assert.equal(v[key],.995,key);assert.ok(Object.entries(v).every(([k,n])=>k===key||n===0),key);}assert.equal(expressionBindings(['eyeLookInLeft','eyeLookOutRight','tongueOut','tongue']).length,3);});
test('native jaw and lip seal remain independent, opposed movements cancel',async()=>{const {nativeFaceValues}=await load();const v=nativeFaceValues({jawopen:.8,mouthclose:.7,jawleft:.8,jawright:.3});assert.ok(v.jawopen>.7&&v.mouthclose>.6);assert.ok(Math.abs(v.jawleft-.5)<1e-8);assert.equal(v.jawright,0);});

test('pelvis and feet use visible landmarks, neutral calibration and bounded angles',async()=>{
 const {pelvisPose,pelvisDelta,footPose,footDelta,captureCoverage,bodyRigCoverage}=await load();
 const p=[];p[23]={x:.2,y:.5,z:0};p[24]={x:-.2,y:.5,z:0};
 const n=pelvisPose(p);assert.ok(n);assert.deepEqual(pelvisDelta(n,n),{yaw:0,roll:0});
 p[24].z=.2;assert.ok(pelvisDelta(pelvisPose(p),n).yaw>.3);
 p[24].visibility=.1;assert.equal(pelvisPose(p),null);
 p[29]={x:.2,y:.8,z:0};p[31]={x:.2,y:.8,z:-.2};const foot=footPose(p,'left');assert.ok(foot);
 p[31].x+=.1;p[31].y-=.1;assert.ok(Math.abs(footDelta(footPose(p,'left'),foot).yaw)>.3);
 p[31].presence=.1;assert.equal(footPose(p,'left'),null);
 assert.deepEqual(footDelta({yaw:-3.1,pitch:0},{yaw:3.1,pitch:0}),{yaw:Math.atan2(Math.sin(-6.2),Math.cos(-6.2)),pitch:0});
 assert.equal(captureCoverage(p,{},false).feet,0);
 const b=bodyRigCoverage(['leftUpperArm','leftLowerArm','leftUpperLeg'],['left'],true,['left'],{left:15,right:0});
 assert.deepEqual(b,{arms:2,legs:1,feet:1,pelvis:true,shoulders:1,fingers:{left:15,right:0}});
});
