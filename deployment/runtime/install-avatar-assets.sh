#!/usr/bin/env bash
# Install version-pinned browser assets, no runtime CDN or camera uploads.
set -euo pipefail
out="$(realpath -m "${1:?target directory}")"
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT
cd "$tmp"
npm install --ignore-scripts --no-audit --no-fund --save-exact three@0.169.0 @mediapipe/tasks-vision@0.10.21 @pixiv/three-vrm@3.2.0
mkdir -p "$out/three" "$out/vision" "$out/vrm"
cp node_modules/@pixiv/three-vrm/lib/three-vrm.module.js "$out/vrm/"
test -s "$out/vrm/three-vrm.module.js"
cp node_modules/@pixiv/three-vrm/LICENSE "$out/vrm/"
cp -R node_modules/three/build node_modules/three/examples "$out/three/"
cp node_modules/three/LICENSE "$out/three/"
cp node_modules/@mediapipe/tasks-vision/vision_bundle.mjs "$out/vision/"
cp -R node_modules/@mediapipe/tasks-vision/wasm "$out/vision/"
find node_modules/@mediapipe/tasks-vision -maxdepth 1 -iname 'license*' -exec cp {} "$out/vision/" \;
node - "$out/vision/face_landmarker.task" <<'NODE'
const fs=require('node:fs/promises');
const sleep=ms=>new Promise(resolve=>setTimeout(resolve,ms));
async function fetchWithRetry(url){
 for(let attempt=0;attempt<4;attempt++){
  try{
   const r=await fetch(url,{signal:AbortSignal.timeout(45000)});
   if(r.ok)return r;
   if(![408,425,429,500,502,503,504].includes(r.status))throw Object.assign(new Error('Asset HTTP '+r.status),{permanent:true});
   await r.body?.cancel();
   throw Error('Asset HTTP '+r.status);
  }catch(e){if(e.permanent||attempt===3)throw e;console.warn('Retrying pinned asset '+new URL(url).pathname+' ('+(attempt+2)+'/4): '+e.message);await sleep(1000*2**attempt);}
 }
}
(async()=>{
 const r=await fetchWithRetry('https://storage.googleapis.com/mediapipe-models/face_landmarker/face_landmarker/float16/1/face_landmarker.task');
 if(!r.ok)throw Error('Face Landmarker download: '+r.status);
 const a=Buffer.from(await r.arrayBuffer());
 if(a.length<3000000||a.length>6000000)throw Error('Unexpected face model size');
 await fs.writeFile(process.argv[2],a);
})().catch(e=>{console.error(e.message);process.exit(1)});
NODE
mkdir -p "$out/characters"
node - "$out/characters" "$out/vision/pose_landmarker.task" "$out/vision/hand_landmarker.task" <<'NODE'
const fs=require('node:fs/promises'),crypto=require('node:crypto'),path=require('node:path');
const root='https://raw.githubusercontent.com/interviewflowai/talking-avatar/489c0b820b15498d2a0084ed477d11a5aadb8cd0/avatars/';
const sleep=ms=>new Promise(resolve=>setTimeout(resolve,ms));
async function fetchWithRetry(url){
 for(let attempt=0;attempt<4;attempt++){
  try{
   const r=await fetch(url,{signal:AbortSignal.timeout(45000)});
   if(r.ok)return r;
   if(![408,425,429,500,502,503,504].includes(r.status))throw Object.assign(new Error('Asset HTTP '+r.status),{permanent:true});
   await r.body?.cancel();
   throw Error('Asset HTTP '+r.status);
  }catch(e){if(e.permanent||attempt===3)throw e;console.warn('Retrying pinned asset '+new URL(url).pathname+' ('+(attempt+2)+'/4): '+e.message);await sleep(1000*2**attempt);}
 }
}
async function download(url,max){
 const r=await fetchWithRetry(url);
 if(!r.ok)throw Error('Asset download: '+r.status);
 const a=Buffer.from(await r.arrayBuffer());
 if(a.length<100||a.length>max)throw Error('Unexpected asset size');
 return a;
}
function identity(a){return crypto.createHash('sha1').update('blob '+a.length+'\0').update(a).digest('hex');}
(async()=>{
 for(const [name,hash] of [['female','d8f9438f8eb0cb47ccc9ff8da210839f0c73cc28'],['male','243405074772e789c40c2e0534a8371baf9c8c17']]){
  const a=await download(root+name+'.glb',5000000);
  if(identity(a)!==hash||a.readUInt32LE(0)!==0x46546c67||a.readUInt32LE(4)!==2)throw Error('Human presenter identity mismatch: '+name);
  const j=JSON.parse(a.subarray(20,20+a.readUInt32LE(12)).toString());
  const targets=new Set(j.meshes.flatMap(m=>m.extras?.targetNames??[]));
  const bones=new Set(j.nodes.map(n=>n.name));
  if(!j.skins?.length||!bones.has('Head')||targets.size<67)throw Error('Presenter missing facial rig');
  for(const k of ['jawOpen','mouthClose','mouthSmileLeft','mouthFunnel','eyeBlinkLeft','eyeBlinkRight','viseme_aa','viseme_PP','viseme_E','viseme_O','viseme_U'])if(!targets.has(k))throw Error('Missing presenter expression: '+k);
  // Check real nonempty morph-position accessors, not just target names.
  for(const k of ['jawOpen','eyeBlinkLeft','eyeBlinkRight']){
   if(!j.meshes.some(m=>{const i=m.extras?.targetNames?.indexOf(k)??-1;return i>=0&&m.primitives.some(p=>j.accessors[p.targets?.[i]?.POSITION]?.count>0);}))throw Error('No geometry for '+k);
  }
  await fs.writeFile(path.join(process.argv[2],'human-'+name+'.glb'),a);
 }
 const license=await download(root+'LICENSE',10000);
 if(identity(license)!=='8a9fd54c45875b53f034441c7e65aea8a7e60df9')throw Error('Rocketbox license mismatch');
 await fs.writeFile(path.join(process.argv[2],'ROCKETBOX-LICENSE.txt'),license);
 const vroid='https://raw.githubusercontent.com/madjin/vrm-samples/e16eb187100149a315ad92c3c9968f1d5baa6c7d/vroid/beta/';
 for(const [name,file,hash] of [['female','HairSample_Female.vrm','0e5235f9a7972fbcbceb74960479b208c27a8707'],['male','HairSample_Male.vrm','46e8c583ce5df3b8ee167141b59ba3ad583a2687']]){
  const a=await download(vroid+file,25000000);
  if(identity(a)!==hash||a.readUInt32LE(0)!==0x46546c67||a.readUInt32LE(4)!==2)throw Error('VRoid identity mismatch: '+name);
  const j=JSON.parse(a.subarray(20,20+a.readUInt32LE(12)).toString());
  const vrm=j.extensions?.VRM;if(!vrm||!j.skins?.length)throw Error('Missing VRM skin: '+name);
  const bones=new Set((vrm.humanoid?.humanBones??[]).map(b=>b.bone));
  const expressions=new Set((vrm.blendShapeMaster?.blendShapeGroups??[]).map(b=>String(b.presetName).toLowerCase()));
  if(!['head','hips','leftUpperArm','rightUpperArm','leftUpperLeg','rightUpperLeg'].every(b=>bones.has(b))||!['a','i','u','e','o','blink'].every(e=>expressions.has(e)))throw Error('Missing required VRoid rig: '+name);
  await fs.writeFile(path.join(process.argv[2],'anime-'+name+'.vrm'),a);
 }
 await fs.writeFile(path.join(process.argv[2],'VROID-LICENSE.txt'),'HairSample_Female and HairSample_Male by pixiv: CC0 1.0; https://creativecommons.org/publicdomain/zero/1.0/\nOfficial terms: https://vroid.pixiv.help/hc/en-us/articles/4402614652569-Do-VRoid-Studio-s-sample-models-come-with-conditions-of-use\nSource: '+vroid+'\n');
 const pose=await download('https://storage.googleapis.com/mediapipe-models/pose_landmarker/pose_landmarker_lite/float16/1/pose_landmarker_lite.task',10000000);
 await fs.writeFile(process.argv[3],pose);
 const hands=await download('https://storage.googleapis.com/mediapipe-models/hand_landmarker/hand_landmarker/float16/1/hand_landmarker.task',12000000);
 await fs.writeFile(process.argv[4],hands);
})().catch(e=>{console.error(e.message);process.exit(1)});
NODE
test -s "$out/three/build/three.module.js"
test -s "$out/vision/vision_bundle.mjs"
sha256sum "$out/vision/face_landmarker.task" > "$out/vision/model-sha256.txt"
printf '%s\n' 'three 0.169.0 (MIT)' 'three-vrm 3.2.0 (MIT)' 'MediaPipe Tasks Vision 0.10.21 (Apache-2.0)' 'Google Face Landmarker float16/1 and Pose Landmarker Lite and Hand Landmarker float16/1 (see model cards)' 'Microsoft Rocketbox business female 04 and male 01 (MIT), talking-avatar conversion pinned 489c0b8' > "$out/VERSIONS.txt"
