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
(async()=>{
 const r=await fetch('https://storage.googleapis.com/mediapipe-models/face_landmarker/face_landmarker/float16/1/face_landmarker.task',{signal:AbortSignal.timeout(120000)});
 if(!r.ok)throw Error('Face Landmarker download: '+r.status);
 const a=Buffer.from(await r.arrayBuffer());
 if(a.length<3000000||a.length>6000000)throw Error('Unexpected face model size');
 await fs.writeFile(process.argv[2],a);
})().catch(e=>{console.error(e.message);process.exit(1)});
NODE
mkdir -p "$out/characters"
node - "$out/characters/presenter.vrm" "$out/vision/pose_landmarker.task" <<'NODE'
const fs=require('node:fs/promises'),crypto=require('node:crypto');
async function download(url,max){
 const r=await fetch(url,{signal:AbortSignal.timeout(120000)});
 if(!r.ok)throw Error('Asset download: '+r.status);
 const a=Buffer.from(await r.arrayBuffer());
 if(a.length<100000||a.length>max)throw Error('Unexpected asset size');
 return a;
}
(async()=>{
 // VRoid HairSample_Female, listed explicitly as CC0 by the VRoid Project.
 const a=await download('https://raw.githubusercontent.com/madjin/vrm-samples/e16eb187100149a315ad92c3c9968f1d5baa6c7d/vroid/beta/HairSample_Female.vrm',25000000);
 const hash=crypto.createHash('sha1').update('blob '+a.length+'\0').update(a).digest('hex');
 if(hash!=='0e5235f9a7972fbcbceb74960479b208c27a8707')throw Error('Presenter blob identity mismatch');
 if(a.readUInt32LE(0)!==0x46546c67||a.readUInt32LE(4)!==2)throw Error('Presenter not GLB2');
 const j=JSON.parse(a.subarray(20,20+a.readUInt32LE(12)).toString());
 const v=j.extensions?.VRM;
 if(!v||!(j.skins??[]).length)throw Error('Presenter has no humanoid skin');
 const bones=new Set((v.humanoid?.humanBones??[]).map(b=>b.bone));
 const presets=new Set((v.blendShapeMaster?.blendShapeGroups??[]).filter(g=>g.binds?.length).map(g=>g.presetName));
 for(const b of ['hips','head','leftUpperArm','rightUpperArm','leftLowerArm','rightLowerArm','leftHand','rightHand','leftUpperLeg','rightUpperLeg','leftLowerLeg','rightLowerLeg','leftFoot','rightFoot'])if(!bones.has(b))throw Error('Missing presenter bone: '+b);
 for(const p of ['a','i','u','e','o','blink'])if(!presets.has(p))throw Error('Missing presenter expression: '+p);
 await fs.writeFile(process.argv[2],a);
 const male=await download('https://raw.githubusercontent.com/madjin/vrm-samples/e16eb187100149a315ad92c3c9968f1d5baa6c7d/vroid/beta/HairSample_Male.vrm',25000000);
 const maleHash=crypto.createHash('sha1').update('blob '+male.length+'\0').update(male).digest('hex');
 if(maleHash!=='46e8c583ce5df3b8ee167141b59ba3ad583a2687')throw Error('Male presenter blob identity mismatch');
 if(male.readUInt32LE(0)!==0x46546c67||male.readUInt32LE(4)!==2)throw Error('Male presenter not GLB2');
 const mj=JSON.parse(male.subarray(20,20+male.readUInt32LE(12)).toString()),mv=mj.extensions?.VRM;
 if(!mv||!(mj.skins??[]).length)throw Error('Male presenter has no skin');
 const mb=new Set((mv.humanoid?.humanBones??[]).map(b=>b.bone)),mp=new Set((mv.blendShapeMaster?.blendShapeGroups??[]).filter(g=>g.binds?.length).map(g=>g.presetName));
 for(const b of ['hips','head','leftUpperArm','rightUpperArm','leftLowerArm','rightLowerArm','leftHand','rightHand','leftUpperLeg','rightUpperLeg','leftLowerLeg','rightLowerLeg','leftFoot','rightFoot'])if(!mb.has(b))throw Error('Missing male bone: '+b);
 for(const p of ['a','i','u','e','o','blink'])if(!mp.has(p))throw Error('Missing male expression: '+p);
 const malePath=require('node:path').join(require('node:path').dirname(process.argv[2]),'presenter-male.vrm');
 await fs.writeFile(malePath,male);
 await fs.writeFile(malePath+'.license.txt','VRoid Project — HairSample_Male — CC0 1.0\nhttps://hub.vroid.com/characters/1328209514665111973\nGit blob: '+maleHash+'\n');
 const pose=await download('https://storage.googleapis.com/mediapipe-models/pose_landmarker/pose_landmarker_lite/float16/1/pose_landmarker_lite.task',10000000);
 await fs.writeFile(process.argv[3],pose);
 await fs.writeFile(process.argv[2]+'.license.txt','VRoid Project — HairSample_Female — CC0 1.0\nhttps://vroid.pixiv.help/hc/en-us/articles/4402614652569-Do-VRoid-Studio-s-sample-models-come-with-conditions-of-use\nSource: madjin/vrm-samples, e16eb187100149a315ad92c3c9968f1d5baa6c7d\nGit blob: '+hash+'\n');
})().catch(e=>{console.error(e.message);process.exit(1)});
NODE
test -s "$out/three/build/three.module.js"
test -s "$out/vision/vision_bundle.mjs"
sha256sum "$out/vision/face_landmarker.task" > "$out/vision/model-sha256.txt"
printf '%s\n' 'three 0.169.0 (MIT)' 'three-vrm 3.2.0 (MIT)' 'MediaPipe Tasks Vision 0.10.21 (Apache-2.0)' 'Google Face Landmarker float16/1 and Pose Landmarker Lite float16/1 (see model cards)' 'VRoid Project HairSample_Female and HairSample_Male (CC0 1.0)' > "$out/VERSIONS.txt"
