const assert=require('node:assert/strict');const fs=require('node:fs');const path=require('node:path');
const live=require('../public/office-live.js'),camera=require('../public/office-camera.js');
const cast=JSON.parse(fs.readFileSync(path.join(__dirname,'../public/visual/cast/cast.json'),'utf8'));
// Solo una tarea en ejecución muestra trabajo; lo no confirmado permanece en su mesa.
assert.equal(live.zoneFor('Trabajando',true),'trabajo');assert.equal(live.zoneFor('Disponible',true),'ocio');assert.equal(live.zoneFor('Disponible',false),'puesto');
for(const s of ['Estado sin confirmar','Sin especialista IA','Otro'])assert.equal(live.zoneFor(s,true),'puesto');
// Los 13 avatares tienen todas las animaciones y su lámina.
const names=Object.keys(cast.ms);for(let n=1;n<=13;n++){assert(fs.existsSync(path.join(__dirname,'../public/visual/cast/'+n+'.webp')));for(const a of names)assert(cast.avatares[n][a]?.length>=1,n+' '+a);}
for(const c of cast.escena.capas)assert(Number.isInteger(c.sx)&&Number.isInteger(c.sy));
// Los puestos coinciden con las anclas ya usadas por la cámara.
const seats=live.seatOrder(cast.escena.puestos);assert.equal(seats.length,16);seats.forEach((p,i)=>assert(Math.abs(p.x/cast.escena.ancho*100-camera.panoramicSeats[i][0])<1.2,'puesto '+i));
// Todas las zonas son alcanzables.
const g=new live.Grid(cast.escena);for(const [z,list] of Object.entries(live.SPOTS))for(const s of list){const r=g.path([1125,795],s.ir);assert(r.length&&g.free(...s.ir),z+' '+s.id);}
// Los puntos de pie están separados: nadie espera encima de otro.
const all=new Map();for(const l of Object.values(live.SPOTS))for(const s of l)all.set(s.id,s.ir);seats.forEach((p,i)=>all.set('mesa'+i,[p.x,p.y+(p.lado==='arriba'?42:290)]));
const pts=[...all];for(let i=0;i<pts.length;i++)for(let j=i+1;j<pts.length;j++)assert(Math.abs(pts[i][1][0]-pts[j][1][0])>=50||Math.abs(pts[i][1][1]-pts[j][1][1])>=26,pts[i][0]+' / '+pts[j][0]);
// Camisetas de los neutros y recursos de pantallas y gestos.
for(const c of ['blue','green','wine','gray'])assert(cast.avatares[c].mesa&&fs.existsSync(path.join(__dirname,'../public/visual/cast/'+c+'.webp')));
for(const f of ['caras.webp','pantallas.webp','muebles.webp'])assert(fs.existsSync(path.join(__dirname,'../public/visual/cast/'+f)));assert.equal(cast.escena.pantallas.length,8);
// Billar: tras muchos tiros ninguna bola se escapa ni queda en un estado inválido.
const pool=new live.Pool({agents:[],data:cast});for(let n=0;n<200;n++){if(pool.balls.length<3)pool.rack();const s=pool.aim(n%2?1:-1);assert(Number.isFinite(s.dx)&&Number.isFinite(s.power));pool.cue.vx=s.dx*s.power;pool.cue.vy=s.dy*s.power;for(let k=0;k<900&&pool.moving;k++)pool.step(1/30);assert(!pool.moving,'las bolas deben pararse');for(const b of pool.balls)assert(b.x>=live.POOL.x0&&b.x<=live.POOL.x1&&b.y>=live.POOL.y0&&b.y<=live.POOL.y1,'bola fuera');}assert(pool.potted>20,'embocadas '+pool.potted);
console.log('Office live: states, cast, seats and reachable zones OK');
