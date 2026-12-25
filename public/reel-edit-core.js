/* Shared deterministic timeline edits, for browser and regression tests. */
(function(root,factory){const api=factory();if(typeof module==='object'&&module.exports)module.exports=api;else root.StudioReelEdit=api;})(typeof globalThis!=='undefined'?globalThis:this,function(){
'use strict';
const keys=['x','y','scale','opacity','rotation'];
const defaults={x:50,y:50,scale:30,opacity:1,rotation:0};
const copy=o=>JSON.parse(JSON.stringify(o));
function poseAt(layer,fraction){
 const f=Math.max(0,Math.min(1,fraction));const pose={};
 const frames=[{...layer,at:0},...(layer.keyframes||[]),{...(layer.end||layer),at:1}];
 let i=1;while(i<frames.length-1&&frames[i].at<f)i++;
 const a=frames[i-1],b=frames[i],u=(f-a.at)/Math.max(1e-9,b.at-a.at);
 for(const k of keys){const x=Number.isFinite(a[k])?a[k]:defaults[k],y=Number.isFinite(b[k])?b[k]:x;pose[k]=x+(y-x)*u;}
 return pose;
}
function splitScene(scene,cut){
 const duration=Number(scene.duration);
 if(!Number.isFinite(cut)||!Number.isFinite(duration)||cut<.5||duration-cut<.5)throw RangeError('Invalid split');
 const left=copy(scene),right=copy(scene);left.duration=cut;right.duration=duration-cut;
 right.sourceStart=(Number(scene.sourceStart)||0)+cut*(Number(scene.speed)||1);
 right.transition='cut';right.transitionDuration=Math.min(right.duration,Number(scene.transitionDuration)||.5);
 left.transitionDuration=Math.min(cut,Number(scene.transitionDuration)||.5);
 left.overlays=[];right.overlays=[];
 for(const layer of scene.overlays||[]){
  const a=copy(layer),b=copy(layer),middle=poseAt(layer,cut/duration);
  if(layer.end||(layer.keyframes||[]).length){const f=cut/duration;a.end=middle;Object.assign(b,middle);b.end=poseAt(layer,1);a.keyframes=(layer.keyframes||[]).filter(k=>k.at<f-1e-6).map(k=>({...k,at:k.at/f}));b.keyframes=(layer.keyframes||[]).filter(k=>k.at>f+1e-6).map(k=>({...k,at:(k.at-f)/(1-f)}));}
  b.sourceStart=(Number(layer.sourceStart)||0)+cut;
  left.overlays.push(a);right.overlays.push(b);
 }
 return [left,right];
}
return {poseAt,splitScene};
});
