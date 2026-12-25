const {test}=require('node:test');const assert=require('node:assert/strict');const {poseAt,splitScene}=require('../public/reel-edit-core.js');
test('split preserves independent overlay pose and video offsets',()=>{
 const scene={duration:8,speed:2,sourceStart:3,transition:'fade',overlays:[{asset:4,x:10,y:30,scale:20,opacity:1,rotation:0,sourceStart:2,end:{x:90,y:70,scale:60,opacity:.5,rotation:80}}]};
 const [a,b]=splitScene(scene,2);assert.equal(a.duration,2);assert.equal(b.duration,6);assert.equal(b.sourceStart,7);assert.equal(b.overlays[0].sourceStart,4);assert.deepEqual(a.overlays[0].end,poseAt(scene.overlays[0],.25));assert.equal(b.overlays[0].x,30);assert.equal(b.transition,'cut');b.overlays[0].end.x=1;assert.equal(scene.overlays[0].end.x,90);assert.equal(a.overlays[0].end.x,30);
});
test('legacy overlay defaults and invalid split',()=>{assert.equal(poseAt({},.5).opacity,1);assert.throws(()=>splitScene({duration:2},.1));});

test('intermediate animation survives split with identical sampled poses',()=>{const l={x:0,y:50,scale:30,opacity:1,rotation:0,end:{x:100,y:50,scale:30,opacity:1,rotation:0},keyframes:[{at:.25,x:80,y:50,scale:30,opacity:1,rotation:0}]};const [a,b]=splitScene({duration:8,overlays:[l]},4);for(const f of [.1,.25,.5,.75,.9])assert.ok(Math.abs(poseAt(l,f).x-poseAt((f<=.5?a:b).overlays[0],f<=.5?f*2:(f-.5)*2).x)<1e-8);});
