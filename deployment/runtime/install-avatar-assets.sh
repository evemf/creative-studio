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
test -s "$out/three/build/three.module.js"
test -s "$out/vision/vision_bundle.mjs"
sha256sum "$out/vision/face_landmarker.task" > "$out/vision/model-sha256.txt"
printf '%s\n' 'three 0.169.0 (MIT)' 'three-vrm 3.2.0 (MIT)' 'MediaPipe Tasks Vision 0.10.21 (Apache-2.0)' 'Google Face Landmarker float16/1 (see model cards)' > "$out/VERSIONS.txt"
