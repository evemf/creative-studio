const assert=require('node:assert/strict');const sky=require('../public/office-sky.js');
// Orto y ocaso de Sabadell frente a horas de referencia (UTC), con 4 minutos de margen.
function cross(day,rise){let prev=null;for(let m=0;m<1440;m++){const t=day+m*6e4,a=sky.sun(t).alt+.833;if(prev!==null&&(rise?prev<0&&a>=0:prev>=0&&a<0))return m;prev=a;}}
const w=Date.UTC(2026,11,25),s=Date.UTC(2026,5,21);console.log('25/12 UTC',cross(w,true),cross(w,false),'21/06 UTC',cross(s,true),cross(s,false));
for(const [d,r,v] of [[w,true,7*60+15],[w,false,16*60+27],[s,true,4*60+17],[s,false,19*60+28]])assert(Math.abs(cross(d,r)-v)<=4);
// Sin datos no se inventa el tiempo.
let q=sky.state(w+12*36e5,null);assert.equal(q.rain,0);assert.equal(q.label,'');
q=sky.state(w+12*36e5,{symbol:'heavyrainshowersandthunder_day',cloud:100,wind:8});assert.equal(q.rain,1);assert(q.thunder&&q.cloud===1);
q=sky.state(w+12*36e5,{symbol:'partlycloudy_day',cloud:45,wind:2});assert.equal(q.label,'Intervalos de nubes');assert.equal(q.rain,0);
assert(sky.state(w+0,null).day<.1&&sky.state(w+12*36e5,null).day>.9);
const phase=sky.moon(Date.UTC(2026,11,24,1,28)).phase;assert(Math.abs(phase-.5)<.03,'luna llena '+phase);
console.log('Office sky OK');
