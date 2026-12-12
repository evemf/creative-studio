const assert=require('node:assert/strict');
const camera=require('../public/office-camera.js');
for(const [w,h] of [[800,380],[400,600],[1440,320],[320,450],[1,1]]){
 const width=camera.coverWidth(w,h);
 assert(width>=w);assert(width*3/4>=h);
}
assert.equal(camera.focusZoom(10,600),4);
assert.equal(camera.focusZoom(600,300),1.8);
assert(camera.focusZoom(100,500)>2);
console.log('Office camera cover and agent focus geometry OK');
