const assert=require('node:assert/strict');
const camera=require('../public/office-camera.js');
for(const [w,h] of [[800,380],[400,600],[1440,320],[320,450],[1,1]]){
 const width=camera.coverWidth(w,h);
 assert(width>=w);assert(width*3/4>=h);
 const fit=camera.containWidth(w,h);assert(fit<=w);assert(fit*3/4<=h);assert(Math.min(w,h*4/3)-fit<1);
}
assert.equal(camera.focusZoom(10,600),4);
assert.equal(camera.focusZoom(600,300),1.8);
assert(camera.focusZoom(100,500)>2);
console.log('Office camera cover and agent focus geometry OK');

assert.deepEqual(camera.spritePlan(6,null,true),{folder:'avatars/6',key:'seat',frames:[1,2,3,4]});
assert.deepEqual(camera.spritePlan(12,'blue',true),{folder:'avatars/11/wardrobe/blue',key:'seat',frames:[1]});

assert.deepEqual(camera.spritePlan(12,null,true),{folder:'avatars/12',key:'seat',frames:[1]});

assert.equal(camera.sceneSeats.length,12);assert.equal(new Set(camera.sceneSeats.map(p=>p.join(','))).size,12);assert(camera.sceneSeats.slice(0,4).every(p=>p[0]<25));assert(camera.sceneSeats.slice(4).every(p=>p[0]>75));
