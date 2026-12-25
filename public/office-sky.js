/* Cielo real de Sabadell: sol y luna calculados por astronomía; tiempo servido por office-weather.php. */
(function(root,factory){const api=factory();if(typeof module==='object'&&module.exports)module.exports=api;else root.StudioOfficeSky=api;})(typeof window==='undefined'?globalThis:window,function(){
'use strict';
const PLACE={name:'Sabadell',lat:41.5463,lon:2.1086},R=Math.PI/180,E=R*23.4397;
const days=t=>t/864e5-.5+2440588-2451545;
function place(ra,dec,d){const H=R*(280.16+360.9856235*d)+R*PLACE.lon-ra,p=R*PLACE.lat;return {alt:Math.asin(Math.sin(p)*Math.sin(dec)+Math.cos(p)*Math.cos(dec)*Math.cos(H))/R,az:((Math.atan2(Math.sin(H),Math.cos(H)*Math.sin(p)-Math.tan(dec)*Math.cos(p))/R+180)%360+360)%360};}
const equ=(l,b)=>[Math.atan2(Math.sin(l)*Math.cos(E)-Math.tan(b)*Math.sin(E),Math.cos(l)),Math.asin(Math.sin(b)*Math.cos(E)+Math.cos(b)*Math.sin(E)*Math.sin(l))];
function sunLon(d){const M=R*(357.5291+.98560028*d);return M+R*(1.9148*Math.sin(M)+.02*Math.sin(2*M)+.0003*Math.sin(3*M))+R*102.9372+Math.PI;}
function sun(t){const d=days(t);return place(...equ(sunLon(d),0),d);}
function moon(t){const d=days(t),L=R*(218.316+13.176396*d),M=R*(134.963+13.064993*d),F=R*(93.272+13.22935*d),l=L+R*6.289*Math.sin(M),b=R*5.128*Math.sin(F),phase=(((l-sunLon(d))/(2*Math.PI))%1+1)%1;return {...place(...equ(l,b),d),phase};}
// [altura del sol, cenit, horizonte]
const SKY=[[-18,'#060a1c','#0e1738'],[-11,'#0b1230','#1d2a58'],[-6,'#1b2a5e','#8a5a78'],[-2,'#33508f','#f0875a'],[1,'#4c78b8','#ffb066'],[6,'#5f9ad6','#ffd9a0'],[14,'#4f95de','#d2e9f7'],[60,'#2f7fd6','#b4dbf6']];
const rgb=h=>[1,3,5].map(i=>parseInt(h.slice(i,i+2),16)),mix=(a,b,t)=>a.map((v,i)=>v+(b[i]-v)*t),css=(c,a=1)=>`rgba(${c.map(v=>Math.round(v)).join(',')},${a})`,cl=(v,a,b)=>Math.max(a,Math.min(b,v));
function palette(alt,cloud){let i=0;while(i<SKY.length-2&&alt>SKY[i+1][0])i++;const a=SKY[i],b=SKY[i+1],t=cl((alt-a[0])/(b[0]-a[0]),0,1);let z=mix(rgb(a[1]),rgb(b[1]),t),h=mix(rgb(a[2]),rgb(b[2]),t);const day=cl((alt+8)/20,0,1),g=mix([22,27,42],[158,170,184],day),g2=mix([34,40,58],[205,212,220],day),k=cloud*cloud*.92;return {zenith:mix(z,g,k),horizon:mix(h,g2,k),day};}
const LABEL=[['thunder','Tormenta'],['heavyrain','Lluvia fuerte'],['lightrain','Lluvia débil'],['rain','Lluvia'],['sleet','Aguanieve'],['snow','Nieve'],['fog','Niebla'],['partlycloudy','Intervalos de nubes'],['cloudy','Nublado'],['fair','Poco nuboso'],['clearsky','Despejado']];
function describe(w){const s=String(w?.symbol||'');return (LABEL.find(([k])=>s.includes(k))||[0,''])[1];}
function moment(alt,rising){return alt<-6?'Noche':alt<4?(rising?'Amanecer':'Atardecer'):'Día';}
// Estado completo para dibujar. Sin datos meteorológicos se muestra solo la hora real, sin inventar lluvia.
function state(t,w){const s=String(w?.symbol||''),su=sun(t),strong=s.includes('heavy')?1:s.includes('light')?.35:.65,cloud=w?cl((w.cloud??(s.includes('cloudy')?90:10))/100,0,1):.12;
 return {t,sun:su,moon:moon(t),rising:sun(t+6e5).alt>su.alt,cloud:s.includes('fog')?Math.max(.85,cloud):/rain|snow|sleet/.test(s)?Math.max(.6,cloud):cloud,rain:/rain|sleet/.test(s)?strong:0,snow:/snow|sleet/.test(s)?strong:0,fog:s.includes('fog')?1:0,thunder:s.includes('thunder'),wind:cl(w?.wind??2,0,25),label:describe(w),...palette(su.alt,s.includes('fog')?.9:cloud)};}

const rnd=n=>{const x=Math.sin(n*127.1+311.7)*43758.5453;return x-Math.floor(x);};
let puff=null;
function cloudSprite(){if(puff)return puff;puff=document.createElement('canvas');puff.width=240;puff.height=90;const c=puff.getContext('2d');for(let i=0;i<26;i++){const x=40+rnd(i)*160,y=52-Math.sin((x-40)/160*Math.PI)*24*rnd(i+40),r=13+rnd(i+80)*17,g=c.createRadialGradient(x,y,0,x,y,r);g.addColorStop(0,'rgba(255,255,255,.55)');g.addColorStop(1,'rgba(255,255,255,0)');c.fillStyle=g;c.fillRect(x-r,y-r,r*2,r*2);}return puff;}
let tinted=null;const tintCache={};
function tint(img,key,color,w,h){const id=key+color;if(tintCache[key]?.id===id)return tintCache[key].c;const c=tintCache[key]?.c||document.createElement('canvas');c.width=w;c.height=h;const x=c.getContext('2d');x.clearRect(0,0,w,h);x.drawImage(img,0,0,w,h);x.globalCompositeOperation='source-atop';x.fillStyle=color;x.fillRect(0,0,w,h);tintCache[key]={id,c};return c;}
const X0=300,X1=2011,H=112,sx=az=>X0+(az-60)/240*(X1-X0),sy=alt=>98-cl(alt,-6,72)/72*84;

function windows(c,s,now,a){c.save();c.beginPath();c.rect(300,0,668,H);c.rect(1343,0,668,H);c.clip();
 const g=c.createLinearGradient(0,0,0,H-10);g.addColorStop(0,css(s.zenith));g.addColorStop(1,css(s.horizon));c.fillStyle=g;c.fillRect(X0,0,X1-X0,H);
 const clear=1-s.cloud;
 if(s.sun.alt<-5)for(let i=0;i<150;i++){const tw=.55+.45*Math.sin(now/700+i*2.3);c.fillStyle=css([255,255,245],clear*cl((-s.sun.alt-5)/8,0,1)*tw*(.4+rnd(i+9)*.6));const r=.7+rnd(i+5)*.9;c.fillRect(X0+rnd(i)*(X1-X0),rnd(i+500)*84,r,r);}
 if(s.moon.alt>-2&&s.sun.alt<4){const x=sx(s.moon.az),y=sy(s.moon.alt),r=9,p=s.moon.phase,k=Math.cos(2*Math.PI*p),wax=p<.5;c.globalAlpha=.25+.75*clear;const m=c.createRadialGradient(x,y,r*.6,x,y,34);m.addColorStop(0,'rgba(220,230,255,.35)');m.addColorStop(1,'rgba(220,230,255,0)');c.fillStyle=m;c.fillRect(x-34,y-34,68,68);c.fillStyle='rgba(120,130,160,.35)';c.beginPath();c.arc(x,y,r,0,7);c.fill();c.fillStyle='#f6f2df';c.beginPath();c.arc(x,y,r,-Math.PI/2,Math.PI/2,!wax);c.ellipse(x,y,Math.abs(k)*r,r,0,Math.PI/2,-Math.PI/2,wax?k>0:k<=0);c.fill();c.globalAlpha=1;}
 if(s.sun.alt>-3){const x=sx(s.sun.az),y=sy(s.sun.alt),low=cl(1-s.sun.alt/16,0,1),col=mix([255,250,225],[255,150,70],low),al=cl(1.15-s.cloud,.05,1),r=70+60*low,m=c.createRadialGradient(x,y,2,x,y,r);m.addColorStop(0,css(col,.95*al));m.addColorStop(.13,css(col,.8*al));m.addColorStop(.2,css(col,.4*al));m.addColorStop(1,css(col,0));c.fillStyle=m;c.fillRect(x-r,y-r,r*2,r*2);}
 const n=Math.round(s.cloud*30),sp=cloudSprite(),light=mix(mix([38,44,64],s.horizon,.25),s.cloud>.75?[186,194,204]:[255,255,255],s.day),dark=s.rain||s.snow?.72:1,cc=tint(sp,'nube',css(mix([0,0,0],light,dark),.96),240,90);
 for(let i=0;i<n;i++){const k=.55+rnd(i+20)*1.1,w=240*k,span=X1-X0+w,x=X0-w+((rnd(i+3)*span+now/1000*(1.2+s.wind*1.1)*(.6+k*.5))%span);c.globalAlpha=.45+.5*rnd(i+60);c.drawImage(cc,x,-22+rnd(i+90)*52,w,90*k*.8);}c.globalAlpha=1;
 const nightK=1-s.day;c.drawImage(tint(a.landscape,'paisaje',css(mix(mix(s.horizon,[120,130,140],.4),[8,12,30],nightK),.12+.68*nightK+(s.cloud>.7?.14:0)),1712,112),X0,0);
 if(s.day<.45)for(let i=0;i<46;i++){c.fillStyle=css([255,208,120],(1-s.day*2.2)*(.5+.5*rnd(i)));c.fillRect(X0+rnd(i+200)*(X1-X0),84+rnd(i+240)*14,1.6,1.6);}
 if(s.fog){const f=c.createLinearGradient(0,0,0,H);f.addColorStop(0,css(s.horizon,.55));f.addColorStop(1,css(s.horizon,.93));c.fillStyle=f;c.fillRect(X0,0,X1-X0,H);}
 if(s.thunder){const q=now%9000;if(q<90||(q>170&&q<240)){c.fillStyle='rgba(235,240,255,.75)';c.fillRect(X0,0,X1-X0,H);c.strokeStyle='#fff';c.lineWidth=2;c.beginPath();let x=X0+rnd(Math.floor(now/9000))*(X1-X0),y=0;c.moveTo(x,y);while(y<86){x+=(rnd(y+x)-.5)*22;y+=11;c.lineTo(x,y);}c.stroke();}}
 fall(c,s,now,X0,0,X1-X0,H,1);
 // gotas en el cristal
 if(s.rain)for(let i=0;i<90*s.rain;i++){const v=6+rnd(i+7)*20,y=(rnd(i+11)*H+now/1000*v)%H,x=X0+rnd(i+13)*(X1-X0);c.fillStyle='rgba(235,245,255,.5)';c.beginPath();c.ellipse(x,y,1.1,1.9,0,0,7);c.fill();c.fillStyle='rgba(235,245,255,.14)';c.fillRect(x-.4,y-9,.8,9);}
 c.restore();c.drawImage(a.frame1,300,0);c.drawImage(a.frame2,1343,0);}
function fall(c,s,now,x0,y0,w,h,q){const sl=cl(s.wind*.035,0,.6);if(s.rain){c.strokeStyle=css(mix([150,170,205],[225,236,250],s.day),.62);c.lineWidth=1;c.beginPath();const n=w*h/900*s.rain*q*1.4;for(let i=0;i<n;i++){const v=260+rnd(i+31)*160,y=(rnd(i+33)*(h+20)+now/1000*v)%(h+20)-10,x=x0+(rnd(i+37)*w+y*sl)%w,l=8+rnd(i+39)*8;c.moveTo(x,y0+y);c.lineTo(x-l*sl,y0+y-l);}c.stroke();}
 if(s.snow){c.fillStyle='rgba(255,255,255,.92)';for(let i=0;i<w*h/1100*s.snow*q;i++){const v=16+rnd(i+41)*20,y=(rnd(i+43)*(h+8)+now/1000*v)%(h+8)-4,x=x0+(rnd(i+47)*w+Math.sin(now/900+i)*6+y*sl+w)%w;c.beginPath();c.arc(x,y0+y,1+rnd(i+49)*1.3,0,7);c.fill();}}}
// Ventanas bajas y acceso exterior: reflejo del cielo (fijo) y, aparte, lluvia y suelo mojado.
function outside(c,s,a){c.globalAlpha=.16+.52*(1-s.day)+(s.cloud>.7?.08:0);c.drawImage(tint(a.outside,'fuera',css(mix(s.horizon,s.zenith,.4),1),1144,528),0,0,2288,1056);c.globalAlpha=1;}
function rainOutside(c,s,now){c.save();c.beginPath();c.rect(890,972,484,84);c.rect(46,950,816,62);c.rect(1410,950,832,62);c.clip();fall(c,s,now,46,940,2196,116,.45);if(s.rain){c.strokeStyle='rgba(225,238,255,.55)';c.lineWidth=1;for(let i=0;i<26*s.rain;i++){const p=(now/700+rnd(i+51))%1,k=Math.floor(now/700+rnd(i+51)),x=895+rnd(i*7+k)*474,y=982+rnd(i*5+k+3)*70;c.globalAlpha=1-p;c.beginPath();c.ellipse(x,y,1+p*9,.5+p*3.2,0,0,7);c.stroke();}}c.restore();c.globalAlpha=1;}
// Luz interior: de noche baja la sala y quedan las lámparas y las pantallas encendidas.
const veilKey=s=>[s.sun.alt.toFixed(1),s.cloud.toFixed(1),s.rain?1:0,s.day.toFixed(2)].join();
let veil=null,veilId='';
const LAMPS=[[262,840,250,.95],[150,150,210,.9],[177,330,150,.8],[218,290,130,.7],[1155,130,250,.95],[1155,300,190,.5],[2172,140,190,.95],[2180,300,190,.7],[1114,498,190,.95],[1125,890,150,.35]];
function ambient(c,s,screens){const night=cl((7-s.sun.alt)/15,0,1),gloom=s.cloud>.6?(s.rain?.09:.05)*s.day:0,al=.36*night+gloom,gold=cl(1-Math.abs(s.sun.alt-3)/8,0,1)*(1-s.cloud*.8);
 if(al>.01){const id=al.toFixed(3)+screens.join();if(id!==veilId){veilId=id;veil=veil||document.createElement('canvas');veil.width=572;veil.height=264;const v=veil.getContext('2d');v.setTransform(.25,0,0,.25,0,0);v.clearRect(0,0,2288,1056);v.fillStyle=`rgba(12,18,52,${al})`;v.fillRect(0,0,2288,1056);v.globalCompositeOperation='destination-out';for(const [x,y,r,k] of [...LAMPS,...screens.map(p=>[p[0],p[1],105,.75])]){const g=v.createRadialGradient(x,y,r*.12,x,y,r);g.addColorStop(0,`rgba(0,0,0,${k})`);g.addColorStop(1,'rgba(0,0,0,0)');v.fillStyle=g;v.fillRect(x-r,y-r,r*2,r*2);}v.globalCompositeOperation='source-over';for(const [x,y,r,k] of LAMPS){const g=v.createRadialGradient(x,y,0,x,y,r*.9);g.addColorStop(0,`rgba(255,190,95,${.2*k*night})`);g.addColorStop(1,'rgba(255,190,95,0)');v.fillStyle=g;v.fillRect(x-r,y-r,r*2,r*2);}}
  c.save();c.beginPath();c.rect(0,0,2288,1056);c.rect(300,0,350,H);c.rect(940,0,28,H);c.rect(1343,0,23,H);c.rect(1656,0,355,H);c.clip('evenodd');c.drawImage(veil,0,0,2288,1056);c.restore();}
 if(gold>.02){const g=c.createLinearGradient(0,100,0,760);g.addColorStop(0,`rgba(255,140,60,${.2*gold})`);g.addColorStop(1,'rgba(255,140,60,0)');c.fillStyle=g;c.fillRect(0,122,2288,640);}}
return {PLACE,sun,moon,palette,state,describe,moment,windows,outside,rainOutside,ambient,veilKey};
});
