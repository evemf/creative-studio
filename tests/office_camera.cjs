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
assert.deepEqual(camera.spritePlan(13,'blue',true),{folder:'avatars/13',key:'seat',frames:[1,2,3,4]});

assert.equal(camera.sceneSeats.length,12);assert.equal(new Set(camera.sceneSeats.map(p=>p.join(','))).size,12);assert(camera.sceneSeats.slice(0,4).every(p=>p[0]<25));assert(camera.sceneSeats.slice(4).every(p=>p[0]>75));

assert.equal(camera.idleDecision('Disponible',true,11999,false),'hold');
assert.equal(camera.idleDecision('Disponible',true,12000,false),'rest');
assert.equal(camera.idleDecision('Disponible',true,20000,true),'hold');
for(const state of ['Trabajando','En cola','Autorización','Revisión','Estado sin confirmar'])assert.equal(camera.idleDecision(state,true,60000,true),'return');
assert.equal(camera.idleDecision('Disponible',false,60000,true),'return');
assert.equal(camera.idleDecision('Sin especialista IA',true,12000,false),'rest');
assert.equal(camera.idleDecision('Sin especialista IA',false,12000,true),'return');
const rest=[40.3,43.8],seat=camera.sceneSeats[0],path=camera.sceneWalkPath(seat,rest);assert.deepEqual(path[0],seat);assert.deepEqual(path.at(-1),rest);assert.deepEqual(camera.sceneWalkPath(rest,seat),path.slice().reverse());assert(path.length>=3);
console.log('Office available/working transition and aisle routing OK');

assert.equal(camera.panoramicSeats.length,16);assert.equal(camera.panoramicRest.length,16);assert.equal(new Set(camera.panoramicSeats.map(p=>p.join(','))).size,16);for(const p of [...camera.panoramicSeats,...camera.panoramicRest])assert(p.every(v=>v>0&&v<100));const route=camera.panoramicPath(camera.panoramicSeats[0],camera.panoramicRest[15]);assert.deepEqual(route[0],camera.panoramicSeats[0]);assert.deepEqual(route.at(-1),camera.panoramicRest[15]);
