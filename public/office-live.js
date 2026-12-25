/* Oficina viva: los profesionales caminan y usan la sala según su estado real.
   Es solo visual: no crea tareas ni cambia su ejecución. Se dibuja en un canvas dentro de #team-floor
   y mueve los botones existentes, de modo que el clic, el foco y el localizador siguen funcionando. */
(function(root,factory){const api=factory();if(typeof module==='object'&&module.exports)module.exports=api;else root.StudioOfficeLive=api;})(typeof window==='undefined'?globalThis:window,function(){
'use strict';
const BASE='visual/cast/',V='?v=13',CELL=16,SPEED=112;
// Zonas de uso. ir: punto del suelo; en: ancla del dibujo; z: profundidad; fijo: fotograma parado.
const SPOTS={
 cola:[[800,610],[868,608],[738,608],[928,606],[985,545],[700,500]].map((p,i)=>({id:'cola'+i,ir:p,anim:'caminar_espalda',fijo:1})),
 aprobacion:[[1430,888],[1500,890],[1570,888],[1430,850],[1765,890],[1960,888]].map((p,i)=>({id:'aprobacion'+i,ir:p,anim:'reposo'})),
 incidencia:[[616,898],[470,898],[755,898],[820,850],[850,900],[820,770]].map((p,i)=>({id:'incidencia'+i,ir:p,anim:'reposo'})),
 descanso:[{id:'sofa',ir:[1010,752],en:[1054,707],z:641,anim:'sentada'},{id:'sillon',ir:[1215,752],en:[1209,712],z:641,anim:'portatil',giro:true},{id:'espera0',ir:[905,660],anim:'reposo'},{id:'espera1',ir:[905,740],anim:'reposo'},{id:'espera2',ir:[845,700],anim:'reposo'}],
 ocio:[{id:'billar0',ir:[1297,640],anim:'billar_espera'},{id:'billar1',ir:[1588,640],anim:'billar_espera',giro:true},{id:'sofa',ir:[1010,752],en:[1054,707],z:641,anim:'sentada'},
  {id:'cafe0',ir:[350,478],anim:'reposo',giro:true},{id:'cafe1',ir:[345,590],anim:'reposo'},
  ...[[1108,392],[1180,394],[545,528],[615,530],[1770,528],[1840,530],[1985,690],[2055,692],[1440,330],[1510,332],[820,300],[890,302]].map((p,i)=>({id:'charla'+i,ir:p,anim:'reposo'}))]};
// El ocio visual no requiere un modelo IA configurado. Los estados de trabajo y los datos sin confirmar conservan su significado.
function zoneFor(state,idle){switch(state){case 'Trabajando':return 'trabajo';case 'En cola':case 'Esperando equipo':return 'cola';case 'Autorización':case 'Revisión':return 'aprobacion';case 'Bloqueado':case 'Por conciliar':return 'incidencia';case 'Reintento programado':return 'descanso';case 'Disponible':case 'Sin especialista IA':return idle?'ocio':'puesto';default:return 'puesto';}}
// Mismo orden que office-camera.js panoramicSeats: islas 1 y 3 arriba, 2 y 4 abajo.
function seatOrder(puestos){const out=[];for(const isla of ['isla1','isla3','isla2','isla4'])for(const lado of ['arriba','abajo'])out.push(...puestos.filter(p=>p.id.startsWith(isla+'_')&&p.lado===lado).sort((a,b)=>a.x-b.x));return out;}

// Aplicación que muestra la pantalla de cada especialidad (fila de pantallas.webp).
const APPS={creative:0,designer:0,media:1,voice:1,script:2,copy:2,analytics:3,research:3,strategy:3,quality:3,paid_media:3,social:4,publisher:4};
const appFor=role=>APPS[role]??5;
const Sky=typeof window!=='undefined'?window.StudioOfficeSky:null;
const NEAR_X=50,NEAR_Y=26;

class Grid{
 constructor(e){this.e=e;this.w=Math.ceil(e.ancho/CELL);this.h=Math.ceil(e.alto/CELL);this.m=new Uint8Array(this.w*this.h);for(let i=0;i<this.m.length;i++)this.m[i]=this.free(...this.at(i))?1:0;}
 at(i){return [i%this.w*CELL+CELL/2,(i/this.w|0)*CELL+CELL/2];}
 free(x,y){const p=this.e.suelo;let d=false;for(let i=0,j=p.length-1;i<p.length;j=i++)if((p[i][1]>y)!==(p[j][1]>y)&&x<(p[j][0]-p[i][0])*(y-p[i][1])/(p[j][1]-p[i][1])+p[i][0])d=!d;return d&&![...this.e.obstaculos,this.e.muro].some(([a,b,w,h])=>x>a-24&&x<a+w+24&&y>b-8&&y<b+h+12);}
 near(x,y){let b=0,bd=Infinity;for(let i=0;i<this.m.length;i++)if(this.m[i]){const [a,c]=this.at(i),d=Math.hypot(a-x,c-y);if(d<bd){bd=d;b=i;}}return b;}
 line(a,b,people){const n=Math.ceil(Math.hypot(b[0]-a[0],b[1]-a[1])/8);for(let i=1;i<n;i++){const x=a[0]+(b[0]-a[0])*i/n,y=a[1]+(b[1]-a[1])*i/n;if(!this.free(x,y)||people.some(p=>near(p,x,y)))return false;}return true;}
 // A* con coste extra junto a quien está parado, para rodearlo.
 path(from,to,people=[]){
  const s=this.near(...from),f=this.near(...to),W=this.w,G=new Float32Array(this.m.length).fill(Infinity),prev=new Int32Array(this.m.length).fill(-1),done=new Uint8Array(this.m.length),heap=[],F=new Float32Array(this.m.length);G[s]=0;const h=i=>Math.hypot(i%W-f%W,(i/W|0)-(f/W|0)),push=i=>{F[i]=G[i]+h(i);let k=heap.push(i)-1;while(k){const p=(k-1)>>1;if(F[heap[p]]<=F[i])break;heap[k]=heap[p];k=p;}heap[k]=i;},pop=()=>{const top=heap[0],x=heap.pop();if(heap.length){let k=0;for(;;){let c=2*k+1;if(c>=heap.length)break;if(c+1<heap.length&&F[heap[c+1]]<F[heap[c]])c++;if(F[heap[c]]>=F[x])break;heap[k]=heap[c];k=c;}heap[k]=x;}return top;};push(s);
  while(heap.length){const u=pop();if(done[u])continue;done[u]=1;if(u===f)break;const ux=u%W,uy=u/W|0;
   for(let dy=-1;dy<=1;dy++)for(let dx=-1;dx<=1;dx++){const x=ux+dx,y=uy+dy,v=y*W+x;if((!dx&&!dy)||x<0||y<0||x>=W||y>=this.h||!this.m[v]||(dx&&dy&&!(this.m[u+dx]&&this.m[u+dy*W])))continue;const [px,py]=this.at(v),c=G[u]+Math.hypot(dx,dy)+(people.some(p=>near(p,px,py))?60:0);if(c<G[v]-1e-4){G[v]=c;prev[v]=u;push(v);}}}
  const pts=[];for(let i=f;i>=0;i=prev[i])pts.unshift(this.at(i));const q=[from,...pts,to],out=[];let i=0;while(i<q.length-1){let j=q.length-1;while(j>i+1&&!this.line(q[i],q[j],people))j--;out.push(q[j]);i=j;}return out;}
}
// Junto a quien juega al billar se reserva más sitio: nadie cruza por ese pasillo.
function near(p,x,y){const game=/^billar\d$/.test(p.spot?.id||'')&&p.using;return Math.abs(p.x-x)<(game?62:58)&&Math.abs(p.y-y)<(game?105:34);}

/* Billar: física sencilla en coordenadas de la sala. Solo se juega si hay alguien en la mesa. */
const POOL={x0:1371,x1:1515,y0:440,y1:654,r:6.6,pockets:[[1367,433],[1519,433],[1362,540],[1526,540],[1364,660],[1523,660]]};
class Pool{
 constructor(world){this.world=world;this.shots=0;this.potted=0;this.games=0;this.shooter=null;this.shot=null;this.pause=0;this.rack();}
 rack(){const d=POOL.r*2+.4,b=[],col=['y','r','y','r','k','r','y','r','y','r','r','y','r','y','y'];let i=0;for(let row=0;row<5;row++)for(let k=0;k<=row;k++)b.push({x:1443+(k-row/2)*d,y:559+row*d*.87,vx:0,vy:0,c:col[i++]});this.cue={x:1443,y:476,vx:0,vy:0,c:'w'};this.balls=[this.cue,...b];this.fresh=true;this.games++;}
 get moving(){return this.balls.some(b=>b.vx||b.vy||b.sink);}
 step(dt){if(this.moving)for(let n=Math.max(1,Math.ceil(dt*240)),h=dt/n;n--;)this.sub(h);this.direct(dt);}
 sub(h){const P=POOL,B=this.balls;for(const b of B){if(b.sink){b.sink+=h*5;continue;}const v=Math.hypot(b.vx,b.vy);if(!v)continue;const k=Math.max(0,v-70*h-v*.22*h)/v;b.vx*=k;b.vy*=k;if(v*k<4)b.vx=b.vy=0;b.x+=b.vx*h;b.y+=b.vy*h;
   if(P.pockets.some(([x,y])=>Math.hypot(b.x-x,b.y-y)<(y===540?17.5:20.5))){b.sink=.01;b.vx=b.vy=0;continue;}
   if(b.x<P.x0+P.r){b.x=P.x0+P.r;b.vx=Math.abs(b.vx)*.78;}if(b.x>P.x1-P.r){b.x=P.x1-P.r;b.vx=-Math.abs(b.vx)*.78;}if(b.y<P.y0+P.r){b.y=P.y0+P.r;b.vy=Math.abs(b.vy)*.78;}if(b.y>P.y1-P.r){b.y=P.y1-P.r;b.vy=-Math.abs(b.vy)*.78;}}
  for(let i=0;i<B.length;i++)for(let j=i+1;j<B.length;j++){const a=B[i],b=B[j];if(a.sink||b.sink)continue;const dx=b.x-a.x,dy=b.y-a.y,d=Math.hypot(dx,dy)||.01,o=P.r*2-d;if(o<=0)continue;const nx=dx/d,ny=dy/d,v=(a.vx-b.vx)*nx+(a.vy-b.vy)*ny;a.x-=nx*o/2;a.y-=ny*o/2;b.x+=nx*o/2;b.y+=ny*o/2;if(v>0){const q=v*.965;a.vx-=q*nx;a.vy-=q*ny;b.vx+=q*nx;b.vy+=q*ny;const g=this.guide;if(g&&(a===this.cue||b===this.cue)){const o=a===this.cue?b:a;if(o===g.o){const X=g.p[0]-o.x,Y=g.p[1]-o.y,l=Math.hypot(X,Y)||1,w=Math.max(Math.hypot(o.vx,o.vy),150+l*.9);o.vx=X/l*w;o.vy=Y/l*w;}this.guide=null;}}}
  for(const b of B.filter(b=>b.sink>=1)){if(b===this.cue){b.sink=0;b.vx=b.vy=0;this.spot(b,1443,476);}else{B.splice(B.indexOf(b),1);this.potted++;}}}
 spot(b,x,y){for(let k=0;k<40;k++){const px=x+(k%2?1:-1)*Math.ceil(k/2)*7*(k<18?1:.5),py=y+(k<18?0:16);if(px>POOL.x0+8&&px<POOL.x1-8&&!this.balls.some(o=>o!==b&&Math.hypot(o.x-px,o.y-py)<POOL.r*2+1)){b.x=px;b.y=py;return;}}b.x=x;b.y=y;}
 players(){return this.world.agents.filter(a=>a.zone==='ocio'&&/^billar\d$/.test(a.spot?.id||''));}
 clear(a,b,skip){const L=Math.hypot(b[0]-a[0],b[1]-a[1])||1,ux=(b[0]-a[0])/L,uy=(b[1]-a[1])/L;return !this.balls.some(o=>{if(skip.includes(o)||o.sink)return false;const t=(o.x-a[0])*ux+(o.y-a[1])*uy;return t>0&&t<L&&Math.abs((o.x-a[0])*uy-(o.y-a[1])*ux)<POOL.r*1.9;});}
 // Elige la bola con mejor ángulo que se pueda tirar cómodamente desde ese lado.
 aim(side){const c=this.cue,D=POOL.r*2;let best=null;for(const o of this.balls){if(o===c||(o.c==='k'&&this.balls.length>2))continue;for(const p of POOL.pockets){const dx=p[0]-o.x,dy=p[1]-o.y,l=Math.hypot(dx,dy)||1,g=[o.x-dx/l*D,o.y-dy/l*D],ax=g[0]-c.x,ay=g[1]-c.y,al=Math.hypot(ax,ay)||1,cut=(ax*dx+ay*dy)/(al*l),slope=ay/Math.max(1,ax*side);if(ax*side<8||cut<.25||Math.abs(slope-.17)>.75||!this.clear([c.x,c.y],g,[c,o])||!this.clear([o.x,o.y],p,[c,o]))continue;const s=cut*2-l/260-al/320-Math.abs(slope-.17)*.8;if(!best||s>best.s)best={s,o,p,dx:ax/al,dy:ay/al,power:Math.min(640,270+(al+l)*1.3/Math.max(.45,cut))};}}
  // Sin tiro claro: abre juego contra una bola alcanzable y evita que la blanca acabe en una tronera.
  if(!best){const D2=POOL.r*1.8,tries=[];for(let k=0;k<60;k++){const m=-1+Math.random()*2.7,l=Math.hypot(1,m),dx=side/l,dy=m/l;let hit=Infinity;for(const o of this.balls){if(o===c)continue;const t=(o.x-c.x)*dx+(o.y-c.y)*dy;if(t>0&&t<hit&&Math.abs((o.x-c.x)*dy-(o.y-c.y)*dx)<D2)hit=t;}const risk=POOL.pockets.some(([x,y])=>{const t=(x-c.x)*dx+(y-c.y)*dy;return t>0&&t<hit&&Math.abs((x-c.x)*dy-(y-c.y)*dx)<24;});tries.push({s:(hit<Infinity?2:0)-(risk?3:0)-Math.abs(m-.17)*.4+Math.random()*.6,dx,dy,power:470+Math.random()*170});}best=tries.sort((a,b)=>b.s-a.s)[0];}return best;}
 direct(dt){const ps=this.players();if(this.shooter&&!ps.includes(this.shooter)){this.shooter=null;this.shot=null;}if(this.pause>0){this.pause-=dt;return;}
  const s=this.shooter;
  if(s){if(s.path.length||s.exit||!s.using)return;
   if(!s.lean){s.lean=true;s.hit=false;[s.x,s.y]=this.shot.en;s.z=760;s.anim='billar';s.t=0;return;}
   if(!s.hit&&s.t>=1420){s.hit=true;this.cue.vx=this.shot.dx*this.shot.power;this.cue.vy=this.shot.dy*this.shot.power;this.shots++;this.guide=this.shot.o&&Math.random()<.7?this.shot:null;}
   if(s.t>=1960){s.lean=false;[s.x,s.y]=s.spot.ir;s.z=s.y;s.play('billar_espera');this.shooter=null;this.shot=null;this.pause=.4;}return;}
  const ready=ps.filter(a=>a.using&&!a.exit&&!a.path.length);if(this.moving||!ready.length)return;
  if(this.balls.length<=2||(this.balls.length<=3&&!this.balls.some(b=>b.c!=='w'&&b.c!=='k'))){this.rack();this.pause=1.2;return;}
  if(this.fresh){this.fresh=false;const left=ready[0].spot.id==='billar0';this.cue.x=left?1391:1495;this.cue.y=573;this.pause=.7;return;}
  // Tira quien esté en el lado más cercano a la blanca; si juega solo, da la vuelta a la mesa.
  const want=this.cue.x<1443?'billar0':'billar1',a=ready.find(a=>a.spot.id===want)||ready[0],id=ready.length>1||this.world.taken(want,a)?a.spot.id:want,side=id==='billar0'?1:-1;
  const sh=this.aim(side),bridge=side>0?1376:1510,by=this.cue.y-(sh.dy/Math.abs(sh.dx))*Math.abs(this.cue.x-bridge)-3,f=a.world.data.avatares[a.avatar].billar[4],k=a.world.data.escala,tk=f[f.length-1],ax=side>0?1303:1583,ay=Math.max(545,Math.min(748,by-tk[3]*k));
  this.shooter=a;this.shot={...sh,en:[ax,ay]};a.lean=false;a.moveTo({id,ir:[side>0?1297:1588,ay],anim:'billar_espera',giro:side<0});}
 // Taco: pasa por la mano de apoyo y apunta a la blanca.
 drawCue(c,a){if(!this.shot||!a.lean)return;const f=a.frame(),tk=f[f.length-1],k=this.world.data.escala,m=a.flip?-1:1,hand=[a.x+tk[0]*k*m,a.y+tk[1]*k],s=this.shot,t=a.t,back=t<420?6:t<720?13:t<1140?20:t<1400?9:t<1530?-7:-2,tip=a.hit?[s.cx+s.dx*4,s.cy+s.dy*4]:[this.cue.x-s.dx*(POOL.r+2+back),this.cue.y-s.dy*(POOL.r+2+back)];if(!a.hit){s.cx=this.cue.x-s.dx*POOL.r;s.cy=this.cue.y-s.dy*POOL.r;}
  const l=Math.hypot(tip[0]-hand[0],tip[1]-hand[1])||1,ux=(tip[0]-hand[0])/l,uy=(tip[1]-hand[1])/l,butt=[hand[0]-ux*24,hand[1]-uy*24],mid=[hand[0]+ux*l*.25,hand[1]+uy*l*.25];c.lineCap='round';for(const [w,col,p,q] of [[3.4,'#2a1608',butt,tip],[2.6,'#6b3820',butt,mid],[1.5,'#e8c084',mid,tip]]){c.strokeStyle=col;c.lineWidth=w;c.beginPath();c.moveTo(...p);c.lineTo(...q);c.stroke();}c.fillStyle='#5aa0e0';c.beginPath();c.arc(tip[0],tip[1],1.2,0,7);c.fill();}
 draw(c){const C={w:['#ffffff','#c9cdd6'],y:['#ffd43a','#c98a06'],r:['#f0392c','#93130f'],k:['#4a4d57','#0c0d11']};for(const b of [...this.balls].sort((a,b)=>a.y-b.y)){const r=POOL.r*(b.sink?Math.max(.05,1-b.sink*.8):1);c.globalAlpha=b.sink?Math.max(0,1-b.sink):1;c.fillStyle='rgba(0,10,50,.4)';c.beginPath();c.ellipse(b.x+2,b.y+3,r*1.02,r*.8,0,0,7);c.fill();const g=c.createRadialGradient(b.x-r*.35,b.y-r*.4,r*.1,b.x,b.y,r);g.addColorStop(0,C[b.c][0]);g.addColorStop(1,C[b.c][1]);c.fillStyle=g;c.beginPath();c.arc(b.x,b.y,r,0,7);c.fill();c.fillStyle='rgba(255,255,255,.8)';c.beginPath();c.arc(b.x-r*.35,b.y-r*.42,r*.2,0,7);c.fill();c.globalAlpha=1;}}
}

class Agent{
 constructor(world,id){Object.assign(this,{world,id,x:1125,y:795,z:795,path:[],anim:'reposo',t:Math.random()*900,flip:false,spot:null,using:false,zone:null,until:0,leaveAt:null,wait:0,patience:.5,retries:0,exit:null,stuck:0,detour:false,blink:900+Math.random()*3000,look:0,down:false,mouth:0,speak:0});}
 seat(){const p=this.world.seats[this.slot],k=this.zone==='puesto'?{fijo:0}:{};if(!p)return null;if(this.zone==='trabajo')return p.lado==='arriba'?{id:'mesa'+this.slot,ir:[p.x,p.y+42],en:[p.x,p.y+68],z:p.y+205.2,anim:'mesa'}:{id:'mesa'+this.slot,ir:[p.x,p.y+290],en:[p.x,p.y+317],z:p.y+230,anim:'mesa_espalda',puesto:p.id};return p.lado==='arriba'?{id:'mesa'+this.slot,ir:[p.x,p.y+42],en:[p.x,p.y+210],z:p.y+100,anim:'tecleando',...k}:{id:'mesa'+this.slot,ir:[p.x,p.y+290],en:[p.x,p.y+317],z:p.y+230,anim:'tecleando_espalda',...k};}
 choose(){if(this.zone==='trabajo'||this.zone==='puesto')return this.seat();const w=this.world,free=SPOTS[this.zone].filter(s=>!w.taken(s.id,this)&&s.id!==this.spot?.id);if(this.zone==='ocio'){const pool=free.filter(s=>/^billar\d$/.test(s.id));if(pool.length&&!/^billar\d$/.test(this.spot?.id||''))return pool[0];const other=free.filter(s=>!/^billar\d$/.test(s.id));return other[Math.random()*other.length|0]||free[0]||null;}return free[0]||(this.spot&&!w.taken(this.spot.id,this)?null:this.seat());}
 go(spot,instant){if(!spot)return;this.leaveAt=null;if(this.lean){this.lean=false;[this.x,this.y]=this.spot.ir;}const from=this.exit??(this.using&&this.spot?.en?this.spot.ir:null);this.exit=null;this.spot=spot;this.path=[];this.detour=false;this.stuck=0;
  if(instant){this.using=false;[this.x,this.y]=spot.ir;this.arrive();return;}if(from){this.exit=from;return;}this.using=false;this.plan();}
 others(){return this.world.agents.filter(a=>a!==this&&!a.seated);}
 get seated(){return this.using&&!!(this.exit||this.spot?.en);}
 plan(){this.path=this.world.grid.path([this.x,this.y],this.spot.ir,this.others());this.wait=0;this.patience=.35+Math.random()*.6;}
 // Bloqueo largo: se aparta a un hueco cercano y vuelve a calcular la ruta.
 sidestep(){const g=this.world.grid,o=this.others();for(let k=0;k<60;k++){const a=Math.random()*7,r=70+Math.random()*170,x=this.x+Math.cos(a)*r,y=this.y+Math.sin(a)*r;if(!g.free(x,y)||o.some(p=>near(p,x,y))||!g.line([this.x,this.y],[x,y],[]))continue;if(o.some(p=>Math.hypot(p.x-this.x-Math.cos(a)*24,p.y-this.y-Math.sin(a)*24)<Math.hypot(p.x-this.x,p.y-this.y)-4&&Math.hypot(p.x-this.x,p.y-this.y)<70))continue;this.path=[[x,y]];this.detour=true;this.wait=0;return;}this.plan();}
 clash(x,y){return this.others().find(a=>Math.abs(a.x-x)<NEAR_X&&Math.abs(a.y-y)<NEAR_Y&&Math.hypot(a.x-x,(a.y-y)*2)<=Math.hypot(a.x-this.x,(a.y-this.y)*2));}
 moveTo(spot){this.spot=spot;this.using=false;this.lean=false;if(Math.hypot(spot.ir[0]-this.x,spot.ir[1]-this.y)<3){[this.x,this.y]=spot.ir;this.arrive(true);}else this.plan();}
 play(a){if(this.anim!==a){this.anim=a;this.t=0;}}
 arrive(){const s=this.spot,game=s.id.startsWith('billar'),keep=game&&this.playing;this.playing=game;this.path=[];this.using=true;if(s.en)[this.x,this.y]=s.en;this.z=s.z||this.y;this.flip=!!s.giro;this.play(s.anim);if(!keep)this.until=this.world.now+(game?55000+Math.random()*45000:9000+Math.random()*12000);}
 step(dt){this.t+=dt*1000;
  if(this.leaveAt!==null){if(this.world.now<this.leaveAt){this.express();return;}this.leaveAt=null;if(this.zone==='ocio')this.go(this.choose());}
  // Para levantarse espera a que el hueco junto a la silla esté libre.
  if(this.exit){const [x,y]=this.exit;if(this.others().some(a=>Math.abs(a.x-x)<NEAR_X&&Math.abs(a.y-y)<NEAR_Y))return;[this.x,this.y]=[x,y];this.exit=null;this.using=false;this.z=y;this.plan();return;}
  if(this.path.length){const [tx,ty]=this.path[0],dx=tx-this.x,dy=ty-this.y,d=Math.hypot(dx,dy)||1,m=Math.min(d,SPEED*dt),nx=this.x+dx/d*m,ny=this.y+dy/d*m,who=this.clash(nx,ny);
   if(who){this.play('reposo');this.wait+=dt;this.stuck+=dt;if(this.wait>this.patience*(who.path.length&&who.id>this.id?3:1)){if(this.stuck>5){this.stuck=0;this.sidestep();return;}if(this.zone==='ocio'&&this.world.pool.shooter!==this&&++this.retries>4){this.retries=0;const s=this.choose();if(s)this.spot=s;}this.plan();}return;}
   if(Math.abs(dx)>Math.abs(dy)*.55){this.play('caminar');this.flip=dx<0;}else{this.play(dy>0?'caminar_frente':'caminar_espalda');this.flip=false;}
   this.x=nx;this.y=ny;this.z=ny;this.stuck=Math.max(0,this.stuck-dt*2);if(m>=d){this.path.shift();if(!this.path.length){if(this.detour){this.detour=false;this.plan();}else this.arrive();}}
  }else if(this.zone==='ocio'&&this.using&&this.world.now>this.until&&this.world.pool.shooter!==this){const next=this.choose();if(next)this.go(next);else this.until=this.world.now+3000;}
  this.express();}
 // Gestos: parpadeo, mirada al teclado y conversación con quien está al lado.
 express(){const n=this.world.now;if(n>this.blink+150)this.blink=n+1800+Math.random()*3600;
  if(n>this.look){this.down=!this.down&&this.anim==='mesa'||this.anim==='portatil'&&!this.down;this.look=n+(this.down?700+Math.random()*900:1100+Math.random()*1800);}
  const m=/^(charla|cafe|espera)(\d+)$/.exec(this.using&&this.spot?.id||'');let talk=false;if(m){const mate=this.world.agents.find(a=>a!==this&&a.using&&a.spot?.id===m[1]+(m[2]^1));talk=!!mate&&(Math.floor(n/2600)%2===(this.id<mate.id?0:1));}
  if(n>this.speak){this.mouth=talk?[0,2,3,2][Math.random()*4|0]:(Math.random()<.18?3:0);this.speak=n+(talk?120+Math.random()*110:900+Math.random()*1600);}}
 face(){const n=this.world.now,lid=n>this.blink?(n<this.blink+40||n>this.blink+110?0:1):this.down?0:-1;return [lid,this.mouth-0].filter((v,i)=>i?v>0:v>=0);}
 frame(){const w=this.world,f=w.data.avatares[this.avatar][this.anim];if(this.lean&&this.t>=2030)return f[f.length-1];if(this.using&&this.spot.fijo!==undefined)return f[this.spot.fijo];if(w.still)return f[0];const ms=w.data.ms[this.anim],each=f.map((_,i)=>Array.isArray(ms)?ms[i]:ms);let t=this.t%each.reduce((a,b)=>a+b,0),i=0;while(i<f.length-1&&t>each[i])t-=each[i++];return f[i];}
}

const world={agents:[],now:0,active:false,data:null,seats:[],sheets:{},still:false,idle:true,host:null,canvas:null,last:null,error:false,panels:{},drawn:new Map(),full:true,wide:0,taken(id,me){return this.agents.some(a=>a!==me&&a.spot?.id===id);}};
const image=src=>new Promise((ok,ko)=>{const i=new Image();i.onload=()=>ok(i);i.onerror=()=>ko(new Error(src));i.src=src;});
let loading=null;
const PLAIN={margin:'0',padding:'0',border:'0',borderRadius:'0',maxWidth:'none',maxHeight:'none',background:'none',boxShadow:'none'};
const whenIdle=()=>new Promise(r=>typeof requestIdleCallback==='function'?requestIdleCallback(()=>r(),{timeout:1500}):setTimeout(r,200));
function load(){return loading||=(async()=>{const r=await fetch(BASE+'cast.json'+V);if(!r.ok)throw new Error('cast.json');const d=await r.json();[world.faces,world.screens,world.furniture]=await Promise.all([image(BASE+'caras.webp'+V),image(BASE+'pantallas.webp'+V),image(BASE+'muebles.webp'+V)]);if(Sky){const [landscape,frame1,frame2,outside]=await Promise.all(['paisaje','ventana1','ventana2','exterior'].map(n=>image(BASE+n+'.webp'+V)));world.sky={landscape,frame1,frame2,outside};}world.data=d;world.grid=new Grid(d.escena);world.pool=new Pool(world);world.lower=d.escena.puestos.filter(p=>p.lado==='abajo').map(p=>p.id);world.seats=seatOrder(d.escena.puestos);world.canvas=document.createElement('canvas');world.canvas.width=d.escena.ancho;world.canvas.height=d.escena.alto;world.canvas.className='office-live-canvas';Object.assign(world.canvas.style,PLAIN);world.canvas.setAttribute('aria-hidden','true');world.ctx=world.canvas.getContext('2d');})();}
function sheet(n){if(!world.sheets[n]){world.sheets[n]={img:null};image(BASE+n+'.webp'+V).then(i=>{world.sheets[n].img=i;world.full=true;},()=>{world.sheets[n].failed=true;});}return world.sheets[n];}

/* people: [{id,avatar,slot,state,button}] en la zona visible */
function sync(host,people,opts={}){
 world.last=[host,people,opts];if(world.error)return false;
 if(!world.data){whenIdle().then(load).then(()=>{if(world.last)sync(...world.last);},e=>{world.error=true;console.warn('Oficina viva no disponible:',e.message);});return false;}
 world.host=host;world.idle=opts.idle!==false;world.still=matchMedia('(prefers-reduced-motion: reduce)').matches;const ids=new Set(people.map(p=>String(p.id)));world.agents=world.agents.filter(a=>ids.has(a.id));
 const fresh=[];for(const p of people){const id=String(p.id);let a=world.agents.find(a=>a.id===id);if(!a){a=new Agent(world,id);world.agents.push(a);fresh.push(a);}a.avatar=(Number(p.avatar)===11||Number(p.avatar)===12)&&world.data.avatares[p.shirt]?p.shirt:world.data.avatares[p.avatar]?p.avatar:11;a.app=appFor(p.role);a.button=p.button;a.state=p.state;const moved=a.slot!==undefined&&a.slot!==p.slot;a.slot=p.slot;const zone=zoneFor(p.state,world.idle&&!world.still);sheet(a.avatar);if(zone!==a.zone||(moved&&a.spot?.id.startsWith('mesa'))){a.zone=zone;a.leaveAt=null;if(fresh.includes(a)&&zone==='ocio'){a.zone='puesto';a.go(a.seat(),true);a.zone=zone;a.leaveAt=world.now+650+(p.slot%16)*210;}else{const s=a.choose();if(s)a.go(s,fresh.includes(a)||world.still);}}p.button.classList.add('live-agent');}
 if(world.canvas.parentNode!==host){host.prepend(world.canvas);world.full=true;}if(typeof IntersectionObserver!=='undefined'&&watcher?.host!==host){watcher?.io.disconnect();const io=new IntersectionObserver(e=>{visible=e[e.length-1].isIntersecting;});io.observe(host);watcher={host,io};}world.active=true;draw();lifeStatus();if(!raf){prev=performance.now();raf=requestAnimationFrame(loop);}return true;
}
function setIdle(on){if(on===world.idle||!world.last)return;const [h,p]=world.last;if(world.canvas?.isConnected)sync(h,p,{idle:on});}
/* Rendimiento: 20 pasos por segundo, solo se redibujan las zonas que cambian y todo se detiene
   si la pestaña está oculta, la oficina no está a la vista o hay un diálogo abierto. */
let raf=0,prev=0,cost=0,slow=false,visible=true,watcher=null,lifeAt=0;
function lifeStatus(){const b=document.querySelector('#office-life-status');if(!b)return;const leisure=world.agents.filter(a=>a.zone==='ocio'),walking=world.agents.filter(a=>a.path.length||a.exit).length,playing=world.pool.players().filter(a=>a.using&&!a.exit&&!a.path.length).length;const s=world.still?'Movimiento reducido por tu navegador':!world.idle?'Ocio visual pausado':!leisure.length?'Sin profesionales libres para ocio visual':`Vida visual: ${walking} en movimiento · ${playing} en billar`;if(b.textContent!==s)b.textContent=s;}
function tick(dt){world.now+=dt*1000;for(const a of world.agents)a.step(dt);world.pool.step(dt);}
function schedule(){raf=setTimeout(()=>{raf=requestAnimationFrame(loop);},world.still?1000:slow?75:45);}
function loop(t){raf=0;if(!world.canvas.isConnected){world.active=false;return;}const idle=document.hidden||!visible||!!document.querySelector('dialog[open]');if(idle){prev=t;raf=setTimeout(()=>{raf=requestAnimationFrame(loop);},600);return;}
 const dt=Math.min((t-prev)/1000,.12);prev=t;const t0=performance.now();if(!world.still)tick(dt);draw();if(t-lifeAt>800){lifeAt=t;lifeStatus();}cost=cost*.95+(performance.now()-t0)*.05;slow=slow?cost>4:cost>9;schedule();}
function panel(name,z,x,y,w,h){const E=world.data.escena;let p=world.panels[name];if(!p){const e=document.createElement('canvas');e.setAttribute('aria-hidden','true');e.dataset.panel=name;Object.assign(e.style,PLAIN,{position:'absolute',left:x/E.ancho*100+'%',top:y/E.alto*100+'%',width:w/E.ancho*100+'%',height:h/E.alto*100+'%',zIndex:z,pointerEvents:'none'});p=world.panels[name]={e,c:e.getContext('2d'),x,y,w,h};}if(p.e.parentNode!==world.host){world.host.append(p.e);p.at=0;}return p;}
function fit(p,q){const w=Math.round(p.w*q),h=Math.round(p.h*q);if(p.e.width!==w||p.e.height!==h){p.e.width=w;p.e.height=h;}p.c.setTransform(q,0,0,q,-p.x*q,-p.y*q);p.c.clearRect(p.x,p.y,p.w,p.h);return p.c;}
function drawSky(sk,q){const now=world.still?0:world.now,t=performance.now(),wet=sk.rain||sk.snow,k=Math.min(1.25,Math.max(.5,q)),p=panel('cielo',4,300,0,1711,122);
 if(t-(p.at||0)>(world.still?5000:wet?95:sk.thunder?120:450)||p.q!==k){p.at=t;p.q=k;Sky.windows(fit(p,k),sk,now,world.sky);}
 if(wet&&!world.still){const f=panel('lluvia',6,40,944,2208,112);if(t-(f.at||0)>95){f.at=t;Sky.rainOutside(fit(f,Math.min(.75,k)),sk,now);}}else if(world.panels.lluvia){world.panels.lluvia.e.remove();delete world.panels.lluvia;}
 const lit=world.agents.filter(a=>a.using&&!a.exit&&a.zone==='trabajo').map(a=>[Math.round(a.x+20),Math.round(a.spot.puesto?a.y-221:a.y+10)]).sort((a,b)=>a[0]-b[0]||a[1]-b[1]),id=Sky.veilKey(sk)+lit.join(),v=panel('luz',9,0,0,2288,1056);
 if(v.id!==id||!v.at){v.id=id;v.at=1;const c=fit(v,.5);Sky.ambient(c,sk,lit);Sky.outside(c,sk,world.sky);}}
const hit=(a,b)=>a[0]<b[2]&&b[0]<a[2]&&a[1]<b[3]&&b[1]<a[3];
function draw(){const c=world.ctx,k=world.data.escala,E=world.data.escena;
 world.wide=world.host?.clientWidth||E.ancho;
 const want=Math.min(3432,Math.max(858,Math.ceil(world.wide*(window.devicePixelRatio||1)/286)*286));if(world.canvas.width!==want){world.canvas.width=want;world.canvas.height=Math.round(want*E.alto/E.ancho);world.full=true;}
 const q=world.canvas.width/E.ancho,sk=world.sky&&skyNow();if(sk)drawSky(sk,q);
 const items=[],P=world.pool;
 items.push({key:'bolas',z:749,box:[1352,420,1536,672],sig:P.moving?world.now:P.balls.length+'/'+P.cue.x.toFixed(1)+P.games,f:()=>P.draw(c)});
 for(const a of world.agents){
  if(a.using&&!a.exit&&a.spot.puesto){const i=world.lower.indexOf(a.spot.puesto),r=E.pantallas[i];if(r){const f=world.still?0:Math.floor(world.now/(a.app===2?420:520)+a.slot)%6;items.push({key:'p'+i,z:r[4],box:[r[0]-1,r[1]-1,r[0]+r[2]+1,r[1]+r[3]+1],sig:f+'/'+a.app,f:()=>c.drawImage(world.screens,f*242,a.app*136,242,136,r[0],r[1],r[2],r[3])});}}
  const fr=a.frame(),[sx,sy,w,h,ox,oy,fm]=fr,s=sheet(a.avatar),stand=!a.using||!a.spot.en,face=world.still||!fm||fm.length!==6?[]:a.face(),m=a.flip?-1:1,xa=a.x+ox*k*m,xb=a.x+(ox+w)*k*m;let box=[Math.min(xa,xb)-3,a.y+oy*k-3,Math.max(xa,xb)+3,Math.max(a.y+(oy+h)*k,a.y+9)+3];if(stand)box=[Math.min(box[0],a.x-36),box[1],Math.max(box[2],a.x+36),box[3]];if(a.lean)box=[Math.min(box[0],1340),Math.min(box[1],425),Math.max(box[2],1546),Math.max(box[3],672)];
  items.push({key:'a'+a.id,z:a.z,box,sig:[a.avatar,sx,sy,a.x.toFixed(1),a.y.toFixed(1),m,face.join(''),!!s.img,stand,a.lean?Math.round(a.t/40):''].join(),f(){if(stand){c.fillStyle='rgba(40,20,5,.28)';c.beginPath();c.ellipse(a.x,a.y,34,8,0,0,7);c.fill();}if(!s.img)return;c.save();c.translate(a.x,a.y);if(m<0)c.scale(-1,1);c.drawImage(s.img,sx,sy,w,h,ox*k,oy*k,w*k,h*k);const fc=world.data.caras[a.avatar];if(fc&&face.length){c.transform(fm[0]*k,fm[1]*k,fm[2]*k,fm[3]*k,fm[4]*k,fm[5]*k);for(const e of face)c.drawImage(world.faces,e*260,fc[4],fc[2],fc[3],fc[0],fc[1],fc[2],fc[3]);}c.restore();if(a.lean)P.drawCue(c,a);}});
  label(a,oy*k,s);}
 // Rectángulos que han cambiado desde el último dibujo.
 let dirty=[];const seen=new Map();for(const it of items){const o=world.drawn.get(it.key);seen.set(it.key,{sig:it.sig,box:it.box,z:it.z});if(!o)dirty.push(it.box);else if(o.sig!==it.sig||o.z!==it.z){dirty.push(o.box,it.box);}}for(const [key,o] of world.drawn)if(!seen.has(key))dirty.push(o.box);world.drawn=seen;
 if(world.full){dirty=[[0,0,E.ancho,E.alto]];world.full=false;}if(!dirty.length)return;
 dirty=dirty.map(b=>[Math.floor(b[0]*q)/q,Math.floor(b[1]*q)/q,Math.ceil(b[2]*q)/q,Math.ceil(b[3]*q)/q]);for(let i=0;i<dirty.length;i++)for(let j=i+1;j<dirty.length;j++)if(hit(dirty[i],dirty[j])){const a=dirty[i],b=dirty[j];dirty[i]=[Math.min(a[0],b[0]),Math.min(a[1],b[1]),Math.max(a[2],b[2]),Math.max(a[3],b[3])];dirty.splice(j,1);i=-1;break;}
 for(const l of E.capas)items.push({z:l.base,box:[l.x,l.y,l.x+l.w,l.y+l.h],f:()=>c.drawImage(world.furniture,l.sx,l.sy,l.w,l.h,l.x,l.y,l.w,l.h)});items.sort((a,b)=>a.z-b.z);
 c.setTransform(q,0,0,q,0,0);for(const r of dirty){c.save();c.beginPath();c.rect(r[0],r[1],r[2]-r[0],r[3]-r[1]);c.clip();c.clearRect(r[0],r[1],r[2]-r[0],r[3]-r[1]);for(const it of items)if(hit(it.box,r))it.f();c.restore();}}
// El botón (nombre y zona de clic) usa porcentajes: sigue en su sitio al ampliar. Solo se escribe si cambia.
function label(a,oy,s){const b=a.button,E=world.data.escena;if(!b?.isConnected)return;const head=a.y+oy,bottom=a.using&&a.spot.en?(a.anim==='mesa'?a.y+12:a.anim==='tecleando'?a.y-95:a.y-50):a.y,x=a.x+(a.anim==='billar'?(a.flip?-46:46):0),below=a.using&&a.anim==='mesa_espalda';
 const set=(k,v,f)=>{if(b['_'+k]!==v){b['_'+k]=v;f(v);}};set('x',(x/E.ancho*100).toFixed(2)+'%',v=>b.style.left=v);set('y',(bottom/E.alto*100).toFixed(2)+'%',v=>b.style.top=v);set('h',Math.max(6,(bottom-head)/E.alto*100).toFixed(1)+'%',v=>b.style.setProperty('--avatar-height',v));set('z',String(10+Math.round(a.z/E.alto*100)),v=>b.style.zIndex=v);set('m',!!s.failed,v=>b.classList.toggle('sprite-missing',v));set('l',below,v=>b.classList.toggle('label-below',v));}
// Cielo de Sabadell: astronomía cada 10 s y tiempo del servidor cada 10 minutos.
let skyState=null,skyAt=0,weather=null,weatherAt=0;
function skyNow(){const o=world.skyOverride,t=o?.time??Date.now(),w=o&&'weather' in o?o.weather:weather;if(!o&&!document.hidden&&Date.now()>weatherAt){weatherAt=Date.now()+6e5;(world.weatherSource?world.weatherSource():fetch('office-weather.php',{cache:'no-store'}).then(r=>r.ok?r.json():{}).then(j=>j.weather)).then(w=>{weather=w&&w.symbol?w:null;skyAt=0;},()=>{weather=null;});}
 if(!skyState||o!==skyState.from||Date.now()>skyAt){skyState={...Sky.state(t,w),from:o};skyAt=Date.now()+1e4;badge(t,w);}return skyState;}
function badge(t,w){const legend=document.querySelector('.office-legend');if(!legend)return;let b=document.querySelector('#office-weather');if(!b){b=document.createElement('span');b.id='office-weather';legend.append(b);}const time=new Intl.DateTimeFormat('es-ES',{timeZone:'Europe/Madrid',hour:'2-digit',minute:'2-digit'}).format(t),text=[Sky.PLACE.name,time,w?Sky.describe(w)+' · '+Math.round(w.temperature)+' °C':Sky.moment(skyState.sun.alt,skyState.rising)].join(' · ');if(b.dataset.text===text)return;b.dataset.text=text;b.replaceChildren(text);if(w){const a=document.createElement('a');a.href='https://www.met.no/';a.target='_blank';a.rel='noopener';a.textContent='Datos: MET Norway';b.append(' · ',a);}}
return {sync,setIdle,zoneFor,seatOrder,Grid,SPOTS,get active(){return world.active&&!!world.canvas?.isConnected;},_world:world,_tick:tick,_draw:draw,Agent,Pool,POOL};
});
