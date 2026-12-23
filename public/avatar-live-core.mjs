export const FORMATS=Object.freeze({'9:16':[720,1280],'4:5':[864,1080],'1:1':[960,960],'16:9':[1280,720]});
export const clamp=(n,lo=0,hi=1)=>Number.isFinite(n)?Math.max(lo,Math.min(hi,n)):0;
export const keyName=s=>String(s).replace(/[^a-z0-9]/gi,'').toLowerCase();
export function scores(result){const out=Object.create(null);for(const v of result?.faceBlendshapes?.[0]?.categories??[])out[keyName(v.categoryName)]=clamp(v.score);return out;}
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
export function validateGlb(buffer){
 if(!(buffer instanceof ArrayBuffer)||buffer.byteLength<20||buffer.byteLength>25*1024*1024)throw Error('GLB vacío o superior a 25 MB.');
 const d=new DataView(buffer);
 if(d.getUint32(0,true)!==0x46546c67||d.getUint32(4,true)!==2||d.getUint32(8,true)!==buffer.byteLength)throw Error('Usa un GLB 2.0 autocontenido.');
 const len=d.getUint32(12,true);
 if(d.getUint32(16,true)!==0x4e4f534a||len<2||len>2*1024*1024||20+len>buffer.byteLength)throw Error('Cabecera GLB no válida.');
 const j=JSON.parse(new TextDecoder().decode(new Uint8Array(buffer,20,len)));
 if(j.asset?.version!=='2.0')throw Error('Versión GLB no compatible.');
 // Only embedded bufferViews/BIN, not remote, relative, or data URLs. No compressed custom loaders.
 if([...(j.buffers??[]),...(j.images??[])].some(x=>x.uri!==undefined))throw Error('Exporta todos los recursos dentro del GLB; no se admiten URLs externas.');
 if((j.extensionsRequired??[]).some(e=>!['KHR_materials_unlit','KHR_texture_transform','KHR_materials_clearcoat','KHR_materials_specular','KHR_materials_ior','KHR_materials_emissive_strength','KHR_materials_transmission','KHR_materials_volume','KHR_mesh_quantization'].includes(e)))throw Error('El GLB exige una extensión no compatible. Exporta sin Draco, Meshopt o KTX2.');
 if((j.nodes??[]).length>600||(j.meshes??[]).length>200||(j.accessors??[]).some(a=>a.count>1500000))throw Error('Personaje demasiado complejo para la captura local.');
 return j;
}
export function recorderType(MR){return ['video/webm;codecs=vp8,opus','video/webm','video/mp4'].find(t=>MR.isTypeSupported(t))??'';}
