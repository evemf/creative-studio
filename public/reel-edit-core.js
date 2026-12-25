/* Shared deterministic timeline edits, for browser and regression tests. */
(function(root,factory){const api=factory();if(typeof module==='object'&&module.exports)module.exports=api;else root.StudioReelEdit=api;})(typeof globalThis!=='undefined'?globalThis:this,function(){
'use strict';
const keys=['x','y','scale','opacity','rotation'];
const defaults={x:50,y:50,scale:30,opacity:1,rotation:0};
const copy=o=>JSON.parse(JSON.stringify(o));
function poseAt(layer,fraction){
 const f=Math.max(0,Math.min(1,fraction));const pose={};
 for(const k of keys){const a=Number.isFinite(layer[k])?layer[k]:defaults[k],b=Number.isFinite(layer.end?.[k])?layer.end[k]:a;pose[k]=a+(b-a)*f;}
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
  if(layer.end){a.end=middle;Object.assign(b,middle);}
  b.sourceStart=(Number(layer.sourceStart)||0)+cut;
  left.overlays.push(a);right.overlays.push(b);
 }
 return [left,right];
}
return {poseAt,splitScene};
});
